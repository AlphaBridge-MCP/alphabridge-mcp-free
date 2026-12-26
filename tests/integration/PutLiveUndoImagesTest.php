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

		self::copy( 'fetched' );
		self::copy( 'asked' );
		self::assertSame( self::LIVE, self::copy( 'yes' ), self::card() );
		$library = self::library_a();
		self::assertCount( 1, $library );
		$pages = array_keys( self::pages_a( 'Neu' ), 'publish', true );
		self::assertCount( 1, $pages );
		self::assertSame( (string) reset( $library ), get_post_meta( (int) $pages[0], '_thumbnail_id', true ) );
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

	/** What the ways back of the runs of the click said last of each image they left. */
	private static function said_of_images(): array {
		$said = array();
		foreach ( ( new \ReflectionMethod( PutLiveTest::class, 'click_runs' ) )->invoke( null, (string) self::copy( 'click' )['id'] ) as $run ) {
			foreach ( \AB_MCP_Sync_Run::reverts_of( $run ) as $way ) {
				foreach ( \AB_MCP_Sync_Run::steps( (int) $way['run_id'] ) as $step ) {
					if ( 'failed' === $step['state'] ) {
						$said[ $run ] = array( $step['result']['for'] ?? '', $step['result']['message'], $step['result']['again'] ?? false );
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

	/** Answers for the copy: $answer( url ), or its own where that gives null; how often it was asked for its key. */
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
				++$this->asked;
				return ( $this->answer )( (string) $url ) ?? ( new PutLiveCopyFetcher() )->get( $url, $args );
			}
		};
	}

	/**
	 * Prüft: while the staging copy does not answer, or another site or key
	 * answers there, the new images stay, as they may be the only ones left,
	 * and the card says so; one «Undo» asks the copy once for all of them.
	 * Once the copy is there again, «Undo» takes them out.
	 */
	public function testNewImagesStayWhileTheirCopyIsNotThere(): void {
		$files = self::files_a();
		self::copy( 'a_copy' );
		self::a_page_with_its_image( 'neu', 'eins.jpg' );
		self::a_page_with_its_image( 'auch', 'zwei.jpg' );
		self::assertSame( self::LIVE, self::copy( 'first_click' ) );
		$library = self::library_a();
		self::assertCount( 2, $library );
		$laid = self::files_a();
		$says = 'The new images stay on the live site, because its staging copy is no longer there or could not be reached. They may be the only copies left. If you no longer need them, delete them under Media.';
		$key  = static function ( string $url ) {
			$is                      = ( new PutLiveCopyFetcher() )->get( $url );
			$said                    = json_decode( (string) $is['body'], true );
			$other                   = \AB_MCP_Sync_Key::site_form( 'https://andere.example' );
			$said['site']            = $other;
			$is['body']              = (string) wp_json_encode( $said );
			return $is;
		};
		foreach ( array(
			'no answer'       => static fn() => new \WP_Error( 'http_request_failed', 'Nichts da.' ),
			'no staging site' => static fn() => array( 'response' => array( 'code' => 404 ), 'headers' => array(), 'body' => '{"code":"rest_no_route"}' ),
			'another site'    => $key,
		) as $what => $answer ) {
			$asks = self::asks( $answer );
			AB_MCP_Sync_Attachment_Writer::$fetcher = $asks;
			self::copy( 'undone' );
			self::assertSame( 1, $asks->asked, $what );
			self::assertSame( $library, self::library_a(), $what );
			self::assertSame( $laid, self::files_a(), $what );
			self::assertSame( array( 'trash' ), array_values( self::pages_a( 'Neu' ) ), $what );
			foreach ( self::said_of_images() as $said ) {
				self::assertSame( array( 'copy', true ), array( $said[0], $said[2] ), $what );
				self::assertStringEndsWith( $says, $said[1], $what );
			}
			self::assertStringContainsString( $says, self::card(), $what );
			self::assertStringNotContainsString( 'could not be fully undone', self::card(), $what );
		}
		$asks = self::asks( static fn() => null );
		AB_MCP_Sync_Attachment_Writer::$fetcher = $asks;
		self::copy( 'undone' );
		self::assertSame( 1, $asks->asked );
		self::assertSame( array(), self::library_a(), self::card() );
		self::assertSame( $files, self::files_a() );
		self::assertStringContainsString( self::WHOLE, self::card() );
	}
}
