<?php
/**
 * A must-use plugin a case puts into the folder of a staging copy: what the
 * copy runs with, as JSON, for a request that asks (it_probe). Of secrets it
 * says only whether, never what.
 *
 * @package AlphaBridge_MCP
 */

$GLOBALS['ab_it_header'] = array() !== preg_grep( '/AB_MCP_COPY/', array_keys( $_SERVER ) );

// The server of these sites gives no index.php for a folder, where this would lead.
add_filter( 'redirect_canonical', '__return_false' );

add_action(
	'it_due',
	static function () {
		update_option( 'it_ran', 'yes' );
	}
);

add_action(
	'init',
	static function () {
		global $wpdb;
		if ( ! isset( $_GET['it_probe'] ) ) {
			return;
		}
		$failed = array();
		foreach ( array( 'auth_cookie_malformed', 'auth_cookie_expired', 'auth_cookie_bad_username', 'auth_cookie_bad_hash', 'auth_cookie_bad_session_token' ) as $hook ) {
			add_action(
				$hook,
				static function () use ( $hook, &$failed ) {
					$failed[] = $hook;
				}
			);
		}
		$says = array(
			'prefix'      => $wpdb->prefix,
			'siteurl'     => get_option( 'siteurl' ),
			'home'        => get_option( 'home' ),
			'environment' => wp_get_environment_type(),
			'ssl'         => is_ssl(),
			'dropin'      => defined( 'IT_DROPIN' ) || wp_using_ext_object_cache(),
			'header'      => $GLOBALS['ab_it_header'],
			'content'     => str_replace( ABSPATH, '', WP_CONTENT_DIR ),
			'content_url' => content_url(),
			'mu_plugins'  => str_replace( ABSPATH, '', WPMU_PLUGIN_DIR ),
			'folder'      => basename( ABSPATH ),
			'cookie'      => isset( $_POST['cookie'] ) ? array( (bool) wp_validate_auth_cookie( (string) $_POST['cookie'], 'logged_in' ), $failed ) : null,
			'constants'   => array(),
		);
		foreach ( explode( ',', (string) ( $_GET['constants'] ?? '' ) ) as $name ) {
			$says['constants'][ $name ] = defined( $name ) ? constant( $name ) : null;
		}
		header( 'Content-Type: application/json' );
		echo json_encode( $says );
		exit;
	}
);
