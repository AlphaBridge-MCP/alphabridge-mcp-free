<?php
/**
 * The first step of a staging copy this site makes of itself
 * (AB_MCP_Own_Copy, step check): whether there can be one, before anything
 * is made. It only reads, and it asks this site over HTTP; where it is in
 * doubt, there is no copy, and it never says yes where a later step would
 * stop: what AB_MCP_Sync_Copy asks of a site it prepares and of a copy that
 * reports is asked here the same way. The first reason found stops the order
 * with its code, the cheap questions first:
 *
 *  - multisite: a network;
 *  - is_copy: this site is a staging copy itself;
 *  - same_db: its address is not the one its database has
 *    (AB_MCP_Sync_Copy::own());
 *  - two_addresses: its rows home and siteurl name two, and a copy has one
 *    (address());
 *  - no_https: its address is not https; a local one is no exception;
 *  - content_outside: wp-content, the plugins, the must-use plugins or the
 *    uploads lie outside the folder of WordPress, by a link too;
 *  - not_writable: the folder of WordPress takes no new folder;
 *  - unread: the tables do not read, or the folder of WordPress does not;
 *  - engine: a table of this site is neither InnoDB nor MyISAM nor Aria (at
 *    names it: table);
 *  - shared_users: the accounts are in the tables of another installation, or
 *    in another database;
 *  - disk: less free space than the files and the tables take and a reserve
 *    (at says need and free);
 *  - self: this site does not reach its own front page the way its copy will
 *    (AB_MCP_Outbound: only under a name whose every address is public);
 *  - name_taken: this site answers to the address of the copy, and to those
 *    of the next names, with something else than 404;
 *  - unread and no_place of AB_MCP_Own_Copy_Place for the next name.
 *
 * The files are counted over as many pieces as it takes (walk()). Done, at
 * holds the figures: name, url, bytes and files, closed (folders that do not
 * read), installations (folders of another WordPress, left out), tables
 * (bytes) and free (null where the server does not say). An order that
 * stopped begins with the first question again.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-protected-store.php';
require_once dirname( __DIR__ ) . '/sync/class-sync-copy.php';
require_once dirname( __DIR__ ) . '/sync/class-sync-env.php';
require_once __DIR__ . '/class-own-copy-place.php';
require_once __DIR__ . '/class-own-copy-values.php';

/**
 * What the check asks of the disk; a test gives another one.
 */
class AB_MCP_Own_Copy_Disk {

	/**
	 * The names in a folder, always in the same order.
	 *
	 * @param string $dir Folder.
	 * @return string[]|null Null where it does not read.
	 */
	public function names( $dir ) {
		$names = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder that does not read: null.
		return is_array( $names ) ? array_values( array_diff( array_map( 'strval', $names ), array( '.', '..' ) ) ) : null;
	}

	/**
	 * What lstat() says of a path: a link is not followed.
	 *
	 * @param string $path Path.
	 * @return array|null Null where it is gone.
	 */
	public function stat( $path ) {
		$stat = @lstat( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- gone since the folder was read: null.
		return is_array( $stat ) ? $stat : null;
	}

	/**
	 * The free bytes of the disk of a folder.
	 *
	 * @param string $dir Folder.
	 * @return int|null Null where the server does not say.
	 */
	public function free( $dir ) {
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $dir ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- not allowed or not known: null.
		return is_int( $free ) || is_float( $free ) ? (int) $free : null;
	}
}

/**
 * Class AB_MCP_Own_Copy_Check
 */
final class AB_MCP_Own_Copy_Check {

	/** The kinds of table a copy takes, in lower case. */
	const ENGINES = array( 'innodb', 'myisam', 'aria' );

	/** The reserve of free space: this part of what the copy takes, and at least RESERVE_MIN bytes. */
	const RESERVE     = 0.2;
	const RESERVE_MIN = 524288000;

	/** Names asked for at most. */
	const NAMES = 5;

