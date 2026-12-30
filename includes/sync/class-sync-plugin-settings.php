<?php
/**
 * The settings of a plugin a takeover takes along (the kind plugin_settings):
 * which fields of which rows of the options, by the plugin. Two lists of each
 * plugin: goes, what its person sets and visitors read (titles, descriptions,
 * the company, the profiles), and stays, what hides a website from search
 * engines, changes its addresses or leads elsewhere. The first is one object
 * of the plugin, its ref the folder of the plugin; the second another, its ref
 * with STAYS behind it, compared and named, never written. A field in both
 * lists stays, and one in neither is not read here at all: nothing is guessed.
 *
 * Measured at Yoast SEO 29.1 and Rank Math 1.0.285.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Sync_Plugin_Settings
 */
final class AB_MCP_Sync_Plugin_Settings {

	/** The pair kind. */
	const KIND = 'plugin_settings';

	/** The end of the ref of what stays. */
	const STAYS = '/stays';

	/** The lock of what stays; every object of that ref has it. */
	const LOCK_STAYS = 'plugin_settings:stays';

	/** The lock of settings whose plugin has another version on the two sites. */
	const LOCK_VERSION = 'plugin_settings:version';

	/** The lock of settings whose plugin does not run on this site. */
	const LOCK_OFF = 'plugin_settings:off';

	/** In fills: the address of the website itself. */
	const HOME = '~home';

	/** The fields that hold a list; every other one holds one value. */
	const LISTED = array( 'other_social_urls' );

	/**
	 * By the folder of the plugin: name, as the plugin calls itself; goes and
	 * stays, by the row of the options its fields, * for the rest of a name;
	 * logo, by the row the field with the number of an image and the one with
	 * its address, which follows the number; fills, by the row what the screen
	 * of the plugin adds to it at any save where it is missing or empty (the
	 * first name that fits a field says its value; HOME for the address of the
	 * website): such a field says no more than one that is not there.
	 */
	const PLUGINS = array(
		'wordpress-seo'    => array(
			'name'  => 'Yoast SEO',
			'goes'  => array(
				'wpseo_titles' => array( 'separator', 'title-*', 'metadesc-*', 'social-title-*', 'social-description-*', 'breadcrumbs-*', 'website_name', 'alternate_website_name', 'company_name', 'company_alternate_name', 'company_logo', 'company_logo_id', 'open_graph_frontpage_title', 'open_graph_frontpage_desc' ),
				'wpseo_social' => array( 'opengraph', 'twitter', 'facebook_site', 'twitter_site', 'instagram_url', 'linkedin_url', 'youtube_url', 'pinterest_url', 'mastodon_url', 'wikipedia_url', 'myspace_url', 'other_social_urls' ),
			),
			'stays' => array(
				'wpseo_titles' => array( 'noindex-*', 'disable-*', 'stripcategorybase' ),
				'wpseo_social' => array( 'pinterestverify' ),
				'wpseo'        => array( 'enable_xml_sitemap', 'deny_*', 'remove_feed_*', 'search_cleanup*', 'clean_permalinks*', 'clean_campaign_tracking_urls', 'redirect_search_pretty_urls', '*verify' ),
			),
			'logo'  => array( 'wpseo_titles' => array( 'company_logo_id', 'company_logo' ) ),
		),
		'seo-by-rank-math' => array(
			'name'  => 'Rank Math SEO',
			'goes'  => array(
				'rank-math-options-titles'  => array( 'homepage_title', 'homepage_description', 'title_separator', 'capitalize_titles', 'knowledgegraph_type', 'knowledgegraph_name', 'knowledgegraph_logo', 'knowledgegraph_logo_id', 'website_name', 'website_alternate_name', 'pt_*_title', 'pt_*_description', 'tax_*_title', 'tax_*_description', 'author_archive_title', 'author_archive_description', 'date_archive_title', 'date_archive_description', 'search_title', '404_title' ),
				'rank-math-options-general' => array( 'nofollow_external_links', 'new_window_external_links', 'breadcrumbs*' ),
			),
			'stays' => array(
				'rank-math-options-titles'  => array( '*robots*', 'noindex_*', 'disable_*', 'url_author_base' ),
				'rank-math-options-general' => array( 'breadcrumbs_home_link', 'strip_category_base', 'attachment_redirect_*', 'redirections_*', 'robots_txt_content', 'google_verify', 'bing_verify', 'baidu_verify', 'yandex_verify', 'pinterest_verify', 'custom_webmaster_tags', 'wc_remove_*_base', 'wc_remove_*_slugs' ),
				'rank-math-options-sitemap' => array( '*' ),
			),
			'logo'  => array( 'rank-math-options-titles' => array( 'knowledgegraph_logo_id', 'knowledgegraph_logo' ) ),
			'fills' => array(
				'rank-math-options-titles'  => array( 'disable_author_archives' => 'off', 'noindex_paginated_pages' => 'off', '*_custom_robots' => 'off', '*advanced_robots*' => array( 'max-snippet' => -1, 'max-video-preview' => -1, 'max-image-preview' => 'large' ), '*robots*' => array( 'index' ) ),
				'rank-math-options-general' => array( 'breadcrumbs_hide_taxonomy_name' => 'off', 'breadcrumbs_remove_post_title' => 'off', 'breadcrumbs_home_link' => self::HOME ),
				'rank-math-options-sitemap' => array( 'html_sitemap_shortcode' => '[rank_math_html_sitemap]', 'html_sitemap_show_dates' => 'on', '*_include_empty' => 'off', 'pt_attachment_html_sitemap' => 'off', 'pt_*_html_sitemap' => 'on', 'tax_category_html_sitemap' => 'on', 'tax_*_html_sitemap' => 'off' ),
			),
		),
	);

