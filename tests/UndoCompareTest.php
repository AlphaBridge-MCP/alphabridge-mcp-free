<?php
/**
 * wp_undo compares before it writes: what the site holds now with what the
 * change left. As the change left it: back. As it was before: nothing to do.
 * Changed since: not written, named (changed_since), and the answer asks for
 * the person's word before force=true. The same for the five kinds of this
 * plugin that Pro shares: the fields of a post, statuses set in bulk, site
 * settings, option rows and the theme.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Auth;
use AB_MCP_Tools_Content;
use AB_MCP_Tools_Options_Settings;
use AB_MCP_Tools_Search_Bulk;
use AB_MCP_Tools_Undo_Core;
use AB_MCP_Undo;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

require_once __DIR__ . '/undo-stubs.php';
require_once __DIR__ . '/../includes/class-page-cache.php';
require_once __DIR__ . '/../includes/class-post-status.php';
require_once __DIR__ . '/../includes/undo/class-undo.php';
require_once __DIR__ . '/../includes/undo/class-undo-restore.php';
require_once __DIR__ . '/../includes/tools/class-tools-options-settings.php';
require_once __DIR__ . '/../includes/tools/class-tools-undo-core.php';

final class UndoCompareTest extends TestCase {

	private string $uploads = '';

	/** @var float|null When the request of the process began; null for none. */
	private $request_began = null;

	protected function setUp(): void {
		$this->request_began           = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );
		ab_test_reset();
		ab_test_add_user( 7 );
		$GLOBALS['ab_test_current_user'] = 7;
		$GLOBALS['ab_test_can']          = static fn(): bool => true;
		( new ReflectionProperty( AB_MCP_Auth::class, 'current_scope' ) )->setValue( null, 'full' );
		$this->uploads                     = sys_get_temp_dir() . '/ab-undo-compare-' . getmypid() . '-' . bin2hex( random_bytes( 6 ) );
		$GLOBALS['ab_test_upload_basedir'] = $this->uploads;
		$GLOBALS['wpdb']                   = new \AbTestUndoWpdb();
		// As FreeSinceFourNineUndoTest: the action WordPress fires right
		// before the UPDATE of a post.
		add_filter(
			'wp_insert_post_data',
			static function ( $data, $postarr ) {
				if ( ! empty( $postarr['ID'] ) ) {
					do_action( 'pre_post_update', (int) $postarr['ID'], $data );
				}
				return $data;
			},
			10,
			2
		);
		ab_test_add_post( 5, array( 'post_title' => 'V0', 'post_content' => 'Text V0', 'post_status' => 'publish', 'post_date' => '2026-09-01 10:00:00', 'post_date_gmt' => '2026-09-01 08:00:00' ) );
	}

	protected function tearDown(): void {
		if ( null === $this->request_began ) {
			unset( $_SERVER['REQUEST_TIME_FLOAT'] );
		} else {
			$_SERVER['REQUEST_TIME_FLOAT'] = $this->request_began;
		}
		unset( $GLOBALS['wpdb'], $GLOBALS['ab_test_upload_basedir'] );
		$dir = $this->uploads . '/ab-mcp-undo';
		foreach ( (array) glob( $dir . '/{,.}*', GLOB_BRACE ) as $f ) {
			if ( is_file( $f ) ) {
				unlink( $f );
			}
		}
		@rmdir( $dir );
		@rmdir( $this->uploads );
	}

	/** wp_update_post; the token of its undo point. */
	private static function write( array $args, int $id = 5 ): string {
		$res = AB_MCP_Tools_Content::update_post( array( 'id' => $id ) + $args );
		self::assertIsArray( $res );
		self::assertIsString( $res['undo'] );
		return $res['undo'];
	}

	/** wp_bulk_update_status moves the post into the trash; the token of its undo point. */
	private static function trash( int $id = 5 ): string {
		$res = AB_MCP_Tools_Search_Bulk::bulk_update_status( array( 'ids' => array( $id ), 'status' => 'trash' ) );
		self::assertSame( 'trash', get_post( $id )->post_status );
		return (string) $res['undo'];
	}

	private static function undo( string $token, array $args = array() ): array {
		$res = AB_MCP_Tools_Undo_Core::undo( array( 'token' => $token ) + $args );
		self::assertIsArray( $res, is_wp_error( $res ) ? (string) $res->get_error_message() : '' );
		return $res;
	}

	/** Rewrite the stored entry of a point, as an older version or a dead request left it. */
	private static function rewrite( string $token, callable $change ): void {
		$index = get_option( AB_MCP_Undo::OPTION );
		foreach ( $index as $i => $e ) {
			if ( $e['token'] === $token ) {
				$index[ $i ] = $change( $e );
			}
		}
		update_option( AB_MCP_Undo::OPTION, $index );
	}

	/** A request that reserved the point and died: the reservation ran out. */
	private static function died( string $token ): void {
		self::rewrite(
			$token,
			static fn( array $e ): array => array( 'applying' => time() - AB_MCP_Undo::APPLY_TIMEOUT - 5, 'applying_by' => 'abcdef0123456789' ) + $e
		);
	}

	/* ------------------------------------------------- the fields of a post */

	public function testATextWorkedOnSinceIsNotOverwritten(): void {
		$token = self::write( array( 'title' => 'V1', 'content' => 'Text V1' ) );
		get_post( 5 )->post_content = 'Text V1 and an hour of work';

		$dry = self::undo( $token, array( 'dry_run' => true ) );
		self::assertSame( 0, $dry['would_undo'] );
		self::assertSame( array( array( 'ref' => 5, 'reason' => 'changed_since', 'locs' => array( 'field:post_content' ) ) ), $dry['blocked'] );
		self::assertStringContainsString( 'ask whether the older version should replace it', $dry['note'] );

		$res = self::undo( $token );
		self::assertSame( 0, $res['undone'] );
		self::assertSame( $dry['blocked'], $res['blocked'] );
		self::assertSame( 'Text V1 and an hour of work', get_post( 5 )->post_content );
		self::assertSame( 'V1', get_post( 5 )->post_title, 'Nothing of the post is written, the untouched title included.' );
		self::assertFalse( $res['consumed'], 'The undo point stays for the answer of the person.' );
		self::assertStringContainsString( 'only after the person has said yes', $res['note'] );

		$res = self::undo( $token, array( 'force' => true ) );
		self::assertSame( array( 5 ), $res['restored'] );
		self::assertSame( 'Text V0', get_post( 5 )->post_content, 'With the word of the person the older version replaces it.' );
		self::assertTrue( $res['consumed'] );
	}

	public function testTwoChangesOfOneTextGoBackInTheirOrder(): void {
		$first  = self::write( array( 'content' => 'Text V1' ) );
		$second = self::write( array( 'content' => 'Text V2' ) );

		$res = self::undo( $first );
		self::assertSame( 'changed_since', $res['blocked'][0]['reason'] ?? null, 'The older one first would throw the younger away.' );
		self::assertSame( 'Text V2', get_post( 5 )->post_content );

		self::assertTrue( self::undo( $second )['consumed'] );
		self::assertSame( 'Text V1', get_post( 5 )->post_content );
		self::assertTrue( self::undo( $first )['consumed'] );
		self::assertSame( 'Text V0', get_post( 5 )->post_content );
	}

	public function testAFieldTheChangeLeftAloneKeepsWhatItHoldsNow(): void {
		// A status brings both dates into the undo point; the call changed neither.
		$token = self::write( array( 'status' => 'draft' ) );
		get_post( 5 )->post_date     = '2026-10-10 10:00:00';
		get_post( 5 )->post_date_gmt = '2026-10-10 08:00:00';
		$res = self::undo( $token );
		self::assertSame( array( 5 ), $res['restored'] );
		self::assertSame( 'publish', get_post( 5 )->post_status );
		self::assertSame( '2026-10-10 10:00:00', get_post( 5 )->post_date, 'The date somebody set since is no business of this undo.' );
	}

	public function testAPostAlreadyAsBeforeIsDoneWithoutAWrite(): void {
		$token = self::write( array( 'title' => 'V1' ) );
		get_post( 5 )->post_title = 'V0';
		$writes = 0;
		add_action( 'pre_post_update', static function () use ( &$writes ) { ++$writes; } );
		$res = self::undo( $token );
		self::assertSame( array( 5 ), $res['restored'] );
		self::assertTrue( $res['consumed'] );
		self::assertSame( 0, $writes );
	}

	public function testTheDateOfAnUndatedDraftIsNoChange(): void {
		ab_test_add_post( 6, array( 'post_title' => 'D0', 'post_status' => 'draft', 'post_date' => '2026-09-01 10:00:00', 'post_date_gmt' => '0000-00-00 00:00:00' ) );
		$token = self::write( array( 'status' => 'pending' ), 6 );
		// WordPress gives an undated draft a new local date at every save, at
		// the one of the change (the stand-in does not) and at every one since.
		get_post( 6 )->post_date = '2026-09-01 12:00:00';
		self::rewrite( $token, static fn( array $e ): array => array( 'after' => AB_MCP_Undo::post_after( 6, array( 'post_status', 'post_date', 'post_date_gmt' ) ) ) + $e );
		get_post( 6 )->post_date = '2026-09-02 11:11:11';
		self::assertTrue( self::undo( $token )['consumed'] );
		self::assertSame( 'draft', get_post( 6 )->post_status );
	}

	public function testAChangeBetweenThePlanAndTheWriteIsNotOverwritten(): void {
		$token = self::write( array( 'title' => 'V1' ) );
		$claim = AB_MCP_Undo::claim( $token );
		$plan  = \AB_MCP_Undo_Restore::plan( $claim['entry'], $claim['data'] );
		get_post( 5 )->post_title = 'Somebody was faster';
		$write = new \ReflectionMethod( \AB_MCP_Undo_Restore::class, 'apply_item' );
		$res   = $write->invoke( null, 'post_fields', $plan['items'][0] );
		self::assertSame( 'ab_mcp_undo_post_changed', $res->get_error_code() );
		self::assertSame( 'Somebody was faster', get_post( 5 )->post_title );

		update_option( 'blogname', 'Before' );
		$res   = AB_MCP_Tools_Options_Settings::update_site_settings( array( 'title' => 'After' ) );
		$claim = AB_MCP_Undo::claim( (string) $res['undo'] );
		$plan  = \AB_MCP_Undo_Restore::plan( $claim['entry'], $claim['data'] );
		update_option( 'blogname', 'Somebody was faster' );
		$res = $write->invoke( null, 'site_settings', $plan['items'][0] );
		self::assertSame( 'ab_mcp_undo_changed_since', $res->get_error_code() );
		self::assertSame( 'Somebody was faster', get_option( 'blogname' ) );
	}

	/* --------------------------------------------- statuses set in bulk */

	public function testOfTenPagesSetToDraftTheOneInTheTrashStaysThere(): void {
		$ids = range( 11, 20 );
		foreach ( $ids as $id ) {
			ab_test_add_post( $id, array( 'post_status' => 'publish', 'post_date' => '2026-09-01 10:00:00', 'post_date_gmt' => '2026-09-01 08:00:00' ) );
		}
		$res   = AB_MCP_Tools_Search_Bulk::bulk_update_status( array( 'ids' => $ids, 'status' => 'draft' ) );
		$token = (string) $res['undo'];
		get_post( 14 )->post_status = 'trash';
		get_post( 15 )->post_status = 'publish';

		$out = self::undo( $token );
		self::assertSame( array_values( array_diff( $ids, array( 14 ) ) ), $out['restored'] );
		self::assertSame( array( array( 'ref' => 14, 'reason' => 'changed_since', 'locs' => array( 'field:post_status' ) ) ), $out['blocked'] );
		self::assertSame( 'trash', get_post( 14 )->post_status );
		self::assertSame( 'publish', get_post( 11 )->post_status );
		self::assertStringContainsString( 'only after the person has said yes', $out['note'] );

		// What is left keeps the state the change left it in.
		$rest = self::undo( (string) $out['rest_token'] );
		self::assertSame( 'changed_since', $rest['blocked'][0]['reason'] );
		self::assertSame( 'trash', get_post( 14 )->post_status );
		self::assertTrue( self::undo( (string) $out['rest_token'], array( 'force' => true ) )['consumed'] );
		self::assertSame( 'publish', get_post( 14 )->post_status );
	}

	public function testAStatusTheSiteStoredOtherwiseIsTheOneCompared(): void {
		ab_test_add_post( 31, array( 'post_status' => 'draft', 'post_date' => '2026-09-01 10:00:00', 'post_date_gmt' => '2026-09-01 08:00:00' ) );
		ab_test_add_post( 32, array( 'post_status' => 'draft', 'post_date' => '2026-09-01 10:00:00', 'post_date_gmt' => '2026-09-01 08:00:00' ) );
		add_filter(
			'wp_insert_post_data',
			static function ( $data, $postarr ) {
				if ( 31 === (int) ( $postarr['ID'] ?? 0 ) && 'publish' === $data['post_status'] ) {
					$data['post_status'] = 'pending';
				}
				return $data;
			},
			5,
			2
		);
		$res = AB_MCP_Tools_Search_Bulk::bulk_update_status( array( 'ids' => array( 31, 32 ), 'status' => 'publish' ) );
		self::assertSame( 'pending', get_post( 31 )->post_status );
		$out = self::undo( (string) $res['undo'] );
		self::assertSame( array( 31, 32 ), $out['restored'] );
		self::assertSame( array( 'draft', 'draft' ), array( get_post( 31 )->post_status, get_post( 32 )->post_status ) );
	}

	/* ------------------------------------------ site settings, option rows */

	public function testASettingChangedSinceStaysAndTheOthersGoBack(): void {
		update_option( 'blogname', 'Title 0' );
		update_option( 'blogdescription', 'Tagline 0' );
		update_option( 'posts_per_page', '10' );
		$res = AB_MCP_Tools_Options_Settings::update_site_settings( array( 'title' => 'Title 1', 'tagline' => 'Tagline 1', 'posts_per_page' => 5 ) );
		update_option( 'blogdescription', 'Tagline by hand' );
		update_option( 'posts_per_page', '10' );
		$out = self::undo( (string) $res['undo'] );
		self::assertSame( array( 'blogname', 'posts_per_page' ), $out['restored'] );
		self::assertSame( array( array( 'ref' => 'blogdescription', 'reason' => 'changed_since', 'locs' => array( 'option:blogdescription' ) ) ), $out['blocked'] );
		self::assertSame( array( 'Title 0', 'Tagline by hand', '10' ), array( get_option( 'blogname' ), get_option( 'blogdescription' ), get_option( 'posts_per_page' ) ) );
		self::assertTrue( self::undo( (string) $out['rest_token'], array( 'force' => true ) )['consumed'] );
		self::assertSame( 'Tagline 0', get_option( 'blogdescription' ) );
	}

	public function testASettingTheChangeDidNotReachIsLeftAlone(): void {
		update_option( 'blogname', 'Title 0' );
		update_option( 'blogdescription', 'Tagline 0' );
		add_filter( 'pre_update_option_blogdescription', static fn( $value, $old ) => $old, 10, 2 );
		$res = AB_MCP_Tools_Options_Settings::update_site_settings( array( 'title' => 'Title 1', 'tagline' => 'Tagline 1' ) );
		unset( $GLOBALS['ab_test_filters']['pre_update_option_blogdescription'] );
		update_option( 'blogdescription', 'Tagline by hand' );
		$out = self::undo( (string) $res['undo'] );
		self::assertSame( array( 'blogname' ), $out['restored'] );
		self::assertTrue( $out['consumed'] );
		self::assertSame( 'Tagline by hand', get_option( 'blogdescription' ) );
	}

	/* ------------------------------------- points without the state after */

	public function testAPointWithoutTheStateAfterAsksFirst(): void {
		$token = self::write( array( 'title' => 'V1' ) );
		self::rewrite( $token, static function ( array $e ): array { unset( $e['after'] ); return $e; } );

		$dry = self::undo( $token, array( 'dry_run' => true ) );
		self::assertSame( array( 0, array( 5 ) ), array( $dry['would_undo'], $dry['not_compared'] ) );
		self::assertStringContainsString( 'before you run this undo', $dry['note'] );

		$res = self::undo( $token );
		self::assertSame( array( array( 'ref' => 5, 'reason' => 'not_compared' ) ), $res['blocked'] );
		self::assertSame( 'V1', get_post( 5 )->post_title );
		self::assertFalse( $res['consumed'] );
		self::assertStringContainsString( 'was not restored: it could not be checked', $res['note'] );

		$res = self::undo( $token, array( 'force' => true ) );
		self::assertSame( array( array( 5 ), array( 5 ) ), array( $res['restored'], $res['not_compared'] ) );
		self::assertSame( 'V0', get_post( 5 )->post_title );
		self::assertStringContainsString( 'was restored without a check', $res['note'] );
	}

	public function testAPointWithoutTheStateAfterAsksFirstAfterAnUndoThatDiedToo(): void {
		$token = self::write( array( 'title' => 'V1' ) );
		self::rewrite( $token, static function ( array $e ): array { unset( $e['after'] ); return $e; } );
		self::died( $token );
		get_post( 5 )->post_title = 'V1, by a person';
		self::assertSame( array( array( 'ref' => 5, 'reason' => 'not_compared' ) ), self::undo( $token )['blocked'] );
		self::assertSame( 'V1, by a person', get_post( 5 )->post_title );
	}

	public function testAPointWithoutTheStateAfterIsDoneWhereAllIsAsBefore(): void {
		$token = self::write( array( 'title' => 'V1' ) );
		self::rewrite( $token, static function ( array $e ): array { unset( $e['after'] ); return $e; } );
		get_post( 5 )->post_title = 'V0';
		$res = self::undo( $token );
		self::assertTrue( $res['consumed'] );
		self::assertArrayNotHasKey( 'not_compared', $res );
	}

	/* ------------------------------------------ an undo that did not finish */

	public function testAnUndoThatDiedOnTheWayIsContinuedWithoutForce(): void {
		// The change moved the page into the trash; the undo that died had
		// taken it out as a draft and not yet published it.
		$token = self::trash();
		get_post( 5 )->post_status = 'draft';
		self::assertSame( 'changed_since', self::undo( $token )['blocked'][0]['reason'] ?? null, 'Without a dead undo a draft is the work of a person.' );
		self::died( $token );
		$res = self::undo( $token );
		self::assertSame( array( 5 ), $res['restored'] );
		self::assertSame( 'publish', get_post( 5 )->post_status );
		self::assertTrue( $res['consumed'] );
	}

	public function testAnUndoThatDiedAfterItsWriteWritesOnceMore(): void {
		// The row is back, the hooks and caches may not be.
		$token = self::write( array( 'title' => 'V1' ) );
		get_post( 5 )->post_title = 'V0';
		self::died( $token );
		$writes = 0;
		add_action( 'pre_post_update', static function () use ( &$writes ) { ++$writes; } );
		self::assertTrue( self::undo( $token )['consumed'] );
		self::assertSame( 1, $writes );
	}

	public function testAfterAnUndoThatDiedTheWorkOfAPersonIsStillSafe(): void {
		$token = self::write( array( 'content' => 'Text V1' ) );
		self::died( $token );
		get_post( 5 )->post_content = 'Text V1 and more';
		$res = self::undo( $token );
		self::assertSame( 'changed_since', $res['blocked'][0]['reason'] );
		self::assertSame( 'Text V1 and more', get_post( 5 )->post_content );
	}

	public function testAnUndoThatFailedOnTheWayIsContinuedWithoutForce(): void {
		$token = self::trash();
		// WordPress takes it out of the trash, then refuses the save.
		$fail = true;
		add_filter(
			'wp_insert_post_data',
			static function ( $data ) use ( &$fail ) {
				if ( $fail && 'publish' === $data['post_status'] ) {
					$data['post_status'] = 'draft';
				}
				return $data;
			},
			5
		);
		$res = self::undo( $token );
		self::assertCount( 1, $res['failed'] );
		self::assertSame( 'draft', get_post( 5 )->post_status );
		$fail = false;
		self::assertSame( array( 5 ), self::undo( $token )['restored'] );
		self::assertSame( 'publish', get_post( 5 )->post_status );
	}

	/* --------------------------------------------------- the shared index */

	public function testTheStateAfterIsInTheFormEveryVersionKeeps(): void {
		update_option( 'blogname', 'Title 0' );
		self::write( array( 'title' => 'V1' ) );
		AB_MCP_Tools_Search_Bulk::bulk_update_status( array( 'ids' => array( 5 ), 'status' => 'draft' ) );
		AB_MCP_Tools_Options_Settings::update_site_settings( array( 'title' => 'Title 1' ) );
		$index = get_option( AB_MCP_Undo::OPTION );
		self::assertCount( 3, $index );
		foreach ( $index as $e ) {
			// Number => part => SHA-256: what the versions before this one
			// accept too. An entry they do not accept, they drop.
			self::assertNotEmpty( $e['after'], $e['kind'] );
			foreach ( $e['after'] as $number => $parts ) {
				self::assertTrue( ctype_digit( (string) $number ) && is_array( $parts ), $e['kind'] );
				foreach ( $parts as $loc => $sha ) {
					self::assertTrue( is_string( $loc ) && '' !== $loc && 1 === preg_match( '/^[0-9a-f]{64}\z/', $sha ), $e['kind'] );
				}
			}
		}
	}

	/* ----------------------------------------------------- the point is there */

	public function testThePointIsThereBeforeThePostIsWritten(): void {
		$seen = array();
		// Right behind the action of the recorder, before the row is replaced.
		add_filter(
			'wp_insert_post_data',
			static function ( $data ) use ( &$seen ) {
				$seen[] = array( array_column( (array) get_option( AB_MCP_Undo::OPTION, array() ), 'tool' ), get_post( 5 )->post_title );
				return $data;
			},
			20
		);
		self::write( array( 'title' => 'V1' ) );
		self::assertSame( array( array( array( 'wp_update_post' ), 'V0' ) ), $seen );
		AB_MCP_Tools_Search_Bulk::bulk_update_status( array( 'ids' => array( 5 ), 'status' => 'draft' ) );
		self::assertSame( array( 'wp_update_post', 'wp_bulk_update_status' ), $seen[1][0] );
		self::assertSame( array( 'wp_update_post', 'wp_bulk_update_status' ), array_column( get_option( AB_MCP_Undo::OPTION ), 'tool' ), 'One point per call once it is through.' );
	}

	public function testARunningUndoIsNotPushedOutByNewPoints(): void {
		add_filter( 'ab_mcp_undo_max_entries', static fn(): int => 2 );
		$running = self::write( array( 'title' => 'V1' ) );
		$waiting = self::write( array( 'title' => 'V2' ) );
		self::assertIsString( AB_MCP_Undo::begin_apply( $running ) );
		$new = self::write( array( 'title' => 'V3' ) );
		self::assertSame( array( $running, $new ), array_column( get_option( AB_MCP_Undo::OPTION ), 'token' ) );
		// One whose request died is a point as any other.
		self::died( $running );
		$last = self::write( array( 'title' => 'V4' ) );
		self::assertSame( array( $new, $last ), array_column( get_option( AB_MCP_Undo::OPTION ), 'token' ) );
		self::assertInstanceOf( \WP_Error::class, AB_MCP_Undo::claim( $waiting ) );
	}

	public function testABuilderFieldThatDoesNotReadIsNotKeptAsMissing(): void {
		require_once __DIR__ . '/../includes/undo/class-undo-builder.php';
		$GLOBALS['wpdb'] = new class() extends \AbTestUndoWpdb {
			public $fails = true;
			public function get_results( $query, $output = null ) {
				$this->last_error = $this->fails ? 'Lost connection (test).' : '';
				return array();
			}
			/** The content does not read once; the question for the row, right after it, does. */
			public function get_var( $query ) {
				$this->last_error = false !== strpos( $query, 'SELECT post_content' ) ? 'Lost connection (test).' : '';
				return '' === $this->last_error ? '5' : null;
			}
		};
		self::assertTrue( \AB_MCP_Undo_Builder::snapshot_of( 5, array( 'post_content' ) )['unread'] );
		$item = \AB_MCP_Undo_Builder::snapshot_of( 5, array( 'meta:_layout' ) );
		self::assertTrue( $item['locs']['meta:_layout']['existed'] );
		$made = \AB_MCP_Undo_Builder::record( 'wp_update_builder_element', 'element', array( $item ) );
		self::assertInstanceOf( \WP_Error::class, $made );
		self::assertInstanceOf( \WP_Error::class, \AB_MCP_Undo_Builder::check_size( 'element', array( $item ) ) );
		self::assertSame( array(), (array) get_option( AB_MCP_Undo::OPTION, array() ) );

		$GLOBALS['wpdb']->fails = false;
		$item                   = \AB_MCP_Undo_Builder::snapshot_of( 5, array( 'meta:_layout' ) );
		self::assertSame( array( 'existed' => false ), $item['locs']['meta:_layout'], 'Asked and not there is missing.' );
		self::assertIsString( \AB_MCP_Undo_Builder::record( 'wp_update_builder_element', 'element', array( $item ) ) );
	}

	public function testTheBulkChangeStopsAtHalfOfWhatPhpAllows(): void {
		ab_test_add_post( 6, array( 'post_title' => 'B', 'post_status' => 'publish' ) );
		$limit = ini_get( 'max_execution_time' );
		try {
			ini_set( 'max_execution_time', '30' );
			$_SERVER['REQUEST_TIME_FLOAT'] = 1000.0;
			AB_MCP_Tools_Search_Bulk::$clock = static fn(): float => 1015.0;
			$res                             = AB_MCP_Tools_Search_Bulk::bulk_update_status( array( 'ids' => array( 5, 6 ), 'status' => 'draft' ) );
		} finally {
			ini_set( 'max_execution_time', (string) $limit );
			AB_MCP_Tools_Search_Bulk::$clock = null;
		}
		self::assertSame( array( array( 5 ), array( 6 ) ), array( $res['ids'], $res['remaining'] ) );
		self::assertSame( array( array( 5, 'publish' ) ), AB_MCP_Undo::claim( (string) $res['undo'] )['data'], 'The point names what was changed, not what was planned.' );
	}

	/* ------------------------------------------- what an undo with force keeps */

	public function testAnUndoWithForceKeepsWhatItOverwrites(): void {
		$token = self::write( array( 'content' => 'Text V1' ) );
		wp_update_post( array( 'ID' => 5, 'post_content' => 'Text V1 and an hour of work' ) );
		$r = self::undo( $token, array( 'force' => true ) );
		self::assertSame( 'Text V0', get_post( 5 )->post_content );
		self::assertSame( array( $r['overwritten_token'] ), array_column( get_option( AB_MCP_Undo::OPTION ), 'token' ) );
		self::assertStringContainsString( 'What this undo overwrote is kept as an undo point of its own: pass overwritten_token to wp_undo to bring the newer version back.', $r['note'] );
		// It knows the state this undo left, so it asks nobody.
		$back = self::undo( $r['overwritten_token'] );
		self::assertSame( array( array(), true ), array( $back['blocked'], $back['consumed'] ) );
		self::assertSame( 'Text V1 and an hour of work', get_post( 5 )->post_content );
		self::assertArrayNotHasKey( 'overwritten_token', $back );
	}

	public function testThePointOfWhatWasOverwrittenRefusesALaterChangeToo(): void {
		$token = self::write( array( 'content' => 'Text V1' ) );
		wp_update_post( array( 'ID' => 5, 'post_content' => 'Text V2' ) );
		$r = self::undo( $token, array( 'force' => true ) );
		wp_update_post( array( 'ID' => 5, 'post_content' => 'Text V3' ) );
		self::assertSame( 'changed_since', self::undo( $r['overwritten_token'] )['blocked'][0]['reason'] );
		self::assertSame( 'Text V3', get_post( 5 )->post_content );
	}

	public function testWhatCannotBeKeptIsNotOverwritten(): void {
		$token = self::write( array( 'content' => 'Text V1' ) );
		wp_update_post( array( 'ID' => 5, 'post_content' => str_repeat( bin2hex( random_bytes( 64 ) ), 60 ) ) );
		$now = get_post( 5 )->post_content;
		add_filter( 'ab_mcp_undo_snapshot_max', static fn(): int => 1024 );
		add_filter( 'ab_mcp_undo_raw_max', static fn(): int => 1024 );
		$no = AB_MCP_Tools_Undo_Core::undo( array( 'token' => $token, 'force' => true ) );
		self::assertInstanceOf( \WP_Error::class, $no );
		self::assertSame( 'ab_mcp_undo_not_kept', $no->get_error_code() );
		self::assertSame( $now, get_post( 5 )->post_content );
		self::assertIsArray( AB_MCP_Undo::claim( $token ), 'The point stays.' );
		$r = self::undo( $token, array( 'force' => true, 'allow_without_undo' => true ) );
		self::assertSame( array( 'Text V0', null, true ), array( get_post( 5 )->post_content, $r['overwritten_token'], $r['consumed'] ) );
		self::assertStringContainsString( 'cannot be brought back', $r['note'] );
	}

	public function testTheNewPointDoesNotPushOutTheUndoThatIsRunning(): void {
		add_filter( 'ab_mcp_undo_max_entries', static fn(): int => 2 );
		$token = self::write( array( 'content' => 'Text V1' ) );
		$other = self::write( array( 'title' => 'V1' ) );
		wp_update_post( array( 'ID' => 5, 'post_content' => 'Text V2' ) );
		$r = self::undo( $token, array( 'force' => true ) );
		self::assertTrue( $r['consumed'] );
		self::assertSame( 'Text V2', AB_MCP_Undo::claim( $r['overwritten_token'] )['data']['fields']['post_content'] );
		self::assertInstanceOf( \WP_Error::class, AB_MCP_Undo::claim( $other ), 'It counts like any other.' );
	}
}