	/** Seconds one request to this site may take. */
	const TIMEOUT = 10;

	/** Entries of a folder counted before the clock is asked, so each piece gets on. */
	const TICK = 64;

	/** Folders right in wp-content that are caches or backups; those in the uploads: AB_MCP_Sync_Env. */
	const CONTENT_LEFT = '#^(?:cache|upgrade|ai1wm-backups|updraft|backups[^/]*|wpvividbackups)\z#i';

	/** @var AB_MCP_Own_Copy_Disk|null Set by tests only. */
	public static $disk = null;

	/**
	 * The worker (AB_MCP_Own_Copy).
	 *
	 * @param array $order Order.
	 * @param float $until When the time of the request is used up.
	 * @return array{done:bool,at:array,code:string,name?:string}
	 */
	public static function run( array $order, $until ) {
		$at = $order['at'];
		if ( ! isset( $at['walk'] ) ) {
			return self::first();
		}
		if ( array() !== $at['walk']['stack'] ) {
			$at['walk'] = self::walk( $at['walk'], $until );
			return self::goes_on( $at );
		}
		return isset( $at['asked'] ) ? self::name( $order['name'], $at ) : self::room( $at );
	}

	/**
	 * @param array $at Where it stands.
	 * @return array{done:bool,at:array,code:string}
	 */
	private static function goes_on( array $at ) {
		return array(
			'done' => false,
			'at'   => $at,
			'code' => '',
		);
	}

	/**
	 * @param string $code Why there is no copy.
	 * @param array  $at   What is said with it.
	 * @return array{done:bool,at:array,code:string}
	 */
	private static function stop( $code, array $at = array() ) {
		return array(
			'done' => false,
			'at'   => $at,
			'code' => $code,
		);
	}

	/* ------------------------------------------- the questions, in order */

