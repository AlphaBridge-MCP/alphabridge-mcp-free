<?php
/**
 * The languages of this site, and what of the copy keeps its own on it.
 *
 * A language plugin (Polylang, WPML) gives whatever is made on this site a
 * language: the main one, or the one chosen in the admin bar. So a new page or
 * category of the copy arrives here in the right language only where that is the
 * main one of this site; any other stays on the copy, with its reason (WHY).
 *
 * WHAT RUNS HERE this site says itself (here()). Polylang is asked first, for
 * it answers the filters of WPML as well; where both run, nobody can tell.
 * The copy is never asked for its plugin: the language of each of its objects
 * is in its identity, read from the rows of the plugin, also where that is off
 * there (AB_MCP_Sync_Identity::language()).
 *
 * Images go as before: a visitor sees no language of theirs.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-rows.php';

/**
 * Class AB_MCP_Sync_Languages
 */
final class AB_MCP_Sync_Languages {

	/** The lock of what is new and would not have its language here. */
	const LOCK = '*:language';

	/** The lock of what is on both sites, in another language on each. */
	const LOCK_APART = '*:language_apart';

	/** The kinds whose new objects are asked for their language. */
	const KINDS = array( 'post', 'term' );

	/** The terms Polylang keeps its languages and translations in: its own, no change of a person. */
	const TAXONOMIES = array( 'language', 'post_translations', 'term_language', 'term_translations' );

	/** Why one stays: this site has its language, but it is not the main one; no language plugin runs here; the one that runs does not have it; its language, or what runs here, is not clear; it has another language on each site. */
	const OTHER   = 'other';
	const OFF     = 'off';
	const MISSING = 'missing';
	const UNCLEAR = 'unclear';
	const APART   = 'apart';

	/** The plugins. */
	const POLYLANG = 'polylang';
	const WPML     = 'wpml';

	/**
	 * How this site stands with its languages now.
	 *
	 * @return array{runs:string,main:string,all:string[]} runs: one of the plugins, '' for none, ? where both run.
	 */
	public static function here() {
		$main = function_exists( 'pll_default_language' ) ? pll_default_language() : '';
		$wpml = defined( 'ICL_SITEPRESS_VERSION' ) ? apply_filters( 'wpml_default_language', null ) : ''; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a filter of WPML.
		$is   = static fn( $code ): bool => is_string( $code ) && '' !== $code;
		if ( $is( $main ) ) {
			return array(
				'runs' => $is( $wpml ) ? '?' : self::POLYLANG,
				'main' => self::code( $main ),
				'all'  => array_map( array( __CLASS__, 'code' ), array_values( array_filter( function_exists( 'pll_languages_list' ) ? (array) pll_languages_list() : array(), $is ) ) ),
			);
		}
		return array(
			'runs' => $is( $wpml ) ? self::WPML : '',
			'main' => $is( $wpml ) ? self::code( $wpml ) : '',
			'all'  => $is( $wpml ) ? array_map( array( __CLASS__, 'code' ), array_keys( (array) apply_filters( 'wpml_active_languages', null ) ) ) : array(), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a filter of WPML.
		);
	}

	/**
	 * A language as its plugin names it, to compare it: Polylang writes that of
	 * a category with pll_ before it, that of a page without.
	 *
	 * @param mixed $code The language.
	 * @return string
	 */
	public static function code( $code ) {
		$code = strtolower( (string) $code );
		return 0 === strpos( $code, 'pll_' ) ? substr( $code, 4 ) : $code;
	}

	/**
	 * Why a new object of the copy stays there for its language.
	 *
	 * @param array  $line    Its line: identity, with language where it has one.
	 * @param string $kind    Its kind.
	 * @param string $subtype Its type or taxonomy.
	 * @param array  $here    here().
	 * @return string|null One of the reasons; null where it goes.
	 */
	public static function why( array $line, $kind, $subtype, array $here ) {
		if ( ! in_array( $kind, self::KINDS, true ) ) {
			return null;
		}
		$code = self::code( $line['identity']['language'] ?? '' );
		if ( '?' === $code || '?' === $here['runs'] ) {
			return self::UNCLEAR;
		}
		if ( '' === $code ) {
			return self::translates( $kind, $subtype, $here['runs'] ) ? self::UNCLEAR : null;
		}
		if ( '' === $here['runs'] ) {
			$site = strtolower( str_replace( '_', '-', get_locale() ) );
			return in_array( $code, array( $site, explode( '-', $site )[0] ), true ) ? null : self::OFF;
		}
		if ( $code === $here['main'] ) {
			return null;
		}
		return in_array( $code, $here['all'], true ) ? self::OTHER : self::MISSING;
	}

