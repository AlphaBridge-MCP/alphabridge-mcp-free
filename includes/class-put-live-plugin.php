<?php
/**
 * The button beside a plugin «Put this state live» names: it turns this one
 * plugin off or on here, at once, as a decision of the person (Thomas
 * 30.12.2026 08:02:41). The click itself never turns one off.
 *
 * The page names a plugin that is off on the copy and runs here
 * (AB_MCP_Transfer::off_there()): the question of the card (AT_CARD) and the
 * list of what stayed on the copy (AT_LIST), each with the button that turns
 * it off. From then on, as long as the report stands, both say that it is off
 * here, with the button that turns it back on. It also names one that is
 * installed here and off: one that runs on the copy (AB_MCP_Transfer::
 * on_there()), and one a page or the settings of a plugin wait for (awaited()).
 * There the button turns it on.
 *
 * Nothing else is turned over this way: the form names a plugin and a
 * direction, and turn() takes only what the comparison names now for that
 * direction. Off goes as the tool wp_deactivate_plugin does it, on
 * through AB_MCP_Activation_Guard, which turns it off again where the site does
 * not answer with it. Never AlphaBridge itself.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Put_Live_Plugin
 */
final class AB_MCP_Put_Live_Plugin {

	/** The action of its form (admin-post.php) after «ab_mcp_», and the beginning of its nonce; no option. */
	const ACTION = 'put_live_plugin';

	/** Where a button stands, and so where its click leads back to. */
	const AT_CARD = 'card';
	const AT_LIST = 'list';

	/* --------------------------------------------------------- what is here */

	/**
	 * The main files of a plugin that run on this site now, as
	 * active_plugins holds them, past the caches.
	 *
	 * @param string $ref Its folder, or its file where it has none.
	 * @return string[]
	 */
	public static function running( $ref ) {
		$row  = AB_MCP_Sync_Rows::option( 'active_plugins' );
		$read = is_array( $row ) ? AB_MCP_Sync_Canon::unserialized( (string) $row['value'] ) : array( 'ok' => false );
		return array_values( array_filter( $read['ok'] && is_array( $read['value'] ) ? $read['value'] : array(), static fn( $file ): bool => is_string( $file ) && ( $file === (string) $ref || 0 === strpos( $file, $ref . '/' ) ) ) );
	}

	/**
	 * Main files of a plugin by their names in it, as active_plugins holds
	 * them; those that are not installed here are left out.
	 *
	 * @param string   $ref   As running().
	 * @param string[] $mains Their names in it.
	 * @return string[]
	 */
	public static function files( $ref, array $mains ) {
		return self::installed( array_map( static fn( $main ): string => (string) $main === (string) $ref && ! is_dir( WP_PLUGIN_DIR . '/' . $ref ) ? (string) $main : $ref . '/' . $main, $mains ) );
	}

	/**
	 * The plugin something that stays on the copy waits for, as its reason
	 * says (AB_MCP_Transfer_Held): that of its form or popup, that of the
	 * settings, or Elementor.
	 *
	 * @param array|null $why Its reason: lock and facts.
	 * @param string     $ref Its ref, for settings of a plugin.
	 * @return array{ref:string,name:string,files:string[],runs:bool}|null Its folder, its name, the main file the button turns on (none where it is not installed here), and whether it runs by now; null where it waits for none.
	 */
	public static function awaited( $why, $ref = '' ) {
		$form = (string) ( $why['facts']['form'] ?? '' );
		$lock = (string) ( $why['lock'] ?? '' );
		if ( isset( AB_MCP_Sync_Forms::PLUGINS[ $form ] ) && ! isset( $why['facts']['both'] ) ) {
			$name  = AB_MCP_Sync_Forms::PLUGINS[ $form ]['name'];
			$files = self::installed( AB_MCP_Sync_Forms::PLUGINS[ $form ]['files'] );
			$runs  = AB_MCP_Sync_Forms::runs( $form );
		} elseif ( AB_MCP_Sync_Plugin_Settings::LOCK_OFF === $lock ) {
			$name  = AB_MCP_Sync_Plugin_Settings::name( $ref );
			$files = self::installed( null, AB_MCP_Sync_Plugin_Settings::of( $ref )['plugin'] );
			$runs  = AB_MCP_Sync_Plugin_Settings::here( $ref )['runs'];
		} elseif ( 'post:builder_inactive' === $lock ) {
			$name  = 'Elementor';
			$files = self::installed( array( 'elementor/elementor.php' ) );
			$runs  = array() !== self::running( 'elementor' );
		} else {
			return null;
		}
		// With both versions of WPForms here the paid one, which has all of the other.
		$file = (string) end( $files );
		return array(
			'ref'   => false === strpos( $file, '/' ) ? $file : dirname( $file ),
			'name'  => $name,
			'files' => '' === $file ? array() : array( $file ),
			'runs'  => $runs,
		);
	}

