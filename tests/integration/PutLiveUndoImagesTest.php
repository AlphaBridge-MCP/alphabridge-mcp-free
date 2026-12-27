<?php
/**
 * «Undo» of «Put this state live» takes the images the click made new out of
 * the live site again, with their files, as it lays its new pages into the
 * trash: only while the staging copy they came from is there, and only where
 * nothing on the live site uses them. The way of a person as in
 * PutLiveCopyTest, whose helpers these cases use (copy()): the button, a real
 * copy, work on it, the click.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Sync_Attachment_Writer;
use AB_MCP_Sync_Pickup;
use AB_MCP_Transfer;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLiveCopyTest.php';

final class PutLiveUndoImagesTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	private const LIVE = 'Live. Your visitors see it now.';

	private const WHOLE = 'Undone. Your live site is as it was before.';

	private const USED = '1 change is still there because your live site uses it now. More settings → Takeover shows where. Once nothing uses it, click Undo again.';

	private const PARTLY = '1 change could not be fully undone. More settings → Takeover shows which one and what to do.';

	protected function setUp(): void {
		self::copy( 'leave_copy' );
		$this->media_set_up();
		AB_MCP_Transfer::load();
		require_once AB_MCP_DIR . 'includes/sync/class-sync-start.php';
		require_once AB_MCP_DIR . 'includes/sync/class-sync-attachment-writer.php';
		AB_MCP_Sync_Attachment_Writer::$fetcher = new PutLiveCopyFetcher();
	}

	protected function tearDown(): void {
		AB_MCP_Sync_Attachment_Writer::$fetcher = null;
		AB_MCP_Sync_Pickup::cancel();
		self::copy( 'leave_copy' );
		$this->media_tear_down();
	}

	/* ------------------------------------------------------------ helpers */

	/** A helper of PutLiveCopyTest, by its name. */
	private static function copy( string $helper, ...$args ) {
		return ( new \ReflectionMethod( PutLiveCopyTest::class, $helper ) )->invoke( null, ...$args );
	}

	/** What the card of the click says. */
	private static function card(): string {
		return ( new \ReflectionMethod( PutLiveTest::class, 'card' ) )->invoke( null );
	}

	/** Every file of the uploads of the live site, by its path. */
	private static function files_a(): array {
		$root = self::uploads_root( 'a' );
		$out  = array();
		foreach ( is_dir( $root ) ? new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) ) : array() as $file ) {
			$out[] = substr( (string) $file, strlen( $root ) + 1 );
		}
		sort( $out );
		return $out;
	}

	/** The files of the media library of the live site, by the name of their file. */
	private static function library_a(): array {
		global $wpdb;
		return array_map( 'intval', array_column( $wpdb->get_results( "SELECT m.meta_value AS f, p.ID AS id FROM {$wpdb->posts} AS p INNER JOIN {$wpdb->postmeta} AS m ON m.post_id = p.ID AND m.meta_key = '_wp_attached_file' WHERE p.post_type = 'attachment'", ARRAY_A ), 'id', 'f' ) ); // phpcs:ignore WordPress.DB
	}

	/** The pages of the live site with this title: id => status. */
	private static function pages_a( string $title ): array {
		global $wpdb;
		return array_column( $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_status FROM {$wpdb->posts} WHERE post_type = 'page' AND post_title = %s ORDER BY ID", $title ), ARRAY_A ), 'post_status', 'ID' ); // phpcs:ignore WordPress.DB
	}

	/** A new image of the copy, and a new page there that shows it in a block and as its featured image: the number of each. */
	private static function a_page_with_its_image( string $page, string $file ): array {
		$image = self::upload_b( $file, 'image/jpeg', self::jpeg( 400, 300, array( 200, 90, 20 ) ), array(), 'Bild' );
		$url   = PutLiveCopyTest::COPY . '/' . self::UPLOADS . '/' . self::file_b( $image );
		$text  = "<!-- wp:image {\"id\":$image} --><figure class=\"wp-block-image\"><img src=\"$url\" class=\"wp-image-$image\"/></figure><!-- /wp:image -->";
		$made  = self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', $page, $text, array( 'meta_input' => array( '_thumbnail_id' => $image ) ) ), 'as' => 'page' ) ) );
		return array( $image, (int) $made['page'] );
	}

	/** The file of an attachment of the copy, under its uploads. */
	private static function file_b( int $id ): string {
		global $wpdb;
		$b = \AB_MCP_IT_Sites::prefix( 'b' );
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$b}postmeta WHERE post_id = %d AND meta_key = '_wp_attached_file'", $id ) ); // phpcs:ignore WordPress.DB
	}

	/* --------------------------------------------------------------- cases */

	/**
	 * Prüft, the whole way of a person: a new page with a new image, as its
	 * featured image and in a block, goes live; «Undo» lays the page into the
	 * trash and takes the image out with every size, and says that all is as
	 * before; the next click brings both again.
	 */
	public function testANewPageAndItsImageLeaveTogetherAndComeAgain(): void {
		$files = self::files_a();
		self::copy( 'a_copy' );
		self::a_page_with_its_image( 'neu', 'neues-bild.jpg' );
		self::assertSame( self::LIVE, self::copy( 'first_click' ) );
		$library = self::library_a();
		self::assertCount( 1, $library );
		$image = (int) reset( $library );
		self::assertGreaterThan( 1, count( self::files_a() ), 'With its sizes.' );
		$pages = self::pages_a( 'Neu' );
		self::assertSame( array( 'publish' ), array_values( $pages ) );
		$page = (int) key( $pages );
		self::assertSame( (string) $image, get_post_meta( $page, '_thumbnail_id', true ) );

		self::copy( 'undone' );
		self::assertSame( array( $page => 'trash' ), self::pages_a( 'Neu' ), self::card() );
		self::assertSame( array(), self::library_a(), self::card() );
		self::assertSame( $files, self::files_a(), 'Every file of it.' );
		self::assertStringContainsString( self::WHOLE, self::card() );
		self::assertSame( array( "The attachment $image was made by the run and is taken out by the way back with its files: it was as its step left it, and its pair is discarded, as before the run. The backup of this step (backup) holds its entry, not its files: those are on the staging site, and the next run brings them again." ), self::said_of_images( 'done', 'The attachment ' ), 'What the tools say of it.' );

		self::copy( 'fetched' );
		self::copy( 'asked' );
		self::assertSame( self::LIVE, self::copy( 'yes' ), self::card() );
		$library = self::library_a();
		self::assertCount( 1, $library );
		$pages = array_keys( self::pages_a( 'Neu' ), 'publish', true );
		self::assertCount( 1, $pages );
		self::assertSame( (string) reset( $library ), get_post_meta( (int) $pages[0], '_thumbnail_id', true ) );
	}

	/**
	 * Prüft: images uploaded while a new page was written hang under it, one
	 * in its text and one as its featured image: the run makes each of them
	 * and then hangs it there. The page «Takeover» says that «Undo all» puts
	 * all three back, none of them changed since; one «Undo» takes them out,
	 * and the next click brings them again, each under the new page.
	 * Sonst: red at f9d7277c, «Undo all» says that both images were changed on
	 * the live site since then and stay.
	 */
	public function testImagesUploadedWhileTheirPageWasWrittenLeaveWithIt(): void {
		$files = self::files_a();
		self::copy( 'a_copy' );
		$page  = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu', '' ), 'as' => 'page' ) ) )['page'];
		$text  = self::upload_b( 'im-text.jpg', 'image/jpeg', self::jpeg( 400, 300, array( 200, 90, 20 ) ), array( 'post_parent' => $page ), 'Text' );
		$title = self::upload_b( 'titelbild.jpg', 'image/jpeg', self::jpeg( 400, 300, array( 20, 90, 200 ) ), array( 'post_parent' => $page ), 'Titel' );
		$url   = PutLiveCopyTest::COPY . '/' . self::UPLOADS . '/' . self::file_b( $text );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $page, 'post_content' => "<!-- wp:image {\"id\":$text} --><figure class=\"wp-block-image\"><img src=\"$url\" class=\"wp-image-$text\"/></figure><!-- /wp:image -->", 'meta_input' => array( '_thumbnail_id' => $title ) ) ) ) );
		$under = static function (): array {
			$library = self::library_a();
			$made    = array_keys( self::pages_a( 'Neu' ), 'publish', true );
			return array( count( $library ), count( $made ), array_unique( array_map( 'wp_get_post_parent_id', array_values( $library ) ) ) === $made, get_post_thumbnail_id( (int) ( $made[0] ?? 0 ) ) === ( $library[ current( preg_grep( '/titelbild\.jpg$/', array_keys( $library ) ) ) ] ?? null ) );
		};
		self::assertSame( self::LIVE, self::copy( 'first_click' ) );
		self::assertSame( array( 2, 1, true, true ), $under() );

		$back = ( new \ReflectionMethod( PutLiveTest::class, 'text' ) )->invoke( null, \AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) );
		self::assertStringContainsString( 'Undo all puts 3 changes back as they were before.', $back );
		self::assertStringContainsString( '1 of them is new. It goes to the trash, and you can restore it from there.', $back );
		self::assertStringNotContainsString( 'changed on the live site since then. What was changed there stays.', $back );

		self::copy( 'undone' );
		self::assertSame( array( 'trash' ), array_values( self::pages_a( 'Neu' ) ), self::card() );
		self::assertSame( array( array(), $files ), array( self::library_a(), self::files_a() ), self::card() );
		self::assertStringContainsString( self::WHOLE, self::card() );

		self::copy( 'fetched' );
		self::copy( 'asked' );
		self::assertSame( self::LIVE, self::copy( 'yes' ), self::card() );
		self::assertSame( array( 2, 1, true, true ), $under() );
	}

	/** A new page with a new image live: the image, the name of its file without its end, and the page. */
	private static function put_live( string $file = 'neues-bild.jpg' ): array {
		self::copy( 'a_copy' );
		self::a_page_with_its_image( 'neu', $file );
		self::assertSame( self::LIVE, self::copy( 'first_click' ) );
		$library = self::library_a();
		return array( (int) end( $library ), (int) key( self::pages_a( 'Neu' ) ) );
	}

	/** The bytes of an MP3 with this cover inside, from which WordPress makes an image of its own as the file is uploaded. */
	private static function mp3( string $cover ): string {
		$apic = "\x00image/jpeg\x00\x03\x00" . $cover;
		$tag  = 'APIC' . pack( 'N', strlen( $apic ) ) . "\x00\x00" . $apic;
		$size = strlen( $tag );
		return "ID3\x03\x00\x00" . pack( 'C4', $size >> 21 & 127, $size >> 14 & 127, $size >> 7 & 127, $size & 127 ) . $tag
			. str_repeat( "\xFF\xFB\x90\x00" . str_repeat( "\x00", 413 ), 40 );
	}

	/**
	 * Prüft: an audio file and the cover image WordPress made of it, both new
	 * and the file in a new page, leave with one «Undo»: the file, which shows
	 * the image, goes before it.
	 */
	public function testANewAudioFileAndItsCoverImageLeaveWithOneUndo(): void {
		$files = self::files_a();
		self::copy( 'a_copy' );
		$audio = self::upload_b( 'lied.mp3', 'audio/mpeg', self::mp3( self::jpeg( 400, 300, array( 20, 90, 200 ) ) ) );
		$url   = PutLiveCopyTest::COPY . '/' . self::UPLOADS . '/' . self::file_b( $audio );
		self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu', "<!-- wp:audio {\"id\":$audio} --><figure class=\"wp-block-audio\"><audio controls src=\"$url\"></audio></figure><!-- /wp:audio -->" ), 'as' => 'page' ) ) );
		self::assertSame( self::LIVE, self::copy( 'first_click' ), self::card() );
		$library = self::library_a();
		self::assertCount( 2, $library, 'The file and its cover.' );
		$sound = (int) $library[ self::file_b( $audio ) ];
		$cover = (int) current( array_diff( $library, array( $sound ) ) );
		self::assertSame( (string) $cover, get_post_meta( $sound, '_thumbnail_id', true ) );

		self::copy( 'undone' );
		self::assertSame( array(), self::library_a(), self::card() . (string) wp_json_encode( self::said_of_images() ) );
		self::assertSame( $files, self::files_a() );
		self::assertStringContainsString( self::WHOLE, self::card() );
	}

	/** What the ways back of the runs of the click said last of each image they left; or, of the steps in $state, the messages that begin with $begins. */
	private static function said_of_images( string $state = 'failed', string $begins = '' ): array {
		$said = array();
		foreach ( ( new \ReflectionMethod( PutLiveTest::class, 'click_runs' ) )->invoke( null, (string) self::copy( 'click' )['id'] ) as $run ) {
			foreach ( \AB_MCP_Sync_Run::reverts_of( $run ) as $way ) {
				foreach ( \AB_MCP_Sync_Run::steps( (int) $way['run_id'] ) as $step ) {
					if ( $state === $step['state'] && str_starts_with( (string) ( $step['result']['message'] ?? '' ), $begins ) ) {
						$said[ $run ] = '' === $begins ? array( $step['result']['for'] ?? '', $step['result']['message'], $step['result']['again'] ?? false ) : $step['result']['message'];
					}
				}
			}
		}
		return array_values( $said );
	}

	/**
	 * What uses an image of the live site, each with what takes it out again:
	 * function( int $id, string $url ): array{0:string,1:callable} how the
	 * step names it, and the way out.
	 */
	private static function uses(): array {
		$page   = static fn( callable $text, array $meta = array() ) => static function ( int $id, string $url ) use ( $text, $meta ): array {
			$post = wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Anderes', 'post_content' => $text( $id, $url ), 'meta_input' => array_map( static fn( $one ) => is_callable( $one ) ? $one( $id, $url ) : $one, $meta ) ) ) );
			return array( "post $post", static fn() => wp_delete_post( $post, true ) );
		};
		$option = static fn( string $name, callable $value ) => static function ( int $id, string $url ) use ( $name, $value ): array {
			update_option( $name, $value( $id, $url ) );
			return array( "option $name", static fn() => delete_option( $name ) );
		};
		return array(
			'the content of a post'           => $page( static fn( $id, $url ) => "<img src=\"$url\">" ),
			'a gallery with numbers'          => $page( static fn( $id ) => "<!-- wp:gallery {\"ids\":[$id]} --><figure></figure><!-- /wp:gallery -->" ),
			'a gallery shortcode'             => $page( static fn( $id ) => "[gallery ids=\"$id\"]" ),
			'a widget'                        => $option( 'widget_media_image', static fn( $id, $url ) => array( 2 => array( 'attachment_id' => $id, 'url' => '' ), '_multiwidget' => 1 ) ),
			'the logo of a theme not active'  => $option( 'theme_mods_altes-theme', static fn( $id ) => array( 'custom_logo' => $id ) ),
			'the icon of the site'            => $option( 'site_icon', static fn( $id ) => $id ),
			'a field as ACF stores it'        => $page( static fn() => 'Text.', array( 'bild' => static fn( $id ) => (string) $id, '_bild' => static fn() => 'field_bild' ) ),
			'a page of Elementor'             => $page( static fn() => 'Text.', array( '_elementor_data' => static fn( $id ) => (string) wp_json_encode( array( array( 'id' => 'a1', 'elType' => 'widget', 'widgetType' => 'image', 'settings' => array( 'image' => array( 'url' => '', 'id' => $id ) ), 'elements' => array() ) ) ) ) ),
		);
	}

	/**
	 * Prüft: an image of the click that something on the live site uses since
	 * then stays with «Undo», whatever uses it, and the step says what; its
	 * way back stays open, so that «Undo» takes it out once nothing uses it,
	 * as the card says. What only looks alike holds nothing.
	 */
	public function testAnImageInUseStaysUntilNothingUsesIt(): void {
		$files              = self::files_a();
		list( $id, $page ) = self::put_live();
		$laid               = self::files_a();
		$url                = (string) wp_get_attachment_url( $id );
		foreach ( self::uses() as $what => $use ) {
			list( $name, $out ) = $use( $id, $url );
			self::copy( 'undone' );
			self::assertSame( array( $id ), array_values( self::library_a() ), $what );
			self::assertSame( $laid, self::files_a(), $what );
			self::assertSame( array( $page => 'trash' ), self::pages_a( 'Neu' ), $what );
			$said = self::said_of_images();
			self::assertCount( 1, $said, $what );
			self::assertSame( array( 'used', true ), array( $said[0][0], $said[0][2] ), $what );
			self::assertStringContainsString( "Something that stays on this site still needs it ($name)", $said[0][1], $what );
			self::assertSame( 0, (int) self::copy( 'click' )['undone'], $what );
			self::assertStringContainsString( self::USED, self::card(), $what );
			self::assertStringNotContainsString( 'could not be fully undone', self::card(), $what );
			$out();
		}
		$comment = wp_insert_comment( array( 'comment_post_ID' => $id, 'comment_content' => 'Schön.' ) );
		self::copy( 'undone' );
		self::assertSame( array( $id ), array_values( self::library_a() ), 'Nor with a comment on it.' );
		self::assertStringContainsString( "(comment $comment)", self::said_of_images()[0][1] );
		self::assertStringContainsString( self::PARTLY, self::card(), 'A comment is no use of it.' );
		wp_delete_comment( $comment, true );

		add_filter( 'pre_delete_attachment', '__return_false' );
		try {
			self::copy( 'undone' );
		} finally {
			remove_filter( 'pre_delete_attachment', '__return_false' );
		}
		self::assertSame( $laid, self::files_a(), 'Nor where another plugin keeps it.' );
		self::assertSame( array( 'plugin', 'Not written: Another plugin of this site kept WordPress from deleting it, so it stays in your media library. If you do not want it there, delete it yourself under Media.', true ), self::said_of_images()[0] );
		self::assertStringContainsString( self::PARTLY, self::card() );

		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Daneben', 'post_content' => '<img src="' . str_replace( 'neues-bild', 'ganz-neues-bild', $url ) . '">' ) );
		$size = get_option( 'thumbnail_size_w' );
		update_option( 'thumbnail_size_w', $id );
		try {
			self::copy( 'undone' );
		} finally {
			update_option( 'thumbnail_size_w', $size );
		}
		self::assertSame( array(), self::library_a() );
		self::assertSame( $files, self::files_a() );
		self::assertGreaterThan( 0, (int) self::copy( 'click' )['undone'] );
		self::assertStringContainsString( self::WHOLE, self::card() );
		self::assertSame( 'publish', get_post_status( $page ) );
	}

	/** The lines of the page «Takeover» on the images an Undo left. */
	private static function where(): array {
		$doc = new \DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . \AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ), LIBXML_NOERROR | LIBXML_NOWARNING );
		return array_map( static fn( $node ): string => $node->textContent, iterator_to_array( ( new \DOMXPath( $doc ) )->query( '//p[starts-with(., "Still on the live site: ")]' ), false ) );
	}

	/**
	 * Prüft: of an image of the click that stayed for what uses it, the page
	 * «Takeover» says where, as the card promises: the page by its title, also
	 * where a field of a plugin names the image, a widget with its
	 * area, the logo and the icon of the site as WordPress calls them, the
	 * theme where it is not active. Where nobody can say whether a number is
	 * the image, it says that it may be used there, and what else to do; not
	 * beside a use that is sure. With what used it in the trash the line is gone.
	 * Sonst: at a72b5563 the page says nothing of the image.
	 */
	public function testThePageSaysWhereAnImageThatStayedIsUsed(): void {
		self::put_live();
		$id    = (int) current( self::library_a() );
		$url   = (string) wp_get_attachment_url( $id );
		$post  = static fn( string $title, string $text, array $meta = array() ): int => wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $text, 'meta_input' => $meta ) ) );
		$page  = static fn( string $title, string $text, array $meta = array() ) => static function () use ( $post, $title, $text, $meta ): callable {
			$made = $post( $title, $text, $meta );
			return static fn() => wp_delete_post( $made, true );
		};
		$set   = static fn( array $options ) => static function () use ( $options ): callable {
			$old = array_map( 'get_option', array_combine( array_keys( $options ), array_keys( $options ) ) );
			array_walk( $options, static fn( $value, $name ) => update_option( $name, $value ) );
			return static fn() => array_walk( $old, static fn( $value, $name ) => false === $value ? delete_option( $name ) : update_option( $name, $value ) );
		};
		$text  = static fn( string $title ): array => array( 'title' => $title, 'text' => '<img src="' . $url . '">', 'filter' => true, 'visual' => true );
		$sure  = static fn( string $where ): string => 'Still on the live site: image “neues-bild”. It is still used here: ' . $where . '.';
		$maybe = static fn( string $where ): string => 'Still on the live site: image “neues-bild”. It may still be used here: ' . $where . '. If you no longer need it, delete it under Media.';
		$field = array( '_elementor_data' => (string) wp_json_encode( array( array( 'id' => 'a1', 'elType' => 'widget', 'widgetType' => 'image', 'settings' => array( 'image' => array( 'url' => '', 'id' => $id ) ), 'elements' => array() ) ) ) );
		register_sidebar( array( 'id' => 'fuss', 'name' => 'Footer' ) );
		$cases = array(
			array( $page( 'Über uns', '<img src="' . $url . '">' ), $sure( 'page “Über uns”' ) ),
			array( $set( array( 'widget_text' => array( 2 => $text( 'Kontakt' ), 3 => $text( 'Alt' ), '_multiwidget' => 1 ), 'sidebars_widgets' => array( 'wp_inactive_widgets' => array( 'text-3' ), 'fuss' => array( 'text-2' ), 'array_version' => 3 ) ) ), $sure( 'widget “Kontakt” in “Footer”, widget “Alt” in “Inactive Widgets”' ) ),
			array( $set( array( 'site_icon' => $id ) ), $sure( 'setting “Site Icon”' ) ),
			array( $set( array( 'theme_mods_' . get_option( 'stylesheet' ) => array( 'custom_logo' => $id, 'header_image' => $url ) ) ), $sure( 'setting “Logo”, setting “Header Image”' ) ),
			array( $set( array( 'theme_mods_altes-theme' => array( 'custom_logo' => $id ) ) ), $sure( 'theme “altes-theme”' ) ),
			// Without ACF here nobody says what its field holds.
			array( $page( 'Team', 'Text.', array( 'bild' => (string) $id, '_bild' => 'field_bild' ) ), $maybe( 'page “Team”' ) ),
			array( $page( 'Angebot', 'Text.', $field ), $sure( 'page “Angebot”' ) ),
			array( $page( 'Zahlen', 'Text.', array( 'anzahl' => (string) $id ) ), $maybe( 'page “Zahlen”' ) ),
			array( $set( array( 'acme_zahl' => (string) $id ) ), $maybe( 'setting “acme_zahl”' ) ),
		);
		try {
			foreach ( $cases as list( $use, $line ) ) {
				$out = $use();
				self::copy( 'undone' );
				self::assertSame( array( $line ), self::where() );
				self::assertStringContainsString( self::USED, self::card(), $line );
				$out();
			}
		} finally {
			unregister_sidebar( 'fuss' );
		}
		$two = array( $post( 'Zahlen', 'Text.', array( 'anzahl' => (string) $id ) ), $post( 'Über uns', '<img src="' . $url . '">' ) );
		self::copy( 'undone' );
		self::assertSame( array( $sure( 'page “Über uns”' ) ), self::where(), 'What is sure alone.' );
		wp_trash_post( $two[1] );
		self::assertSame( array(), self::where(), 'In the trash it is no use of it.' );
		wp_delete_post( $two[0], true );
		self::copy( 'undone' );
		self::assertSame( array( array(), array() ), array( self::where(), self::library_a() ) );
		self::assertStringContainsString( self::WHOLE, self::card() );
	}

	/**
	 * Prüft: a widget or a setting of a theme that is gone since the last
	 * «Undo» is no place any more, as a page in the trash is none: the line
	 * names what else uses the image, and goes with the last of them. A widget
	 * in no area is called so as long as there is one.
	 * Sonst: at e89e396c a deleted widget is one in “Inactive Widgets”.
	 */
	public function testAWidgetAndASettingThatAreGoneAreNoPlace(): void {
		self::put_live();
		$id   = (int) current( self::library_a() );
		$url  = (string) wp_get_attachment_url( $id );
		$text = static fn( string $title ): array => array( 'title' => $title, 'text' => '<img src="' . $url . '">', 'filter' => true, 'visual' => true );
		$put  = static function ( array $footer, array $inactive ) use ( $text ): void {
			update_option( 'widget_text', array_map( $text, $footer + $inactive ) + array( '_multiwidget' => 1 ) );
			$ids = static fn( array $all ): array => array_map( static fn( int $n ): string => "text-$n", array_keys( $all ) );
			update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => $ids( $inactive ), 'fuss' => $ids( $footer ), 'array_version' => 3 ) );
		};
		$line = static fn( string $where ): array => array( 'Still on the live site: image “neues-bild”. It is still used here: ' . $where . '.' );
		$mods = 'theme_mods_' . get_option( 'stylesheet' );
		$old  = array_map( 'get_option', array( 'widget_text' => 'widget_text', 'sidebars_widgets' => 'sidebars_widgets', $mods => $mods ) );
		register_sidebar( array( 'id' => 'fuss', 'name' => 'Footer' ) );
		try {
			$put( array( 2 => 'Kontakt' ), array( 3 => 'Alt' ) );
			self::copy( 'undone' );
			self::assertSame( $line( 'widget “Kontakt” in “Footer”, widget “Alt” in “Inactive Widgets”' ), self::where() );
			$put( array(), array( 2 => 'Kontakt', 3 => 'Alt' ) );
			self::assertSame( $line( 'widget “Kontakt” in “Inactive Widgets”, widget “Alt” in “Inactive Widgets”' ), self::where(), 'In no area it is still one.' );
			$put( array(), array( 3 => 'Alt' ) );
			self::assertSame( $line( 'widget “Alt” in “Inactive Widgets”' ), self::where() );
			$put( array(), array() );
			self::assertSame( array(), self::where() );

			update_option( $mods, array( 'custom_logo' => $id, 'header_image' => $url ) );
			self::copy( 'undone' );
			self::assertSame( $line( 'setting “Logo”, setting “Header Image”' ), self::where() );
			update_option( $mods, array( 'header_image' => $url ) );
			self::assertSame( $line( 'setting “Header Image”' ), self::where() );
			delete_option( $mods );
			self::assertSame( array(), self::where() );
		} finally {
			unregister_sidebar( 'fuss' );
			array_walk( $old, static fn( $value, $name ) => false === $value ? delete_option( $name ) : update_option( $name, $value ) );
		}
		self::copy( 'undone' );
		self::assertSame( array( array(), array() ), array( self::where(), self::library_a() ) );
	}

	/**
	 * Prüft: where the search for the uses of a new image does not come to its
	 * end, a place in doubt it found by then leads to nothing: the image stays,
	 * and neither the page, nor the step, nor the card leads to deleting it, as
	 * what was not read may show it. Searched whole, the doubt is said again.
	 * Sonst: red at K2, the page says «It may still be used here» and leads to
	 * deleting it.
	 */
	public function testASearchThatDidNotEndLeadsToDeletingNothing(): void {
		global $wpdb;
		list( $id ) = self::put_live();
		wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zahlen', 'post_content' => 'Text.', 'meta_input' => array( 'anzahl' => (string) $id ) ) );
		$refuse = static fn( $sql ) => 1 === preg_match( '/^SELECT .*\bab_key\b.* FROM `?' . $wpdb->usermeta . '\b/s', (string) $sql ) ? 'SELECT nichts FROM nirgends' : $sql;
		$shown  = $wpdb->suppress_errors( true );
		add_filter( 'query', $refuse );
		try {
			self::copy( 'undone' );
		} finally {
			remove_filter( 'query', $refuse );
			$wpdb->suppress_errors( $shown );
		}
		self::assertSame( array( $id ), array_values( self::library_a() ) );
		self::assertSame( array(), self::where() );
		self::assertStringContainsString( self::PARTLY, self::card() );
		self::assertStringContainsString( 'could not be read whole, so it is not taken out.', self::said_of_images()[0][1] );
		foreach ( array( self::card(), self::said_of_images()[0][1], wp_strip_all_tags( \AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) ) ) as $said ) {
			self::assertStringNotContainsString( 'under Media', $said );
		}
		self::copy( 'undone' );
		self::assertSame( array( 'Still on the live site: image “neues-bild”. It may still be used here: page “Zahlen”. If you no longer need it, delete it under Media.' ), self::where() );
	}

	/**
	 * Prüft: a new page that stayed for what uses it has its line on the page
	 * «Takeover» as well, with its name, and what uses it by name: the menu
	 * item that names it and the page under it. No line leads to deleting it.
	 * With it in the trash its line is gone.
	 * Sonst: at 51fae5bb the page says nothing of the new page, though the card
	 * says that it shows where.
	 */
	public function testThePageSaysWhereANewPageThatStayedIsUsed(): void {
		list( , $page ) = self::put_live();
		$item = wp_update_nav_menu_item( wp_create_nav_menu( 'Haupt' ), 0, array( 'menu-item-title' => 'Zum Neuen', 'menu-item-object-id' => $page, 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish' ) );
		$below = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Darunter', 'post_parent' => $page ) );
		self::copy( 'undone' );
		self::assertSame( 'publish', get_post_status( $page ) );
		self::assertStringContainsString( '2 changes are still there because your live site uses them now. More settings → Takeover shows where.', self::card() );
		$image = 'Still on the live site: image “neues-bild”. It is still used here: page “Neu”.';
		$where = self::where();
		sort( $where );
		self::assertSame( array( $image, 'Still on the live site: page “Neu”. It is still used here: menu item “Zum Neuen”, page “Darunter”.' ), $where );

		wp_delete_post( $item, true );
		self::copy( 'undone' );
		$where = self::where();
		sort( $where );
		self::assertSame( array( $image, 'Still on the live site: page “Neu”. It is still used here: page “Darunter”.' ), $where );

		wp_delete_post( $below, true );
		wp_trash_post( $page );
		self::assertSame( array(), self::where() );
	}

	/**
	 * Prüft: the lines of a new menu and a new category, whose writers say in
	 * their sentence what uses them, in the names of the tools: each by its
	 * name here, with the widget, the page and the setting that use it by
	 * theirs; no advice to delete it. The items of the menu, which stay with
	 * it, have no line of their own and do not count as what uses it; one in a
	 * menu that was there before has a line.
	 * Of a sentence that names none, or only what a person cannot look up,
	 * there is no line.
	 */
	public function testThePageSaysWhereANewMenuAndANewCategoryAreUsed(): void {
		$menu  = wp_create_nav_menu( 'Fusszeile' );
		$old   = wp_create_nav_menu( 'Haupt' );
		$items = array();
		foreach ( array( 'Kontakt' => $menu, 'Partner' => $old, 'Darunter' => $old ) as $title => $in ) {
			$items[ $title ] = wp_update_nav_menu_item( $in, 0, array( 'menu-item-title' => $title, 'menu-item-url' => 'https://example.com/', 'menu-item-type' => 'custom', 'menu-item-status' => 'publish' ) );
		}
		$term = (int) wp_insert_term( 'Aktionen', 'category' )['term_id'];
		$post = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Über uns' ) );
		update_option( 'widget_nav_menu', array( 9 => array( 'title' => 'Links', 'nav_menu' => $menu ), '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'fuss' => array( 'nav_menu-9' ), 'array_version' => 3 ) );
		register_sidebar( array( 'id' => 'fuss', 'name' => 'Footer' ) );
		$said = static fn( string $by ): string => "Something on this site still uses it ($by), so it stays.";
		$uses = array();
		foreach ( array(
			array( 'menu', $menu, $said( "widget nav_menu-9, menu_item {$items['Kontakt']}" ) ),
			array( 'menu_item', $items['Kontakt'], $said( 'widget nav_menu-9' ) ),
			array( 'menu_item', $items['Partner'], $said( "menu_item {$items['Darunter']}" ) ),
			array( 'term', $term, $said( "post $post, option default_category" ) ),
			array( 'term', (int) get_option( 'default_category' ), 'This account may not delete it (delete_term), so it stays.' ),
			array( 'post', $post, $said( 'comment 3, object 9' ) ),
		) as list( $kind, $live, $sentence ) ) {
			$uses[ "$kind:$live" ] = array( 'kind' => $kind, 'live' => $live, 'state' => 'used', 'places' => \AB_MCP_Sync_Out::named_in( $sentence ) );
		}
		try {
			$html = ( new \ReflectionMethod( \AB_MCP_Transfer_View::class, 'uses_html' ) )->invoke( null, $uses );
		} finally {
			unregister_sidebar( 'fuss' );
		}
		self::assertSame(
			array(
				'Still on the live site: menu “Fusszeile”. It is still used here: widget “Links” in “Footer”.',
				'Still on the live site: menu item “Partner”. It is still used here: menu item “Darunter”.',
				'Still on the live site: category “Aktionen”. It is still used here: page “Über uns”, setting “Default Post Category”.',
			),
			explode( "\n", html_entity_decode( wp_strip_all_tags( str_replace( '</p>', "\n", $html ) ), ENT_QUOTES ) )
		);
	}

	/**
	 * Prüft: a new page a person edited on the live site since the click stays
	 * with «Undo», and its image with it, as the page shows it: the card says
	 * of both that they could not be undone, and not that the live site only
	 * uses them, as the page stays for the edit.
	 */
	public function testAnEditedPageKeepsItsImageAndTheCardCountsBoth(): void {
		list( $id, $page ) = self::put_live();
		wp_update_post( array( 'ID' => $page, 'post_title' => 'Neu und besser' ) );
		self::copy( 'undone' );
		self::assertSame( 'publish', get_post_status( $page ) );
		self::assertSame( array( $id ), array_values( self::library_a() ) );
		self::assertSame( array( array( 'used', true ) ), array_map( static fn( array $said ): array => array( $said[0], $said[2] ), self::said_of_images() ) );
		self::assertStringContainsString( '2 changes could not be fully undone. More settings → Takeover shows which ones and what to do.', self::card() );
		self::assertStringNotContainsString( 'still there because', self::card() );

		// Nor does it lead to deleting the image of that page where the copy does not answer for it.
		self::undone_with( static fn() => new \WP_Error( 'http_request_failed', 'No answer.' ), 'No answer' );
		self::assertStringContainsString( '2 changes could not be fully undone.', self::card() );
		self::assertStringNotContainsString( self::COPY_GONE, self::card() );
		self::assertSame( array( 'Still on the live site: image “neues-bild”. It is still used here: page “Neu und besser”.' ), self::where() );
	}

	/**
	 * Prüft: a file the click found on the live site already, and one another
	 * entry of its library names since then, stay where they are while the
	 * image goes with every other file.
	 */
	public function testAFileThatWasHereBeforeOrThatAnotherEntryNamesStays(): void {
		self::copy( 'a_copy' );
		list( $there ) = self::a_page_with_its_image( 'neu', 'neues-bild.jpg' );
		$main          = self::file_b( $there );
		$at            = self::uploads_root( 'a' ) . '/' . $main;
		wp_mkdir_p( dirname( $at ) );
		self::assertTrue( copy( self::uploads_root( 'b' ) . '/' . $main, $at ) );
		self::assertSame( self::LIVE, self::copy( 'first_click' ) );
		$id    = (int) self::library_a()[ $main ];
		$size  = dirname( $main ) . '/' . (string) reset( wp_get_attachment_metadata( $id )['sizes'] )['file'];
		$other = wp_insert_attachment( array( 'post_title' => 'Von Hand', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ), $size );
		$sums  = array_map( static fn( string $path ): string => (string) hash_file( 'sha256', self::uploads_root( 'a' ) . '/' . $path ), array( $main, $size ) );
		self::assertGreaterThan( 2, count( self::files_a() ) );

		self::copy( 'undone' );
		self::assertSame( array( $size => $other ), self::library_a(), self::card() );
		$both = array( $main, $size );
		sort( $both );
		self::assertSame( $both, self::files_a(), 'Every other file of it went.' );
		self::assertSame( $sums, array_map( static fn( string $path ): string => (string) hash_file( 'sha256', self::uploads_root( 'a' ) . '/' . $path ), array( $main, $size ) ) );
		self::assertFalse( has_filter( 'wp_delete_file' ), 'What holds them back is gone again.' );
	}

	/** Answers for the copy: $answer( url, its own answer ), or its own where that gives null; how often it was asked for its files. */
	private static function asks( callable $answer ): object {
		return new class( $answer ) {
			/** @var callable */
			private $answer;
			/** @var int */
			public $asked = 0;
			public function __construct( callable $answer ) {
				$this->answer = $answer;
			}
			public function get( $url, array $args = array() ) {
				$order        = str_contains( (string) $url, '/staging-order&' );
				$this->asked += $order ? 1 : 0;
				$own          = static fn() => ( new PutLiveCopyFetcher() )->get( $url, $args );
				return $order ? ( $this->answer )( $own ) ?? $own() : $own();
			}
		};
	}

	/** «Undo» with these answers of the copy, which it asks once for the files of all its images. */
	private static function undone_with( callable $answer, string $what ): void {
		$asks = self::asks( $answer );
		AB_MCP_Sync_Attachment_Writer::$fetcher = $asks;
		self::copy( 'undone' );
		self::assertSame( 1, $asks->asked, $what );
	}

	/** What the step of one says of it, and the page «Takeover» by its name beside others that stay. */
	private const ALONE = 'The staging copy no longer has it or could not be reached. It may be the only copy left. If you no longer need it, delete it under Media.';

	/** What the card says of new images the copy may no longer have. */
	private const COPY_GONE = 'The new images stay on the live site, because its staging copy no longer has them or could not be reached. They may be the only copies left. If you no longer need them, delete them under Media.';

	/**
	 * Prüft: while the staging copy does not answer, does not know the
	 * question, or answers what its confirmed key did not sign, the new images
	 * stay, as they may be the only ones left, and the card says so; one
	 * «Undo» asks the copy once for all of them. Once the copy answers again,
	 * «Undo» takes them out.
	 */
	public function testNewImagesStayWhileTheirCopyDoesNotAnswerForThem(): void {
		$files = self::files_a();
		self::copy( 'a_copy' );
		self::a_page_with_its_image( 'neu', 'eins.jpg' );
		self::a_page_with_its_image( 'auch', 'zwei.jpg' );
		self::assertSame( self::LIVE, self::copy( 'first_click' ) );
		$library = self::library_a();
		self::assertCount( 2, $library );
		$laid   = self::files_a();
		$forged = static function ( callable $own ) {
			$is                            = $own();
			$said                          = json_decode( (string) $is['body'], true );
			$said['manifest']['signature'] = base64_encode( str_repeat( 'x', 64 ) );
			$is['body']                    = (string) wp_json_encode( $said );
			return $is;
		};
		foreach ( array(
			'no answer'       => static fn() => new \WP_Error( 'http_request_failed', 'Nichts da.' ),
			'an older version' => static fn() => array( 'response' => array( 'code' => 404 ), 'headers' => array(), 'body' => '{"code":"rest_no_route"}' ),
			'another key'     => $forged,
		) as $what => $answer ) {
			self::undone_with( $answer, $what );
			self::assertSame( $library, self::library_a(), $what );
			self::assertSame( $laid, self::files_a(), $what );
			self::assertSame( array( 'trash' ), array_values( self::pages_a( 'Neu' ) ), $what );
			$said = self::said_of_images();
			self::assertNotSame( array(), $said, $what );
			foreach ( $said as $one ) {
				self::assertSame( array( 'copy', true ), array( $one[0], $one[2] ), $what );
				self::assertStringEndsWith( self::ALONE, $one[1], $what );
			}
			self::assertStringContainsString( self::COPY_GONE, self::card(), $what );
			self::assertStringNotContainsString( 'could not be fully undone', self::card(), $what );
		}
		self::undone_with( static fn() => null, 'the copy' );
		self::assertSame( array(), self::library_a(), self::card() );
		self::assertSame( $files, self::files_a() );
		self::assertStringContainsString( self::WHOLE, self::card() );
	}

	/**
	 * Prüft: while the copy does not say that it has the image, nothing leads
	 * to deleting it as long as something here uses it or may use it, neither
	 * the card, nor «Takeover», nor the row of its run, nor the step: with a
	 * number nobody can say the meaning of, then with a page that shows it.
	 * Once nothing needs it, they say why it stays.
	 * Sonst: red at 0f6933fe, a person deletes the image a public page shows.
	 */
	public function testNothingLeadsToDeletingAnImageThatIsStillNeeded(): void {
		list( $id, $page ) = self::put_live();
		$run  = max( ( new \ReflectionMethod( PutLiveTest::class, 'click_runs' ) )->invoke( null, (string) self::copy( 'click' )['id'] ) );
		$text = static fn( string $html ): string => trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES ) ) );
		$says = static fn(): array => array(
			'card' => self::card(),
			'page' => $text( \AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) ),
			'row'  => $text( ( new \ReflectionMethod( \AB_MCP_Transfer_View::class, 'result_html' ) )->invoke( null, AB_MCP_Transfer::result( \AB_MCP_Sync_Run::get( $run ) + array( 'kept' => true ) ) ) ),
			'step' => self::said_of_images()[0][1],
		);
		$none = static fn(): \WP_Error => new \WP_Error( 'http_request_failed', 'No answer.' );
		$ways = static function ( bool $led ) use ( $says ): void {
			foreach ( $says() as $where => $said ) {
				self::assertSame( $led, str_contains( $said, self::COPY_GONE ) || str_contains( $said, self::ALONE ), $where . ': ' . $said );
			}
		};
		$number = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zahlen', 'post_content' => 'Text.', 'meta_input' => array( 'anzahl' => (string) $id ) ) );
		self::undone_with( $none, 'The number' );
		self::assertSame( 'trash', get_post_status( $page ) );
		$ways( false );
		self::assertSame( array(), self::where() );
		self::assertStringContainsString( self::PARTLY, self::card() );

		wp_delete_post( $number, true );
		$shows = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Über uns', 'post_content' => '<img src="' . wp_get_attachment_url( $id ) . '">' ) );
		self::undone_with( $none, 'The page' );
		$ways( false );
		self::assertSame( array( 'Still on the live site: image “neues-bild”. It is still used here: page “Über uns”.' ), self::where() );
		self::assertStringContainsString( self::USED, self::card() );

		wp_delete_post( $shows, true );
		self::undone_with( $none, 'Nothing' );
		self::assertSame( array( $id ), array_values( self::library_a() ) );
		self::assertStringContainsString( self::COPY_GONE, self::card() );
		self::assertStringNotContainsString( 'could not be fully undone', self::card() );
		self::assertStringContainsString( self::COPY_GONE, $says()['row'] );
		self::assertStringContainsString( self::ALONE, $says()['step'] );
	}

	/**
	 * Prüft: of two new images of one page, one that a page of the live site
	 * uses since then and one that the copy no longer has: only the second,
	 * by its name, leads to deleting it; the first says where it is used, also
	 * where the copy no longer has it either. No sentence on all new images
	 * then, neither on «Takeover», nor in the row of the run, nor on the card,
	 * nor at a step. Once nothing uses the first, that sentence holds for both.
	 * Sonst: red at f7f2e96c, the page leads to deleting «the new images», one
	 * of which a public page shows.
	 */
	public function testOnlyTheImageNothingUsesLeadsToDeletingIt(): void {
		self::copy( 'a_copy' );
		$there = array();
		$text  = '';
		foreach ( array( 'benutzt', 'allein' ) as $name ) {
			$there[ $name ] = self::upload_b( "$name.jpg", 'image/jpeg', self::jpeg( 400, 300, array( 200, 90, strlen( $name ) ) ), array(), $name );
			$text          .= "<!-- wp:image {\"id\":{$there[ $name ]}} --><figure class=\"wp-block-image\"><img src=\"" . PutLiveCopyTest::COPY . '/' . self::UPLOADS . '/' . self::file_b( $there[ $name ] ) . "\" class=\"wp-image-{$there[ $name ]}\"/></figure><!-- /wp:image -->";
		}
		self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu', $text ), 'as' => 'page' ) ) );
		self::assertSame( self::LIVE, self::copy( 'first_click' ), self::card() );
		$library = self::library_a();
		self::assertCount( 2, $library );
		$used  = (int) current( array_filter( $library, static fn( string $file ): bool => str_contains( $file, 'benutzt' ), ARRAY_FILTER_USE_KEY ) );
		$shows = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Über uns', 'post_content' => '<img src="' . wp_get_attachment_url( $used ) . '">' ) );
		$run   = max( ( new \ReflectionMethod( PutLiveTest::class, 'click_runs' ) )->invoke( null, (string) self::copy( 'click' )['id'] ) );
		$row   = static fn(): string => html_entity_decode( wp_strip_all_tags( ( new \ReflectionMethod( \AB_MCP_Transfer_View::class, 'result_html' ) )->invoke( null, AB_MCP_Transfer::result( \AB_MCP_Sync_Run::get( $run ) + array( 'kept' => true ) ) ) ), ENT_QUOTES );
		$page  = static fn(): string => html_entity_decode( wp_strip_all_tags( \AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) ), ENT_QUOTES );
		$alone = 'Still on the live site: image “allein”. ' . self::ALONE;
		$where = 'Still on the live site: image “benutzt”. It is still used here: page “Über uns”.';

		self::b( array( array( 'op' => 'delete_post', 'post' => $there['allein'] ) ) );
		// «Undo all» of the page, to its end.
		$all = static function (): void {
			for ( $i = 0; $i < 60; $i++ ) {
				$chain = AB_MCP_Transfer::view()['chain'];
				$back  = $chain['back'];
				self::assertIsString( \AB_MCP_Transfer_All::back( (string) $chain['print'], (string) ( $back['open'] ? $back['print'] : $back['preview']['print'] ), true ) );
				if ( ! AB_MCP_Transfer::view()['chain']['back']['open'] ) {
					return;
				}
			}
			self::fail( '«Undo all» did not end.' );
		};
		foreach ( array( 'the copy still has the one in use', 'nor that one', 'with «Undo all»' ) as $what ) {
			'with «Undo all»' === $what ? $all() : self::copy( 'undone' );
			self::assertEquals( $library, self::library_a(), $what );
			self::assertSame( array( $where, $alone ), self::where(), $what );
			self::assertStringContainsString( $alone, $row(), $what );
			foreach ( array( $page(), $row(), self::card() ) as $said ) {
				self::assertStringNotContainsString( self::COPY_GONE, $said, $what );
			}
			self::assertSame( array( 1, 1 ), array( substr_count( $page(), 'delete it under Media' ), substr_count( $row(), 'delete it under Media' ) ), $what );
			self::assertStringNotContainsString( 'under Media', self::card(), $what );
			$steps = array();
			foreach ( \AB_MCP_Sync_Run::reverts_of( $run ) as $way ) {
				foreach ( \AB_MCP_Sync_Run::steps( (int) $way['run_id'] ) as $step ) {
					if ( 'failed' === $step['state'] ) {
						$steps[] = (string) $step['result']['message'];
					}
				}
			}
			self::assertSame( array( 'Not written: ' . self::ALONE ), array_values( array_unique( preg_grep( '/Media/', $steps ) ) ), $what );
			self::b( array( array( 'op' => 'delete_post', 'post' => $there['benutzt'] ) ) );
		}

		wp_delete_post( $shows, true );
		self::copy( 'undone' );
		self::assertSame( array(), self::where() );
		self::assertStringContainsString( self::COPY_GONE, $row() );
		self::assertStringContainsString( self::COPY_GONE, self::card() );
		$all();
		self::assertSame( array(), self::where() );
		self::assertStringContainsString( self::COPY_GONE, $page() );
	}

	/**
	 * Prüft: an image deleted on the copy since the click stays on the live
	 * site, and so does one of which a file is another there, while the one
	 * the copy still has goes: one question for all three. Once a file is as
	 * it was again, «Undo» takes its image out as well.
	 */
	public function testAnImageTheCopyNoLongerHasStays(): void {
		self::copy( 'a_copy' );
		$there = array();
		foreach ( array( 'eins', 'zwei', 'drei' ) as $name ) {
			$there[ $name ] = self::a_page_with_its_image( $name, "$name.jpg" )[0];
		}
		$zwei = self::file_b( $there['zwei'] );
		self::assertSame( self::LIVE, self::copy( 'first_click' ) );
		$library = self::library_a();
		self::assertCount( 3, $library );
		$laid  = self::files_a();
		$bytes = base64_encode( (string) file_get_contents( self::uploads_root( 'b' ) . '/' . $zwei ) );
		self::b(
			array(
				array( 'op' => 'delete_post', 'post' => $there['eins'] ),
				array( 'op' => 'put_file', 'path' => $zwei, 'bytes' => base64_encode( self::jpeg( 400, 300, array( 1, 2, 3 ) ) ) ),
			)
		);

		self::undone_with( static fn() => null, 'the copy' );
		$stay = array_filter( $library, static fn( string $file ): bool => ! str_contains( $file, 'drei' ), ARRAY_FILTER_USE_KEY );
		self::assertCount( 2, $stay );
		self::assertEquals( $stay, self::library_a(), self::card() );
		self::assertSame( array_values( array_filter( $laid, static fn( string $file ): bool => ! str_contains( $file, 'drei' ) ) ), self::files_a() );
		self::assertStringContainsString( self::COPY_GONE, self::card() );
		self::assertStringNotContainsString( 'could not be fully undone', self::card() );

		self::b( array( array( 'op' => 'put_file', 'path' => $zwei, 'bytes' => $bytes ) ) );
		self::undone_with( static fn() => null, 'as it was' );
		self::assertSame( array( 'eins' ), array_map( static fn( string $file ): string => basename( $file, '.jpg' ), array_keys( self::library_a() ) ), self::card() );
		self::assertStringContainsString( self::COPY_GONE, self::card() );
	}

	/**
	 * Prüft: an image that lies in the trash of the media library of the copy
	 * (MEDIA_TRASH) is as good as deleted there, as WordPress empties the trash
	 * by itself: it stays on the live site, and the card says why. Restored on
	 * the copy, «Undo» takes it out.
	 * Sonst: red at K4, the image leaves the live site while the copy is about
	 * to delete the last one.
	 */
	public function testAnImageInTheTrashOfTheCopyStays(): void {
		self::copy( 'a_copy' );
		$there = self::a_page_with_its_image( 'neu', 'neues-bild.jpg' )[0];
		self::assertSame( self::LIVE, self::copy( 'first_click' ) );
		$library = self::library_a();
		self::assertCount( 1, $library );
		$laid = self::files_a();
		self::assertTrue( self::b( array( array( 'op' => 'trash_post', 'post' => $there, 'as' => 'trash' ) ) )['trash'] );

		self::undone_with( static fn() => null, 'In the trash' );
		self::assertSame( array( $library, $laid ), array( self::library_a(), self::files_a() ), self::card() );
		self::assertSame( array( 'trash' ), array_values( self::pages_a( 'Neu' ) ) );
		self::assertStringContainsString( self::COPY_GONE, self::card() );

		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $there, 'post_status' => 'inherit' ) ) ) );
		self::undone_with( static fn() => null, 'Restored' );
		self::assertSame( array(), self::library_a(), self::card() );
		self::assertStringContainsString( self::WHOLE, self::card() );
	}
}
