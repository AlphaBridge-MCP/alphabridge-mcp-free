<?php
/**
 * The tables of a staging copy this site makes of itself (AB_MCP_Own_Copy,
 * step tables): every table of this site, empty, under the prefix of the
 * copy. This site is only read. Which tables are its own, the check says
 * (AB_MCP_Own_Copy_Check::own_tables()); what is made, is made by
 * AB_MCP_Own_Copy_Db.
 *
 * The first piece takes the prefix; where it is somebody else's by now, the
 * order goes on with the next free one. Every further piece reads the tables
 * anew and makes those the copy does not have, until the time is used up; it
 * is done once none is missing. So nothing is counted, each piece can be
 * repeated, and a table that came to this site in between is in the copy.
 *
 * Every table is asked for its kind and its new name before the first one is
 * made. What stops the order (at says more where it stands here):
 *
 *  - no_place: no prefix is free;
 *  - engine: a table is neither InnoDB nor MyISAM nor Aria (any more), such
 *    as a MERGE table, which would write into tables of this site (table);
 *  - twice: another table has the same name in the copy, as wp_posts and
 *    WP_posts have on a server that tells upper from lower case (table);
 *  - name_long: its name in the copy has more characters than a name may
 *    have (table);
 *  - create: the database does not make a table: no right, no room, or
 *    something else has it locked (table, and error, the number the database
 *    gives);
 *  - not_ours: the badge of the copy went or is another one;
 *  - unread, lost: as AB_MCP_Own_Copy says; outside: AB_MCP_Own_Copy_Db.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-own-copy-check.php';
require_once __DIR__ . '/class-own-copy-db.php';

/**
 * Class AB_MCP_Own_Copy_Tables
 */
final class AB_MCP_Own_Copy_Tables {

	/** Characters a name of a table may have. */
	const NAME_MAX = 64;

	/**
	 * The worker (AB_MCP_Own_Copy).
	 *
	 * @param array $order Order.
	 * @param float $until When the time of the request is used up.
	 * @return array{done:bool,at:array,code:string,prefix?:string}
	 */
	public static function run( array $order, $until ) {
		$db = new AB_MCP_Own_Copy_Db( $order );
		if ( ! isset( $order['at']['taken'] ) ) {
			return self::take( $db );
		}
		$owns = $db->owns();
		$all  = AB_MCP_Own_Copy_Check::all_tables();
		if ( null === $owns || null === $all ) {
			return self::said( true, 'unread' );
		}
		if ( ! $owns ) {
			return self::said( true, 'not_ours' );
		}
		$new = self::names( AB_MCP_Own_Copy_Check::own_tables( $all ), $order['prefix'] );
		foreach ( $new as $name => $table ) {
			if ( ! in_array( strtolower( $table['engine'] ), AB_MCP_Own_Copy_Check::ENGINES, true ) ) {
				return self::said( true, 'engine', array( 'table' => $table['name'] ) );
			}
			if ( isset( $table['twice'] ) ) {
				return self::said( true, 'twice', array( 'table' => $table['name'] ) );
			}
			if ( mb_strlen( $name, 'UTF-8' ) > self::NAME_MAX ) {
				return self::said( true, 'name_long', array( 'table' => $table['name'] ) );
			}
		}
		$missing = array_diff_key( $new, array_flip( array_column( $all, 'name' ) ) );
		foreach ( $missing as $name => $table ) {
			$code = $db->create( $name, $table['name'] );
			if ( '' !== $code ) {
				return self::said( true, $code, array( 'table' => $table['name'] ) + $db->refused() );
			}
			if ( microtime( true ) >= $until ) {
				break;
			}
		}
		return array( 'done' => array() === $missing ) + self::said( true, '' );
	}

	/**
	 * Take the prefix, or give the next free one; the piece after this takes
	 * that, once it is stored.
	 *
	 * @param AB_MCP_Own_Copy_Db $db The one place that writes.
	 * @return array{done:bool,at:array,code:string,prefix?:string}
	 */
	private static function take( AB_MCP_Own_Copy_Db $db ) {
		$code = $db->take();
		if ( 'taken' !== $code ) {
			return self::said( '' === $code, $code, 'create' === $code ? $db->refused() : array() );
		}
		$next = AB_MCP_Own_Copy_Place::prefix();
		if ( AB_MCP_Own_Copy_Place::UNREAD === $next || AB_MCP_Own_Copy_Place::NO_PLACE === $next ) {
			return self::said( false, $next );
		}
		return array( 'prefix' => $next ) + self::said( false, '' );
	}

	/**
	 * @param bool   $taken Whether the prefix is this order's.
	 * @param string $code  Code, '' to go on.
	 * @param array  $more  What is said with it.
	 * @return array{done:bool,at:array,code:string}
	 */
	private static function said( $taken, $code, array $more = array() ) {
		return array(
			'done' => false,
			'at'   => ( $taken ? array( 'taken' => true ) : array() ) + $more,
			'code' => $code,
		);
	}

	/**
	 * The tables of this site by their names in the copy: its prefix instead
	 * of that of this site. The accounts are users and usermeta there,
	 * whatever this site calls them, and an old table of that name beside them
	 * stays away; so does the badge of a copy this site was itself once.
	 *
	 * @param array[] $own    AB_MCP_Own_Copy_Check::own_tables().
	 * @param string  $prefix The prefix of the copy.
	 * @return array<string,array> Each as own_tables() gives it, with twice
	 *                             where another one has this name too.
	 */
	private static function names( array $own, $prefix ) {
		global $wpdb;
		$accounts = array(
			strtolower( $wpdb->users )    => 'users',
			strtolower( $wpdb->usermeta ) => 'usermeta',
		);
		$names    = array();
		foreach ( $own as $table ) {
			$is   = $accounts[ strtolower( $table['name'] ) ] ?? null;
			$rest = $is ?? substr( $table['name'], strlen( $wpdb->prefix ) );
			if ( null !== $is || ! in_array( strtolower( $rest ), array( 'users', 'usermeta', AB_MCP_Own_Copy_Db::BADGE ), true ) ) {
				$names[ $prefix . $rest ] = $table + ( isset( $names[ $prefix . $rest ] ) ? array( 'twice' => true ) : array() );
			}
		}
		return $names;
	}
}
