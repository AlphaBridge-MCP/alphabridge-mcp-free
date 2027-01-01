<?php
/**
 * The one place that writes to the tables of a staging copy this site makes
 * of itself (AB_MCP_Own_Copy). They stand in the same database as those of
 * this site and maybe of others, so what is made or removed here is always
 * under the prefix of the copy, and that prefix is this order's.
 *
 * THE BADGE. The first table of a copy is <prefix>BADGE, and its comment is
 * the id of the order: one statement makes both, so there is no badge
 * without an id, and CREATE TABLE without IF NOT EXISTS gives it to one order
 * only in the whole database. It is made where nothing has the prefix, so
 * everything under a prefix with this badge is of this copy. It goes last.
 *
 * EVERY STATEMENT THAT WRITES goes through write(), which asks each time,
 * without exception: the prefix is one AB_MCP_Own_Copy_Place gives and does
 * not overlap that of this site, and the name of the table begins with it,
 * letter for letter, and is none of this site; this request holds the lock;
 * the badge is there and its comment is this id, no more and no less. It is
 * sent as a prepared statement, made before these questions: that one ends
 * with its connection. Where wpdb connects anew by itself and sends a
 * statement again, the lock went with the old connection, and the server
 * knows nothing it could run.
 *
 * This site never waits: no LOCK TABLES, no transaction, no reading of its
 * rows here. A table of its own that something else has locked is waited
 * for WAIT seconds, no longer.
 *
 * Every answer is a code, '' for done:
 *  - outside: the prefix or the table is not one of a copy of this order;
 *  - lost: the lock is not this request's (any more);
 *  - unread: the database does not say what is there;
 *  - not_ours: the badge is missing or another one;
 *  - taken (take()): the prefix is somebody else's;
 *  - create, drop: the database refused; refused() says which table, and the
 *    number of its error.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-own-copy-place.php';
require_once __DIR__ . '/class-own-copy-check.php';

/**
 * Class AB_MCP_Own_Copy_Db
 */
final class AB_MCP_Own_Copy_Db {

	/** The name of the badge after the prefix. */
	const BADGE = 'ab_mcp_copy';

	/** Seconds a statement waits for a table something else has locked. */
	const WAIT = 5;

	/** The prepared statement. */
	const STATEMENT = 'ab_mcp_own_copy';

	/** @var string The id of the order. */
	private $id;

	/** @var string The prefix of its copy. */
	private $prefix;

	/** @var array{table:string,error:int} */
	private $refused = array(
		'table' => '',
		'error' => 0,
	);

	/**
	 * @param array $order The order as it is stored (AB_MCP_Own_Copy), never
	 *                     anything a request says.
	 */
	public function __construct( array $order ) {
		$this->id     = (string) $order['id'];
		$this->prefix = (string) $order['prefix'];
	}

	/**
	 * Whether the prefix is this order's.
	 *
	 * @return bool|null Null where the database does not answer.
	 */
	public function owns() {
		$badge = $this->badge();
		return false === $badge ? null : $this->inside( $this->prefix . self::BADGE ) && $this->id === $badge;
	}

	/**
	 * Take the prefix for this order, or know again that it is taken for it.
	 *
	 * @return string Code; taken also where something without a badge stands
	 *                under the prefix, in upper or lower case.
	 */
	public function take() {
		$owns  = $this->owns();
		$names = $this->names();
		if ( null === $owns || null === $names ) {
			return 'unread';
		}
		if ( $owns ) {
			return '';
		}
		if ( array() !== $names ) {
			return 'taken';
		}
		$name = $this->prefix . self::BADGE;
		$code = $this->write( 'CREATE TABLE ' . self::quoted( $name ) . " ( id TINYINT NOT NULL PRIMARY KEY ) COMMENT='" . $this->id . "'", $name, 'create', null );
		// 1050: a table of this name came in between.
		return 'create' === $code && 1050 === $this->refused['error'] ? 'taken' : $code;
	}

