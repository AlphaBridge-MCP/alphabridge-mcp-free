<?php
/**
 * The buttons beside a page «Takeover» names (AB_MCP_Put_Live_Post): out of
 * the trash of the live site, with the status, the address and the comments it
 * had; and a draft a click left there, shown and published. Each click goes
 * over HTTP, as in PutLivePluginSwitchTest.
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
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Schema;
use AB_MCP_Transfer;
use DOMXPath;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLivePluginSwitchTest.php';
require_once __DIR__ . '/SyncRemoveTest.php';

final class PutLivePostButtonTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	private const LIST = '//section[@id="ab-staging-transfer"]';
	private const CARD = '//section[contains(@class,"ab-ready")]';

	private const RESTORE = 'Restore it from the trash';
	private const PUBLISH = 'Publish the draft';
	private const STALE   = 'This page was out of date. Nothing was changed. Open AlphaBridge → Staging again and try again.';

	/** What the list says of a page deleted on the live site and changed on the copy. */
	private const GONE = 'This was deleted on the live site, so the click does not bring it back.';

	/** What it says of a new page of which a click left a draft on the live site. */
	private const DRAFT = 'This did not go live completely: on the live site it is a draft your visitors do not see.';

	/** The main file of a stand-in of a plugin a case needs on the live site. */
	private const STAND_IN = 'contact-form-7/wp-contact-form-7.php';

	/** @var array[] The filters of a case, taken away after it. */
	private $hooks = array();

	protected function setUp(): void {
		self::of( 'leave_copy' );
		$this->media_set_up();
		AB_MCP_Transfer::load();
		require_once AB_MCP_DIR . 'includes/sync/class-sync-start.php';
		AB_MCP_IT_Code::start();
		wp_cache_flush();
	}

	protected function tearDown(): void {
		foreach ( $this->hooks as $hook ) {
			remove_filter( ...$hook );
		}
		$this->hooks = array();
		AB_MCP_Sync_Out::admit( null );
		AB_MCP_Put_Live::admit( null );
		AB_MCP_Sync_Pickup::cancel();
		$loader = AB_MCP_IT_Sites::docroot( 'b' ) . '/wp-content/mu-plugins/' . \AB_MCP_Preview_Protection::LOADER_FILE;
		if ( is_file( $loader ) ) {
			unlink( $loader );
		}
		AB_MCP_IT_Code::clear();
		self::web( 'stand_in', 'a', self::STAND_IN, null );
		self::of( 'leave_copy' );
		$this->media_tear_down();
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		wp_cache_flush();
	}

	private static function of( string $helper, ...$args ) {
		return ( new \ReflectionMethod( PutLiveCopyTest::class, $helper ) )->invoke( null, ...$args );
	}

	/** A helper of PutLivePluginSwitchTest: page(), press(), asks(), text(). */
	private static function web( string $helper, ...$args ) {
		return ( new \ReflectionMethod( PutLivePluginSwitchTest::class, $helper ) )->invoke( null, ...$args );
	}

	private static function out( string $helper, ...$args ) {
		return ( new \ReflectionMethod( SyncRemoveTest::class, $helper ) )->invoke( null, ...$args );
	}

	/** The row of a page of A now: status, slug, contents. */
	private static function row( int $id ): array {
		wp_cache_flush();
		$post = get_post( $id );
		return null === $post ? array() : array( $post->post_status, $post->post_name, $post->post_content );
	}

	/** How often a button stands in «Takeover». */
	private static function stands( DOMXPath $page, string $button ): int {
		return $page->query( self::LIST . '//button[normalize-space(.)="' . $button . '"]' )->length;
	}

	/** The element right under the first sentence with these words. */
	private static function under( string $sentence ): string {
		return '(' . self::LIST . '//p[contains(normalize-space(.),"' . $sentence . '")])[1]/following-sibling::*[1]';
	}

	/** What the form of a button sends for a post, with a nonce of the person for it, and what the page it leads to says; null where the click is refused. */
	private static function sends( string $what, int $id, ?string $nonce = null, int $user = 0 ): ?string {
		$user = $user > 0 ? $user : (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
		self::web( 'asks', '/wp-admin/', null, $user );
		$nonce                   = $nonce ?? self::web( 'nonce', $user, "ab_mcp_put_live_post_{$what}_$id" );
		list( $status, $to ) = self::web( 'asks', '/wp-admin/admin-post.php', array( 'action' => 'ab_mcp_put_live_post', 'post' => (string) $id, 'do' => $what, '_wpnonce' => $nonce ), $user );
		if ( 302 !== $status ) {
			self::assertSame( 403, $status );
			return null;
		}
		return self::web( 'text', self::web( 'page', substr( strtok( $to, '#' ), strlen( AB_MCP_IT_Sites::url( 'a' ) ) ) ), self::LIST );
	}

	/**
	 * A click took this page of A out, the server ended that request, and the
	 * page came into the trash more than a minute later, so «Undo» left it
	 * there: the runs are those of a click and its «Undo», their steps then
	 * noted as such a request leaves them (AB_MCP_Sync_Out::not_back()).
	 */
	private static function left_in_the_trash( int $page ): void {
		self::assertTrue( AB_MCP_Sync_Out::admit( SyncRemoveTestEntrance::class ) );
		SyncRemoveTestClick::reset();
		self::out( 'a_copy' );
		self::out( 'with_the_click' );
		self::out( 'trashed_on_copy', $page );
		self::of( 'first_click' );
		self::assertSame( 'trash', self::row( $page )[0] );
		$run = (int) array_key_first( self::of( 'click' )['pro']['runs'] );
		self::of( 'undone' );
		self::assertSame( 'publish', self::row( $page )[0] );
		self::assertIsInt( wp_insert_comment( array( 'comment_post_ID' => $page, 'comment_content' => 'Danke!', 'comment_approved' => '1' ) ) );
		self::assertInstanceOf( \WP_Post::class, wp_trash_post( $page ) );
		$back = (int) AB_MCP_Sync_Run::reverts_of( $run )[0]['run_id'];
		foreach ( array( $run => 'write', $back => 'revert' ) as $of => $op ) {
			foreach ( AB_MCP_Sync_Run::steps( $of ) as $step ) {
				if ( $op === $step['op'] ) {
					$GLOBALS['wpdb']->update( AB_MCP_Sync_Schema::table( 'steps' ), array( 'state' => 'unclear', 'result' => wp_json_encode( array( 'click' => 1 ) + (array) $step['result'] ) ), array( 'run_id' => $of, 'seq' => $step['seq'] ) );
				}
			}
		}
		AB_MCP_Sync_Out::admit( null );
		AB_MCP_Put_Live::admit( null );
		wp_cache_flush();
	}

	/** Two pages changed on the copy, the first deleted on the live site, fetched: their ids. */
	private static function one_deleted_here(): array {
		$ids = array( self::of( 'page_a', 'weg' ), self::of( 'page_a', 'eins' ) );
		self::of( 'a_copy' );
		self::of( 'edited', array_fill_keys( $ids, 'Neu von der Kopie.' ) );
		self::assertInstanceOf( \WP_Post::class, wp_trash_post( $ids[0] ) );
		self::of( 'fetched' );
		return $ids;
	}

	/** «Put this state live» as a button of the page sends it, by this process, then «Yes»: the answer. */
	private static function put_live_from( DOMXPath $page, string $under ): string {
		$sent = self::web( 'fields', $page, $under, 'Put this state live' );
		self::assertIsString( AB_MCP_Put_Live::step( (string) ( $sent['do'] ?? '' ), (string) ( $sent['state'] ?? '' ), true, new PutLiveCopyFetcher() ) );
		self::of( 'asked' );
		return self::of( 'yes' );
	}

	/** From now on the database of A refuses to make a post public, until STAND_IN is off. */
	private static function database_refuses(): void {
		self::web( 'stand_in', 'a', self::STAND_IN, "<?php\n/**\n * Plugin Name: Contact Form 7\n */\nadd_filter( 'query', static fn( \$q ) => 1 === preg_match( '/^UPDATE `?\\w*posts`? SET .*`post_status` = .publish/s', (string) \$q ) ? 'UPDATE ab_it_no_table SET a = 1' : \$q );\n" );
		self::web( 'on', 'a', 'activate_plugin', self::STAND_IN );
	}

	/** An administrator of A without one right. */
	private static function admin_without( string $right ): int {
		$id = wp_insert_user( array( 'user_login' => 'ohne-recht', 'user_pass' => wp_generate_password(), 'role' => 'administrator' ) );
		self::assertIsInt( $id );
		get_userdata( $id )->add_cap( $right, false );
		return $id;
	}

	/** A copy with two new pages, of which the click left the first as a draft here, as a plugin of the live site changed another field of it: its number here. */
	private function draft_left(): int {
		self::of( 'page_a', 'eins' );
		self::of( 'a_copy' );
		self::b(
			array(
				array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu1', 'Von der Kopie.', array( 'meta_input' => array( 'farbe' => 'rot', 'form' => 'rund' ) ) ), 'as' => 'eins' ),
				array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu2', 'Von der Kopie.' ), 'as' => 'zwei' ),
			)
		);
		$other = static function ( $mid, $id, $key ): void {
			if ( 'farbe' === $key && 'Neu1' === get_post( $id )->post_title ) {
				update_post_meta( $id, 'form', 'eckig' );
			}
		};
		add_filter( 'added_post_meta', $other, 10, 3 );
		$this->hooks[] = array( 'added_post_meta', $other, 10 );
		self::of( 'first_click' );
		$id = (int) ( new \ReflectionMethod( PutLiveTest::class, 'post_a' ) )->invoke( null, 'neu1' );
		self::assertSame( 'draft', self::row( $id )[0] );
		return $id;
	}

	/** The pages of A with the title of the draft, in the trash or not: their statuses by number. */
	private static function named_neu1(): array {
		wp_cache_flush();
		$rows = $GLOBALS['wpdb']->get_results( "SELECT ID, post_status FROM {$GLOBALS['wpdb']->posts} WHERE post_type = 'page' AND post_title = 'Neu1'", ARRAY_A );
		return array_column( $rows, 'post_status', 'ID' );
	}

	/* --------------------------------------------------------------- cases */

	/**
	 * Prüft: «Undo» did not bring a page back, it lies in the trash of the live
	 * site. The button under that sentence brings it back: public as before,
	 * at its address, its comment shown again; the page says so, and the
	 * sentence is gone.
	 * Sonst: the person looks for it in the trash herself, where WordPress
	 * gives it back as a draft.
	 */
	public function testAPageUndoLeftInTheTrashComesBackAsItWas(): void {
		$page = self::of( 'page_a', 'team' );
		self::left_in_the_trash( $page );
		$said  = 'Undo did not bring this back: page “Team”. It is in the trash of the live site now.';
		$shown = self::web( 'page' );
		self::assertStringContainsString( $said, self::web( 'text', $shown, self::LIST ) );
		self::assertSame( 'team__trashed', self::row( $page )[1] );
		self::assertCount( 0, get_comments( array( 'post_id' => $page, 'status' => 'approve' ) ) );
		$text = self::web( 'text', self::web( 'press', $shown, self::under( $said ), self::RESTORE ), self::LIST );
		self::assertSame( array( 'publish', 'team', 'Wie am Anfang.' ), self::row( $page ) );
		self::assertCount( 1, get_comments( array( 'post_id' => $page, 'status' => 'approve' ) ) );
		self::assertStringContainsString( '“Team” is back on the live site.', $text );
		self::assertStringNotContainsString( 'Click Put this state live again', $text );
		self::assertStringNotContainsString( $said, $text );
	}

	/**
	 * Prüft: a page deleted on the live site and changed on the copy. The
	 * button beside it brings it back as it was; then the list says so in place
	 * of the old reason, and «Put this state live» under that takes the change
	 * of the copy.
	 * Sonst: the person restores it elsewhere, and the list says that it is
	 * deleted all the same.
	 */
	public function testAPageDeletedHereComesBackAndTheNextClickTakesItsChange(): void {
		list( $page ) = self::one_deleted_here();
		$shown = self::web( 'page' );
		self::assertSame( 1, self::stands( $shown, self::RESTORE ) );
		$shown = self::web( 'press', $shown, self::under( self::GONE ), self::RESTORE );
		self::assertSame( array( 'publish', 'weg', 'Wie am Anfang.' ), self::row( $page ) );
		$back = '“Weg” is back on the live site. Click Put this state live again.';
		foreach ( array( $shown, self::web( 'page' ) ) as $at => $now ) {
			$text = self::web( 'text', $now, self::LIST );
			self::assertSame( 2 - $at, substr_count( $text, $back ), $text );
			self::assertStringNotContainsString( self::GONE, $text );
			self::assertSame( 0, self::stands( $now, self::RESTORE ) );
		}
		self::assertStringStartsWith( 'Live. Your visitors see it now.', self::put_live_from( $shown, self::under( $back ) ) );
		self::assertSame( array( 'publish', 'weg', 'Neu von der Kopie.' ), self::row( $page ) );
	}

	/**
	 * Prüft: the same for a page changed on both sites that a person deleted
	 * here after the comparison: its row has the button, and the next click
	 * takes the version of the copy.
	 */
	public function testARowOnBothSitesInTheTrashHereHasTheButton(): void {
		$page = self::of( 'page_a', 'beide' );
		self::of( 'a_copy' );
		self::of( 'edited', array( $page => 'Neu von der Kopie.' ) );
		self::assertSame( $page, wp_update_post( array( 'ID' => $page, 'post_content' => 'Neu auf Live.' ) ) );
		self::of( 'fetched' );
		self::assertInstanceOf( \WP_Post::class, wp_trash_post( $page ) );
		$shown = self::web( 'press', self::web( 'page' ), self::under( 'This is in the trash or deleted on one of the two sites' ), self::RESTORE );
		self::assertSame( array( 'publish', 'beide', 'Neu auf Live.' ), self::row( $page ) );
		self::assertStringNotContainsString( 'This is in the trash or deleted', self::web( 'text', $shown, self::LIST ) );
		self::put_live_from( $shown, self::under( '“Beide” is back on the live site. Click Put this state live again.' ) );
		self::assertSame( 'Neu von der Kopie.', self::row( $page )[2] );
	}

	/**
	 * Prüft: nothing happens without the right to delete this very page, with a
	 * nonce that is none or that of another page, with the number of another
	 * page in the trash the page does not name, or with one of the page for the
	 * other button.
	 * Sonst: a form with another number brings back whatever somebody deleted.
	 */
	public function testOnlyThePageNamedAndOnlyWithTheRightIsRestored(): void {
		$other        = self::of( 'page_a', 'privat' );
		list( $page ) = self::one_deleted_here();
		self::assertInstanceOf( \WP_Post::class, wp_trash_post( $other ) );
		$was   = array( self::row( $page ), self::row( $other ) );
		$admin = (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
		self::web( 'page' );
		self::assertNull( self::sends( 'restore', $page, 'falsch' ) );
		self::assertNull( self::sends( 'restore', $page, self::web( 'nonce', $admin, "ab_mcp_put_live_post_restore_$other" ) ) );
		self::assertNull( self::sends( 'restore', $page, self::web( 'nonce', $admin, "ab_mcp_put_live_post_publish_$page" ) ) );
		self::assertStringContainsString( self::STALE, self::sends( 'restore', $other ) );
		self::assertStringContainsString( self::STALE, self::sends( 'publish', $page ) );
		self::assertNull( self::sends( 'restore', $page, null, self::admin_without( 'delete_others_pages' ) ) );
		self::assertSame( $was, array( self::row( $page ), self::row( $other ) ) );
		self::assertSame( array( 'trash', 'trash' ), array_column( $was, 0 ) );
	}

	/**
	 * Prüft: whoever may not delete this page sees the sentence without the
	 * button.
	 */
	public function testWithoutTheRightThereIsNoButton(): void {
		$page = self::of( 'page_a', 'team' );
		self::of( 'a_copy' );
		self::of( 'edited', array( $page => 'Neu von der Kopie.' ) );
		self::assertInstanceOf( \WP_Post::class, wp_trash_post( $page ) );
		self::of( 'fetched' );
		$html = static fn(): string => \AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() );
		self::assertStringContainsString( self::RESTORE, $html() );
		$less = static fn( $caps ) => array_diff_key( (array) $caps, array( 'delete_pages' => 1, 'delete_others_pages' => 1, 'delete_published_pages' => 1 ) );
		add_filter( 'user_has_cap', $less );
		$this->hooks[] = array( 'user_has_cap', $less );
		self::assertStringContainsString( self::GONE, $html() );
		self::assertStringNotContainsString( self::RESTORE, $html() );
	}

	/**
	 * Prüft: a page planned for a time that has passed by now, and one whose
	 * trash notes say two states, come back as a draft.
	 * Sonst: WordPress publishes the first at once, and the second may show
	 * visitors what was a draft last.
	 */
	#[TestWith( array( 'geplant' ) )]
	#[TestWith( array( 'zwei' ) )]
	public function testWhatNobodyMadePublicComesBackAsADraft( string $was ): void {
		list( $page ) = self::one_deleted_here();
		if ( 'geplant' === $was ) {
			update_post_meta( $page, '_wp_trash_meta_status', 'future' );
		} else {
			add_post_meta( $page, '_wp_trash_meta_status', 'draft' );
		}
		self::web( 'press', self::web( 'page' ), self::under( self::GONE ), self::RESTORE );
		self::assertSame( array( 'draft', 'weg', 'Wie am Anfang.' ), self::row( $page ) );
	}

	/**
	 * Prüft: whoever may not store a frame has no button beside a page that
	 * holds one, only its sentence.
	 * Sonst: WordPress takes the frame out as the button saves the page.
	 */
	public function testAButtonNeverTakesSomethingOutOfThePage(): void {
		list( $page ) = self::one_deleted_here();
		$html         = static fn(): string => \AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() );
		$less         = static fn( $caps ) => array_diff_key( (array) $caps, array( 'unfiltered_html' => 1 ) );
		add_filter( 'user_has_cap', $less );
		$this->hooks[] = array( 'user_has_cap', $less );
		self::assertStringContainsString( self::RESTORE, $html(), 'Nothing in it that may not be stored.' );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_content' => 'Karte: <iframe src="https://example.com/karte"></iframe>' ), array( 'ID' => $page ) );
		wp_cache_flush();
		self::assertStringContainsString( self::GONE, $html() );
		self::assertStringNotContainsString( self::RESTORE, $html() );
	}

	/**
	 * Prüft: another page has the old address by now: the page comes back all
	 * the same, and the answer names its new address.
	 */
	public function testWhereTheOldAddressIsInUseTheNewOneIsNamed(): void {
		update_option( 'permalink_structure', '/%postname%/' );
		$GLOBALS['wp_rewrite']->init();
		list( $page ) = self::one_deleted_here();
		self::of( 'page_a', 'weg', 'Eine andere.' );
		$text = self::web( 'text', self::web( 'press', self::web( 'page' ), self::under( self::GONE ), self::RESTORE ), self::LIST );
		self::assertSame( array( 'publish', 'weg-2', 'Wie am Anfang.' ), self::row( $page ) );
		self::assertStringContainsString( '“Weg” is back on the live site. Click Put this state live again. Its address is now ' . AB_MCP_IT_Sites::url( 'a', '/weg-2/' ) . ', because the old one is in use.', $text );
	}

	/**
	 * Prüft: once the page is back or deleted for good there is no button, and
	 * that of an old tab says that the page was out of date.
	 */
	public function testAnOldTabFindsNothingToRestore(): void {
		list( $page ) = self::one_deleted_here();
		self::assertSame( 1, self::stands( self::web( 'page' ), self::RESTORE ) );
		\AB_MCP_Post_Status::untrash_as( $page, 'private' );
		self::assertSame( 0, self::stands( self::web( 'page' ), self::RESTORE ) );
		self::assertStringContainsString( self::STALE, self::sends( 'restore', $page ) );
		self::assertSame( 'private', self::row( $page )[0] );
		self::assertInstanceOf( \WP_Post::class, wp_delete_post( $page, true ) );
		$shown = self::web( 'page' );
		self::assertStringContainsString( self::GONE, self::web( 'text', $shown, self::LIST ) );
		self::assertSame( 0, self::stands( $shown, self::RESTORE ) );
		self::assertStringContainsString( self::STALE, self::sends( 'restore', $page ) );
		self::assertSame( array(), self::row( $page ) );
	}

	/**
	 * Prüft: the database refuses to save the page as it comes out of the
	 * trash. It stays there with what WordPress noted, the answer says so with
	 * the cause folded, and the button stands; once it saves again, that one
	 * brings the page back as it was.
	 * Sonst: the second try gives it back as a draft.
	 */
	public function testWhatCouldNotBeRestoredSaysSoAndTheButtonStays(): void {
		list( $page ) = self::one_deleted_here();
		self::database_refuses();
		$shown = self::web( 'press', self::web( 'page' ), self::under( self::GONE ), self::RESTORE );
		$text  = self::web( 'text', $shown, self::LIST );
		self::assertStringContainsString( '“Weg” could not be restored. It is still in the trash of the live site. Try again, or restore it there in the trash yourself.', $text );
		self::assertStringContainsString( 'ab_it_no_table', self::web( 'text', $shown, self::LIST . '//details[contains(.,"ab_it_no_table")]' ) );
		self::assertSame( array( 'trash', 'publish' ), array( self::row( $page )[0], get_post_meta( $page, '_wp_trash_meta_status', true ) ) );
		self::web( 'on', 'a', 'deactivate_plugins', array( self::STAND_IN ) );
		self::web( 'press', $shown, self::under( self::GONE ), self::RESTORE );
		self::assertSame( array( 'publish', 'weg', 'Wie am Anfang.' ), self::row( $page ) );
	}

	/**
	 * Prüft: beside the draft a click left stand a link that shows it in a new
	 * tab and «Publish the draft». That publishes this one, the page counts it
	 * as live and no longer as only on the copy, another click makes no second
	 * page, and «Undo» leaves it and says that it is still there.
	 * Sonst: the page says that it did not go live while visitors see it.
	 */
	public function testTheDraftAClickLeftIsShownAndPublished(): void {
		$id    = $this->draft_left();
		$shown = self::web( 'page' );
		self::assertSame( 2, self::stands( $shown, self::PUBLISH ), 'In the list and under what the click did.' );
		$link = $shown->query( self::under( self::DRAFT ) . '//a[starts-with(normalize-space(.),"Look at the draft")]' )->item( 0 );
		self::assertSame( '_blank', $link->getAttribute( 'target' ) );
		$seen = self::web( 'asks', substr( $link->getAttribute( 'href' ), strlen( AB_MCP_IT_Sites::url( 'a' ) ) ) );
		self::assertSame( array( 200, true ), array( $seen[0], str_contains( $seen[2], "wp-preview-$id" ) ), 'The person sees the draft.' );
		self::assertStringContainsString( '3 changes are still only on the copy', self::web( 'text', $shown, self::CARD ) );
		$shown = self::web( 'press', self::web( 'page' ), self::under( self::DRAFT ), self::PUBLISH );
		self::assertSame( array( 'publish', 'neu1', 'Von der Kopie.' ), self::row( $id ) );
		$text = self::web( 'text', $shown, self::LIST );
		self::assertStringContainsString( '“Neu1” is published on the live site now.', $text );
		self::assertStringContainsString( '2 of 2 changes went live.', $text );
		self::assertStringNotContainsString( 'did not go live', $text );
		self::assertSame( 0, self::stands( $shown, self::PUBLISH ) );
		self::assertStringContainsString( '2 changes are still only on the copy: plugin “AB IT Schreiber”, must-use plugin “ab-it-copy.php”.', self::web( 'text', $shown, self::CARD ) );
		self::assertStringContainsString( self::STALE, self::sends( 'publish', $id ), 'An old tab.' );

		self::of( 'asked' );
		self::of( 'yes' );
		self::assertSame( array( $id => 'publish' ), self::named_neu1() );
		self::assertStringNotContainsString( 'did not go live', self::web( 'text', self::web( 'page' ), self::LIST ) );
		self::of( 'undone' );
		$text = self::web( 'text', self::web( 'page' ), self::LIST );
		self::assertSame( array( $id => 'publish' ), self::named_neu1() );
		self::assertStringContainsString( 'New on the live site and still there: page “Neu1”. Before you delete it, check whether you still need it.', $text );
		self::assertStringNotContainsString( 'did not go live', $text );
		self::assertStringContainsString( '1 was undone before.', $text );
	}

	/**
	 * Prüft: the database refuses to save the draft as public: it stays a
	 * draft, the answer says so with the cause folded, and the button stands.
	 */
	public function testWhatCouldNotBePublishedSaysSoAndTheButtonStays(): void {
		$id = $this->draft_left();
		self::database_refuses();
		$shown = self::web( 'press', self::web( 'page' ), self::under( self::DRAFT ), self::PUBLISH );
		self::assertStringContainsString( '“Neu1” could not be published. It is still a draft on the live site. Try again, or open the draft and publish it there.', self::web( 'text', $shown, self::LIST ) );
		self::assertStringContainsString( 'ab_it_no_table', self::web( 'text', $shown, self::LIST . '//details[contains(.,"ab_it_no_table")]' ) );
		self::assertSame( 'draft', self::row( $id )[0] );
		self::assertSame( 2, self::stands( $shown, self::PUBLISH ) );
	}

	/**
	 * Prüft: only the draft the click left is published: not without the right
	 * to publish this very page, with a nonce that is none or that of another
	 * draft, nor another draft of the site.
	 */
	public function testOnlyTheDraftOfTheClickIsPublished(): void {
		$id    = $this->draft_left();
		$other = wp_insert_post( self::args( 'page', 'fremd', 'Noch nicht fertig.', array( 'post_status' => 'draft' ) ) );
		$admin = (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
		self::web( 'page' );
		self::assertNull( self::sends( 'publish', $id, 'falsch' ) );
		self::assertNull( self::sends( 'publish', $id, self::web( 'nonce', $admin, "ab_mcp_put_live_post_publish_$other" ) ) );
		self::assertStringContainsString( self::STALE, self::sends( 'publish', $other ) );
		self::assertNull( self::sends( 'publish', $id, null, self::admin_without( 'publish_pages' ) ) );
		self::assertSame( array( 'draft', 'draft' ), array( self::row( $id )[0], self::row( $other )[0] ) );
	}

	/**
	 * Prüft: the person changed the draft before she published it: her version
	 * is live and counts as such, and after the next fetching the list says
	 * that it differs from the copy, until the two are the same.
	 * Sonst: the page says nothing of the difference, now or later.
	 */
	public function testADraftChangedBeforeItIsPublishedKeepsTheVersionOfThePerson(): void {
		$id = $this->draft_left();
		self::assertSame( $id, wp_update_post( array( 'ID' => $id, 'post_content' => 'Von der Person.' ) ) );
		$shown = self::web( 'press', self::web( 'page' ), self::under( self::DRAFT ), self::PUBLISH );
		self::assertSame( array( 'publish', 'neu1', 'Von der Person.' ), self::row( $id ) );
		self::assertStringContainsString( '2 of 2 changes went live.', self::web( 'text', $shown, self::LIST ) );
		self::of( 'fetched' );
		$differs = 'This differs on the two sites, and nothing shows which site changed it, so the click leaves it as it is. If you changed it on the copy, do the same on the live site.';
		$list    = self::web( 'text', self::web( 'page' ), '//ul[contains(@class,"list-of-stays")]' );
		self::assertStringContainsString( $differs . 'page “Neu1”', $list );
		$found = \AB_MCP_Staging_Gate::as_person( static fn() => \AB_MCP_Sync_Report::find( (string) \AB_MCP_Sync_Report::mine(), (string) \AB_MCP_Sync_Anchor::active()['source_id'] ) );
		$said  = (string) wp_json_encode( ( new \ReflectionMethod( \AB_MCP_Sync_Report::class, 'page' ) )->invoke( null, $found, 0 ) );
		self::assertStringContainsString( '"result":"residual"', $said );
		self::assertStringNotContainsString( '"apart"', $said, 'The answer to an assistant is as it was.' );

		$there = (int) $GLOBALS['wpdb']->get_var( "SELECT ID FROM " . AB_MCP_IT_Sites::prefix( 'b' ) . "posts WHERE post_type = 'page' AND post_title = 'Neu1'" );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $there, 'post_content' => 'Von der Person.', 'meta_input' => array( 'form' => 'eckig' ) ) ) ) );
		self::of( 'fetched' );
		self::assertStringNotContainsString( 'Neu1', self::web( 'text', self::web( 'page' ), '//ul[contains(@class,"list-of-stays")]' ), 'The same on both sites.' );
	}
}
