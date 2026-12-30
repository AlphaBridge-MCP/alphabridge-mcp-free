<?php
/**
 * The settings of a plugin (the kind plugin_settings): what of the rows of
 * Yoast SEO and Rank Math is read, how it is compared, and what the card says
 * of it without AlphaBridge Pro. The plugins are stand-ins with their folder
 * and their rows; the helpers are those of PutLiveCopyTest.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Sync_Db_Kinds;
use AB_MCP_Sync_Inventory;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/PutLiveCopyTest.php';

final class PutLivePluginSettingsTest extends TestCase {

	private const YOAST = 'wordpress-seo';

	private const TITLES = array(
		'title-home-wpseo'    => '%%sitename%%',
		'metadesc-home-wpseo' => '',
		'company_name'        => 'Praxis',
		'company_logo'        => '',
		'company_logo_id'     => 0,
		'noindex-post'        => false,
		'rssafter'            => 'The post',
	);

	private const PRO = 'AlphaBridge Pro takes these live with the same click. Without Pro, make these changes directly on the live site.';

	private const STAYS = 'Some settings of Yoast SEO stay on the copy: those about search engines and web addresses. A copy is often hidden from search engines, and the live site must stay visible. If you want them on the live site too, set them there yourself, in the same plugin.';

	private const BOTH = 'Both sites changed this since you made the copy, so the click keeps the version of the live site. If you still want your change from the copy, make it on the live site as well.';

	/** @var PutLiveCopyTest */
	private $copy;

	protected function setUp(): void {
		$this->copy = new PutLiveCopyTest( 'testTheTablesOfThisPluginAreNoChangeOfACopy' );
		$this->of( 'setUp' );
		foreach ( array( 'a', 'b' ) as $site ) {
			wp_mkdir_p( dirname( self::main( $site ) ) );
			file_put_contents( self::main( $site ), "<?php\n/**\n * Plugin Name: Yoast SEO\n * Version: 29.1\n */\n" );
		}
		update_option( 'wpseo_titles', self::TITLES );
		update_option( 'active_plugins', array_merge( (array) get_option( 'active_plugins' ), array( 'wordpress-seo/wp-seo.php' ) ) );
	}

	protected function tearDown(): void {
		foreach ( array( 'a', 'b' ) as $site ) {
			unlink( self::main( $site ) );
			rmdir( dirname( self::main( $site ) ) );
		}
		$this->of( 'tearDown' );
	}

	private static function main( string $site ): string {
		return AB_MCP_IT_Sites::docroot( $site ) . '/wp-content/plugins/wordpress-seo/wp-seo.php';
	}

	/** A helper of PutLiveCopyTest, at the one object of this case. */
	private function of( string $name, ...$args ) {
		return ( new \ReflectionMethod( PutLiveCopyTest::class, $name ) )->invoke( $this->copy, ...$args );
	}

	/** An object of this site as the takeover reads it now; null for none. */
	private static function read( string $ref ): ?array {
		wp_cache_flush();
		$is = AB_MCP_Sync_Db_Kinds::for_pair( 'plugin_settings' )->canonical( array( 'kind' => 'plugin_settings', 'ref' => $ref, 'source' => AB_MCP_Sync_Inventory::source( array( AB_MCP_IT_Sites::url( 'a' ) ) ) ) );
		return is_wp_error( $is ) ? null : $is;
	}

	/** The hash of what goes and of what stays, with other fields in the row; null in $with takes a field out. */
	private static function hashes( array $with ): array {
		update_option( 'wpseo_titles', array_filter( array_replace( self::TITLES, $with ), static fn( $value ): bool => 'out' !== $value ) );
		return array( self::read( self::YOAST )['hash'], self::read( self::YOAST . '/stays' )['hash'] );
	}

	/**
	 * Prüft: a number and its text are the same, and so are null and an empty
	 * text; a field that is missing is neither empty nor off. A field of no
	 * list changes nothing, one that hides a page only what stays.
	 * Sonst: a plugin that writes its row anew is a change nobody made, or a
	 * page hidden on the copy is hidden on the live site.
	 */
	public function testAFieldIsComparedByWhatItSays(): void {
		list( $goes, $stays ) = self::hashes( array() );
		self::assertSame( array( $goes, $stays ), self::hashes( array( 'company_logo_id' => '0', 'metadesc-home-wpseo' => null, 'rssafter' => 'Another' ) ) );
		self::assertNotSame( $goes, self::hashes( array( 'metadesc-home-wpseo' => 'out' ) )[0] );
		$hidden = self::hashes( array( 'noindex-post' => true ) );
		self::assertSame( $goes, $hidden[0] );
		self::assertNotSame( $stays, $hidden[1] );
		self::assertNotSame( $stays, self::hashes( array( 'noindex-post' => 'out' ) )[1] );
	}

	/**
	 * Prüft: what the screens of Rank Math 1.0.285 add to its rows, or write
	 * another way, at a save where the person changed nothing of it (measured):
	 * a field with its value of the start, a switch as true or as the word on,
	 * an empty one for off. Neither of the two objects changes, whatever of it a
	 * website has; a switch turned over and a page hidden by hand do change them.
	 * Sonst: whoever sets one title on the copy reads that settings about search
	 * engines stay there, though nobody touched any.
	 */
	public function testWhatRankMathAddsAtASaveIsNoChange(): void {
		$with = static function ( array $titles, array $general ): array {
			update_option( 'rank-math-options-titles', $titles );
			update_option( 'rank-math-options-general', $general );
			return array( self::read( 'seo-by-rank-math' )['hash'], self::read( 'seo-by-rank-math/stays' )['hash'] );
		};
		$none    = array( 'max-snippet' => '-1', 'max-video-preview' => '-1', 'max-image-preview' => 'large' );
		$titles  = array( 'homepage_title' => '%sitename%', 'capitalize_titles' => 'off', 'disable_author_archives' => 'off', 'author_robots' => array( 'noindex' ), 'pt_attachment_custom_robots' => 'on' );
		$general = array( 'breadcrumbs_blog_page' => 'off', 'redirections_debug' => 'off' );
		$saved   = array( 'disable_author_archives' => '', 'pt_attachment_custom_robots' => true, 'robots_global' => array( 'index' ), 'homepage_robots' => array( 'index' ), 'advanced_robots_global' => $none, 'pt_post_advanced_robots' => $none, 'noindex_paginated_pages' => 'off', 'pt_neu_custom_robots' => false ) + $titles;
		$more    = array( 'breadcrumbs_blog_page' => false, 'redirections_debug' => false, 'breadcrumbs_hide_taxonomy_name' => 'off', 'breadcrumbs_home_link' => home_url() );
		$start   = $with( $titles, $general );
		self::assertSame( $start, $with( $saved, $more ) );
		foreach ( array( 'robots_global' => array( 'noindex' ), 'noindex_paginated_pages' => 'on', 'disable_author_archives' => 'on', 'author_robots' => array( 'index' ) ) as $field => $value ) {
			$is = $with( array( $field => $value ) + $saved, $more );
			self::assertSame( array( true, false ), array( $start[0] === $is[0], $start[1] === $is[1] ), $field );
		}
		foreach ( array( array( array( 'capitalize_titles' => true ) + $saved, $more ), array( $saved, array( 'breadcrumbs_hide_taxonomy_name' => 'on' ) + $more ) ) as $rows ) {
			$is = $with( ...$rows );
			self::assertSame( array( false, true ), array( $start[0] === $is[0], $start[1] === $is[1] ) );
		}
	}

	/**
	 * Prüft: the version of the plugin and whether it runs stand with its
	 * settings; what stays has its lock; a value with a tag or a folder of the
	 * server holds what goes, and the number of a logo is a reference to its
	 * image, without its address.
	 */
	public function testWhatHoldsTheSettingsStandsWithThem(): void {
		$is = self::read( self::YOAST );
		self::assertSame( array( array( 'plugin' => self::YOAST, 'stays' => false, 'version' => '29.1', 'runs' => true ), array(), true ), array( $is['identity'], $is['locks'], $is['complete'] ) );
		self::assertSame( array( 'plugin_settings:stays' ), array_column( self::read( self::YOAST . '/stays' )['locks'], 'key' ) );
		self::assertNull( self::read( 'seo-by-rank-math' ) );
		foreach ( array( '<b>Praxis</b>', ABSPATH . 'wp-content' ) as $value ) {
			self::hashes( array( 'company_name' => $value ) );
			self::assertSame( array( 'plugin_settings:value' ), array_unique( array_column( self::read( self::YOAST )['locks'], 'key' ) ), $value );
		}
		$logo = (int) wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'Logo', 'post_status' => 'inherit' ), 'logo.png' );
		self::hashes( array( 'company_logo_id' => $logo, 'company_logo' => AB_MCP_IT_Sites::url( 'a' ) . '/logo.png' ) );
		$is = self::read( self::YOAST );
		self::assertSame( array( array(), array( array( 'post', $logo ) ) ), array( $is['locks'], array_map( static fn( array $ref ): array => array( $ref['space'], $ref['id'] ), $is['refs'] ) ) );
		self::assertArrayNotHasKey( 'company_logo', $is['form']['fields']['wpseo_titles'] );
	}

	/**
	 * Prüft, without Pro: a title changed on the copy goes with Pro, and one the
	 * live site changed as well stays with the sentence for both; what hides a
	 * page has its own sentence; settings saved without a change, or changed on
	 * the live site alone, are named nowhere.
	 */
	#[TestWith( array( array( 'title-home-wpseo' => 'Kopie', 'noindex-post' => true ), array(), array( self::PRO, self::STAYS ) ) )]
	#[TestWith( array( array( 'title-home-wpseo' => 'Kopie' ), array( 'company_name' => 'Live' ), array( self::BOTH ) ) )]
	#[TestWith( array( array( 'title-home-wpseo' => 'Kopie' ), array( 'rssafter' => 'Live' ), array( self::PRO ) ) )]
	#[TestWith( array( array( 'company_logo_id' => '0' ), array( 'title-home-wpseo' => 'Live', 'noindex-post' => true ), array() ) )]
	public function testTheListSaysWhatStaysAndWhy( array $copy, array $live, array $said ): void {
		$this->of( 'a_copy' );
		$this->of( 'set_on_the_copy', array( 'wpseo_titles' => array_replace( self::TITLES, $copy ) ) );
		update_option( 'wpseo_titles', array_replace( self::TITLES, $live ) );
		$this->of( 'fetched' );
		$list = array_filter( $this->of( 'stayed' ), static fn( array $names ): bool => in_array( 'settings of Yoast SEO', $names, true ) );
		self::assertEqualsCanonicalizing( $said, array_keys( $list ), (string) wp_json_encode( $this->of( 'stayed' ) ) );
	}
}
