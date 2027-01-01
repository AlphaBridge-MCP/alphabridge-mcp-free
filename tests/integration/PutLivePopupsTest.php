<?php
/**
 * «Put this state live» with the popups of Popup Maker: on a real copy
 * (PutLiveCopyTest) a person changes something and clicks once. No popup goes
 * live; what the click says and does beside one is true. The plugin itself is
 * not here: its popups are stored as Popup Maker 1.25.1 stores them, a post of
 * the type popup with its fields.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Start;
use AB_MCP_Transfer;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLiveTest.php';
require_once __DIR__ . '/PutLiveCopyTest.php';
require_once __DIR__ . '/PutLiveFormsTest.php';

final class PutLivePopupsTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	private const LIVE = 'Live. Your visitors see it now.';

	/** Why a page stays: its popup is none here, or another one. */
	private const STAYS = '“%1$s” stays on the copy, because it opens a popup the click does not take along. Create this popup on the live site, in the same plugin, and make the changes to “%1$s” there by hand. The other changes are not affected.';

	/** Why a page stays: its popup is here, and does not open. */
	private const OFF = '“%1$s” stays on the copy, because it opens a popup that is switched off on the live site. Check that popup there and switch it on. Then click Put this state live again.';

	/** Why a page stays: Popup Maker does not run on the live site. */
	private const NEEDS = '“%1$s” stays on the copy, because it needs the plugin %2$s, which does not run on the live site. Turn it on there, or install it first, then click Put this state live again. The other changes are not affected.';

	/** What PutLiveFormsTest says of a page that shows a form, and of one both sites changed. */
	private const FORM = '“%1$s” stays on the copy, because it shows a form the click does not take along. Create this form on the live site, in the same plugin, and make the changes to “%1$s” there by hand. The other changes are not affected.';
	private const BOTH = 'Both sites changed this since you made the copy, so the click keeps the version of the live site. If you still want your change from the copy, make it on the live site as well.';

	/** When a popup was made that both sites have, and one made since. */
	private const BEFORE = '2026-11-02 08:00:00';
	private const SINCE  = '2026-12-29 10:00:00';

	/** What Popup Maker writes by itself as a visitor opens a popup, clicks in it or sends its form. */
	private const COUNTS = array( 'popup_open_count' => '4', 'popup_open_count_total' => '9', 'popup_last_opened' => '1798624800', 'popup_conversion_count' => '1', 'popup_conversion_count_total' => '2', 'popup_last_conversion' => '1798624801', 'popup_conversion_rate' => '0.25', 'popup_count_reset' => 'a:1:{s:9:"timestamp";i:1798624802;}', '_pum_form_conversion_count' => '3', '_pum_link_click_count' => '5' );

	protected function setUp(): void {
		self::copy( 'leave_copy' );
		$this->media_set_up();
		AB_MCP_Transfer::load();
		require_once AB_MCP_DIR . 'includes/sync/class-sync-start.php';
		register_post_type( 'popup', array( 'public' => false, 'labels' => array( 'singular_name' => 'Popup' ) ) );
		// Popup Maker runs here, and WPForms, by their shortcodes.
		add_shortcode( 'popup_trigger', '__return_empty_string' );
		add_shortcode( 'wpforms', '__return_empty_string' );
	}

	protected function tearDown(): void {
		\AB_MCP_Sync_Proposal::$limit = null;
		AB_MCP_Sync_Start::$clock     = null;
		AB_MCP_Sync_Pickup::$clock    = null;
		AB_MCP_Sync_Pickup::cancel();
		self::copy( 'leave_copy' );
		unregister_post_type( 'popup' );
		remove_shortcode( 'popup_trigger' );
		remove_shortcode( 'wpforms' );
		$this->media_tear_down();
	}

	/* ------------------------------------------------------------ helpers */

	/** A private helper of PutLiveCopyTest. */
	private static function copy( string $helper, ...$args ) {
		return ( new \ReflectionMethod( PutLiveCopyTest::class, $helper ) )->invoke( null, ...$args );
	}

	/** A popup as the plugin stores one, switched on, made at $made: its number, $id where that is given. */
	private static function popup( string $site, string $title, string $made, int $id = 0 ): int {
		global $wpdb;
		$wpdb->insert( AB_MCP_IT_Sites::prefix( $site ) . 'posts', ( $id > 0 ? array( 'ID' => $id ) : array() ) + array( 'post_type' => 'popup', 'post_status' => 'publish', 'post_title' => $title, 'post_name' => sanitize_title( $title ), 'post_content' => $title, 'post_author' => 1, 'post_date' => $made, 'post_date_gmt' => $made, 'post_modified' => $made, 'post_modified_gmt' => $made, 'post_excerpt' => '', 'to_ping' => '', 'pinged' => '', 'post_content_filtered' => '' ) ); // phpcs:ignore WordPress.DB
		$id = (int) $wpdb->insert_id;
		self::fields( $site, $id, array( 'enabled' => '1', 'data_version' => '3', 'popup_title' => '', 'popup_settings' => serialize( array( 'size' => 'medium', 'triggers' => array(), 'cookies' => array() ) ) ) );
		return $id;
	}

	/** Fields of a post of a site, each as the plugin stores it: made, or changed. */
	private static function fields( string $site, int $id, array $fields ): void {
		global $wpdb;
		$table = AB_MCP_IT_Sites::prefix( $site ) . 'postmeta';
		foreach ( $fields as $key => $value ) {
			$wpdb->delete( $table, array( 'post_id' => $id, 'meta_key' => $key ) ); // phpcs:ignore WordPress.DB
			$wpdb->insert( $table, array( 'post_id' => $id, 'meta_key' => $key, 'meta_value' => $value ) ); // phpcs:ignore WordPress.DB
		}
		wp_cache_flush();
	}

	private static function para( string $text ): string {
		return "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->\n\n";
	}

	/** A button of the editor with these attributes of its block, a class and an address. */
	private static function button( string $attributes, string $class = '', string $address = '' ): string {
		return "<!-- wp:buttons -->\n<div class=\"wp-block-buttons\"><!-- wp:button $attributes -->\n<div class=\"wp-block-button $class\"><a class=\"wp-block-button__link wp-element-button\"" . ( '' === $address ? '' : " href=\"$address\"" ) . ">Ansehen</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->";
	}

	/** A button that opens a popup, as the advice of the plugin has it: a class of its own. */
	private static function opens( int $popup ): string {
		return self::button( '{"className":"popmake-' . $popup . '"}', "popmake-$popup" );
	}

	/** A shortcode in its block. */
	private static function code( string $code ): string {
		return "<!-- wp:shortcode -->\n$code\n<!-- /wp:shortcode -->";
	}

	/** Every way a person opens a popup from a page by its number. */
	private static function ways( int $popup ): array {
		return array(
			'klasse'      => self::para( '<span class="gross popmake-' . $popup . ' popmake-do-default">Ansehen</span>' ),
			'feld'        => '<!-- wp:latest-posts {"className":"popmake-' . $popup . '"} /-->',
			'link'        => self::button( '{}', '', '#popmake-' . $popup ),
			'ganzer-link' => self::para( '<a href="https://example.org/angebot/?a=1&amp;b=2#popmake-' . $popup . '">Ansehen</a>' ),
			'navigation'  => '<!-- wp:navigation --><!-- wp:navigation-link {"label":"Ansehen","url":"#popmake-' . $popup . '","kind":"custom"} /--><!-- /wp:navigation -->',
			'blockfeld'   => self::button( '{"openPopupId":"' . $popup . '"}' ),
			'shortcode'   => self::code( '[popup_trigger id="' . $popup . '" tag="button"]Ansehen[/popup_trigger]' ),
			'eigene-nr'   => self::code( '[popup_trigger id="custom" custom_id="' . $popup . '"]Ansehen[/popup_trigger]' ),
			'newsletter'  => self::code( '[pum_sub_form openpopup="1" openpopup_id="' . $popup . '"]' ),
		);
	}

	/** What only looks like one: no page waits for it. */
	private static function no_ways( int $popup ): array {
		return array(
			'nur-zu'       => self::para( '<span class="popmake-close popmake-overlay popmake-title popmake-content popmake-do-default">Zu</span>' ),
			'andere-namen' => self::para( '<span class="popmake-umfrage popmake-' . $popup . '-gross mein-popmake-' . $popup . ' popmake-0">Ansehen</span>' ),
			'andere-links' => self::para( '<a href="#popmake-' . $popup . '-mehr">Eins</a> <a href="/popmake-' . $popup . '/">Zwei</a> <a href="#popmake-umfrage">Drei</a> <span data-ziel="#popmake-' . $popup . '">Vier</span>' ),
			'ohne-nummer'  => self::button( '{"openPopupId":""}' ) . self::button( '{"openPopupId":0}' ),
			'andere-codes' => self::code( '[popup_trigger id="custom"]Ansehen[/popup_trigger][popup_trigger]Ansehen[/popup_trigger][popup id="' . $popup . '"]Text[/popup][popup_close]Zu[/popup_close][popup_cookie name="a" expires="1 day"][pum_sub_form openpopup_id="' . $popup . '"][pum_sub_form openpopup="1" openpopup_id="0"]' ),
			'als-text'     => "<!-- wp:code -->\n<pre class=\"wp-block-code\"><code>&lt;a class=\"popmake-$popup\" href=\"#popmake-$popup\"&gt; &#91;popup_trigger id=\"$popup\"]</code></pre>\n<!-- /wp:code -->\n\n" . self::para( "So geht es: [[popup_trigger id=\"$popup\"]], popmake-$popup, openPopupId" ),
		);
	}

	/** Pages of the copy changed there, as wp-admin saves them. */
	private static function edited( array $texts ): void {
		self::copy( 'edited', $texts );
	}

	/** Pages new on the copy, by their names. */
	private static function made( array $pages ): void {
		foreach ( $pages as $name => $text ) {
			self::on_b( self::args( 'page', (string) $name, $text ) );
		}
	}

	/** Of these names the pages the live site has now. */
	private static function live( array $names ): array {
		return array_values( array_intersect( $names, array_keys( self::copy( 'public_a' ) ) ) );
	}

	/** The sentences of the list «Stayed on the copy» that stand for a page. */
	private static function stays(): array {
		return array_keys( array_filter( self::copy( 'stayed' ), static fn( array $names ): bool => array() !== array_filter( $names, static fn( string $name ): bool => str_starts_with( $name, 'page “' ) ) ) );
	}

	/** Fetched and asked: how many changes the question says go live. */
	private static function question(): int {
		self::copy( 'fetched' );
		return (int) ( self::copy( 'asked' )['asks'] ?? 0 );
	}

	/** What the list «Stayed on the copy» names, whatever it says of it, but the file that makes site B the copy. */
	private static function named(): array {
		return array_values( array_diff( array_merge( array(), ...array_values( self::copy( 'stayed' ) ) ), array( 'must-use plugin “ab-it-copy.php”' ) ) );
	}

	/* -------------------------------------------------------------- cases */

	/**
	 * Prüft, a page both sites have gets a button on the copy that opens a new
	 * popup there, and the live site has made another popup under that number
	 * since: the page stays as it is and is named with what to do, the plain
	 * change beside it goes live, and «Takeover» has no button for the page.
	 * Sonst: red at 2875c1e9, the page goes live and its button opens the
	 * other popup.
	 */
	public function testAPageWhosePopupIsAnotherOneOnTheLiveSiteStays(): void {
		$page  = self::copy( 'page_a', 'angebot' );
		$plain = self::copy( 'page_a', 'schlicht' );
		self::copy( 'a_copy' );
		$popup = self::popup( 'b', 'Frühling', self::SINCE );
		self::popup( 'a', 'Umfrage', '2026-12-29 11:00:00', $popup );
		self::edited( array( $page => self::para( 'Neuer Text.' ) . self::opens( $popup ), $plain => 'Neu.' ) );
		self::assertSame( 1, self::question(), 'The question counts the plain page alone.' );
		self::assertSame( array( sprintf( self::STAYS, 'Angebot' ) ), self::stays(), 'Said before «Yes» as well.' );
		self::assertSame( self::LIVE, self::copy( 'yes' ) );
		self::assertSame( array( 'Wie am Anfang.', 'Neu.' ), array( self::copy( 'text_a', $page ), self::copy( 'text_a', $plain ) ) );
		self::assertSame( array( sprintf( self::STAYS, 'Angebot' ) ), self::stays() );
		$row = array_column( AB_MCP_Transfer::view()['entrance']['pieces'], null, 'ref' )[ (string) $page ];
		self::assertSame( array( null, 'ab_mcp_sync_locked' ), array( $row['form'], $row['refused']['code'] ?? null ) );
	}

	/**
	 * Prüft, a new page for each way to open a popup by its number, where the
	 * live site has nothing under that number, or a post: each stays, with the
	 * sentence. A page with what only looks like one goes live as before.
	 * Sonst: red at 2875c1e9, each goes live and its button does nothing.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAPageWithoutItsPopupStaysWhateverOpensIt( bool $taken ): void {
		self::copy( 'a_copy' );
		$popup = self::popup( 'b', 'Frühling', self::SINCE );
		if ( $taken ) {
			$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_type' => 'post' ), array( 'ID' => self::popup( 'a', 'Beitrag', self::SINCE, $popup ) ) ); // phpcs:ignore WordPress.DB
			wp_cache_flush();
		}
		$ways = self::ways( $popup );
		$no   = $taken ? array( 'schlicht' => 'Neu.' ) : self::no_ways( $popup );
		self::made( $ways + $no );
		self::assertSame( count( $no ), self::question(), (string) wp_json_encode( self::stays(), JSON_UNESCAPED_UNICODE ) );
		self::assertStringStartsWith( self::LIVE, self::copy( 'yes' ) );
		self::assertSame( array_keys( $no ), self::live( array_keys( $ways + $no ) ) );
		self::assertEqualsCanonicalizing( array_map( static fn( string $name ): string => sprintf( self::STAYS, $name ), array_keys( $ways ) ), self::stays() );
	}

	/**
	 * Prüft, a page of the copy that opens a popup both sites have, which is
	 * switched off on the live site, or a draft there: it stays, and the
	 * sentence says that, never that the popup is missing. Once it opens there
	 * the next click brings the page.
	 * Sonst: red at 2875c1e9, the page goes live and its button does nothing.
	 */
	#[TestWith( array( 'off' ) )]
	#[TestWith( array( 'draft' ) )]
	public function testAPageWaitsForItsPopupThatDoesNotOpenOnTheLiveSite( string $how ): void {
		$popup = self::popup( 'a', 'Sommeraktion', self::BEFORE );
		$plain = self::copy( 'page_a', 'schlicht' );
		self::copy( 'a_copy' );
		$draft = static function ( string $status ) use ( $popup ): void {
			$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_status' => $status ), array( 'ID' => $popup ) ); // phpcs:ignore WordPress.DB
			wp_cache_flush();
		};
		'off' === $how ? self::fields( 'a', $popup, array( 'enabled' => '0' ) ) : $draft( 'draft' );
		self::made( array( 'angebot' => self::opens( $popup ) ) );
		self::edited( array( $plain => 'Neu.' ) );
		self::assertSame( 1, self::question() );
		self::assertSame( array( sprintf( self::OFF, 'angebot' ) ), self::stays() );
		self::assertSame( self::LIVE, self::copy( 'yes' ) );
		self::assertSame( array( array(), array( sprintf( self::OFF, 'angebot' ) ) ), array( self::live( array( 'angebot' ) ), self::stays() ) );

		// The plugin takes one without the field as switched on.
		'off' === $how ? $GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->postmeta, array( 'post_id' => $popup, 'meta_key' => 'enabled' ) ) : $draft( 'publish' ); // phpcs:ignore WordPress.DB
		wp_cache_flush();
		self::assertSame( 1, self::question() );
		self::assertStringStartsWith( self::LIVE, self::copy( 'yes' ) );
		self::assertSame( array( array( 'angebot' ), array() ), array( self::live( array( 'angebot' ) ), self::stays() ) );
	}

	/**
	 * Prüft, a text changed beside a button both sites have, and a new button
	 * on another page, both to a popup from before the copy was made: both
	 * pages go live. With a second button on the first, to a popup that is new
	 * on the copy, that page stays.
	 */
	public function testAPopupBothSitesHaveHoldsNoPage(): void {
		$popup = self::popup( 'a', 'Sommeraktion', self::BEFORE );
		$page  = self::copy( 'page_a', 'angebot', self::para( 'Alt.' ) . self::opens( $popup ) );
		$other = self::copy( 'page_a', 'kontakt' );
		self::copy( 'a_copy' );
		$text = self::para( 'Neu.' ) . self::opens( $popup );
		self::edited( array( $page => $text, $other => $text ) );
		self::assertSame( 2, self::question() );
		self::assertSame( self::LIVE, self::copy( 'yes' ) );
		self::assertSame( array( $text, $text, array() ), array( self::copy( 'text_a', $page ), self::copy( 'text_a', $other ), self::stays() ) );

		self::edited( array( $page => $text . self::opens( self::popup( 'b', 'Frühling', self::SINCE ) ) ) );
		self::question();
		self::assertNotSame( 'confirm', self::copy( 'click' )['phase'], 'Nothing goes with this click.' );
		self::assertSame( array( $text, array( sprintf( self::STAYS, 'Angebot' ) ) ), array( self::copy( 'text_a', $page ), self::stays() ) );
	}

	/**
	 * Prüft, a page beside a popup that opens by itself: nothing in the page
	 * opens it, so it goes live. One whose button stands on the live site
	 * already goes as well, though its popup is gone there.
	 */
	public function testAPageThatOpensNothingNewGoesLive(): void {
		$popup = self::popup( 'a', 'Sommeraktion', self::BEFORE );
		$page  = self::copy( 'page_a', 'angebot', self::para( 'Alt.' ) . self::opens( $popup ) );
		self::copy( 'a_copy' );
		wp_delete_post( $popup, true );
		$auto = self::popup( 'b', 'Frühling', self::SINCE );
		self::fields( 'b', $auto, array( 'popup_settings' => serialize( array( 'triggers' => array( array( 'type' => 'auto_open', 'settings' => array( 'delay' => '500' ) ) ) ) ) ) );
		$text = self::para( 'Neu.' ) . self::button( '{"openPopupId":' . $popup . '}' );
		self::edited( array( $page => $text ) );
		self::made( array( 'aktion' => 'Unsere Aktion.' ) );
		self::assertSame( 2, self::question() );
		self::assertStringStartsWith( self::LIVE, self::copy( 'yes' ) );
		self::assertSame( array( $text, array( 'aktion' ), array() ), array( self::copy( 'text_a', $page ), self::live( array( 'aktion' ) ), self::stays() ) );
	}

	/**
	 * Prüft, a page that shows a new form and opens a new popup: the sentence
	 * of the form stands. A page both sites changed that opens a new popup: the
	 * sentence that both changed it.
	 */
	public function testAFormStandsBeforeAPopupAndBothSitesBeforeEither(): void {
		$page = self::copy( 'page_a', 'angebot' );
		self::copy( 'a_copy' );
		$popup = self::popup( 'b', 'Frühling', self::SINCE );
		self::made( array( 'anfrage' => self::code( '[wpforms id="' . ( $popup + 1 ) . '"]' ) . self::opens( $popup ) ) );
		self::edited( array( $page => self::opens( $popup ) ) );
		wp_update_post( wp_slash( array( 'ID' => $page, 'post_content' => 'Hier geändert.' ) ) );
		self::assertSame( 0, self::question() );
		self::copy( 'yes' );
		self::assertSame( 'Hier geändert.', self::copy( 'text_a', $page ) );
		self::assertEqualsCanonicalizing( array( sprintf( self::FORM, 'anfrage' ), self::BOTH ), self::stays() );
	}

	/**
	 * Prüft, a popup both sites have, published and switched on, where Popup
	 * Maker does not run on the live site: a new page for each way to open it
	 * stays, with the plugin by its name, though something else gives its posts
	 * their type there; the plain page goes. Once it runs there the next click
	 * brings each.
	 * Sonst: red at df7ce04c, each goes live and its button does nothing.
	 */
	public function testAPageWaitsForPopupMakerToRunOnTheLiveSite(): void {
		$popup = self::popup( 'a', 'Sommeraktion', self::BEFORE );
		self::copy( 'a_copy' );
		remove_shortcode( 'popup_trigger' );
		$ways = self::ways( $popup );
		self::made( $ways + array( 'schlicht' => 'Neu.' ) );
		self::assertSame( 1, self::question() );
		$stays = array_map( static fn( string $name ): string => sprintf( self::NEEDS, $name, 'Popup Maker' ), array_keys( $ways ) );
		self::assertEqualsCanonicalizing( $stays, self::stays() );
		self::assertSame( self::LIVE, self::copy( 'yes' ) );
		self::assertSame( array( 'schlicht' ), self::live( array_keys( $ways + array( 'schlicht' => '' ) ) ) );
		self::assertEqualsCanonicalizing( $stays, self::stays() );
		add_shortcode( 'popup_trigger', '__return_empty_string' );
		self::assertSame( count( $ways ), self::question() );
		self::copy( 'yes' );
		self::assertSame( array_keys( $ways ), self::live( array_keys( $ways ) ) );
	}

	/**
	 * Prüft, the popup of a page that is switched off on the live site, or
	 * deleted there, once the question stands: the check before the write
	 * leaves the page, with the sentence that is true then, and the plain page
	 * goes live. So it does with a copy that does not name the popups of its
	 * pages.
	 */
	#[TestWith( array( 'off' ) )]
	#[TestWith( array( 'gone' ) )]
	#[TestWith( array( 'older' ) )]
	public function testAPopupThatIsGoneAfterTheQuestionHoldsItsPage( string $how ): void {
		$popup = self::popup( 'a', 'Sommeraktion', self::BEFORE );
		$plain = self::copy( 'page_a', 'schlicht' );
		$page  = self::copy( 'page_a', 'angebot' );
		self::copy( 'a_copy' );
		self::edited( array( $plain => 'Neu.', $page => self::opens( 'older' === $how ? self::popup( 'b', 'Frühling', self::SINCE ) : $popup ) ) );
		if ( 'older' === $how ) {
			( new \ReflectionMethod( PutLiveFormsTest::class, 'clicked_with' ) )->invoke( null, new PutLiveCopyFetcher( false ) );
		} else {
			self::assertSame( 2, self::question() );
			'gone' === $how ? wp_delete_post( $popup, true ) : self::fields( 'a', $popup, array( 'enabled' => '0' ) );
			self::copy( 'yes' );
		}
		self::assertSame( array( 'Neu.', 'Wie am Anfang.' ), array( self::copy( 'text_a', $plain ), self::copy( 'text_a', $page ) ) );
		self::assertSame( array( sprintf( 'off' === $how ? self::OFF : self::STAYS, 'Angebot' ) ), self::stays() );
	}

	/**
	 * Prüft, the widgets of the live site that open a new popup on the copy, by
	 * a block and by a text with a class: the report holds the area for it.
	 */
	#[TestWith( array( 'block' ) )]
	#[TestWith( array( 'text' ) )]
	public function testAWidgetAreaWaitsForThePopupItOpens( string $base ): void {
		update_option( 'widget_text', array( '_multiwidget' => 1 ) );
		update_option( 'widget_block', array( 2 => array( 'content' => 'Montag geschlossen' ), '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'block-2' ), 'array_version' => 3 ) );
		self::copy( 'a_copy' );
		$popup = self::popup( 'b', 'Frühling', self::SINCE );
		$one   = 'block' === $base ? array( 'content' => self::opens( $popup ) ) : array( 'title' => '', 'text' => '<a class="popmake-' . $popup . '">Ansehen</a>', 'filter' => true, 'visual' => true );
		self::b(
			array(
				array( 'op' => 'update_option', 'name' => 'widget_' . $base, 'value' => ( 'block' === $base ? array( 2 => array( 'content' => 'Montag geschlossen' ) ) : array() ) + array( 3 => $one, '_multiwidget' => 1 ) ),
				array( 'op' => 'update_option', 'name' => 'sidebars_widgets', 'value' => array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'block-2', $base . '-3' ), 'array_version' => 3 ) ),
			)
		);
		self::question();
		$entry = array_values( array_filter( ( new \ReflectionMethod( SyncPickupPairsTest::class, 'entries' ) )->invoke( null ), static fn( array $one ): bool => 'widget_area' === $one['kind'] && 'sidebar-1' === ( $one['staging']['ref'] ?? null ) ) )[0];
		self::assertSame( array( 'locked', 'popup' ), array( $entry['action'], $entry['form'] ?? null ), (string) wp_json_encode( $entry ) );
	}

	/**
	 * Prüft, a popup both sites have that somebody only opened since, on the
	 * copy or on the live site: what the plugin counts there is no change, so
	 * nothing is named; the same popup switched off on the copy is.
	 * Sonst: red at 2875c1e9, the card names a popup nobody changed.
	 */
	#[TestWith( array( 'a' ) )]
	#[TestWith( array( 'b' ) )]
	public function testAPopupThatWasOnlyOpenedIsNoChange( string $where ): void {
		$popup = self::popup( 'a', 'Sommeraktion', self::BEFORE );
		$other = self::popup( 'a', 'Ferien', self::BEFORE );
		self::fields( 'a', $popup, array( 'popup_open_count' => '3', 'popup_open_count_total' => '3' ) );
		self::copy( 'a_copy' );
		self::fields( $where, $popup, self::COUNTS );
		self::fields( $where, $other, self::COUNTS );
		self::assertSame( 0, self::question() );
		self::assertSame( array(), self::named(), 'Nobody changed one.' );
		self::fields( 'b', $popup, array( 'enabled' => '0' ) );
		self::assertSame( 0, self::question() );
		self::assertSame( array( 'Popup “Sommeraktion”' ), self::named(), 'Switched off is a change.' );
	}

	/** Prüft, a field of that name at a page is one of the page: changed on the copy it goes live. */
	public function testAFieldOfThatNameAtAPageGoesLive(): void {
		$page = self::copy( 'page_a', 'angebot' );
		update_post_meta( $page, 'popup_open_count', '3' );
		self::copy( 'a_copy' );
		self::fields( 'b', $page, array( 'popup_open_count' => '4' ) );
		self::assertSame( 1, self::question() );
		self::copy( 'yes' );
		wp_cache_flush();
		self::assertSame( '4', get_post_meta( $page, 'popup_open_count', true ) );
	}
}