	/**
	 * Make a table of the copy, empty, with the columns and keys of another:
	 * LIKE takes neither its foreign keys nor its triggers nor the folders it
	 * lies in. One that is there stays: under the badge only this order makes
	 * any.
	 *
	 * @param string $table The new table.
	 * @param string $like  The table of this site.
	 * @return string Code.
	 */
	public function create( $table, $like ) {
		if ( $this->is_badge( $table ) ) {
			return 'outside';
		}
		return $this->write( 'CREATE TABLE IF NOT EXISTS ' . self::quoted( $table ) . ' LIKE ' . self::quoted( $like ), $table, 'create', $this->id );
	}

	/**
	 * Remove a table of the copy; one that is gone is no error. Not the
	 * badge, that goes with drop_all().
	 *
	 * @param string $table Table.
	 * @return string Code.
	 */
	public function drop( $table ) {
		return $this->is_badge( $table ) ? 'outside' : $this->remove( $table );
	}

	/**
	 * Remove every table of the copy, the badge last, and only once nothing
	 * else is left: what stands under the prefix without it would be
	 * nobody's. Nothing goes where another WordPress has come to stand under
	 * the prefix (abs1_shop_options beside abs1_options): outside, and
	 * refused() names a table of it.
	 *
	 * @return string Code.
	 */
	public function drop_all() {
		foreach ( array( true, false ) as $remove ) {
			$names = $this->names();
			if ( null === $names ) {
				return 'unread';
			}
			foreach ( AB_MCP_Own_Copy_Check::other_installations( $names, $this->prefix ) as $other ) {
				$this->refused = array(
					'table' => $other . 'options',
					'error' => 0,
				);
				return 'outside';
			}
			foreach ( array_filter( $names, array( $this, 'inside' ) ) as $name ) {
				if ( $this->is_badge( $name ) ) {
					continue;
				}
				$code = $remove ? $this->remove( $name ) : 'drop';
				if ( '' !== $code ) {
					$this->refused['table'] = $name;
					return $code;
				}
			}
		}
		return $this->remove( $this->prefix . self::BADGE );
	}

	/**
	 * What the database refused last.
	 *
	 * @return array{table:string,error:int} The table, and the number of the
	 *                                       error, 0 where there is none.
	 */
	public function refused() {
		return $this->refused;
	}

	/* -------------------------------------------- what is there, read only */

	/**
	 * Whether a table may be one of this copy at all, by the names alone.
	 *
	 * @param string $table Table.
	 * @return bool
	 */
	private function inside( $table ) {
		global $wpdb;
		return 1 === preg_match( '/^[0-9a-f]{32}\z/', $this->id )
			&& 1 === preg_match( AB_MCP_Own_Copy_Place::PREFIX, $this->prefix )
			&& ! AB_MCP_Own_Copy_Place::overlaps( $this->prefix, (string) $wpdb->prefix )
			&& ! AB_MCP_Own_Copy_Place::overlaps( $this->prefix, (string) $wpdb->base_prefix )
			&& 0 === strpos( $table, $this->prefix )
			&& ! in_array( strtolower( $table ), array( strtolower( $wpdb->users ), strtolower( $wpdb->usermeta ) ), true );
	}

	/**
	 * Whether this is the name of the badge, in upper or lower case: a server
	 * may take both for the same table.
	 *
	 * @param string $table Table.
	 * @return bool
	 */
	private function is_badge( $table ) {
		return 0 === strcasecmp( $this->prefix . self::BADGE, $table );
	}

