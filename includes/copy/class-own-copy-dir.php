<?php
/**
 * The one place that writes to the folder of a staging copy this site makes
 * of itself (AB_MCP_Own_Copy). It lies in the folder of WordPress beside the
 * files of this site, so nothing is written but below ABSPATH/<name>, and
 * only once that folder is this order's.
 *
 * THE BADGE is the wp-config.php of the copy: it names the id of the order in
 * the constant MARK. It is read as text, never run, and it is the first file
 * of the folder. MARK is also how a copy knows that it is one.
 *
 * EVERY WRITE asks anew, past the caches of PHP:
 *  - the name is one AB_MCP_Own_Copy_Place gives, and ABSPATH/<name> is that
 *    folder itself: no link, and nothing on the way to the file is one;
 *  - this request holds the lock;
 *  - the badge is there and names this order. Only the badge itself goes into
 *    a folder that is empty, and only with the id of this order in it.
 *
 * A FILE is written beside its place and then takes it (put()), so at every
 * moment it is there whole or not at all. Until then its name ends as the one
 * it gets, so the web server treats both alike: of a PHP file it gives out
 * what it prints, never its text. What a request that ended left under such a
 * name is removed the next time something is written to that folder; nothing
 * else is ever removed here.
 *
 * Every answer is a code, '' for done:
 *  - outside: not a place in the folder of a copy of this order;
 *  - lost: the lock is not this request's (any more);
 *  - folder_there (take()): something has the name already;
 *  - folder (take()): the folder cannot be made;
 *  - not_ours (put()): the folder is not this order's;
 *  - file (put()): the file cannot be written.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/lifecycle/class-own-files.php';
require_once __DIR__ . '/class-own-copy-place.php';

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- WP_Filesystem knows no lock and may go over FTP; each refusal is a code here.

/**
 * Class AB_MCP_Own_Copy_Dir
 */
final class AB_MCP_Own_Copy_Dir {

	/** The badge, the first file of the folder. */
	const BADGE = 'wp-config.php';

	/** The constant in it that names the order. */
	const MARK = 'AB_MCP_OWN_COPY';

	/** @var string The id of the order. */
	private $id;

	/** @var string The name of its folder. */
	private $name;

	/** @var array<string,bool> The folders this request has looked through for what another one left. */
	private $swept = array();

	/**
	 * @param array $order The order as it is stored (AB_MCP_Own_Copy), never
	 *                     anything a request says.
	 */
	public function __construct( array $order ) {
		$this->id   = (string) $order['id'];
		$this->name = (string) $order['name'];
	}

	/**
	 * Whether anything has the name, a link that leads nowhere too.
	 *
	 * @return bool
	 */
	public function there() {
		clearstatcache( true );
		return file_exists( ABSPATH . $this->name ) || is_link( ABSPATH . $this->name );
	}

	/**
	 * Make the folder for this order, or know again that it is made for it.
	 * Only for an order that has stored that it is about to: then an empty
	 * folder is the one an earlier try made.
	 *
	 * @return string Code.
	 */
	public function take() {
		if ( ! $this->named() ) {
			return 'outside';
		}
		if ( ! AB_MCP_Own_Copy::holds() ) {
			return 'lost';
		}
		if ( @mkdir( ABSPATH . $this->name ) ) {
			// As open as the folder it lies in, whatever the umask says.
			@chmod( ABSPATH . $this->name, fileperms( ABSPATH ) & 0777 );
		} elseif ( ! $this->there() ) {
			return 'folder';
		}
		return $this->owns() || $this->is_empty() ? '' : 'folder_there';
	}

	/**
	 * Whether the folder is this order's.
	 *
	 * @return bool
	 */
	public function owns() {
		return null !== $this->badge();
	}

	/**
	 * The text of the badge.
	 *
	 * @return string|null Null where it is missing or names another order.
	 */
	public function badge() {
		$text = $this->inside( self::BADGE ) ? @file_get_contents( $this->path( self::BADGE ) ) : false;
		return is_string( $text ) && $this->named_in( $text ) ? $text : null;
	}

	/**
	 * Write a file of the copy; one that is there goes for it.
	 *
	 * @param string $path  Its path in the folder, with / between the parts.
	 * @param string $bytes What it holds.
	 * @param int    $mode  Its rights.
	 * @return string Code.
	 */
	public function put( $path, $bytes, $mode ) {
		$badge = 0 === strcasecmp( self::BADGE, $path );
		if ( ! $this->inside( $path ) || ( $badge && ! $this->named_in( $bytes ) ) ) {
			return 'outside';
		}
		if ( ! AB_MCP_Own_Copy::holds() ) {
			return 'lost';
		}
		if ( ! $this->owns() && ! ( $badge && $this->is_empty() ) ) {
			return 'not_ours';
		}
		$this->sweep( dirname( $this->path( $path ) ) );
		$beside = $this->beside( $path );
		// Nobody else reads it before it has the rights it gets, from its first moment on.
		$mask = umask( 0177 );
		$file = @fopen( $beside, 'xb' );
		umask( $mask );
		if ( false === $file ) {
			return 'file';
		}
		$done = strlen( $bytes ) === @fwrite( $file, $bytes );
		$done = fclose( $file ) && $done && @chmod( $beside, $mode )
			&& self::holds_bytes( $beside, $bytes )
			&& $this->inside( $path ) && @rename( $beside, $this->path( $path ) );
		if ( ! $done ) {
			@unlink( $beside );
			return 'file';
		}
		AB_MCP_Own_Files::invalidate_opcache( $this->path( $path ) );
		return self::holds_bytes( $this->path( $path ), $bytes ) ? '' : 'file';
	}

