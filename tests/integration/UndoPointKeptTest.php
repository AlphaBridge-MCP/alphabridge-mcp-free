<?php
/**
 * An undo point a call was promised is there, against MariaDB and with real
 * second processes on site A:
 *
 * - Two requests at the same time: the index a request loaded before the
 *   other one recorded its point never goes back over it, with the object
 *   cache of WordPress and with a persistent one
 *   (support/class-it-shared-cache.php); who waits for the lock sees it
 *   given back; the lock of another request is not written over where a
 *   cache says there is none.
 * - A request that ends while it writes, a post or the 3rd of 5: the point
 *   was recorded before, and the undo asks first about what is not as
 *   before, and is done with what is.
 * - The description of a category with markup stays byte for byte when its
 *   name is changed, and comes back with an undo; the same with search and
 *   replace, and for a new category.
 * - An undo with force keeps what it overwrites as a point of its own first:
 *   undoing that one leaves every stored column as it was before.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Process;
use AB_MCP_IT_Shared_Cache;
use AB_MCP_IT_Sites;
use AB_MCP_Tools_Content;
use AB_MCP_Tools_Options_Settings;
use AB_MCP_Tools_Plugins_Themes_Manage;
use AB_MCP_Tools_Search_Bulk;
use AB_MCP_Tools_Search_Replace;
use AB_MCP_Tools_Taxonomy_Comments;
use AB_MCP_Tools_Undo_Core;
use AB_MCP_Undo;
use AB_MCP_Undo_Terms;
use PHPUnit\Framework\TestCase;

final class UndoPointKeptTest extends TestCase {

	private const TOOLS = array( 'content', 'search-bulk', 'taxonomy-comments', 'undo-core', 'options-settings', 'search-replace', 'plugins-themes-manage' );

	/** @var object The object cache of WordPress. */
	private static $cache;

	/** @var string */
	private $dir = '';

	protected function setUp(): void {
		// Each case is a request of its own: the time a call may take counts
		// from its start.
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );
		AB_MCP_IT_Sites::reset( 'a' );
		wp_set_current_user( 1 );
		( new \ReflectionProperty( \AB_MCP_Auth::class, 'current_scope' ) )->setValue( null, 'full' );
		foreach ( self::files() as $file ) {
			require_once $file;
		}
		kses_remove_filters();
		self::$cache = $GLOBALS['wp_object_cache'];
		$this->dir   = AB_MCP_IT_Process::temp_dir();
	}

	protected function tearDown(): void {
		$GLOBALS['wp_object_cache'] = self::$cache;
		wp_using_ext_object_cache( false );
		wp_cache_flush();
		AB_MCP_IT_Process::remove_tree( $this->dir );
	}

	/** @return string[] */
	private static function files(): array {
		return array_merge(
			array( __DIR__ . '/support/class-it-shared-cache.php' ),
			array_map( static fn( $t ) => AB_MCP_DIR . 'includes/tools/class-tools-' . $t . '.php', self::TOOLS )
		);
	}

	/** A point of one setting, as the tools record it. */
	private static function point( string $name ): array {
		return array(
			'tool'    => 'wp_update_site_settings',
			'cap'     => 'manage_options',
			'kind'    => 'site_settings',
			'summary' => $name,
			'items'   => 1,
			'data'    => array( $name => 'before' ),
		);
	}

	/** The plan of another request by the same account. */
	private function other( array $calls, bool $shared = false ): array {
		$first = array( array( 'call' => 'wp_set_current_user', 'args' => array( 1 ) ) );
		if ( $shared ) {
			array_unshift( $first, array( 'call' => 'AB_MCP_IT_Shared_Cache::start', 'args' => array( $this->dir . '/cache' ) ) );
		}
		return array(
			'require' => self::files(),
			'calls'   => array_merge( $first, $calls ),
		);
	}

	/** The tokens of the index, as its row holds them. */
	private static function tokens(): array {
		$row = AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Undo::OPTION );
		return array_column( (array) maybe_unserialize( (string) ( $row['option_value'] ?? '' ) ), 'token' );
	}

	/** The lock of the index, held by another request. */
	private static function lock( string $value ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )", AB_MCP_Undo::LOCK, $value ) );
	}

	public static function caches(): array {
		return array(
			'the cache of WordPress' => array( false ),
			'a persistent cache'     => array( true ),
		);
	}

	/** @dataProvider caches */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'caches' )]
	public function testThePointOfAnotherRequestStays( bool $shared ): void {
		if ( $shared ) {
			AB_MCP_IT_Shared_Cache::start( $this->dir . '/cache' );
		}
		$mine = AB_MCP_Undo::record_result( self::point( 'blogname' ) );
		self::assertIsString( $mine );
		// Loaded, as every later question of this request would find it.
		get_option( AB_MCP_Undo::OPTION );

		$other = AB_MCP_IT_Process::calls( 'a', $this->other( array( array( 'call' => 'AB_MCP_Undo::record_result', 'args' => array( self::point( 'blogdescription' ) ), 'as' => 'token', 'expect' => 'result' ) ), $shared ) );
		$other = $other['results']['token'];
		self::assertContains( $other, self::tokens(), 'The other request was promised this point.' );

		self::assertTrue( AB_MCP_Undo::set_after( $mine, 0, AB_MCP_Undo::option_state( array( 'blogname' ) ) ) );
		self::assertSame( array( $mine, $other ), self::tokens(), 'Noting the state after the change drops no point of another request.' );
		self::assertIsArray( AB_MCP_Undo::claim( $other ), 'And this request finds the point of the other one.' );

		$third = AB_MCP_Undo::record_result( self::point( 'admin_email' ) );
		self::assertTrue( AB_MCP_Undo::discard( $mine ) );
		self::assertSame( array( $other, $third ), self::tokens() );
	}

	/** @dataProvider caches */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'caches' )]
	public function testWhoWaitsSeesTheLockGivenBack( bool $shared ): void {
		if ( $shared ) {
			AB_MCP_IT_Shared_Cache::start( $this->dir . '/cache' );
		}
		self::lock( (string) time() );
		// Given back by another request, and only once this one has found it
		// held: at the next thing it asks the database about the lock. No
		// clock decides.
		$asked = 0;
		$give  = function ( $sql ) use ( &$asked ) {
			if ( false === strpos( $sql, "'" . AB_MCP_Undo::LOCK . "'" ) ) {
				return $sql;
			}
			if ( 0 === strpos( $sql, 'SELECT' ) ) {
				++$asked;
			} elseif ( 1 === $asked ) {
				++$asked;
				AB_MCP_IT_Process::calls( 'a', $this->other( array( array( 'call' => 'delete_option', 'args' => array( AB_MCP_Undo::LOCK ) ) ) ) );
			}
			return $sql;
		};
		add_filter( 'query', $give );
		$token = AB_MCP_Undo::record_result( self::point( 'blogname' ) );
		remove_filter( 'query', $give );
		self::assertIsString( $token, is_wp_error( $token ) ? $token->get_error_message() : '' );
		self::assertSame( array( $token ), self::tokens() );
		self::assertNull( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Undo::LOCK ), 'The lock is given back.' );
	}

	public function testTheLockOfAnotherRequestIsNotWrittenOver(): void {
		AB_MCP_IT_Shared_Cache::start( $this->dir . '/cache' );
		get_option( AB_MCP_Undo::LOCK ); // Not there: the cache notes it as missing.
		$theirs = (string) ( time() + HOUR_IN_SECONDS ); // Not left behind, however slow the machine.
		self::lock( $theirs );
		$token = AB_MCP_Undo::record_result( self::point( 'blogname' ) );
		self::assertSame( 'ab_mcp_undo_index_failed', is_wp_error( $token ) ? $token->get_error_code() : $token );
		self::assertSame( $theirs, (string) ( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Undo::LOCK )['option_value'] ?? '' ) );
	}

	public function testAnIndexThatDoesNotReadIsNotEmpty(): void {
		$token = AB_MCP_Undo::record_result( self::point( 'blogname' ) );
		$fail  = static fn( $sql ) => 0 === strpos( $sql, 'SELECT option_value' ) && false !== strpos( $sql, "'" . AB_MCP_Undo::OPTION . "'" ) ? 'SELECT no_such_column FROM ' . $GLOBALS['wpdb']->options : $sql;
		wp_cache_delete( AB_MCP_Undo::OPTION, 'options' );
		$quiet = $GLOBALS['wpdb']->suppress_errors( true );
		add_filter( 'query', $fail );
		$second = AB_MCP_Undo::record_result( self::point( 'admin_email' ) );
		AB_MCP_Undo::gc();
		$asked = AB_MCP_Undo::claim( $token );
		remove_filter( 'query', $fail );
		$GLOBALS['wpdb']->suppress_errors( $quiet );
		self::assertSame( 'ab_mcp_undo_index_failed', is_wp_error( $second ) ? $second->get_error_code() : $second );
		self::assertSame( 'ab_mcp_undo_busy', is_wp_error( $asked ) ? $asked->get_error_code() : 'found' );
		self::assertSame( array( $token ), self::tokens() );
	}

	/** Another request records a point, and gives the lock back. */
	private function another( bool $shared = false ): string {
		$r = AB_MCP_IT_Process::calls( 'a', $this->other( array( array( 'call' => 'AB_MCP_Undo::record_result', 'args' => array( self::point( 'blogdescription' ) ), 'as' => 'token', 'expect' => 'result' ) ), $shared ) );
		return $r['results']['token'];
	}

	/** @dataProvider caches */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'caches' )]
	public function testALockTakenOverWhileThisRequestWritesLosesNoPoint( bool $shared ): void {
		if ( $shared ) {
			AB_MCP_IT_Shared_Cache::start( $this->dir . '/cache' );
		}
		$first = AB_MCP_Undo::record_result( self::point( 'admin_email' ) );
		$other = '';
		// The index is about to be written: this request stands still for a
		// minute, and another one takes its lock over and records its point.
		$late = function ( $sql ) use ( &$other, $shared, &$late ) {
			global $wpdb;
			if ( 0 !== strpos( $sql, 'SELECT' ) && false !== strpos( $sql, "'" . AB_MCP_Undo::OPTION . "'" ) ) {
				remove_filter( 'query', $late );
				$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = option_value - 60 WHERE option_name = %s", AB_MCP_Undo::LOCK ) );
				$other = $this->another( $shared );
			}
			return $sql;
		};
		add_filter( 'query', $late );
		$mine = AB_MCP_Undo::record_result( self::point( 'blogname' ) );
		remove_filter( 'query', $late );
		self::assertIsString( $mine, is_wp_error( $mine ) ? $mine->get_error_message() : '' );
		self::assertSame( array( $first, $other, $mine ), self::tokens() );
		self::assertNull( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Undo::LOCK ), 'The lock is given back.' );
	}

	public function testAnOlderReadingInATransactionLosesNoPoint(): void {
		global $wpdb;
		$first = AB_MCP_Undo::record_result( self::point( 'admin_email' ) );
		// MariaDB since 11.6 refuses such a write itself; MySQL and the
		// versions before do not.
		$wpdb->suppress_errors( true );
		$wpdb->query( 'SET SESSION innodb_snapshot_isolation = 0' );
		$wpdb->suppress_errors( false );
		$wpdb->query( 'START TRANSACTION WITH CONSISTENT SNAPSHOT' );
		try {
			$other = $this->another();
			$mine  = AB_MCP_Undo::record_result( self::point( 'blogname' ) );
		} finally {
			$wpdb->query( 'COMMIT' );
		}
		self::assertIsString( $mine, is_wp_error( $mine ) ? $mine->get_error_message() : '' );
		self::assertSame( array( $first, $other, $mine ), self::tokens() );
	}

	public function testAnIndexThatKeepsChangingIsNotWrittenOver(): void {
		$others = array();
		$busy   = false;
		$each   = function ( $sql ) use ( &$others, &$busy ) {
			if ( ! $busy && 0 !== strpos( $sql, 'SELECT' ) && false !== strpos( $sql, "'" . AB_MCP_Undo::OPTION . "'" ) ) {
				global $wpdb;
				$busy = true;
				$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = option_value - 60 WHERE option_name = %s", AB_MCP_Undo::LOCK ) );
				$others[] = $this->another();
				$busy     = false;
			}
			return $sql;
		};
		add_filter( 'query', $each );
		$mine = AB_MCP_Undo::record_result( self::point( 'blogname' ) );
		remove_filter( 'query', $each );
		self::assertSame( 'ab_mcp_undo_index_failed', is_wp_error( $mine ) ? $mine->get_error_code() : $mine );
		self::assertSame( array( 3, $others ), array( count( $others ), self::tokens() ), 'Tried three times, and no point of another request is gone.' );
	}

	/** The index is written by another request once, right before this one writes it. */
	private static function raced( callable $change, callable $call ) {
		$once = static function ( $sql ) use ( $change, &$once ) {
			global $wpdb;
			if ( 0 === strpos( $sql, 'UPDATE' ) && false !== strpos( $sql, "'" . AB_MCP_Undo::OPTION . "'" ) ) {
				remove_filter( 'query', $once );
				$index = maybe_unserialize( (string) AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Undo::OPTION )['option_value'] );
				$wpdb->update( $wpdb->options, array( 'option_value' => serialize( $change( $index ) ) ), array( 'option_name' => AB_MCP_Undo::OPTION ) );
			}
			return $sql;
		};
		add_filter( 'query', $once );
		try {
			return $call();
		} finally {
			remove_filter( 'query', $once );
		}
	}

	public function testASecondTryStartsFromNothingOfTheFirst(): void {
		$token = AB_MCP_Undo::record_result( self::point( 'blogname' ) );
		$r     = self::raced( static fn() => array(), static fn() => AB_MCP_Undo::begin_apply( $token ) );
		self::assertSame( 'ab_mcp_undo_not_found', is_wp_error( $r ) ? $r->get_error_code() : $r, 'The point is gone by the second try.' );

		AB_MCP_Undo::record_result( self::point( 'blogname' ) );
		$scope = new \ReflectionProperty( \AB_MCP_Auth::class, 'current_scope' );
		$scope->setValue( null, 'content' );
		$r = self::raced( static fn( $index ) => array( array( 'summary' => 'Written meanwhile' ) + $index[0] ), static fn() => AB_MCP_Tools_Undo_Core::undo_discard( array( 'all' => true ) ) );
		$scope->setValue( null, 'full' );
		self::assertSame( array( 0, 1 ), array( $r['discarded'], $r['kept'] ?? 0 ), 'The one point that stays counts once.' );
	}

	/* ------------------------------------------------- a request that ends */

	private static function undo( string $token, array $a = array() ): array {
		$r = AB_MCP_Tools_Undo_Core::undo( array( 'token' => $token ) + $a );
		self::assertIsArray( $r, is_wp_error( $r ) ? $r->get_error_message() : '' );
		return $r;
	}

	private static function page( string $title, string $content = 'T0', string $status = 'publish' ): int {
		return (int) wp_insert_post( array( 'post_type' => 'page', 'post_title' => $title, 'post_content' => $content, 'post_status' => $status ) );
	}

	private static function stored( int $id, string $col ): string {
		return (string) AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => $id ) )[0][ $col ];
	}

	/** Another request that calls $call and is ended, hard, the $nth time $hook runs. */
	private function ended( string $call, array $args, string $hook, int $nth = 1, array $more = array() ): void {
		AB_MCP_IT_Process::abort(
			'a',
			$more + $this->other( array( array( 'call' => $call, 'args' => array( $args ) ) ) ) + array(
				'hooks' => array( array( 'hook' => $hook, 'point' => 'here', 'mode' => 'no_shutdown', 'nth' => $nth ) ),
			)
		);
		wp_cache_flush();
	}

	public function testAPostWrittenByARequestThatEndedComesBackAfterTheQuestion(): void {
		$id = self::page( 'P0' );
		$this->ended( 'AB_MCP_Tools_Content::update_post', array( 'id' => $id, 'content' => 'T1' ), 'save_post' );
		self::assertSame( 'T1', self::stored( $id, 'post_content' ), 'The row was written before the request ended.' );

		$points = AB_MCP_Undo::entries_for();
		self::assertSame( array( 'wp_update_post' ), array_column( $points, 'tool' ) );
		$r = self::undo( $points[0]['token'] );
		self::assertSame( array( array( 'ref' => $id, 'reason' => 'not_compared' ) ), $r['blocked'] );
		self::assertSame( 'T1', self::stored( $id, 'post_content' ) );
		self::assertTrue( self::undo( $points[0]['token'], array( 'force' => true ) )['consumed'] );
		self::assertSame( 'T0', self::stored( $id, 'post_content' ) );
	}

	public function testAPostTheRequestDidNotGetToIsDone(): void {
		$id = self::page( 'P0' );
		$this->ended(
			'AB_MCP_Tools_Content::update_post',
			array( 'id' => $id, 'content' => 'T1' ),
			'ab_it_before_the_update',
			1,
			array( 'queries' => array( array( 'hook' => 'ab_it_before_the_update', 'starts' => 'UPDATE `' . AB_MCP_IT_Sites::prefix( 'a' ) . 'posts`', 'contains' => array( 'T1' ) ) ) )
		);
		self::assertSame( 'T0', self::stored( $id, 'post_content' ) );
		$token = AB_MCP_Undo::entries_for()[0]['token'];
		$r     = self::undo( $token );
		self::assertSame( array( array(), true ), array( $r['blocked'], $r['consumed'] ) );
		self::assertSame( array(), self::tokens() );
	}

	public function testAPostChangedAfterTheRequestEndedIsNotOverwritten(): void {
		$id = self::page( 'P0' );
		$this->ended( 'AB_MCP_Tools_Content::update_post', array( 'id' => $id, 'content' => 'T1' ), 'save_post' );
		wp_update_post( array( 'ID' => $id, 'post_content' => 'T1, worked on since' ) );
		$r = self::undo( AB_MCP_Undo::entries_for()[0]['token'] );
		self::assertSame( 'not_compared', $r['blocked'][0]['reason'] );
		self::assertSame( 'T1, worked on since', self::stored( $id, 'post_content' ) );
	}

	public function testAWriteWordPressRefusedLeavesNoPoint(): void {
		$id   = self::page( 'P0' );
		$stop = static fn( $sql ) => 0 === strpos( $sql, 'UPDATE `' . $GLOBALS['wpdb']->posts . '`' ) ? 'UPDATE no_such_table SET a = 1' : $sql;
		$GLOBALS['wpdb']->suppress_errors( true );
		add_filter( 'query', $stop );
		$r = AB_MCP_Tools_Content::update_post( array( 'id' => $id, 'content' => 'T1' ) );
		remove_filter( 'query', $stop );
		$GLOBALS['wpdb']->suppress_errors( false );
		self::assertInstanceOf( \WP_Error::class, $r );
		self::assertSame( 'T0', self::stored( $id, 'post_content' ) );
		self::assertSame( array(), self::tokens() );
	}

	public function testTheStatusesOfACallThatEndedOnTheWayComeBack(): void {
		$was = array( 'publish', 'private', 'pending', 'publish', 'private' );
		$ids = array();
		foreach ( $was as $i => $status ) {
			$ids[] = self::page( 'P' . $i, 'T', $status );
		}
		$this->ended( 'AB_MCP_Tools_Search_Bulk::bulk_update_status', array( 'ids' => $ids, 'status' => 'draft' ), 'save_post_page', 3 );
		$now = static fn() => array_map( static fn( $id ) => self::stored( $id, 'post_status' ), $ids );
		self::assertSame( array( 'draft', 'draft', 'draft', 'publish', 'private' ), $now() );

		$points = AB_MCP_Undo::entries_for();
		self::assertSame( array( array( 'wp_bulk_update_status', 5 ) ), array_map( static fn( $p ) => array( $p['tool'], $p['items'] ), $points ) );
		$r = self::undo( $points[0]['token'] );
		self::assertSame( array_slice( $ids, 0, 3 ), array_column( $r['blocked'], 'ref' ), 'Only the three it got to are asked about.' );
		self::assertSame( array( 'not_compared' ), array_values( array_unique( array_column( $r['blocked'], 'reason' ) ) ) );
		$r = self::undo( $r['rest_token'] ?? $points[0]['token'], array( 'force' => true ) );
		self::assertSame( array(), $r['blocked'] );
		self::assertSame( $was, $now() );
	}

	public function testThePointOfACallThatFinishedHoldsOnlyWhatItChanged(): void {
		$ids = array( self::page( 'A' ), self::page( 'B', 'T', 'draft' ), self::page( 'C' ) );
		$no  = static fn( $data, $a ) => $ids[2] === (int) ( $a['ID'] ?? 0 ) ? array( 'post_status' => 'publish' ) + $data : $data;
		add_filter( 'wp_insert_post_data', $no, 10, 2 ); // A plugin keeps the third one published.
		$r = AB_MCP_Tools_Search_Bulk::bulk_update_status( array( 'ids' => $ids, 'status' => 'draft' ) );
		remove_filter( 'wp_insert_post_data', $no );
		self::assertSame( array( $r['undo'] ), self::tokens(), 'The one recorded ahead is gone.' );
		self::assertSame( array( array( $ids[0], 'publish' ) ), AB_MCP_Undo::claim( $r['undo'] )['data'] );
		$dry = self::undo( $r['undo'], array( 'dry_run' => true ) );
		self::assertSame( array( 1, array() ), array( $dry['would_undo'], $dry['blocked'] ) );
		self::assertTrue( self::undo( $r['undo'] )['consumed'] );
		self::assertSame( 'publish', self::stored( $ids[0], 'post_status' ) );
	}

	public function testAStatusForManyLeavesATextSavedMeanwhile(): void {
		$ids   = array( self::page( 'A' ), self::page( 'B' ), self::page( 'C', 'T0', 'draft' ) );
		$asked = 0;
		$count = static function ( $sql ) use ( &$asked ) {
			$asked += (int) ( 0 === strpos( $sql, 'SELECT' ) && false !== strpos( $sql, 'post_password FROM' ) );
			return $sql;
		};
		$ahead = null;
		$first = function () use ( $ids, &$asked, &$ahead ) {
			if ( null === $ahead ) {
				$ahead = $asked;
				AB_MCP_IT_Process::calls( 'a', $this->other( array( array( 'call' => 'wp_update_post', 'args' => array( array( 'ID' => $ids[1], 'post_content' => 'By a person' ) ) ) ) ) );
			}
		};
		add_filter( 'query', $count );
		add_action( 'save_post_page', $first );
		$r = AB_MCP_Tools_Search_Bulk::bulk_update_status( array( 'ids' => $ids, 'status' => 'draft' ) );
		remove_action( 'save_post_page', $first );
		remove_filter( 'query', $count );
		self::assertSame( $ids, $r['ids'] );
		self::assertSame( array( 'draft', 'By a person' ), array( self::stored( $ids[1], 'post_status' ), self::stored( $ids[1], 'post_content' ) ) );
		self::assertSame( 2, $ahead, 'The statuses are read ahead in one question, and each once more right before its write.' );
	}

	public function testAStatusForManyWritesNothingWhereTheStatusesDoNotRead(): void {
		$ids  = array( self::page( 'A' ), self::page( 'B' ) );
		$fail = static fn( $sql ) => 0 === strpos( $sql, 'SELECT ID, post_status, post_password' ) ? 'SELECT no_such_column FROM ' . $GLOBALS['wpdb']->posts : $sql;
		$GLOBALS['wpdb']->suppress_errors( true );
		add_filter( 'query', $fail );
		$r = AB_MCP_Tools_Search_Bulk::bulk_update_status( array( 'ids' => $ids, 'status' => 'draft' ) );
		remove_filter( 'query', $fail );
		$GLOBALS['wpdb']->suppress_errors( false );
		self::assertSame( array( 'publish', 'publish' ), array( self::stored( $ids[0], 'post_status' ), self::stored( $ids[1], 'post_status' ) ) );
		self::assertSame( array( 0, $ids, array( 'unreadable', 'unreadable' ), 0 ), array( $r['updated'], array_column( $r['failed'], 'id' ), array_column( $r['failed'], 'error' ), $r['over_limit'] ) );
	}

	public function testARefusedWriteOfAStatusAndAnExcerptLeavesNoPoint(): void {
		$id   = self::page( 'P0' );
		$stop = static fn( $sql ) => 0 === strpos( $sql, 'UPDATE `' . $GLOBALS['wpdb']->posts . '`' ) ? 'UPDATE no_such_table SET a = 1' : $sql;
		$GLOBALS['wpdb']->suppress_errors( true );
		add_filter( 'query', $stop );
		$r = AB_MCP_Tools_Content::update_post( array( 'id' => $id, 'status' => 'draft', 'excerpt' => 'E1' ) );
		remove_filter( 'query', $stop );
		$GLOBALS['wpdb']->suppress_errors( false );
		self::assertInstanceOf( \WP_Error::class, $r );
		self::assertSame( array( 'publish', array() ), array( self::stored( $id, 'post_status' ), self::tokens() ) );
	}

	public function testAnUndoThatEndedDoesNotReplaceTheQuestion(): void {
		$id = self::page( 'P0' );
		$this->ended( 'AB_MCP_Tools_Content::update_post', array( 'id' => $id, 'content' => 'T1' ), 'save_post' );
		$token = AB_MCP_Undo::entries_for()[0]['token'];
		self::assertIsString( AB_MCP_Undo::begin_apply( $token ), 'An undo takes the point, and its request ends there.' );
		wp_update_post( array( 'ID' => $id, 'post_content' => 'T1, worked on since' ) );
		$index = maybe_unserialize( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Undo::OPTION )['option_value'] );
		$index[0]['applying'] -= AB_MCP_Undo::APPLY_TIMEOUT;
		update_option( AB_MCP_Undo::OPTION, $index, false );
		$r = self::undo( $token );
		self::assertSame( array( array( 'ref' => $id, 'reason' => 'not_compared' ) ), $r['blocked'] );
		self::assertSame( 'T1, worked on since', self::stored( $id, 'post_content' ) );
	}

	public function testAnAccountWithoutTheRightTakesNothingFromTheTextItDoesNotRestore(): void {
		$id   = self::page( 'P0', 'T0', 'draft' );
		$r    = AB_MCP_Tools_Content::update_post( array( 'id' => $id, 'title' => 'P1' ) );
		$s    = AB_MCP_Tools_Search_Bulk::bulk_update_status( array( 'ids' => array( $id ), 'status' => 'pending' ) );
		$form = '<form action="/go"><input name="a\\b"></form><p>"Text"</p>';
		wp_update_post( array( 'ID' => $id, 'post_content' => wp_slash( $form ) ) );
		self::assertSame( $form, self::stored( $id, 'post_content' ) );
		$may = static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $may, 10, 2 );
		kses_init();
		try {
			self::assertTrue( self::undo( $s['undo'] )['consumed'] );
			self::assertSame( array( 'draft', $form ), array( self::stored( $id, 'post_status' ), self::stored( $id, 'post_content' ) ) );
			self::assertTrue( self::undo( $r['undo'] )['consumed'] );
			self::assertSame( array( 'P0', $form ), array( self::stored( $id, 'post_title' ), self::stored( $id, 'post_content' ) ) );
		} finally {
			remove_filter( 'map_meta_cap', $may );
			kses_remove_filters();
		}
	}

	public function testWhatAPluginSavesAfterTheUndoOfATitleStays(): void {
		$id   = self::page( 'P0' );
		$r    = AB_MCP_Tools_Content::update_post( array( 'id' => $id, 'title' => 'P1' ) );
		$make = static function ( $post_id, $post ) use ( $id, &$make ) {
			if ( $post_id === $id ) {
				remove_action( 'save_post', $make );
				wp_update_post( array( 'ID' => $id, 'post_excerpt' => 'About ' . $post->post_title ) );
			}
		};
		add_action( 'save_post', $make, 10, 2 );
		self::assertTrue( self::undo( $r['undo'] )['consumed'] );
		remove_action( 'save_post', $make );
		self::assertSame( array( 'P0', 'About P0' ), array( self::stored( $id, 'post_title' ), self::stored( $id, 'post_excerpt' ) ) );
	}

	public function testTheUndoOfTheTitleOfAFileLeavesItsDescription(): void {
		global $wpdb;
		$id = (int) wp_insert_attachment( array( 'post_title' => 'F0', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), 'f.png' );
		$r  = AB_MCP_Undo::record_result(
			array(
				'tool'    => 'wp_update_post',
				'cap'     => 'edit_posts',
				'kind'    => 'post_fields',
				'summary' => 'F0',
				'items'   => 1,
				'data'    => array( 'id' => $id, 'fields' => array( 'post_title' => 'F0' ) ),
				'after'   => array( $id => AB_MCP_Undo::field_state( array( 'post_title' => 'F1' ) ) ),
			)
		);
		$form = '<form action="/go"><input name="a"></form>';
		$wpdb->update( $wpdb->posts, array( 'post_title' => 'F1', 'post_content' => $form ), array( 'ID' => $id ) );
		clean_post_cache( $id );
		kses_init_filters();
		try {
			self::assertTrue( self::undo( (string) $r )['consumed'] );
		} finally {
			kses_remove_filters();
		}
		self::assertSame( array( 'F0', $form ), array( self::stored( $id, 'post_title' ), self::stored( $id, 'post_content' ) ) );
	}

	/* --------------------------------------------- the formatted description */

	private const TEXT = '<h2 class="x">Schuhe &amp; mehr</h2><p>Alle "Modelle" \\ 50%.<br/></p><ul><li>Leder</li></ul><img src="/a.jpg" alt="a">';

	/** A category whose description an editor of a plugin stored with its markup. */
	private static function category( string $text ): int {
		global $wpdb;
		$id = (int) wp_insert_term( 'Shoes', 'category' )['term_id'];
		$wpdb->update( $wpdb->term_taxonomy, array( 'description' => $text ), array( 'term_id' => $id ) );
		clean_term_cache( $id, 'category' );
		return $id;
	}

	private static function description( int $id ): string {
		return (string) AB_MCP_IT_Sites::rows( 'a', 'term_taxonomy', array( 'term_id' => $id ) )[0]['description'];
	}

	public function testANewNameLeavesTheFormattedDescriptionByteForByte(): void {
		$id = self::category( self::TEXT );
		$r  = AB_MCP_Tools_Taxonomy_Comments::update_term( array( 'term_id' => $id, 'taxonomy' => 'category', 'name' => 'Boots' ) );
		self::assertIsArray( $r );
		self::assertSame( self::TEXT, self::description( $id ) );
		self::assertTrue( self::undo( $r['undo'] )['consumed'] );
		self::assertSame( array( 'Shoes', self::TEXT ), array( get_term( $id )->name, self::description( $id ) ) );
		self::assertSame( 10, has_filter( 'pre_term_description', 'wp_filter_kses' ), 'The filter of WordPress is in place afterwards.' );
	}

	public function testAFormattedDescriptionIsStoredAsSentAndComesBack(): void {
		$id  = self::category( self::TEXT );
		$new = '<h3>New</h3><p>Text</p>';
		$r   = AB_MCP_Tools_Taxonomy_Comments::update_term( array( 'term_id' => $id, 'taxonomy' => 'category', 'description' => $new ) );
		self::assertSame( $new, self::description( $id ) );
		self::assertArrayNotHasKey( 'saved_differs', $r );
		self::assertTrue( self::undo( $r['undo'] )['consumed'] );
		self::assertSame( self::TEXT, self::description( $id ) );
	}

	public function testAnAccountWithoutTheRightReadsFirstWhatWouldBeMissing(): void {
		$code = '<p onclick="x()">Map</p><iframe src="/map" allowfullscreen></iframe> or <a href="/way">the way &amp; back</a>';
		$id   = self::category( $code );
		$may  = static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $may, 10, 2 );
		try {
			$tool = 'AB_MCP_Tools_Taxonomy_Comments';
			$r    = $tool::update_term( array( 'term_id' => $id, 'taxonomy' => 'category', 'name' => 'Boots' ) );
			self::assertSame( $code, self::description( $id ), 'A new name takes nothing away, whoever gives it.' );
			self::assertTrue( self::undo( $r['undo'] )['consumed'] );
			self::assertSame( $code, self::description( $id ) );

			$r = $tool::update_term( array( 'term_id' => $id, 'taxonomy' => 'category', 'description' => 'Plain' ) );
			foreach ( array( true, false ) as $dry ) {
				$blocked = self::undo( $r['undo'], array( 'dry_run' => $dry ) )['blocked'];
				self::assertSame( array( 'html_not_allowed', array( 'p', 'onclick', 'iframe', 'src', 'allowfullscreen' ) ), array( $blocked[0]['reason'], $blocked[0]['lost'] ) );
				self::assertSame( 'Plain', self::description( $id ) );
			}
			self::assertTrue( self::undo( $r['undo'], array( 'force' => true ) )['consumed'] );
			self::assertSame( 'Map or <a href="/way">the way &amp; back</a>', self::description( $id ), 'What a change by this account stores, and no more.' );

			// What WordPress lets it store comes back without a question.
			$r = $tool::update_term( array( 'term_id' => $id, 'taxonomy' => 'category', 'description' => 'Plain' ) );
			self::assertTrue( self::undo( $r['undo'] )['consumed'] );
			self::assertSame( 'Map or <a href="/way">the way &amp; back</a>', self::description( $id ) );
		} finally {
			remove_filter( 'map_meta_cap', $may );
		}
	}

	public function testSearchAndReplaceInANameLeavesTheFormattedDescription(): void {
		$id = self::category( self::TEXT );
		$r  = AB_MCP_Tools_Search_Replace::search_replace( array( 'search' => 'Shoes', 'replace' => 'Boots', 'tables' => array( 'terms' ), 'apply' => true ) );
		self::assertIsArray( $r, is_wp_error( $r ) ? $r->get_error_message() : '' );
		self::assertSame( array( 'Boots', self::TEXT ), array( get_term( $id )->name, self::description( $id ) ) );
	}

	public function testSearchAndReplaceInADescriptionKeepsItsFormatting(): void {
		$id = self::category( self::TEXT );
		AB_MCP_Tools_Search_Replace::search_replace( array( 'search' => 'Leder', 'replace' => 'Wolle', 'tables' => array( 'terms' ), 'apply' => true ) );
		self::assertSame( str_replace( 'Leder', 'Wolle', self::TEXT ), self::description( $id ) );
	}

	public function testANewTermKeepsTheFormattingOfItsDescription(): void {
		$a = array( 'taxonomy' => 'category', 'name' => 'Hats', 'description' => self::TEXT );
		$r = AB_MCP_Tools_Taxonomy_Comments::create_term( $a );
		self::assertSame( self::TEXT, self::description( $r['term_id'] ) );
		self::assertArrayNotHasKey( 'saved_differs', $r );
		self::assertSame( 10, has_filter( 'pre_term_description', 'wp_filter_kses' ), 'The filter of WordPress is in place afterwards.' );

		$may = static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $may, 10, 2 );
		$r = AB_MCP_Tools_Taxonomy_Comments::create_term( array( 'name' => 'Caps' ) + $a );
		remove_filter( 'map_meta_cap', $may );
		self::assertStringNotContainsString( '<h2', self::description( $r['term_id'] ) );
	}

	public function testATermSavedFromWithinKeepsItsOwnDescription(): void {
		$id    = self::category( self::TEXT );
		$other = (int) wp_insert_term( 'Hats', 'category' )['term_id'];
		$once  = static function ( $text ) use ( $other, &$once ) {
			remove_filter( 'pre_term_description', $once, 1 );
			wp_update_term( $other, 'category', array( 'description' => 'Of its own' ) );
			return $text;
		};
		add_filter( 'pre_term_description', $once, 1 );
		$r = AB_MCP_Tools_Taxonomy_Comments::update_term( array( 'term_id' => $id, 'taxonomy' => 'category', 'name' => 'Boots' ) );
		self::assertIsArray( $r );
		self::assertSame( array( self::TEXT, 'Of its own' ), array( self::description( $id ), self::description( $other ) ) );
	}

	public static function accounts(): array {
		return array(
			'without unfiltered_html, a new name'        => array( false, array( 'name' => 'Boots' ) ),
			'with unfiltered_html, a new description'    => array( true, array( 'description' => '<h3>New</h3>' ) ),
		);
	}

	/** @dataProvider accounts */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'accounts' )]
	public function testASecondTermAPluginSavesIsStoredAsWordPressStoresIt( bool $may, array $new ): void {
		$id    = self::category( self::TEXT );
		$other = (int) wp_insert_term( 'Hats', 'category' )['term_id'];
		$third = (int) wp_insert_term( 'Caps', 'category' )['term_id'];
		// The same text, once from within the filters of the description and
		// once after the save.
		$text  = $new['description'] ?? self::TEXT;
		$in    = static function ( $value ) use ( $other, $text, &$in ) {
			remove_filter( 'pre_term_description', $in, 1 );
			wp_update_term( $other, 'category', array( 'description' => wp_slash( $text ) ) );
			return $value;
		};
		$after = static function () use ( $third, $text, &$after ) {
			remove_action( 'edited_term', $after );
			wp_update_term( $third, 'category', array( 'description' => wp_slash( $text ) ) );
		};
		$caps = static fn( $caps, $cap ) => 'unfiltered_html' === $cap && ! $may ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $caps, 10, 2 );
		add_filter( 'pre_term_description', $in, 1 );
		add_action( 'edited_term', $after );
		$r = AB_MCP_Tools_Taxonomy_Comments::update_term( array( 'term_id' => $id, 'taxonomy' => 'category' ) + $new );
		remove_action( 'edited_term', $after );
		remove_filter( 'map_meta_cap', $caps );
		self::assertIsArray( $r );
		$plain = wp_unslash( wp_filter_kses( wp_slash( $text ) ) );
		self::assertNotSame( $text, $plain );
		self::assertSame( array( $text, $plain, $plain ), array( self::description( $id ), self::description( $other ), self::description( $third ) ) );
		self::assertSame( 10, has_filter( 'pre_term_description', 'wp_filter_kses' ), 'The filter of WordPress is in place afterwards.' );
	}

	public function testAnUndoThatCannotReadTheDescriptionTakesNothingFromIt(): void {
		$id   = self::category( self::TEXT );
		$caps = static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $caps, 10, 2 );
		$r = AB_MCP_Tools_Taxonomy_Comments::update_term( array( 'term_id' => $id, 'taxonomy' => 'category', 'name' => 'Boots' ) );
		$GLOBALS['wpdb']->suppress_errors( true );
		// Each of its readings fails once, one run after the other.
		for ( $nth = 1, $done = false; $nth < 9 && ! $done; $nth++ ) {
			$reads = 0;
			$fail  = static function ( $sql ) use ( &$reads, $nth ) {
				return 0 === strpos( $sql, 'SELECT t.name, t.slug' ) && $nth === ++$reads ? 'SELECT no_such_column FROM ' . $GLOBALS['wpdb']->terms : $sql;
			};
			add_filter( 'query', $fail );
			$u = AB_MCP_Tools_Undo_Core::undo( array( 'token' => $r['undo'] ) );
			remove_filter( 'query', $fail );
			$done = is_array( $u ) && $u['consumed'];
			self::assertSame( self::TEXT, self::description( $id ), "Reading $nth." );
			self::assertSame( $done ? array() : array( $r['undo'] ), self::tokens() );
		}
		$GLOBALS['wpdb']->suppress_errors( false );
		remove_filter( 'map_meta_cap', $caps );
		clean_term_cache( $id, 'category' );
		self::assertSame( array( true, 'Shoes' ), array( $done, get_term( $id )->name ) );
	}

	public function testATermWhoseDescriptionDoesNotReadIsNotRenamed(): void {
		$id    = self::category( self::TEXT );
		$reads = 0;
		// The tool reads the term itself before the write; here the reading
		// right before it fails.
		$fail  = static function ( $sql ) use ( &$reads ) {
			return 0 === strpos( $sql, 'SELECT t.name, t.slug' ) && 2 === ++$reads ? 'SELECT no_such_column FROM ' . $GLOBALS['wpdb']->terms : $sql;
		};
		$GLOBALS['wpdb']->suppress_errors( true );
		add_filter( 'query', $fail );
		$r = AB_MCP_Undo_Terms::write( $id, 'category', array( 'name' => 'First' ) ) instanceof \WP_Error ? 'refused' : 'written';
		$s = AB_MCP_Undo_Terms::write( $id, 'category', array( 'name' => 'Second' ) );
		remove_filter( 'query', $fail );
		$GLOBALS['wpdb']->suppress_errors( false );
		clean_term_cache( $id, 'category' );
		self::assertSame( 'written', $r );
		self::assertInstanceOf( \WP_Error::class, $s );
		self::assertSame( array( 'First', self::TEXT ), array( get_term( $id )->name, self::description( $id ) ) );
	}

	public function testASettingTranslatedOnReadingComesBackAsItWasStored(): void {
		update_option( 'blogname', 'Schuhe' );
		$stored    = static fn() => AB_MCP_IT_Sites::option_row( 'a', 'blogname' )['option_value'];
		$translate = static fn() => 'Shoes';
		add_filter( 'option_blogname', $translate );
		try {
			$r = AB_MCP_Tools_Options_Settings::update_site_settings( array( 'title' => 'Stiefel' ) );
			self::assertSame( 'Stiefel', $stored() );
			$u = self::undo( $r['undo'] );
			self::assertSame( array( array(), array(), true, 'Schuhe' ), array( $u['blocked'], $u['failed'], $u['consumed'], $stored() ) );

			// The value shown is the one of before, the row is not.
			$r = AB_MCP_Tools_Options_Settings::update_site_settings( array( 'title' => 'Stiefel' ) );
			remove_filter( 'option_blogname', $translate );
			$translate = static fn() => 'Schuhe';
			add_filter( 'option_blogname', $translate );
			self::undo( $r['undo'] );
			self::assertSame( 'Schuhe', $stored() );
		} finally {
			remove_filter( 'option_blogname', $translate );
		}
	}

	public function testAnOptionTranslatedOnReadingComesBackAsItsRowWas(): void {
		update_option( 'blogname', 'Schuhe needle' );
		$stored    = static fn() => AB_MCP_IT_Sites::option_row( 'a', 'blogname' )['option_value'];
		$translate = static fn() => 'Shoes';
		add_filter( 'option_blogname', $translate );
		try {
			AB_MCP_Tools_Search_Replace::search_replace( array( 'search' => 'needle', 'replace' => 'thread', 'tables' => array( 'options' ), 'apply' => true ) );
			self::assertSame( 'Schuhe thread', $stored() );
			self::assertTrue( self::undo( self::tokens()[0] )['consumed'] );
		} finally {
			remove_filter( 'option_blogname', $translate );
		}
		self::assertSame( 'Schuhe needle', $stored() );
	}

	/* ------------------------------------------- what an undo with force keeps */

	/** The stored columns of some posts, but the time of their last save. */
	private static function rows( array $ids ): array {
		$out = array();
		foreach ( $ids as $id ) {
			$out[ $id ] = array_diff_key( AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => $id ) )[0], array( 'post_modified' => 1, 'post_modified_gmt' => 1 ) );
		}
		return $out;
	}

	/**
	 * Undo $token with force; then undo the point that keeps what it
	 * overwrote, without force.
	 *
	 * @param callable $state What is stored now.
	 */
	private static function there_and_back( string $token, callable $state ): void {
		$newer = $state();
		self::assertSame( 'changed_since', self::undo( $token )['blocked'][0]['reason'], 'Something was changed since.' );
		$r = self::undo( $token, array( 'force' => true ) );
		self::assertSame( array( array(), array(), true ), array( $r['blocked'], $r['failed'], $r['consumed'] ) );
		self::assertNotSame( $newer, $state() );
		self::assertSame( array( $r['overwritten_token'] ), self::tokens(), 'The one new point is the one the answer names.' );
		self::assertStringContainsString( 'pass overwritten_token to wp_undo to bring the newer version back', $r['note'] );
		$back = self::undo( $r['overwritten_token'] );
		self::assertSame( array( array(), array(), true ), array( $back['blocked'], $back['failed'], $back['consumed'] ), 'It compares like any other.' );
		self::assertSame( $newer, $state() );
		self::assertSame( array(), self::tokens(), 'Without force an undo keeps nothing.' );
	}

	public function testAPostPublishedAndWorkedOnComesBackWithItsDateAndStatus(): void {
		$id = self::page( 'P0', 'T0', 'draft' );
		self::assertSame( '0000-00-00 00:00:00', self::stored( $id, 'post_date_gmt' ), 'An undated draft.' );
		$r = AB_MCP_Tools_Content::update_post( array( 'id' => $id, 'content' => '<p>T1 \\ "1"</p>', 'status' => 'publish' ) );
		wp_update_post( array( 'ID' => $id, 'post_title' => 'By a person', 'post_content' => wp_slash( '<p>T1 \\ "1" and an hour of work</p>' ), 'post_status' => 'private', 'post_name' => 'by-a-person' ) );
		self::there_and_back( $r['undo'], static fn() => self::rows( array( $id ) ) );
	}

	public function testAPostAPersonTookOutOfTheTrashComesBackOutOfIt(): void {
		$id = self::page( 'P0', 'T0', 'draft' );
		$a  = AB_MCP_Tools_Content::update_post( array( 'id' => $id, 'status' => 'pending' ) );
		wp_trash_post( $id );
		self::there_and_back( $a['undo'], static fn() => self::rows( array( $id ) ) );
	}

	public function testTheStatusesOfSeveralPostsComeBackEachAsItWas(): void {
		$ids = array( self::page( 'A' ), self::page( 'B', 'T', 'private' ), self::page( 'C' ), self::page( 'D' ) );
		$r   = AB_MCP_Tools_Search_Bulk::bulk_update_status( array( 'ids' => $ids, 'status' => 'draft' ) );
		wp_update_post( array( 'ID' => $ids[0], 'post_status' => 'pending' ) );
		wp_trash_post( $ids[1] );
		wp_update_post( array( 'ID' => $ids[2], 'post_status' => 'pending' ) );
		wp_update_post( array( 'ID' => $ids[3], 'post_status' => 'private' ) );
		self::there_and_back( $r['undo'], static fn() => self::rows( $ids ) );
	}

	public function testSettingsAndOptionRowsComeBackAsTheirRowsWere(): void {
		$rows = static fn() => array_map( static fn( $n ) => AB_MCP_IT_Sites::option_row( 'a', $n )['option_value'], array( 'blogname', 'blogdescription' ) );
		$r    = AB_MCP_Tools_Options_Settings::update_site_settings( array( 'title' => 'N1', 'tagline' => 'D1' ) );
		update_option( 'blogname', 'By a person \\ "1"' );
		update_option( 'blogdescription', 'And this' );
		$filter = static fn() => 'shown, not stored';
		add_filter( 'option_blogname', $filter );
		self::undo( $r['undo'], array( 'dry_run' => true, 'force' => true ) );
		self::assertSame( array( $r['undo'] ), self::tokens(), 'A dry run keeps nothing.' );
		remove_filter( 'option_blogname', $filter );
		self::there_and_back( $r['undo'], $rows );

		add_option( 'ab_it_row', array( 'text' => 'needle 1', 'n' => 3 ), '', false );
		$r = AB_MCP_Tools_Search_Replace::search_replace( array( 'search' => 'needle', 'replace' => 'thread', 'tables' => array( 'options' ), 'apply' => true ) );
		self::assertSame( 'thread 1', get_option( 'ab_it_row' )['text'] );
		update_option( 'ab_it_row', array( 'text' => 'thread 1, by a person', 'n' => 4 ) );
		$token = AB_MCP_Undo::entries_for()[0]['token'];
		self::there_and_back( $token, static fn() => array_intersect_key( AB_MCP_IT_Sites::option_row( 'a', 'ab_it_row' ), array( 'option_value' => 1, 'autoload' => 1 ) ) );
	}

	public function testWhatCannotBeKeptIsNotOverwrittenUnlessThePersonAgrees(): void {
		$id = self::page( 'P0' );
		$r  = AB_MCP_Tools_Content::update_post( array( 'id' => $id, 'content' => 'T1' ) );
		$text = '';
		for ( $i = 0; $i < 400; $i++ ) {
			$text .= md5( (string) $i );
		}
		wp_update_post( array( 'ID' => $id, 'post_content' => $text ) );
		$small = static fn() => 2048;
		add_filter( 'ab_mcp_undo_snapshot_max', $small );
		try {
			$no = AB_MCP_Tools_Undo_Core::undo( array( 'token' => $r['undo'], 'force' => true ) );
			self::assertInstanceOf( \WP_Error::class, $no );
			self::assertSame( 'ab_mcp_undo_not_kept', $no->get_error_code() );
			self::assertStringContainsString( 'allow_without_undo=true', $no->get_error_message() );
			self::assertSame( array( $text, array( $r['undo'] ) ), array( self::stored( $id, 'post_content' ), self::tokens() ) );
			$yes = self::undo( $r['undo'], array( 'force' => true, 'allow_without_undo' => true ) );
		} finally {
			remove_filter( 'ab_mcp_undo_snapshot_max', $small );
		}
		self::assertSame( array( true, null ), array( $yes['consumed'], $yes['overwritten_token'] ) );
		self::assertStringContainsString( 'could not be kept as an undo point and cannot be brought back', $yes['note'] );
		self::assertSame( array( 'T0', array() ), array( self::stored( $id, 'post_content' ), self::tokens() ) );
	}

	public function testOnlyTrueItselfAgreesToGoOnWithoutAPoint(): void {
		$r = AB_MCP_Tools_Options_Settings::update_site_settings( array( 'title' => 'N1' ) );
		$long = implode( '', array_map( static fn( $i ) => md5( (string) $i ), range( 1, 400 ) ) );
		update_option( 'blogname', $long );
		$small = static fn() => 2048;
		add_filter( 'ab_mcp_undo_snapshot_max', $small );
		foreach ( array( array( false ), 'true', 1 ) as $value ) {
			$no = AB_MCP_Tools_Undo_Core::undo( array( 'token' => $r['undo'], 'force' => true, 'allow_without_undo' => $value ) );
			self::assertSame( 'ab_mcp_undo_not_kept', is_wp_error( $no ) ? $no->get_error_code() : $no );
		}
		remove_filter( 'ab_mcp_undo_snapshot_max', $small );
		self::assertSame( $long, AB_MCP_IT_Sites::option_row( 'a', 'blogname' )['option_value'] );
	}

	public function testWhatWasChangedDuringAnUndoWithForceIsNotInItsPoint(): void {
		$rows = static fn() => array_map( static fn( $n ) => AB_MCP_IT_Sites::option_row( 'a', $n )['option_value'], array( 'blogname', 'blogdescription' ) );
		$r    = AB_MCP_Tools_Options_Settings::update_site_settings( array( 'title' => 'N1', 'tagline' => 'D1' ) );
		update_option( 'blogname', 'N2' );
		update_option( 'blogdescription', 'D2' );
		$else = static fn() => update_option( 'blogdescription', 'By a person' );
		add_action( 'update_option_blogname', $else );
		$u = self::undo( $r['undo'], array( 'force' => true ) );
		remove_action( 'update_option_blogname', $else );
		self::assertSame( array( array( 'blogname' ), 'blogdescription' ), array( $u['restored'], $u['failed'][0]['ref'] ) );
		self::undo( $u['overwritten_token'] );
		self::assertSame( array( 'N2', 'By a person' ), $rows() );
	}

	public function testAPostThatWasNotWrittenIsNotInTheWayBack(): void {
		$ids = array( self::page( 'A' ), self::page( 'B' ), self::page( 'C' ) );
		$r   = AB_MCP_Tools_Search_Bulk::bulk_update_status( array( 'ids' => $ids, 'status' => 'draft' ) );
		foreach ( $ids as $id ) {
			wp_update_post( array( 'ID' => $id, 'post_status' => 'pending' ) );
		}
		// A person saves the second while the first is written.
		$else = static function ( $id ) use ( $ids, &$else ) {
			if ( $ids[0] === $id ) {
				remove_action( 'post_updated', $else );
				wp_update_post( array( 'ID' => $ids[1], 'post_status' => 'private' ) );
			}
		};
		add_action( 'post_updated', $else );
		$u = self::undo( $r['undo'], array( 'force' => true ) );
		self::assertSame( array( array( $ids[0], $ids[2] ), $ids[1] ), array( $u['restored'], $u['failed'][0]['ref'] ) );
		$back = self::undo( $u['overwritten_token'], array( 'force' => true ) );
		self::assertSame( array( $ids[0], $ids[2] ), $back['restored'] );
		self::assertSame( array( 'pending', 'private', 'pending' ), array_map( static fn( $id ) => self::stored( $id, 'post_status' ), $ids ) );
	}

	public function testAPostTakenOutOfTheTrashAndThenRefusedGoesBackIntoItWithTheWayBack(): void {
		foreach ( array( 1, 2 ) as $many ) {
			$ids = array_slice( array( self::page( 'A' ), self::page( 'B' ) ), 0, $many );
			$r   = AB_MCP_Tools_Search_Bulk::bulk_update_status( array( 'ids' => $ids, 'status' => 'draft' ) );
			array_map( 'wp_trash_post', $ids );
			// As the first leaves the trash, a plugin gives it a date WordPress would not publish it with.
			$later = static function ( $id ) use ( $ids ) {
				if ( $ids[0] === (int) $id ) {
					$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_date' => '2099-01-01 00:00:00', 'post_date_gmt' => '2099-01-01 00:00:00' ), array( 'ID' => $id ) );
					clean_post_cache( $id );
				}
			};
			add_action( 'untrashed_post', $later );
			$u = self::undo( $r['undo'], array( 'force' => true ) );
			remove_action( 'untrashed_post', $later );
			self::assertSame( array( array_slice( $ids, 1 ), $ids[0] ), array( $u['restored'], $u['failed'][0]['ref'] ), wp_json_encode( $u ) );
			self::assertNotSame( 'trash', self::stored( $ids[0], 'post_status' ), 'It is out of the trash already.' );
			self::assertIsString( $u['overwritten_token'] ?? null, 'So there is a way back.' );
			self::undo( $u['overwritten_token'] );
			self::assertSame( array_fill( 0, $many, 'trash' ), array_map( static fn( $id ) => self::stored( $id, 'post_status' ), $ids ) );
		}
	}

	public function testAnUndoRefusedBeforeItWritesLeavesNoPointAndDoesNotCountAsBegun(): void {
		$id = self::page( 'P0' );
		$r  = AB_MCP_Tools_Content::update_post( array( 'id' => $id, 'content' => 'T1' ) );
		wp_update_post( array( 'ID' => $id, 'post_content' => 'T2' ) );
		// A person saves it between the comparison and the write.
		$else = static function ( $sql ) use ( $id, &$else ) {
			if ( false !== strpos( $sql, 'Before the undo of' ) ) {
				remove_filter( 'query', $else );
				$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_content' => 'T3' ), array( 'ID' => $id ) );
			}
			return $sql;
		};
		add_filter( 'query', $else );
		$u = self::undo( $r['undo'], array( 'force' => true ) );
		remove_filter( 'query', $else );
		self::assertSame( array( array(), $id ), array( $u['restored'], $u['failed'][0]['ref'] ) );
		self::assertArrayNotHasKey( 'overwritten_token', $u );
		self::assertArrayNotHasKey( 'begun', $u );
		self::assertSame( array( 'T3', array( $r['undo'] ) ), array( self::stored( $id, 'post_content' ), self::tokens() ) );
		self::assertFalse( AB_MCP_Undo::interrupted( AB_MCP_Undo::claim( $r['undo'] )['entry'] ), 'Nothing was written, so there is nothing to continue.' );
	}

	public function testAnUndoWithForceThatWritesNothingLeavesNoPoint(): void {
		$id = self::page( 'P0' );
		$r  = AB_MCP_Tools_Content::update_post( array( 'id' => $id, 'content' => 'T1' ) );
		wp_update_post( array( 'ID' => $id, 'post_content' => 'T2' ) );
		$stop = static fn( $sql ) => 0 === strpos( $sql, 'UPDATE `' . $GLOBALS['wpdb']->posts . '`' ) ? 'UPDATE no_such_table SET a = 1' : $sql;
		$GLOBALS['wpdb']->suppress_errors( true );
		add_filter( 'query', $stop );
		$u = self::undo( $r['undo'], array( 'force' => true ) );
		remove_filter( 'query', $stop );
		$GLOBALS['wpdb']->suppress_errors( false );
		self::assertSame( array( array(), $id ), array( $u['restored'], $u['failed'][0]['ref'] ) );
		self::assertArrayNotHasKey( 'overwritten_token', $u );
		self::assertSame( array( 'T2', array( $r['undo'] ) ), array( self::stored( $id, 'post_content' ), self::tokens() ) );
	}

	public function testTheThemeComesBack(): void {
		$themes = array_values( array_intersect( array( 'twentytwentyfour', 'twentytwentythree', 'twentytwentytwo' ), array_keys( wp_get_themes() ) ) );
		self::assertCount( 3, $themes );
		switch_theme( $themes[0] );
		$r = AB_MCP_Tools_Plugins_Themes_Manage::activate_theme( array( 'theme' => $themes[1] ) );
		self::assertIsArray( $r, is_wp_error( $r ) ? $r->get_error_message() : '' );
		switch_theme( $themes[2] );
		self::there_and_back( $r['undo'], static fn() => array( get_option( 'stylesheet' ), get_option( 'template' ) ) );
	}
}
