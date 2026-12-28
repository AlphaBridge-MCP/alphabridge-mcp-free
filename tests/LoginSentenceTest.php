<?php
/**
 * The sentence on the login page that says why someone is there.
 *
 * Whoever connects an assistant is sent to the consent page of their site and,
 * when not signed in, first to wp-login.php. There a sentence above the form
 * says what the sign-in is for and what comes next. It shows only for that
 * sign-in: the address to return to is this site's own, and it is the consent
 * page. It changes nothing about the sign-in itself.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use AB_MCP_OAuth;
use AB_MCP_Settings;

final class LoginSentenceTest extends TestCase {

	private const CONSENT = 'https://example.test/?ab_mcp_oauth=authorize&client_id=abc_1&state=x%26y';

	private const ADMIN = '<strong>Sign in as an administrator to connect your AI assistant.</strong> Next you choose what it may do on this site.';

	protected function setUp(): void {
		ab_test_reset();
		AB_MCP_OAuth::boot();
	}

	protected function tearDown(): void {
		$_REQUEST = array();
	}

	/**
	 * What stands above the login form, as wp-login.php asks for it.
	 *
	 * @param mixed  $redirect_to The address to return to; null for none.
	 * @param string $message     What stands there already.
	 */
	private function above_the_form( $redirect_to, string $message = '', array $request = array() ): string {
		$_REQUEST = $request;
		if ( null !== $redirect_to ) {
			$_REQUEST['redirect_to'] = $redirect_to;
		}
		return (string) apply_filters( 'login_message', $message );
	}

	public function testTheSignInThatLeadsToTheConsentPageSaysWhatItIsFor(): void {
		$html = $this->above_the_form( self::CONSENT );

		self::assertStringContainsString( self::ADMIN, $html );
		self::assertStringContainsString( 'class="message"', $html, 'In the box WordPress has for it.' );
		self::assertStringNotContainsString( 'abc_1', $html, 'Nothing from the request is shown.' );
	}

	/** @return array<string,array{0:mixed}> */
	public static function otherSignIns(): array {
		return array(
			'a plain sign-in'                      => array( null ),
			'an empty address'                     => array( '' ),
			'the dashboard'                        => array( 'https://example.test/wp-admin/' ),
			'another value of our parameter'       => array( 'https://example.test/?ab_mcp_oauth=token' ),
			'our parameter inside another value'   => array( 'https://example.test/?next=ab_mcp_oauth%3Dauthorize' ),
			'our parameter behind the hash'        => array( 'https://example.test/#?ab_mcp_oauth=authorize' ),
			'another page of the site'             => array( 'https://example.test/shop/?ab_mcp_oauth=authorize' ),
			'another website'                      => array( 'https://evil.example/?ab_mcp_oauth=authorize' ),
			'a website that starts like this one'  => array( 'https://example.test.evil.example/?ab_mcp_oauth=authorize' ),
			'this site’s name before an @'         => array( 'https://example.test@evil.example/?ab_mcp_oauth=authorize' ),
			'another port'                         => array( 'https://example.test:8443/?ab_mcp_oauth=authorize' ),
			'another kind of address'              => array( 'ftp://example.test/?ab_mcp_oauth=authorize' ),
			'an address without a site'            => array( '/?ab_mcp_oauth=authorize' ),
			'an address that cannot be read'       => array( 'https:///?ab_mcp_oauth=authorize' ),
			'a list instead of an address'         => array( array( self::CONSENT ) ),
		);
	}

	#[DataProvider( 'otherSignIns' )]
	public function testAnyOtherSignInStaysAsItIs( $redirect_to ): void {
		self::assertSame( '', $this->above_the_form( $redirect_to ) );
		self::assertSame( '<p>Hello</p>', $this->above_the_form( $redirect_to, '<p>Hello</p>' ) );
	}

	public function testWhatAnotherPluginSaysThereStays(): void {
		$html = $this->above_the_form( self::CONSENT, '<p>Hello</p>' );

		self::assertStringStartsWith( '<p>Hello</p>', $html );
		self::assertStringContainsString( self::ADMIN, $html );
	}

	public function testOnlyTheSignInFormCarriesIt(): void {
		self::assertStringContainsString( self::ADMIN, $this->above_the_form( self::CONSENT, '', array( 'action' => 'login' ) ) );
		foreach ( array( 'lostpassword', 'register', 'confirm_admin_email' ) as $action ) {
			self::assertSame( '', $this->above_the_form( self::CONSENT, '', array( 'action' => $action ) ), $action );
		}
	}

	public function testASiteInAFolderKnowsItsOwnConsentPage(): void {
		// WordPress itself may lie in yet another folder; the consent page is
		// at the site's address.
		$GLOBALS['ab_test_home_url'] = 'https://example.test/blog';
		$GLOBALS['ab_test_site_url'] = 'https://example.test/blog/wp';

		self::assertStringContainsString( self::ADMIN, $this->above_the_form( 'https://example.test/blog/?ab_mcp_oauth=authorize' ) );
		self::assertSame( '', $this->above_the_form( 'https://example.test/?ab_mcp_oauth=authorize' ), 'The site at the root is another one.' );
		self::assertSame( '', $this->above_the_form( 'https://example.test/blog-2/?ab_mcp_oauth=authorize' ) );
	}

	public function testTheSameSiteIsRecognisedHoweverItsAddressIsWritten(): void {
		// Behind a proxy that ends HTTPS, WordPress builds the address to
		// return to with http although the site's address says https.
		self::assertStringContainsString( self::ADMIN, $this->above_the_form( 'http://example.test/?ab_mcp_oauth=authorize' ) );
		self::assertStringContainsString( self::ADMIN, $this->above_the_form( 'https://Example.test:443/?ab_mcp_oauth=authorize' ) );

		$GLOBALS['ab_test_home_url'] = 'http://localhost:8080';
		self::assertStringContainsString( self::ADMIN, $this->above_the_form( 'http://localhost:8080/?ab_mcp_oauth=authorize' ) );
		self::assertSame( '', $this->above_the_form( 'http://localhost/?ab_mcp_oauth=authorize' ) );
	}

	public function testWhereAnotherRightDecidesNoAdministratorIsNamed(): void {
		add_filter( 'ab_mcp_oauth_capability', static fn(): string => 'edit_pages' );
		$html = $this->above_the_form( self::CONSENT );

		self::assertStringContainsString( '<strong>Sign in to connect your AI assistant.</strong> Next you choose what it may do on this site.', $html );
		self::assertStringNotContainsString( 'administrator', $html );
	}

	public function testWithTheSignInOfAppsSwitchedOffItSaysNothing(): void {
		AB_MCP_Settings::set( 'oauth_enabled', false );
		self::assertSame( '', $this->above_the_form( self::CONSENT ), 'The consent page would refuse.' );
	}
}
