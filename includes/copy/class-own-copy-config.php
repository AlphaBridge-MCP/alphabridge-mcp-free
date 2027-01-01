<?php
/**
 * The wp-config.php of a staging copy this site makes of itself
 * (AB_MCP_Own_Copy, step config). It is the first file of the copy, so
 * WordPress never offers its setup there, and it is written anew from the
 * values this site runs with, never made out of the file of this site: where
 * that one takes its values from plays no part, and no code of it goes along.
 *
 * In two pieces: the order stores that it is about to make the folder, then
 * the folder is made and the file written (AB_MCP_Own_Copy_Dir). A file of
 * this order that is there stays as it is, so the keys in it stay too.
 *
 * WHO COMES IN. At the top stands the guard: every request that reaches the
 * file ends there with 503 and nothing else, before WordPress loads, but one
 * with the header HEADER and the key of this order (key()). The file holds
 * the hash of that key only. open() takes the guard away and nothing else.
 *
 * WHAT THE COPY RUNS WITH:
 *  - the database of this site, under the prefix of the copy, asked before
 *    anything is made whether these values lead to it (reaches());
 *  - keys and salts of its own, so nothing signed here counts there;
 *  - WP_ENVIRONMENT_TYPE staging, and no task that waits: wp-cron.php ends
 *    here whoever calls it, and no visit starts it;
 *  - no object-cache.php, whoever puts one there: it could empty the whole
 *    cache of this site. WordPress takes hooks that stand in $wp_filter
 *    before it loads (WP_Hook::build_preinitialized_hooks());
 *  - the folders of the content by the names they have here, below its own;
 *  - of the other constants of this site those that constants() lets through.
 * WP_HOME and WP_SITEURL are not in it: its rows have its address.
 *
 * Codes: unread and not_ours of the badge in the database
 * (AB_MCP_Own_Copy_Db::owns()); db_other: the values of this site do not lead
 * to the tables of the copy; and those of AB_MCP_Own_Copy_Dir. Done, at says
 * constants (how many of this site went along) and left (how many its
 * wp-config.php defines that the copy does not have; null where it does not
 * read).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-own-copy.php';
require_once __DIR__ . '/class-own-copy-db.php';
require_once __DIR__ . '/class-own-copy-dir.php';

/**
 * Class AB_MCP_Own_Copy_Config
 */
final class AB_MCP_Own_Copy_Config {

	/** The header with which this site comes into its copy while the guard stands. */
	const HEADER = 'X-AB-MCP-Copy';

	/** The first and the last line of the guard. */
	const GUARD = "// The guard: until this copy is ready, only the site that makes it comes in.\n";
	const READY = "// The end of the guard.\n";

