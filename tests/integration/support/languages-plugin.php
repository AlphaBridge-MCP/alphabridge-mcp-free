<?php
/**
 * Plugin Name: AB IT Sprachen
 * Version: 1.0.0
 *
 * A stand-in of a language plugin for the tests of «Put this state live»
 * (PutLiveLanguagesTest): what this plugin asks WPML and Polylang, the rows
 * each keeps, and the language each gives whatever is made without one; and
 * the version and the page of the settings of TranslatePress.
 * The option ab_it_languages says which of them (is), the main language
 * (main), all of them (all), the one the admin bar is set to (now) and one a
 * new object gets whatever anyone asks (force).
 */

defined( 'ABSPATH' ) || exit;

function ab_it_languages( $name ) {
	return ( (array) get_option( 'ab_it_languages' ) )[ $name ] ?? null;
}

if ( 'wpml' === ab_it_languages( 'is' ) ) {
	define( 'ICL_SITEPRESS_VERSION', '4.7.0' );
	$GLOBALS['ab_it_language_now'] = null;
	add_filter( 'wpml_default_language', static fn() => ab_it_languages( 'main' ) );
	add_filter( 'wpml_active_languages', static fn() => array_fill_keys( ab_it_languages( 'all' ), array() ) );
	add_filter( 'wpml_current_language', static fn() => $GLOBALS['ab_it_language_now'] ?? ab_it_languages( 'now' ) ?? ab_it_languages( 'main' ) );
	add_action(
		'wpml_switch_language',
		static function ( $code = null ): void {
			$GLOBALS['ab_it_language_now'] = $code;
		}
	);
	$ab_it_row = static function ( string $type, int $id, $code ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'icl_translations';
		if ( null === $wpdb->get_var( $wpdb->prepare( "SELECT translation_id FROM `$table` WHERE element_type = %s AND element_id = %d", $type, $id ) ) ) {
			$wpdb->insert( $table, array( 'element_type' => $type, 'element_id' => $id, 'trid' => 1 + (int) $wpdb->get_var( "SELECT MAX(trid) FROM `$table`" ), 'language_code' => ab_it_languages( 'force' ) ?? $code ) );
		}
	};
	add_action(
		'save_post',
		static function ( $id, $post ) use ( $ab_it_row ): void {
			if ( in_array( $post->post_type, array( 'page', 'post', 'wp_block' ), true ) ) {
				$ab_it_row( 'post_' . $post->post_type, (int) $id, apply_filters( 'wpml_new_post_language', apply_filters( 'wpml_current_language', null ), $id ) );
			}
		},
		10,
		2
	);
	add_action(
		'created_term',
		static function ( $id, $ttid, $taxonomy ) use ( $ab_it_row ): void {
			if ( 'category' === $taxonomy ) {
				$ab_it_row( 'tax_category', (int) $ttid, apply_filters( 'wpml_current_language', null ) );
			}
		},
		10,
		3
	);
}

if ( 'translatepress' === ab_it_languages( 'is' ) ) {
	define( 'TRP_PLUGIN_VERSION', '3.4.5' );
	add_action( 'admin_menu', static fn() => add_options_page( 'TranslatePress', 'TranslatePress', 'manage_options', 'translate-press', '__return_empty_string' ) );
}

if ( 'polylang' === ab_it_languages( 'is' ) ) {
	add_action(
		'init',
		static function (): void {
			foreach ( array( 'language' => 'page', 'post_translations' => 'page', 'term_language' => 'term', 'term_translations' => 'term' ) as $taxonomy => $type ) {
				register_taxonomy( $taxonomy, $type, array( 'public' => false, 'label' => $taxonomy ) );
			}
		},
		0
	);
	add_action( 'admin_menu', static fn() => add_menu_page( 'Languages', 'Languages', 'manage_options', 'mlang', '__return_empty_string' ) );
	function pll_default_language() {
		return ab_it_languages( 'main' );
	}
	function pll_languages_list() {
		return ab_it_languages( 'all' );
	}
	function pll_is_translated_post_type( $type ) {
		return in_array( $type, array( 'page', 'post', 'wp_block' ), true );
	}
	function pll_is_translated_taxonomy( $taxonomy ) {
		return in_array( $taxonomy, array( 'category', 'post_tag' ), true );
	}
	function pll_set_post_language( $id, $code ) {
		return is_array( wp_set_object_terms( $id, $code, 'language' ) );
	}
	function pll_get_term_language( $id ) {
		$code = wp_get_object_terms( $id, 'term_language', array( 'fields' => 'slugs' ) )[0] ?? '';
		return '' === $code ? false : substr( $code, 4 );
	}
	function pll_set_term_language( $id, $code ) {
		return is_array( wp_set_object_terms( $id, 'pll_' . $code, 'term_language' ) );
	}
	add_action(
		'save_post',
		static function ( $id, $post ): void {
			if ( pll_is_translated_post_type( $post->post_type ) && array() === wp_get_object_terms( $id, 'language' ) ) {
				pll_set_post_language( $id, ab_it_languages( 'force' ) ?? ab_it_languages( 'now' ) ?? ab_it_languages( 'main' ) );
			}
		},
		10,
		2
	);
	add_action(
		'created_term',
		static function ( $id, $ttid, $taxonomy ): void {
			if ( pll_is_translated_taxonomy( $taxonomy ) && ! pll_get_term_language( $id ) ) {
				pll_set_term_language( $id, ab_it_languages( 'force' ) ?? ab_it_languages( 'now' ) ?? ab_it_languages( 'main' ) );
			}
		},
		10,
		3
	);
}
