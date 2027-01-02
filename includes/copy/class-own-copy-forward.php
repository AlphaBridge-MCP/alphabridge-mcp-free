<?php
/**
 * What THIS SITE does with a request that is for the staging copy it made of
 * itself (AB_MCP_Own_Copy). A web server that reads no .htaccess (nginx)
 * hands every address no file has to the WordPress in its main folder, so
 * /staging/contact/ comes here. It is handed on to the copy, and nothing of
 * this site works on it: answer() runs as AlphaBridge loads, before
 * plugins_loaded and init, and ends the request.
 *
 *  - GET and HEAD: 302 to /staging/?ab_mcp_at=contact%2F (AT); the copy
 *    answers with the page (AB_MCP_Own_Copy_Inside).
 *  - every other method: 307 to the same place, so the browser sends the form
 *    or the call there once more, as it is.
 *  - the folder of the copy itself, which a web server gives by itself: a
 *    GET is left alone, so that nothing goes round in circles; another method
 *    ends with 404.
 *
 * WHAT IT COSTS. The row OPTION stands only while a copy does that needs this
 * (AB_MCP_Own_Copy_Addresses); without it this file is not even loaded
 * (alphabridge-mcp.php), and no question goes to the database. With it, each
 * request compares the beginning of its address with the row. Only where that
 * fits are the order and the badge in the folder read: the copy has to be the
 * one of this order, and to stand.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Own_Copy_Forward
 */
final class AB_MCP_Own_Copy_Forward {

	/** The path of the address of the copy, as /staging or /blog/staging; loaded with the other options. */
	const OPTION = 'ab_mcp_own_copy_path';

	/** The parameter with what stood behind that path. The copy judges it, as anybody can send one. */
	const AT = 'ab_mcp_at';

	/**
	 * From now on this site hands on what it gets of this copy.
	 *
	 * @param array $order Order.
	 * @return bool Whether the row is there.
	 */
	public static function on( array $order ) {
		$path = self::path( $order );
		update_option( self::OPTION, $path, true );
		return '' !== $path && get_option( self::OPTION ) === $path;
	}

	/** From now on it does not: the copy goes, or needs it no more. */
	public static function off() {
		delete_option( self::OPTION );
	}

	/** Hand this request on where it is for the copy; it ends here then. */
	public static function answer() {
		$its = (string) get_option( self::OPTION );
		$to  = self::to( $its, (string) ( $_SERVER['REQUEST_URI'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- to() encodes what it takes of it.
		if ( null === $to || ! self::stands( $its ) ) {
			return;
		}
		$reads = in_array( $_SERVER['REQUEST_METHOD'] ?? 'GET', array( 'GET', 'HEAD' ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared only.
		if ( '' !== $to ) {
			self::lead( $to, $reads );
		}
		if ( ! $reads ) {
			header( 'Cache-Control: no-store' );
			http_response_code( 404 );
			exit;
		}
	}

	/**
	 * Where an address of this site leads in the copy.
	 *
	 * @param string $its The path of the copy.
	 * @param string $uri The address as the server has it, with its query.
	 * @return string|null Null where it is not for the copy, '' for its
	 *                     folder itself.
	 */
	public static function to( $its, $uri ) {
		$parts = explode( '?', $uri, 2 );
		$path  = (string) preg_replace( '#/{2,}#', '/', rawurldecode( $parts[0] ) );
		$at    = rawurldecode( $its );
		if ( '' === $its || 0 !== strpos( $path . '/', $at . '/' ) ) {
			return null;
		}
		$rest = (string) substr( $path, strlen( $at ) + 1 );
		return '' === $rest ? '' : $its . '/?' . self::AT . '=' . rawurlencode( $rest ) . ( '' === ( $parts[1] ?? '' ) ? '' : '&' . $parts[1] );
	}

	/**
	 * Send the browser to an address of the copy, and end.
	 *
	 * @param string $to    Address, one of this server.
	 * @param bool   $reads Whether the request only reads (GET, HEAD); else
	 *                      the browser sends the same once more there.
	 */
	public static function lead( $to, $reads ) {
		$to = (string) preg_replace_callback(
			'/[^\x21-\x7e]/',
			static function ( $sign ) {
				return rawurlencode( $sign[0] );
			},
			$to
		);
		header( 'Cache-Control: no-store' );
		header( 'Location: ' . $to, true, $reads ? 302 : 307 );
		exit;
	}

	/**
	 * Whether the copy at this path is the one of the order, and stands.
	 *
	 * @param string $its Path.
	 * @return bool
	 */
	private static function stands( $its ) {
		require_once __DIR__ . '/class-own-copy.php';
		require_once __DIR__ . '/class-own-copy-dir.php';
		$order = AB_MCP_Own_Copy::state();
		return is_array( $order ) && self::path( $order ) === $its && ( new AB_MCP_Own_Copy_Dir( $order ) )->owns();
	}

	/**
	 * @param array $order Order.
	 * @return string The path of the address of its copy.
	 */
	private static function path( array $order ) {
		return rtrim( (string) wp_parse_url( $order['url'], PHP_URL_PATH ), '/' );
	}
}