	/** The values of the database, each as far as this site has it. */
	const DATABASE = array( 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST', 'DB_CHARSET', 'DB_COLLATE', 'MYSQL_CLIENT_FLAGS' );

	/** The keys and salts WordPress signs with. */
	const KEYS = array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' );

	/** Constants that never go along, by what they would do in the copy. */
	const NEVER = array(
		// What the file sets itself, and the database and the folder it sets with it.
		'/^(?:DB_|MYSQL_CLIENT_FLAGS$|WP_ENVIRONMENT_TYPE$|AB_MCP_OWN_COPY$|ABSPATH$)/i',
		// Places and addresses: they would lead back to this site.
		'/^(?:WP_HOME$|WP_SITEURL$|RELOCATE$|WP_CONTENT_|WP_PLUGIN_|WPMU_PLUGIN_|PLUGINDIR$|MUPLUGINDIR$|UPLOADS$|WP_TEMP_DIR$|WP_LANG_DIR$|LANGDIR$)/i',
		// Accounts in tables of this site.
		'/^CUSTOM_USER_(?:META_)?TABLE$/i',
		// Cookies: by these names and places the browser would take those of the copy for those of this site.
		'/COOKIE/i',
		// Caches of this site: the copy would write to them or empty them.
		'/CACHE|REDIS|MEMCACHE/i',
		// The way to the files: an update in the copy would go to the folder of this site.
		'/^(?:FTPS?|SSH|FS)_/i',
		// What this site signs with.
		'/^(?:(?:SECURE_)?AUTH|LOGGED_IN|NONCE|SECRET)_(?:KEY|SALT)$/i',
		// A network, which the copy is not.
		'/^(?:MULTISITE|WP_ALLOW_MULTISITE|SUBDOMAIN_INSTALL|VHOST|SUNRISE|NOBLOGREDIRECT|(?:DOMAIN|PATH|SITE_ID|BLOG_ID)_CURRENT_SITE)$/i',
		// Tasks: none runs there.
		'/CRON/i',
	);

	/**
	 * The worker (AB_MCP_Own_Copy).
	 *
	 * @param array $order Order.
	 * @return array{done:bool,at:array,code:string}
	 */
	public static function run( array $order ) {
		$dir = new AB_MCP_Own_Copy_Dir( $order );
		$its = self::settings( $order );
		if ( ! $dir->owns() ) {
			$owns = ( new AB_MCP_Own_Copy_Db( $order ) )->owns();
			if ( true !== $owns ) {
				return self::says( null === $owns ? 'unread' : 'not_ours', $order['at'] );
			}
			if ( ! self::reaches( $order ) ) {
				return self::says( 'db_other', $order['at'] );
			}
			if ( ! isset( $order['at']['making'] ) ) {
				return $dir->there() ? self::says( 'folder_there', array() ) : self::says( '', array( 'making' => true ) );
			}
			$code = $dir->take();
			if ( '' === $code ) {
				$code = $dir->put( AB_MCP_Own_Copy_Dir::BADGE, self::text( $order, $its['set'] ), self::mode() );
			}
			if ( '' !== $code ) {
				return self::says( $code, 'folder_there' === $code ? array() : $order['at'] );
			}
		}
		unset( $its['set'] );
		return array( 'done' => true ) + self::says( '', $its );
	}

	/**
	 * Take the guard away; everything else stays, byte for byte.
	 *
	 * @param array $order Order.
	 * @return string Code; '' also where it is gone already, not_ours where
	 *                the file is not the one this order has written.
	 */
	public static function open( array $order ) {
		$dir  = new AB_MCP_Own_Copy_Dir( $order );
		$text = $dir->badge();
		if ( null === $text ) {
			return 'not_ours';
		}
		// It stands before every value, so the first such lines are its own.
		$parts = explode( self::GUARD, $text, 2 );
		if ( ! isset( $parts[1] ) ) {
			return '';
		}
		$rest = explode( self::READY, $parts[1], 2 );
		return isset( $rest[1] ) ? $dir->put( AB_MCP_Own_Copy_Dir::BADGE, $parts[0] . $rest[1], self::mode() ) : 'not_ours';
	}

	/**
	 * The key with which this site comes into its copy. It is made again each
	 * time and never stored, logged or given out.
	 *
	 * @param array $order Order.
	 * @return string
	 */
	public static function key( array $order ) {
		return hash_hmac( 'sha256', 'ab_mcp_own_copy|' . $order['id'], wp_salt( 'auth' ) );
	}

	/**
	 * @param string $code Code.
	 * @param array  $at   Where it stands.
	 * @return array{done:bool,at:array,code:string}
	 */
	private static function says( $code, array $at ) {
		return array(
			'done' => false,
			'at'   => $at,
			'code' => $code,
		);
	}

	/* ----------------------------------------------------------- the file */

	/**
	 * The whole file.
	 *
	 * @param array                $order Order.
	 * @param array<string,string> $set   Its constants, each as PHP.
	 * @return string
	 */
	private static function text( array $order, array $set ) {
		$text = "<?php\n" . self::GUARD . self::guard( hash( 'sha256', self::key( $order ) ) ) . self::READY
			. "\n// The settings of this staging copy, written by AlphaBridge. Its database is the one of the live site, its tables are its own.\n\n"
			. "// No task runs here, whoever calls wp-cron.php.\nif ( defined( 'DOING_CRON' ) ) {\n\texit;\n}\n\n";
		foreach ( $set as $name => $value ) {
			$text .= "define( '$name', $value );\n";
		}
		return $text . "\n\$table_prefix = '" . $order['prefix'] . "';\n" . <<<'PHP'

// No object-cache.php is loaded here: it could empty the cache of the live site.
$GLOBALS['wp_filter']['enable_loading_object_cache_dropin'][ PHP_INT_MAX ][] = array(
	'function'      => static function () {
		return false;
	},
	'accepted_args' => 0,
);

// A proxy before this server may speak https for it.
if ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && false !== strpos( $_SERVER['HTTP_X_FORWARDED_PROTO'], 'https' ) ) {
	$_SERVER['HTTPS'] = 'on';
}

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';

PHP;
	}

