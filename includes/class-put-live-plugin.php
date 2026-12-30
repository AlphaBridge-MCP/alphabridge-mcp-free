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
 * here, with the button that turns it back on.
 *
 * Nothing else is turned over this way: the form names a plugin and a
 * direction, and turn() takes only what the comparison names now for that
 * direction (named()). Off goes as the tool wp_deactivate_plugin does it, on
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

	/** The action of its form (admin-post.php), and the beginning of its nonce. */
	const ACTION = 'ab_mcp_put_live_plugin';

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
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$files = array_map( static fn( $main ): string => (string) $main === (string) $ref && ! is_dir( WP_PLUGIN_DIR . '/' . $ref ) ? (string) $main : $ref . '/' . $main, $mains );
		return array_values( array_intersect( $files, array_map( 'strval', array_keys( get_plugins() ) ) ) );
	}

	/**
	 * The plugins the page names with a button for one direction, each with
	 * the main files it turns.
	 *
	 * @param array $put put of AB_MCP_Transfer::unpaired().
	 * @param bool  $on  Turned on, else off.
	 * @return array<string,string[]>
	 */
	private static function named( array $put, $on ) {
		return (array) ( $put[ $on ? 'turned' : 'off' ] ?? array() );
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
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$files = array_filter( array_map( 'strval', array_keys( get_plugins() ) ), static fn( string $file ): bool => $file === (string) $ref || 0 === strpos( $file, $ref . '/' ) );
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
	 * @param array  $put As named().
	 * @param string $ref The plugin, as the form names it.
	 * @param bool   $on  On, else off.
	 * @return string|WP_Error|null What the page says once, '' where it says it by itself; null where nothing here names it.
	 */
	public static function turn( array $put, $ref, $on ) {
		$files = self::named( $put, $on )[ (string) $ref ] ?? array();
		if ( ! self::can( $files, $on ) ) {
			return null;
		}
		$name = AB_MCP_Transfer_View::plugin_names( array( (string) $ref ) )[0];
		foreach ( $files as $file ) {
			$said = $on ? self::turn_on( $file, $name ) : self::turn_off( $file );
			if ( is_wp_error( $said ) ) {
				return $said;
			}
		}
		return $on ? self::runs_text( $name ) : '';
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
	 * @param string $file Main file.
	 * @param string $name The name of the plugin.
	 * @return array|WP_Error
	 */
	private static function turn_on( $file, $name ) {
		require_once __DIR__ . '/lifecycle/class-activation-guard.php';
		$back = false;
		register_shutdown_function(
			static function () use ( &$back, $file, $name ) {
				if ( ! $back ) {
					AB_MCP_Transfer::keep_outcome( in_array( $file, self::running( $file ), true ) ? self::runs_text( $name ) : self::failed( $name ) );
				}
			}
		);
		$said = AB_MCP_Activation_Guard::plugin( $file );
		$back = true;
		if ( is_wp_error( $said ) && in_array( $said->get_error_code(), array( 'ab_mcp_activation_rolled_back', 'ab_mcp_activation_threw' ), true ) ) {
			return self::failed( $name, $said->get_error_message() );
		}
		// Any other refusal says itself why, and that nothing changed.
		return is_wp_error( $said ) ? new WP_Error( $said->get_error_code(), trim( wp_strip_all_tags( $said->get_error_message() ) ) ) : $said;
	}

	/**
	 * @param string $name The name of the plugin.
	 * @return string Plain text.
	 */
	private static function runs_text( $name ) {
		/* translators: %s: the name of a plugin. */
		return sprintf( __( '%s runs on the live site now.', 'alphabridge-mcp' ), $name );
	}

	/**
	 * @param string $name  The name of the plugin.
	 * @param string $cause What the check says, '' for nothing.
	 * @return WP_Error With the cause as its data.
	 */
	private static function failed( $name, $cause = '' ) {
		return new WP_Error(
			'ab_mcp_put_live_plugin_failed',
			/* translators: %s: the name of a plugin. «Plugins» is the page of wp-admin. */
			sprintf( __( '%s could not be turned on, because the live site stopped answering with it. It is off again. Check under Plugins whether it needs an update or another plugin first, then try again.', 'alphabridge-mcp' ), $name ),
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
	 * That plugins the copy has off are off here as well now, each with the
	 * button that turns it back on.
	 *
	 * @param array<string,string[]> $turned turned of put.
	 * @param string                 $at     AT_CARD or AT_LIST.
	 * @return string HTML, escaped; '' for none.
	 */
	public static function turned_html( array $turned, $at ) {
		$html = '';
		foreach ( $turned as $ref => $files ) {
			/* translators: %s: the name of a plugin. */
			$text  = sprintf( __( '%s is off on the live site now.', 'alphabridge-mcp' ), AB_MCP_Transfer_View::plugin_names( array( (string) $ref ) )[0] );
			$html .= '<p class="ab-direct__status">' . esc_html( $text ) . '</p>' . self::button( (string) $ref, $files, true, __( 'Turn it back on', 'alphabridge-mcp' ), $at );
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
		foreach ( array( 'action' => self::ACTION, 'plugin' => $ref, 'turn' => $on ? 'on' : 'off', 'at' => $at ) as $field => $value ) {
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
		return self::ACTION . ( $on ? '_on_' : '_off_' ) . $ref;
	}
}