	/**
	 * What a ref names.
	 *
	 * @param mixed $ref Ref.
	 * @return array{plugin:string,stays:bool}
	 */
	public static function of( $ref ) {
		$ref   = is_scalar( $ref ) ? (string) $ref : '';
		$stays = strlen( $ref ) > strlen( self::STAYS ) && substr( $ref, -strlen( self::STAYS ) ) === self::STAYS;
		return array(
			'plugin' => $stays ? substr( $ref, 0, -strlen( self::STAYS ) ) : $ref,
			'stays'  => $stays,
		);
	}

	/**
	 * Whether an entry of a report or a line is what stays (STAYS).
	 *
	 * @param mixed $ref Ref.
	 * @return bool
	 */
	public static function stays( $ref ) {
		return self::of( $ref )['stays'];
	}

	/**
	 * The name of a plugin by a ref, as it calls itself; its folder for one the
	 * table does not have (a newer copy sends it).
	 *
	 * @param mixed $ref Ref.
	 * @return string
	 */
	public static function name( $ref ) {
		$plugin = self::of( $ref )['plugin'];
		return self::PLUGINS[ $plugin ]['name'] ?? $plugin;
	}

	/**
	 * Whether a list of the table has a field.
	 *
	 * @param string[] $names The list.
	 * @param string   $field Field.
	 * @return bool
	 */
	private static function has( array $names, $field ) {
		foreach ( $names as $name ) {
			if ( $name === $field || ( false !== strpos( $name, '*' ) && 1 === preg_match( '~^' . str_replace( '\*', '.*', preg_quote( $name, '~' ) ) . '\z~s', $field ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The fields of a row an object holds, by name, sorted: one that is not
	 * there is left out.
	 *
	 * @param string $ref   Ref.
	 * @param string $row   Option name.
	 * @param array  $value What the row unpacks to.
	 * @return array<string,mixed>
	 */
	public static function fields( $ref, $row, array $value ) {
		$of   = self::of( $ref );
		$is   = self::PLUGINS[ $of['plugin'] ] ?? array();
		$list = array( $is['goes'][ $row ] ?? array(), $is['stays'][ $row ] ?? array() );
		$out  = array_filter( $value, static fn( $field ): bool => self::has( $list[1], (string) $field ) ? $of['stays'] : ! $of['stays'] && self::has( $list[0], (string) $field ), ARRAY_FILTER_USE_KEY );
		ksort( $out, SORT_STRING );
		return $out;
	}

	/**
	 * The rows of an object as they are stored now, by name: raw, the bytes, and
	 * value, what they unpack to; one this site does not have is left out. Null
	 * where one does not read, or is no list of fields.
	 *
	 * @param string $ref Ref.
	 * @return array<string,array{raw:string,value:array}>|null
	 */
	public static function rows( $ref ) {
		$of  = self::of( $ref );
		$out = array();
		foreach ( array_keys( self::PLUGINS[ $of['plugin'] ][ $of['stays'] ? 'stays' : 'goes' ] ?? array() ) as $name ) {
			$row = AB_MCP_Sync_Rows::option( $name );
			if ( false === $row ) {
				continue;
			}
			$read = is_array( $row ) ? AB_MCP_Sync_Canon::unserialized( (string) $row['value'] ) : array( 'ok' => false );
			if ( ! $read['ok'] || ! is_array( $read['value'] ) ) {
				return null;
			}
			$out[ $name ] = array( 'raw' => (string) $row['value'], 'value' => $read['value'] );
		}
		return $out;
	}

	/**
	 * Whether a field says no more than one that is not there: empty, or the
	 * value the screen of the plugin adds by itself (fills). Of any other field
	 * an empty one says something.
	 *
	 * @param string $ref   Ref.
	 * @param string $row   Option name.
	 * @param string $field Its field.
	 * @param mixed  $value Its value.
	 * @return bool
	 */
	public static function filled( $ref, $row, $field, $value ) {
		foreach ( self::PLUGINS[ self::of( $ref )['plugin'] ]['fills'][ $row ] ?? array() as $name => $adds ) {
			if ( self::has( array( $name ), (string) $field ) ) {
				$is = self::plain( $value );
				return '' === $is || ( self::HOME === $adds ? is_string( $is ) && rtrim( $is, '/' ) === rtrim( (string) home_url(), '/' ) : $is === self::plain( $adds ) );
			}
		}
		return false;
	}

	/**
	 * A value as it is compared: a number is its text and null is empty, as a
	 * plugin writes one for the other when its settings are saved; a switch is
	 * the word on or off, as Rank Math stores the same one now so, now so.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function plain( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'plain' ), $value );
		}
		return is_bool( $value ) ? ( $value ? 'on' : 'off' ) : ( is_scalar( $value ) ? (string) $value : '' );
	}

	/**
	 * Whether a value may go to another website: a text without a tag, a number
	 * or a switch, and of LISTED a flat list of them, as a plugin that reads a
	 * text breaks on a list; none that looks like a key or names a folder of
	 * this server.
	 *
	 * @param string $field Its field.
	 * @param mixed  $value Value.
	 * @return bool
	 */
	public static function may_go( $field, $value ) {
		foreach ( is_array( $value ) ? $value : array( $value ) as $one ) {
			if ( ( null !== $one && ! is_scalar( $one ) ) || ( is_string( $one ) && 1 === preg_match( '~<[a-z!/?]~i', $one ) ) ) {
				return false;
			}
		}
		return ( ! is_array( $value ) || ( in_array( (string) $field, self::LISTED, true ) && array_is_list( $value ) ) ) && ! AB_MCP_Sync_Credentials::looks_like_key( (string) $field, $value ) && ! AB_MCP_Sync_Refs::names_folder( $value );
	}

	/**
	 * Whether a value has the form of the one that stands on this site: a switch
	 * for a switch, also as one of the words on and off, a list for a list, else
	 * a text or a number. An empty one fits all but a list, and such a word also
	 * a text; where none stands, every form is right.
	 *
	 * @param mixed $value The new one.
	 * @param mixed $here  The one here; null for none.
	 * @return bool
	 */
	public static function fits( $value, $here ) {
		$form = static fn( $is ): string => is_array( $is ) ? 'list' : ( is_bool( $is ) || in_array( $is, array( 'on', 'off' ), true ) ? 'switch' : 'text' );
		if ( null === $here || $form( $value ) === $form( $here ) ) {
			return true;
		}
		return ! is_array( $value ) && ! is_array( $here ) && ( in_array( '', array( $value, $here ), true ) || ( is_string( $value ) && is_string( $here ) ) );
	}

	/**
	 * The plugin on this site: the version its main file says, '' where it is
	 * not here or says none, and whether it runs. Read from the row and the
	 * files, past the caches: a click may have changed both right before.
	 *
	 * @param string $ref Ref.
	 * @return array{version:string,runs:bool}
	 */
	public static function here( $ref ) {
		require_once __DIR__ . '/class-sync-env.php';
		$plugin = self::of( $ref )['plugin'];
		$row    = AB_MCP_Sync_Rows::option( 'active_plugins' );
		$read   = is_array( $row ) ? AB_MCP_Sync_Canon::unserialized( (string) $row['value'] ) : array( 'ok' => false );
		$runs   = array_filter( $read['ok'] && is_array( $read['value'] ) ? $read['value'] : array(), static fn( $main ): bool => is_string( $main ) && 0 === strpos( $main, $plugin . '/' ) );
		$main   = (string) reset( $runs );
		foreach ( '' === $main && isset( self::PLUGINS[ $plugin ] ) ? (array) glob( WP_PLUGIN_DIR . '/' . $plugin . '/*.php' ) : array() as $file ) {
			if ( '' !== AB_MCP_Sync_Env::head( (string) $file, array( 'Plugin Name' ) )['Plugin Name'] ) {
				$main = $plugin . '/' . basename( (string) $file );
				break;
			}
		}
		return array(
			'version' => '' === $main ? '' : (string) AB_MCP_Sync_Env::head( WP_PLUGIN_DIR . '/' . $main, array( 'Version' ) )['Version'],
			'runs'    => array() !== $runs,
		);
	}
}
