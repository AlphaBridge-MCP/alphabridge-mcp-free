<?php
/**
 * Where a sentence of the page names a button, that button stands right under
 * it: the same form as further up on the page, or for loading the page again a
 * link, never a form. Each click goes over HTTP, as in PutLivePluginSwitchTest.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Connection_Doctor;
use AB_MCP_IT_Code;
use AB_MCP_IT_Sites;
use AB_MCP_Put_Live;
use AB_MCP_Sync_Pickup;
use AB_MCP_Transfer;
use AB_MCP_Transfer_All;
use DOMXPath;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLivePluginSwitchTest.php';

final class PutLiveNamedButtonTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	private const LIST = '//section[@id="ab-staging-transfer"]';
	private const CARD = '//section[contains(@class,"ab-ready")]';

	/** The main file of a stand-in of Contact Form 7. */
	private const FORMS = 'contact-form-7/wp-contact-form-7.php';

	protected function setUp(): void {
		self::of( 'leave_copy' );
		$this->media_set_up();
		AB_MCP_Transfer::load();
		require_once AB_MCP_DIR . 'includes/sync/class-sync-start.php';
		AB_MCP_IT_Code::start();
		wp_cache_flush();
	}

	protected function tearDown(): void {
		AB_MCP_Sync_Pickup::cancel();
		$loader = AB_MCP_IT_Sites::docroot( 'b' ) . '/wp-content/mu-plugins/' . \AB_MCP_Preview_Protection::LOADER_FILE;
		if ( is_file( $loader ) ) {
			unlink( $loader );
		}
		AB_MCP_IT_Code::clear();
		self::web( 'stand_in', 'a', self::FORMS, null );
		self::web( 'stand_in', 'b', self::FORMS, null );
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

	/** Two pages changed on the copy, fetched, and the question stands: their ids. */
	private static function two_pages(): array {
		$ids = array( self::of( 'page_a', 'Eins' ), self::of( 'page_a', 'Zwei' ) );
		self::of( 'a_copy' );
		self::of( 'edited', array_fill_keys( $ids, 'Neu.' ) );
		self::of( 'fetched' );
		self::of( 'asked' );
		return $ids;
	}

	/** Every chain with $over, kept as the option keeps them. */
	private static function keep_chains( array $over ): void {
		wp_cache_delete( AB_MCP_Transfer_All::OPTION, 'options' );
		$kept = array_map( static fn( array $chain ): array => $over + $chain, (array) get_option( AB_MCP_Transfer_All::OPTION, array() ) );
		update_option( AB_MCP_Transfer_All::OPTION, $kept, false );
	}

	private static function keep_click( array $over ): void {
		( new \ReflectionMethod( PutLiveTest::class, 'keep_click' ) )->invoke( null, $over );
	}

	/** Where the button right under the sentence stands: the next element after its paragraph. */
	private static function under( string $part, string $sentence ): string {
		return $part . '//p[contains(normalize-space(.),"' . $sentence . '")]/following-sibling::*[1]';
	}

	/* --------------------------------------------------------------- cases */

	/**
	 * Prüft: a click came one page far and rested for ten minutes. Under the
	 * sentence of the list that says so stands «Put this state live»; pressed,
	 * the same click goes on, and the other page is live.
	 * Sonst: the person is sent up the page to look for the button.
	 */
	public function testAClickThatRestedGoesOnFromTheButtonUnderItsSentence(): void {
		$ids = self::two_pages();
		self::web( 'press', self::web( 'page' ), self::CARD, 'Yes, put live' );
		$click = self::of( 'click' );
		self::assertSame( 'take', $click['phase'] );
		self::keep_click( array( 'moved' => time() - 601 ) );
		self::keep_chains( array( 'moved' => time() - 601 ) );
		$page = self::web( 'page' );
		$said = 'Nothing happened for ten minutes, so it ended there. For the rest, click Put this state live.';
		self::assertStringContainsString( $said, self::web( 'text', $page, self::LIST ) );
		self::web( 'press', $page, self::under( self::LIST, $said ), 'Put this state live' );
		$now = self::of( 'click' );
		self::assertSame( array( $click['id'], 'take' ), array( $now['id'], $now['phase'] ), 'The same click.' );
		self::assertGreaterThan( time() - 60, $now['moved'] );
		self::web( 'goes_on' );
		self::assertSame( array( 'Neu.', 'Neu.' ), array_map( static fn( int $id ): string => self::of( 'text_a', $id ), $ids ) );
	}

	/** What a page that only loads never touches: the clicks, the chains, the fetching, the runs and these pages. */
	private static function kept( array $ids ): array {
		wp_cache_flush();
		return array(
			get_option( AB_MCP_Put_Live::OPTION ),
			get_option( AB_MCP_Transfer_All::OPTION ),
			get_option( AB_MCP_Sync_Pickup::OPTION ),
			( new \ReflectionMethod( PutLiveTest::class, 'runs' ) )->invoke( null ),
			array_map( static fn( int $id ): string => self::of( 'text_a', $id ), $ids ),
		);
	}

	/**
	 * Prüft: while the click of another person goes on, «Load this page again»
	 * stands under the sentence of the card and under that of the list: a link
	 * to another address, in no form. It loads the page and writes nothing; once
	 * that click is over, the page it opens has its button again.
	 * Sonst: the person is told to load the page and left alone with it, or the
	 * link only moves the page to its anchor.
	 */
	public function testLoadThisPageAgainOnlyLoadsWhileAnotherPersonPutsLive(): void {
		$ids = self::two_pages();
		self::web( 'press', self::web( 'page' ), self::CARD, 'Yes, put live' );
		$other = wp_insert_user( array( 'user_login' => 'andere-person', 'user_pass' => wp_generate_password(), 'role' => 'administrator' ) );
		self::keep_click( array( 'user' => $other, 'moved' => time() ) );
		self::keep_chains( array( 'user' => $other, 'moved' => time() ) );
		$page = self::web( 'page' );
		$said = 'Another person is putting this state live on this site. Wait until it is done, then reload this page.';
		$was  = self::kept( $ids );
		foreach ( array( self::CARD, self::LIST ) as $part ) {
			$link = $page->query( self::under( $part, $said ) . '//a[normalize-space(.)="Load this page again"]' );
			self::assertSame( 1, $link->length, self::web( 'text', $page, $part ) );
			self::assertSame( 0, $page->query( 'ancestor::form', $link->item( 0 ) )->length );
			self::assertSame( 0, $page->query( $part . '//button[normalize-space(.)="Put this state live"]' )->length );
			$to = substr( $link->item( 0 )->getAttribute( 'href' ), strlen( AB_MCP_IT_Sites::url( 'a' ) ) );
			self::assertMatchesRegularExpression( '~^/wp-admin/admin\.php\?page=alphabridge-staging&ab_loaded=\d+#ab-~', $to );
			self::assertStringContainsString( $said, self::web( 'text', self::web( 'page', strtok( $to, '#' ) ), $part ) );
			self::assertSame( $was, self::kept( $ids ) );
		}
		self::keep_click( array( 'moved' => time() - 601 ) );
		self::keep_chains( array( 'moved' => time() - 601 ) );
		self::assertSame( 1, self::web( 'page', strtok( $to, '#' ) )->query( self::CARD . '//button[normalize-space(.)="Put this state live"]' )->length );
	}

	/**
	 * Prüft: where the page has no state of the copy, «Fetch the state from
	 * staging» stands under the sentence of the list that names it; pressed, it
	 * fetches.
	 */
	public function testFetchTheStateStandsUnderItsSentence(): void {
		self::of( 'page_a', 'Eins' );
		self::of( 'a_copy' );
		$page = self::web( 'page' );
		$said = 'AlphaBridge has to look at the copy again to see what changed there. Click Fetch the state from staging.';
		self::assertNull( AB_MCP_Sync_Pickup::state() );
		self::web( 'press', $page, self::under( self::LIST, $said ), 'Fetch the state from staging' );
		self::assertIsArray( AB_MCP_Sync_Pickup::state(), 'It began.' );
	}

	/**
	 * Prüft: under a finding of the connection check that says to run it again
	 * stands «Check again»; pressed, the check ran anew. A finding that does not
	 * say so has none, and the answer of the tool is as it was.
	 */
	public function testCheckAgainStandsUnderAFindingThatSaysSo(): void {
		$checks = array( AB_MCP_Connection_Doctor::interpret_permalinks( true ), AB_MCP_Connection_Doctor::interpret_https( 'http://a.example', 'http://a.example/wp-json/' ) );
		update_option( AB_MCP_Connection_Doctor::OPTION, array( 'checked' => 1000, 'checks' => $checks ), false );
		$page = self::web( 'page', '/wp-admin/admin.php?page=alphabridge-connection' );
		$of   = static fn( string $title ): string => '//div[@id="ab-doctor"]//li[h3[contains(.,"' . $title . '")]]';
		self::assertStringContainsString( 'Run this check again:', self::web( 'text', $page, $of( 'Permalinks' ) ) );
		self::assertSame( 1, $page->query( '//div[@id="ab-doctor"]//button[normalize-space(.)="Check again"]' )->length );
		$fields = self::web( 'fields', $page, $of( 'Permalinks' ) . '/ol/following-sibling::*[1]', 'Check again' );
		self::assertSame( 302, self::web( 'asks', '/wp-admin/admin-post.php', $fields )[0] );
		wp_cache_flush();
		self::assertGreaterThan( time() - 120, AB_MCP_Connection_Doctor::stored()['checked'] );
		self::assertStringNotContainsString( '"again"', (string) wp_json_encode( AB_MCP_Connection_Doctor::tool() ) );
	}

	/**
	 * Prüft, without AlphaBridge Pro: a new page waits for a plugin that is off
	 * here, and the question for another page stands. The plugin turned on, the
	 * button under its sentence asks anew in place of that question: the new one
	 * names the page, a «Yes» or the button of an old tab does nothing, and only
	 * its own «Yes» puts both live. The question of another person stands as it
	 * was, and then there is no button.
	 * Sonst: the button leads back to a question without the page, or it takes
	 * a question away from somebody else.
	 */
	public function testThePluginTurnedOnTheButtonAsksAnewInPlaceOfTheOwnQuestion(): void {
		if ( null !== AB_MCP_Put_Live::admitted() ) {
			self::markTestSkipped( 'With AlphaBridge Pro the click turns that plugin on itself.' );
		}
		$code = "<?php\n/**\n * Plugin Name: Contact Form 7\n * Version: 6.2.7\n */\nadd_action( 'init', static fn() => register_post_type( 'wpcf7_contact_form', array( 'public' => false ) ) );\nadd_shortcode( 'contact-form-7', static fn() => 'Formular' );\n";
		self::web( 'stand_in', 'a', self::FORMS, $code );
		self::web( 'stand_in', 'b', self::FORMS, $code );
		$form = static fn( string $helper, ...$args ) => ( new \ReflectionMethod( PutLiveFormsTest::class, $helper ) )->invoke( null, ...$args );
		$id   = $form( 'form', 'a', 'cf7', 'Kontakt', '2026-11-02 08:00:00', '1111111' );
		$call = $form( 'shown', 'cf7', $id, 'Kontakt', '1111111', false );
		$page = self::of( 'page_a', 'Eins' );
		self::of( 'a_copy' );
		self::web( 'on', 'b', 'activate_plugin', self::FORMS );
		self::of( 'edited', array( $page => 'Neu.' ) );
		self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'anfrage', $call ), 'as' => 'neu' ) ) );
		self::of( 'fetched' );
		self::of( 'asked' );
		$old   = self::of( 'click' );
		$shows = self::web( 'press', self::web( 'page' ), self::LIST, 'Turn on Contact Form 7' );
		$said  = 'Contact Form 7 runs on the live site now. Click Put this state live again.';
		$under = self::under( self::LIST, $said );
		$sent  = self::web( 'fields', $shows, $under, 'Put this state live' );
		self::assertSame( array( 'anew', $old['print'] ), array( $sent['do'], $sent['state'] ) );

		$admin = (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
		$tab   = static function ( string $do ) use ( $old, $admin ): string {
			list( , $to ) = self::web( 'asks', '/wp-admin/admin-post.php', array( 'action' => 'ab_mcp_put_live', 'do' => $do, 'state' => $old['print'], '_wpnonce' => self::web( 'nonce', $admin, 'ab_mcp_put_live_' . $old['print'] ) ), $admin );
			return self::web( 'text', self::web( 'page', substr( strtok( $to, '#' ), strlen( AB_MCP_IT_Sites::url( 'a' ) ) ) ), self::CARD );
		};
		$other = wp_insert_user( array( 'user_login' => 'andere-person', 'user_pass' => wp_generate_password(), 'role' => 'administrator' ) );
		self::keep_click( array( 'user' => $other ) );
		$was = self::kept( array( $page ) );
		self::assertStringContainsString( 'Another person is putting this state live on this site.', $tab( 'anew' ) );
		self::assertSame( $was, self::kept( array( $page ) ), 'The question of another person stands as it was.' );
		$text = self::web( 'text', $shows = self::web( 'page' ), self::LIST );
		self::assertStringContainsString( $said, $text );
		self::assertSame( 0, $shows->query( self::LIST . '//button[normalize-space(.)="Put this state live"]' )->length, $text );
		self::keep_click( array( 'user' => $admin ) );

		self::assertSame( '', AB_MCP_Put_Live::step( $sent['do'], $sent['state'], true, new PutLiveCopyFetcher() ) );
		self::of( 'asked' );
		$new = self::of( 'click' );
		self::assertNotSame( array( $old['id'], $old['print'] ), array( $new['id'], $new['print'] ) );
		foreach ( array( 'anew', 'go' ) as $do ) {
			self::assertStringContainsString( 'This page was out of date. Nothing was changed.', $tab( $do ), $do );
			self::assertSame( $new, self::of( 'click' ), $do );
		}
		$shows = self::web( 'page' );
		self::assertStringContainsString( 'New on your live site: page “Anfrage”', self::web( 'text', $shows, self::CARD ) );
		self::assertSame( 'Wie am Anfang.', self::of( 'text_a', $page ), 'Without «Yes» nothing goes live.' );
		self::web( 'press', $shows, self::CARD, 'Yes, put live' );
		self::web( 'goes_on' );
		$live = self::of( 'public_a' );
		self::assertSame( array( 'Neu.', $call ), array( self::of( 'text_a', $page ), $live['anfrage'] ?? null ) );
	}

	/**
	 * Prüft: two sentences right after one another that name the same button
	 * have it once: the rest of a chain that rested, and a page of it for which
	 * the copy has to be looked at again.
	 */
	public function testTheSameButtonStandsOnceUnderSentencesSideBySide(): void {
		$ids = self::two_pages();
		self::web( 'press', self::web( 'page' ), self::CARD, 'Yes, put live' );
		self::keep_click( array( 'moved' => time() - 601 ) );
		$chains = (array) get_option( AB_MCP_Transfer_All::OPTION );
		// The first piece waits, for what the click has to look at again; the second is left.
		$chains[0]['goes'][0] = array( 'is' => 'waits', 'run' => 0, 'said' => 'AlphaBridge has to look at the copy again before this can go live. Click Put this state live.' ) + $chains[0]['goes'][0];
		$chains[0]['runs']    = array();
		update_option( AB_MCP_Transfer_All::OPTION, $chains, false );
		self::keep_chains( array( 'moved' => time() - 601 ) );
		$block = self::LIST . '//div[contains(@class,"ab-staging-transfer__all")]';
		$page  = self::web( 'page' );
		$text  = self::web( 'text', $page, $block );
		self::assertStringContainsString( 'For the rest, click Put this state live.', $text );
		self::assertStringContainsString( '1 did not go live: AlphaBridge has to look at the copy again', $text );
		self::assertSame( 1, $page->query( $block . '//button[normalize-space(.)="Put this state live"]' )->length, $text );
	}
}