	/**
	 * The comment of the badge, past every cache.
	 *
	 * @return string|null|false Null for no badge, false where the database
	 *                           does not answer.
	 */
	private function badge() {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$rows  = $wpdb->query( $wpdb->prepare( 'SELECT TABLE_COMMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $this->prefix . self::BADGE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- what is there now.
		$value = $rows ? (string) $wpdb->get_var( null ) : null;
		$wpdb->suppress_errors( $quiet );
		return false === $rows ? false : $value;
	}

	/**
	 * The names of the tables under the prefix, in upper or lower case. All
	 * names are read and compared here: in a pattern of the database the
	 * underscore of the prefix would stand for any letter.
	 *
	 * @return string[]|null Null where the database does not answer.
	 */
	private function names() {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$names = $wpdb->query( 'SHOW TABLES' ) ? $wpdb->get_col( null ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- what is there now.
		$wpdb->suppress_errors( $quiet );
		// No table at all is no answer either: this site has some.
		if ( array() === $names ) {
			return null;
		}
		$prefix = $this->prefix;
		return array_values(
			array_filter(
				$names,
				static function ( $name ) use ( $prefix ) {
					return 0 === strncasecmp( $name, $prefix, strlen( $prefix ) );
				}
			)
		);
	}

	/* ------------------------------------------------------------ writing */

	/**
	 * @param string $table Table of the copy, the badge too.
	 * @return string Code.
	 */
	private function remove( $table ) {
		return $this->write( 'DROP TABLE IF EXISTS ' . self::quoted( $table ), $table, 'drop', $this->id );
	}

	/**
	 * The one way a statement that writes is sent; what it asks first stands
	 * above. The connection waits as long as before afterwards, whatever
	 * happened.
	 *
	 * @param string      $sql   Statement.
	 * @param string      $table The table it makes or removes.
	 * @param string      $code  The code where the database refuses.
	 * @param string|null $badge The badge that has to be there; null: none,
	 *                           as this makes it.
	 * @return string Code.
	 */
	private function write( $sql, $table, $code, $badge ) {
		global $wpdb;
		$this->refused = array(
			'table' => $table,
			'error' => 0,
		);
		if ( ! $this->inside( $table ) ) {
			return 'outside';
		}
		$quiet = $wpdb->suppress_errors( true );
		$wait  = $wpdb->get_var( 'SELECT @@SESSION.lock_wait_timeout' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a setting of this connection.
		try {
			$wpdb->query( $wpdb->prepare( 'SET SESSION lock_wait_timeout = %d', self::WAIT ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a setting of this connection.
			$ready = $wpdb->query( $wpdb->prepare( 'PREPARE ' . self::STATEMENT . ' FROM %s', $sql ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- nothing runs yet; the name is a constant.
			$error = self::error( $ready );
			if ( ! AB_MCP_Own_Copy::holds() ) {
				return 'lost';
			}
			$there = $this->badge();
			if ( false === $there ) {
				return 'unread';
			}
			if ( $badge !== $there ) {
				return null === $badge ? 'taken' : 'not_ours';
			}
			if ( false !== $ready ) {
				$ready = $wpdb->query( 'EXECUTE ' . self::STATEMENT ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- the name is a constant.
				$error = self::error( $ready );
			}
			if ( false !== $ready ) {
				return '';
			}
			$this->refused['error'] = $error;
			return AB_MCP_Own_Copy::holds() ? $code : 'lost';
		} finally {
			$wpdb->query( 'DEALLOCATE PREPARE ' . self::STATEMENT ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- the name is a constant.
			if ( null !== $wait ) {
				$wpdb->query( $wpdb->prepare( 'SET SESSION lock_wait_timeout = %d', $wait ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- as it was.
			}
			$wpdb->suppress_errors( $quiet );
		}
	}

	/**
	 * @param int|bool $done What wpdb says of the statement sent last.
	 * @return int The number of its error, 0 for none.
	 */
	private static function error( $done ) {
		global $wpdb;
		return false === $done && $wpdb->dbh instanceof mysqli ? mysqli_errno( $wpdb->dbh ) : 0; // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_errno -- wpdb gives the text only.
	}

	/**
	 * @param string $name Name of a table.
	 * @return string As it stands in a statement.
	 */
	private static function quoted( $name ) {
		return '`' . str_replace( '`', '``', $name ) . '`';
	}
}
