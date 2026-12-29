<?php
/**
 * What the takeover asks of WPForms 2.0.6, without the plugin: whether it is
 * its paid version, the right to a form, which a post of its type gives
 * nobody, and its settings. Until a test says otherwise ($pro) it is the paid one, whose forms
 * the takeover leaves alone.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'wpforms' ) ) {
	final class AB_MCP_IT_WPForms {

		/** @var bool */
		public static $pro = true;

		/** @var string[] The rights WPForms gives nobody here, by its names. */
		public static $refused = array();

		public function is_pro() {
			return self::$pro;
		}

		/** Its type of post as it registers it: with rights nobody has (map_meta_cap). */
		public static function type() {
			register_post_type( 'wpforms', array( 'public' => false, 'capability_type' => 'wpforms_form', 'map_meta_cap' => false ) );
		}
	}

	function wpforms() {
		static $plugin;
		return $plugin ??= new AB_MCP_IT_WPForms();
	}

	function wpforms_current_user_can( $caps, $id = 0 ) {
		return current_user_can( 'manage_options' ) && ! in_array( $caps, AB_MCP_IT_WPForms::$refused, true );
	}

	/** One of its settings (Email: «Carbon Copy» is email-carbon-copy). */
	function wpforms_setting( $key, $default_value = false ) {
		return ( (array) get_option( 'wpforms_settings', array() ) )[ $key ] ?? $default_value;
	}
}
