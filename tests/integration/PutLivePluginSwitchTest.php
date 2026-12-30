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
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLiveCopyTest.php';
require_once __DIR__ . '/PutLiveFormsTest.php';
require_once __DIR__ . '/PutLiveElementorTest.php';

final class PutLivePluginSwitchTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	/** What the page says where a plugin could not be turned on: the live site did not answer with it; or it never ran. */
	private const BROKE   = 'AB IT Braucht could not be turned on, because the live site stopped answering with it. It is off again. Check under Plugins whether it needs an update or another plugin first, then try again.';
	private const REFUSED = 'AB IT Braucht could not be turned on, and nothing changed on the live site. Check under Plugins whether it needs an update or another plugin first, then try again.';

	/** A plugin with the name of AlphaBridge's own, as AlphaBridge Pro has it (AB_MCP_Own_Files). */
	private const OWN = 'alphabridge-mcp-probe/alphabridge-mcp-probe.php';

	/** The main files of the stand-ins of plugins a page can wait for (stand_in()). */
	private const STAND_INS = array( 'contact-form-7/wp-contact-form-7.php', 'elementor/elementor.php', self::OWN );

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
		foreach ( array( 'a', 'b' ) as $site ) {
			foreach ( self::STAND_INS as $main ) {
				self::stand_in( $site, $main, null );
			}
		}
		\Elementor\Plugin::$instance = null;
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

	/** @var array<int,string> The cookie of each person signed in (asks()). */
	private static $logged_in = array();

	/** One request of the browser of an administrator of A, signed in: status, where it leads, the page. */
	private static function asks( string $path, ?array $form = null, int $user = 0 ): array {
		static $cookies = array();
		$user = $user > 0 ? $user : (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
		if ( ! isset( $cookies[ $user ] ) || null === $form ) {
			$until = time() + HOUR_IN_SECONDS;
			$token = \WP_Session_Tokens::get_instance( $user )->create( $until );
			self::$logged_in[ $user ] = wp_generate_auth_cookie( $user, $until, 'logged_in', $token );
			$cookies[ $user ]         = AUTH_COOKIE . '=' . rawurlencode( wp_generate_auth_cookie( $user, $until, 'auth', $token ) ) . '; ' . LOGGED_IN_COOKIE . '=' . rawurlencode( self::$logged_in[ $user ] );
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

	private const CARD_WHOLE = '//section[contains(@class,"ab-ready")]';

	/** Its text, one space between words; '' where it is not there. */
	private static function text( DOMXPath $page, string $part ): string {
		$at = $page->query( $part )->item( 0 );
		return null === $at ? '' : trim( (string) preg_replace( '/\s+/u', ' ', $at->textContent ) );
	}

	/** What the first button with this name of a part sends. */
	private static function fields( DOMXPath $page, string $part, string $button ): array {
		$found = $page->query( $part . '//button[normalize-space(.)="' . $button . '"]' );
		self::assertGreaterThan( 0, $found->length, $button . ' on: ' . self::text( $page, $part ) );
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

	/** A stand-in of a plugin on a site, installed and off: its code, or null to take it away. */
	private static function stand_in( string $site, string $main, ?string $code ): void {
		$file = AB_MCP_IT_Sites::docroot( $site ) . '/wp-content/plugins/' . $main;
		if ( null !== $code ) {
			wp_mkdir_p( dirname( $file ) );
			file_put_contents( $file, $code );
		} elseif ( is_file( $file ) ) {
			unlink( $file );
			rmdir( dirname( $file ) );
		}
		wp_cache_flush();
	}

	/** The nonce of an action, as a page shows it to a person signed in (asks()). */
	private static function nonce( int $user, string $action ): string {
		$was     = array( get_current_user_id(), $_COOKIE );
		$_COOKIE = array( LOGGED_IN_COOKIE => self::$logged_in[ $user ] );
		wp_set_current_user( $user );
		try {
			return wp_create_nonce( $action );
		} finally {
			$_COOKIE = $was[1];
			wp_set_current_user( $was[0] );
		}
	}

	/** After «Yes»: the steps the page sends until the click ends. */
	private static function goes_on(): void {
		for ( $i = 0; $i < 120 && 'take' === ( self::of( 'click' )['phase'] ?? null ); $i++ ) {
			$said = AB_MCP_Put_Live::step( '', '', true, new PutLiveCopyFetcher() );
			self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		}
		self::assertSame( 'done', self::of( 'click' )['phase'] ?? null );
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

	/**
	 * Prüft: the same button in the question that stands. The question stays,
	 * without the hint and with one change less that stays behind, and «Yes,
	 * put live» goes on from it: the page is live, the plugin stays off.
	 * Sonst: whoever follows the hint has to begin the click anew.
	 */
	public function testTheQuestionStandsAfterTheButtonAndGoesOn(): void {
		$id = self::copy_without( 'ab-it-braucht' );
		self::of( 'asked' );
		$page = self::page();
		$hint = 'AB IT Braucht is off on the copy but keeps running on the live site';
		self::assertStringContainsString( $hint, self::text( $page, self::CARD ) );
		$stay = static fn( DOMXPath $page ): int => (int) preg_replace( '/.*?(\d+) changes? will not go live.*/', '$1', self::text( $page, self::CARD ) );
		$n    = $stay( $page );
		self::assertGreaterThan( 1, $n );
		// Beside what an entrance lists, with a plugin an older one turns off itself.
		$click = AB_MCP_Put_Live::shown( AB_MCP_Transfer::entrance( (string) \AB_MCP_Sync_Anchor::active()['source_id'] ) )['click'];
		$html  = ( new \ReflectionMethod( \AB_MCP_Transfer_View::class, 'put_question' ) )->invoke( null, array( 'pro' => array( 'groups' => array( 'plugins' => 1 ), 'off' => array( 'Anderes' ) ) ) + $click );
		self::assertStringContainsString( 'Turned off: Anderes.', $html );
		self::assertSame( 1, substr_count( $html, '>Turn it off on the live site</button>' ) );
		$page = self::press( $page, self::CARD, 'Turn it off on the live site' );
		self::assertFalse( self::runs( 'ab-it-braucht' ) );
		self::assertStringContainsString( 'AB IT Braucht is off on the live site now.', self::text( $page, self::CARD ) );
		self::assertStringNotContainsString( $hint, self::text( $page, self::CARD ) );
		self::assertSame( $n - 1, $stay( $page ) );
		$page = self::press( $page, self::CARD, 'Turn it back on' );
		self::assertStringContainsString( 'AB IT Braucht runs on the live site now.', self::text( $page, self::CARD_WHOLE ) );
		self::assertStringContainsString( $hint, self::text( $page, self::CARD ) );
		$page = self::press( $page, self::CARD, 'Turn it off on the live site' );
		self::press( $page, self::CARD, 'Yes, put live' );
		self::goes_on();
		self::assertSame( 'Neu.', self::of( 'text_a', $id ) );
		self::assertFalse( self::runs( 'ab-it-braucht' ) );
	}

	/**
	 * Prüft: with several plugins each has a button with its name, and only the
	 * one clicked is turned off; none for one a plugin that runs here needs,
	 * until that one is off. One turned off under Plugins while the question
	 * stands is named as off, and «Yes, put live» goes on.
	 * Sonst: one click turns off more than it says, or the live site loses a
	 * plugin another one cannot do without.
	 */
	public function testOnlyThePluginOfTheButtonIsTurnedOff(): void {
		$id = self::copy_without( 'ab-it-braucht', 'ab-it-basis', 'ab-it-allein' );
		self::of( 'asked' );
		$page = self::page();
		foreach ( array( self::CARD, self::LIST ) as $part ) {
			$text = self::text( $page, $part );
			self::assertStringContainsString( 'Turn off AB IT Braucht', $text );
			self::assertStringContainsString( 'Turn off AB IT Allein', $text );
			self::assertStringNotContainsString( 'Turn off AB IT Basis', $text, 'AB IT Braucht needs it.' );
		}
		$page = self::press( $page, self::LIST, 'Turn off AB IT Braucht' );
		self::assertSame( array( false, true, true ), array( self::runs( 'ab-it-braucht' ), self::runs( 'ab-it-basis' ), self::runs( 'ab-it-allein' ) ) );
		$page = self::press( $page, self::CARD, 'Turn off AB IT Basis' );
		self::assertSame( array( false, false, true ), array( self::runs( 'ab-it-braucht' ), self::runs( 'ab-it-basis' ), self::runs( 'ab-it-allein' ) ) );
		self::on( 'a', 'deactivate_plugins', array( 'ab-it-allein/ab-it-allein.php' ) );
		$page = self::page();
		self::assertStringContainsString( 'AB IT Allein is off on the live site now.', self::text( $page, self::CARD ) );
		self::press( $page, self::CARD, 'Yes, put live' );
		self::goes_on();
		self::assertSame( 'Neu.', self::of( 'text_a', $id ) );
	}

	/**
	 * Prüft: nothing is turned without the right for this plugin, with the
	 * nonce of another plugin or direction, for a plugin the comparison does
	 * not name, for AlphaBridge itself, and while a click or a run of an
	 * assistant goes on; without the right there is no button.
	 * Sonst: whoever changes the form turns plugins of the live site.
	 */
	public function testNothingElseIsTurned(): void {
		foreach ( array( 'a', 'b' ) as $site ) {
			self::stand_in( $site, self::OWN, "<?php\n/**\n * Plugin Name: AlphaBridge Probe\n * Version: 1.0\n */\n" );
		}
		self::on( 'a', 'activate_plugin', self::OWN );
		self::copy_without( 'ab-it-braucht' );
		self::on( 'b', 'activate_plugin', 'ab-it-inaktiv/ab-it-inaktiv.php' );
		$admin = (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
		$other = wp_insert_user( array( 'user_login' => 'ohne-plugins', 'user_pass' => wp_generate_password(), 'role' => 'administrator' ) );
		get_user_by( 'id', $other )->add_cap( 'activate_plugins', false );
		$was  = (array) get_option( 'active_plugins' );
		$sent = static function ( int $user, string $plugin, string $turn, ?string $nonce = null ) use ( $was ): string {
			self::asks( '/wp-admin/admin.php?page=alphabridge-staging', null, $user );
			list( $status, $to, $html ) = self::asks( '/wp-admin/admin-post.php', array( 'action' => 'ab_mcp_put_live_plugin', 'plugin' => $plugin, 'turn' => $turn, 'at' => 'list', '_wpnonce' => self::nonce( $user, $nonce ?? "ab_mcp_put_live_plugin_{$turn}_$plugin" ) ), $user );
			self::assertSame( $was, (array) get_option( 'active_plugins' ), "$plugin $turn" );
			return 302 === $status ? self::text( self::page( substr( strtok( $to, '#' ), strlen( AB_MCP_IT_Sites::url( 'a' ) ) ) ), self::LIST ) : $status . ' ' . wp_strip_all_tags( $html );
		};
		self::assertStringNotContainsString( 'AlphaBridge Probe', self::text( self::page(), self::LIST ) );
		self::assertStringContainsString( 'Insufficient permissions.', $sent( $other, 'ab-it-braucht', 'off' ) );
		self::assertStringNotContainsString( 'Turn it off on the live site', self::asks( '/wp-admin/admin.php?page=alphabridge-staging', null, $other )[2] );
		self::assertStringStartsWith( '403', $sent( $admin, 'ab-it-braucht', 'off', 'ab_mcp_put_live_plugin_off_ab-it-aktiv' ) );
		self::assertStringStartsWith( '403', $sent( $admin, 'ab-it-braucht', 'off', 'ab_mcp_put_live_plugin_on_ab-it-braucht' ) );
		$stale = 'This page was out of date. Nothing was changed.';
		foreach ( array( array( 'ab-it-aktiv', 'off' ), array( 'ab-it-braucht', 'on' ), array( 'ab-it-inaktiv', 'on' ), array( 'ab-it-aktiv/ab-it-aktiv.php', 'off' ), array( 'alphabridge-mcp', 'off' ), array( 'alphabridge-mcp-pro', 'off' ), array( 'alphabridge-mcp-probe', 'off' ), array( 'gibt-es-nicht', 'on' ) ) as list( $plugin, $turn ) ) {
			self::assertStringContainsString( $stale, $sent( $admin, $plugin, $turn ), "$plugin $turn" );
		}
		self::of( 'asked' );
		( new \ReflectionMethod( PutLiveTest::class, 'keep_click' ) )->invoke( null, array( 'phase' => 'take' ) );
		self::assertStringContainsString( 'Nothing was written here:', $sent( $admin, 'ab-it-braucht', 'off' ) );
		delete_option( \AB_MCP_Put_Live::OPTION );
		$anchor = \AB_MCP_Sync_Anchor::active();
		$run    = \AB_MCP_Sync_Run::create(
			array(
				'type'        => 'push',
				'source_id'   => (string) $anchor['source_id'],
				'key_id'      => (string) $anchor['key_id'],
				'pair_print'  => (string) \AB_MCP_Sync_Anchor::pair_print(),
				'report_hash' => str_repeat( 'a', 64 ),
				'plan_hash'   => str_repeat( 'b', 64 ),
				'user_id'     => $admin,
				'connection'  => \AB_MCP_Sync_Run::connection(),
				'expires'     => time() + 3600,
				'budget'      => array( 'bytes' => 0 ),
				'plan'        => array( 'objects' => array() ),
			),
			array( array( 'op' => 'check', 'phase' => 0, 'depends' => array() ) )
		);
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_message() : '' );
		self::assertStringContainsString( 'Nothing was written here:', $sent( $admin, 'ab-it-braucht', 'off' ) );
	}

	/**
	 * Prüft: a plugin with which the live site stops answering is off again,
	 * the site answers, and the page says so, with the error the check found
	 * folded and nothing else of its answer. One that cannot be turned on at
	 * all, as its code ends the request or throws, or as WordPress refuses it,
	 * says that nothing changed, folded only what WordPress says.
	 * Sonst: one click, and the live site is down.
	 */
	#[TestWith( array( "add_action( 'init', static function () { throw new Error( 'kaputt' ); } );", self::BROKE, '/^Technical details[^"]*: fatal error "[^"]*kaputt[^"]*" in \S+ab-it-braucht\.php on line \d+$/' ) )]
	#[TestWith( array( 'class WP_Post {}', self::REFUSED, '' ) )]
	#[TestWith( array( "throw new Error( 'kaputt' );", self::REFUSED, '' ) )]
	#[TestWith( array( ' * Requires PHP: 99.0', self::REFUSED, '/^Technical details.* 99\.0\.$/' ) )]
	public function testAPluginThatBreaksTheSiteIsOffAgain( string $code, string $said, string $cause ): void {
		self::copy_without( 'ab-it-braucht' );
		$page = self::press( self::page(), self::LIST, 'Turn it off on the live site' );
		$file = AB_MCP_IT_Sites::docroot( 'a' ) . '/wp-content/plugins/ab-it-braucht/ab-it-braucht.php';
		$is   = (string) file_get_contents( $file );
		file_put_contents( $file, 0 === strpos( $code, ' * ' ) ? str_replace( ' * Requires PHP: 7.4', $code, $is ) : "$is\n$code\n" );
		$page = self::press( $page, self::LIST, 'Turn it back on' );
		self::assertFalse( self::runs( 'ab-it-braucht' ) );
		self::assertSame( 200, self::asks( '/' )[0] );
		$text = self::text( $page, self::LIST );
		self::assertStringContainsString( $said, $text );
		self::assertStringContainsString( 'AB IT Braucht is off on the live site now.', $text );
		$folded = self::LIST . '//div[contains(@class,"notice-error")]/details[not(@open)]';
		self::assertSame( '' === $cause ? 0 : 1, $page->query( $folded )->length, $text );
		'' === $cause || self::assertMatchesRegularExpression( $cause, self::text( $page, $folded ) );
	}

	/**
	 * Prüft: of a plugin with two main files the first can be turned on, and the
	 * second cannot: the live site stops answering with it, or its code ends the
	 * request. Neither runs afterwards, as what the page says holds for the
	 * whole plugin.
	 * Sonst: the page says that nothing changed, and half of the plugin runs.
	 */
	#[TestWith( array( "add_action( 'init', static function () { throw new Error( 'kaputt' ); } );", self::BROKE ) )]
	#[TestWith( array( 'class WP_Post {}', self::REFUSED ) )]
	public function testOfAPluginWithTwoMainFilesNoneStaysOnWhereOneCannot( string $code, string $said ): void {
		$second = 'ab-it-braucht/ab-it-zweite.php';
		$is     = "<?php\n/**\n * Plugin Name: AB IT Zweite\n * Version: 1.0.0\n */\n";
		$write  = static fn( string $site, string $php ) => file_put_contents( AB_MCP_IT_Sites::docroot( $site ) . '/wp-content/plugins/' . $second, $php );
		$write( 'a', $is );
		$write( 'b', $is );
		wp_cache_flush();
		self::on( 'a', 'activate_plugin', $second );
		self::of( 'page_a', 'Eins' );
		self::of( 'a_copy' );
		self::on( 'b', 'deactivate_plugins', array( 'ab-it-braucht/ab-it-braucht.php', $second ) );
		self::of( 'fetched' );
		$on   = static function () use ( $second ): array {
			wp_cache_flush();
			return array_values( array_intersect( array( 'ab-it-braucht/ab-it-braucht.php', $second ), (array) get_option( 'active_plugins' ) ) );
		};
		self::assertCount( 2, $on() );
		$page = self::press( self::page(), self::LIST, 'Turn it off on the live site' );
		self::assertSame( array(), $on() );
		$write( 'a', "$is\n$code\n" );
		$page = self::press( $page, self::LIST, 'Turn it back on' );
		self::assertStringContainsString( $said, self::text( $page, self::LIST ) );
		self::assertSame( array(), $on() );
		self::assertSame( 200, self::asks( '/' )[0] );
	}

	/**
	 * Prüft, without AlphaBridge Pro: a page waits for Contact Form 7, which is
	 * off on the live site. Where it is not installed there is no button; where
	 * it is, the button turns it on, the page says so in place of the reason,
	 * and the next click brings the page.
	 * Sonst: the person looks for it under Plugins herself, and the list goes
	 * on saying that it does not run.
	 */
	public function testAPageGoesOnceTheButtonTurnedOnThePluginOfItsForm(): void {
		if ( null !== \AB_MCP_Put_Live::admitted() ) {
			self::markTestSkipped( 'With AlphaBridge Pro the click turns that plugin on itself.' );
		}
		$main = self::STAND_INS[0];
		$code = "<?php\n/**\n * Plugin Name: Contact Form 7\n * Version: 6.2.7\n */\nadd_action( 'init', static fn() => register_post_type( 'wpcf7_contact_form', array( 'public' => false ) ) );\nadd_shortcode( 'contact-form-7', static fn() => 'Formular' );\n";
		self::stand_in( 'a', $main, $code );
		self::stand_in( 'b', $main, $code );
		$form = static fn( string $helper, ...$args ) => ( new \ReflectionMethod( PutLiveFormsTest::class, $helper ) )->invoke( null, ...$args );
		$id   = $form( 'form', 'a', 'cf7', 'Kontakt', '2026-11-02 08:00:00', '1111111' );
		$call = $form( 'shown', 'cf7', $id, 'Kontakt', '1111111', false );
		$page = self::of( 'page_a', 'anfrage' );
		self::of( 'a_copy' );
		self::on( 'b', 'activate_plugin', $main );
		self::of( 'edited', array( $page => $call ) );
		self::of( 'fetched' );
		$waits = '“Anfrage” stays on the copy, because it needs the plugin Contact Form 7, which does not run on the live site. Turn it on there, or install it first, then click Put this state live again.';
		self::stand_in( 'a', $main, null );
		$text = self::text( self::page(), self::LIST );
		self::assertStringContainsString( $waits, $text );
		self::assertStringNotContainsString( 'Turn on Contact Form 7', $text );
		self::stand_in( 'a', $main, $code );
		$n  = self::left( self::page() );
		$at = self::press( self::page(), self::LIST, 'Turn on Contact Form 7' );
		self::assertSame( $n - 1, self::left( $at ), 'The plugin is as on the copy now, and only the page is still there.' );
		self::assertContains( $main, (array) get_option( 'active_plugins' ) );
		foreach ( array( $at, self::page() ) as $shows ) {
			$text = self::text( $shows, self::LIST );
			self::assertStringContainsString( 'Contact Form 7 runs on the live site now. Click Put this state live again.', $text );
			self::assertStringNotContainsString( 'which does not run on the live site', $text );
		}
		self::of( 'first_click' );
		self::assertSame( $call, self::of( 'text_a', $page ) );
	}

	/**
	 * Prüft: a plugin that runs on the copy and was turned off here since it was
	 * made has the button that turns it on; then the list names it no more and
	 * the number is one less.
	 */
	public function testTheButtonTurnsOnWhatRunsOnTheCopyAlone(): void {
		self::of( 'a_copy' );
		self::on( 'a', 'deactivate_plugins', array( 'ab-it-routinen/ab-it-routinen.php' ) );
		self::of( 'fetched' );
		$page = self::page();
		$n    = self::left( $page );
		$said = 'This plugin is active on one site and not on the other.';
		self::assertStringContainsString( $said, self::text( $page, self::LIST ) );
		$page = self::press( $page, self::LIST, 'Turn on AB IT Routinen' );
		self::assertTrue( self::runs( 'ab-it-routinen' ) );
		self::assertStringContainsString( 'AB IT Routinen runs on the live site now.', self::text( $page, self::LIST ) );
		self::assertStringNotContainsString( $said, self::text( $page, self::LIST ) );
		self::assertSame( $n - 1, self::left( $page ) );
	}

	/**
	 * Prüft: what the comparison asks of the plugins installed here does not
	 * stay in the memory of the request: a plugin whose files come here after it
	 * in the same request can be turned on in it.
	 * Sonst: a click makes a new plugin of the copy here and leaves it off, as
	 * WordPress does not know it yet.
	 */
	public function testAPluginMadeAfterTheComparisonCanBeTurnedOnInTheSameRequest(): void {
		self::of( 'a_copy' );
		self::on( 'a', 'deactivate_plugins', array( 'ab-it-routinen/ab-it-routinen.php' ) );
		self::of( 'fetched' );
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		wp_cache_delete( 'plugins', 'plugins' );
		self::assertArrayHasKey( 'ab-it-routinen', AB_MCP_Transfer::view()['entrance']['unpaired']['put']['on'] );
		$file = AB_MCP_IT_Sites::docroot( 'a' ) . '/wp-content/plugins/' . self::STAND_INS[1];
		wp_mkdir_p( dirname( $file ) );
		file_put_contents( $file, "<?php\n/**\n * Plugin Name: Elementor\n */\n" );
		self::assertSame( 0, validate_plugin( self::STAND_INS[1] ) );
	}

	/**
	 * Prüft: a page built with Elementor, which is off on the live site, has the
	 * button that turns it on, and then the sentence that it runs.
	 */
	public function testAPageOfElementorHasTheButtonForIt(): void {
		self::stand_in( 'a', self::STAND_INS[1], "<?php\n/**\n * Plugin Name: Elementor\n * Version: 4.4.4\n */\n" );
		$with = static fn( string $helper, ...$args ) => ( new \ReflectionMethod( PutLiveElementorTest::class, $helper ) )->invoke( null, ...$args );
		$id   = $with( 'page', 'team', $with( 'tree', 'Alt' ) );
		$with( 'copy', 'a_copy' );
		$with( 'saved', $id, array( '_elementor_data' => $with( 'tree', 'Neu' ) ) );
		self::of( 'fetched' );
		$page = self::page();
		self::assertStringContainsString( 'Elementor is not active on the live site. Install and activate Elementor there', self::text( $page, self::LIST ) );
		$page = self::press( $page, self::LIST, 'Turn on Elementor' );
		self::assertContains( self::STAND_INS[1], (array) get_option( 'active_plugins' ) );
		$text = self::text( $page, self::LIST );
		self::assertStringContainsString( 'Elementor runs on the live site now. Click Put this state live again.', $text );
		self::assertStringNotContainsString( 'Elementor is not active', $text );
	}
}
