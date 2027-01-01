<?php
/**
 * A staging copy this site makes of itself: the order, which runs step by
 * step (STEPS) over as many requests as it takes. It holds where it stands;
 * what a step does is a worker's.
 *
 * The row OPTION is JSON: id (32 hex), user_id (who began; whose agreement to
 * the write access of the copy it is, so it never changes), began and until,
 * name, url and prefix of the copy (AB_MCP_Own_Copy_Place), step, at (where
 * that step stands), figures (the last at of each step that is done, by its
 * name: what it counted), state (running, stopped, done), code (why it
 * stopped) and rev, one more with every save. It is written over only where its bytes
 * are still those that were read. A row that does not read as such an order
 * is BROKEN: nothing runs, and nothing is written over it.
 *
 * A worker is function ( array $order, float $until ): array with done (bool:
 * the step is at its end), at (array) and code (string: '' goes on, anything
 * else stops the order with it). It does one piece of its step and returns;
 * $until is the time (microtime( true )) the request has for its work.
 * What it returns is stored before the next piece begins. The worker of check
 * may return name as well, another one for the copy (AB_MCP_Own_Copy_Place);
 * the order then has that name and its address. The worker of tables may
 * return prefix, another one, as long as the one the order has is not taken
 * for it (AB_MCP_Own_Copy_Db).
 *
 * THE RULE FOR EVERY WORKER: each piece can be repeated. A request can end
 * after a piece is done and before that is stored (the process dies, the
 * save fails); the next one begins with the at stored last and does that
 * piece once more. What at holds has to come back the same out of JSON.
 *
 * One request at a time works, under a lock of the connection to the
 * database (GET_LOCK): it ends with the request, one that died too, and
 * nobody can take it from a request that still works, so it has no time
 * limit. wpdb connects anew by itself where the connection broke, and then
 * the lock is gone: so it is asked for before each piece (holds()), and the
 * statement that stores the order asks for it itself (save()), as wpdb sends
 * that one again too. A worker asks before it writes.
 *
 * Every answer is state (that of the order, '' where none was read) and code
 * ('' for none), never a sentence:
 *  - person, multisite: who asks, or this site, may not;
 *  - busy: another request works; lock: the server grants no lock; lost: the
 *    lock went while this request worked;
 *  - unread: the database does not answer; broken; store: the row was not
 *    written;
 *  - running, stopped, there: begin() where an order stands already;
 *  - no_place: no name or no prefix is free;
 *  - other: the order of this id is not here; expired: it is older than TTL;
 *  - no_worker: nobody does this step; error: a worker threw, or its answer
 *    has another form or an at JSON cannot hold; and the codes of the workers.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/sync/class-sync-resources.php';
require_once __DIR__ . '/class-own-copy-place.php';
require_once __DIR__ . '/class-own-copy-db.php';

/**
 * Class AB_MCP_Own_Copy
 */
final class AB_MCP_Own_Copy {

	/** The order; one at a time. */
	const OPTION = 'ab_mcp_own_copy';

	/** Seconds an order may run: 24 hours by the clock, as a prepared copy may report (AB_MCP_Sync_Copy::TTL). */
	const TTL = 86400;

	/** The steps in their order: config before files, so the copy has its wp-config.php before any other file. */
	const STEPS = array( 'check', 'prepare', 'tables', 'rows', 'config', 'files', 'report' );

	/** What state() gives for a row that is there and no order. */
	const BROKEN = 'broken';

	/* ---------------------------------------------------------- the order */

