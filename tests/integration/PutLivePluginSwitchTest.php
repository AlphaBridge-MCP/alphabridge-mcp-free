<?php
/**
 * The button beside a plugin «Put this state live» names: where it is off on
 * the copy and runs on the live site, one click turns it off here, and back on.
 * Each click goes over HTTP, as the browser of the administrator of site A
 * sends it: the page, its form, admin-post.php, the page it leads back to.
 *
 * The copy is made with the button and fetched by this process, as in
 * PutLiveCopyTest; the test plugins are those of AB_MCP_IT_Code.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Code;
use AB_MCP_IT_Process;
use AB_MCP_IT_Sites;
use AB_MCP_Put_Live;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Start;
use AB_MCP_Transfer;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLiveCopyTest.php';

final class PutLivePluginSwitchTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	/** The sentence of the list about a plugin that is off on the copy and runs here. */
	private const OFF = 'This plugin is off on the copy but keeps running on the live site, so the live site can behave differently from the copy.';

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
		$this->media_tear_down();
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		wp_cache_flush();
	}

	private static function of( string $helper, ...$args ) {
		return ( new \ReflectionMethod( PutLiveCopyTest::class, $helper ) )->invoke( null, ...$args );
	}

	private static function on( string $site, string $call, ...$args ): void {
		AB_MCP_IT_Process::calls( $site, array( 'calls' => array( array( 'call' => $call, 'args' => $args, 'as' => 'r', 'expect' => 'result' ) ) ) );
		wp_cache_flush();
	}

	/** One request of the browser of an administrator of A, signed in: status, where it leads, the page. */
	private static function asks( string $path, ?array $form = null, int $user = 0 ): array {
		static $cookies = array();
		$user = $user > 0 ? $user : (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
		if ( ! isset( $cookies[ $user ] ) || null === $form ) {
			$until            = time() + HOUR_IN_SECONDS;
			$token            = \WP_Session_Tokens::get_instance( $user )->create( $until );
			$cookies[ $user ] = AUTH_COOKIE . '=' . rawurlencode( wp_generate_auth_cookie( $user, $until, 'auth', $token ) ) . '; ' . LOGGED_IN_COOKIE . '=' . rawurlencode( wp_generate_auth_cookie( $user, $until, 'logged_in', $token ) );
		}
		$answer = wp_remote_request(
			AB_MCP_IT_Sites::url( 'a', $path ),
			array(
				'method'      => null === $form ? 'GET' : 'POST',
				'timeout'     => 90,
				'redirection' => 0,
				'headers'     => array( 'Cookie' => $cookies[ $user ] ),
				'body'        => $form,
			)
		);
		self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		wp_cache_flush();
		return array( (int) wp_remote_retrieve_response_code( $answer ), (string) wp_remote_retrieve_header( $answer, 'location' ), (string) wp_remote_retrieve_body( $answer ) );
	}

	/** The page «Staging» of A, or where a click led. */
	private static function page( string $path = '/wp-admin/admin.php?page=alphabridge-staging' ): DOMXPath {
		list( $status, , $html ) = self::asks( $path );
		self::assertSame( 200, $status );
		$page = new DOMDocument();
		$page->loadHTML( '<!doctype html><meta charset="utf-8">' . preg_replace( '/^\s*<!doctype html>/i', '', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $page );
	}

	/** The part of a page the case looks at: the question of the card, or the section «Takeover». */
	private const CARD = '//div[contains(@class,"ab-ready__ask")]';
	private const LIST = '//section[@id="ab-staging-transfer"]';

	/** Its text, one space between words; '' where it is not there. */
	private static function text( DOMXPath $page, string $part ): string {
		$at = $page->query( $part )->item( 0 );
		return null === $at ? '' : trim( (string) preg_replace( '/\s+/u', ' ', $at->textContent ) );
	}

	/** What the button with this name of a part sends. */
	private static function fields( DOMXPath $page, string $part, string $button ): array {
		$found = $page->query( $part . '//button[normalize-space(.)="' . $button . '"]' );
		self::assertSame( 1, $found->length, $button . ' on: ' . self::text( $page, $part ) );
		$form = $page->query( 'ancestor::form', $found->item( 0 ) )->item( 0 );
		self::assertSame( AB_MCP_IT_Sites::url( 'a', '/wp-admin/admin-post.php' ), $form->getAttribute( 'action' ) );
		$name = $found->item( 0 )->getAttribute( 'name' );
		$out  = '' === $name ? array() : array( $name => $found->item( 0 )->getAttribute( 'value' ) );
		foreach ( $page->query( './/input', $form ) as $in ) {
			$out[ $in->getAttribute( 'name' ) ] = $in->getAttribute( 'value' );
		}
		return $out;
	}

	/** A button of a part clicked: the page it leads to. */
	private static function press( DOMXPath $page, string $part, string $button ): DOMXPath {
		list( $status, $to ) = self::asks( '/wp-admin/admin-post.php', self::fields( $page, $part, $button ) );
		self::assertSame( 302, $status, $button );
		self::assertStringStartsWith( AB_MCP_IT_Sites::url( 'a', '/wp-admin/admin.php?page=alphabridge-staging' ), $to );
		return self::page( substr( strtok( $to, '#' ), strlen( AB_MCP_IT_Sites::url( 'a' ) ) ) );
	}

	/** Whether a test plugin runs on A. */
	private static function runs( string $slug ): bool {
		wp_cache_flush();
		return in_array( "$slug/$slug.php", (array) get_option( 'active_plugins' ), true );
	}

	/** How many changes the card says are still only on the copy. */
	private static function left( DOMXPath $page ): int {
		self::assertSame( 1, preg_match( '/(\d+) changes? on the copy, not live yet|(\d+) changes? on the copy (?:do|does) not|(\d+) changes? (?:is|are) still/', self::text( $page, '//section[contains(@class,"ab-ready")]' ), $n ), self::text( $page, '//section[contains(@class,"ab-ready")]' ) );
		return (int) max( $n );
	}

	/** A copy on which these test plugins are off, and one page is changed; fetched. */
	private static function copy_without( string ...$slugs ): int {
		$page = self::of( 'page_a', 'Eins' );
		self::of( 'a_copy' );
		foreach ( $slugs as $slug ) {
			self::on( 'b', 'deactivate_plugins', array( "$slug/$slug.php" ) );
		}
		self::of( 'edited', array( $page => 'Neu.' ) );
		self::of( 'fetched' );
		return $page;
	}

	/* --------------------------------------------------------------- cases */

	/**
	 * Prüft: the list names a plugin that is off on the copy and runs here,
	 * with a button that turns it off: it is off, the page says so with the
	 * way back, the list names it no more and the number is one less. «Turn
	 * it back on»: it runs, the page says so, the list names it again.
	 * Sonst: red at ed713dcf, the person looks for it under Plugins herself.
	 */
	public function testTheButtonOfTheListTurnsThePluginOffAndBackOn(): void {
		self::copy_without( 'ab-it-braucht' );
		$page = self::page();
		$n    = self::left( $page );
		self::assertStringContainsString( self::OFF, self::text( $page, self::LIST ) );
		$page = self::press( $page, self::LIST, 'Turn it off on the live site' );
		self::assertFalse( self::runs( 'ab-it-braucht' ) );
		self::assertStringContainsString( 'AB IT Braucht is off on the live site now.', self::text( $page, self::LIST ) );
		self::assertStringNotContainsString( self::OFF, self::text( $page, self::LIST ) );
		self::assertSame( $n - 1, self::left( $page ) );
		$page = self::press( $page, self::LIST, 'Turn it back on' );
		self::assertTrue( self::runs( 'ab-it-braucht' ) );
		self::assertStringContainsString( 'AB IT Braucht runs on the live site now.', self::text( $page, self::LIST ) );
		self::assertStringContainsString( self::OFF, self::text( $page, self::LIST ) );
		self::assertSame( $n, self::left( $page ) );
	}
}
