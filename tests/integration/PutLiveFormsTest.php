<?php
/**
 * «Put this state live» with pages that show a form of another plugin
 * (AB_MCP_Sync_Forms): on a real copy (PutLiveCopyTest) a person changes a
 * page and clicks once. The plugins themselves are not here: their forms are
 * stored as they store them, a post or a row of a table of their own.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Put_Live;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Start;
use AB_MCP_Transfer;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLiveTest.php';
require_once __DIR__ . '/PutLiveCopyTest.php';

final class PutLiveFormsTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	private const LIVE = 'Live. Your visitors see it now.';

	/** Why a page stays for a form it shows. */
	private const STAYS = '“%1$s” stays on the copy, because it shows a form the click does not take along. Create this form on the live site, in the same plugin, and make the changes to “%1$s” there by hand. The other changes are not affected.';

	/** Why the version of the live site stays where both sites changed a page. */
	private const BOTH = 'Both sites changed this since you made the copy, so the click keeps the version of the live site. If you still want your change from the copy, make it on the live site as well.';

	/** The type of post of a form, by its plugin. */
	private const TYPES = array( 'cf7' => 'wpcf7_contact_form', 'wpforms' => 'wpforms', 'forminator' => 'forminator_forms' );

	/** The tables of the plugins that have their own: the column of the time a form was made. */
	private const TABLES = array( 'nf3_forms' => 'created_at', 'fluentform_forms' => 'created_at', 'frm_forms' => 'created_at', 'gf_form' => 'date_created' );

	protected function setUp(): void {
		self::copy( 'leave_copy' );
		$this->media_set_up();
		AB_MCP_Transfer::load();
		require_once AB_MCP_DIR . 'includes/sync/class-sync-start.php';
		foreach ( self::TYPES as $type ) {
			register_post_type( $type, array( 'public' => false ) );
		}
	}

	protected function tearDown(): void {
		\AB_MCP_Sync_Proposal::$limit = null;
		AB_MCP_Sync_Start::$clock     = null;
		AB_MCP_Sync_Pickup::$clock    = null;
		AB_MCP_Sync_Pickup::cancel();
		self::copy( 'leave_copy' );
		array_map( 'unregister_post_type', self::TYPES );
		foreach ( array_keys( self::TABLES ) as $table ) {
			foreach ( array( 'a', 'b' ) as $site ) {
				$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS `' . AB_MCP_IT_Sites::prefix( $site ) . $table . '`' ); // phpcs:ignore WordPress.DB
			}
		}
		$this->media_tear_down();
	}

	/* ------------------------------------------------------------ helpers */

	/** A private helper of PutLiveCopyTest. */
	private static function copy( string $helper, ...$args ) {
		return ( new \ReflectionMethod( PutLiveCopyTest::class, $helper ) )->invoke( null, ...$args );
	}

	/** A form a plugin stores as a post, made at $made: its number. */
	private static function form( string $site, string $plugin, string $title, string $made, string $hash = '' ): int {
		global $wpdb;
		$to = AB_MCP_IT_Sites::prefix( $site );
		$wpdb->insert( $to . 'posts', array( 'post_type' => self::TYPES[ $plugin ], 'post_status' => 'publish', 'post_title' => $title, 'post_name' => sanitize_title( $title ), 'post_content' => $title, 'post_author' => 1, 'post_date' => $made, 'post_date_gmt' => $made, 'post_modified' => $made, 'post_modified_gmt' => $made, 'post_excerpt' => '', 'to_ping' => '', 'pinged' => '', 'post_content_filtered' => '' ) ); // phpcs:ignore WordPress.DB
		$id = (int) $wpdb->insert_id;
		'' === $hash || $wpdb->insert( $to . 'postmeta', array( 'post_id' => $id, 'meta_key' => '_hash', 'meta_value' => str_pad( $hash, 40, '0' ) ) ); // phpcs:ignore WordPress.DB
		return $id;
	}

	/** The table a plugin has for its forms, on the live site before the copy is made, with one form. */
	private static function table( string $table ): void {
		global $wpdb;
		$made = self::TABLES[ $table ];
		$wpdb->query( 'CREATE TABLE `' . AB_MCP_IT_Sites::prefix( 'a' ) . "$table` ( id int NOT NULL AUTO_INCREMENT, title varchar(150) NOT NULL, `$made` datetime NULL, status varchar(20) NULL, is_trash tinyint NOT NULL DEFAULT 0, PRIMARY KEY (id) )" ); // phpcs:ignore WordPress.DB
		self::row( 'a', $table, 'Kontakt', '2026-11-02 08:00:00' );
	}

	/** A form in it: its number. */
	private static function row( string $site, string $table, string $title, string $made ): int {
		$GLOBALS['wpdb']->insert( AB_MCP_IT_Sites::prefix( $site ) . $table, array( 'title' => $title, self::TABLES[ $table ] => $made ) ); // phpcs:ignore WordPress.DB
		return (int) $GLOBALS['wpdb']->insert_id;
	}

	/** How a page shows a form of these two plugins: as its shortcode or as its block. */
	private static function shown( string $plugin, int $id, string $title, string $hash, bool $block ): string {
		if ( 'cf7' === $plugin ) {
			$code = sprintf( '[contact-form-7 id="%s" title="%s"]', $hash, $title );
			return $block ? sprintf( "<!-- wp:contact-form-7/contact-form-selector {\"id\":%d,\"hash\":\"%s\",\"title\":\"%s\"} -->\n<div class=\"wp-block-contact-form-7-contact-form-selector\">%s</div>\n<!-- /wp:contact-form-7/contact-form-selector -->", $id, $hash, $title, $code ) : self::code( $code );
		}
		return $block ? sprintf( '<!-- wp:wpforms/form-selector {"formId":"%d"} /-->', $id ) : self::code( '[wpforms id="' . $id . '"]' );
	}

	/** A shortcode in its block. */
	private static function code( string $code ): string {
		return "<!-- wp:shortcode -->\n$code\n<!-- /wp:shortcode -->";
	}

	private static function para( string $text ): string {
		return "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->\n\n";
	}

	/** Pages of the copy changed there, as wp-admin saves them. */
	private static function edited( array $texts ): void {
		self::copy( 'edited', $texts );
	}

	/** Fetched and asked: how many changes the question says go live. */
	private static function question(): int {
		self::copy( 'fetched' );
		return (int) ( self::copy( 'asked' )['asks'] ?? 0 );
	}

	/** The sentences of the list «Stayed on the copy» that stand for a page. */
	private static function stays(): array {
		return array_keys( array_filter( self::copy( 'stayed' ), static fn( array $names ): bool => array() !== array_filter( $names, static fn( string $name ): bool => str_starts_with( $name, 'page “' ) ) ) );
	}

	/* -------------------------------------------------------------- cases */

	/**
	 * Prüft, a new form on the copy and a new page that shows it, by its
	 * shortcode and by its block, beside a plain change: the question counts
	 * the plain one alone, and after it the page is not on the live site and
	 * named with what to do.
	 * Sonst: red at a42cee3d, the page goes live and its visitors see no form.
	 */
	#[TestWith( array( 'cf7', false ) )]
	#[TestWith( array( 'cf7', true ) )]
	#[TestWith( array( 'wpforms', false ) )]
	#[TestWith( array( 'wpforms', true ) )]
	public function testANewPageWithANewFormStays( string $plugin, bool $block ): void {
		$plain = self::copy( 'page_a', 'schlicht' );
		self::copy( 'a_copy' );
		$id = self::form( 'b', $plugin, 'Anfrage', '2026-12-29 10:00:00', 'abc1234' );
		self::on_b( self::args( 'page', 'anfrage', self::para( 'Schreiben Sie uns.' ) . self::shown( $plugin, $id, 'Anfrage', 'abc1234', $block ) ) );
		self::edited( array( $plain => 'Neu.' ) );
		self::assertSame( 1, self::question(), 'The question counts the plain page alone.' );
		self::assertSame( array( sprintf( self::STAYS, 'anfrage' ) ), self::stays(), 'Said before «Yes» as well.' );
		self::copy( 'yes' );
		self::assertSame( 'Neu.', self::copy( 'text_a', $plain ) );
		self::assertArrayNotHasKey( 'anfrage', self::copy( 'public_a' ) );
		self::assertSame( array( sprintf( self::STAYS, 'anfrage' ) ), self::stays() );
	}

	/**
	 * Prüft, a page of both sites that gets a new form on the copy: the live
	 * site keeps its version, and the page is named by its title.
	 * Sonst: red at a42cee3d, it goes live without the form.
	 */
	#[TestWith( array( 'cf7' ) )]
	#[TestWith( array( 'wpforms' ) )]
	public function testAPageThatGotANewFormStays( string $plugin ): void {
		$page = self::copy( 'page_a', 'angebot' );
		self::copy( 'a_copy' );
		$id = self::form( 'b', $plugin, 'Anfrage', '2026-12-29 10:00:00', 'abc1234' );
		self::edited( array( $page => self::para( 'Neuer Text.' ) . self::shown( $plugin, $id, 'Anfrage', 'abc1234', false ) ) );
		self::assertSame( 0, self::question() );
		self::copy( 'yes' );
		self::assertSame( 'Wie am Anfang.', self::copy( 'text_a', $page ) );
		self::assertSame( array( sprintf( self::STAYS, 'Angebot' ) ), self::stays() );
		$row = array_column( AB_MCP_Transfer::view()['entrance']['pieces'], null, 'ref' )[ (string) $page ];
		self::assertSame( array( null, 'ab_mcp_sync_locked' ), array( $row['form'], $row['refused']['code'] ?? null ), '«Takeover» has no button for it.' );
	}

	/**
	 * Prüft, the shortcodes of five more plugins, whose forms are posts of
	 * their own type or rows of a table of their own: a page with a form from
	 * before the copy was made goes live; one with a new form stays, also
	 * where the live site has made another form of that number since; one
	 * whose form is in the trash of the live site stays.
	 * Sonst: red at a42cee3d, each of them goes live.
	 */
	#[TestWith( array( 'forminator_form', '' ) )]
	#[TestWith( array( 'ninja_form', 'nf3_forms' ) )]
	#[TestWith( array( 'fluentform', 'fluentform_forms' ) )]
	#[TestWith( array( 'formidable', 'frm_forms' ) )]
	#[TestWith( array( 'gravityform', 'gf_form' ) )]
	public function testTheFormsOfTheOtherPlugins( string $tag, string $table ): void {
		global $wpdb;
		$make = static fn( string $site, string $title, string $made ): int => '' === $table ? self::form( $site, 'forminator', $title, $made ) : self::row( $site, $table, $title, $made );
		'' === $table || self::table( $table );
		$old  = $make( 'a', 'Alt', '2026-11-02 08:00:00' );
		$gone = $make( 'a', 'Weg', '2026-11-02 08:00:00' );
		self::copy( 'a_copy' );
		$new   = $make( 'b', 'Anfrage', '2026-12-29 10:00:00' );
		$newer = $make( 'b', 'Umfrage', '2026-12-29 10:01:00' );
		self::assertSame( $new, $make( 'a', 'Newsletter', '2026-12-29 11:00:00' ), 'The case: that number is another form on the live site.' );
		$a = AB_MCP_IT_Sites::prefix( 'a' );
		$trash = array( '' => array( 'post_status' => 'trash' ), 'frm_forms' => array( 'status' => 'trash' ), 'gf_form' => array( 'is_trash' => 1 ) )[ $table ] ?? null;
		null === $trash ? $wpdb->delete( $a . $table, array( 'id' => $gone ) ) : $wpdb->update( $a . ( '' === $table ? 'posts' : $table ), $trash, array( '' === $table ? 'ID' : 'id' => $gone ) ); // phpcs:ignore WordPress.DB
		foreach ( array( 'alt' => $old, 'neu' => $new, 'nur-kopie' => $newer, 'weg' => $gone ) as $name => $id ) {
			self::on_b( self::args( 'page', $name, self::code( "[$tag id=\"$id\"]" ) ) );
		}
		self::on_b( self::args( 'page', 'ohne-nummer', self::code( "[$tag]" ) ) );
		self::assertSame( 1, self::question() );
		self::assertStringStartsWith( self::LIVE, self::copy( 'yes' ) );
		self::assertSame( array( 'alt' ), array_values( array_intersect( array_keys( self::copy( 'public_a' ) ), array( 'alt', 'neu', 'nur-kopie', 'weg', 'ohne-nummer' ) ) ) );
		self::assertEqualsCanonicalizing( array_map( static fn( string $name ): string => sprintf( self::STAYS, $name ), array( 'neu', 'nur-kopie', 'weg', 'ohne-nummer' ) ), self::stays() );
	}

	/** Prüft, a shortcode of a plugin whose table is on neither site: nobody can say which form it is, so the page stays. */
	public function testAFormWithoutItsTableHoldsItsPage(): void {
		self::copy( 'a_copy' );
		self::on_b( self::args( 'page', 'anfrage', self::code( '[gravityform id="3" title="false"]' ) ) );
		self::assertSame( 0, self::question() );
		self::copy( 'yes' );
		self::assertArrayNotHasKey( 'anfrage', self::copy( 'public_a' ) );
		self::assertSame( array( sprintf( self::STAYS, 'anfrage' ) ), self::stays() );
	}

	/**
	 * Prüft, a form deleted on the live site between the question and the
	 * first write, and right before the page is written: the page stays
	 * whole, with its reason, and the plain page goes live.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAFormThatGoesAfterTheQuestionHoldsItsPage( bool $late ): void {
		$id    = self::form( 'a', 'wpforms', 'Kontakt', '2026-11-02 08:00:00' );
		$page  = self::copy( 'page_a', 'angebot' );
		$plain = self::copy( 'page_a', 'schlicht' );
		self::copy( 'a_copy' );
		self::edited( array( $page => self::code( "[wpforms id=\"$id\"]" ), $plain => 'Neu.' ) );
		self::assertSame( 2, self::question() );
		$gone = static function () use ( $id ): void {
			$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->posts, array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB
		};
		$seen = 0;
		// The form is asked for once in the check before the first write, and once more before the page is written.
		$look = static function ( $query ) use ( $gone, &$seen ) {
			if ( str_contains( (string) $query, "post_type = 'wpforms'" ) && str_contains( (string) $query, 'post_date_gmt' ) && 2 === ++$seen ) {
				$gone();
			}
			return $query;
		};
		$late ? add_filter( 'query', $look ) : $gone();
		try {
			self::copy( 'yes' );
		} finally {
			remove_filter( 'query', $look );
		}
		self::assertSame( $late ? 2 : 0, min( 2, $seen ) );
		self::assertSame( array( 'Wie am Anfang.', 'Neu.' ), array( self::copy( 'text_a', $page ), self::copy( 'text_a', $plain ) ) );
		self::assertSame( array( sprintf( self::STAYS, 'Angebot' ) ), self::stays() );
	}

	/**
	 * Prüft, a new form of the copy whose call leads to another form on the
	 * live site: by its title, as Contact Form 7 looks for one last; by its
	 * number in the shortcode of its older versions; by the number of
	 * WPForms. The page stays.
	 * Sonst: red at a42cee3d, visitors see that other form.
	 */
	#[TestWith( array( 'title' ) )]
	#[TestWith( array( 'number' ) )]
	#[TestWith( array( 'wpforms' ) )]
	public function testAFormThatIsAnotherOneOnTheLiveSiteHoldsItsPage( string $by ): void {
		$plugin = 'wpforms' === $by ? 'wpforms' : 'cf7';
		self::form( 'a', $plugin, 'Kontakt', '2026-11-02 08:00:00', '1111111' );
		self::copy( 'a_copy' );
		$there = self::form( 'b', $plugin, 'title' === $by ? 'Kontakt' : 'Anfrage', '2026-12-29 10:00:00', 'abc1234' );
		$here  = self::form( 'a', $plugin, 'Newsletter', '2026-12-29 11:00:00', '2222222' );
		self::assertSame( $here, $there, 'The case: that number is another form on the live site.' );
		self::on_b( self::args( 'page', 'anfrage', self::code( array( 'title' => '[contact-form-7 id="abc1234" title="Kontakt"]', 'number' => "[contact-form-7 id=\"$there\" title=\"Anfrage\"]", 'wpforms' => "[wpforms id=\"$there\"]" )[ $by ] ) ) );
		self::assertSame( 0, self::question() );
		self::copy( 'yes' );
		self::assertArrayNotHasKey( 'anfrage', self::copy( 'public_a' ) );
		self::assertSame( array( sprintf( self::STAYS, 'anfrage' ) ), self::stays() );
	}

	/**
	 * Prüft, a form from before the copy was made, renamed and edited there:
	 * a new page that shows it, and one of both sites that shows it now, go
	 * live, for it is the same form on the live site.
	 */
	#[TestWith( array( 'cf7' ) )]
	#[TestWith( array( 'wpforms' ) )]
	public function testAPageWithAFormBothSitesHaveGoesLive( string $plugin ): void {
		global $wpdb;
		$id   = self::form( 'a', $plugin, 'Kontakt', '2026-11-02 08:00:00', '1111111' );
		$page = self::copy( 'page_a', 'angebot' );
		self::copy( 'a_copy' );
		$wpdb->update( AB_MCP_IT_Sites::prefix( 'b' ) . 'posts', array( 'post_title' => 'Umbenannt', 'post_name' => 'umbenannt', 'post_content' => 'Geändert', 'post_modified' => '2026-12-29 10:00:00', 'post_modified_gmt' => '2026-12-29 10:00:00' ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB
		$text = self::para( 'Schreiben Sie uns.' ) . self::shown( $plugin, $id, 'Umbenannt', '1111111', false );
		self::on_b( self::args( 'page', 'anfrage', $text ) );
		self::edited( array( $page => $text ) );
		self::assertSame( 2, self::question() );
		self::assertSame( self::LIVE, self::copy( 'yes' ) );
		self::assertSame( array( $text, $text ), array( self::copy( 'text_a', $page ), self::copy( 'public_a' )['anfrage'] ?? null ) );
		self::assertSame( array(), self::stays() );
	}

	/**
	 * Prüft, a text changed on a page whose call stands on the live site
	 * already, where its form is deleted: it goes live, for the page shows no
	 * form there today either.
	 */
	#[TestWith( array( 'cf7' ) )]
	#[TestWith( array( 'wpforms' ) )]
	public function testATextBesideACallTheLiveSiteHasAlreadyGoesLive( string $plugin ): void {
		$id   = self::form( 'a', $plugin, 'Kontakt', '2026-11-02 08:00:00', '1111111' );
		$call = self::shown( $plugin, $id, 'Kontakt', '1111111', false );
		$page = self::copy( 'page_a', 'kontakt', self::para( 'Alt.' ) . $call );
		self::copy( 'a_copy' );
		wp_delete_post( $id, true );
		self::edited( array( $page => self::para( 'Neu.' ) . $call ) );
		self::assertSame( 1, self::question() );
		self::assertSame( self::LIVE, self::copy( 'yes' ) );
		self::assertSame( self::para( 'Neu.' ) . $call, self::copy( 'text_a', $page ) );
	}

	/** Prüft, a shortcode written out as text, in a block of code as the editor stores it and masked with a second bracket: no form is called, so the page goes live. */
	public function testAShortcodeWrittenOutAsTextIsNoCall(): void {
		self::copy( 'a_copy' );
		$id = self::form( 'b', 'wpforms', 'Anfrage', '2026-12-29 10:00:00' );
		self::on_b( self::args( 'page', 'anleitung', "<!-- wp:code -->\n<pre class=\"wp-block-code\"><code>&#91;wpforms id=\"$id\"]</code></pre>\n<!-- /wp:code -->\n\n" . self::para( "So geht es: [[wpforms id=\"$id\"]]" ) ) );
		self::assertSame( 1, self::question() );
		self::assertSame( self::LIVE, self::copy( 'yes' ) );
		self::assertArrayHasKey( 'anleitung', self::copy( 'public_a' ) );
	}

	/**
	 * Prüft, what the sentence asks for: the person makes the form on the live
	 * site and changes the page there by hand. The next click leaves that page
	 * as it is and says that both sites changed it, not the advice once more.
	 */
	public function testThePageThePersonMadeByHandStandsAndTheAdviceIsNotSaidAgain(): void {
		$page = self::copy( 'page_a', 'angebot' );
		self::copy( 'a_copy' );
		$id = self::form( 'b', 'wpforms', 'Anfrage', '2026-12-29 10:00:00' );
		self::edited( array( $page => self::para( 'Neuer Text.' ) . self::code( "[wpforms id=\"$id\"]" ) ) );
		self::assertSame( 0, self::question() );
		self::copy( 'yes' );
		self::assertSame( array( sprintf( self::STAYS, 'Angebot' ) ), self::stays() );

		self::form( 'a', 'wpforms', 'Newsletter', '2026-12-29 11:00:00' );
		$mine = self::form( 'a', 'wpforms', 'Anfrage', '2026-12-29 11:01:00' );
		$text = self::para( 'Neuer Text.' ) . self::code( "[wpforms id=\"$mine\"]" );
		wp_update_post( wp_slash( array( 'ID' => $page, 'post_content' => $text ) ) );
		self::assertSame( 0, self::question() );
		self::copy( 'yes' );
		self::assertSame( $text, self::copy( 'text_a', $page ) );
		self::assertSame( array( self::BOTH ), self::stays() );
		$html = html_entity_decode( \AB_MCP_Transfer_View::html( \AB_MCP_Transfer::view() ), ENT_QUOTES );
		self::assertStringContainsString( self::BOTH, $html );
		self::assertStringNotContainsString( sprintf( self::STAYS, 'Angebot' ), $html, 'Not in its row either.' );
	}

	/**
	 * Prüft, a copy whose version does not name the forms of its pages: the
	 * page with a new form stays all the same, before anything of it is
	 * written, and the plain page goes live; one whose call the live site has
	 * already goes too.
	 */
	public function testAnOlderCopyDoesNotBringAPageWithoutItsForm(): void {
		$was   = self::form( 'a', 'wpforms', 'Kontakt', '2026-11-02 08:00:00' );
		$page  = self::copy( 'page_a', 'kontakt', self::para( 'Alt.' ) . self::code( "[wpforms id=\"$was\"]" ) );
		$plain = self::copy( 'page_a', 'schlicht' );
		self::copy( 'a_copy' );
		$id = self::form( 'b', 'wpforms', 'Anfrage', '2026-12-29 10:00:00' );
		self::on_b( self::args( 'page', 'anfrage', self::code( "[wpforms id=\"$id\"]" ) ) );
		self::edited( array( $plain => 'Neu.', $page => self::para( 'Neu.' ) . self::code( "[wpforms id=\"$was\"]" ) ) );

		$older = new PutLiveCopyFetcher( false );
		self::copy( 'fetched', $older );
		$step = static function ( string $do, string $state ) use ( $older ): void {
			$said = AB_MCP_Put_Live::step( $do, $state, true, $older );
			self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		};
		$step( '', '' );
		for ( $i = 0; $i < 120 && 'check' === ( self::copy( 'click' )['phase'] ?? null ); $i++ ) {
			$step( '', '' );
		}
		$step( 'go', (string) self::copy( 'click' )['print'] );
		for ( $i = 0; $i < 600 && 'take' === ( self::copy( 'click' )['phase'] ?? null ) && empty( self::copy( 'click' )['stop'] ); $i++ ) {
			$step( '', '' );
		}
		self::assertSame( array( 'Neu.', self::para( 'Neu.' ) . self::code( "[wpforms id=\"$was\"]" ) ), array( self::copy( 'text_a', $plain ), self::copy( 'text_a', $page ) ) );
		self::assertArrayNotHasKey( 'anfrage', self::copy( 'public_a' ) );
		self::assertSame( array( sprintf( self::STAYS, 'Anfrage' ) ), self::stays() );
	}
}