	/**
	 * Main files that are installed here: of these, or all of a plugin.
	 *
	 * @param string[]|null $files Main files, as active_plugins holds them; null for all of $ref.
	 * @param string        $ref   As running().
	 * @return string[]
	 */
	private static function installed( $files, $ref = '' ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$all = array_map( 'strval', array_keys( get_plugins() ) );
		// Not kept for this request: a click that makes a plugin here after this turns it on by what WordPress finds then.
		wp_cache_delete( 'plugins', 'plugins' );
		return array_values( null === $files ? array_filter( $all, static fn( string $file ): bool => $file === (string) $ref || 0 === strpos( $file, $ref . '/' ) ) : array_intersect( $files, $all ) );
	}

	/**
	 * Whether the person may turn these main files, and nothing holds them:
	 * none of AlphaBridge itself, and off none that a running plugin says it
	 * needs, as the page Plugins of WordPress does.
	 *
	 * @param string[] $files Main files.
	 * @param bool     $on    On, else off.
	 * @return bool
	 */
	private static function can( array $files, $on ) {
		require_once __DIR__ . '/lifecycle/class-own-files.php';
		foreach ( $files as $file ) {
			if ( ! self::may( $file, $on ) || is_wp_error( AB_MCP_Own_Files::own_file_refusal( WP_PLUGIN_DIR . '/' . $file ) )
				|| ( ! $on && self::needed( $file ) ) ) {
				return false;
			}
		}
		return array() !== $files;
	}

	/**
	 * Whether a plugin that runs here says that it needs this one.
	 *
	 * @param string $file Main file.
	 * @return bool
	 */
	private static function needed( $file ) {
		WP_Plugin_Dependencies::initialize();
		return WP_Plugin_Dependencies::has_active_dependents( $file );
	}

	/**
	 * Whether the person may turn exactly this plugin on or off.
	 *
	 * @param string $file Its main file.
	 * @param bool   $on   On, else off.
	 * @return bool
	 */
	private static function may( $file, $on ) {
		return current_user_can( $on ? 'activate_plugin' : 'deactivate_plugin', (string) $file );
	}

	/**
	 * may() of each main file of a plugin a form names, or of what it names
	 * where none is installed here.
	 *
	 * @param string $ref As running().
	 * @param bool   $on  On, else off.
	 * @return bool
	 */
	public static function may_all( $ref, $on ) {
		$files = self::installed( null, $ref );
		foreach ( array() === $files ? array( (string) $ref ) : $files as $file ) {
			if ( ! self::may( $file, $on ) ) {
				return false;
			}
		}
		return true;
	}

	/* ------------------------------------------------------------ the click */

	/**
	 * Turn a plugin the page names, for AB_MCP_Put_Live::turn_plugin(), under
	 * its lock.
	 *
	 * @param array   $put     put of AB_MCP_Transfer::unpaired().
	 * @param array[] $awaited What the page says something waits for (awaited()).
	 * @param string  $ref     The plugin, as the form names it.
	 * @param bool    $on      On, else off.
	 * @return string|WP_Error|null What the page says once, '' where it says it by itself; null where nothing here names it.
	 */
	public static function turn( array $put, array $awaited, $ref, $on ) {
		$ref   = (string) $ref;
		$waits = $on ? array_column( $awaited, null, 'ref' )[ $ref ] ?? null : null;
		$files = $on ? $waits['files'] ?? $put['turned'][ $ref ] ?? $put['on'][ $ref ] ?? array() : $put['off'][ $ref ] ?? array();
		if ( ! self::can( $files, $on ) ) {
			return null;
		}
		$name = $waits['name'] ?? AB_MCP_Transfer_View::plugin_names( array( $ref ) )[0];
		$said = self::runs_text( $name, null !== $waits );
		if ( ! empty( $waits['runs'] ) ) {
			return $said; // By now, as this site has it: a button of a page from before.
		}
		$fresh = array();
		foreach ( $files as $file ) {
			$done = $on ? self::turn_on( $file, $name, $said, $fresh ) : self::turn_off( $file );
			if ( is_wp_error( $done ) ) {
				return $on ? $done : null;
			}
			if ( $on && empty( $done['already_active'] ) ) {
				$fresh[] = $file;
			}
		}
		return $on ? $said : '';
	}

