<?php
/**
 * The button that puts a page deleted on the copy into the trash of the live
 * site where the click left it (AB_MCP_Put_Live_Post::TRASH), and the one that
 * brings it back. Each click of a button goes over HTTP, as in
 * PutLivePostButtonTest; the click and the fetching are of this process.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Code;
use AB_MCP_IT_Sites;
use AB_MCP_Put_Live;
use AB_MCP_Sync_Out;
use AB_MCP_Sync_Pickup;
use AB_MCP_Transfer;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLivePluginSwitchTest.php';
require_once __DIR__ . '/PutLivePostButtonTest.php';
require_once __DIR__ . '/SyncRemoveTest.php';

final class PutLiveTrashButtonTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	private const LIST = '//section[@id="ab-staging-transfer"]';
	private const CARD = '//section[contains(@class,"ab-ready")]';
	private const SAID = '//div[contains(@class,"ab-staging-transfer__outcome")]';

	private const TRASH   = 'Put it in the trash on the live site';
	private const RESTORE = 'Restore it from the trash';
	private const STALE   = 'This page was out of date. Nothing was changed. Open AlphaBridge → Staging again and try again.';

	/** What the list says of a page that stays for its comments, and of one changed here. */
	private const COMMENTS = 'Stays on the live site, because it has comments there. To remove it, put it in the trash on the live site.';
	private const CHANGED  = 'Stays on the live site, because it was changed there after you made the copy. To remove it, put it in the trash on the live site.';

	/** The main file of the stand-in of AlphaBridge Pro on the live site: its two entrances, as SyncRemoveTest has them in this process. */
	private const PRO = 'contact-form-7/wp-contact-form-7.php';

	protected function setUp(): void {
		self::of( 'leave_copy' );
		$this->media_set_up();
		AB_MCP_Transfer::load();
		require_once AB_MCP_DIR . 'includes/sync/class-sync-start.php';
		AB_MCP_IT_Code::start();
		SyncRemoveTestClick::reset();
		SyncRemoveTestEntrance::$asked = array();
		SyncRemoveTestEntrance::$does  = null;
		wp_cache_flush();
	}

	protected function tearDown(): void {
		AB_MCP_Sync_Out::admit( null );
		AB_MCP_Put_Live::admit( null );
		AB_MCP_Sync_Pickup::cancel();
		$loader = AB_MCP_IT_Sites::docroot( 'b' ) . '/wp-content/mu-plugins/' . \AB_MCP_Preview_Protection::LOADER_FILE;
		if ( is_file( $loader ) ) {
			unlink( $loader );
		}
		AB_MCP_IT_Code::clear();
		self::web( 'stand_in', 'a', self::PRO, null );
		self::of( 'leave_copy' );
		$this->media_tear_down();
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		wp_cache_flush();
	}

	private static function of( string $helper, ...$args ) {
		return ( new \ReflectionMethod( PutLiveCopyTest::class, $helper ) )->invoke( null, ...$args );
	}

	private static function web( string $helper, ...$args ) {
		return ( new \ReflectionMethod( PutLivePluginSwitchTest::class, $helper ) )->invoke( null, ...$args );
	}

	private static function out( string $helper, ...$args ) {
		return ( new \ReflectionMethod( SyncRemoveTest::class, $helper ) )->invoke( null, ...$args );
	}

	private static function button( string $helper, ...$args ) {
		return ( new \ReflectionMethod( PutLivePostButtonTest::class, $helper ) )->invoke( null, ...$args );
	}

	/** The live site has Pro's two entrances from now on, with $more before them. */
	private static function with_pro_there( string $more = '' ): void {
		$code = <<<'CODE'
		add_action(
			'admin_init',
			static function () {
				if ( ! class_exists( 'AB_MCP_Transfer' ) ) {
					return;
				}
				AB_MCP_Transfer::load();
				require_once AB_MCP_DIR . 'includes/sync/class-sync-engine.php';
				final class AB_IT_Out {
					public static function takes( $kind, $subtype ) {
						return 'post' === $kind && in_array( $subtype, array( 'post', 'page' ), true );
					}
					public static function take_out( $id ) {
						AB_MCP_Post_Status::trash_post( $id );
					}
				}
				final class AB_IT_Click {
					public static function names( $id ) {
						return null;
					}
					public static function listed( $in ) {
						return is_array( $in ) && ! empty( $in['report']['done'] ) ? array( 'list' => array(), 'groups' => array(), AB_MCP_Put_Live::QUIET => array() ) : null;
					}
					public static function step( $part, $click, $keep ) {
						return 'skip';
					}
					public static function runs( $ids ) {
						return array();
					}
					public static function accept_back( $id ) {
						return array();
					}
				}
				AB_MCP_Sync_Out::admit( 'AB_IT_Out' );
				AB_MCP_Put_Live::admit( 'AB_IT_Click' );
			},
			0
		);
		CODE;
		self::web( 'stand_in', 'a', self::PRO, "<?php\n/**\n * Plugin Name: Contact Form 7\n */\n$more\n$code\n" );
		self::web( 'on', 'a', 'activate_plugin', self::PRO );
	}

	/** A page of A with a comment, deleted on the copy, fetched: its id. */
	private static function one_with_a_comment( string $title = 'Team', array $over = array() ): int {
		$page = self::out( 'on_a', 'page', strtolower( $title ), array( 'post_title' => $title ) + $over );
		self::assertIsInt( wp_insert_comment( array( 'comment_post_ID' => $page, 'comment_content' => 'Danke!', 'comment_approved' => '1' ) ) );
		self::out( 'a_copy' );
		self::out( 'trashed_on_copy', $page );
		self::of( 'fetched' );
		return $page;
	}

	/** How many comments of a page visitors see. */
	private static function comments( int $page ): int {
		return count( get_comments( array( 'post_id' => $page, 'status' => 'approve' ) ) );
	}

	/* --------------------------------------------------------------- cases */

	/**
	 * Prüft: a page with a comment, deleted on the copy, stays on the live
	 * site. The button under it lays it into the trash there with its comment;
	 * the page says so, and the button beside that brings it back: public, at
	 * its address, the comment shown. Then the list says of it what it said
	 * before.
	 * Sonst: the person looks for the page in wp-admin herself.
	 */
	public function testTheButtonPutsThePageInTheTrashAndTheNextOneBringsItBack(): void {
		$page = self::one_with_a_comment();
		self::with_pro_there();
		$shown = self::web( 'page' );
		self::assertStringContainsString( self::COMMENTS, self::web( 'text', $shown, self::LIST ) );
		$was   = self::button( 'row', $page );
		$shown = self::web( 'press', $shown, self::button( 'under', self::COMMENTS ), self::TRASH );
		self::assertSame( array( 'trash', 'team__trashed', 'Wie am Anfang.' ), self::button( 'row', $page ) );
		self::assertSame( array( 0, 1 ), array( self::comments( $page ), (int) get_post( $page )->comment_count ), 'Hidden, not deleted.' );
		self::assertStringContainsString( '“Team” is in the trash of the live site now. Your visitors do not see it any more.', self::web( 'text', $shown, self::SAID ) );
		self::assertStringNotContainsString( self::COMMENTS, self::web( 'text', $shown, self::LIST ) );
		$shown = self::web( 'press', $shown, self::SAID, self::RESTORE );
		self::assertSame( array( 'publish', 'team', 'Wie am Anfang.' ), self::button( 'row', $page ) );
		self::assertSame( $was, self::button( 'row', $page ) );
		self::assertSame( 1, self::comments( $page ) );
		self::assertStringContainsString( '“Team” is back on the live site.', self::web( 'text', $shown, self::SAID ) );
		self::assertStringNotContainsString( 'Click Put this state live again', self::web( 'text', $shown, self::SAID ) );
		self::assertStringContainsString( self::COMMENTS, self::web( 'text', $shown, self::LIST ) );
		self::assertSame( 1, self::button( 'stands', $shown, self::TRASH ) );
	}

	/**
	 * Prüft: nothing goes into the trash without the right to delete this very
	 * page, with a nonce that is none, that of another page or of another
	 * button, or with the number of a page the page does not name.
	 * Sonst: a form with another number takes any page away from the visitors.
	 */
	public function testOnlyThePageNamedAndOnlyWithTheRightGoesIntoTheTrash(): void {
		$other = self::out( 'on_a', 'page', 'andere' );
		$page  = self::one_with_a_comment();
		self::with_pro_there();
		$admin = (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
		$less  = self::button( 'admin_without', 'delete_others_pages' );
		self::web( 'page' );
		self::assertNull( self::button( 'sends', 'trash', $page, 'falsch' ) );
		self::assertNull( self::button( 'sends', 'trash', $page, self::web( 'nonce', $admin, "ab_mcp_put_live_post_trash_$other" ) ) );
		self::assertNull( self::button( 'sends', 'trash', $page, self::web( 'nonce', $admin, "ab_mcp_put_live_post_restore_$page" ) ) );
		self::assertNull( self::button( 'sends', 'trash', $page, null, $less ) );
		self::assertStringContainsString( self::STALE, self::button( 'sends', 'trash', $other ) );
		self::assertStringContainsString( self::STALE, self::button( 'sends', 'restore', $page ) );
		self::assertSame( array( 'publish', 'publish' ), array( self::button( 'row', $page )[0], self::button( 'row', $other )[0] ) );

		self::assertTrue( AB_MCP_Sync_Out::admit( SyncRemoveTestEntrance::class ) );
		self::out( 'with_the_click' );
		$html = static fn(): string => \AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() );
		self::assertStringContainsString( self::TRASH, $html() );
		$less = static fn( $caps ) => array_diff_key( (array) $caps, array( 'delete_others_pages' => 1, 'delete_published_pages' => 1 ) );
		add_filter( 'user_has_cap', $less );
		$shown = $html();
		remove_filter( 'user_has_cap', $less );
		self::assertStringContainsString( 'Stays on the live site. To remove it, put it in the trash there yourself.', $shown );
		self::assertStringNotContainsString( self::TRASH, $shown );
	}

	/**
	 * Prüft: since the button was shown the page became the home page, the
	 * posts page, or got a page under it. Its button does nothing, and the
	 * list says that reason now, without the button.
	 * Sonst: the live site loses its home page, or another page its address.
	 */
	#[TestWith( array( 'page_on_front', 'because it is the home page there.' ) )]
	#[TestWith( array( 'page_for_posts', 'because it is the posts page there.' ) )]
	#[TestWith( array( 'under', 'because it has pages under it there.' ) )]
	public function testAPageWithAPlaceByNowStaysAndTheListSaysWhy( string $place, string $why ): void {
		$page = self::one_with_a_comment();
		self::with_pro_there();
		$shown = self::web( 'page' );
		self::assertSame( 1, self::button( 'stands', $shown, self::TRASH ) );
		if ( 'under' === $place ) {
			self::out( 'on_a', 'page', 'unterseite', array( 'post_parent' => $page ) );
		} else {
			update_option( 'show_on_front', 'page' );
			update_option( $place, $page );
		}
		$shown = self::web( 'press', $shown, self::button( 'under', self::COMMENTS ), self::TRASH );
		$text  = self::web( 'text', $shown, self::LIST );
		self::assertSame( 'publish', self::button( 'row', $page )[0] );
		self::assertSame( 'under' === $place ? 0 : $page, (int) get_option( $place, 0 ) );
		self::assertStringContainsString( self::STALE, $text );
		self::assertStringContainsString( $why, $text );
		self::assertStringNotContainsString( self::COMMENTS, $text );
		self::assertSame( 0, self::button( 'stands', $shown, self::TRASH ) );
	}

	/**
	 * Prüft: the live site keeps no trash any more. There is no button, and
	 * that of an old tab deletes nothing.
	 * Sonst: WordPress deletes the page and its comments for good.
	 */
	public function testWithoutATrashNothingIsDeleted(): void {
		$page = self::one_with_a_comment();
		self::with_pro_there();
		$old = self::web( 'page' );
		self::with_pro_there( "define( 'EMPTY_TRASH_DAYS', 0 );" );
		$shown = self::web( 'press', $old, self::button( 'under', self::COMMENTS ), self::TRASH );
		self::assertStringContainsString( self::STALE, self::web( 'text', $shown, self::LIST ) );
		self::assertStringContainsString( 'because the live site has no trash and WordPress would delete it for good.', self::web( 'text', $shown, self::LIST ) );
		self::assertSame( 0, self::button( 'stands', $shown, self::TRASH ) );
		self::assertSame( array( 'publish', 'team', 'Wie am Anfang.' ), self::button( 'row', $page ) );
		self::assertSame( 1, self::comments( $page ) );
	}

	/**
	 * Prüft: while a click goes on the button does nothing and says so. Once it
	 * is over the page goes into the trash; fetched anew and clicked again, the
	 * list does not name it, and the click neither makes it anew nor brings it
	 * back.
	 */
	public function testNothingDuringAClickAndTheNextOneLeavesThePageInTheTrash(): void {
		self::out( 'on_a', 'page', 'eins' );
		$page = self::one_with_a_comment();
		self::with_pro_there();
		self::assertTrue( AB_MCP_Sync_Out::admit( SyncRemoveTestEntrance::class ) );
		self::out( 'with_the_click' );
		self::out( 'trashed_on_copy', self::out( 'live_page', 'eins' ) );
		self::of( 'asked' );
		$click = self::of( 'click' );
		self::assertSame( 'confirm', $click['phase'] );
		( new \ReflectionMethod( PutLiveTest::class, 'keep_click' ) )->invoke( null, array( 'phase' => 'take' ) );
		self::assertStringContainsString( 'Nothing was written here:', self::button( 'sends', 'trash', $page ) );
		self::assertSame( 'publish', self::button( 'row', $page )[0] );
		( new \ReflectionMethod( PutLiveTest::class, 'keep_click' ) )->invoke( null, array( 'phase' => 'confirm' ) );
		self::of( 'yes' );
		self::web( 'press', self::web( 'page' ), self::button( 'under', self::COMMENTS ), self::TRASH );
		$was = self::pages();
		self::assertSame( array( 'trash', 'trash' ), array_values( array_intersect_key( $was, array( $page => 1, self::out( 'live_page', 'eins__trashed' ) => 1 ) ) ) );
		self::of( 'first_click' );
		self::assertSame( $was, self::pages() );
		$text = self::web( 'text', self::web( 'page' ), self::LIST );
		self::assertStringNotContainsString( 'Team', self::web( 'text', self::web( 'page' ), self::CARD ) );
		self::assertStringNotContainsString( 'Stays on the live site', $text );
	}

	/** The pages of A, in the trash or not: their statuses by number. */
	private static function pages(): array {
		wp_cache_flush();
		$rows = $GLOBALS['wpdb']->get_results( "SELECT ID, post_status FROM {$GLOBALS['wpdb']->posts} WHERE post_type = 'page' ORDER BY ID", ARRAY_A );
		return array_column( $rows, 'post_status', 'ID' );
	}

	/** A page and a post deleted on the copy, both changed on the live site after «Yes», so that the click left them: their ids. */
	private static function two_that_stayed(): array {
		$ids = array( self::out( 'on_a', 'page', 'preise', array( 'post_title' => 'Preise' ) ), self::out( 'on_a', 'post', 'aktion', array( 'post_title' => 'Aktion' ) ) );
		self::out( 'on_a', 'page', 'geht' );
		self::out( 'a_copy' );
		self::assertTrue( AB_MCP_Sync_Out::admit( SyncRemoveTestEntrance::class ) );
		self::out( 'with_the_click' );
		self::out( 'trashed_on_copy', self::out( 'live_page', 'geht' ), ...$ids );
		foreach ( $ids as $id ) {
			self::out( 'saved_at', 'b', $id, time() - 100 );
		}
		self::of( 'asked' );
		SyncRemoveTestClick::$first = static function () use ( $ids ): void {
			foreach ( $ids as $id ) {
				wp_update_post( array( 'ID' => $id, 'post_content' => 'Auf der Live-Site geändert.' ) );
			}
		};
		self::of( 'yes' );
		return $ids;
	}

	/**
	 * Prüft: the line of the click names a page whatever became of it since.
	 * Where the live site keeps no trash any more, or the page is the home
	 * page by now or has a page under it, the line has no button for it, and
	 * that of an old tab does nothing.
	 * Sonst: WordPress deletes the page for good, or the home page is gone.
	 */
	public function testTheLineOfTheClickHasNoButtonForWhatCannotGo(): void {
		list( $page, $post ) = self::two_that_stayed();
		$stays = static function ( int $buttons ) use ( $page ): void {
			$text = self::web( 'text', self::web( 'page' ), self::CARD );
			self::assertStringContainsString( 'Stay on the live site: Preise and Aktion.', $text );
			self::assertSame( $buttons, substr_count( $text, self::TRASH ) );
			self::assertStringContainsString( self::STALE, self::button( 'sends', 'trash', $page ) );
			self::assertSame( 'publish', self::button( 'row', $page )[0] ?? null );
		};
		self::with_pro_there( "define( 'EMPTY_TRASH_DAYS', 0 );" );
		$stays( 0 );
		self::with_pro_there();
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page );
		$stays( 1 );
		self::assertSame( $page, (int) get_option( 'page_on_front' ) );
		update_option( 'show_on_front', 'posts' );
		update_option( 'page_on_front', 0 );
		self::out( 'on_a', 'page', 'unterseite', array( 'post_parent' => $page ) );
		$stays( 1 );
		self::assertSame( 'publish', self::button( 'row', $post )[0] );
	}

	/**
	 * Prüft: a page and a post deleted on the copy were changed on the live
	 * site after «Yes». The card names both, each with its button; once one is
	 * in the trash it names the other alone, and once that is back both again.
	 * Sonst: the card says that it stays while it is in the trash.
	 */
	public function testTheLineOfTheClickHasAButtonForEachThatStayed(): void {
		$ids = self::two_that_stayed();
		self::with_pro_there();
		$both  = 'Stay on the live site: Preise and Aktion. They were changed there after you confirmed.';
		$shown = self::web( 'page' );
		$text  = self::web( 'text', $shown, self::CARD );
		self::assertStringContainsString( $both, $text );
		self::assertSame( 2, substr_count( $text, self::TRASH ) );
		$shown = self::web( 'press', $shown, self::CARD . '//li[starts-with(normalize-space(.),"Preise")]', self::TRASH );
		self::assertSame( array( 'trash', 'publish' ), array( self::button( 'row', $ids[0] )[0], self::button( 'row', $ids[1] )[0] ) );
		$text = self::web( 'text', $shown, self::CARD );
		self::assertStringContainsString( 'Stays on the live site: Aktion. It was changed there after you confirmed.', $text );
		self::assertSame( 1, substr_count( $text, self::TRASH ) );
		$shown = self::web( 'press', $shown, self::SAID, self::RESTORE );
		self::assertSame( 'publish', self::button( 'row', $ids[0] )[0] );
		self::assertStringContainsString( $both, self::web( 'text', $shown, self::CARD ) );
		self::assertStringContainsString( self::CHANGED, self::web( 'text', $shown, self::LIST ) );
	}

	/**
	 * Prüft: the database refuses to save the page. It stays public at its
	 * address, the answer says so with the cause folded, and the button stands;
	 * the next try works. The answer of a page no visitor saw says nothing of
	 * visitors.
	 * Sonst: the page stays public at the address of the trash.
	 */
	public function testWhatDidNotGoIntoTheTrashSaysSoAndTheButtonStays(): void {
		$page = self::one_with_a_comment();
		self::with_pro_there( "add_filter( 'query', static fn( \$q ) => 1 === preg_match( '/^UPDATE `?\\w*posts`? SET .*`post_status` = .trash/s', (string) \$q ) ? 'UPDATE ab_it_no_table SET a = 1' : \$q );" );
		$shown = self::web( 'press', self::web( 'page' ), self::button( 'under', self::COMMENTS ), self::TRASH );
		self::assertStringContainsString( '“Team” could not be put in the trash. It is still on the live site. Try again, or put it in the trash there yourself.', self::web( 'text', $shown, self::SAID ) );
		self::assertStringContainsString( 'ab_it_no_table', self::web( 'text', $shown, self::SAID . '//details' ) );
		self::assertStringNotContainsString( self::RESTORE, self::web( 'text', $shown, self::LIST ) );
		self::assertSame( array( 'publish', 'team', 'Wie am Anfang.' ), self::button( 'row', $page ) );
		self::assertSame( 1, self::comments( $page ) );
		self::assertSame( array(), AB_MCP_Sync_Out::notes( $page ) );
		self::with_pro_there();
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_status' => 'private' ), array( 'ID' => $page ) );
		wp_cache_flush();
		$text = self::web( 'text', self::web( 'press', $shown, self::button( 'under', self::COMMENTS ), self::TRASH ), self::SAID );
		self::assertSame( 'trash', self::button( 'row', $page )[0] );
		self::assertStringContainsString( '“Team” is in the trash of the live site now.', $text );
		self::assertStringNotContainsString( 'visitors', $text );
	}

	/**
	 * Prüft: a page that names a template of another theme keeps that name as the
	 * button lays it into the trash, and as the other one brings it back.
	 * Sonst: WordPress stores default, and the page has lost its layout once
	 * its theme is active again.
	 */
	public function testTheTemplateOfAnotherThemeIsKeptBothWays(): void {
		$page = self::one_with_a_comment( 'Team', array( 'meta_input' => array( '_wp_page_template' => 'templates/breit.php' ) ) );
		$is   = static function () use ( $page ): array {
			wp_cache_flush();
			return array( self::button( 'row', $page )[0], get_post_meta( $page, '_wp_page_template' ) );
		};
		self::assertSame( array( 'publish', array( 'templates/breit.php' ) ), $is() );
		self::with_pro_there();
		$shown = self::web( 'press', self::web( 'page' ), self::button( 'under', self::COMMENTS ), self::TRASH );
		self::assertSame( array( 'trash', array( 'templates/breit.php' ) ), $is() );
		self::web( 'press', $shown, self::SAID, self::RESTORE );
		self::assertSame( array( 'publish', array( 'templates/breit.php' ) ), $is() );
	}

	/**
	 * Prüft: a page the button laid into the trash cannot be brought back, as
	 * the database refuses it. The answer asks to try again, and the button for
	 * that stands beside it; once the database saves again, it works.
	 * Sonst: «Try again», and nothing on the page to try it with.
	 */
	public function testWhatCouldNotBeBroughtBackKeepsItsButton(): void {
		$page = self::one_with_a_comment();
		self::with_pro_there();
		$shown = self::web( 'press', self::web( 'page' ), self::button( 'under', self::COMMENTS ), self::TRASH );
		self::with_pro_there( "add_filter( 'query', static fn( \$q ) => 1 === preg_match( '/^UPDATE `?\\w*posts`? SET .*`post_status` = /s', (string) \$q ) ? 'UPDATE ab_it_no_table SET a = 1' : \$q );" );
		$shown = self::web( 'press', $shown, self::SAID, self::RESTORE );
		self::assertStringContainsString( '“Team” could not be restored. It is still in the trash of the live site. Try again', self::web( 'text', $shown, self::SAID ) );
		self::assertSame( 'trash', self::button( 'row', $page )[0] );
		self::with_pro_there();
		self::web( 'press', $shown, self::SAID, self::RESTORE );
		self::assertSame( array( 'publish', 'team', 'Wie am Anfang.' ), self::button( 'row', $page ) );
		self::assertSame( 1, self::comments( $page ) );
	}

	/**
	 * Prüft: the question «Put this state live?» says why the page stays, as
	 * the list does; the button is in the list alone. After it «Yes» puts
	 * nothing live, as the question named the page as one that stays; the next
	 * click puts the rest live, and the page stays in the trash.
	 * Sonst: it stands beside «Yes, put live».
	 */
	public function testTheQuestionHasNoSuchButtonAndIsAskedAnewAfterIt(): void {
		self::out( 'on_a', 'page', 'eins' );
		$page = self::one_with_a_comment();
		self::with_pro_there();
		self::assertTrue( AB_MCP_Sync_Out::admit( SyncRemoveTestEntrance::class ) );
		self::out( 'with_the_click' );
		self::out( 'trashed_on_copy', self::out( 'live_page', 'eins' ) );
		self::of( 'asked' );
		$view = AB_MCP_Transfer::view();
		$card = \AB_MCP_Transfer_View::put_html( $view );
		self::assertStringContainsString( self::COMMENTS, $card );
		self::assertStringNotContainsString( self::TRASH, $card );
		self::assertStringContainsString( self::TRASH, \AB_MCP_Transfer_View::html( $view ) );
		self::web( 'press', self::web( 'page' ), self::button( 'under', self::COMMENTS ), self::TRASH );
		self::assertSame( 'trash', self::button( 'row', $page )[0] );
		self::assertSame( 'confirm', self::of( 'click' )['phase'] );
		self::assertSame( 'Putting live did not work: the copy or the live site changed in the meantime. Nothing was put live. Click Put this state live again.', self::of( 'yes' ) );
		self::assertSame( 'publish', self::out( 'status_of', self::out( 'live_page', 'eins' ) ) );
		self::of( 'asked' );
		self::assertSame( 'Live. Your visitors see it now.', self::of( 'yes' ) );
		self::assertSame( 'trash', self::button( 'row', $page )[0] );
		self::assertSame( 'trash', self::out( 'status_of', self::out( 'live_page', 'eins__trashed' ) ) );
	}
}