	/**
	 * Begin an order for the person who is logged in, and run no step of it.
	 * Where one stands, whatever its state, it stays as it is.
	 *
	 * @return array{state:string,code:string}
	 */
	public static function begin() {
		return self::alone(
			static function () {
				$order = self::state();
				if ( false === $order ) {
					return self::answer( '', 'unread' );
				}
				if ( self::BROKEN === $order ) {
					return self::answer( '', self::BROKEN );
				}
				if ( null !== $order ) {
					if ( 'done' === $order['state'] ) {
						return self::answer( 'done', 'there' );
					}
					return self::answer( $order['state'], self::expired( $order ) ? 'expired' : $order['state'] );
				}
				$prefix = AB_MCP_Own_Copy_Place::prefix();
				$name   = AB_MCP_Own_Copy_Place::name();
				foreach ( array( $prefix, $name ) as $said ) {
					if ( AB_MCP_Own_Copy_Place::UNREAD === $said || AB_MCP_Own_Copy_Place::NO_PLACE === $said ) {
						return self::answer( '', $said );
					}
				}
				$raw   = null;
				$now   = time();
				$order = array(
					'id'      => bin2hex( random_bytes( 16 ) ),
					'user_id' => get_current_user_id(),
					'began'   => $now,
					'until'   => $now + self::TTL,
					'name'    => $name,
					'url'     => AB_MCP_Own_Copy_Place::url( $name ),
					'prefix'  => $prefix,
					'step'    => self::STEPS[0],
					'at'      => array(),
					'figures' => array(),
					'state'   => 'running',
					'code'    => '',
					'rev'     => 0,
				);
				$code  = self::save( $raw, $order, array() );
				return self::answer( '' === $code ? 'running' : '', $code );
			}
		);
	}

	/**
	 * Go on with the order of this id, piece by piece, until the request has
	 * used up its time (AB_MCP_Sync_Resources::budget()), at least one; an
	 * order that stopped tries the same step again. Any administrator may.
	 *
	 * @param string                 $id      The id state() gives.
	 * @param array<string,callable> $workers A worker for each step, by its name.
	 * @param int|null               $limit   The time limit of the request in
	 *                                        seconds, 0 for none; null: max_execution_time.
	 * @return array{state:string,code:string}
	 */
	public static function go_on( $id, array $workers, $limit = null ) {
		$until = microtime( true ) + AB_MCP_Sync_Resources::budget( null === $limit ? (int) ini_get( 'max_execution_time' ) : $limit );
		return self::alone(
			static function () use ( $id, $workers, $until ) {
				return self::work( $id, $workers, $until );
			}
		);
	}

	/**
	 * The order as stored; only read.
	 *
	 * @return array|string|null|false Null for none, false where the database
	 *                                 does not answer, BROKEN for a damaged row.
	 */
	public static function state() {
		$raw = self::row();
		if ( ! is_string( $raw ) ) {
			return $raw;
		}
		$order = self::whole( $raw );
		return null === $order ? self::BROKEN : $order;
	}

	/**
	 * Whether this request still holds the lock, asked of the server now.
	 *
	 * @return bool
	 */
	public static function holds() {
		return '1' === self::ask( 'SELECT IS_USED_LOCK(%s) = CONNECTION_ID()' );
	}

	/* ----------------------------------------------------------- the work */

	/**
	 * go_on() under the lock.
	 *
	 * @param string                 $id      Id.
	 * @param array<string,callable> $workers Workers by step.
	 * @param float                  $until   When the time is used up.
	 * @return array{state:string,code:string}
	 */
	private static function work( $id, array $workers, $until ) {
		$raw = self::row();
		if ( false === $raw ) {
			return self::answer( '', 'unread' );
		}
		$order = null === $raw ? null : self::whole( $raw );
		if ( null !== $raw && null === $order ) {
			return self::answer( '', self::BROKEN );
		}
		if ( null === $order || $id !== $order['id'] ) {
			return self::answer( '', 'other' );
		}
		if ( 'done' === $order['state'] ) {
			return self::answer( 'done', '' );
		}
		do {
			if ( self::expired( $order ) ) {
				return self::answer( $order['state'], 'expired' );
			}
			if ( ! self::holds() ) {
				return self::answer( $order['state'], 'lost' );
			}
			$code = self::save( $raw, $order, self::piece( $order, $workers[ $order['step'] ] ?? null, $until ) );
			if ( '' !== $code ) {
				return self::answer( $order['state'], $code );
			}
		} while ( 'running' === $order['state'] && microtime( true ) < $until );
		return self::answer( $order['state'], $order['code'] );
	}

