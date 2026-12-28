<?php
/**
 * The way from the activated plugin to the first connection.
 *
 * Whoever installs the plugin finds the next step where activating it leaves
 * them, on the Plugins screen and on the Dashboard: one button that opens the
 * hub with this site's address already in it. The notice is for accounts that
 * may approve a connection, only while nothing is connected, and each account
 * can put it away for itself. The address of the button carries the site's
 * address and the language and nothing else.
 *
 * After the first successful tool call the same place says once what to ask.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use AB_MCP_Admin;
use AB_MCP_Auth;
use AB_MCP_Connect_Notice;
use AB_MCP_REST_Controller;
use AB_MCP_Review_Notice;
use AB_MCP_Settings;
use AB_MCP_Tool_Registry;
use AbTestExit;
use DOMDocument;
use DOMElement;
use DOMXPath;

final class ConnectNoticeTest extends TestCase {

	private const ADMIN = 3;

	protected function setUp(): void {
		ab_test_reset();
		ab_test_add_user( self::ADMIN );
		$this->log_in( self::ADMIN, array( 'manage_options' ) );
	}

	protected function tearDown(): void {
		$_GET     = array();
		$_REQUEST = array();
	}

	/** @param string[] $caps What this account may do. */
	private function log_in( int $id, array $caps ): void {
		$GLOBALS['ab_test_current_user'] = $id;
		$GLOBALS['ab_test_logged_in']    = true;
		$GLOBALS['ab_test_can']          = static fn( string $cap ): bool => in_array( $cap, $caps, true );
	}

	/** The notice as the admin screen $pagenow prints it. */
	private function notice_on( string $pagenow ): string {
		$GLOBALS['pagenow'] = $pagenow;
		ob_start();
		( new AB_MCP_Admin() )->connect_notice();
		return (string) ob_get_clean();
	}

	private function xpath( string $html ): DOMXPath {
		$doc = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $doc );
	}

	/** The one link with this text (what a screen reader hears besides is left out). */
	private function link( string $html, string $text ): ?DOMElement {
		foreach ( $this->xpath( $html )->query( '//a' ) as $a ) {
			if ( $text === trim( (string) $a->firstChild->textContent ) ) {
				return $a;
			}
		}
		return null;
	}

	/** The text of the notice without its buttons. */
	private function text( string $html ): string {
		$p = $this->xpath( $html )->query( '//p' )->item( 0 );
		return $p instanceof DOMElement ? $p->textContent : '';
	}

	/* ------------------------------------------------ one step is left */

	public function testTheNoticeNamesTheOneStepLeftOnTheDashboardAndThePluginsScreen(): void {
		foreach ( array( 'index.php', 'plugins.php' ) as $screen ) {
			$html = $this->notice_on( $screen );
			self::assertSame(
				'AlphaBridge is installed. One step is left: connect Claude. The button checks your site and remembers its address, so you do not have to type it.',
				$this->text( $html ),
				$screen
			);
			self::assertStringNotContainsString( 'is-dismissible', $html, 'The cross of WordPress hides a notice until the next page only.' );
		}
	}

	public function testTheNoticeShowsNowhereElse(): void {
		foreach ( array( 'options-general.php', 'edit.php', 'post.php', 'upload.php', '' ) as $screen ) {
			self::assertSame( '', $this->notice_on( $screen ), $screen );
		}
		self::assertSame( '', AB_MCP_Connect_Notice::render( 'https://evil.example/' ) );
	}

	public function testThePluginPrintsTheNoticeAndTakesTheDismissal(): void {
		$admin = new AB_MCP_Admin();
		self::assertNotFalse( has_action( 'admin_notices', array( $admin, 'connect_notice' ) ) );
		self::assertNotFalse( has_action( 'admin_post_ab_mcp_connect_dismiss', array( $admin, 'handle_connect_dismiss' ) ) );
	}

	public function testTheButtonOpensTheHubWithThisSitesAddressInANewTab(): void {
		$button = $this->link( $this->notice_on( 'plugins.php' ), 'Connect Claude' );

		self::assertNotNull( $button );
		self::assertSame( 'https://connect.alphabridge-mcp.com/start?site=https%3A%2F%2Fexample.test&lang=en', $button->getAttribute( 'href' ) );
		self::assertSame( '_blank', $button->getAttribute( 'target' ) );
		self::assertSame( 'noopener noreferrer', $button->getAttribute( 'rel' ) );
		self::assertStringContainsString( 'button-primary', $button->getAttribute( 'class' ) );
		self::assertStringContainsString( '(opens in a new tab)', $button->textContent );
	}

	public static function languages(): array {
		return array(
			'English'              => array( 'en_US', 'en' ),
			'German'               => array( 'de_CH_informal', 'de' ),
			'French'               => array( 'fr_CA', 'fr' ),
			'Italian'              => array( 'it_IT', 'it' ),
			'Spanish'              => array( 'es_MX', 'es' ),
			'Portuguese'           => array( 'pt_BR', 'pt' ),
			'none the hub speaks'  => array( 'nl_NL', 'en' ),
			'one that looks close' => array( 'fry', 'en' ),
		);
	}

	#[DataProvider( 'languages' )]
	public function testTheAddressNamesTheSiteAndTheLanguageAndNothingElse( string $locale, string $lang ): void {
		$GLOBALS['ab_test_locale']   = $locale;
		$GLOBALS['ab_test_home'] = 'https://example.test/küche?a=1&b=2';

		self::assertSame(
			'https://connect.alphabridge-mcp.com/start?site=' . rawurlencode( 'https://example.test/küche?a=1&b=2' ) . '&lang=' . $lang,
			AB_MCP_Connect_Notice::start_url()
		);
	}

	/** What a copy holds of its live site (a first call, what an account put away there) decides nothing on it: its card «Is your AI connected?» has the way. */
	public function testAStagingCopyShowsNoneOfThem(): void {
		self::assertStringContainsString( 'One step is left', AB_MCP_Connect_Notice::render( 'dashboard' ) );
		AB_MCP_Settings::store_staging( array( 'role' => array( 'value' => 'staging', 'user_id' => 1, 'user_login' => 'user1', 'source' => 'form', 'at' => time() ) ), false );
		self::assertSame( 'staging', \AB_MCP_Staging::role() );
		self::assertSame( '', AB_MCP_Connect_Notice::render( 'dashboard' ) );
		update_option( AB_MCP_Connect_Notice::OPTION_FIRST_CALL, time() );
		self::assertSame( '', AB_MCP_Connect_Notice::render( 'plugins' ) );
	}

	public function testAnotherAppLeadsToTheChoiceOnTheSettingsPage(): void {
		$other = $this->link( $this->notice_on( 'index.php' ), 'Connect another app' );

		self::assertNotNull( $other );
		self::assertSame( 'https://example.test/wp-admin/admin.php?page=alphabridge-connection#ab-connect', $other->getAttribute( 'href' ) );
		$card = new \ReflectionMethod( AB_MCP_Admin::class, 'connect_card_html' );
		self::assertStringContainsString( 'id="ab-connect"', (string) $card->invoke( new AB_MCP_Admin() ), 'The place the link names.' );
	}

	/* ------------------------------------------------------ who sees it */

	public function testOnlyAnAccountThatMayApproveSeesIt(): void {
		$this->log_in( 5, array( 'edit_posts' ) );
		self::assertSame( '', $this->notice_on( 'index.php' ) );
	}

	public function testTheSitesOwnRightForApprovingDecides(): void {
		add_filter( 'ab_mcp_oauth_capability', static fn(): string => 'edit_pages' );

		$this->log_in( 5, array( 'edit_pages' ) );
		$html = $this->notice_on( 'index.php' );
		self::assertNotNull( $this->link( $html, 'Connect Claude' ) );
		self::assertNull( $this->link( $html, 'Connect another app' ), 'The settings page would refuse this account.' );
		self::assertStringNotContainsString( 'options-general.php', $html );

		$this->log_in( self::ADMIN, array( 'manage_options' ) );
		self::assertSame( '', $this->notice_on( 'index.php' ), 'The consent page would refuse this account.' );
	}

	/* ------------------------------------------ only while nothing is connected */

	/** @return array<string,array{0:array,1:bool}> What differs from a fresh connection, and whether it works. */
	public static function entries(): array {
		return array(
			'a connection'               => array( array(), true ),
			'one that runs out later'    => array( array( 'expires' => time() + 3600 ), true ),
			'one from before the scopes' => array( array( 'scope' => null ), true ),
			'one that has run out'       => array( array( 'expires' => time() - 1 ), false ),
			'one with an unknown scope'  => array( array( 'scope' => 'everything' ), false ),
			'one of a deleted account'   => array( array( 'user_id' => 99 ), false ),
			'one without an account'     => array( array( 'user_id' => 0 ), false ),
			'one without a hash'         => array( array( 'hash' => '' ), false ),
		);
	}

	/** Store one connection, changed as $change says (null takes a field out). */
	private function connect( array $change = array() ): string {
		$token = AB_MCP_Settings::add_token( self::ADMIN, 'Claude' );
		$entry = AB_MCP_Settings::get_tokens()[0];
		foreach ( $change as $key => $value ) {
			if ( null === $value ) {
				unset( $entry[ $key ] );
			} else {
				$entry[ $key ] = $value;
			}
		}
		update_option( AB_MCP_Settings::OPT_TOKENS, array( $entry ) );
		return $token;
	}

	#[DataProvider( 'entries' )]
	public function testTheNoticeGoesOnceAConnectionWorks( array $change, bool $works ): void {
		$token = $this->connect( $change );

		self::assertSame( $works, false !== AB_MCP_Auth::verify_token( $token ), 'What the endpoint says about this entry.' );
		self::assertSame( $works, '' === $this->notice_on( 'index.php' ), 'The notice asks the same question.' );
	}

	public function testAWorkingConnectionCountsBehindOneThatHasRunOut(): void {
		$this->connect( array( 'expires' => time() - 1 ) );
		self::assertNotSame( '', $this->notice_on( 'index.php' ) );
		AB_MCP_Settings::add_token( self::ADMIN, 'ChatGPT' );
		self::assertSame( '', $this->notice_on( 'index.php' ) );
	}

	/* ------------------------------------------------------- putting it away */

	private function dismiss( string $notice, string $from, string $nonce = 'nonce-ab_mcp_connect_dismiss' ): AbTestExit {
		$_GET     = array( '_wpnonce' => $nonce, 'notice' => $notice, 'from' => $from );
		$_REQUEST = $_GET;
		try {
			( new AB_MCP_Admin() )->handle_connect_dismiss();
		} catch ( AbTestExit $exit ) {
			return $exit;
		}
		self::fail( 'The dismissal ended without a redirect or a refusal.' );
	}

	public function testDismissHoldsForThisAccountOnlyAndLeadsBack(): void {
		foreach ( array( 'index.php' => 'dashboard', 'plugins.php' => 'plugins' ) as $screen => $from ) {
			$off = $this->link( $this->notice_on( $screen ), 'Dismiss' );
			self::assertNotNull( $off, $screen );
			self::assertStringContainsString( 'admin-post.php?action=ab_mcp_connect_dismiss&notice=connect&from=' . $from . '&_wpnonce=', $off->getAttribute( 'href' ) );
		}

		self::assertSame( 'https://example.test/wp-admin/plugins.php', $this->dismiss( 'connect', 'plugins' )->detail );
		self::assertSame( '', $this->notice_on( 'index.php' ), 'Gone on both screens.' );
		self::assertSame( '', $this->notice_on( 'plugins.php' ) );

		$this->log_in( 7, array( 'manage_options' ) );
		self::assertNotSame( '', $this->notice_on( 'index.php' ), 'Another account still sees it.' );
	}

	public function testDismissHoldsForThisSiteOfANetworkOnly(): void {
		$this->dismiss( 'connect', 'dashboard' );
		switch_to_blog( 2 );
		self::assertNotSame( '', $this->notice_on( 'index.php' ) );
		restore_current_blog();
		self::assertSame( '', $this->notice_on( 'index.php' ) );
	}

	public function testAnAccountWithoutTheSettingsPageCanPutItAwayToo(): void {
		add_filter( 'ab_mcp_oauth_capability', static fn(): string => 'edit_pages' );
		$this->log_in( 5, array( 'edit_pages' ) );
		self::assertSame( 'https://example.test/wp-admin/index.php', $this->dismiss( 'connect', 'dashboard' )->detail );
		self::assertSame( '', $this->notice_on( 'index.php' ) );
	}

	public function testDismissNeedsItsNonceAndNeverFollowsAnAddress(): void {
		self::assertSame( 'die', $this->dismiss( 'connect', 'dashboard', 'nonce-ab_mcp_review_dismiss' )->kind );
		self::assertNotSame( '', $this->notice_on( 'index.php' ) );

		foreach ( array( 'https://evil.example/', '//evil.example', 'plugins.php', '' ) as $from ) {
			self::assertSame( 'https://example.test/wp-admin/index.php', $this->dismiss( 'something', $from )->detail, $from );
		}
		self::assertNotSame( '', $this->notice_on( 'index.php' ), 'An unknown notice puts nothing away.' );
	}

	/* ------------------------------------------------ sign-in switched off */

	public function testWithTheSignInSwitchedOffTheNoticeLeadsToTheSwitch(): void {
		AB_MCP_Settings::set( 'oauth_enabled', false );
		$html = $this->notice_on( 'plugins.php' );

		self::assertSame(
			'AlphaBridge is installed. Two steps are left. Signing in with “Connect” is switched off on this site. Switch it on in the settings. After that, the button to connect Claude is here.',
			$this->text( $html )
		);
		self::assertStringNotContainsString( 'connect.alphabridge-mcp.com', $html, 'The button would end at a refusal.' );
		$open = $this->link( $html, 'Open settings' );
		self::assertNotNull( $open );
		self::assertSame( 'https://example.test/wp-admin/admin.php?page=alphabridge-connection#ab-oauth-claude', $open->getAttribute( 'href' ) );
		self::assertNotNull( $this->link( $html, 'Dismiss' ) );
	}

	public function testTheSwitchIsOnlyNamedToAnAccountThatMayUseIt(): void {
		add_filter( 'ab_mcp_oauth_capability', static fn(): string => 'edit_pages' );
		AB_MCP_Settings::set( 'oauth_enabled', false );
		$this->log_in( 5, array( 'edit_pages' ) );
		self::assertSame( '', $this->notice_on( 'index.php' ) );
	}

	/* ------------------------------------------------ after the first call */

	/** One successful or failing tool call, as the endpoint runs it. */
	private function call_tool( bool $works = true ): void {
		$registry = new AB_MCP_Tool_Registry();
		$registry->register(
			'wp_test_read',
			array(
				'readonly' => true,
				'callback' => static fn() => $works ? array( 'ok' => true ) : new \WP_Error( 'ab_mcp_test', 'No.' ),
			)
		);
		$can                    = $GLOBALS['ab_test_can'];
		$GLOBALS['ab_test_can'] = static fn(): bool => true;
		$m                      = new \ReflectionMethod( AB_MCP_REST_Controller::class, 'tools_call' );
		$answer                 = $m->invoke( new AB_MCP_REST_Controller( $registry ), 1, array( 'name' => 'wp_test_read', 'arguments' => array() ) );
		$GLOBALS['ab_test_can'] = $can;
		self::assertSame( ! $works, ! empty( $answer['result']['isError'] ), 'The call this case needs.' );
	}

	private const EXAMPLES = 'Connected. Ask your assistant, for example: “Give me an overview of this site.” · “Read my About page and suggest a better introduction.” · “Which comments are waiting for approval?”';

	public function testAfterTheFirstSuccessfulCallTheNoticeSaysWhatToAsk(): void {
		$this->connect();
		self::assertSame( '', $this->notice_on( 'index.php' ), 'Approved, but the app has not worked with the site yet.' );
		$this->call_tool( false );
		self::assertSame( '', $this->notice_on( 'index.php' ), 'A refused call shows nothing works yet.' );

		$this->call_tool();
		foreach ( array( 'index.php', 'plugins.php' ) as $screen ) {
			self::assertStringStartsWith( self::EXAMPLES, $this->text( $this->notice_on( $screen ) ), $screen );
		}
		self::assertSame( '', $this->notice_on( 'edit.php' ) );
	}

	public function testItNamesTheSwitchOnlyWhileTheAssistantCanOnlyRead(): void {
		$this->connect();
		$this->call_tool();

		$html = $this->notice_on( 'index.php' );
		self::assertSame( self::EXAMPLES, $this->text( $html ) );
		self::assertStringContainsString( 'At the moment it can only read. To let it write as well, switch on write access.', $html );
		self::assertSame( 'https://example.test/wp-admin/admin.php?page=alphabridge-connection#ab-mode', $this->link( $html, 'Open settings' )->getAttribute( 'href' ) );

		AB_MCP_Settings::set( 'site_mode', 'full' );
		$html = $this->notice_on( 'index.php' );
		self::assertSame( self::EXAMPLES, $this->text( $html ) );
		self::assertStringNotContainsString( 'only read', $html );
		self::assertNull( $this->link( $html, 'Open settings' ) );
		self::assertNotNull( $this->link( $html, 'Dismiss' ) );
	}

	public function testTheSwitchForWritingIsNotNamedWhereEveryConnectionIsForReadingOnly(): void {
		$this->connect( array( 'scope' => 'read' ) );
		$this->call_tool();
		self::assertSame( self::EXAMPLES, $this->text( $this->notice_on( 'index.php' ) ) );
		self::assertStringNotContainsString( 'only read', $this->notice_on( 'index.php' ) );

		$this->connect( array( 'scope' => 'content' ) );
		self::assertStringContainsString( 'At the moment it can only read.', $this->notice_on( 'index.php' ) );
	}

	public function testTheSwitchForWritingIsOnlyNamedToAnAccountThatMayUseIt(): void {
		add_filter( 'ab_mcp_oauth_capability', static fn(): string => 'edit_pages' );
		$this->connect();
		$this->call_tool();

		$this->log_in( 5, array( 'edit_pages' ) );
		$html = $this->notice_on( 'index.php' );
		self::assertSame( self::EXAMPLES, $this->text( $html ) );
		self::assertStringNotContainsString( 'only read', $html );
		self::assertStringNotContainsString( 'options-general.php', $html );

		$this->log_in( self::ADMIN, array( 'manage_options' ) );
		self::assertSame( '', $this->notice_on( 'index.php' ) );
	}

	public function testItGoesWithTheLastConnectionAndTheWayToOneIsBack(): void {
		$this->connect();
		$this->call_tool();
		update_option( AB_MCP_Settings::OPT_TOKENS, array() );

		self::assertNotNull( $this->link( $this->notice_on( 'index.php' ), 'Connect Claude' ) );
	}

	public function testEachOfTheTwoIsPutAwayOnItsOwn(): void {
		$this->dismiss( 'connect', 'dashboard' );
		$this->connect();
		$this->call_tool();

		$html = $this->notice_on( 'plugins.php' );
		self::assertStringContainsString( '&notice=connected&from=plugins', $this->link( $html, 'Dismiss' )->getAttribute( 'href' ) );
		$this->dismiss( 'connected', 'plugins' );
		self::assertSame( '', $this->notice_on( 'plugins.php' ) );
		$this->call_tool();
		self::assertSame( '', $this->notice_on( 'plugins.php' ), 'Once: later calls do not bring it back.' );

		update_option( AB_MCP_Settings::OPT_TOKENS, array() );
		self::assertSame( '', $this->notice_on( 'plugins.php' ), 'The first one is still put away.' );
	}

	public function testASiteThatWorkedBeforeThisVersionIsNotToldItIsConnected(): void {
		$this->connect();
		update_option( AB_MCP_Review_Notice::OPTION, array( 'first_call' => 1790000000, 'calls' => 4 ) );
		$this->call_tool();
		self::assertSame( '', $this->notice_on( 'index.php' ) );
	}

	public function testASiteThatAnsweredTheReviewIsNotToldEither(): void {
		// The counter may be missing where the question was put away early.
		$this->connect();
		AB_MCP_Review_Notice::dismiss();
		$this->call_tool();
		self::assertSame( '', $this->notice_on( 'index.php' ) );
	}

	public function testTheFirstCallIsRememberedOnce(): void {
		$this->connect();
		for ( $i = 0; $i < 5; $i++ ) {
			$this->call_tool();
		}
		self::assertSame( 1, ab_test_writes( AB_MCP_Connect_Notice::OPTION_FIRST_CALL ) );
	}
}
