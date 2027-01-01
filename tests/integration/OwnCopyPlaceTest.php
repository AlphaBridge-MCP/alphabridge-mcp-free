<?php
/**
 * Where a staging copy this site makes of itself goes
 * (AB_MCP_Own_Copy_Place), and its order (AB_MCP_Own_Copy) on a real
 * database: what has the name or the prefix already is never taken, the
 * lock ends with its connection, a row of other bytes is not written over,
 * and nothing of the site but the row of the order changes.
 *
 * Each case takes away only what it made itself ($undo). The steps of the
 * order with stand-ins: tests/OwnCopyTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Own_Copy as Copy;
use AB_MCP_Own_Copy_Place as Place;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use wpdb;

require_once AB_MCP_DIR . 'includes/copy/class-own-copy.php';

final class OwnCopyPlaceTest extends TestCase {

	/** @var callable[] What takes away again what the case made, the last first. */
	private $undo = array();

	public static function setUpBeforeClass(): void {
		AB_MCP_IT_Sites::reset( 'a' );
	}

	protected function setUp(): void {
		wp_set_current_user( (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'] );
	}

	protected function tearDown(): void {
		foreach ( array_reverse( $this->undo ) as $undo ) {
			$undo();
		}
		$this->undo = array();
		wp_set_current_user( 0 );
	}

	/* ------------------------------------------------------------ helpers */

	private function table( string $name ): void {
		global $wpdb;
		self::assertNotFalse( $wpdb->query( "CREATE TABLE `$name` ( id INT )" ), $wpdb->last_error ); // phpcs:ignore WordPress.DB -- a name of this file.
		$this->undo[] = static function () use ( $name ): void {
			$GLOBALS['wpdb']->query( "DROP TABLE `$name`" ); // phpcs:ignore WordPress.DB -- the table made above.
		};
	}

	private function filter( string $hook, callable $with ): void {
		add_filter( $hook, $with, 99 );
		$this->undo[] = static function () use ( $hook, $with ): void {
			remove_filter( $hook, $with, 99 );
		};
	}

	private function row_goes(): void {
		$this->undo[] = static function (): void {
			$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->options, array( 'option_name' => Copy::OPTION ) );
			wp_cache_flush();
		};
	}

	/** An order that has begun; its row goes with the case. */
	private function begun(): array {
		$this->row_goes();
		self::assertSame( array( 'state' => 'running', 'code' => '' ), Copy::begin() );
		$order = Copy::state();
		self::assertIsArray( $order );
		return $order;
	}

	/** The row of the order as the database has it. */
	private static function row(): ?string {
		$row = AB_MCP_IT_Sites::option_row( 'a', Copy::OPTION );
		return null === $row ? null : $row['option_value'];
	}

	/** $run with another connection as that of the request. */
	private static function over( wpdb $db, callable $run ) {
		$own             = $GLOBALS['wpdb'];
		$GLOBALS['wpdb'] = $db;
		try {
			return $run();
		} finally {
			$GLOBALS['wpdb'] = $own;
		}
	}

	/** A worker for every step that is done at once, but $others. */
	private static function workers( array $others = array() ): array {
		return $others + array_fill_keys( Copy::STEPS, static fn(): array => array( 'done' => true, 'at' => array(), 'code' => '' ) );
	}

	/** The site as it is, but the row of the order: the checksum of each table, and the rows of the options. */
	private static function site(): array {
		global $wpdb;
		$site = array();
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) ) as $table ) {
			$site[ $table ] = $wpdb->options === $table ? null : $wpdb->get_row( "CHECKSUM TABLE `$table`", ARRAY_A ); // phpcs:ignore WordPress.DB -- a name of the list.
		}
		$site[ $wpdb->options ] = array_values( array_filter( AB_MCP_IT_Sites::rows( 'a', 'options' ), static fn( array $row ): bool => Copy::OPTION !== $row['option_name'] ) );
		return $site;
	}

	/* ---------------------------------------------------------- the place */

	public function testAFreshSiteGetsTheFirstNameAndTheFirstPrefix(): void {
		self::assertSame( 'staging', Place::name() );
		self::assertSame( 'abs1_', Place::prefix() );
		self::assertSame( AB_MCP_IT_Sites::url( 'a' ) . '/staging', Place::url( 'staging' ) );
	}

	public static function named(): array {
		$at   = static fn(): string => ABSPATH . 'staging';
		$post = static function ( string $status ): int {
			$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => $status, 'post_title' => 'A page', 'post_name' => 'staging' ), true );
			self::assertIsInt( $id );
			return $id;
		};
		return array(
			'a folder'                  => array( static fn() => mkdir( $at() ), static fn() => rmdir( $at() ) ),
			'a file'                    => array( static fn() => touch( $at() ), static fn() => unlink( $at() ) ),
			'a link that leads nowhere' => array( static fn() => symlink( ABSPATH . 'nothing-here', $at() ), static fn() => unlink( $at() ) ),
			'a draft'                   => array( static fn() => $post( 'draft' ), static fn( $id ) => wp_delete_post( $id, true ) ),
			'a page in the trash'       => array(
				static function () use ( $post ): int {
					$id = $post( 'publish' );
					self::assertNotEmpty( wp_trash_post( $id ) );
					return $id;
				},
				static fn( $id ) => wp_delete_post( $id, true ),
			),
			'a category'                => array( static fn() => wp_insert_term( 'A category', 'category', array( 'slug' => 'staging' ) ), static fn( $term ) => wp_delete_term( $term['term_id'], 'category' ) ),
		);
	}

	#[DataProvider( 'named' )]
	public function testANameThatSomethingHasIsNotTaken( callable $make, callable $remove ): void {
		$made = $make();
		self::assertNotFalse( $made );
		self::assertNotInstanceOf( \WP_Error::class, $made );
		$this->undo[] = static fn() => $remove( $made );
		self::assertFalse( Place::free_name( 'staging' ) );
		self::assertSame( 'staging-2', Place::name() );
	}

	public function testTheFirstPartOfAnAddressOfTheSiteIsNotTaken(): void {
		register_post_type( 'ab_it_archive', array( 'public' => true, 'has_archive' => 'staging' ) );
		$this->undo[] = static fn() => unregister_post_type( 'ab_it_archive' );
		register_taxonomy( 'ab_it_kind', 'post', array( 'public' => true, 'rewrite' => array( 'slug' => 'staging-2/kind' ) ) );
		$this->undo[] = static fn() => unregister_taxonomy( 'ab_it_kind' );
		$this->filter( 'option_permalink_structure', static fn(): string => '/staging-3/%postname%/' );
		$this->filter( 'option_category_base', static fn(): string => '/Staging-4' );
		$this->filter( 'option_tag_base', static fn(): string => 'staging-5/tag' );
		self::assertSame( 'staging-6', Place::name() );
	}

	public function testTheCopyLiesInTheFolderOfWordPress(): void {
		$http = AB_MCP_IT_Sites::url( 'a' );
		$this->filter( 'option_siteurl', static fn(): string => $http . '/wp' );
		self::assertSame( $http, get_option( 'home' ) );
		self::assertSame( $http . '/wp/staging', $this->begun()['url'] );
	}

	/* --------------------------------------------------------- the prefix */

	#[TestWith( array( 'abs1_x', 'abs2_' ) )]
	#[TestWith( array( 'abs1xoptions', 'abs1_' ) )]
	public function testAPrefixWithATableIsNotTaken( string $table, string $prefix ): void {
		$this->table( $table );
		self::assertSame( $prefix, Place::prefix() );
	}

	public function testNothingBeginsBesideASiteWhosePrefixOverlapsEveryOne(): void {
		$this->table( 'aboptions' );
		self::assertSame( 'no_place', Place::prefix() );
		self::assertSame( array( 'state' => '', 'code' => 'no_place' ), Copy::begin() );
		self::assertNull( self::row() );
	}

	#[TestWith( array( 'wp_', 'abs1_', false ) )]
	#[TestWith( array( 'ab', 'abs1_', true ) )]
	#[TestWith( array( 'ABS1_', 'abs1_', true ) )]
	#[TestWith( array( '', 'abs1_', true ) )]
	public function testTwoPrefixesOverlapWhereOneBeginsTheOther( string $a, string $b, bool $overlap ): void {
		self::assertSame( $overlap, Place::overlaps( $a, $b ) );
		self::assertSame( $overlap, Place::overlaps( $b, $a ) );
	}

	#[TestWith( array( 'ABS1_x', 'abs2_' ) )]
	#[TestWith( array( 'ABoptions', 'no_place' ) )]
	#[TestWith( array( 'wpoptions', 'abs1_' ) )]
	#[TestWith( array( 'options', 'no_place' ) )]
	public function testTheNamesOfTheTablesDecideWithoutTheirCase( string $table, string $prefix ): void {
		self::assertSame( $prefix, Place::prefix( array( 'wpa_options', $table ) ) );
	}

	public function testADatabaseThatDoesNotAnswerIsNeverFree(): void {
		$this->filter( 'query', static fn( string $sql ): string => 1 === preg_match( '/^SHOW TABLES\z|post_name IN/', $sql ) ? 'This is no statement' : $sql );
		self::assertSame( 'unread', Place::prefix() );
		self::assertSame( 'unread', Place::name() );
		self::assertNull( Place::free_name( 'staging' ) );
		self::assertSame( array( 'state' => '', 'code' => 'unread' ), Copy::begin() );
		self::assertNull( self::row() );
	}

	/* ---------------------------------------------------------- the order */

	public function testTheOrderLastsAndNothingElseOfTheSiteChanges(): void {
		$before = self::site();
		$order  = $this->begun();
		wp_cache_flush();
		self::assertSame( $order, Copy::state() );
		self::assertNotContains( AB_MCP_IT_Sites::option_row( 'a', Copy::OPTION )['autoload'], array( 'yes', 'on', 'auto', 'auto-on' ) );
		self::assertSame( array( 'state' => 'done', 'code' => '' ), Copy::go_on( $order['id'], self::workers() ) );
		self::assertSame( 'done', Copy::state()['state'] );
		self::assertSame( $before, self::site() );
	}

	public function testTheLockIsThatOfOneConnectionAndEndsWithIt(): void {
		$id     = $this->begun()['id'];
		$first  = $GLOBALS['wpdb'];
		$second = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$second->set_prefix( $first->prefix );
		$this->undo[] = static fn() => $second->close();
		$stops        = array( 'prepare' => static fn(): array => array( 'done' => false, 'at' => array( 'of' => 'second' ), 'code' => 'enough' ) );
		$said         = array();
		$check        = static function () use ( $first, $second, $id, $stops, &$said ): array {
			$theirs = static fn(): array => self::over( $second, static fn(): array => Copy::go_on( $id, self::workers( $stops ) ) );
			$said[] = $theirs();
			// The first connection is cut off in the middle of its piece; nobody gives its lock back.
			$second->query( 'KILL ' . (int) $first->get_var( 'SELECT CONNECTION_ID()' ) );
			$end = microtime( true ) + 10;
			do {
				usleep( 20000 );
				$last = $theirs();
			} while ( 'busy' === $last['code'] && microtime( true ) < $end );
			$said[] = $last;
			return array( 'done' => true, 'at' => array( 'of' => 'first' ), 'code' => '' );
		};
		self::assertSame( 'lost', Copy::go_on( $id, self::workers( array( 'check' => $check ) ) )['code'] );
		self::assertSame( array( array( 'state' => '', 'code' => 'busy' ), array( 'state' => 'stopped', 'code' => 'enough' ) ), $said );
		$order = self::over( $second, static fn() => Copy::state() );
		self::assertSame( array( 'prepare', array( 'of' => 'second' ), 3 ), array( $order['step'], $order['at'], $order['rev'] ), 'the first one stored nothing' );
	}

	#[TestWith( array( 'INSERT' ) )]
	#[TestWith( array( 'UPDATE' ) )]
	public function testAConnectionMadeAnewAtTheVeryWriteWritesNothing( string $write ): void {
		global $wpdb;
		$this->row_goes();
		$id  = 'UPDATE' === $write ? $this->begun()['id'] : '';
		$row = self::row();
		$this->filter( 'query', static function ( $sql ) use ( $wpdb, $write ) {
			if ( 0 === strpos( $sql, $write ) && false !== strpos( $sql, Copy::OPTION ) ) {
				// As wpdb does where the server closed the connection: a new one, and the lock went with the old.
				$wpdb->close();
				$wpdb->db_connect( false );
			}
			return $sql;
		} );
		self::assertSame( 'lost', ( 'UPDATE' === $write ? Copy::go_on( $id, self::workers() ) : Copy::begin() )['code'] );
		self::assertSame( $row, self::row() );
	}

	public function testARowOfOtherBytesIsNotWrittenOver(): void {
		global $wpdb;
		$id    = $this->begun()['id'];
		$other = str_replace( '"staging"', '"STAGING"', (string) self::row() );
		self::assertNotSame( $other, self::row() );
		$check = static function () use ( $wpdb, $other ): array {
			self::assertSame( 1, $wpdb->update( $wpdb->options, array( 'option_value' => $other ), array( 'option_name' => Copy::OPTION ) ) );
			return array( 'done' => true, 'at' => array(), 'code' => '' );
		};
		self::assertSame( 'store', Copy::go_on( $id, self::workers( array( 'check' => $check ) ) )['code'] );
		self::assertSame( $other, self::row() );
	}
}
