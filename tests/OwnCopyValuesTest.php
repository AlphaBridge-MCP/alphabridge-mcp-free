<?php
/**
 * What a value of this site says in its staging copy (AB_MCP_Own_Copy_Values):
 * the address, the folder and the prefix of the copy in every spelling a text
 * has them in, nothing that only begins like them, the lengths of a serialized
 * value right, and the way back to the very bytes of this site. The rows on a
 * real database: tests/integration/OwnCopyRowsTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Own_Copy_Values as Values;
use AB_MCP_Sync_Canon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/copy/class-own-copy-values.php';
require_once __DIR__ . '/../includes/sync/class-sync-canon.php';

final class OwnCopyValuesTest extends TestCase {

	private const ROOT = '/home/u/public_html';

	/** @param string[] $folders */
	private static function values( string $address = 'https://example.com', array $folders = array( self::ROOT . '/' ), string $name = 'staging' ): Values {
		return new Values(
			array(
				'address'  => $address,
				'folders'  => $folders,
				'prefix'   => 'wp_',
				'options'  => 'wp_options',
				'usermeta' => 'wp_usermeta',
			),
			$name,
			'abs1_'
		);
	}

	/** The text of this site and that of the copy, where «…» is what only the copy has. */
	private static function two( string $text ): array {
		return array( (string) preg_replace( '/«[^»]*»/', '', $text ), str_replace( array( '«', '»' ), '', $text ) );
	}

	private static function assert_says( string $copy, string $live, Values $values ): void {
		$kept = false;
		self::assertSame( $copy, $values->value( $live, $kept ) );
		self::assertSame( $live, $values->back()->value( $copy, $kept ), 'and back' );
		self::assertFalse( $kept );
	}

	/* ------------------------------------------------------- in a text */

	public static function found(): array {
		$json = static fn( string $url ): string => (string) json_encode( array( 'id' => 'a1', 'settings' => array( 'url' => $url, 'text' => 'Grüsse "x" </b>' ) ) );
		$url  = 'https://example.com%s/a.jpg';
		$out  = array(
			'JSON'            => array( $json( sprintf( $url, '' ) ), $json( sprintf( $url, '/staging' ) ) ),
			'JSON in JSON'    => array( $json( $json( sprintf( $url, '' ) ) ), $json( $json( sprintf( $url, '/staging' ) ) ) ),
			'three times so'  => array( $json( $json( $json( sprintf( $url, '' ) ) ) ), $json( $json( $json( sprintf( $url, '/staging' ) ) ) ) ),
			'folder in JSON'  => array( $json( self::ROOT . '/wp-content/' ), $json( self::ROOT . '/staging/wp-content/' ) ),
		);
		foreach ( array(
			'alone'                   => 'https://example.com«/staging»',
			'with a slash'            => 'https://example.com«/staging»/',
			'HTML'                    => '<p>Grüsse <a href="https://example.com«/staging»/kontakt/?a=1&amp;b=2#c">https://example.com«/staging»</a></p>',
			'srcset'                  => '<img srcset="https://example.com«/staging»/a.jpg 300w, https://example.com«/staging»/b.jpg 600w">',
			'CSS'                     => 'a{background:url(https://example.com«/staging»/a.png)}b{background:url(\'//example.com«/staging»/b.png\')}',
			'block'                   => '<!-- wp:image {"url":"https://example.com«/staging»/a.jpg","alt":"a \u0022b\u0022"} -->',
			'query'                   => 'https://example.com«/staging»/wp-login.php?redirect_to=https%3A%2F%2Fexample.com«%2Fstaging»%2Fwp-admin%2F&reauth=1',
			'query, small letters'    => 'https://example.org/?u=https%3a%2f%2fexample.com«%2fstaging»%2fx',
			'query, alone'            => 'https://example.org/?u=https%3A%2F%2Fexample.com«%2Fstaging»&t=1',
			'query of a query'        => 'https://example.org/?u=https%3A%2F%2Fexample.com«%2Fstaging»%3Fa%3D1',
			'no scheme'               => '//example.com«/staging»/x',
			'http'                    => 'http://example.com«/staging»/x',
			'capitals'                => 'HTTPS://EXAMPLE.COM«/staging»/X and https://Example.com«/staging»/x',
			'end of a sentence'       => 'See https://example.com«/staging». Or https://example.com«/staging»/x. (https://example.com«/staging»), https://example.com«/staging»: yes',
			'one below it'            => 'https://example.com«/staging»/staging/x',
			'twice'                   => 'https://example.com«/staging»/https://example.com«/staging»/',
			'folder'                  => self::ROOT . '«/staging»',
			'folder with a slash'     => self::ROOT . '«/staging»/',
			'file'                    => 'a="' . self::ROOT . '«/staging»/wp-content/x.log"',
			'folder of a stream'      => 'file://' . self::ROOT . '«/staging»/x',
			'folder in a query'       => 'https://example.com«/staging»/?f=%2Fhome%2Fu%2Fpublic_html«%2Fstaging»%2Fx',
			'folder ends a sentence'  => 'In ' . self::ROOT . '«/staging».',
			'list of folders'         => '/usr/lib:' . self::ROOT . '«/staging»/lib:/tmp',
		) as $what => $text ) {
			$out[ $what ] = self::two( $text );
		}
		return $out;
	}

	#[DataProvider( 'found' )]
	public function testTheCopySaysItsOwnAddressAndFolderAsTheyAreWrittenThere( string $live, string $copy ): void {
		self::assertNotSame( $live, $copy );
		self::assert_says( $copy, $live, self::values() );
	}

	public static function others(): array {
		return array_map(
			static fn( string $text ): array => array( $text ),
			array(
				'longer host'           => 'https://example.com.au/ https:\/\/example.com.au\/ //example.com.au',
				'longer name'           => 'https://example.community/',
				'port'                  => 'https://example.com:8080/',
				'goes on'               => 'https://example.com-x https://example.com_x https://example.com~x',
				'longer in a query'     => '?u=https%3A%2F%2Fexample.com.au%2F&v=https%3A%2F%2Fexample.community&w=https%3A%2F%2Fexample.com%3A8080%2F&x=https%3A%2F%2Fexample.com%2Eau',
				'below the host'        => 'https://www.example.com/ https://shop.example.com/',
				'mail'                  => 'info@example.com <a href="mailto:info@example.com">',
				'the name alone'        => 'example.com and https://example.org/example.com/',
				'longer folder'         => '/home/u/public_html2/x /home/u/public_html-old/ /home/u/public_html.bak %2Fhome%2Fu%2Fpublic_html2',
				'folder below another'  => '/mnt/home/u/public_html/x backup/home/u/public_html/x',
				'folder in an address'  => 'https://example.org/home/u/public_html/x',
				'folder above'          => '/home/u/public /home/u/',
				'folder in capitals'    => '/HOME/U/PUBLIC_HTML/',
				'nothing'               => '',
			)
		);
	}

	#[DataProvider( 'others' )]
	public function testWhatOnlyBeginsLikeItStays( string $text ): void {
		self::assert_says( $text, $text, self::values() );
	}

	public static function sites(): array {
		$out = array();
		foreach ( array(
			'in a folder'          => array( 'https://example.com/wp/', array( '/srv/www' ), 'https://example.com/wp«/staging-2»/wp-content/ https:\/\/example.com\/wp«\/staging-2»\/ https%3A%2F%2Fexample.com%2Fwp«%2Fstaging-2» https://example.com/wp-content/ https://example.com/ /srv/www«/staging-2»/ /srv/www2' ),
			'with a port'          => array( 'https://example.com:8443', array(), 'https://example.com:8443«/staging-2»/ https%3A%2F%2Fexample.com%3A8443«%2Fstaging-2»%2F https://example.com/ https://example.com:84430/' ),
			'international name'   => array( 'https://xn--bcher-kva.example.com', array(), 'https://xn--bcher-kva.example.com«/staging-2»/ {"url":"https://xn\u002d\u002dbcher-kva.example.com«/staging-2»/"}' ),
			'folder by two names'  => array( 'https://example.com', array( '/home/u/www/', '/data/u/www' ), '/home/u/www«/staging-2»/a /data/u/www«/staging-2»/b' ),
			'folder of its domain' => array( 'https://example.com', array( '/home/example.com' ), 'https://example.com«/staging-2»/ /home/example.com«/staging-2»/ https://example.org/home/example.com/' ),
			'drive'                => array( 'https://example.com', array( 'C:\sites\www/' ), 'C:\sites\www«\staging-2»/wp-content {"a":"C:\\\\sites\\\\www«\\\\staging-2»\\\\x"} C:/sites/www«/staging-2»/ C:\sites\www2' ),
			// "/app/" is a page as well as a folder; only what WordPress has in it tells.
			'folder of one name'   => array( 'https://example.com', array( '/app/' ), '/app«/staging-2»/wp-content/x.log {"d":"\/app«\/staging-2»\/wp-admin"} ?f=%2Fapp«%2Fstaging-2»%2Fwp-config.php <a href="/app/prices/"> /app/ {"url":"\/app\/"} ?f=%2Fapp%2F /app' ),
			'no folder of its own' => array( 'https://example.com', array( '/' ), 'https://example.com«/staging-2»/ / /x //' ),
			'signs of a pattern'   => array( 'https://example.com/a+b', array( '/home/u.v/(1)' ), 'https://example.com/a+b«/staging-2»/ https://example.com/aab/ /home/u.v/(1)«/staging-2»/ /home/uxv/(1)/' ),
		) as $what => list( $address, $folders, $text ) ) {
			$out[ $what ] = array( $address, $folders, ...self::two( $text ) );
		}
		return $out;
	}

	/** @param string[] $folders */
	#[DataProvider( 'sites' )]
	public function testEverySiteHasItsOwnAddressAndFolder( string $address, array $folders, string $live, string $copy ): void {
		self::assert_says( $copy, $live, self::values( $address, $folders, 'staging-2' ) );
	}

	public function testWithoutANameTheAddressOfTheCopyIsThatOfThisSite(): void {
		foreach ( self::found() as list( $live ) ) {
			self::assert_says( $live, $live, self::values( 'https://example.com', array( self::ROOT ), '' ) );
		}
	}

	/** One address in every spelling, whichever of the two rows it is from; two that are not the same are none. */
	public function testAnAddressIsTheSameWithEitherSchemeAndASlash(): void {
		self::assertSame( '//example.com/wp', Values::address( ' http://Example.com/wp/ ' ) );
		self::assertSame( Values::address( 'https://example.com' ), Values::address( 'http://example.com//' ) );
		self::assertNotSame( Values::address( 'https://example.com/WP' ), Values::address( 'https://example.com/wp' ) );
		self::assertSame( array( '', '', '' ), array_map( array( Values::class, 'address' ), array( '', 'example.com', 'ftp://example.com' ) ) );
	}

	/* ------------------------------------------------- serialized values */

	/** A value with the address and the folder at several places, as this site and as the copy has it. */
	private static function nested( string $name ): array {
		return array(
			'url'      => "https://example.com$name/ä/",
			'Grüsse'   => "Grüsse 😀 https://example.com$name",
			'list'     => array( 1, -2, 1.5, 0.1, 1e100, true, false, null, INF, self::ROOT . "$name/wp-content", 'other' ),
			'json'     => json_encode( array( 'u' => "https://example.com$name/" ) ),
			'inner'    => serialize( array( 'u' => "https://example.com$name/ü", 'o' => (object) array( 'deep' => serialize( "//example.com$name" ) ) ) ),
			7          => '";s:3:"x";}https://example.com' . $name . '";}',
		);
	}

	public static function serialized(): array {
		$two   = static fn( callable $make ): array => array( $make( '' ), $make( '/staging' ) );
		$text  = static fn( string $text ): string => 's:' . strlen( $text ) . ':"' . $text . '";';
		$c     = static fn( string $inside ): string => 'C:11:"ArrayObject":' . strlen( $inside ) . ':{' . $inside . '}';
		$url   = static fn( string $name ): string => "https://example.com$name/ü";
		return array(
			'array'               => $two( static fn( string $name ): string => serialize( self::nested( $name ) ) ),
			'text'                => $two( static fn( string $name ): string => serialize( $url( $name ) ) ),
			'text in text'        => $two( static fn( string $name ): string => serialize( serialize( serialize( $url( $name ) ) ) ) ),
			'object'              => $two( static fn( string $name ): string => serialize( (object) self::nested( $name ) ) ),
			'fields of a class'   => $two( static fn( string $name ): string => 'a:2:{i:0;O:8:"Demo\Log":3:{' . $text( "\0Demo\\Log\0file" ) . $text( self::ROOT . "$name/x.log" ) . $text( "\0*\0url" ) . $text( $url( $name ) ) . $text( 'n' ) . 'N;}i:1;r:2;}' ),
			'references'          => $two( static fn( string $name ): string => 'a:3:{i:0;' . $text( $url( $name ) ) . 'i:1;R:2;i:2;b:1;}' ),
			'enum'                => $two( static fn( string $name ): string => 'a:2:{i:0;E:11:"Demo\Kind:A";i:1;' . $text( $url( $name ) ) . '}' ),
			'own form, a value'   => $two( static fn( string $name ): string => 'a:1:{s:1:"c";' . $c( serialize( array( 'u' => $url( $name ) ) ) ) . '}' ),
			'own form, several'   => $two( static fn( string $name ): string => $c( 'x:i:0;' . serialize( array( $url( $name ) ) ) . ';m:a:0:{}' ) ),
			'own form, JSON'      => $two( static fn( string $name ): string => $c( (string) json_encode( array( 'u' => $url( $name ) ) ) ) ),
			'bytes as hex'        => $two( static fn( string $name ): string => 'S:' . strlen( $url( $name ) ) . ':"https://example.com' . $name . '/\c3\bc";' ),
			'white space around'  => $two( static fn( string $name ): string => " \n" . serialize( array( $url( $name ) ) ) . "\n" ),
		);
	}

	#[DataProvider( 'serialized' )]
	public function testASerializedValueReadsAsBeforeAndItsLengthsAreRight( string $live, string $copy ): void {
		self::assertNotSame( $live, $copy );
		self::assert_says( $copy, $live, self::values() );
	}

	public function testWhatIsReadFromItIsWhatItSays(): void {
		$kept = false;
		$copy = self::values()->value( serialize( self::nested( '' ) ), $kept );
		self::assertSame( serialize( self::nested( '/staging' ) ), serialize( unserialize( $copy, array( 'allowed_classes' => false ) ) ) );
	}

	/** A name something is looked up by stays, as the takeover compares it. */
	public function testTheKeysOfAValueStay(): void {
		$value = serialize( array( 'https://example.com/a' => 1, self::ROOT => array( 'https://example.com' => 'x' ) ) );
		self::assert_says( $value, $value, self::values() );
	}

	public static function broken(): array {
		$url = 's:19:"https://example.com";';
		return array_map(
			static fn( string $value ): array => array( $value ),
			array(
				'wrong length'          => 'a:1:{i:0;s:20:"https://example.com";}',
				'too few'               => "a:2:{i:0;$url}",
				'too many'              => "a:1:{i:0;{$url}i:1;$url}",
				'cut off'               => "a:2:{i:0;{$url}i:1;s:19:\"https://exam",
				'goes on'               => "a:1:{i:0;$url}x",
				'text goes on'          => 's:19:"https://example.com";s:1:"x";',
				'unknown sign'          => "a:2:{i:0;{$url}i:1;X:1;}",
				'a key that is none'    => "a:1:{b:1;$url}",
				'a class that is none'  => 'O:4:"De;o":1:{s:1:"u";' . $url . '}',
				'a length of its own'   => 'a:01:{i:0;' . $url . '}',
				'own form, unknown'     => 'C:4:"Demo":22:{19|https://example.com}',
				'own form, its length'  => 'C:4:"Demo":23:{https://example.com}',
				'hex of its own'        => 'S:20:"https://example.com\2F";',
				'in JSON'               => (string) json_encode( array( 'settings' => serialize( array( 'url' => 'https://example.com' ) ) ) ),
				'in JSON in JSON'       => (string) json_encode( array( 'a' => json_encode( array( serialize( 'https://example.com' ) ) ) ) ),
				'deeper than it reads'  => array_reduce( range( 1, 20 ), static fn( string $inner ): string => serialize( $inner ), 'https://example.com' ),
			)
		);
	}

	#[DataProvider( 'broken' )]
	public function testAValueThatDoesNotReadToItsEndStaysAndIsSaid( string $value ): void {
		$kept = false;
		self::assertSame( $value, self::values()->value( $value, $kept ) );
		self::assertTrue( $kept );
	}

	public function testOneThatHasNothingOfThisSiteIsNotSaid(): void {
		$kept = false;
		foreach ( array( 'a:1:{i:0;s:3:"https://example.com.au";}', 'a:2:{i:0;s:1:"x";}' ) as $value ) {
			self::assertSame( $value, self::values()->value( $value, $kept ) );
		}
		self::assertFalse( $kept );
	}

	public function testABrokenValueInAnotherStaysAndTheRestIsChanged(): void {
		$made = static fn( string $name ): string => serialize( array( 'a:1:{i:0;s:3:"https://example.com";}', "https://example.com$name" ) );
		$kept = false;
		self::assertSame( $made( '/staging' ), self::values()->value( $made( '' ), $kept ) );
		self::assertTrue( $kept );
	}

	/** The way it goes does not grow with what stands in a value. */
	public function testALongRowOfStrokesIsReadInOneGo(): void {
		$value = str_repeat( '\\', 400000 ) . ' /home/' . str_repeat( '/home/u/', 50000 ) . ' https://example.com.au';
		$from  = microtime( true );
		self::assert_says( $value, $value, self::values() );
		self::assertLessThan( 2.0, microtime( true ) - $from );
	}

	/* ------------------------------------------------------ in a row */

	/** @return array The row and what is counted of it. */
	private static function row( string $table, array $columns, array $row, ?Values $values = null ): array {
		$count = array( 'changed' => 0, 'kept' => 0 );
		$made  = array();
		foreach ( $columns as $name => $column ) {
			list( $type, $max, $charset ) = $column + array( 'varchar', 255, 'utf8mb4' );
			$made[]                       = compact( 'name', 'type', 'charset', 'max' );
		}
		return array( ( $values ?? self::values() )->row( $table, $made, $row, $count ), $count['changed'], $count['kept'] );
	}

	public function testOnlyTextIsChangedAndEachValueIsCounted(): void {
		$url = 'https://example.com';
		$has = $url . '/staging';
		self::assertSame(
			array( array( '1', $has, $has, $has, $url, $url, $url, null, 'x' ), 3, 0 ),
			self::row(
				'wp_any',
				array( 'id' => array( 'bigint', null, 'latin1' ), 'a' => array( 'varchar' ), 'b' => array( 'longtext' ), 'c' => array( 'json', null ), 'd' => array( 'longblob', null, '' ), 'e' => array( 'varbinary', 99, '' ), 'f' => array( 'enum', 30 ), 'g' => array( 'text' ), 'h' => array( 'text' ) ),
				array( '1', $url, $url, $url, $url, $url, $url, null, 'x' )
			)
		);
	}

	/** A short text counts its signs, a long one its bytes, as the database does. */
	#[TestWith( array( 'varchar', 30, 'utf8mb4', 'üüü', true ) )]
	#[TestWith( array( 'varchar', 29, 'utf8mb4', 'üüü', false ) )]
	#[TestWith( array( 'char', 30, 'utf8', 'üüü', true ) )]
	#[TestWith( array( 'varchar', 30, 'latin1', "\xfc\xfc\xfc", true ) )]
	#[TestWith( array( 'varchar', 29, 'latin1', "\xfc\xfc\xfc", false ) )]
	#[TestWith( array( 'tinytext', 33, 'utf8mb4', 'üüü', true ) )]
	#[TestWith( array( 'tinytext', 32, 'utf8mb4', 'üüü', false ) )]
	public function testAValueThatWouldBeLongerThanItsColumnStaysAndIsCounted( string $type, int $max, string $charset, string $end, bool $fits ): void {
		$live = 'https://example.com' . $end;
		self::assertSame(
			array( array( $fits ? 'https://example.com/staging' . $end : $live ), $fits ? 1 : 0, $fits ? 0 : 1 ),
			self::row( 'wp_any', array( 'a' => array( $type, $max, $charset ) ), array( $live ) )
		);
	}

	public function testThePrefixIsChangedInTheNamesOfRightsAndNowhereElse(): void {
		$options  = array( 'option_id' => array( 'bigint', null, '' ), 'option_name' => array( 'varchar', 191 ), 'option_value' => array( 'longtext' ) );
		$usermeta = array( 'meta_key' => array( 'varchar', 255 ), 'meta_value' => array( 'longtext' ) );
		foreach ( array(
			array( 'wp_options', $options, array( '1', 'wp_user_roles', 'wp_user_roles' ), array( '1', 'abs1_user_roles', 'wp_user_roles' ) ),
			array( 'WP_OPTIONS', $options, array( '1', 'wp_user_roles', '' ), array( '1', 'abs1_user_roles', '' ) ),
			array( 'wp_options', $options, array( '1', 'wp_user_roles_old', 'x' ), null ),
			array( 'wp_options', $options, array( '1', 'wp_page_for_privacy_policy', 'x' ), null ),
			array( 'wp_options', $options, array( '1', 'https://example.com', 'x' ), null ),
			array( 'wp_usermeta', $usermeta, array( 'wp_capabilities', 'wp_x' ), array( 'abs1_capabilities', 'wp_x' ) ),
			array( 'wp_usermeta', $usermeta, array( 'wp_', 'x' ), array( 'abs1_', 'x' ) ),
			array( 'wp_usermeta', $usermeta, array( 'a_wp_level', 'x' ), null ),
			array( 'wp_usermeta', $usermeta, array( 'wpx', 'x' ), null ),
			array( 'wp_usermeta', $usermeta, array( 'nickname', 'wp_user_roles' ), null ),
			array( 'wp_usermeta', $usermeta, array( 'https://example.com/', 'x' ), null ),
			array( 'wp_postmeta', $usermeta, array( 'wp_capabilities', 'wp_user_roles' ), null ),
		) as list( $table, $columns, $live, $copy ) ) {
			self::assertSame( array( $copy ?? $live, null === $copy ? 0 : 1, 0 ), self::row( $table, $columns, $live ), $live[0] . $live[1] );
			self::assertSame( $live, self::row( $table, $columns, $copy ?? $live, self::values()->back() )[0] );
		}
		$long = 'wp_' . str_repeat( 'x', 251 );
		self::assertSame( array( array( $long, 'x' ), 0, 1 ), self::row( 'wp_usermeta', $usermeta, array( $long, 'x' ) ) );
	}

	/* -------------------------------------- as the takeover compares it */

	private static function form( string $raw ): string {
		$acc = AB_MCP_Sync_Canon::acc();
		$ctx = AB_MCP_Sync_Canon::context( array( 'https://example.com', 'https://example.com/staging' ), static fn() => false );
		return (string) AB_MCP_Sync_Canon::encode( AB_MCP_Sync_Canon::value( $raw, $ctx, $acc, 'post', 'meta:x' ) );
	}

	/** What of the two tables above the takeover reads as the same text on both sites. */
	private const SAME = array( 'JSON', 'JSON in JSON', 'three times so', 'alone', 'with a slash', 'HTML', 'srcset', 'CSS', 'block', 'query of a query', 'no scheme', 'http', 'end of a sentence', 'twice', 'text', 'text in text', 'white space around' );

	/** One of each kind it reads as another text: once it knows the spelling, the line here fails and goes. */
	public static function read_otherwise(): array {
		$object = static fn( string $name ): string => serialize( (object) array( 'u' => "https://example.com$name/a" ) );
		return array(
			'host in capitals'                 => self::two( 'HTTPS://EXAMPLE.COM«/staging»/X' ),
			'%2F not in the query of one'      => self::two( 'redirect=https%3A%2F%2Fexample.com«%2Fstaging»%2Fx' ),
			'%2f in small letters'             => self::two( 'https://example.org/?u=https%3a%2f%2fexample.com«%2fstaging»%2fx' ),
			'JSON in JSON with text around it' => self::two( 'x {"j":"{\"u\":\"https:\\\\\/\\\\\/example.com«\\\\\/staging»\\\\\/a\"}"}' ),
			'folder'                           => self::two( self::ROOT . '«/staging»/x' ),
			'object, which it locks'           => array( $object( '' ), $object( '/staging' ) ),
			'below the name of the copy'       => self::two( 'https://example.com«/staging»/staging/x' ),
		);
	}

	#[DataProvider( 'read_otherwise' )]
	public function testWhatTheCopySaysItsOwnWayWhereTheTakeoverReadsNoAddress( string $live, string $copy ): void {
		self::assert_says( $copy, $live, self::values() );
		self::assertNotSame( self::form( $live ), self::form( $copy ) );
	}

	public function testAFreshCopyIsToTheTakeoverWhatThisSiteIs(): void {
		$same = array_keys( array_filter( self::found() + self::serialized(), static fn( array $two ): bool => self::form( $two[0] ) === self::form( $two[1] ) ) );
		self::assertSame( self::SAME, $same );
		$list = static fn( string $name ): string => serialize( array( 'u' => "https://example.com$name/ü", 'in' => serialize( array( "//example.com$name" ) ), 'j' => json_encode( array( "https://example.com$name" ) ) ) );
		self::assertSame( self::form( $list( '' ) ), self::form( $list( '/staging' ) ) );
	}
}
