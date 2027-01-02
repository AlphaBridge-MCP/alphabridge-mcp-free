<?php
/**
 * A must-use plugin a case puts into this site and into its staging copy
 * (OwnCopyAddressesTest): it loads before AlphaBridge, and each form posted to
 * a page is noted in the options of the WordPress that takes it, as a plugin
 * for forms does, on plugins_loaded and on init, from what came in and not
 * from $_POST, which can be changed meanwhile. A request can have the rules
 * of the addresses written anew (it_flush) or ask for what the takeover reads
 * here (it_lines).
 *
 * @package AlphaBridge_MCP
 */

foreach ( array( 'plugins_loaded', 'init' ) as $ab_it_hook ) {
	add_action(
		$ab_it_hook,
		static function () use ( $ab_it_hook ) {
			foreach ( array( 'it_took_' => filter_input( INPUT_POST, 'it_form' ), 'it_added_' => filter_input( INPUT_GET, 'it_add' ) ) as $name => $value ) {
				if ( null !== $value ) {
					add_option( $name . bin2hex( random_bytes( 8 ) ), $ab_it_hook . ' ' . ( 'it_took_' === $name ? $_SERVER['REQUEST_METHOD'] . ' ' : '' ) . $value, '', false );
				}
			}
		}
	);
}

// An address a plugin puts behind a page, as a shop has /my-account/orders/.
add_action(
	'init',
	static function () {
		add_rewrite_endpoint( 'it-orders', EP_PAGES );
	}
);
add_action(
	'wp',
	static function ( $wp ) {
		if ( isset( $wp->query_vars['it-orders'] ) ) {
			header( 'X-It-Orders: [' . $wp->query_vars['it-orders'] . ']' );
		}
	}
);

// A plugin for languages, where the option names one.
add_filter(
	'home_url',
	static function ( $url, $path ) {
		$language = '/' === $path ? (string) get_option( 'it_language' ) : '';
		return '' === $language ? $url : $url . $language . '/';
	},
	10,
	2
);

// A theme that sends its page in parts (it_parts).
add_action(
	'wp_footer',
	static function () {
		if ( isset( $_GET['it_parts'] ) ) {
			echo '<script>var ';
			ob_flush();
			echo "it = '<a href=\"/contact/\">a</a>';</script>";
		}
	}
);

add_action(
	'wp_loaded',
	static function () {
		if ( isset( $_GET['it_flush'] ) ) {
			flush_rewrite_rules();
		}
		if ( ! isset( $_GET['it_lines'] ) ) {
			return;
		}
		require_once AB_MCP_DIR . 'includes/sync/class-sync-inventory.php';
		require_once AB_MCP_DIR . 'includes/sync/class-sync-export.php';
		$lines  = array();
		$cursor = null;
		$copy   = ABSPATH . 'staging/wp-config.php';
		$its    = untrailingslashit( home_url() ) . ( is_file( $copy ) ? '/staging' : '' );
		do {
			$read = AB_MCP_Sync_Inventory::run( AB_MCP_Sync_Inventory::source( array( $its, dirname( $its ) ), 60 ), $cursor );
			if ( is_wp_error( $read ) ) {
				$lines = array( 'error' => $read->get_error_message() );
				break;
			}
			foreach ( $read['objects'] as $object ) {
				$line = AB_MCP_Sync_Export::line( $object );
				$lines[ $line['kind'] . '|' . ( $line['subtype'] ?? '' ) . '|' . $line['ref'] ] = md5( (string) wp_json_encode( $line ) );
			}
			$cursor = $read['cursor'];
		} while ( null !== $cursor );
		header( 'Content-Type: application/json' );
		echo wp_json_encode( $lines );
		exit;
	}
);