	/**
	 * One piece of the step the order stands at.
	 *
	 * @param array         $order  Order.
	 * @param callable|null $worker The worker of that step.
	 * @param float         $until  When the time is used up.
	 * @return array What of the order is new.
	 */
	private static function piece( array $order, $worker, $until ) {
		if ( ! is_callable( $worker ) ) {
			return self::stopped( 'no_worker' );
		}
		try {
			$said = $worker( $order, $until );
		} catch ( Throwable $e ) {
			return self::stopped( 'error' );
		}
		if ( ! is_array( $said ) || ! is_bool( $said['done'] ?? null ) || ! is_array( $said['at'] ?? null ) || ! is_string( $said['code'] ?? null ) || null === self::json( $said['at'] ) ) {
			return self::stopped( 'error' );
		}
		if ( '' !== $said['code'] ) {
			return array( 'at' => $said['at'] ) + self::stopped( $said['code'] );
		}
		$new = array(
			'at'    => $said['at'],
			'state' => 'running',
			'code'  => '',
		);
		if ( isset( $said['name'] ) ) {
			if ( self::STEPS[0] !== $order['step'] || ! is_string( $said['name'] ) || 1 !== preg_match( AB_MCP_Own_Copy_Place::NAME, $said['name'] ) ) {
				return self::stopped( 'error' );
			}
			$new['name'] = $said['name'];
			$new['url']  = AB_MCP_Own_Copy_Place::url( $said['name'] );
		}
		if ( isset( $said['prefix'] ) ) {
			// What stands under a prefix that is taken would be nobody's.
			if ( 'tables' !== $order['step'] || ! is_string( $said['prefix'] ) || 1 !== preg_match( AB_MCP_Own_Copy_Place::PREFIX, $said['prefix'] ) || false !== ( new AB_MCP_Own_Copy_Db( $order ) )->owns() ) {
				return self::stopped( 'error' );
			}
			$new['prefix'] = $said['prefix'];
		}
		if ( $said['done'] ) {
			$new['figures'] = array_merge( $order['figures'], array( $order['step'] => $said['at'] ) );
			$next           = (int) array_search( $order['step'], self::STEPS, true ) + 1;
			if ( isset( self::STEPS[ $next ] ) ) {
				$new['step'] = self::STEPS[ $next ];
				$new['at']   = array();
			} else {
				$new['state'] = 'done';
			}
		}
		return $new;
	}

	/**
	 * @param string $code Why the order stops.
	 * @return array{state:string,code:string}
	 */
	private static function stopped( $code ) {
		return self::answer( 'stopped', $code );
	}

	/**
	 * @param array $order Order.
	 * @return bool Whether its time is over.
	 */
	private static function expired( array $order ) {
		return time() > $order['until'];
	}

	/**
	 * @param string $state State.
	 * @param string $code  Code.
	 * @return array{state:string,code:string}
	 */
	private static function answer( $state, $code ) {
		return array(
			'state' => $state,
			'code'  => $code,
		);
	}

	/* ----------------------------------------------------------- the lock */

	/**
	 * $run for an administrator of a single site, as the only request.
	 *
	 * @param callable $run Gives an answer.
	 * @return array{state:string,code:string}
	 */
	private static function alone( callable $run ) {
		if ( '' !== AB_MCP_Auth::current_token_hash() || get_current_user_id() < 1 || ! current_user_can( 'manage_options' ) ) {
			return self::answer( '', 'person' );
		}
		if ( is_multisite() ) {
			return self::answer( '', 'multisite' );
		}
		$got = self::ask( 'SELECT GET_LOCK(%s, 0)' );
		if ( '1' !== $got ) {
			return self::answer( '', '0' === $got ? 'busy' : 'lock' );
		}
		try {
			return $run();
		} finally {
			self::ask( 'SELECT RELEASE_LOCK(%s)' );
		}
	}

	/**
	 * The name of the lock: it carries the database and $wpdb->options (two
	 * prefixes in one database are two sites).
	 *
	 * @return string
	 */
	private static function lock_name() {
		global $wpdb;
		$db = isset( $wpdb->dbname ) ? (string) $wpdb->dbname : ( defined( 'DB_NAME' ) ? (string) DB_NAME : '' );
		return 'ab_mcp_own_copy_' . md5( $db . '|' . (string) $wpdb->options );
	}