	/**
	 * The guard. wp-cron.php may have ended its answer before it comes here,
	 * so the headers are asked for first. What answers behind it is for this
	 * site only, so no cache keeps it, whatever WordPress says of it later.
	 *
	 * @param string $hash The hash of the key.
	 * @return string PHP.
	 */
	private static function guard( $hash ) {
		$field = 'HTTP_' . strtoupper( str_replace( '-', '_', self::HEADER ) );
		return <<<PHP
if ( ! isset( \$_SERVER['$field'] ) || ! hash_equals( '$hash', hash( 'sha256', \$_SERVER['$field'] ) ) ) {
	if ( ! headers_sent() ) {
		http_response_code( 503 );
		header( 'Retry-After: 300' );
		header( 'X-Robots-Tag: noindex' );
		header( 'Cache-Control: private, no-store' );
	}
	exit;
}
unset( \$_SERVER['$field'] );
header_register_callback(
	static function () {
		header( 'Cache-Control: private, no-store' );
	}
);

PHP;
	}

	/**
	 * The rights of the file: those the wp-config.php of this site has.
	 *
	 * @return int
	 */
	private static function mode() {
		$file = self::own_file();
		$mode = null === $file ? false : fileperms( $file );
		return false === $mode ? 0600 : $mode & 0777;
	}

	/* ------------------------------------------------------ its settings */