	/* --------------------------------------------- where it is, read only */

	/**
	 * Whether the id and the name are those of an order.
	 *
	 * @return bool
	 */
	private function named() {
		return 1 === preg_match( '/^[0-9a-f]{32}\z/', $this->id ) && 1 === preg_match( AB_MCP_Own_Copy_Place::NAME, $this->name );
	}

	/**
	 * Whether a path is a place for a file in the folder of the copy, now: the
	 * folder is there, right in that of WordPress, and so is every folder on
	 * the way; none of them is a link, nor is what has the place.
	 *
	 * @param string $path Path in the folder.
	 * @return bool
	 */
	private function inside( $path ) {
		clearstatcache( true );
		$root = realpath( ABSPATH );
		if ( ! $this->named() || false === $root || rtrim( $root, '/\\' ) . DIRECTORY_SEPARATOR . $this->name !== realpath( ABSPATH . $this->name ) ) {
			return false;
		}
		$at    = ABSPATH . $this->name;
		$parts = explode( '/', $path );
		foreach ( $parts as $n => $part ) {
			if ( is_link( $at ) || ! is_dir( $at ) || in_array( $part, array( '', '.', '..' ), true ) || false !== strpbrk( $part, "\\\0" ) ) {
				return false;
			}
			$at .= '/' . $part;
		}
		return ! is_link( $at ) && ! is_dir( $at );
	}

	/**
	 * Whether the folder holds nothing, but for what this order left there
	 * under the name of a file beside its place.
	 *
	 * @return bool
	 */
	private function is_empty() {
		$names = $this->inside( self::BADGE ) ? @scandir( ABSPATH . $this->name ) : false;
		return is_array( $names ) && array() === array_filter( array_diff( $names, array( '.', '..' ) ), array( $this, 'is_not_beside' ) );
	}

	/**
	 * Whether a text has the line of the badge with the id of this order.
	 * Inside a value it could not stand: var_export() puts a stroke before
	 * each quote.
	 *
	 * @param string $text Text of a wp-config.php.
	 * @return bool
	 */
	private function named_in( $text ) {
		return false !== strpos( $text, "\ndefine( '" . self::MARK . "', '" . $this->id . "' );\n" );
	}

	/**
	 * @param string $path Path in the folder.
	 * @return string The whole path.
	 */
	private function path( $path ) {
		return ABSPATH . $this->name . '/' . $path;
	}

	/**
	 * @param string $path  A whole path.
	 * @param string $bytes Bytes.
	 * @return bool Whether the file holds exactly these.
	 */
	private static function holds_bytes( $path, $bytes ) {
		return @file_get_contents( $path ) === $bytes;
	}

	/* ------------------------------------------- the name beside its place */

	/**
	 * A name beside the place of a file: with the order, by chance, and with
	 * the same end.
	 *
	 * @param string $path Path in the folder.
	 * @return string The whole path.
	 */
	private function beside( $path ) {
		$end = pathinfo( $path, PATHINFO_EXTENSION );
		return dirname( $this->path( $path ) ) . '/.ab-mcp-' . $this->id . '-' . bin2hex( random_bytes( 16 ) ) . ( '' === $end ? '' : '.' . $end );
	}

	/**
	 * @param string $name Name in a folder of the copy.
	 * @return bool Whether it is none that beside() gives for this order.
	 */
	private function is_not_beside( $name ) {
		return 1 !== preg_match( '/^\.ab-mcp-' . $this->id . '-[0-9a-f]{32}(?:\.|\z)/', $name );
	}

	/**
	 * Remove what a request that ended left beside a place in this folder;
	 * once in a request, as no other works at the same time.
	 *
	 * @param string $dir A folder of the copy inside() has looked at.
	 */
	private function sweep( $dir ) {
		if ( isset( $this->swept[ $dir ] ) ) {
			return;
		}
		$this->swept[ $dir ] = true;
		foreach ( (array) @scandir( $dir ) as $name ) {
			if ( is_string( $name ) && ! $this->is_not_beside( $name ) ) {
				@unlink( $dir . '/' . $name );
			}
		}
	}
}