	/**
	 * A question about the lock.
	 *
	 * @param string $sql Statement with the name as its only value.
	 * @return string|null Null also where the server does not answer.
	 */
	private static function ask( $sql ) {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$said  = $wpdb->get_var( $wpdb->prepare( $sql, self::lock_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- a named lock, no table; the three statements above.
		$wpdb->suppress_errors( $quiet );
		return null === $said ? null : (string) $said;
	}

	/* ------------------------------------------------------------ the row */

	/**
	 * The row as stored, past every cache and filter. By the count of rows,
	 * as wpdb gives null for an empty value and for none alike.
	 *
	 * @return string|null|false Null where there is no row, false where the
	 *                           database does not answer.
	 */
	private static function row() {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$rows  = $wpdb->query( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- past the options cache on purpose; table name from $wpdb.
		$value = $rows ? (string) $wpdb->get_var( null ) : null;
		$wpdb->suppress_errors( $quiet );
		return false === $rows ? false : $value;
	}

	/**
	 * What a worker gave as it is, or nothing: wp_json_encode() would change
	 * text that is no UTF-8 (the name of a file, say).
	 *
	 * @param array $data Data.
	 * @return string|null Null for what JSON cannot hold.
	 */
	private static function json( array $data ) {
		$json = json_encode( $data, JSON_PRESERVE_ZERO_FRACTION ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- as said above.
		return false === $json ? null : $json;
	}

	/**
	 * The order a row holds.
	 *
	 * @param string $raw Row.
	 * @return array|null Null for anything else.
	 */
	private static function whole( $raw ) {
		$order = json_decode( $raw, true );
		$fits  = is_array( $order )
			&& is_string( $order['id'] ?? null ) && 1 === preg_match( '/^[0-9a-f]{32}\z/', $order['id'] )
			&& is_int( $order['user_id'] ?? null ) && $order['user_id'] > 0
			&& is_int( $order['began'] ?? null ) && is_int( $order['until'] ?? null )
			&& is_string( $order['name'] ?? null ) && 1 === preg_match( AB_MCP_Own_Copy_Place::NAME, $order['name'] )
			&& is_string( $order['url'] ?? null ) && '' !== $order['url']
			&& is_string( $order['prefix'] ?? null ) && 1 === preg_match( AB_MCP_Own_Copy_Place::PREFIX, $order['prefix'] )
			&& in_array( $order['step'] ?? null, self::STEPS, true )
			&& is_array( $order['at'] ?? null ) && is_array( $order['figures'] ?? null )
			&& in_array( $order['state'] ?? null, array( 'running', 'stopped', 'done' ), true )
			&& is_string( $order['code'] ?? null )
			&& is_int( $order['rev'] ?? null ) && $order['rev'] > 0;
		return $fits ? $order : null;
	}

	/**
	 * Store the order with what is new of it: the first time only where there
	 * is no row, else only where the row still has the bytes read, and both
	 * only while this connection holds the lock, asked in the statement
	 * itself; exactly one row changed, or nothing was written. $raw and $order
	 * are then what is stored, as it reads back.
	 *
	 * @param string|null $raw   The row read; null for none.
	 * @param array       $order The order it holds.
	 * @param array       $more  What is new.
	 * @return string '' stored, lost or store.
	 */
	private static function save( &$raw, array &$order, array $more ) {
		global $wpdb;
		$next = self::json( array_merge( $order, $more, array( 'rev' => $order['rev'] + 1 ) ) );
		$kept = null === $next ? null : self::whole( $next );
		if ( null === $kept ) {
			return 'store';
		}
		$quiet = $wpdb->suppress_errors( true );
		if ( null === $raw ) {
			$done = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) SELECT %s, %s, %s FROM DUAL WHERE IS_USED_LOCK( %s ) = CONNECTION_ID()", self::OPTION, $next, function_exists( 'wp_autoload_values_to_autoload' ) ? 'off' : 'no', self::lock_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only where there is none, which the options API cannot say; table name from $wpdb.
		} else {
			$done = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST( option_value AS BINARY ) = CAST( %s AS BINARY ) AND IS_USED_LOCK( %s ) = CONNECTION_ID()", $next, self::OPTION, $raw, self::lock_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only over the bytes read, which the options API cannot say; table name from $wpdb.
		}
		$wpdb->suppress_errors( $quiet );
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		if ( 1 !== $done ) {
			return self::holds() ? 'store' : 'lost';
		}
		$raw   = $next;
		$order = $kept;
		return '';
	}
}
