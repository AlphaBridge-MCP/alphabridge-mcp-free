<?php
/**
 * What the cases of a staging copy this site makes of itself share, on a real
 * database: tables of their own, an order at the step tables, and every other
 * table of the database as it is (live()). Each case takes away only what it
 * made itself ($undo); the tables of the copies go past the classes under
 * test.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Own_Copy as Copy;
use AB_MCP_Own_Copy_Tables as Tables;
use wpdb;

require_once AB_MCP_DIR . 'includes/copy/class-own-copy.php';
require_once AB_MCP_DIR . 'includes/copy/class-own-copy-tables.php';

trait OwnCopyHelpers {

	/** @var callable[] What takes away again what the case made, the last first. */
	private $undo = array();

	public static function setUpBeforeClass(): void {
		AB_MCP_IT_Sites::reset( 'a' );
	}

	protected function setUp(): void {
		wp_set_current_user( (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'] );
		self::assertSame( array(), self::names( 'abs' ), 'no copy stands yet' );
	}

	protected function tearDown(): void {
		foreach ( array_reverse( $this->undo ) as $undo ) {
			$undo();
		}
		$this->undo = array();
		foreach ( self::names( 'abs' ) as $table ) {
			self::sql( "DROP TABLE `$table`" );
		}
		$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->options, array( 'option_name' => Copy::OPTION ) );
		wp_cache_flush();
		wp_set_current_user( 0 );
	}

	private static function sql( string $sql ): void {
		global $wpdb;
		self::assertNotFalse( $wpdb->query( $sql ), $sql . ': ' . $wpdb->last_error ); // phpcs:ignore WordPress.DB -- a statement of this file.
	}

	/** A table of this case. */
	private function table( string $name, string $rest = '( id INT NOT NULL PRIMARY KEY )' ): void {
		self::sql( "CREATE TABLE `$name` $rest" );
		$this->undo[] = static fn() => self::sql( "DROP TABLE IF EXISTS `$name`" );
	}

	private function filter( string $hook, callable $with ): void {
		add_filter( $hook, $with, 99 );
		$this->undo[] = static function () use ( $hook, $with ): void {
			remove_filter( $hook, $with, 99 );
		};
	}

	/** The names of the tables that begin with this, letter for letter. */
	private static function names( string $prefix ): array {
		$names = array_filter( $GLOBALS['wpdb']->get_col( 'SHOW TABLES' ), static fn( string $name ): bool => 0 === strpos( $name, $prefix ) );
		sort( $names );
		return $names;
	}

	/** How a table is made, but its own name and the next number it gives. */
	private static function made( string $table ): string {
		$row = $GLOBALS['wpdb']->get_row( "SHOW CREATE TABLE `$table`", ARRAY_N ); // phpcs:ignore WordPress.DB -- a name of the list.
		self::assertIsArray( $row, $table );
		return (string) preg_replace( array( '/^CREATE TABLE `(?:[^`]|``)+`/', '/ AUTO_INCREMENT=\d+/' ), array( 'CREATE TABLE', '' ), $row[1] );
	}

	/** Every table of the database that is not under $but: how it is made and its checksum, the options of site A without the row of the order. */
	private static function live( string $but = 'abs1_' ): array {
		global $wpdb;
		$live = array();
		foreach ( self::names( '' ) as $table ) {
			if ( 0 !== strpos( $table, $but ) ) {
				$live[ $table ] = array( self::made( $table ), $wpdb->options === $table ? null : $wpdb->get_row( "CHECKSUM TABLE `$table`", ARRAY_N ) ); // phpcs:ignore WordPress.DB -- a name of the list.
			}
		}
		$live[ $wpdb->options ][1] = array_values( array_filter( AB_MCP_IT_Sites::rows( 'a', 'options' ), static fn( array $row ): bool => Copy::OPTION !== $row['option_name'] ) );
		return $live;
	}

	/** An order at the step tables. */
	private static function at_tables(): array {
		self::assertSame( array( 'state' => 'running', 'code' => '' ), Copy::begin() );
		self::assertSame( 'enough', self::go( static fn(): array => array( 'done' => false, 'at' => array(), 'code' => 'enough' ) )['code'] );
		return Copy::state();
	}

	/** The order goes on with this worker for tables, the one of its class unless named, and with one for rows where there is one; it stops at the step after them. */
	private static function go( ?callable $tables = null, ?callable $rows = null ): array {
		$done = static fn(): array => array( 'done' => true, 'at' => array(), 'code' => '' );
		return Copy::go_on( Copy::state()['id'], array_filter( array( 'check' => $done, 'prepare' => $done, 'tables' => $tables ?? array( Tables::class, 'run' ), 'rows' => $rows ) ) );
	}

	private static function another(): wpdb {
		return new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	}
}