	/**
	 * @param string $file Main file.
	 * @return array|WP_Error
	 */
	private static function turn_off( $file ) {
		if ( ! class_exists( 'AB_MCP_Tools_Base' ) ) {
			require_once __DIR__ . '/tools/class-tools-base.php';
		}
		require_once __DIR__ . '/tools/class-tools-plugins-themes-manage.php';
		return AB_MCP_Tools_Plugins_Themes_Manage::deactivate_plugin( array( 'plugin' => $file ) );
	}

	/**
	 * Turn a main file on, checked. Where its code ends this request, the
	 * check runs at its end (AB_MCP_Activation_Guard::finish_at_shutdown()),
	 * and what came of it is kept for the page after it.
	 *
	 * @param string   $file  Main file.
	 * @param string   $name  The name of the plugin.
	 * @param string   $runs  What the page says once it runs.
	 * @param string[] $fresh Its other main files this click turned on before.
	 *                        They are off again where this one cannot be on, as
	 *                        what the page says then is about the whole plugin:
	 *                        silently, as the check does it, without their code.
	 * @return array|WP_Error
	 */
	private static function turn_on( $file, $name, $runs, array $fresh ) {
		require_once __DIR__ . '/lifecycle/class-activation-guard.php';
		$ended = true;
		$was   = false;
		$sees  = static function ( $old, $new ) use ( &$was, $file ) {
			$was = $was || in_array( $file, (array) $new, true );
		};
		add_action( 'update_option_active_plugins', $sees, 10, 2 );
		register_shutdown_function(
			static function () use ( &$ended, &$was, $file, $name, $runs, $fresh ) {
				if ( ! $ended ) {
					return;
				}
				$on = in_array( $file, self::running( $file ), true );
				AB_MCP_Transfer::keep_outcome( $on ? $runs : self::failed( $name, $was ) );
				$on || deactivate_plugins( $fresh, true );
			}
		);
		$said  = AB_MCP_Activation_Guard::plugin( $file );
		$ended = false;
		remove_action( 'update_option_active_plugins', $sees, 10 );
		if ( ! is_wp_error( $said ) ) {
			return $said;
		}
		deactivate_plugins( $fresh, true );
		if ( 'ab_mcp_activation_rollback_failed' === $said->get_error_code() ) {
			// It could not be turned off again, and the check says what to do.
			return $said;
		}
		if ( 'ab_mcp_activation_rolled_back' === $said->get_error_code() ) {
			return self::failed( $name, true, self::fatal_of( $said ) );
		}
		// What WordPress says, its first paragraph: the one after it is a link. A refusal of the check is written for an assistant.
		$own = 0 === strpos( (string) $said->get_error_code(), 'ab_mcp_' );
		return self::failed( $name, false, $own ? '' : trim( wp_strip_all_tags( explode( '</p>', $said->get_error_message(), 2 )[0] ) ) );
	}

	/**
	 * The fatal error the check found on the live site with a plugin, with its
	 * file and line; nothing else of what the check says, which is written for
	 * an assistant.
	 *
	 * @param WP_Error $said The answer of AB_MCP_Activation_Guard.
	 * @return string '' where it found none.
	 */
	private static function fatal_of( WP_Error $said ) {
		foreach ( (array) ( ( (array) $said->get_error_data() )['probe']['after']['targets'] ?? array() ) as $row ) {
			if ( 'fatal' === ( $row['result'] ?? null ) && '' !== (string) ( $row['error']['file'] ?? '' ) ) {
				return AB_MCP_Own_Files::summary( array( array( 'logged' => false ) + $row ) );
			}
		}
		return '';
	}

	/**
	 * @param string $name  The name of the plugin.
	 * @param bool   $waits Whether something on the copy waits for it, which the next click takes.
	 * @return string Plain text.
	 */
	public static function runs_text( $name, $waits = false ) {
		/* translators: %s: the name of a plugin. */
		return sprintf( $waits ? self::waits_text() : __( '%s runs on the live site now.', 'alphabridge-mcp' ), $name );
	}

	/** @return string runs_text() of one something waits for, before its name stands in it. */
	private static function waits_text() {
		/* translators: %s: the name of a plugin. «Put this state live» is the button of this page. */
		return __( '%s runs on the live site now. Click Put this state live again.', 'alphabridge-mcp' );
	}

	/**
	 * Whether an answer is runs_text() of a plugin something waits for, so
	 * that the page puts the button of the next click under it.
	 *
	 * @param string $text Plain text.
	 * @return bool
	 */
	public static function waits_in( $text ) {
		$parts = array_map( static fn( string $part ): string => preg_quote( $part, '/' ), explode( '%s', self::waits_text() ) );
		return 1 === preg_match( '/^' . implode( '.+', $parts ) . '\z/su', (string) $text );
	}

