<?php
/**
 * Where a site uses a file of its media library (AB_MCP_Sync_Media_Use): each
 * place that shows an image holds it, by the name of any of its sizes and by
 * its number, and lets go of it once the image is out of it; what only looks
 * alike does not; and what nobody can say for sure is unsure, never none.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Process;
use AB_MCP_IT_Sites;
use AB_MCP_Sync_Media_Use;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/class-it-process.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-media-use.php';

final class SyncMediaUseTest extends TestCase {

	private const UPLOADS = 'http://127.0.0.1/wp-content/uploads/';

	/** @var string[] Tables a case made, without the prefix. */
	private $tables = array();

	protected function setUp(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		wp_set_current_user( (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'] );
	}

	protected function tearDown(): void {
		global $wpdb;
		AB_MCP_Sync_Media_Use::$clock = null;
		foreach ( $this->tables as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" );
		}
		$this->tables = array();
	}

	public static function tearDownAfterClass(): void {
		wp_set_current_user( 0 );
		AB_MCP_IT_Sites::reset( 'a' );
	}

	/* ------------------------------------------------------------- helpers */

	/** A file of the library by its rows alone: no test here reads the file. */
	private static function image( string $file = '2026/12/logo.jpg', int $parent = 0, string $mime = 'image/jpeg' ): int {
		$name = basename( $file );
		$stem = pathinfo( $name, PATHINFO_FILENAME );
		$end  = pathinfo( $name, PATHINFO_EXTENSION );
		$id   = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => $stem, 'post_mime_type' => $mime, 'post_parent' => $parent, 'guid' => self::UPLOADS . $file ), true );
		self::assertIsInt( $id );
		add_post_meta( $id, '_wp_attached_file', $file );
		$meta = array( 'file' => $file, 'width' => 1, 'height' => 1 );
		if ( 'image/jpeg' === $mime ) {
			foreach ( array( '150x150', '1024x683' ) as $size ) {
				$meta['sizes'][ $size ] = array( 'file' => "$stem-$size.$end", 'width' => 1, 'height' => 1, 'mime-type' => $mime );
			}
		}
		add_post_meta( $id, '_wp_attachment_metadata', $meta );
		return $id;
	}

	private static function post( string $content, array $more = array() ): int {
		$id = wp_insert_post( wp_slash( $more + array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Eine Seite', 'post_content' => $content ) ), true );
		self::assertIsInt( $id );
		return $id;
	}

	private static function state( int $id ): string {
		return AB_MCP_Sync_Media_Use::uses( array( $id ) )[ $id ]['state'];
	}

	private function table( string $name, string $key, string $value ): string {
		global $wpdb;
		$this->tables[] = $name;
		self::assertNotFalse( $wpdb->query( "CREATE TABLE {$wpdb->prefix}{$name} ( {$key}, daten longtext )" ) );
		self::assertNotFalse( $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}{$name} ( id, daten ) VALUES ( 7, %s )", $value ) ) );
		return $wpdb->prefix . $name;
	}

	/* ---------------------------------------------------------------- used */

	/**
	 * What puts an image to use, each with what takes it out again:
	 * function( int $id ): array{0:string,1:callable} the place it is named
	 * by, and the way out.
	 */
	public static function places(): array {
		$text   = static fn( callable $content, array $more = array() ) => static function ( int $id ) use ( $content, $more ) {
			$post = self::post( $content( $id ), $more );
			return array( "post:$post", static fn() => wp_update_post( array( 'ID' => $post, 'post_content' => 'Ohne Bild.' ) ) );
		};
		$option = static fn( string $name, callable $value ) => static function ( int $id ) use ( $name, $value ) {
			update_option( $name, $value( $id ) );
			return array( "option:$name", static fn() => delete_option( $name ) );
		};
		$meta   = static fn( string $key, callable $value ) => static function ( int $id ) use ( $key, $value ) {
			$post = self::post( 'Text.' );
			add_post_meta( $post, $key, wp_slash( $value( $id ) ) );
			return array( "post:$post", static fn() => delete_post_meta( $post, $key ) );
		};
		$link   = static fn( callable $url ) => static function ( int $id ) use ( $url ) {
			$item = wp_update_nav_menu_item( wp_create_nav_menu( 'Links' ), 0, array( 'menu-item-title' => 'Logo', 'menu-item-url' => $url( $id ), 'menu-item-type' => 'custom', 'menu-item-status' => 'publish' ) );
			return array( "post:$item", static fn() => wp_delete_post( $item, true ) );
		};
		$at     = self::UPLOADS . '2026/12/';
		return array(
			'content, an image block'                 => array( $text( static fn( $id ) => "<!-- wp:image {\"id\":$id} --><figure class=\"wp-block-image\"><img src=\"{$at}logo-1024x683.jpg\" class=\"wp-image-$id\"/></figure><!-- /wp:image -->" ) ),
			'content, the address of a size alone'    => array( $text( static fn() => "<img src=\"{$at}logo-150x150.jpg\">" ) ),
			'content, the class of an image alone'    => array( $text( static fn( $id ) => "<img src=\"/bild\" class=\"alignleft wp-image-$id\">" ) ),
			'content, the name in another case'       => array( $text( static fn() => "<a href=\"{$at}Logo.JPG\">Logo</a>" ) ),
			'content, an address in an address'       => array( $text( static fn() => '<a href="https://example.com/?u=https%3A%2F%2Flive.example%2Fwp-content%2Fuploads%2F2026%2F12%2Flogo.jpg">x</a>' ) ),
			'content, a link to its page'             => array( $text( static fn( $id ) => "<a href=\"/?attachment_id=$id\">Logo</a>" ) ),
			'content, a file made beside it'          => array( $text( static fn() => "<img src=\"{$at}logo.jpg.webp\">" ) ),
			'a gallery with numbers alone'            => array( $text( static fn( $id ) => "<!-- wp:gallery {\"ids\":[5,$id]} --><figure></figure><!-- /wp:gallery -->" ) ),
			'a gallery shortcode with numbers'        => array( $text( static fn( $id ) => "[gallery ids=\"5,$id\"]" ) ),
			'an excerpt'                              => array(
				static function ( int $id ) {
					$post = self::post( 'Text.', array( 'post_excerpt' => "[gallery ids=\"$id\"]" ) );
					return array( "post:$post", static fn() => wp_update_post( array( 'ID' => $post, 'post_excerpt' => '' ) ) );
				},
			),
			'a draft'                                 => array( $text( static fn( $id ) => "[gallery ids=\"$id\"]", array( 'post_status' => 'draft' ) ) ),
			'a synced pattern'                        => array( $text( static fn( $id ) => "<!-- wp:cover {\"id\":$id} /-->", array( 'post_type' => 'wp_block' ) ) ),
			'the featured image'                      => array( $meta( '_thumbnail_id', static fn( $id ) => (string) $id ) ),
			'the image a SEO plugin shares'           => array( $meta( '_yoast_wpseo_opengraph-image-id', static fn( $id ) => (string) $id ) ),
			'a page of Elementor'                     => array( $meta( '_elementor_data', static fn( $id ) => (string) wp_json_encode( array( array( 'id' => 'a1', 'elType' => 'widget', 'widgetType' => 'image', 'settings' => array( 'image' => array( 'url' => '', 'id' => $id ) ), 'elements' => array() ) ) ) ) ),
			'a page of Elementor, the address alone'  => array( $meta( '_elementor_data', static fn() => (string) wp_json_encode( array( array( 'id' => 'a1', 'elType' => 'container', 'settings' => array( 'background_image' => array( 'url' => $at . 'logo.jpg', 'id' => '' ) ), 'elements' => array() ) ) ) ) ),
			'a menu item'                             => array(
				static function ( int $id ) {
					$menu = wp_create_nav_menu( 'Bilder' );
					$item = wp_update_nav_menu_item( $menu, 0, array( 'menu-item-object-id' => $id, 'menu-item-object' => 'attachment', 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish' ) );
					return array( "post:$item", static fn() => wp_delete_post( $item, true ) );
				},
			),
			'a menu item, the address of its page'    => array( $link( static fn( $id ) => home_url( "/?attachment_id=$id" ) ) ),
			'a menu item, a link to its page'         => array( $link( static fn( $id ) => "/?attachment_id=$id" ) ),
			'a menu item, a link by its number'       => array( $link( static fn( $id ) => "/index.php?lang=de&p=$id#oben" ) ),
			'a widget, a link to its page'            => array( $option( 'widget_plugin', static fn( $id ) => array( 2 => array( 'link' => "/?attachment_id=$id" ), '_multiwidget' => 1 ) ) ),
			'a navigation, a link to its page'        => array( $text( static fn( $id ) => "<!-- wp:navigation-link {\"label\":\"Logo\",\"url\":\"/?attachment_id=$id\"} /-->", array( 'post_type' => 'wp_navigation' ) ) ),
			'the image widget'                        => array( $option( 'widget_media_image', static fn( $id ) => array( 3 => array( 'attachment_id' => $id, 'url' => '', 'width' => 5 ), '_multiwidget' => 1 ) ) ),
			'the gallery widget'                      => array( $option( 'widget_media_gallery', static fn( $id ) => array( 3 => array( 'ids' => array( $id ) ), '_multiwidget' => 1 ) ) ),
			'a widget with blocks'                    => array( $option( 'widget_block', static fn( $id ) => array( 9 => array( 'content' => "<!-- wp:image {\"id\":$id} /-->" ), '_multiwidget' => 1 ) ) ),
			'the site icon'                           => array( $option( 'site_icon', static fn( $id ) => $id ) ),
			'the site logo'                           => array( $option( 'site_logo', static fn( $id ) => $id ) ),
			'the logo of a theme that is not active'  => array( $option( 'theme_mods_altes-theme', static fn( $id ) => array( 'custom_logo' => $id ) ) ),
			'the header image of a theme'             => array( $option( 'theme_mods_altes-theme', static fn( $id ) => array( 'header_image_data' => (object) array( 'attachment_id' => $id, 'url' => '' ) ) ) ),
			'the background image of a theme'         => array( $option( 'theme_mods_altes-theme', static fn() => array( 'background_image' => $at . 'logo.jpg' ) ) ),
			'a setting of a plugin with the address'  => array( $option( 'slider_x', static fn() => array( 'slides' => (string) wp_json_encode( array( 'src' => $at . 'logo.jpg' ) ) ) ) ),
		);
	}

	#[DataProvider( 'places' )]
	public function testAPlaceThatShowsAnImageHoldsItUntilItIsOutOfIt( callable $place ): void {
		$id = self::image();
		self::assertSame( array( 'state' => 'none', 'places' => array() ), AB_MCP_Sync_Media_Use::uses( array( $id ) )[ $id ], 'Nothing names it yet.' );
		list( $where, $out ) = $place( $id );
		$is = AB_MCP_Sync_Media_Use::uses( array( $id ) )[ $id ];
		self::assertSame( 'used', $is['state'] );
		self::assertSame( array( $where ), array_map( static fn( $one ) => $one['in'] . ':' . $one['id'], $is['places'] ) );
		$out();
		self::assertSame( 'none', self::state( $id ), 'Its use is gone.' );
	}

	public function testAGalleryWithoutNumbersShowsWhatIsAttachedToItsPage(): void {
		$page  = self::post( 'Text.' );
		$id    = self::image( '2026/12/logo.jpg', $page );
		$audio = self::image( '2026/12/ton.mp3', $page, 'audio/mpeg' );
		$film  = self::image( '2026/12/film.mp4', $page, 'video/mp4' );
		$free  = self::image( '2026/12/frei.jpg' );
		$other = self::post( 'Text.' );
		$ask   = static fn() => array_column( AB_MCP_Sync_Media_Use::uses( array( $id, $audio, $film, $free ) ), 'state' );
		self::assertSame( array( 'none', 'none', 'none', 'none' ), $ask(), 'To be attached is no use.' );
		foreach ( array(
			array( $page, '[gallery]', array( 'used', 'none', 'none', 'none' ) ),
			array( $page, '[gallery exclude="999999"]', array( 'used', 'none', 'none', 'none' ) ),
			array( $page, '[playlist]', array( 'none', 'used', 'used', 'none' ) ),
			array( $page, '[audio loop="on"]', array( 'none', 'used', 'none', 'none' ) ),
			array( $page, '[video width="640"]', array( 'none', 'none', 'used', 'none' ) ),
			array( $page, '[audio mp3="/anderer.mp3"]', array( 'none', 'none', 'none', 'none' ) ),
			array( $page, '[gallery ids="999999"]', array( 'none', 'none', 'none', 'none' ) ),
			array( $other, "[gallery id=\"$page\"]", array( 'used', 'none', 'none', 'none' ) ),
			array( $other, '[gallery]', array( 'none', 'none', 'none', 'none' ) ),
		) as list( $post, $content, $states ) ) {
			wp_update_post( array( 'ID' => $post, 'post_content' => $content ) );
			self::assertSame( $states, $ask(), "$content on $post" );
			wp_update_post( array( 'ID' => $post, 'post_content' => 'Text.' ) );
		}
		// In a pattern it shows what is attached to the page around it, and to none in the trash.
		self::post( '[gallery]', array( 'post_type' => 'wp_block' ) );
		self::assertSame( array( 'used', 'none', 'none', 'none' ), $ask() );
		wp_trash_post( $page );
		self::assertSame( array( 'none', 'none', 'none', 'none' ), $ask() );
	}

	public function testAFieldOfAcfHoldsTheImageItNames(): void {
		$id    = self::image();
		$post  = self::post( 'Text.' );
		$setup = tempnam( sys_get_temp_dir(), 'ab-acf-' );
		file_put_contents( $setup, "<?php \$GLOBALS['ab_it_acf'] = " . var_export( array( 'field_bild' => array( 'type' => 'image', 'name' => 'bild' ), 'field_farbe' => array( 'type' => 'google_map', 'name' => 'karte' ) ), true ) . ';' );
		$ask = static fn() => AB_MCP_IT_Process::calls(
			'a',
			array(
				'require' => array( __DIR__ . '/fixtures/acf-meta-caps.php', $setup, AB_MCP_DIR . 'includes/sync/class-sync-media-use.php' ),
				'calls'   => array( array( 'call' => 'AB_MCP_Sync_Media_Use::uses', 'args' => array( array( $id ) ), 'as' => 'uses', 'expect' => 'result' ) ),
			)
		)['results']['uses'][ $id ];
		try {
			add_post_meta( $post, 'karte', (string) $id );
			add_post_meta( $post, '_karte', 'field_farbe' );
			self::assertSame( 'none', $ask()['state'], 'A field whose numbers are no image.' );
			add_post_meta( $post, 'bild', (string) $id );
			add_post_meta( $post, '_bild', 'field_bild' );
			self::assertSame( array( 'state' => 'used', 'places' => array( array( 'in' => 'post', 'id' => $post, 'at' => 'bild' ) ) ), $ask() );
		} finally {
			unlink( $setup );
		}
	}

	public function testATableOfAPluginHoldsTheImageItNames(): void {
		$id   = self::image();
		$free = self::image( '2026/12/frei.jpg' );
		$name = $this->table( 'ab_slider', 'id int unsigned NOT NULL PRIMARY KEY', '{"src":"\/wp-content\/uploads\/2026\/12\/logo-150x150.jpg"}' );
		$is   = AB_MCP_Sync_Media_Use::uses( array( $id, $free ) );
		self::assertSame( array( 'state' => 'used', 'places' => array( array( 'in' => $name, 'id' => 7, 'at' => 'daten' ) ) ), $is[ $id ] );
		self::assertSame( 'none', $is[ $free ]['state'] );
		// Without one whole number as its key it is searched in the database.
		$this->tearDown();
		self::assertSame( 'none', self::state( $id ) );
		$this->table( 'ab_ablage', 'id varchar(20) COLLATE utf8mb4_bin NOT NULL PRIMARY KEY', self::UPLOADS . '2026/12/Logo.jpg' );
		$is = AB_MCP_Sync_Media_Use::uses( array( $id, $free ) );
		self::assertSame( array( 'used', 'none' ), array_column( $is, 'state' ) );
	}

	public function testAtMostTenPlacesAreNamed(): void {
		$id = self::image();
		for ( $i = 0; $i < 12; $i++ ) {
			self::post( "[gallery ids=\"$id\"]" );
		}
		self::assertCount( AB_MCP_Sync_Media_Use::PLACES, AB_MCP_Sync_Media_Use::uses( array( $id ) )[ $id ]['places'] );
	}

	/* ---------------------------------------------------------------- none */

	public function testWhatOnlyLooksAlikeHoldsNothing(): void {
		global $wpdb;
		$id  = self::image();
		$old = self::image( '2025/01/logo.jpg' );
		self::assertSame( array( 'none', 'none' ), array_column( AB_MCP_Sync_Media_Use::uses( array( $id, $old ) ), 'state' ), 'Two files of one name in two folders.' );
		$at   = self::UPLOADS;
		$menu = wp_update_nav_menu_item( wp_create_nav_menu( 'Links' ), 0, array( 'menu-item-title' => 'Suche', 'menu-item-url' => "/?s=$id&paged=$id&attachment_id=1$id", 'menu-item-type' => 'custom', 'menu-item-status' => 'publish' ) );
		self::assertSame( "/?s=$id&paged=$id&attachment_id=1$id", get_post_meta( $menu, '_menu_item_url', true ) );
		$post = self::post( "<img src=\"{$at}2026/12/anderes-logo.jpg\"> <img src=\"{$at}2026/12/logo.jpeg\"> <img src=\"{$at}2026/12/logo-300x200.jpg\"> Im Jahr $id. 1$id" );
		add_post_meta( $post, '_edit_last', (string) $id );
		add_post_meta( $post, '_menu_item_menu_item_parent', (string) $id );
		add_post_meta( $post, '_yoast_wpseo_content_score', (string) $id );
		update_option( 'thumbnail_size_w', $id );
		update_option( 'user_count', $id );
		update_user_meta( get_current_user_id(), 'edit_post_per_page', (string) $id );
		update_user_meta( get_current_user_id(), $wpdb->prefix . 'dashboard_quick_press_last_post_id', (string) $id );
		wp_update_post( array( 'ID' => $id, 'post_content' => "[gallery ids=\"$id\"] {$at}2026/12/logo.jpg" ) );
		self::assertSame( 'none', self::state( $id ) );
		self::post( "<img src=\"{$at}2025/01/logo.jpg\">" );
		self::assertSame( array( 'none', 'used' ), array_column( AB_MCP_Sync_Media_Use::uses( array( $id, $old ) ), 'state' ), 'The folder tells the two apart.' );
	}

	public function testWhatIsNotAskedHoldsNothing(): void {
		global $wpdb;
		$id   = self::image();
		$link = self::UPLOADS . '2026/12/logo.jpg';
		$post = self::post( "<img src=\"$link\">", array( 'post_type' => 'page' ) );
		set_post_thumbnail( $post, $id );
		add_post_meta( $post, 'plugin_bild', (string) $id );
		self::assertSame( 'used', self::state( $id ) );
		wp_trash_post( $post );
		self::assertSame( (string) $id, get_post_meta( $post, '_thumbnail_id', true ), 'The page in the trash still names it.' );
		wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $post, 'post_content' => $link ) );
		set_transient( 'plugin_liste', array( $link, $id ) );
		update_option( 'ab_mcp_merkt', array( $link, $id ) );
		update_option( 'astra_partials_config_cache', array( 'settings' => array( 'astra-settings[logo]' => array( 'default' => $link, 'id' => $id ) ) ) );
		update_option( 'theme_mods_altes-theme', array( 'knopf_radius' => $id, 'rand-padding' => array( 'desktop' => (string) $id ) ) );
		$this->table( 'yoast_indexable', 'id int unsigned NOT NULL PRIMARY KEY', $link );
		$this->table( 'yoast_seo_links', 'id int unsigned NOT NULL PRIMARY KEY', $link );
		self::assertSame( 'none', self::state( $id ) );
	}

	/* -------------------------------------------------------------- unsure */

	/** What nobody can say the meaning of: function( int $id ): void. */
	public static function doubts(): array {
		$meta = static fn( $value ) => static fn( int $id ) => add_post_meta( self::post( 'Text.' ), 'plugin_feld', wp_slash( $value( $id ) ) );
		return array(
			'the number alone in a field'         => array( $meta( static fn( $id ) => (string) $id ) ),
			'the number in a list'                => array( $meta( static fn( $id ) => "5,$id,7" ) ),
			'the number with the size'            => array( $meta( static fn( $id ) => "$id|full" ) ),
			'the number in a structure'           => array( $meta( static fn( $id ) => array( 'a' => array( 'bild' => $id ) ) ) ),
			'the number as a key'                 => array( $meta( static fn( $id ) => array( $id => 'x' ) ) ),
			'the number in JSON'                  => array( $meta( static fn( $id ) => (string) wp_json_encode( array( 'bild' => $id ) ) ) ),
			'the number in an object of a plugin' => array( $meta( static fn( $id ) => (object) array( 'bild' => $id ) ) ),
			'the number at a term'                => array( static fn( int $id ) => add_term_meta( (int) get_option( 'default_category' ), 'thumbnail_id', (string) $id ) ),
			'the number at a user'                => array( static fn( int $id ) => add_user_meta( get_current_user_id(), 'avatar', (string) $id ) ),
			'the number in an option'             => array( static fn( int $id ) => update_option( 'plugin_x', array( 'logo' => $id ) ) ),
			'the numbers of a gallery with a width' => array( static fn( int $id ) => update_option( 'theme_mods_altes-theme', array( 'full_width_gallery' => array( $id ) ) ) ),
			'one of a list with such a name'      => array( static fn( int $id ) => update_option( 'theme_mods_altes-theme', array( 'full_width_slides' => array( $id, 7 ) ) ) ),
			'a list under the name of a measure'  => array( static fn( int $id ) => update_option( 'theme_mods_altes-theme', array( 'full_width_slides' => $id . ',7' ) ) ),
			'the number of a measure of a logo'   => array( static fn( int $id ) => update_option( 'theme_mods_altes-theme', array( 'logo_width' => $id ) ) ),
			'the number in a setting of a theme'  => array( static fn( int $id ) => update_option( 'theme_mods_altes-theme', array( 'eigenes_bild' => $id ) ) ),
			'the number in a widget of a plugin'  => array( static fn( int $id ) => update_option( 'widget_plugin', array( 2 => array( 'bild' => $id ) ) ) ),
			'a block of a plugin'                 => array( static fn( int $id ) => self::post( "<!-- wp:plugin/bild {\"mediaId\":$id} /-->" ) ),
			'a shortcode of a plugin'             => array( static fn( int $id ) => self::post( "[plugin_bild image_id=\"$id|full\"]" ) ),
			'a link from the page around it'      => array( static fn( int $id ) => self::post( "<a href=\"?attachment_id=$id\">Logo</a>" ) ),
			'such a link in a setting of a theme' => array( static fn( int $id ) => update_option( 'theme_mods_altes-theme', array( 'knopf' => "?attachment_id=$id" ) ) ),
			'the name in a folder nobody knows'   => array( static fn() => self::post( '<img src="https://cdn.example/w_300/logo.jpg">' ) ),
		);
	}

	#[DataProvider( 'doubts' )]
	public function testWhatNobodyCanSayTheMeaningOfIsUnsure( callable $place ): void {
		$id = self::image();
		self::assertSame( 'none', self::state( $id ) );
		$place( $id );
		$is = AB_MCP_Sync_Media_Use::uses( array( $id ) )[ $id ];
		self::assertSame( 'unsure', $is['state'] );
		self::assertCount( 1, $is['places'] );
	}

	public function testAnAnswerThatIsNotWholeIsUnsure(): void {
		global $wpdb;
		$id    = self::image();
		$used  = self::image( '2026/12/benutzt.jpg' );
		$other = self::image( '2026/12/großes-bild.jpg' );
		$post  = self::post( "[gallery ids=\"$used\"]" );
		$is    = AB_MCP_Sync_Media_Use::uses( array( $id, $used, $other, $post, 999999 ) );
		self::assertSame( array( 'none', 'used', 'unsure', 'unsure', 'unsure' ), array_column( $is, 'state' ), 'A name of other letters, no attachment, nothing there.' );
		// Each table once refused: the image is never free, one found before stays used.
		$shown = $wpdb->suppress_errors( true );
		foreach ( array( $wpdb->posts, $wpdb->postmeta, $wpdb->options, $wpdb->termmeta, $wpdb->usermeta, $wpdb->comments, 'information_schema.COLUMNS' ) as $table ) {
			$refuse = static fn( $sql ) => 1 === preg_match( '/FROM `?' . preg_quote( $table, '/' ) . '\b/', $sql ) ? 'SELECT nichts FROM nirgends' : $sql;
			add_filter( 'query', $refuse );
			try {
				self::assertSame( 'unsure', self::state( $id ), $table );
			} finally {
				remove_filter( 'query', $refuse );
			}
		}
		$wpdb->suppress_errors( $shown );
		self::assertSame( 'none', self::state( $id ) );
		// Out of time after some queries.
		$now                          = 0;
		AB_MCP_Sync_Media_Use::$clock = static function () use ( &$now ) {
			return ++$now;
		};
		self::assertSame( array( 'unsure', 'used' ), array_column( AB_MCP_Sync_Media_Use::uses( array( $id, $used ), 5 ), 'state' ) );
		self::assertSame( array( 'unsure', 'unsure' ), array_column( AB_MCP_Sync_Media_Use::uses( array( $id, $used ), 0 ), 'state' ) );
		// A place in doubt found before it ended is not named: there may be more, and one that is sure.
		AB_MCP_Sync_Media_Use::$clock = null;
		$field                        = self::post( 'Text.' );
		add_post_meta( $field, 'anzahl', (string) $id );
		self::assertSame( array( array( 'in' => 'post', 'id' => $field, 'at' => 'anzahl' ) ), AB_MCP_Sync_Media_Use::uses( array( $id ) )[ $id ]['places'] );
		$refuse = static fn( $sql ) => 1 === preg_match( "/FROM `?{$wpdb->usermeta}\\b/", $sql ) ? 'SELECT nichts FROM nirgends' : $sql;
		$shown  = $wpdb->suppress_errors( true );
		add_filter( 'query', $refuse );
		try {
			self::assertSame( array( array( 'state' => 'unsure', 'places' => array() ), 'used' ), array( AB_MCP_Sync_Media_Use::uses( array( $id ) )[ $id ], self::state( $used ) ) );
		} finally {
			remove_filter( 'query', $refuse );
			$wpdb->suppress_errors( $shown );
		}
	}

	public function testItReadsEveryPageAndEveryLargeRow(): void {
		global $wpdb;
		$id   = self::image();
		$rows = array();
		for ( $i = 0; $i < AB_MCP_Sync_Media_Use::PAGE + 50; $i++ ) {
			$rows[] = "( 1, 'fuellung', 'x' )";
		}
		$wpdb->query( "INSERT INTO {$wpdb->postmeta} ( post_id, meta_key, meta_value ) VALUES " . implode( ', ', $rows ) );
		self::assertSame( 'none', self::state( $id ) );
		$post = self::post( str_repeat( 'Viel Text. ', 20000 ) . self::UPLOADS . '2026/12/logo.jpg' );
		self::assertSame( array( "post:$post" ), array_map( static fn( $one ) => $one['in'] . ':' . $one['id'], AB_MCP_Sync_Media_Use::uses( array( $id ) )[ $id ]['places'] ) );
		wp_delete_post( $post, true );
		add_post_meta( 1, 'letztes', self::UPLOADS . '2026/12/logo.jpg' );
		self::assertSame( 'used', self::state( $id ) );
	}

	public function testManyLongPagesDoNotFillTheMemory(): void {
		global $wpdb;
		$id   = self::image();
		$used = self::image( '2026/12/benutzt.jpg' );
		$text = str_repeat( 'Viel Text. ', 11000 );
		$post = 0;
		for ( $i = 0; $i < 200; $i++ ) {
			$wpdb->insert( $wpdb->posts, array( 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => $text . $i . ( 150 === $i ? self::UPLOADS . '2026/12/benutzt.jpg' : '' ) ) );
			$post = 150 === $i ? (int) $wpdb->insert_id : $post;
		}
		$wpdb->flush();
		memory_reset_peak_usage();
		$before = memory_get_usage();
		$is     = AB_MCP_Sync_Media_Use::uses( array( $id, $used ) );
		$filled = memory_get_peak_usage() - $before;
		self::assertSame( array( 'none', 'used' ), array_column( $is, 'state' ) );
		self::assertSame( array( "post:$post" ), array_map( static fn( $one ) => $one['in'] . ':' . $one['id'], $is[ $used ]['places'] ) );
		self::assertLessThan( 24 * 1048576, $filled, 'The bytes of a page have a limit, not its rows alone.' );
	}

	public function testItAsksAnewAndWritesNothing(): void {
		global $wpdb;
		$id      = self::image();
		$written = array();
		$look    = static function ( $sql ) use ( &$written ) {
			if ( 1 !== preg_match( '/^\s*SELECT\b/i', $sql ) ) {
				$written[] = $sql;
			}
			return $sql;
		};
		add_filter( 'query', $look );
		try {
			self::assertSame( 'none', self::state( $id ) );
			self::assertSame( array(), $written );
		} finally {
			remove_filter( 'query', $look );
		}
		// By another request: no cache of this one knows of it.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_content = %s WHERE ID = 1", "[gallery ids=\"$id\"]" ) );
		self::assertSame( 'used', self::state( $id ) );
	}
}