	/**
	 * Whether an object has another language on each of the two sites: then the
	 * change of one would be written over the translation of the other. Where a
	 * side names none, or more than one, it goes as before; a page, a post or
	 * an image where Polylang runs stays anyway, and this would promise more.
	 *
	 * @param mixed  $there The language on the staging site.
	 * @param mixed  $now   That here.
	 * @param string $kind  Kind of the object.
	 * @param array  $here  here().
	 * @return bool
	 */
	public static function apart( $there, $now, $kind, array $here ) {
		$codes = array( self::code( $there ), self::code( $now ) );
		return in_array( $kind, array( 'post', 'attachment', 'term' ), true ) && array() === array_intersect( $codes, array( '', '?' ) ) && $codes[0] !== $codes[1]
			&& ( 'term' === $kind || ! in_array( $here['runs'], array( self::POLYLANG, '?' ), true ) );
	}

	/**
	 * Whether the plugin that runs here gives objects of a type a language:
	 * Polylang says so; of WPML a row of that type does.
	 *
	 * @param string $kind    post or term.
	 * @param string $subtype The type or taxonomy.
	 * @param string $runs    The plugin; '' for none.
	 * @return bool
	 */
	public static function translates( $kind, $subtype, $runs ) {
		global $wpdb;
		if ( self::POLYLANG === $runs ) {
			$ask = 'term' === $kind ? 'pll_is_translated_taxonomy' : 'pll_is_translated_post_type';
			return function_exists( $ask ) && (bool) $ask( $subtype );
		}
		if ( self::WPML !== $runs || false === AB_MCP_Sync_Rows::wpml_table() ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- the table of WPML (wpml_table()).
		$row = $wpdb->get_var( $wpdb->prepare( "SELECT element_id FROM `{$wpdb->prefix}icl_translations` WHERE element_type = %s LIMIT 1", ( 'term' === $kind ? 'tax_' : 'post_' ) . $subtype ) );
		// A table that does not read says nothing: then it stays.
		return null !== $row || '' !== (string) $wpdb->last_error;
	}

	/**
	 * The same asked right before the write, and before the first one of the
	 * run: for what changed here since the person was asked.
	 *
	 * @param array           $line    The line of the package.
	 * @param string          $kind    Its kind.
	 * @param string|int|null $live_id The object here, null for a new one.
	 * @return WP_Error|null
	 */
	public static function refusal( array $line, $kind, $live_id ) {
		$type = (string) ( $line['identity'][ 'term' === $kind ? 'taxonomy' : 'post_type' ] ?? '' );
		$why  = null === $live_id ? self::why( $line, $kind, $type, self::here() ) : null;
		if ( null !== $live_id && isset( $line['identity']['language'] ) ) {
			$term = 'term' === $kind ? get_term( (int) $live_id, $type ) : null;
			$why  = self::apart( $line['identity']['language'], AB_MCP_Sync_Rows::language_now( (int) $live_id, $term instanceof WP_Term ? (int) $term->term_taxonomy_id : 0 ), $kind, self::here() ) ? self::APART : null;
		}
		if ( null === $why ) {
			return null;
		}
		$row = (array) ( $line['content']['row'] ?? array() );
		return AB_MCP_Sync_Post_Writer::locked( self::APART === $why ? self::LOCK_APART : self::LOCK, self::text( AB_MCP_Sync_Post_Writer::bytes( $row['post_title'] ?? $row['name'] ?? $line['ref'] ?? '' ), $why ), self::facts( $why, $kind, $type ) );
	}

	/**
	 * Make a new object in the main language of this site, whichever one the
	 * admin bar of the person is set to. WPML is told before; of Polylang a
	 * category is set after, for it has no way to say it before, and no page
	 * is made here while it runs.
	 *
	 * @param string   $kind    Kind of the object.
	 * @param string   $subtype Its type or taxonomy.
	 * @param callable $make    Makes it: its number, or an error.
	 * @param callable $number  function( mixed $made ): int, the number of what it made.
	 * @return mixed What $make gave; an error where what it made is not in that language, and is taken away again (wrong()).
	 */
	public static function in_main( $kind, $subtype, callable $make, callable $number ) {
		$here = in_array( $kind, self::KINDS, true ) ? self::here() : array( 'runs' => '' );
		if ( '' === $here['runs'] ) {
			return $make();
		}
		$main = static fn() => $here['main'];
		$wpml = self::WPML === $here['runs'];
		$now  = $wpml ? apply_filters( 'wpml_current_language', null ) : null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a filter of WPML.
		if ( $wpml ) {
			add_filter( 'wpml_new_post_language', $main, PHP_INT_MAX );
			do_action( 'wpml_switch_language', $here['main'] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- an action of WPML.
		}
		$last = self::newest( $kind );
		try {
			$made = $make();
		} finally {
			if ( $wpml ) {
				do_action( 'wpml_switch_language', $now ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- an action of WPML.
				remove_filter( 'wpml_new_post_language', $main, PHP_INT_MAX );
			}
		}
		if ( is_wp_error( $made ) ) {
			return $made;
		}
		$id = $number( $made );
		if ( 'term' === $kind && self::POLYLANG === $here['runs'] && self::translates( $kind, $subtype, $here['runs'] ) && function_exists( 'pll_set_term_language' ) && function_exists( 'pll_get_term_language' ) && self::code( pll_get_term_language( $id ) ) !== $here['main'] ) {
			pll_set_term_language( $id, $here['main'] );
		}
		return self::wrong( $kind, $subtype, $id, $here, $last ) ?? $made;
	}

	/**
	 * The highest number of a post or of a term here, 0 for none; null where it does not read.
	 *
	 * @param string $kind post or term.
	 * @return int|null
	 */
	private static function newest( $kind ) {
		global $wpdb;
		$last = $wpdb->get_var( 'term' === $kind ? "SELECT COALESCE( MAX(term_id), 0 ) FROM {$wpdb->terms}" : "SELECT COALESCE( MAX(ID), 0 ) FROM {$wpdb->posts}" );
		return null === $last ? null : (int) $last;
	}

	/**
	 * Whether what was just made has another language than the main one: then
	 * it is taken away again for good, before anything notes its number, so
	 * that no draft and no category in the wrong language is left. Only what
	 * this call made, whose number is higher than every one before it; an
	 * object that was here stays as it is. None is right for a type the
	 * plugin gives no language.
	 *
	 * @param string   $kind    Its kind.
	 * @param string   $subtype Its type or taxonomy.
	 * @param int      $id      Its number.
	 * @param array    $here    here().
	 * @param int|null $last    newest() before it was made.
	 * @return WP_Error|null
	 */
	private static function wrong( $kind, $subtype, $id, array $here, $last ) {
		$term = 'term' === $kind ? get_term( $id, $subtype ) : null;
		$code = AB_MCP_Sync_Rows::language_now( $id, $term instanceof WP_Term ? (int) $term->term_taxonomy_id : 0 );
		if ( null !== $code && ( self::code( $code ) === $here['main'] || ( '' === $code && ! self::translates( $kind, $subtype, $here['runs'] ) ) ) ) {
			return null;
		}
		if ( null !== $last && $id > $last ) {
			'term' === $kind ? wp_delete_term( $id, $subtype ) : wp_delete_post( $id, true );
		}
		return AB_MCP_Sync_Post_Writer::locked( self::LOCK, '', self::facts( self::UNCLEAR, $kind, $subtype ) );
	}

	/**
	 * Whether making it ended because of its language (in_main()).
	 *
	 * @param mixed $made What in_main() gave.
	 * @return bool
	 */
	public static function refused( $made ) {
		return is_wp_error( $made ) && self::LOCK === ( ( (array) $made->get_error_data() )['lock']['key'] ?? null );
	}

	/**
	 * Whether TranslatePress shows this site in more than one language: then
	 * what the click changes stands on the translated pages as it was written,
	 * until the person translates it here.
	 *
	 * @return bool
	 */
	public static function translates_pages() {
		$set = defined( 'TRP_PLUGIN_VERSION' ) ? get_option( 'trp_settings' ) : null;
		return is_array( $set ) && is_array( $set['publish-languages'] ?? null ) && count( $set['publish-languages'] ) > 1;
	}

	/**
	 * What a refusal keeps, for its sentence and its button
	 * (AB_MCP_Transfer_Held::text()).
	 *
	 * @param string $why     One of the reasons.
	 * @param string $kind    Kind of the object.
	 * @param string $subtype Its type or taxonomy.
	 * @return array{language:string,of:string}
	 */
	public static function facts( $why, $kind, $subtype ) {
		return array(
			'language' => (string) $why,
			'of'       => $kind . ':' . $subtype,
		);
	}

	/**
	 * The sentence of what stays on the copy for its language.
	 *
	 * @param string $name Its name.
	 * @param string $why  One of the reasons.
	 * @return string '' for what the general sentence says.
	 */
	public static function text( $name, $why ) {
		switch ( $why ) {
			case self::OTHER:
				/* translators: %1$s: the name of the page, post or category. */
				return sprintf( __( '“%1$s” stays on the copy, because it is new and not in the main language of the live site. This click cannot give it its language there yet. Create it on the live site yourself, in the same language as on the copy. What needs it waits with it; the other changes go live.', 'alphabridge-mcp' ), $name );
			case self::OFF:
				/* translators: %1$s: the name of the page, post or category, twice. A language plugin: Polylang or WPML. */
				return sprintf( __( '“%1$s” stays on the copy, because no language plugin is running on the live site. Turn on your language plugin there, then create “%1$s” on the live site yourself. What needs it waits with it; the other changes go live.', 'alphabridge-mcp' ), $name );
			case self::MISSING:
				/* translators: %1$s: the name of the page, post or category, twice. */
				return sprintf( __( '“%1$s” stays on the copy, because the live site does not have its language. Add the language in your language plugin there, then create “%1$s” on the live site yourself. What needs it waits with it; the other changes go live.', 'alphabridge-mcp' ), $name );
			case self::APART:
				/* translators: %1$s: the name of the page, post or category. «Put this state live» is the button of this page. */
				return sprintf( __( '“%1$s” stays on the copy, because it has another language there than on the live site. Give it the same language on both sites, then click Put this state live again.', 'alphabridge-mcp' ), $name );
		}
		return '';
	}
}
