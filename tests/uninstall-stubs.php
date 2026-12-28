<?php
/**
 * What uninstall.php needs beyond the bootstrap: the uploads folder of the
 * site, where the undo snapshots lie, the call that deletes a file, and the
 * one that deletes a user option of every account.
 *
 * @package AlphaBridge_MCP
 */

if ( ! function_exists( 'wp_upload_dir' ) ) {
	function wp_upload_dir( $time = null, $create_dir = true, $refresh_cache = false ) {
		return array(
			'basedir' => $GLOBALS['ab_test_upload_basedir'] ?? sys_get_temp_dir() . '/ab-mcp-uploads-' . getmypid(),
			'baseurl' => 'https://example.test/wp-content/uploads',
			'error'   => false,
		);
	}
}

// Network options and WP-Cron events of the update tools (free since 4.11.0).
if ( ! function_exists( 'delete_site_option' ) ) {
	function delete_site_option( $name ) {
		unset( $GLOBALS['ab_test_site_options'][ $name ] );
		return true;
	}
}

if ( ! function_exists( 'update_site_option' ) ) {
	function update_site_option( $name, $value ) {
		$GLOBALS['ab_test_site_options'][ $name ] = $value;
		return true;
	}
}

if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) {
	function wp_clear_scheduled_hook( $hook ) {
		$GLOBALS['ab_test_cleared_hooks'][] = array( (string) $hook, (int) ( $GLOBALS['ab_test_blog'] ?? 1 ) );
		return 1;
	}
}

// As WordPress has it (wp-includes/functions.php).
if ( ! function_exists( '_cleanup_header_comment' ) ) {
	function _cleanup_header_comment( $str ) {
		return trim( preg_replace( '/\s*(?:\*\/|\?>).*/', '', $str ) );
	}
}

if ( ! function_exists( 'wp_delete_file' ) ) {
	function wp_delete_file( $file ) {
		@unlink( $file );
	}
}

/** The table prefix of the current site: wp_ on the first, wp_2_ on the second. */
function ab_test_blog_prefix(): string {
	return 1 === $GLOBALS['ab_test_blog'] ? 'wp_' : 'wp_' . $GLOBALS['ab_test_blog'] . '_';
}

if ( ! function_exists( 'delete_metadata' ) ) {
	/**
	 * As WordPress for the one call uninstall.php makes: a user option of the
	 * current site (its table prefix leads the key), of every account.
	 */
	function delete_metadata( $meta_type, $object_id, $meta_key, $meta_value = '', $delete_all = false ) {
		$prefix = ab_test_blog_prefix();
		if ( 'user' !== $meta_type || ! $delete_all || 0 !== strpos( (string) $meta_key, $prefix ) ) {
			return false;
		}
		foreach ( array_keys( $GLOBALS['ab_test_user_options'][ $GLOBALS['ab_test_blog'] ] ?? array() ) as $user ) {
			unset( $GLOBALS['ab_test_user_options'][ $GLOBALS['ab_test_blog'] ][ $user ][ substr( (string) $meta_key, strlen( $prefix ) ) ] );
		}
		return true;
	}
}
