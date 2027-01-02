<?php
/**
 * Where a staging copy this site makes of itself goes (AB_MCP_Own_Copy): its
 * folder in that of WordPress, its address and the prefix of its tables, so
 * that nothing of this site and nothing of another site in the same database
 * is hit. It only reads; nothing is taken here.
 *
 * Where the database does not answer, the answer is UNREAD, never «free».
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Own_Copy_Place
 */
final class AB_MCP_Own_Copy_Place {

	/** The answer of name() and prefix() where the database does not answer. */
	const UNREAD = 'unread';

	/** Their answer where none is free. */
	const NO_PLACE = 'no_place';

	/** A name that name() gives. */
	const NAME = '/^staging(-([2-9]|[1-9][0-9]))?\z/';

	/** A prefix that prefix() gives. */
	const PREFIX = '/^abs[1-9][0-9]?_\z/';

	/** The last number tried, of a name and of a prefix. */
	const LAST = 99;

	/* ------------------------------------------------- folder and address */

	/**
	 * The first free name: staging, staging-2, … staging-99.
	 *
	 * @param string $after Only those after this name; '' for all.
	 * @return string The name, UNREAD or NO_PLACE.
	 */
	public static function name( $after = '' ) {
		for ( $n = '' === $after ? 1 : max( 1, (int) substr( $after, strlen( 'staging-' ) ) ) + 1; $n <= self::LAST; $n++ ) {
			$name = 1 === $n ? 'staging' : 'staging-' . $n;
			$free = self::free_name( $name );
			if ( null === $free ) {
				return self::UNREAD;
			}
			if ( $free ) {
				return $name;
			}
		}
		return self::NO_PLACE;
	}

	/**
	 * Whether nothing has this name now: nothing in the folder of WordPress
	 * (a link that leads nowhere counts), no address this site gives its
	 * contents (bases()), no post and no term of any kind, in any status; a
	 * post in the trash gets its name back when it is restored.
	 *
	 * @param string $name Name.
	 * @return bool|null Null where the database does not answer.
	 */
	public static function free_name( $name ) {
		global $wpdb;
		if ( file_exists( ABSPATH . $name ) || is_link( ABSPATH . $name ) || in_array( strtolower( $name ), self::bases(), true ) ) {
			return false;
		}
		$posts = self::count( $wpdb->prepare( "SELECT 1 FROM {$wpdb->posts} WHERE post_name IN ( %s, %s ) LIMIT 1", $name, $name . '__trashed' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
		$terms = self::count( $wpdb->prepare( "SELECT 1 FROM {$wpdb->terms} WHERE slug = %s LIMIT 1", $name ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
		if ( false === $posts || false === $terms ) {
			return null;
		}
		return 0 === $posts + $terms;
	}

	/**
	 * The address of a copy of this name: below that of WordPress itself
	 * (siteurl, not home), as its folder is.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function url( $name ) {
		return untrailingslashit( (string) get_option( 'siteurl' ) ) . '/' . $name;
	}

	/**
	 * The first part of every address this site makes of its permalinks, its
	 * post types and its taxonomies, in lower case.
	 *
	 * @return string[]
	 */
	private static function bases() {
		$paths = array( get_option( 'permalink_structure' ), get_option( 'category_base' ), get_option( 'tag_base' ) );
		foreach ( array( get_post_types( array(), 'objects' ), get_taxonomies( array(), 'objects' ) ) as $kinds ) {
			foreach ( $kinds as $kind ) {
				$paths[] = $kind->rewrite['slug'] ?? '';
				$paths[] = $kind->has_archive ?? '';
			}
		}
		$bases = array();
		foreach ( array_filter( $paths, 'is_string' ) as $path ) {
			$bases[] = strtolower( explode( '/', ltrim( $path, '/' ) )[0] );
		}
		return $bases;
	}

	/* ------------------------------------------------------------- tables */

	/**
	 * The first free prefix: abs1_, abs2_, … abs99_; a choice for now, which
	 * its first table takes. Free is one no table begins with, and that does
	 * not overlap the prefix of a site in this database: this one, and every
	 * name that ends in options without that end (wpoptions: wp; options: the
	 * empty prefix). Upper and lower case are the same throughout, as they
	 * are for a server with lower_case_table_names.
	 *
	 * @param string[]|null $tables The names of the tables; null reads them.
	 * @return string The prefix, UNREAD or NO_PLACE.
	 */
	public static function prefix( $tables = null ) {
		global $wpdb;
		if ( null === $tables ) {
			// No table at all is no answer either: this site has some.
			if ( ! self::count( 'SHOW TABLES' ) ) {
				return self::UNREAD;
			}
			$tables = $wpdb->get_col( null );
		}
		$sites = array( (string) $wpdb->prefix, (string) $wpdb->base_prefix );
		foreach ( $tables as $table ) {
			if ( 'options' === strtolower( substr( $table, -7 ) ) ) {
				$sites[] = substr( $table, 0, -7 );
			}
		}
		for ( $n = 1; $n <= self::LAST; $n++ ) {
			$prefix = 'abs' . $n . '_';
			foreach ( $sites as $site ) {
				if ( self::overlaps( $site, $prefix ) ) {
					continue 2;
				}
			}
			foreach ( $tables as $table ) {
				if ( 0 === strncasecmp( $table, $prefix, strlen( $prefix ) ) ) {
					continue 2;
				}
			}
			return $prefix;
		}
		return self::NO_PLACE;
	}

	/**
	 * Whether one of two prefixes is the beginning of the other, in upper or
	 * lower case: then tables of the one look like tables of the other. The
	 * empty one overlaps every other.
	 *
	 * @param string $a A prefix.
	 * @param string $b Another.
	 * @return bool
	 */
	public static function overlaps( $a, $b ) {
		return 0 === strncasecmp( $a, $b, min( strlen( $a ), strlen( $b ) ) );
	}

	/**
	 * How many rows a question finds; they stay in $wpdb.
	 *
	 * @param string $sql Statement that only reads.
	 * @return int|false False where the database does not answer.
	 */
	private static function count( $sql ) {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$rows  = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- prepared by the callers; what is there now, past every cache.
		$wpdb->suppress_errors( $quiet );
		return false === $rows ? false : (int) $rows;
	}
}
