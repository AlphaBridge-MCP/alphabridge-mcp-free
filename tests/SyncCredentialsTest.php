<?php
/**
 * The credential check of the takeover (AB_MCP_Sync_Credentials, Z8
 * decision 9): by the names AB_MCP_Redactor::redacts_key() redacts, over
 * the unpacked value of the smallest unit — the name of the unit makes it
 * B9, a field inside it (serialized, nested, JSON in a text, a list of name
 * and value) mixed; what does not unpack is unreadable, never clean.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Canon;
use AB_MCP_Sync_Credentials;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/sync/class-sync-credentials.php';

final class SyncCredentialsTest extends TestCase {

	protected function setUp(): void {
		ab_test_reset();
	}

	public static function units(): array {
		return array(
			'a name: exact'                 => array( 'password', 'x', 'b9', array() ),
			'a name: compound'              => array( 'stripe_secret_key', 'x', 'b9', array() ),
			'a name: camelCase'             => array( 'accessToken', 'x', 'b9', array() ),
			'a name: dashes'                => array( 'client-secret', 'x', 'b9', array() ),
			'a name about one'              => array( 'hasPassword', '1', 'clean', array() ),
			'a field, serialized'           => array( 'acme_settings', serialize( array( 'title' => 'x', 'apiKey' => 'y' ) ), 'mixed', array( 'apiKey' ) ),
			'a field, nested'               => array( 'acme_settings', serialize( array( 'mail' => array( 'smtp' => array( 'smtp_pass' => 'y' ) ) ) ), 'mixed', array( 'mail.smtp.smtp_pass' ) ),
			'a field, nested serialized'    => array( 'acme_settings', serialize( array( 'raw' => serialize( array( 'token' => 'y' ) ) ) ), 'mixed', array( 'raw.token' ) ),
			'a field, JSON in a text'       => array( 'acme_settings', '{"service":{"refresh_token":"y"}}', 'mixed', array( 'service.refresh_token' ) ),
			'a field, JSON list'            => array( 'acme_settings', '[{"x":1},{"client_secret":"y"}]', 'mixed', array( '1.client_secret' ) ),
			'a list of name and value'      => array( 'acme_form', serialize( array( array( 'name' => 'api_key', 'value' => 'y' ) ) ), 'mixed', array( '0.api_key' ) ),
			'a list of key and value'       => array( 'acme_form', serialize( array( array( 'key' => 'Authorization', 'value' => 'y' ) ) ), 'mixed', array( '0.Authorization' ) ),
			'two fields'                    => array( 'acme', serialize( array( 'password' => 'a', 'secret' => 'b', 'title' => 'c' ) ), 'mixed', array( 'password', 'secret' ) ),
			'harmless words'                => array( 'acme', serialize( array( 'token_count' => 3, 'password_hint' => 'x', 'showPassword' => true ) ), 'clean', array() ),
			'plain text'                    => array( 'acme', 'my password is not here as a name', 'clean', array() ),
			'an object'                     => array( 'acme', 'O:8:"stdClass":1:{s:5:"token";s:1:"y";}', 'unreadable', array() ),
			'a broken value'                => array( 'acme', 'a:1:{i:0;i:1;i:1;i:2;}', 'unreadable', array() ),
			'an int key'                    => array( 'acme', serialize( array( 0 => 'x' ) ), 'clean', array() ),
			'a JSON string literal'         => array( 'acme', json_encode( json_encode( array( 'api_key' => 'y' ) ) ), 'mixed', array( 'api_key' ) ),
			'JSON literal in serialized'    => array( 'acme', serialize( array( 'raw' => json_encode( json_encode( array( 'nested' => array( 'clientSecret' => 'y' ) ) ) ) ) ), 'mixed', array( 'raw.nested.clientSecret' ) ),
			'a plain JSON string literal'   => array( 'acme', '"nur Text"', 'clean', array() ),
		);
	}

	#[DataProvider( 'units' )]
	public function testEachUnitIsCleanB9MixedOrUnreadable( string $name, string $value, string $state, array $fields ): void {
		$check = AB_MCP_Sync_Credentials::unit( $name, $value );
		self::assertSame( $state, $check['state'] );
		self::assertSame( $fields, $check['fields'] );
		self::assertStringNotContainsString( '"y"', json_encode( $check ), 'Never a value.' );
	}

	public function testTooDeepJsonIsUnreadable(): void {
		$json = str_repeat( '[', 600 ) . str_repeat( ']', 600 );
		self::assertSame( 'unreadable', AB_MCP_Sync_Credentials::unit( 'acme', $json )['state'] );
	}

	public function testWhatIsNotReadToItsEndLocksAndIsNeverClean(): void {
		// 66 nested arrays, the name of a credential at the bottom: deeper
		// than the walk reads (MAX_DEPTH 64), within what json_decode() reads.
		$deep = '{"api_key":"y"}';
		for ( $i = 0; $i < 66; $i++ ) {
			$deep = '[' . $deep . ']';
		}
		self::assertIsArray( json_decode( $deep, true ) );
		$check = AB_MCP_Sync_Credentials::unit( 'acme', $deep );
		self::assertSame( 'unreadable', $check['state'] );
		$acc = AB_MCP_Sync_Canon::acc();
		self::assertTrue( AB_MCP_Sync_Credentials::note( $acc, 'post', 'meta:acme', $check ) );
		self::assertSame( array( '*:unreadable_value' ), array_column( $acc['locks'], 'key' ) );
		self::assertSame( 'meta:acme', $acc['locks'][0]['at'] );

		$acc = AB_MCP_Sync_Canon::acc();
		AB_MCP_Sync_Credentials::note( $acc, 'post', 'meta:obj', AB_MCP_Sync_Credentials::unit( 'obj', 'O:8:"stdClass":1:{s:5:"token";s:1:"y";}' ) );
		self::assertSame( array( '*:php_object' ), array_column( $acc['locks'], 'key' ), 'An object locks as one.' );
	}

	public function testANameASiteRedactsOnTopCounts(): void {
		self::assertSame( 'clean', AB_MCP_Sync_Credentials::unit( 'acme_pin', 'x', array() )['state'] );
		self::assertSame( 'b9', AB_MCP_Sync_Credentials::unit( 'acme_pin', 'x', array( 'acme_pin' ) )['state'] );
	}

	/** @return array<string,array{0:string,1:mixed,2:bool}> A setting of a theme, its value, whether it looks like a key. */
	public static function settings(): array {
		$mixed = 'Ab3dEf6hIj9kLm2nOp5qRs8t';
		return array(
			'a word of a key in its name'            => array( 'gmap_id', 'karte', true ),
			'the same in one word'                   => array( 'gmapId', 'karte', true ),
			'a number behind the word'               => array( 'password_1', 'geheim', true ),
			'and behind it without a line'           => array( 'zz-token2', 'geheim', true ),
			'two words'                              => array( 'zz-client-id', '12', true ),
			'an app id in one word'                  => array( 'fb_appid', '1234567890', true ),
			'a number is no exception'               => array( 'zz_api', 12345678, true ),
			'a field below it'                       => array( 'zz_dienst', array( 'an' => true, 'token' => 'abc' ), true ),
			'a field in a packed text'               => array( 'zz_dienst', '{"dienst":{"zz-key":"abc"}}', true ),
			'a name in a longer text'                => array( 'zz_fuss', '<div data-key="abc">x</div>', true ),
			'a list of name and value'               => array( 'zz_felder', array( array( 'name' => 'zz_auth', 'value' => 'abc' ) ), true ),
			'below a name of a key'                  => array( 'recaptcha', array( 'site' => 'abc' ), true ),
			'a known beginning'                      => array( 'kartendienst', 'AI' . 'zaSyA1', true ),
			'another one'                            => array( 'zz_dienst', 'SG' . '.abc.def', true ),
			'a known end'                            => array( 'zz_dienst', '0123456789abcdef-us12', true ),
			'a known beginning in a longer text'     => array( 'zz_fuss', 'Karte von https://karten.test/js?v=3&k=AI' . 'zaSyA1234567890abcdef, neu', true ),
			'24 signs of all sorts'                  => array( 'zz_dienst', $mixed, true ),
			'23 of them'                             => array( 'zz_dienst', substr( $mixed, 0, 23 ), false ),
			'24 signs in small letters'              => array( 'zz_dienst', strtolower( $mixed ), true ),
			'24 signs in capital letters'            => array( 'zz_dienst', strtoupper( $mixed ), true ),
			'24 letters alone'                       => array( 'zz_wort', 'donaudampfschifffahrtsgesellschaft', false ),
			'24 digits alone'                        => array( 'zz_zahl', '123456789012345678901234', false ),
			'a UUID'                                 => array( 'zz_dienst', '123e4567-e89b-12d3-a456-426614174000', true ),
			'24 of them in the address of a service' => array( 'zz_dienst', 'https://haken.test/dienste/T0/' . $mixed, true ),
			'a color under the name of a key'        => array( 'key_color', '#123456', false ),
			'a color of the site there'              => array( 'key-color', 'var(--ast-global-color-0)', false ),
			'a color by the device there'            => array( 'key-color', array( 'desktop' => 'rgba( 1, 2, 3, 0.5 )', 'mobile' => '' ), false ),
			'no color there'                         => array( 'key_color', 'abc', true ),
			'a color without the word'               => array( 'password_1', '#123456', true ),
			'yes and no'                             => array( 'zz-api', true, false ),
			'a switch as a number'                   => array( 'googleFontApi', 1, false ),
			'a switch as a text'                     => array( 'googleFontApi', '1', false ),
			'a switch as a word'                     => array( 'zz_captcha', 'on', false ),
			'two digits are none'                    => array( 'zz_api', 12, true ),
			'a switch of a license'                  => array( 'zz_license_active', 1, true ),
			'nothing'                                => array( 'zz_api_key_2', '', false ),
			'nothing in a list'                      => array( 'zz_key', array( 'a' => '', 'b' => array(), 'c' => null, 'd' => false ), false ),
			'a color'                                => array( 'accent', '#aa0000', false ),
			'a size'                                 => array( 'button-radius', 50, false ),
			'a word that only begins so'             => array( 'zz_author', 'Anna', false ),
			'and one that ends so'                   => array( 'zz-compass', 'Nord', false ),
			'a greeting'                             => array( 'zz_fuss', 'Danke und xoxo, Anna', false ),
			'a font'                                 => array( 'body-font-family', "'Open Sans', sans-serif", false ),
			'the address of an image'                => array( 'background_image', 'https://kopie.test/wp-content/uploads/2026/12/Bild-Mein-Urlaub-2026-1024x768.jpg', false ),
			'an image in the text itself'            => array( 'zz_bild', 'url(data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk)', false ),
		);
	}

	/** By the name of the setting and of each field below it, and by the value (rule 6). */
	#[DataProvider( 'settings' )]
	public function testASettingOfAThemeThatLooksLikeAKey( string $name, mixed $value, bool $is ): void {
		self::assertSame( $is, AB_MCP_Sync_Credentials::looks_like_key( $name, $value ) );
		self::assertSame( $is, AB_MCP_Sync_Credentials::looks_like_key( 'zz_gruppe', array( $name => $value ) ), 'As a field of another setting.' );
	}

	/** What the site redacts on top counts for a setting of its theme as well. */
	public function testASettingOfAThemeByTheNamesASiteRedacts(): void {
		// The name next to the value decides, also below a name whose value may be a color.
		self::assertTrue( AB_MCP_Sync_Credentials::looks_like_key( 'key_color', array( 'password_1' => '#123456' ) ) );
		self::assertFalse( AB_MCP_Sync_Credentials::looks_like_key( 'key_color', array( 'normal' => '#123456' ) ) );
		// What a theme notes for itself of a license holds a setting that has it inside a text, where theme_kept() takes nothing out.
		foreach ( array( '{"color":"#123456","license_code":"abc def"}', 'a:1:{s:13:"purchase_code";s:3:"abc";}', array( 'inner' => '{"licence":{"code":"abc"}}' ) ) as $text ) {
			self::assertTrue( AB_MCP_Sync_Credentials::looks_like_key( 'zz_gestaltung', $text ) );
		}
		self::assertFalse( AB_MCP_Sync_Credentials::looks_like_key( 'zz_gestaltung', '{"color":"#123456","license_code":""}' ) );
		// An address that answers with data is no file.
		self::assertTrue( AB_MCP_Sync_Credentials::looks_like_key( 'zz_feed', 'https://example.test/v1/9f1c2d3e-4b5a-4c6d-8e7f-0a1b2c3d4e5f.json' ) );
		self::assertFalse( AB_MCP_Sync_Credentials::looks_like_key( 'zz_bild', 'https://example.test/9f1c2d3e-4b5a-4c6d-8e7f-0a1b2c3d4e5f.webp' ) );
		self::assertFalse( AB_MCP_Sync_Credentials::looks_like_key( 'zz_kunde', 'abc' ) );
		self::assertTrue( AB_MCP_Sync_Credentials::looks_like_key( 'zz_kunde', 'abc', array( 'zz_kunde' ) ) );
	}

	/**
	 * Prüft: a setting with the symbol of an SVG in its HTML, whose path is of
	 * whole numbers, is no key, as it stands or in a data address; one with a key
	 * beside that symbol is, and so is one whose attribute d holds a key, by its
	 * other letters or without the command every path begins with.
	 * Sonst: the HTML of a header with a symbol stays on the copy.
	 */
	public function testThePathOfASymbolIsNoKeyAndHidesNone(): void {
		$path = 'M504 256c0-137-111-248-248-248S8 119 8 256s111 248 248 248 248-111 248-248z';
		$svg  = static fn( string $d, string $more = '' ): string => '<p>Hallo' . $more . '</p><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><path d="' . $d . '"/></svg>';
		$key  = 'AIza' . 'SyZitronenfalter4711Admiral0815';
		$is   = static fn( string $value ): bool => AB_MCP_Sync_Credentials::looks_like_key( 'zz_kopf', $value );
		$data = static fn( string $html ): string => '.a{background:url("data:image/svg+xml,' . rawurlencode( $html ) . '")}';
		foreach ( array( 'raw' => static fn( string $html ): string => $html, 'data' => $data ) as $how => $as ) {
			self::assertFalse( $is( $as( $svg( $path ) ) ), $how );
			self::assertFalse( $is( $as( str_replace( '"', "'", $svg( $path ) ) ) ), $how );
			self::assertTrue( $is( $as( $svg( $path, ' ' . $key ) ) ), $how . ', a key beside it' );
			self::assertTrue( $is( $as( $svg( $key ) ) ), $how . ', a key in d' );
			self::assertTrue( $is( $as( $svg( 'M1 2' . $key ) ) ), $how . ', a key behind a path' );
			self::assertTrue( $is( $as( $svg( '4c8s15z16h23q42a48L15m16C23' ) ) ), $how . ', no path without its first command' );
		}
	}

	public function testB9IsCountedAndLeftOutMixedLocks(): void {
		$acc = AB_MCP_Sync_Canon::acc();
		self::assertFalse( AB_MCP_Sync_Credentials::note( $acc, 'post', 'meta:api_key', AB_MCP_Sync_Credentials::unit( 'api_key', 'x' ) ) );
		self::assertTrue( AB_MCP_Sync_Credentials::note( $acc, 'post', 'meta:acme', AB_MCP_Sync_Credentials::unit( 'acme', serialize( array( 'token' => 'y' ) ) ) ) );
		self::assertTrue( AB_MCP_Sync_Credentials::note( $acc, 'post', 'meta:title', AB_MCP_Sync_Credentials::unit( 'title', 'x' ) ) );
		self::assertSame( array( 'meta:api_key' ), $acc['credentials']['b9'] );
		self::assertSame( array( array( 'unit' => 'meta:acme', 'fields' => array( 'token' ) ) ), $acc['credentials']['mixed'] );
		self::assertSame( array( '*:credential_field' ), array_column( $acc['locks'], 'key' ) );
		self::assertSame( 'meta:acme', $acc['locks'][0]['at'] );
	}

	public function testAtMostFiftyPathsAreNamed(): void {
		$value = array();
		for ( $i = 0; $i < 80; $i++ ) {
			$value[ "k$i" ] = array( 'token' => 'y' );
		}
		self::assertCount( AB_MCP_Sync_Credentials::MAX_PATHS, AB_MCP_Sync_Credentials::unit( 'acme', serialize( $value ) )['fields'] );
	}
}