	/**
	 * What needs no count: up to the tables.
	 *
	 * @return array{done:bool,at:array,code:string}
	 */
	private static function first() {
		if ( is_multisite() ) {
			return self::stop( 'multisite' );
		}
		if ( self::is_copy() ) {
			return self::stop( 'is_copy' );
		}
		$own = AB_MCP_Sync_Copy::own();
		if ( '' === $own ) {
			return self::stop( 'same_db' );
		}
		$address = self::address();
		if ( null === $address ) {
			return self::stop( 'unread' );
		}
		// The copy gets its address from the siteurl WordPress uses, which wp-config.php can name too.
		if ( '' === $address || AB_MCP_Own_Copy_Values::address( (string) get_option( 'siteurl' ) ) !== $address ) {
			return self::stop( 'two_addresses' );
		}
		// The copy is prepared for the address of the site and lies below that of WordPress.
		if ( 0 !== strpos( $own, 'https://' ) || 0 !== stripos( (string) get_option( 'siteurl' ), 'https://' ) ) {
			return self::stop( 'no_https' );
		}
		if ( self::content_outside() ) {
			return self::stop( 'content_outside' );
		}
		if ( ! is_writable( ABSPATH ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- asked only.
			return self::stop( 'not_writable' );
		}
		$all = self::all_tables();
		if ( null === $all ) {
			return self::stop( 'unread' );
		}
		$bytes = 0;
		foreach ( self::own_tables( $all ) as $table ) {
			if ( ! in_array( strtolower( $table['engine'] ), self::ENGINES, true ) ) {
				return self::stop( 'engine', array( 'table' => $table['name'] ) );
			}
			$bytes += $table['bytes'];
		}
		if ( self::shared_users( $all ) ) {
			return self::stop( 'shared_users' );
		}
		return self::goes_on(
			array(
				'tables' => $bytes,
				'walk'   => array(
					'stack'         => array( array( '', 0 ) ),
					'bytes'         => 0,
					'files'         => 0,
					'closed'        => 0,
					'installations' => 0,
				),
			)
		);
	}

	/**
	 * Whether this site is a staging copy: a person confirmed it as one, or
	 * it carries the mark of a copy «Make a staging copy» prepared elsewhere.
	 *
	 * @return bool
	 */
	private static function is_copy() {
		return AB_MCP_Staging::ROLE_STAGING === AB_MCP_Staging::role() || '' !== AB_MCP_Sync_Copy::copy_line();
	}

	/**
	 * The one address the rows home and siteurl name, past every cache and
	 * filter; the scheme and a slash at the end make no other one.
	 *
	 * @return string|null As AB_MCP_Own_Copy_Values::address() gives it; ''
	 *                     where they name two or none, null where they do not
	 *                     read.
	 */
	public static function address() {
		$rows = array_map( array( 'AB_MCP_Sync_Order', 'row_read' ), array( 'home', 'siteurl' ) );
		if ( in_array( false, $rows, true ) ) {
			return null;
		}
		$rows = array_unique( array_map( array( 'AB_MCP_Own_Copy_Values', 'address' ), array_map( 'strval', $rows ) ) );
		return 1 === count( $rows ) ? $rows[0] : '';
	}

	/**
	 * Whether one of the folders of the content lies outside that of
	 * WordPress, links followed. One that is not there yet lies where the
	 * nearest folder above it does.
	 *
	 * @return bool
	 */
	private static function content_outside() {
		$root = realpath( ABSPATH );
		foreach ( array( WP_CONTENT_DIR, WP_PLUGIN_DIR, WPMU_PLUGIN_DIR, self::uploads() ) as $dir ) {
			$real = realpath( $dir );
			while ( false === $real && dirname( $dir ) !== $dir ) {
				$dir  = dirname( $dir );
				$real = realpath( $dir );
			}
			if ( false === $root || false === $real || 0 !== strpos( $real . DIRECTORY_SEPARATOR, $root . DIRECTORY_SEPARATOR ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the accounts of this site are in the tables of another
	 * installation or not in this database at all (CUSTOM_USER_TABLE,
	 * CUSTOM_USER_META_TABLE).
	 *
	 * @param array[] $all all_tables().
	 * @return bool
	 */
	private static function shared_users( array $all ) {
		global $wpdb;
		$names  = array_column( $all, 'name' );
		$others = self::other_installations( $names, $wpdb->prefix );
		foreach ( array( $wpdb->users, $wpdb->usermeta ) as $table ) {
			if ( ! in_array( strtolower( $table ), array_map( 'strtolower', $names ), true ) || '' !== self::installation_of( $table, $others, $wpdb->prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * After the count: whether the copy has room, and whether this site
	 * reaches itself.
	 *
	 * @param array $at Where it stands.
	 * @return array{done:bool,at:array,code:string}
	 */
	private static function room( array $at ) {
		// No file at all: the folder of WordPress did not read.
		if ( 0 === $at['walk']['files'] ) {
			return self::stop( 'unread' );
		}
		$takes = $at['walk']['bytes'] + $at['tables'];
		$need  = $takes + self::reserve( $takes );
		$free  = self::disk()->free( ABSPATH );
		if ( null !== $free && $free < $need ) {
			return self::stop(
				'disk',
				array(
					'need' => $need,
					'free' => $free,
				)
			);
		}
		$status = self::ask( home_url( '/' ) );
		if ( null === $status || $status < 200 || $status >= 400 ) {
			return self::stop( 'self' );
		}
		$at['free']  = $free;
		$at['asked'] = 0;
		return self::goes_on( $at );
	}

	/**
	 * The bytes that stay free beside a copy.
	 *
	 * @param int $takes The bytes it takes.
	 * @return int
	 */
	private static function reserve( $takes ) {
		return max( self::RESERVE_MIN, (int) ceil( $takes * self::RESERVE ) );
	}

	/**
	 * Whether less is free by now than that reserve, where the server says.
	 *
	 * @param array $figures What this check counted (bytes, tables).
	 * @return bool
	 */
	public static function low( array $figures ) {
		$free = self::disk()->free( ABSPATH );
		return null !== $free && $free < self::reserve( (int) ( $figures['bytes'] ?? 0 ) + (int) ( $figures['tables'] ?? 0 ) );
	}

	/**
	 * Whether nobody answers to the address of the copy: also no plugin that
	 * serves a page no post or folder stands for. One name a piece, so each
	 * request to this site has time.
	 *
	 * @param string $name The name of the order.
	 * @param array  $at   Where it stands.
	 * @return array{done:bool,at:array,code:string,name?:string}
	 */
	private static function name( $name, array $at ) {
		$free = AB_MCP_Own_Copy_Place::free_name( $name );
		if ( null === $free ) {
			return self::stop( AB_MCP_Own_Copy_Place::UNREAD );
		}
		$url    = AB_MCP_Own_Copy_Place::url( $name );
		$status = $free ? self::ask( $url . '/' ) : 0;
		if ( null === $status ) {
			return self::stop( 'self' );
		}
		if ( 404 === $status ) {
			return array(
				'done' => true,
				'at'   => array(
					'name'          => $name,
					'url'           => $url,
					'bytes'         => $at['walk']['bytes'],
					'files'         => $at['walk']['files'],
					'closed'        => $at['walk']['closed'],
					'installations' => $at['walk']['installations'],
					'tables'        => $at['tables'],
					'free'          => $at['free'],
				),
				'code' => '',
			);
		}
		++$at['asked'];
		if ( $at['asked'] >= self::NAMES ) {
			return self::stop( 'name_taken' );
		}
		$next = AB_MCP_Own_Copy_Place::name( $name );
		if ( AB_MCP_Own_Copy_Place::UNREAD === $next || AB_MCP_Own_Copy_Place::NO_PLACE === $next ) {
			return self::stop( $next );
		}
		return array( 'name' => $next ) + self::goes_on( $at );
	}

	/**
	 * What this site answers to one of its own addresses, no redirect
	 * followed: as the copy will ask it when it reports
	 * (AB_MCP_Sync_Copy::claim()), and as this site will ask the copy.
	 *
	 * @param string $url Address.
	 * @return int|null The status, null for no answer.
	 */
	private static function ask( $url ) {
		$said = AB_MCP_Outbound::get(
			$url,
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				'headers'             => array( 'Cache-Control' => 'no-cache' ),
				'limit_response_size' => 1024,
			)
		);
		return is_wp_error( $said ) ? null : (int) wp_remote_retrieve_response_code( $said );
	}

	/* --------------------------------------------------------- the tables */

	/**
	 * Every table of the database, past every cache.
	 *
	 * @return array<int,array{name:string,engine:string,bytes:int}>|null Null
	 *         where the database does not answer; no table at all is no answer
	 *         either. A view has no engine ('').
	 */
	public static function all_tables() {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$rows  = $wpdb->query( 'SELECT TABLE_NAME AS name, ENGINE AS engine, DATA_LENGTH + INDEX_LENGTH AS bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- what is there now.
		$wpdb->suppress_errors( $quiet );
		if ( ! $rows ) {
			return null;
		}
		$all = array();
		foreach ( $wpdb->last_result as $row ) {
			$all[] = array(
				'name'   => (string) $row->name,
				'engine' => (string) $row->engine,
				'bytes'  => (int) $row->bytes,
			);
		}
		return $all;
	}

	/**
	 * The tables of this site: those of its prefix that are not another
	 * installation's, and its users and usermeta, whatever they are called.
	 *
	 * @param array[] $all all_tables().
	 * @return array[] Those of them.
	 */
	public static function own_tables( array $all ) {
		global $wpdb;
		$others = self::other_installations( array_column( $all, 'name' ), $wpdb->prefix );
		$users  = array( strtolower( $wpdb->users ), strtolower( $wpdb->usermeta ) );
		return array_filter(
			$all,
			static function ( $table ) use ( $wpdb, $others, $users ) {
				return in_array( strtolower( $table['name'] ), $users, true )
					|| ( 0 === strncasecmp( $table['name'], $wpdb->prefix, strlen( $wpdb->prefix ) ) && '' === self::installation_of( $table['name'], $others, $wpdb->prefix ) );
			}
		);
	}

	/**
	 * The prefixes of the other WordPress installations in this database: one
	 * is known by three tables that start alike, "…options", "…posts" and
	 * "…term_taxonomy"; a plugin may have the first two (a forum with
	 * "wp_sfoptions" and "wp_sfposts"). Without regard to case, as a server
	 * may store names either way. As AB_MCP_Pro_SQL_Guard of the Pro add-on
	 * knows them.
	 *
	 * @param string[] $tables The names of all tables of the database.
	 * @param string   $own    The prefix of this installation.
	 * @return string[] In lower case, without this installation's own.
	 */
	public static function other_installations( array $tables, $own ) {
		$tables = array_map( 'strtolower', $tables );
		$own    = strtolower( $own );
		$out    = array();
		foreach ( $tables as $table ) {
			$prefix = 'options' === substr( $table, -7 ) ? substr( $table, 0, -7 ) : '';
			if ( '' !== $prefix && $prefix !== $own && in_array( $prefix . 'posts', $tables, true ) && in_array( $prefix . 'term_taxonomy', $tables, true ) ) {
				$out[] = $prefix;
			}
		}
		return $out;
	}

	/**
	 * Which of the other installations a table belongs to. The longest prefix
	 * decides: beside "wp_shop_", "wp_shop_orders" is not "wp_"'s.
	 *
	 * @param string   $table  The name of a table.
	 * @param string[] $others other_installations().
	 * @param string   $own    The prefix of this installation.
	 * @return string That prefix; '' for a table of this installation or of none.
	 */
	public static function installation_of( $table, array $others, $own ) {
		$table = strtolower( $table );
		$own   = strtolower( $own );
		$found = '';
		foreach ( array_merge( array( $own ), $others ) as $prefix ) {
			if ( strlen( $prefix ) > strlen( $found ) && 0 === strpos( $table, $prefix ) ) {
				$found = $prefix;
			}
		}
		return $found === $own ? '' : $found;
	}

	/* ---------------------------------------------------------- the files */

	/**
	 * Count on, folder by folder, until the time is used up: bytes and files
	 * below the folder of WordPress, without links, without what a copy
	 * leaves out (left_out()), and without another WordPress below this one
	 * (other_installation()).
	 *
	 * stack holds the folders on the way to where it stands, each with the
	 * place in it that comes next, so it is as long as the folders are deep.
	 * A folder is written in percent signs: its name need not be UTF-8, and
	 * JSON holds nothing else.
	 *
	 * @param array{stack:array,bytes:int,files:int,closed:int,installations:int} $walk  Where it stands.
	 * @param float                                                               $until When the time is used up.
	 * @return array{stack:array,bytes:int,files:int,closed:int,installations:int}
	 */
	private static function walk( array $walk, $until ) {
		$disk    = self::disk();
		$root    = (string) realpath( ABSPATH );
		$content = self::below( $root, WP_CONTENT_DIR );
		$uploads = self::below( $root, self::uploads() );
		$lists   = array();
		$seen    = 0;
		while ( array() !== $walk['stack'] ) {
			$top                  = count( $walk['stack'] ) - 1;
			list( $code, $next )  = $walk['stack'][ $top ];
			$dir                  = rawurldecode( $code );
			$lists[ $top ]        = $lists[ $top ] ?? $disk->names( rtrim( $root . '/' . $dir, '/' ) );
			$walk['closed']      += null === $lists[ $top ] ? 1 : 0;
			$names                = (array) $lists[ $top ];
			for ( $count = count( $names ); $next < $count; $next++ ) {
				$walk['stack'][ $top ][1] = $next;
				if ( ++$seen > self::TICK && microtime( true ) >= $until ) {
					return $walk;
				}
				$path = ltrim( $dir . '/' . $names[ $next ], '/' );
				$stat = $disk->stat( $root . '/' . $path );
				$kind = null === $stat ? 0 : $stat['mode'] & 0170000;
				if ( ( 0040000 !== $kind && 0100000 !== $kind ) || self::left_out( $path, 0040000 === $kind, $content, $uploads ) ) {
					continue;
				}
				if ( 0040000 === $kind && self::other_installation( $root . '/' . $path ) ) {
					++$walk['installations'];
					continue;
				}
				if ( 0040000 === $kind ) {
					$walk['stack'][ $top ][1] = $next + 1;
					$walk['stack'][]          = array( rawurlencode( $path ), 0 );
					continue 2;
				}
				$walk['bytes'] += $stat['size'];
				++$walk['files'];
			}
			unset( $lists[ $top ] );
			array_pop( $walk['stack'] );
		}
		return $walk;
	}

	/**
	 * Whether a folder is that of another WordPress installation, as a shop
	 * beside the site has one: it has a core of its own. The copy does not
	 * need it, and its wp-config.php would lead to its own live database. Never
	 * the folder of this WordPress.
	 *
	 * @param string $dir Folder, its whole path.
	 * @return bool
	 */
	public static function other_installation( $dir ) {
		$disk = self::disk();
		$dir  = rtrim( $dir, '/' );
		return null !== $disk->stat( $dir . '/wp-load.php' ) && null !== $disk->stat( $dir . '/wp-includes/version.php' ) && realpath( $dir ) !== realpath( ABSPATH );
	}

	/**
	 * Whether a copy leaves a file or folder out: a cache, a backup, what
	 * people sent this site (the lists of the takeover for the uploads) and
	 * the folders of this plugin.
	 *
	 * @param string $path    Path below the folder of WordPress.
	 * @param bool   $folder  Whether it is a folder.
	 * @param string $content wp-content below the folder of WordPress.
	 * @param string $uploads The uploads below it.
	 * @return bool
	 */
	private static function left_out( $path, $folder, $content, $uploads ) {
		if ( 0 === strpos( $path, $uploads . '/' ) ) {
			$in = substr( $path, strlen( $uploads ) + 1 );
			return AB_MCP_Sync_Env::private_upload( $in, $folder )
				|| ( $folder ? isset( AB_MCP_Sync_Env::UPLOAD_CACHES[ strtolower( $in ) ] ) : AB_MCP_Sync_Env::cache_way( $in, false ) )
				|| in_array( $in, AB_MCP_Sync_Env::OWN_UPLOADS, true )
				|| ( false === strpos( $in, '/' ) && 0 === strpos( $in, AB_MCP_Sync_Env::OWN_UPLOADS_PREFIX ) );
		}
		if ( 0 === strpos( $path, $content . '/' ) ) {
			return 1 === preg_match( self::CONTENT_LEFT, substr( $path, strlen( $content ) + 1 ) );
		}
		return AB_MCP_Protected_Store::PARENT === $path;
	}

	/**
	 * A folder below another, links followed.
	 *
	 * @param string $root The folder above, as realpath() gives it.
	 * @param string $dir  A folder in it (content_outside()).
	 * @return string The way from the one to the other; for one that is not there, a name no path has.
	 */
	private static function below( $root, $dir ) {
		$real = realpath( $dir );
		return false === $real ? "\0" : str_replace( '\\', '/', ltrim( substr( $real, strlen( $root ) ), '/\\' ) );
	}

	/**
	 * @return string The folder of the uploads; it is not made.
	 */
	private static function uploads() {
		return (string) wp_upload_dir( null, false )['basedir'];
	}

	/**
	 * @return AB_MCP_Own_Copy_Disk
	 */
	private static function disk() {
		return self::$disk ?? new AB_MCP_Own_Copy_Disk();
	}
}
