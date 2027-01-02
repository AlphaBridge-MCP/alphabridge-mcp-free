<?php
/**
 * What plugins of this site would do past WordPress from a staging copy it
 * makes of itself: of the pictures that lie in a store outside the server none
 * is deleted and none is written over (WP Offload Media), while the copy shows
 * them from there (AB_MCP_Own_Copy_Quiet, AB_MCP_Own_Copy_Left).
 *
 * With the plugin itself, where the environment names its folder
 * (AB_IT_OFFLOAD_MEDIA); the store is a stand-in on this
 * computer (support/own-copy-store.php). What holds without them is a case of
 * its own.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-own-copy-stands.php';

final class OwnCopyPluginsTest extends TestCase {

	use OwnCopyFolder;
	use OwnCopyStands;

	private const ITS = 'The copy';

	/** The access to a store; nothing opens with it. */
	private const ACCESS = array( 'access-key-id' => 'placeholder', 'secret-access-key' => 'placeholder' );

	/** What else WP Offload Media has set: each picture goes to the store under its own name and is deleted here. */
	private const STORE = array( 'provider' => 'aws', 'bucket' => 'it-bucket', 'region' => 'eu-central-1', 'copy-to-s3' => true, 'serve-from-s3' => true, 'remove-local-file' => true, 'object-versioning' => false, 'enable-object-prefix' => true, 'object-prefix' => 'wp-content/uploads/', 'use-yearmonth-folders' => true, 'delivery-provider' => 'other', 'enable-delivery-domain' => true, 'delivery-domain' => 'media.example.org', 'force-https' => false );

	/* ------------------------------------------------------------ helpers */

	/** This site has these plugins of the tests, and the plugin in the folder the environment names, if any; the copy gets them from what this gives, which goes into stands(). Afterwards the site is as it was. */
	private function with( array $names, string $env = '', string $plugin = '' ): callable {
		$own = '' === $env ? '' : (string) getenv( $env );
		if ( '' !== $env && ! is_file( "$own/$plugin" ) ) {
			self::markTestSkipped( "No $plugin here." );
		}
		$folder       = WP_CONTENT_DIR . '/mu-plugins';
		$made         = ! is_dir( $folder ) && mkdir( $folder );
		$there        = $this->files;
		$this->undo[] = static function () use ( $there, $folder, $made ): void {
			// Only what this case put below this site of the tests.
			array_map( 'unlink', array_keys( array_diff_key( self::files(), $there ) ) );
			$made && rmdir( $folder );
			array_map( 'unlink', (array) glob( self::store( '*' ) ) );
			AB_MCP_IT_Sites::reset( 'a' );
		};
		foreach ( array( 'permalink_structure' => '/%postname%/', 'rewrite_rules' => '' ) as $name => $value ) {
			$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->options, array( 'option_value' => $value ), array( 'option_name' => $name ) );
		}
		wp_cache_flush();
		$this->web_server( 'htaccess' );
		if ( '' !== $env ) {
			symlink( $own, WP_PLUGIN_DIR . '/' . basename( $own ) );
		}
		$put = static function ( string $to ) use ( $names ): void {
			foreach ( $names as $name ) {
				copy( __DIR__ . "/support/own-copy-$name.php", "$to/it-$name.php" );
			}
		};
		$put( $folder );
		return static fn() => $put( self::folder( '/wp-content/mu-plugins' ) );
	}

	/** The file the store keeps under this key. */
	private static function store( string $key ): string {
		return dirname( AB_MCP_IT_Sites::docroot( 'a' ) ) . '/run/it-store-' . ( '*' === $key ? $key : rawurlencode( $key ) );
	}

	/** Every picture of the store by its bytes. */
	private static function stored(): array {
		$all = array();
		foreach ( (array) glob( self::store( '*' ) ) as $file ) {
			$all[ rawurldecode( substr( basename( $file ), 9 ) ) ] = sha1_file( $file );
		}
		return $all;
	}

	/** What changed the store since the last time. */
	private static function changed(): array {
		return array_values( preg_grep( '/^store (?!GET|HEAD)/', self::left( self::live_prefix() ) ) );
	}

	/** A request of the REST API of the copy, or of this site (''), by an administrator. */
	private function rest( string $in, string $method, string $route, $body = null, array $headers = array() ): array {
		$nonce = $this->goes( "$in/wp-admin/admin-ajax.php?action=rest-nonce" )['body'];
		$said  = $this->goes( "$in/index.php?rest_route=$route", array( 'method' => $method, 'headers' => array( 'X-WP-Nonce' => $nonce ) + $headers ) + ( null === $body ? array() : array( 'body' => $body ) ) );
		self::assertContains( $said['status'], array( 200, 201 ), $route . ': ' . $said['body'] );
		return json_decode( $said['body'], true );
	}

	/** A picture, each name another one. */
	private static function picture( string $name ): string {
		$image = imagecreatetruecolor( 400, 300 );
		imagefill( $image, 0, 0, crc32( $name ) & 0xffffff );
		ob_start();
		imagepng( $image );
		return (string) ob_get_clean();
	}

	/** Somebody uploads it. */
	private function uploads( string $in, string $name ): array {
		return $this->rest( $in, 'POST', '/wp/v2/media', self::picture( $name ), array( 'Content-Type' => 'image/png', 'Content-Disposition' => "attachment; filename=\"$name\"" ) );
	}

	/* --------------------------------------------------- without a plugin */

	/** What each of them asks, and what it would find; on this site nobody answers. */
	public function testWhatIsHeldIsHeldWhetherThePluginIsThereOrNot(): void {
		global $wpdb;
		$puts = $this->with( array( 'outside' ) );
		self::sql( $wpdb->prepare( "INSERT INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( 'tantan_wordpress_s3', %s, 'on' ), ( 'aws_settings', 'x', 'off' )", serialize( self::ACCESS + self::STORE ) ) );
		$this->stands( 'htaccess', $puts );
		self::assertSame( serialize( self::STORE ), self::one( "SELECT option_value FROM abs1_options WHERE option_name = 'tantan_wordpress_s3'" ) );
		self::assertSame( '0', self::one( "SELECT COUNT(*) FROM abs1_options WHERE option_name = 'aws_settings'" ) );
		self::assertSame( serialize( self::ACCESS + self::STORE ), self::one( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'tantan_wordpress_s3'" ) );
		foreach ( array( '', '/staging' ) as $in ) {
			$held = '' !== $in;
			self::assertSame( $held, $this->call( $in, 'apply_filters', array( 'as3cf_pre_handle_item_remove-provider', false ) ) );
			self::assertSame( $held, 'http_request_not_executed' === ( ( (array) $this->call( $in, 'apply_filters', array( 'as3cf_pre_handle_item_upload', false ) ) )[0] ) );
		}
	}

	/* ------------------------------------------------- pictures in a store */

	public function testNoPictureInTheStoreOfThisSiteGoesOrBecomesAnother(): void {
		global $wpdb;
		$puts = $this->with( array( 'outside', 'store' ), 'AB_IT_OFFLOAD_MEDIA', 'wordpress-s3.php' );
		$this->logs_in( '' );
		$this->switches_on( 'amazon-s3-and-cloudfront', '' );
		self::sql( $wpdb->prepare( "REPLACE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( 'tantan_wordpress_s3', %s, 'on' )", serialize( self::ACCESS + self::STORE ) ) );
		$all = array();
		foreach ( array( 'one', 'two', 'three' ) as $name ) {
			$all[ $name ] = $this->uploads( '', "it-$name.png" );
			self::assertStringStartsWith( 'http://media.example.org/wp-content/uploads/', $all[ $name ]['source_url'] );
		}
		$stored = self::stored();
		self::assertGreaterThan( 5, count( $stored ), 'each picture and its sizes' );
		self::assertSame( array(), glob( WP_CONTENT_DIR . '/uploads/*/*/it-*' ), 'they lie in the store only' );
		$this->rest( '', 'POST', '/wp/v2/posts', array( 'title' => 'With a picture', 'status' => 'publish', 'content' => '<img class="wp-image-' . $all['three']['id'] . '" src="' . $all['three']['source_url'] . '">' ) );
		$row = static fn(): string => (string) self::one( "SELECT option_value FROM {$GLOBALS['wpdb']->options} WHERE option_name = 'tantan_wordpress_s3'" );
		$set = $row();

		$this->stands( 'htaccess', $puts );
		$this->logs_in();
		self::changed();
		$shown = function () use ( $all ): void {
			$page = $this->goes( '/staging/with-a-picture/' )['body'];
			self::assertSame( array( true, true ), array( false !== strpos( $page, self::ITS ), false !== strpos( $page, $all['three']['source_url'] ) ), 'the copy shows it from there' );
			self::assertSame( $all['three']['source_url'], $this->rest( '/staging', 'GET', '/wp/v2/media/' . $all['three']['id'] )['source_url'] );
			self::assertSame( 200, $this->call( '/staging', 'wp_remote_get', array( $all['three']['source_url'] ) ) );
		};
		$shown();
		// As the copy comes: without the access.
		self::assertTrue( $this->rest( '/staging', 'DELETE', '/wp/v2/media/' . $all['one']['id'] . '&force=true' )['deleted'] );
		self::assertSame( array(), self::changed(), 'deleted without an access' );
		// Somebody fills it in there.
		self::sql( $wpdb->prepare( "UPDATE abs1_options SET option_value = %s WHERE option_name = 'tantan_wordpress_s3'", serialize( self::ACCESS + self::STORE ) ) );
		self::assertTrue( $this->rest( '/staging', 'DELETE', '/wp/v2/media/' . $all['two']['id'] . '&force=true' )['deleted'] );
		self::assertSame( array(), self::changed(), 'deleted' );
		$stays = $this->call( '/staging', 'ab_it_replace', array( $all['three']['id'] ) );
		self::assertSame( array(), self::changed(), 'replaced' );
		self::assertTrue( $stays, 'the other one stays in the copy' );
		$new = $this->uploads( '/staging', 'it-four.png' )['source_url'];
		self::assertSame( array(), self::changed(), 'uploaded' );
		self::assertStringStartsWith( self::address() . '/staging/wp-content/uploads/', $new );
		self::assertSame( 200, $this->goes( $new )['status'] );
		$shown();
		self::assertSame( array( $stored, $set ), array( self::stored(), $row() ) );
		// On this site it goes, so the store would have noted it.
		$this->rest( '', 'DELETE', '/wp/v2/media/' . $all['one']['id'] . '&force=true' );
		self::assertNotSame( array(), self::changed() );
		self::assertLessThan( count( $stored ), count( self::stored() ) );
	}


}
