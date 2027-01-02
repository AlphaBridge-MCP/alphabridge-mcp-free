<?php
/**
 * What runs IN a staging copy a site made of itself (AB_MCP_Own_Copy), so
 * that who opens it stays in it. Never on the site itself: alphabridge-mcp.php
 * loads it where the wp-config.php of the copy says that it is one
 * (AB_MCP_Own_Copy_Dir::MARK).
 *
 * AN ADDRESS WITH A NAME, in a copy whose addresses have none
 * (AB_MCP_Own_Copy_Addresses). One still comes, from a text, a bookmark or a
 * mail: handed on by the site (AB_MCP_Own_Copy_Forward::AT), or by a web
 * server that does read the .htaccess of the copy. It is answered here and
 * now, as on a server that hands such addresses to the copy: as AlphaBridge
 * loads (begin()), before plugins_loaded, the request gets that address, and
 * WordPress gets the structure of the addresses back that is stored, and so
 * its rules, which it writes anew where they are empty. Once it has read the
 * address (found()) the structure is gone again, so the links of the page have
 * no names. Nothing leads the browser on from here: a form is taken once, and
 * a plugin that puts a language into the address of the site sends nobody
 * round in circles.
 *
 * A LINK THAT BEGINS WITH ONE STROKE, /contact/, leads to the site on every
 * server. In a page that goes out (page()), href and action get the folder of
 * the copy put in, but where it stands there already and where the link leads
 * to a file or a folder that only the site has. Nothing that is stored
 * changes, and no feed, no answer of the REST API and no page of wp-admin. It
 * never costs a page: what is no HTML or does not read goes out as it is.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-own-copy-forward.php';

/**
 * Class AB_MCP_Own_Copy_Inside
 */
final class AB_MCP_Own_Copy_Inside {

	/** Bytes of a page at most whose links are read. */
	const LONGEST = 4194304;

	/** Seconds at most for them; the links that are left then stay as they are. A page with 100 such links takes some hundredths of one. */
	const SECONDS = 1.0;

	/** What the wp-config.php of a copy without names in its addresses puts before the stored structure (AB_MCP_Own_Copy_Config::PLAIN). */
	const HOOK  = 'pre_option_permalink_structure';
	const EMPTY = '__return_empty_string';

	/** A link that begins with one stroke, of signs esc_url() leaves as they are. */
	const ONE_STROKE = '#^/(?![/\\\\])[a-z0-9~+_.?\#=!&;,/:%@$|*()\[\]\x80-\xff-]*\z#i';

