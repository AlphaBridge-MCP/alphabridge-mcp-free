<?php
/**
 * The widgets WordPress took out of the areas of this site by itself. Where
 * the plugin or theme of a widget is not active, WordPress drops it from its
 * area as somebody opens the widgets screen or switches the theme
 * (retrieve_widgets()), and keeps its settings; once its plugin is active
 * again, it lays it with the inactive widgets. A person who removes a widget
 * leaves it there as well, so nothing stored tells the two apart: noted
 * where WordPress does it. The staging copy says these widgets with its
 * areas (area() of AB_MCP_Sync_Kind_Widget_Area), and they stay on the live
 * site (AB_MCP_Sync_Decision::operation_locks()).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-widget-times.php';

/**
 * Class AB_MCP_Sync_Widget_Struck
 */
final class AB_MCP_Sync_Widget_Struck {

	/** The row, not autoloaded: the ids of these widgets. */
	const OPTION = 'ab_mcp_widgets_struck';

	/**
	 * The lists of the widgets were stored (update_option_sidebars_widgets).
	 * Noted is a widget that stood in an area and stands in no list now, whose
	 * settings are there and whose type is not registered in this request; one
	 * a person removes is registered, or its settings are gone. Of a type of
	 * WordPress itself none is. A note goes with the widget back in an area,
	 * or with its settings. On every site, for a copy may be made of it later;
	 * not in a step of a takeover. Whatever fails here is left: the widgets are
	 * saved.
	 *
	 * @param mixed $old The lists before.
	 * @param mixed $new The lists now.
	 */
	public static function stored( $old, $new ) {
		global $wpdb;
		// As AB_MCP_Sync_Widget_Times::stored(): a database that refuses a row says nothing to the person.
		$quiet = is_object( $wpdb ) && method_exists( $wpdb, 'suppress_errors' ) ? $wpdb->suppress_errors( true ) : null;
		try {
			if ( class_exists( 'AB_MCP_Sync_Guard', false ) && AB_MCP_Sync_Guard::$owner ) {
				return;
			}
			$noted = self::noted();
			$out   = array_diff( self::listed( (array) $old, true ), self::listed( (array) $new, false ) );
			$out   = array_filter( $out, static fn( string $id ): bool => ! isset( $GLOBALS['wp_registered_widgets'][ $id ] ) && self::foreign( $id ) );
			$now   = array_diff( array_unique( array_merge( $noted, $out ) ), self::listed( (array) $new, true ) );
			$now   = array_values( array_filter( $now, array( __CLASS__, 'has_settings' ) ) );
			if ( $now !== $noted ) {
				update_option( self::OPTION, $now, false );
			}
		} catch ( Throwable $e ) {
			unset( $e );
		} finally {
			if ( null !== $quiet ) {
				$wpdb->suppress_errors( $quiet );
			}
		}
	}

	/**
	 * The classic widgets screen opens (sidebar_admin_setup, which it does
	 * before it reads the lists): on a staging copy a noted widget whose type
	 * is registered again and that is in no list goes to the inactive ones,
	 * where the person finds it. The block screen and the Customizer have
	 * WordPress do that; the classic screen has it only where the theme was
	 * switched before (retrieve_widgets() returns early else). Never into an
	 * area, and never on the live site.
	 */
	public static function classic_screen() {
		if ( 'widgets.php' !== ( $GLOBALS['pagenow'] ?? null ) || wp_use_widgets_block_editor() || AB_MCP_Staging::ROLE_STAGING !== ( AB_MCP_Staging::record()['role']['value'] ?? null ) ) {
			return;
		}
		$lists = get_option( 'sidebars_widgets', array() );
		$lost  = is_array( $lists ) ? array_diff( self::noted(), self::listed( $lists, false ) ) : array();
		$lost  = array_filter( $lost, static fn( string $id ): bool => isset( $GLOBALS['wp_registered_widgets'][ $id ] ) && self::has_settings( $id ) );
		if ( array() !== $lost ) {
			$lists['wp_inactive_widgets'] = array_merge( array_values( $lost ), (array) ( $lists['wp_inactive_widgets'] ?? array() ) );
			wp_set_sidebars_widgets( $lists );
			// The screen reads the lists of the request.
			wp_get_sidebars_widgets();
		}
	}