	/**
	 * The constants of the copy, each as PHP, and how many of the other ones
	 * of this site went along and stayed away.
	 *
	 * @param array $order Order.
	 * @return array{set:array<string,string>,constants:int,left:int|null}
	 */
	private static function settings( array $order ) {
		$set = array();
		foreach ( self::DATABASE as $name ) {
			if ( defined( $name ) ) {
				$set[ $name ] = var_export( constant( $name ), true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- PHP is written here.
			}
		}
		foreach ( self::KEYS as $name ) {
			$set[ $name ] = "'" . bin2hex( random_bytes( 32 ) ) . "'";
		}
		$set['WP_ENVIRONMENT_TYPE']       = "'staging'";
		$set['DISABLE_WP_CRON']           = 'true';
		$set[ AB_MCP_Own_Copy_Dir::MARK ] = "'" . $order['id'] . "'";
		$set                             += self::folders( $order['url'] );

		$file = self::own_file();
		$text = null === $file || ! function_exists( 'token_get_all' ) ? false : @file_get_contents( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of this server that may not read; the copy does without it.
		$own  = self::constants( (string) $text );
		return array(
			'set'       => $set + array_map(
				static function ( $value ) {
					return var_export( $value, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- PHP is written here.
				},
				$own['go']
			),
			'constants' => count( $own['go'] ),
			'left'      => false === $text ? null : count( array_diff_key( $own['left'], $set, array( 'ABSPATH' => '' ) ) ),
		);
	}

	/**
	 * The folders of the content where they are not the ones WordPress takes
	 * by itself: the same ones below the folder of the copy, and their
	 * addresses below its own.
	 *
	 * @param string $url The address of the copy.
	 * @return array<string,string>
	 */
	private static function folders( $url ) {
		$set     = array();
		$content = self::below( WP_CONTENT_DIR );
		$usual   = ( $content ?? 'wp-content' ) . '/';
		foreach ( array(
			'WP_CONTENT'   => array( $content, 'wp-content' ),
			'WP_PLUGIN'    => array( self::below( WP_PLUGIN_DIR ), $usual . 'plugins' ),
			'WPMU_PLUGIN'  => array( self::below( WPMU_PLUGIN_DIR ), $usual . 'mu-plugins' ),
		) as $name => list( $is, $by_itself ) ) {
			if ( null !== $is && $by_itself !== $is ) {
				$set[ $name . '_DIR' ] = '__DIR__ . ' . var_export( '/' . $is, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- PHP is written here.
				$set[ $name . '_URL' ] = var_export( $url . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $is ) ) ), true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- as above.
			}
		}
		if ( defined( 'UPLOADS' ) && is_string( UPLOADS ) && 1 === preg_match( '#^(?!.*\.\.)[^/\\\\:][^\\\\:]*\z#s', UPLOADS ) ) {
			$set['UPLOADS'] = var_export( UPLOADS, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- as above.
		}
		return $set;
	}

	/**
	 * The way from the folder of WordPress to one in it: by its name, and
	 * where that does not say, with its links followed.
	 *
	 * @param string $dir Folder.
	 * @return string|null Null for one outside.
	 */
	private static function below( $dir ) {
		foreach ( array( array( ABSPATH, $dir ), array( realpath( ABSPATH ) ?: "\0", realpath( $dir ) ) ) as list( $root, $at ) ) {
			$root = untrailingslashit( wp_normalize_path( (string) $root ) ) . '/';
			$at   = untrailingslashit( wp_normalize_path( (string) $at ) );
			$way  = 0 === strpos( $at, $root ) ? substr( $at, strlen( $root ) ) : '';
			if ( '' !== $way && array() === array_intersect( explode( '/', $way ), array( '', '.', '..' ) ) ) {
				return $way;
			}
		}
		return null;
	}

	/**
	 * The wp-config.php this site runs with, where WordPress looks for it
	 * (wp-load.php).
	 *
	 * @return string|null Null where it is not there.
	 */
	private static function own_file() {
		$above = dirname( ABSPATH );
		if ( is_file( ABSPATH . 'wp-config.php' ) ) {
			return ABSPATH . 'wp-config.php';
		}
		return @is_file( $above . '/wp-config.php' ) && ! @is_file( $above . '/wp-settings.php' ) ? $above . '/wp-config.php' : null; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the folder above may be closed to PHP, as in wp-load.php.
	}

	/* ------------------------------------------ the constants of this site */

	/**
	 * What a wp-config.php defines as a plain value (a number, a text, true or
	 * false) that this site has now: so a line in a branch that does not run
	 * is none. The file is read, never run.
	 *
	 * @param string $text Its text.
	 * @return array{go:array<string,mixed>,left:array<string,bool>} The values
	 *         that go along, and the names of all others; a line without a
	 *         plain name by its place.
	 */
	private static function constants( $text ) {
		$said   = array(
			'go'   => array(),
			'left' => array(),
		);
		$tokens = array();
		foreach ( '' === $text ? array() : token_get_all( $text ) as $token ) {
			if ( ! is_array( $token ) || ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$tokens[] = is_array( $token ) ? $token : array( 0, $token );
			}
		}
		foreach ( $tokens as $n => $token ) {
			if ( ! in_array( $token[0], array( T_STRING, T_NAME_FULLY_QUALIFIED ), true ) || 'define' !== strtolower( ltrim( $token[1], '\\' ) ) || '(' !== ( $tokens[ $n + 1 ][1] ?? '' ) ) {
				continue;
			}
			$name  = self::plain( $tokens[ $n + 2 ] ?? array( 0, '' ) );
			$minus = '-' === ( $tokens[ $n + 4 ][1] ?? '' ) ? 1 : 0;
			$value = self::plain( $tokens[ $n + 4 + $minus ] ?? array( 0, '' ) );
			if ( $minus ) {
				$value = is_int( $value ) || is_float( $value ) ? -$value : null;
			}
			$plain = is_string( $name ) && ',' === $tokens[ $n + 3 ][1] && null !== $value && ')' === ( $tokens[ $n + 5 + $minus ][1] ?? '' );
			if ( $plain && defined( $name ) && constant( $name ) === $value && self::goes( $name, $value ) ) {
				$said['go'][ $name ] = $value;
			} else {
				$said['left'][ is_string( $name ) ? $name : "\0$n" ] = true;
			}
		}
		$said['left'] = array_diff_key( $said['left'], $said['go'] );
		return $said;
	}

	/**
	 * The value of one token, where it is a plain one.
	 *
	 * @param array $token Id and text.
	 * @return string|int|float|bool|null Null for anything else, a text with a
	 *                                    stroke in it too: none of those goes.
	 */
	private static function plain( array $token ) {
		if ( T_CONSTANT_ENCAPSED_STRING === $token[0] ) {
			return false === strpos( $token[1], '\\' ) ? substr( $token[1], 1, -1 ) : null;
		}
		$number = str_replace( '_', '', $token[1] );
		if ( T_LNUMBER === $token[0] ) {
			return intval( $number, 0 );
		}
		if ( T_DNUMBER === $token[0] ) {
			return (float) $number;
		}
		return T_STRING === $token[0] ? ( array( 'true' => true, 'false' => false )[ strtolower( $token[1] ) ] ?? null ) : null;
	}

	/**
	 * Whether a constant of this site is one of its copy too: none of NEVER,
	 * and no text that could be a path or an address, or that names the host
	 * or the tables of this site.
	 *
	 * @param string                $name  Name.
	 * @param string|int|float|bool $value Value.
	 * @return bool
	 */
	private static function goes( $name, $value ) {
		global $wpdb;
		foreach ( self::NEVER as $never ) {
			if ( 1 === preg_match( $never, $name ) ) {
				return false;
			}
		}
		if ( 1 !== preg_match( '/^[A-Za-z_][A-Za-z0-9_]*\z/', $name ) || ( 'WP_DEBUG_LOG' === $name && is_string( $value ) ) ) {
			return false;
		}
		if ( ! is_string( $value ) ) {
			return true;
		}
		$names = array( (string) $wpdb->prefix );
		foreach ( array( get_option( 'home' ), get_option( 'siteurl' ) ) as $address ) {
			$names[] = (string) preg_replace( '/^www\./i', '', (string) wp_parse_url( (string) $address, PHP_URL_HOST ) );
		}
		foreach ( array_filter( $names, 'strlen' ) as $of_this_site ) {
			if ( false !== stripos( $value, $of_this_site ) ) {
				return false;
			}
		}
		return false === strpbrk( $value, '/\\' );
	}

	/* ------------------------------------------------------- the database */

	/**
	 * Whether the values of this site lead to the tables of the copy, over a
	 * connection of its own that is made as WordPress makes one
	 * (wpdb::db_connect()): a db.php of this site may use others.
	 *
	 * @param array $order Order.
	 * @return bool
	 */
	private static function reaches( array $order ) {
		global $wpdb;
		try {
			list( $host, $port, $socket, $ipv6 ) = $wpdb->parse_db_host( DB_HOST ) ?: array( DB_HOST, null, null, false );
			$link = new mysqli(); // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__mysqli -- wpdb ends the request where it does not connect.
			$link->options( MYSQLI_OPT_CONNECT_TIMEOUT, 10 );
			if ( ! @$link->real_connect( $ipv6 && extension_loaded( 'mysqlnd' ) ? "[$host]" : $host, DB_USER, DB_PASSWORD, DB_NAME, $port, $socket, defined( 'MYSQL_CLIENT_FLAGS' ) ? MYSQL_CLIENT_FLAGS : 0 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- no is an answer.
				return false;
			}
			$rows  = $link->query( "SELECT TABLE_COMMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $link->real_escape_string( $order['prefix'] . AB_MCP_Own_Copy_Db::BADGE ) . "'" );
			$badge = $rows ? $rows->fetch_row() : null;
			$link->close();
			return $order['id'] === ( $badge[0] ?? null );
		} catch ( Throwable $e ) {
			// A constant that is not there, or mysqli where it throws.
			return false;
		}
	}
}
