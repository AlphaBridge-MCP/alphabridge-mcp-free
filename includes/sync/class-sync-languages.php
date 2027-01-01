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

	/** The kinds whose new objects are asked for their language. */
	const KINDS = array( 'post', 'term' );

	/** Why one stays: this site has its language, but it is not the main one; no language plugin runs here; the one that runs does not have it; its language, or what runs here, is not clear. */
	const OTHER   = 'other';
	const OFF     = 'off';
	const MISSING = 'missing';
	const UNCLEAR = 'unclear';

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
		if ( null !== $live_id || ! in_array( $kind, self::KINDS, true ) ) {
			return null;
		}
		$type = (string) ( $line['identity'][ 'term' === $kind ? 'taxonomy' : 'post_type' ] ?? '' );
		$why  = self::why( $line, $kind, $type, self::here() );
		if ( null === $why ) {
			return null;
		}
		$row = (array) ( $line['content']['row'] ?? array() );
		return AB_MCP_Sync_Post_Writer::locked( self::LOCK, self::text( AB_MCP_Sync_Post_Writer::bytes( $row['post_title'] ?? $row['name'] ?? $line['ref'] ?? '' ), $why ), self::facts( $why, $kind, $type ) );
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
		}
		return '';
	}
}