	/**
	 * The ids in these lists.
	 *
	 * @param array $lists As sidebars_widgets has them.
	 * @param bool  $areas Only those in an area of a theme.
	 * @return string[]
	 */
	public static function listed( array $lists, $areas ) {
		$out = array();
		foreach ( $lists as $name => $ids ) {
			if ( is_array( $ids ) && ( ! $areas || AB_MCP_Sync_Widget_Times::area( $name ) ) ) {
				$out = array_merge( $out, array_map( 'strval', array_values( array_filter( $ids, 'is_scalar' ) ) ) );
			}
		}
		return $out;
	}

	/**
	 * Whether a widget is one of a plugin or theme: WordPress takes none of
	 * its own types out.
	 *
	 * @param string $id Its id.
	 * @return bool
	 */
	public static function foreign( $id ) {
		require_once __DIR__ . '/class-sync-refs.php';
		return 1 === preg_match( '/^(.+)-\d+\z/', (string) $id, $m ) && ! in_array( $m[1], AB_MCP_Sync_Refs::CORE_WIDGETS, true );
	}

	/**
	 * Whether the type of a widget of this site is one of the theme that runs
	 * here, or of its parent: by the file its code is in.
	 *
	 * @param string $id Its id.
	 * @return bool
	 */
	public static function of_theme( $id ) {
		return self::code_in( $id, array( get_stylesheet_directory(), get_template_directory() ) );
	}

	/**
	 * The widgets of this site whose type still runs here after a click: it
	 * is registered now, and not by a plugin the click turns off or deletes,
	 * as a person did on the staging site. Any other shows nothing here then,
	 * so nobody is told that it stays: it goes with its area, as one a person
	 * removed.
	 *
	 * @param array[] $units The entries of the environment (AB_MCP_Sync_Env::compare()).
	 * @return string[] Their ids.
	 */
	public static function running( array $units ) {
		$off = array();
		foreach ( $units as $unit ) {
			$action = $unit['action'] ?? null;
			$turned = in_array( $action, array( 'switch', 'take_over' ), true ) && 'changed_on_staging' === ( $unit['parts']['activation'] ?? null ) && array() !== array_diff( (array) ( $unit['live']['active'] ?? array() ), (array) ( $unit['staging']['active'] ?? array() ) );
			if ( 'plugin' === ( $unit['subtype'] ?? null ) && ( $turned || 'remove' === $action ) ) {
				$off[] = WP_PLUGIN_DIR . '/' . $unit['ref'];
			}
		}
		return array_values( array_filter( array_map( 'strval', array_keys( (array) ( $GLOBALS['wp_registered_widgets'] ?? array() ) ) ), static fn( string $id ): bool => ! self::code_in( $id, $off ) ) );
	}

	/**
	 * Whether the code of the type of a widget of this site is one of these
	 * files or lies in one of these folders.
	 *
	 * @param string   $id    Its id.
	 * @param string[] $paths The files and folders.
	 * @return bool
	 */
	private static function code_in( $id, array $paths ) {
		$callback = $GLOBALS['wp_registered_widgets'][ $id ]['callback'] ?? null;
		try {
			$code = is_array( $callback ) ? new ReflectionClass( $callback[0] ) : new ReflectionFunction( $callback );
			$file = (string) realpath( (string) $code->getFileName() );
		} catch ( Throwable $e ) {
			return false;
		}
		foreach ( array_filter( array_map( 'realpath', $paths ) ) as $path ) {
			if ( $file === $path || 0 === strpos( $file, $path . DIRECTORY_SEPARATOR ) ) {
				return true;
			}
		}
		return false;
	}

	/** @return string[] The ids noted. */
	private static function noted() {
		return array_values( array_filter( (array) get_option( self::OPTION, array() ), 'is_string' ) );
	}

	/**
	 * Whether the settings of a widget are stored.
	 *
	 * @param string $id Its id.
	 * @return bool
	 */
	private static function has_settings( $id ) {
		$at = (int) strrpos( $id, '-' );
		return isset( ( (array) get_option( 'widget_' . substr( $id, 0, $at ) ) )[ (int) substr( $id, $at + 1 ) ] );
	}
}
