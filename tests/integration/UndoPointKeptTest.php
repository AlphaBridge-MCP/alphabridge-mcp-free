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
 *   name is changed, and comes back with an undo.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Process;
use AB_MCP_IT_Shared_Cache;
use AB_MCP_IT_Sites;
use AB_MCP_Tools_Content;
use AB_MCP_Tools_Search_Bulk;
use AB_MCP_Tools_Taxonomy_Comments;
use AB_MCP_Tools_Undo_Core;
use AB_MCP_Undo;
use PHPUnit\Framework\TestCase;

final class UndoPointKeptTest extends TestCase {

	private const TOOLS = array( 'content', 'search-bulk', 'taxonomy-comments', 'undo-core' );

	/** @var object The object cache of WordPress. */
	private static $cache;

	/** @var string */
	private $dir = '';

	protected function setUp(): void {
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
		$code = '<p onclick="x()">Map</p><iframe src="/map"></iframe>';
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
				self::assertSame( array( 'html_not_allowed', array( 'onclick', 'iframe', 'src' ) ), array( $blocked[0]['reason'], $blocked[0]['lost'] ) );
				self::assertSame( 'Plain', self::description( $id ) );
			}
			self::assertTrue( self::undo( $r['undo'], array( 'force' => true ) )['consumed'] );
			self::assertSame( '<p>Map</p>', self::description( $id ) );

		} finally {
			remove_filter( 'map_meta_cap', $may );
		}
	}
}