	/**
	 * @param string $name  The name of the plugin.
	 * @param bool   $back  Whether it ran and is off again, as the site did not answer with it; else nothing was turned.
	 * @param string $cause What WordPress or the check says of it, '' for nothing.
	 * @return WP_Error With the cause as its data.
	 */
	private static function failed( $name, $back, $cause = '' ) {
		return new WP_Error(
			'ab_mcp_put_live_plugin_failed',
			sprintf(
				$back
					/* translators: %s: the name of a plugin. «Plugins» is the page of wp-admin. */
					? __( '%s could not be turned on, because the live site stopped answering with it. It is off again. Check under Plugins whether it needs an update or another plugin first, then try again.', 'alphabridge-mcp' )
					/* translators: %s: the name of a plugin. «Plugins» is the page of wp-admin. */
					: __( '%s could not be turned on, and nothing changed on the live site. Check under Plugins whether it needs an update or another plugin first, then try again.', 'alphabridge-mcp' ),
				$name
			),
			array( 'cause' => $cause )
		);
	}

	/* ------------------------------------------------------------- the page */

	/**
	 * The button that turns a plugin off which runs here and not on the copy.
	 *
	 * @param string   $ref   The plugin.
	 * @param string[] $files Its main files that run here.
	 * @param bool     $named Whether the button says its name: more than one stands there.
	 * @param string   $at    AT_CARD or AT_LIST.
	 * @return string HTML, escaped; '' where the person cannot.
	 */
	public static function off_button( $ref, array $files, $named, $at ) {
		$name = $named ? AB_MCP_Transfer_View::plugin_names( array( (string) $ref ) )[0] : '';
		/* translators: %s: the name of a plugin. */
		return self::button( $ref, $files, false, $named ? sprintf( __( 'Turn off %s', 'alphabridge-mcp' ), $name ) : __( 'Turn it off on the live site', 'alphabridge-mcp' ), $at );
	}

	/**
	 * The button that turns on a plugin that is off here.
	 *
	 * @param string   $ref   The plugin.
	 * @param string   $name  Its name.
	 * @param string[] $files The main files it turns on; none where it is not installed here.
	 * @param string   $at    AT_CARD or AT_LIST.
	 * @return string HTML, escaped; '' where the person cannot.
	 */
	public static function on_button( $ref, $name, array $files, $at ) {
		/* translators: %s: the name of a plugin. */
		return self::button( $ref, $files, true, sprintf( __( 'Turn on %s', 'alphabridge-mcp' ), $name ), $at );
	}

	/**
	 * That plugins the copy has off are off here as well now, each with the
	 * button that turns it back on.
	 *
	 * @param array<string,string[]> $turned turned of put.
	 * @param string                 $at     AT_CARD or AT_LIST.
	 * @param bool                   $button Whether with the button; else it only says so.
	 * @return string HTML, escaped; '' for none.
	 */
	public static function turned_html( array $turned, $at, $button = true ) {
		$html = '';
		foreach ( $turned as $ref => $files ) {
			/* translators: %s: the name of a plugin. */
			$text  = sprintf( __( '%s is off on the live site now.', 'alphabridge-mcp' ), AB_MCP_Transfer_View::plugin_names( array( (string) $ref ) )[0] );
			$html .= '<p class="ab-direct__status">' . esc_html( $text ) . '</p>' . ( $button ? self::button( (string) $ref, $files, true, __( 'Turn it back on', 'alphabridge-mcp' ), $at ) : '' );
		}
		return $html;
	}

	/**
	 * The form of a button: its nonce is bound to the plugin and the direction.
	 *
	 * @param string   $ref   The plugin.
	 * @param string[] $files Its main files.
	 * @param bool     $on    On, else off.
	 * @param string   $label What it says.
	 * @param string   $at    AT_CARD or AT_LIST.
	 * @return string HTML, escaped; '' where the person cannot.
	 */
	private static function button( $ref, array $files, $on, $label, $at ) {
		if ( ! self::can( $files, $on ) ) {
			return '';
		}
		$html = '<form method="post" class="ab-turn-plugin" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( self::nonce( $ref, $on ), '_wpnonce', true, false );
		foreach ( array( 'action' => 'ab_mcp_' . self::ACTION, 'plugin' => $ref, 'turn' => $on ? 'on' : 'off', 'at' => $at ) as $field => $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( $field ) . '" value="' . esc_attr( $value ) . '">';
		}
		return $html . '<button class="ab-btn ab-btn--ghost ab-btn--sm">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * The action the nonce of a form is made for.
	 *
	 * @param string $ref The plugin.
	 * @param bool   $on  On, else off.
	 * @return string
	 */
	public static function nonce( $ref, $on ) {
		return 'ab_mcp_' . self::ACTION . ( $on ? '_on_' : '_off_' ) . $ref;
	}
}