	/** As AlphaBridge loads: for a page of the copy only, not for wp-admin or wp-login.php. */
	public static function begin() {
		if ( ! defined( 'WP_USE_THEMES' ) || ! WP_USE_THEMES ) {
			return;
		}
		add_filter( 'template_include', array( __CLASS__, 'page' ), PHP_INT_MAX );
		$rest = false === has_filter( self::HOOK, self::EMPTY ) ? null : self::named();
		if ( null === $rest ) {
			return;
		}
		if ( ! self::leads_inside( $rest ) ) {
			AB_MCP_Own_Copy_Forward::lead( rtrim( (string) get_option( 'home' ), '/' ) . '/', true );
		}
		$query = self::query();
		unset( $_GET[ AB_MCP_Own_Copy_Forward::AT ], $_REQUEST[ AB_MCP_Own_Copy_Forward::AT ] );
		$_SERVER['QUERY_STRING'] = $query;
		$_SERVER['REQUEST_URI']  = self::path() . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $rest ) ) ) . ( '' === $query ? '' : '?' . $query );
		remove_filter( self::HOOK, self::EMPTY );
		add_action( 'parse_request', array( __CLASS__, 'found' ), PHP_INT_MIN );
	}

	/**
	 * WordPress has read the address: from here on the addresses of the copy
	 * have no names again, before anything answers, the REST API too. Nobody
	 * is led to the address this page has with a name, for it has come from
	 * there.
	 */
	public static function found() {
		$rules = $GLOBALS['wp_rewrite'];
		add_filter( self::HOOK, self::EMPTY );
		$rules->permalink_structure = '';
		// What it has worked out of the structure, where it wrote its rules anew just now.
		foreach ( array( 'author', 'date', 'page', 'search', 'feed', 'comment_feed' ) as $of ) {
			$rules->{$of . '_structure'} = null;
		}
		// A link to another part of a list adds paged= to this address, and the one to the first part adds nothing.
		$_SERVER['REQUEST_URI'] = preg_replace( '#/' . preg_quote( rawurlencode( $rules->pagination_base ), '#' ) . '/[0-9]+/?(?=\?|\z)#', '/', $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- begin() wrote it.
		remove_action( 'template_redirect', 'redirect_canonical' );
	}

	/**
	 * What stands behind the address of the copy in this request.
	 *
	 * @return string|null Null for an address without a name; '' for a
	 *                     parameter that is no text.
	 */
	private static function named() {
		if ( isset( $_GET[ AB_MCP_Own_Copy_Forward::AT ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- an address; nothing is changed by it.
			$rest = $_GET[ AB_MCP_Own_Copy_Forward::AT ]; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput -- judged by leads_inside(); WordPress has put no strokes in yet.
			return is_string( $rest ) ? $rest : '';
		}
		$path = rawurldecode( explode( '?', (string) ( $_SERVER['REQUEST_URI'] ?? '' ), 2 )[0] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- judged by leads_inside().
		$its  = rawurldecode( self::path() ) . '/';
		$rest = 0 === strpos( $path, $its ) ? substr( $path, strlen( $its ) ) : '';
		return '' === $rest || 'index.php' === $rest ? null : $rest;
	}

	/**
	 * What else the address asks, as it came; each part that PHP reads as the
	 * parameter of the site is none of it, however it is written.
	 *
	 * @return string
	 */
	private static function query() {
		$parts = array_filter(
			explode( '&', (string) ( $_SERVER['QUERY_STRING'] ?? '' ) ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- put back where it came from.
			static function ( $part ) {
				parse_str( $part, $says );
				return '' !== $part && ! isset( $says[ AB_MCP_Own_Copy_Forward::AT ] );
			}
		);
		return implode( '&', $parts );
	}

	/**
	 * Whether it can be the rest of an address of this copy: no other server,
	 * no folder above, no end of a line.
	 *
	 * @param string $rest Rest.
	 * @return bool
	 */
	private static function leads_inside( $rest ) {
		return '' !== $rest && 1 !== preg_match( '#^[/\\\\]|^[a-z][a-z0-9+.-]*:|\.\.|[\x00-\x1f\x7f]#i', $rest );
	}

	/** @return string The path of the address of the copy, as /staging or /blog/staging. */
	private static function path() {
		return rtrim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
	}

	/* ---------------------------------------------------------- the links */

	/**
	 * A page begins: its links are read once it is there. Asked last of all,
	 * so a download or a redirect never comes here.
	 *
	 * @param string $template The file it comes from.
	 * @return string The same.
	 */
	public static function page( $template ) {
		ob_start( array( __CLASS__, 'out' ) );
		return $template;
	}

	/**
	 * The page as it goes out. Where a theme or a plugin sends it in parts it
	 * stays as it is: a part can begin within a script.
	 *
	 * @param string $html  Page.
	 * @param int    $phase What PHP says of this part.
	 * @return string
	 */
	public static function out( $html, $phase ) {
		$whole = PHP_OUTPUT_HANDLER_START | PHP_OUTPUT_HANDLER_FINAL;
		try {
			$is = false;
			foreach ( headers_list() as $header ) {
				if ( 1 === preg_match( '#^Content-(?:Length|Encoding)\s*:#i', $header ) ) {
					return $html;
				}
				$is = $is || 1 === preg_match( '#^Content-Type\s*:\s*text/html#i', $header );
			}
			return ! $is || $whole !== ( $phase & $whole ) ? $html : self::links( $html, self::path(), dirname( ABSPATH ) . '/', ABSPATH );
		} catch ( Throwable $e ) {
			return $html;
		}
	}

	/**
	 * A page whose links that begin with one stroke lead into the copy.
	 *
	 * @param string $html Page.
	 * @param string $its  The path of the address of the copy.
	 * @param string $site The folder of the site, with a stroke at its end.
	 * @param string $copy The folder of the copy, as well.
	 * @return string
	 */
	public static function links( $html, $its, $site, $copy ) {
		if ( strlen( $html ) > self::LONGEST || false !== strpos( $html, "\0" ) || 1 !== preg_match( '#\b(?:href|action)\s*=\s*["\']?/(?!/)#i', $html ) ) {
			return $html;
		}
		$above = substr( $its, 0, (int) strrpos( $its, '/' ) );
		$name  = substr( $its, strlen( $above ) );
		$tags  = new WP_HTML_Tag_Processor( $html );
		// A page has the same few links many times: each is judged once. Null: it stays.
		$leads = array();
		$until = microtime( true ) + self::SECONDS;
		while ( microtime( true ) < $until && $tags->next_tag() ) {
			foreach ( array( 'href', 'action' ) as $attribute ) {
				$link = $tags->get_attribute( $attribute );
				if ( ! is_string( $link ) || '/' !== ( $link[0] ?? '' ) ) {
					continue;
				}
				if ( ! array_key_exists( $link, $leads ) ) {
					$leads[ $link ] = self::leads( $link, $above, $name, $site, $copy );
				}
				if ( null !== $leads[ $link ] ) {
					$tags->set_attribute( $attribute, $leads[ $link ] );
				}
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * Where a link that begins with a stroke leads in the copy.
	 *
	 * @param string $link  Link.
	 * @param string $above The path of the address of the site, '' for none.
	 * @param string $name  What the copy has behind it, as /staging.
	 * @param string $site  The folder of the site.
	 * @param string $copy  The folder of the copy.
	 * @return string|null Null where it stays as it is.
	 */
	private static function leads( $link, $above, $name, $site, $copy ) {
		if ( 1 !== preg_match( self::ONE_STROKE, $link ) || 0 !== strpos( $link . '/', $above . '/' ) ) {
			return null;
		}
		$rest = substr( $link, strlen( $above ) );
		$path = rawurldecode( (string) preg_replace( '/[?#].*\z/s', '', $rest ) );
		if ( 0 === strpos( $path . '/', $name . '/' ) || false !== strpos( $path, '..' ) || false !== strpos( $path, "\0" ) ) {
			return null;
		}
		$file = ltrim( $path, '/' );
		if ( '' !== $file && @file_exists( $site . $file ) && ! @file_exists( $copy . $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder PHP may not look into has none.
			return null;
		}
		return $above . $name . $rest;
	}
}
