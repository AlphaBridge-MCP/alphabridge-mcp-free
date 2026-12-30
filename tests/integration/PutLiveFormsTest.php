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
use AB_MCP_Sync_Engine;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Start;
use AB_MCP_Sync_Writers;
use AB_MCP_Transfer;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLiveTest.php';
require_once __DIR__ . '/PutLiveCopyTest.php';
require_once __DIR__ . '/support/wpforms-lite.php';

/** A writer of the forms, as another plugin registers one (AB_MCP_Sync_Writers): that of the posts, with the fields of a form of Contact Form 7. */
final class PutLiveFormsWriter extends \AB_MCP_Sync_Post_Writer {

	const TYPES = array( 'wpcf7_contact_form', 'wpforms' );

	const POST_RIGHT_META = array( '_form', '_mail', '_mail_2', '_messages', '_additional_settings', '_locale', '_hash' );
}

final class PutLiveFormsTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	private const LIVE = 'Live. Your visitors see it now.';

	/** Why a page stays for a form it shows. */
	private const STAYS = '“%1$s” stays on the copy, because it shows a form the click does not take along. Create this form on the live site, in the same plugin, and make the changes to “%1$s” there by hand. The other changes are not affected.';

	/** Why a page stays whose plugin does not run on the live site. */
	private const NEEDS = '“%1$s” stays on the copy, because it needs the plugin %2$s, which does not run on the live site. Turn it on there, or install it first, then click Put this state live again. The other changes are not affected.';

	/** Why the version of the live site stays where both sites changed a page. */
	private const BOTH = 'Both sites changed this since you made the copy, so the click keeps the version of the live site. If you still want your change from the copy, make it on the live site as well.';

	/** The type of post of a form, by its plugin. */
	private const TYPES = array( 'cf7' => 'wpcf7_contact_form', 'wpforms' => 'wpforms', 'forminator' => 'forminator_forms' );

	/** The tables of the plugins that have their own: the column of the time a form was made. */
	private const TABLES = array( 'nf3_forms' => 'created_at', 'fluentform_forms' => 'created_at', 'frm_forms' => 'created_at', 'gf_form' => 'date_created' );

	/** The shortcodes of the plugins with tables: they run here, as those with a type of post do by it. */
	private const CODES = array( 'ninja_form', 'fluentform', 'formidable', 'gravityform' );

	protected function setUp(): void {
		self::copy( 'leave_copy' );
		$this->media_set_up();
		AB_MCP_Transfer::load();
		require_once AB_MCP_DIR . 'includes/sync/class-sync-start.php';
		foreach ( self::TYPES as $type ) {
			register_post_type( $type, array( 'public' => false ) );
		}
		foreach ( self::CODES as $code ) {
			add_shortcode( $code, '__return_empty_string' );
		}
	}

	protected function tearDown(): void {
		\AB_MCP_Sync_Proposal::$limit = null;
		AB_MCP_Sync_Start::$clock     = null;
		AB_MCP_Sync_Pickup::$clock    = null;
		AB_MCP_Sync_Pickup::cancel();
		self::copy( 'leave_copy' );
		\AB_MCP_IT_WPForms::$pro = true;
		if ( null !== AB_MCP_Sync_Engine::writer( 'post', self::TYPES['cf7'] ) ) {
			AB_MCP_Sync_Writers::reset();
			AB_MCP_Sync_Engine::register_writers();
		}
		array_map( 'unregister_post_type', self::TYPES );
		array_map( 'remove_shortcode', self::CODES );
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

	/** The click to its end, with a copy of another version. */
	private static function clicked_with( PutLiveCopyFetcher $older ): void {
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

	/**
	 * Prüft, without AlphaBridge Pro, a form from before the copy was made whose
	 * plugin does not run on the live site: a new page that shows it stays, with
	 * the plugin by its name; the text of a page that shows it there already and
	 * a plain page go live, and of one both sites changed the list says that.
	 * Once the plugin runs there the next click brings the page. Turned off
	 * after the question, it holds its page all the same.
	 * Sonst: red at df7ce04c, visitors read the shortcode as text.
	 */
	#[TestWith( array( 'cf7', 'Contact Form 7' ) )]
	#[TestWith( array( 'wpforms', 'WPForms' ) )]
	#[TestWith( array( 'ninja_form', 'Ninja Forms' ) )]
	public function testAPageWaitsForThePluginOfItsForm( string $plugin, string $name ): void {
		$ninja = 'ninja_form' === $plugin;
		$ninja && self::table( 'nf3_forms' );
		$id    = $ninja ? self::row( 'a', 'nf3_forms', 'Kontakt', '2026-11-02 08:00:00' ) : self::form( 'a', $plugin, 'Kontakt', '2026-11-02 08:00:00', '1111111' );
		$call  = $ninja ? self::code( "[ninja_form id=\"$id\"]" ) : self::shown( $plugin, $id, 'Kontakt', '1111111', false );
		$page  = self::copy( 'page_a', 'kontakt', self::para( 'Alt.' ) . $call );
		$both  = self::copy( 'page_a', 'angebot' );
		self::copy( 'a_copy' );
		$runs = static function ( bool $on ) use ( $ninja, $plugin ): void {
			if ( $ninja ) {
				$on ? add_shortcode( 'ninja_form', '__return_empty_string' ) : remove_shortcode( 'ninja_form' );
			} else {
				$on ? register_post_type( self::TYPES[ $plugin ], array( 'public' => false ) ) : unregister_post_type( self::TYPES[ $plugin ] );
			}
		};
		$runs( false );
		self::on_b( self::args( 'page', 'anfrage', $call ) );
		self::on_b( self::args( 'page', 'schlicht', 'Neu.' ) );
		self::edited( array( $page => self::para( 'Neu.' ) . $call, $both => $call ) );
		wp_update_post( wp_slash( array( 'ID' => $both, 'post_content' => 'Hier geändert.' ) ) );
		$stays = array( sprintf( self::NEEDS, 'anfrage', $name ), self::BOTH );
		self::assertSame( 2, self::question() );
		self::assertEqualsCanonicalizing( $stays, self::stays(), 'Said before «Yes» as well.' );
		self::assertSame( self::LIVE, self::copy( 'yes' ) );
		self::assertSame( array( self::para( 'Neu.' ) . $call, 'Hier geändert.', 'Neu.', null ), array( self::copy( 'text_a', $page ), self::copy( 'text_a', $both ), self::copy( 'public_a' )['schlicht'] ?? null, self::copy( 'public_a' )['anfrage'] ?? null ) );
		self::assertEqualsCanonicalizing( $stays, self::stays() );

		$runs( true );
		self::on_b( self::args( 'page', 'zweite', 'Neu.' ) );
		self::assertGreaterThanOrEqual( 2, self::question() );
		$runs( false );
		self::copy( 'yes' );
		self::assertSame( array( 'zweite' ), array_values( array_intersect( array( 'anfrage', 'zweite' ), array_keys( self::copy( 'public_a' ) ) ) ) );
		self::assertContains( $stays[0], array_map( static fn( string $said ): string => str_replace( 'Anfrage', 'anfrage', $said ), self::stays() ) );

		$runs( true );
		self::question();
		self::copy( 'yes' );
		self::assertSame( $call, self::copy( 'public_a' )['anfrage'] ?? null );
	}

	/**
	 * Prüft, what holds a page of several calls: a plugin that does not run here
	 * before any other reason, then a form, then the form the next click brings;
	 * the plugin a click turns on holds nothing and is named; [contact-form]
	 * without a number is no call of Contact Form 7, whose name it never gets.
	 */
	public function testAPluginThatDoesNotRunHereStandsBeforeAnyOtherReason(): void {
		unregister_post_type( self::TYPES['cf7'] );
		$line   = static fn( ...$call ): string => \AB_MCP_Sync_Canon::encode( $call );
		$judged = static fn( array $there, array $on = array(), array $soon = array() ): array => \AB_MCP_Sync_Forms::judged( $there, array(), array(), array(), $on, $soon );
		$cf7    = $line( 'contact-form-7', '1111111', 'Kontakt', 12, 1700000000 );
		$ninja  = $line( 'ninja-forms', '5', '', 5, 1700000000 );
		$on     = array( 'contact-form-7' => 'plugin|contact-form-7' );
		$soon   = array( 12 => str_pad( '1111111', 40, '0' ) );
		self::assertSame( array( 'contact-form-7', true, true, 'next', true ), array_column( array( $judged( array( $ninja, $cf7 ) ), $judged( array( $ninja, $cf7 ), $on, $soon ), $judged( array( $cf7 ), $on ), $judged( array( $cf7 ), $on, $soon ), $judged( array( $line( 'contact-form-7', '~0', '', 0, 0 ) ) ) ), 'why' ) );
		self::assertSame( $on, $judged( array( $cf7 ), $on )['plugins'] );
		self::assertArrayNotHasKey( 'plugins', $judged( array( $ninja ), $on ) );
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
	 * as it is and says that both sites changed it, not the advice once more,
	 * also where the forms of WPForms are read as objects of their own.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testThePageThePersonMadeByHandStandsAndTheAdviceIsNotSaidAgain( bool $lite ): void {
		$page = self::copy( 'page_a', 'angebot' );
		$lite ? self::a_copy_with_wpforms() : self::copy( 'a_copy' );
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

		self::clicked_with( new PutLiveCopyFetcher( false ) );
		self::assertSame( array( 'Neu.', self::para( 'Neu.' ) . self::code( "[wpforms id=\"$was\"]" ) ), array( self::copy( 'text_a', $plain ), self::copy( 'text_a', $page ) ) );
		self::assertArrayNotHasKey( 'anfrage', self::copy( 'public_a' ) );
		self::assertSame( array( sprintf( self::STAYS, 'Anfrage' ) ), self::stays() );
	}

	/* ------------------------------------ a form of Contact Form 7 itself */

	/** What the list says of a change AlphaBridge Pro takes along. */
	private const PRO = 'AlphaBridge Pro takes these live with the same click. Without Pro, make these changes directly on the live site.';

	/** What Contact Form 7 6.2.7 stores of the form its button «Add New» makes, with these mails. */
	private static function fields( string $hash, string $mail, string $subject = '[_site_title] "[your-subject]"', string $form = "<label> Ihr Name\n    [text* your-name autocomplete:name] </label>\n\n<label> Ihre E-Mail\n    [email* your-email autocomplete:email] </label>\n\n[submit \"Senden\"]" ): array {
		$one = array( 'subject' => $subject, 'sender' => "[_site_title] <wordpress$mail>", 'body' => "From: [your-name] <[your-email]>\n\n[your-message]", 'recipient' => "praxis$mail", 'additional_headers' => 'Reply-To: [your-email]', 'attachments' => '', 'use_html' => 0, 'exclude_blank' => 0 );
		return array(
			'_form'                => $form,
			'_mail'                => $one,
			'_mail_2'              => array( 'active' => false, 'recipient' => '[your-email]', 'additional_headers' => 'Reply-To: [_site_admin_email]' ) + $one,
			'_messages'            => array( 'mail_sent_ok' => 'Danke.', 'spam' => 'There was an error trying to send your message.' ),
			'_additional_settings' => '',
			'_locale'              => 'de_DE',
			'_hash'                => str_pad( $hash, 64, '0' ),
		);
	}

	/** A form as it stores one: its number. */
	private static function cf7( string $site, string $title, string $made, array $fields ): int {
		global $wpdb;
		$id = self::form( $site, 'cf7', $title, $made );
		self::filled( $site, $id, $fields );
		return $id;
	}

	/** The fields of a form as it saves them: beside them the text of all of them, and what its check notes. */
	private static function filled( string $site, int $id, array $fields ): void {
		global $wpdb;
		$to = AB_MCP_IT_Sites::prefix( $site );
		$wpdb->delete( $to . 'postmeta', array( 'post_id' => $id ) ); // phpcs:ignore WordPress.DB
		$text = array();
		foreach ( $fields + array( '_config_validation' => array( $site => 1 ) ) as $key => $value ) {
			$wpdb->insert( $to . 'postmeta', array( 'post_id' => $id, 'meta_key' => $key, 'meta_value' => maybe_serialize( $value ) ) ); // phpcs:ignore WordPress.DB
			$text[] = implode( "\n", array_filter( (array) $value, 'is_scalar' ) );
		}
		$wpdb->update( $to . 'posts', array( 'post_content' => implode( "\n", $text ), 'post_modified' => 'b' === $site ? '2026-12-29 10:00:00' : '2026-11-02 08:00:00', 'post_modified_gmt' => 'b' === $site ? '2026-12-29 10:00:00' : '2026-11-02 08:00:00' ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB
		wp_cache_flush();
	}

	/** The fields of a form of the live site now. */
	private static function of_a( int $id ): array {
		wp_cache_flush();
		$out = array_map( static fn( array $values ) => maybe_unserialize( $values[0] ), get_post_meta( $id ) );
		ksort( $out );
		return $out;
	}

	/** What the newest fetching says of an object of the copy: its entry; null for none. */
	private static function entry_of( int $id ): ?array {
		foreach ( ( new \ReflectionMethod( SyncPickupPairsTest::class, 'entries' ) )->invoke( null ) as $entry ) {
			if ( 'post' === $entry['kind'] && (string) $id === ( $entry['staging']['ref'] ?? $entry['live']['ref'] ?? null ) ) {
				return $entry;
			}
		}
		return null;
	}

	/** The forms of the live site whose hash begins so. */
	private static function with_hash( string $hash ): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_hash' AND meta_value LIKE %s", $wpdb->esc_like( $hash ) . '%' ) ) ); // phpcs:ignore WordPress.DB
	}

	/** The list «Stayed on the copy» by its sentences, without the plugin that makes the copy of these cases one. */
	private static function said(): array {
		return array_filter( array_map( static fn( array $names ): array => array_values( array_diff( $names, array( 'must-use plugin “ab-it-copy.php”' ) ) ), self::copy( 'stayed' ) ) );
	}

	/** Another plugin writes the forms from here on. */
	private static function written(): void {
		self::assertTrue( AB_MCP_Sync_Writers::register( 'post', PutLiveFormsWriter::TYPES, PutLiveFormsWriter::class ) );
	}

	/**
	 * Prüft, a form nobody changed, on a copy as it is and on one whose plugin
	 * rewrote the mail addresses of the live site to its own domain, also in
	 * the sender and the recipient of the form: the two are the same form,
	 * nothing names it, and the page that shows it goes live with its new text.
	 * Sonst: red at c88782db, no pair says so.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAContactFormNobodyChangedIsNoChange( bool $mails ): void {
		$id   = self::cf7( 'a', 'Kontakt', '2026-11-02 08:00:00', self::fields( '1111111', '@127.0.0.1' ) );
		$call = self::shown( 'cf7', $id, 'Kontakt', '1111111', true );
		$page = self::copy( 'page_a', 'kontakt', self::para( 'Alt.' ) . $call );
		$was  = self::of_a( $id );
		self::copy( $mails ? 'a_copy_with_its_own_mails' : 'a_copy' );
		if ( $mails ) {
			self::assertStringContainsString( '@kopie.example', (string) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT meta_value FROM `' . AB_MCP_IT_Sites::prefix( 'b' ) . "postmeta` WHERE post_id = %d AND meta_key = '_mail'", $id ) ), 'The case.' ); // phpcs:ignore WordPress.DB
		}
		self::edited( array( $page => self::para( 'Neu.' ) . $call ) );
		self::assertSame( 1, self::question() );
		self::assertSame( array( 'equal', 'active' ), array( self::entry_of( $id )['result'] ?? null, self::entry_of( $id )['pair']['state'] ?? null ) );
		self::assertSame( array(), self::said() );
		self::assertSame( self::LIVE, self::copy( 'yes' ) );
		self::assertSame( array( self::para( 'Neu.' ) . $call, $was, array() ), array( self::copy( 'text_a', $page ), self::of_a( $id ), self::said() ) );
	}

	/**
	 * Prüft, a form changed on the copy (a field and the subject), without a
	 * writer of its type: the question promises nothing of it, the list names
	 * it as a form, by its title, and it stays as it is on the live site; a
	 * page changed as well that shows it goes live.
	 * Sonst: red at c88782db, nothing names it.
	 */
	public function testAContactFormChangedOnTheCopyIsNamed(): void {
		$id   = self::cf7( 'a', 'Kontakt', '2026-11-02 08:00:00', self::fields( '1111111', '@example.com' ) );
		$call = self::shown( 'cf7', $id, 'Kontakt', '1111111', false );
		$page = self::copy( 'page_a', 'kontakt', self::para( 'Alt.' ) . $call );
		$was  = self::of_a( $id );
		self::copy( 'a_copy' );
		self::filled( 'b', $id, self::fields( '1111111', '@example.com', 'Neuer Betreff', '[tel your-phone] [submit "Senden"]' ) );
		self::assertSame( 0, self::question() );
		self::assertSame( array( self::PRO => array( 'form “Kontakt”' ) ), self::said() );
		self::edited( array( $page => self::para( 'Neu.' ) . $call ) );
		self::assertSame( 1, self::question() );
		self::copy( 'yes' );
		self::assertSame( array( self::para( 'Neu.' ) . $call, $was ), array( self::copy( 'text_a', $page ), self::of_a( $id ) ) );
		self::assertSame( array( self::PRO => array( 'form “Kontakt”' ) ), self::said() );
	}

	/** Prüft, a form deleted on the copy, which still has another one: it stays on the live site and the list names it, with what it says of whatever is removed there. Sonst: red at c88782db, nothing names it. */
	public function testAContactFormDeletedOnTheCopyStaysAndIsNamed(): void {
		$id = self::cf7( 'a', 'Kontakt', '2026-11-02 08:00:00', self::fields( '1111111', '@example.com' ) );
		self::cf7( 'a', 'Newsletter', '2026-11-02 08:00:00', self::fields( '2222222', '@example.com' ) );
		self::copy( 'a_copy' );
		foreach ( array( 'posts' => 'ID', 'postmeta' => 'post_id' ) as $table => $column ) {
			$GLOBALS['wpdb']->delete( AB_MCP_IT_Sites::prefix( 'b' ) . $table, array( $column => $id ) ); // phpcs:ignore WordPress.DB
		}
		self::assertSame( 0, self::question() );
		$said = self::said();
		self::assertSame( array( array( 'form “Kontakt”' ) ), array_values( $said ) );
		self::assertStringContainsString( 'emoved', (string) key( $said ) );
		self::assertSame( 'publish', get_post_status( $id ) );
	}

	/**
	 * Prüft, a form deleted on the copy whose page there still has its block, or
	 * its shortcode, and got another text: the live site shows the form at the
	 * same place already, so the page goes live with its text, and the form stays.
	 * Sonst: red at b6245d47 for the block, whose number the page waits for.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAPageGoesLiveWithTheCallOfAFormDeletedOnTheCopy( bool $block ): void {
		$id   = self::cf7( 'a', 'Kontakt', '2026-11-02 08:00:00', self::fields( '1111111', '@example.com' ) );
		$call = self::shown( 'cf7', $id, 'Kontakt', '1111111', $block );
		$page = self::copy( 'page_a', 'kontakt', self::para( 'Alt.' ) . $call );
		self::cf7( 'a', 'Newsletter', '2026-11-02 08:00:00', self::fields( '2222222', '@example.com' ) );
		self::copy( 'a_copy' );
		foreach ( array( 'posts' => 'ID', 'postmeta' => 'post_id' ) as $table => $column ) {
			$GLOBALS['wpdb']->delete( AB_MCP_IT_Sites::prefix( 'b' ) . $table, array( $column => $id ) ); // phpcs:ignore WordPress.DB
		}
		self::edited( array( $page => self::para( 'Neu.' ) . $call ) );
		self::assertSame( 1, self::question(), wp_json_encode( self::said(), JSON_UNESCAPED_UNICODE ) );
		self::copy( 'yes' );
		self::assertSame( array( self::para( 'Neu.' ) . $call, 'publish' ), array( self::copy( 'text_a', $page ), get_post_status( $id ) ) );
	}

	/**
	 * Prüft, what a report frees of the numbers an object names: that of a form
	 * of Contact Form 7 alone, and that of its block where the form is gone. A
	 * form of another plugin can have the number of any post.
	 */
	public function testOnlyAFormOfContactForm7FreesTheNumberOfAPost(): void {
		$line = static fn( array $call ): string => \AB_MCP_Sync_Canon::encode( $call );
		$ninja = $line( array( 'ninja-forms', '5', '', 5, 1700000000 ) );
		$gone  = $line( array( 'contact-form-7', '1111111', 'Kontakt', 12, 0 ) );
		self::assertSame( array( 'held' => array(), 'free' => array( 12 ) ), \AB_MCP_Sync_Forms::judged( array( $ninja, $gone ), array( $ninja, $line( array( 'contact-form-7', '1111111', 'Kontakt', 12, 1700000000 ) ) ), array(), array() ) );
	}

	/** Prüft, the lines of the additional settings that keep a form from sending messages, as Contact Form 7 reads them: the first of a name, with these values. */
	#[TestWith( array( 'demo_mode: on', true ) )]
	#[TestWith( array( "acceptance_as_validation: on\r\nskip_mail\t: true\r\n", true ) )]
	#[TestWith( array( 'skip_mail: 1', true ) )]
	#[TestWith( array( '', false ) )]
	#[TestWith( array( 'demo_mode: off', false ) )]
	#[TestWith( array( "demo_mode: off\ndemo_mode: on", false ) )]
	#[TestWith( array( '# demo_mode: on', false ) )]
	#[TestWith( array( 'do_not_store: on', false ) )]
	public function testTheSettingsThatKeepAFormFromSending( string $settings, bool $silent ): void {
		self::assertSame( $silent, \AB_MCP_Sync_Forms::silent( $settings ) );
	}

	/**
	 * Prüft, a form set to send no messages in a package whose line does not
	 * say so, as that of an assistant: refused right before each write, with the
	 * sentence of the list; not where the form here sends none either, nor one
	 * that sends them.
	 */
	public function testAFormThatSendsNoMessagesIsRefusedBeforeTheWrite(): void {
		$here  = self::cf7( 'a', 'Kontakt', '2026-11-02 08:00:00', self::fields( '1111111', '@example.com' ) );
		$quiet = self::cf7( 'a', 'Probe', '2026-11-02 08:00:00', array( '_additional_settings' => 'demo_mode: on' ) + self::fields( '2222222', '@example.com' ) );
		$line  = static fn( string $settings ): array => array( 'identity' => array( 'post_type' => 'wpcf7_contact_form' ), 'content' => array( 'row' => array( 'post_title' => 'Kontakt' ), 'meta' => array( array( '_additional_settings', $settings ) ) ) );
		$said  = static function ( string $settings, ?int $id ) use ( $line ): ?string {
			$out = \AB_MCP_Sync_Forms::refusal( $line( $settings ), 'post', $id, array() );
			return null === $out ? null : $out->get_error_data()['facts']['silent'];
		};
		self::assertSame( array( 'Kontakt', 'Kontakt', null, null ), array( $said( 'skip_mail: on', null ), $said( 'skip_mail: on', $here ), $said( 'skip_mail: on', $quiet ), $said( '', $here ) ) );
	}

	/** Prüft, the hash in the identity of a form: one Contact Form 7 finds a form by, and none of another shape. */
	#[TestWith( array( '1111111', true ) )]
	#[TestWith( array( '', false ) )]
	#[TestWith( array( 'kein-hash', false ) )]
	public function testOnlyAHashNamesAForm( string $hash, bool $names ): void {
		$fields          = self::fields( '1111111', '@example.com' );
		$fields['_hash'] = $hash;
		$id              = self::cf7( 'a', 'Kontakt', '2026-11-02 08:00:00', $fields );
		$read            = \AB_MCP_Sync_Db_Kinds::for_pair( 'post' )->canonical( array( 'kind' => 'post', 'ref' => (string) $id, 'source' => \AB_MCP_Sync_Inventory::source( array( home_url() ), 60 ) ) );
		self::assertSame( $names ? $hash : '', $read['identity']['theme'] );
	}

	/**
	 * Prüft, a new form on a new page, once this site has a writer for the type:
	 * the form is made first, with all it is made of; the page then names it, by
	 * its shortcode as it is, in its block by its number here as well. What this
	 * site made since stays, also under the number the form has on the copy.
	 * Sonst: red at c88782db, the page stays.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testANewContactFormGoesBeforeThePageThatShowsIt( bool $block ): void {
		$plain = self::copy( 'page_a', 'schlicht' );
		self::copy( 'a_copy' );
		self::written();
		$mine = array( self::cf7( 'a', 'Newsletter', '2026-12-29 11:00:00', self::fields( '2222222', '@example.com' ) ), self::cf7( 'a', 'Umfrage', '2026-12-29 11:00:00', self::fields( '3333333', '@example.com' ) ) );
		$was  = array_map( array( self::class, 'of_a' ), $mine );
		$id   = self::cf7( 'b', 'Anfrage', '2026-12-29 10:00:00', self::fields( 'abc1234', '@example.org' ) );
		$text = self::para( 'Schreiben Sie uns.' ) . self::shown( 'cf7', $id, 'Anfrage', 'abc1234', $block );
		self::on_b( self::args( 'page', 'ihre-anfrage', $text ) );
		self::edited( array( $plain => 'Neu.' ) );
		self::question();
		self::copy( 'yes' );
		$here = self::with_hash( 'abc1234' );
		self::assertCount( 1, $here, wp_json_encode( self::said(), JSON_UNESCAPED_UNICODE ) );
		$now = self::of_a( $here[0] );
		unset( $now['_config_validation'] );
		$as  = self::fields( 'abc1234', '@example.org' );
		ksort( $as );
		self::assertSame( array( 'Anfrage', $as ), array( get_post( $here[0] )->post_title, $now ) );
		self::assertNotContains( $here[0], array( $id, ...$mine ) );
		self::assertSame( $was, array_map( array( self::class, 'of_a' ), $mine ), 'What the live site made stays as it is.' );
		self::assertSame( str_replace( '"id":' . $id . ',', '"id":' . $here[0] . ',', $text ), self::copy( 'public_a' )['ihre-anfrage'] ?? null );
		self::assertSame( array(), self::said() );
		self::question();
		self::assertNotSame( 'confirm', self::copy( 'click' )['phase'], 'Nothing is left for another click.' );
	}

	/**
	 * Prüft, a form both sites made since, of the same title and address: they
	 * are two, for each has its own hash, so that of the copy is a new one and
	 * never a pair with the other.
	 * Sonst: red without the hash in its identity, the two are one to pair.
	 */
	public function testAContactFormOfTheSameNameIsAnotherOne(): void {
		self::copy( 'a_copy' );
		self::cf7( 'a', 'Newsletter', '2026-12-29 11:00:00', self::fields( '2222222', '@example.com' ) );
		self::cf7( 'a', 'Anfrage', '2026-12-29 11:00:00', self::fields( '3333333', '@example.com' ) );
		$id = self::cf7( 'b', 'Anfrage', '2026-12-29 10:00:00', self::fields( 'abc1234', '@example.org' ) );
		self::assertSame( 0, self::question() );
		self::assertSame( array( 'only_staging', 'create', null ), array( self::entry_of( $id )['result'] ?? null, self::entry_of( $id )['action'] ?? null, self::entry_of( $id )['live'] ?? null ) );
	}

	/**
	 * Prüft, a new form with a field of a service beside Contact Form 7, whose
	 * list each site has for itself, on a new page: both stay, also where this
	 * site has a writer for the type, and the page names what it waits for. One
	 * both sites have with such a field, and nobody changed, is not named, and a
	 * page that shows it goes live.
	 */
	public function testAContactFormWithAFieldOfAServiceStaysWithItsPage(): void {
		$old = self::cf7( 'a', 'Kontakt', '2026-11-02 08:00:00', self::fields( '1111111', '@example.com' ) + array( '_sendinblue' => array( 'enable_contact_list' => true, 'contact_lists' => array( 7 ) ) ) );
		self::copy( 'a_copy' );
		self::written();
		$id = self::cf7( 'b', 'Anfrage', '2026-12-29 10:00:00', self::fields( 'abc1234', '@example.com' ) + array( '_sendinblue' => array( 'enable_contact_list' => true, 'contact_lists' => array( 7 ) ) ) );
		self::on_b( self::args( 'page', 'ihre-anfrage', self::shown( 'cf7', $id, 'Anfrage', 'abc1234', true ) ) );
		self::on_b( self::args( 'page', 'kontakt', self::shown( 'cf7', $old, 'Kontakt', '1111111', true ) ) );
		self::assertSame( 1, self::question() );
		self::copy( 'yes' );
		self::assertSame( array( array(), true, false ), array( self::with_hash( 'abc1234' ), isset( self::copy( 'public_a' )['kontakt'] ), isset( self::copy( 'public_a' )['ihre-anfrage'] ) ) );
		$said = self::said();
		self::assertEqualsCanonicalizing( array( 'form “anfrage”', 'page “ihre-anfrage”' ), array_merge( ...array_values( $said ) ), wp_json_encode( $said, JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Prüft, a copy whose version names no form of its pages, as a package of
	 * an assistant: a new page with a form both sites had before goes live, by
	 * its shortcode and by its block, for exactly one form here has that hash;
	 * one whose hash two forms here have stays.
	 * Sonst: red at c88782db, both stay.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAPackageThatNamesNoFormBringsAPageWithOneTheLiveSiteHas( bool $block ): void {
		$id = self::cf7( 'a', 'Kontakt', '2026-11-02 08:00:00', self::fields( '1111111', '@example.com' ) );
		$of = self::cf7( 'a', 'Doppelt', '2026-11-02 08:00:00', self::fields( '4444444', '@example.com' ) );
		self::cf7( 'a', 'Doppelt', '2026-11-02 08:00:00', self::fields( '4444444', '@example.com' ) );
		self::copy( 'a_copy' );
		$text = self::shown( 'cf7', $id, 'Kontakt', '1111111', $block );
		self::on_b( self::args( 'page', 'schreiben', $text ) );
		self::on_b( self::args( 'page', 'zweimal', self::shown( 'cf7', $of, 'Doppelt', '4444444', $block ) ) );
		self::clicked_with( new PutLiveCopyFetcher( false ) );
		self::assertSame( array( $text, null ), array( self::copy( 'public_a' )['schreiben'] ?? null, self::copy( 'public_a' )['zweimal'] ?? null ) );
		self::assertSame( array( sprintf( self::STAYS, 'Zweimal' ) ), self::stays() );
	}

	/**
	 * Prüft, the package an assistant made with wp_site_export: its lines name
	 * no call, but refer to the form a hash or a block leads to. In the report
	 * a new page waits for no form that exactly one form here is, though the
	 * two have no pair; for one that is new too it waits, as nothing here writes
	 * its type. A live site of an older version is sent what it was sent before:
	 * a form is of no type it knows, and the page refers to none.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAPackageOfAnAssistantRefersToTheFormOfAPage( bool $block ): void {
		$form  = self::cf7( 'a', 'Kontakt', '2026-11-02 08:00:00', self::fields( '1111111', '@example.com' ) );
		$page  = self::copy( 'page_a', 'schreiben', self::shown( 'cf7', $form, 'Kontakt', '1111111', $block ) );
		$read  = static function () use ( $form, $page ): array {
			$source = \AB_MCP_Sync_Inventory::source( array( home_url() ), 60 );
			return array_map( static fn( int $id ): array => \AB_MCP_Sync_Export::line( \AB_MCP_Sync_Inventory::entry( \AB_MCP_Sync_Db_Kinds::for_pair( 'post' )->canonical( array( 'kind' => 'post', 'ref' => (string) $id, 'source' => $source ) ) ) ), array( $form, $page ) );
		};
		$names = static fn( array $line ): array => array( isset( $line['forms'] ), array_column( array_filter( $line['refs'], static fn( array $ref ): bool => str_contains( $ref['at'], 'contact-form-7' ) ), 'id' ) );
		$lines = \AB_MCP_Sync_Forms::for_order( null, $read );
		self::assertSame( array( array(), array( false, array( $form ) ) ), array( $lines[0]['locks'], $names( $lines[1] ) ) );
		$older = \AB_MCP_Sync_Forms::for_order( false, $read );
		self::assertSame( array( true, '', array( false, array() ) ), array( in_array( 'post_type:*', array_column( $older[0]['locks'], 'key' ), true ), $older[0]['identity']['theme'], $names( $older[1] ) ) );
		$of = static function ( array $here ) use ( $lines ): array {
			$report = \AB_MCP_Sync_Decision::report( $lines, $here, array(), '__return_true', array(), array(), null, null, null, array(), null, array( 'AB_MCP_Sync_Forms', 'judged' ) );
			return array_column( $report['entries'], 'action', 'subtype' );
		};
		self::assertEqualsCanonicalizing( array( 'wpcf7_contact_form' => 'pair', 'page' => 'create' ), $of( array( $lines[0] ) ) );
		self::assertEqualsCanonicalizing( array( 'wpcf7_contact_form' => 'create', 'page' => 'waits' ), $of( array() ) );
	}

	/* ------------------------------------------- a form of WPForms itself */

	/** Its form as WPForms Lite 2.0.6 stores one its builder saved: the JSON of its content, changed by $edit. */
	private static function json( int $id, ?callable $edit = null ): string {
		$form = array(
			'fields'    => array(
				1 => array( 'id' => '1', 'type' => 'name', 'label' => 'Name', 'format' => 'simple', 'required' => '1', 'size' => 'medium' ),
				2 => array( 'id' => '2', 'type' => 'email', 'label' => 'E-Mail', 'required' => '1', 'size' => 'medium' ),
				4 => array( 'id' => '4', 'type' => 'select', 'label' => 'Abteilung', 'choices' => array( 1 => array( 'label' => 'Labor', 'value' => '' ), 2 => array( 'label' => 'Praxis', 'value' => '' ) ) ),
			),
			'id'        => (string) $id,
			'field_id'  => 5,
			'settings'  => array(
				'form_title'          => 'Kontakt',
				'form_desc'           => '',
				'submit_text'         => 'Senden',
				'antispam_v3'         => '1',
				'notification_enable' => '1',
				'notifications'       => array( 1 => array( 'email' => 'praxis@127.0.0.1', 'subject' => 'Neue Anfrage', 'sender_address' => '{admin_email}', 'replyto' => '{field_id="2"}', 'message' => '{all_fields}' ) ),
				'confirmations'       => array( 1 => array( 'type' => 'message', 'message' => '<p style="text-align: center;">Danke. <a href="' . AB_MCP_IT_Sites::url( 'a' ) . '/datenschutz/" target="_blank" rel="noopener">Datenschutz</a></p>', 'message_scroll' => '1', 'page' => '7' ) ),
			),
			'providers' => array( 'constant-contact-v3' => array(), 'drip' => array( '__lock__' => '1' ) ),
			'payments'  => array( 'stripe' => array( 'payment_description' => '', 'recurring' => array( array( 'name' => 'Plan', 'period' => 'yearly' ) ) ) ),
			'meta'      => array( 'template' => 'simple-contact-form-template' ),
		);
		return (string) wp_json_encode( null === $edit ? $form : $edit( $form ) );
	}

	/** Such a form, new or saved again: its number. */
	private static function wpf( string $site, string $title, string $made, ?callable $edit = null, int $id = 0 ): int {
		$again = $id > 0 ? array( 'post_modified' => '2026-12-29 10:00:00', 'post_modified_gmt' => '2026-12-29 10:00:00' ) : array();
		$id    = $id > 0 ? $id : self::form( $site, 'wpforms', $title, $made );
		$text  = self::json( $id, $edit );
		if ( 'b' === $site ) {
			$text = str_replace( trim( (string) wp_json_encode( AB_MCP_IT_Sites::url( 'a' ) ), '"' ), trim( (string) wp_json_encode( PutLiveCopyTest::COPY ), '"' ), $text );
		}
		$GLOBALS['wpdb']->update( AB_MCP_IT_Sites::prefix( $site ) . 'posts', array( 'post_content' => $text ) + $again, array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB
		wp_cache_flush();
		return $id;
	}

	/** A form deleted on the copy. */
	private static function gone_on_b( int $id ): void {
		foreach ( array( 'posts' => 'ID', 'postmeta' => 'post_id' ) as $table => $column ) {
			$GLOBALS['wpdb']->delete( AB_MCP_IT_Sites::prefix( 'b' ) . $table, array( $column => $id ) ); // phpcs:ignore WordPress.DB
		}
	}

	/** The copy, once WPForms runs on both sites: as Lite, or as its paid version on one of them. */
	private static function a_copy_with_wpforms( string $paid = '', string $how = 'a_copy' ): void {
		\AB_MCP_IT_WPForms::$pro = 'live' === $paid;
		self::copy( $how );
		$b = AB_MCP_IT_Sites::prefix( 'b' );
		$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( "UPDATE `{$b}posts` SET post_content = REPLACE( post_content, %s, %s ) WHERE post_type = 'wpforms'", trim( (string) wp_json_encode( AB_MCP_IT_Sites::url( 'a' ) ), '"' ), trim( (string) wp_json_encode( PutLiveCopyTest::COPY ), '"' ) ) ); // phpcs:ignore WordPress.DB
		$plugin = "require_once " . var_export( __DIR__ . '/support/wpforms-lite.php', true ) . ";\nAB_MCP_IT_WPForms::\$pro = " . var_export( 'copy' === $paid, true ) . ";\nadd_action( 'init', array( 'AB_MCP_IT_WPForms', 'type' ) );\n";
		self::assertNotFalse( file_put_contents( AB_MCP_IT_Sites::docroot( 'b' ) . '/wp-content/mu-plugins/ab-it-copy.php', $plugin, FILE_APPEND ) );
	}

	/** The forms of WPForms on the live site: by title their JSON, unpacked. */
	private static function wpforms_of_a(): array {
		$rows = $GLOBALS['wpdb']->get_results( "SELECT ID, post_title, post_content FROM {$GLOBALS['wpdb']->posts} WHERE post_type = 'wpforms' AND post_status = 'publish'" ); // phpcs:ignore WordPress.DB
		return array_combine( array_column( $rows, 'post_title' ), array_map( static fn( $row ): array => array( (int) $row->ID, $row->post_content ), $rows ) );
	}

	/** The canonical form of a post of this site, as the report compares it. */
	private static function read_here( int $id ): array {
		wp_cache_flush();
		return \AB_MCP_Sync_Db_Kinds::for_pair( 'post' )->canonical( array( 'kind' => 'post', 'ref' => (string) $id, 'source' => \AB_MCP_Sync_Inventory::source( array( home_url() ), 60 ) ) );
	}

	/**
	 * Prüft, a form of WPForms nobody changed, on a copy as it is and on one
	 * whose plugin rewrote the mail addresses to its own domain, with what
	 * WPForms notes beside it on the live site since: the two are the same
	 * form, nothing names it, and the page that shows it goes live with its new
	 * text.
	 * Sonst: red at 22e6e11d, no pair says so.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAFormOfWPFormsNobodyChangedIsNoChange( bool $mails ): void {
		$id   = self::wpf( 'a', 'Kontakt', '2026-11-02 08:00:00' );
		$call = self::shown( 'wpforms', $id, '', '', $mails );
		$page = self::copy( 'page_a', 'kontakt', self::para( 'Alt.' ) . $call );
		$was  = self::wpforms_of_a();
		self::a_copy_with_wpforms( '', $mails ? 'a_copy_with_its_own_mails' : 'a_copy' );
		if ( $mails ) {
			self::assertStringContainsString( '@kopie.example', (string) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT post_content FROM `' . AB_MCP_IT_Sites::prefix( 'b' ) . 'posts` WHERE ID = %d', $id ) ), 'The case.' ); // phpcs:ignore WordPress.DB
		}
		add_post_meta( $id, 'wpforms_entries_count', 3 );
		add_post_meta( $id, 'wpforms_form_locations', array( array( 'id' => $page, 'form_id' => $id ) ) );
		self::edited( array( $page => self::para( 'Neu.' ) . $call ) );
		self::assertSame( 1, self::question() );
		self::assertSame( array( 'equal', 'active' ), array( self::entry_of( $id )['result'] ?? null, self::entry_of( $id )['pair']['state'] ?? null ), (string) wp_json_encode( self::entry_of( $id ) ) );
		self::assertSame( array(), self::said() );
		self::assertSame( self::LIVE, self::copy( 'yes' ) );
		self::assertSame( array( self::para( 'Neu.' ) . $call, $was, array() ), array( self::copy( 'text_a', $page ), self::wpforms_of_a(), self::said() ) );
	}

	/**
	 * Prüft, a form changed on the copy, a field renamed, two fields or two
	 * choices of one moved and nothing else, without a writer of its type: the
	 * question promises nothing of it, the list names it as a form, by its
	 * title, and it stays as it is on the live site; a page changed as well that
	 * shows it goes live.
	 * Sonst: red at 22e6e11d, nothing names it.
	 */
	#[TestWith( array( 'renamed' ) )]
	#[TestWith( array( 'fields moved' ) )]
	#[TestWith( array( 'choices moved' ) )]
	public function testAFormOfWPFormsChangedOnTheCopyIsNamed( string $what ): void {
		$id   = self::wpf( 'a', 'Kontakt', '2026-11-02 08:00:00' );
		$call = self::shown( 'wpforms', $id, '', '', false );
		$page = self::copy( 'page_a', 'kontakt', self::para( 'Alt.' ) . $call );
		$was  = self::wpforms_of_a();
		self::a_copy_with_wpforms();
		self::wpf(
			'b',
			'Kontakt',
			'',
			static function ( array $form ) use ( $what ): array {
				if ( 'renamed' === $what ) {
					$form['fields'][1]['label'] = 'Ihr Name';
				} elseif ( 'fields moved' === $what ) {
					$form['fields'] = array( 2 => $form['fields'][2] ) + $form['fields'];
				} else {
					$form['fields'][4]['choices'] = array_reverse( $form['fields'][4]['choices'], true );
				}
				return $form;
			},
			$id
		);
		self::assertSame( 0, self::question() );
		self::assertSame( array( self::PRO => array( 'form “Kontakt”' ) ), self::said() );
		self::edited( array( $page => self::para( 'Neu.' ) . $call ) );
		self::assertSame( 1, self::question() );
		self::copy( 'yes' );
		self::assertSame( array( self::para( 'Neu.' ) . $call, $was ), array( self::copy( 'text_a', $page ), self::wpforms_of_a() ) );
		self::assertSame( array( self::PRO => array( 'form “Kontakt”' ) ), self::said() );
	}

	/**
	 * Prüft, a form deleted on the copy, which still has another one: it stays
	 * on the live site and the list names it. The page that shows it there goes
	 * live with its new text, for the live site shows the form at that place
	 * already.
	 */
	public function testAFormOfWPFormsDeletedOnTheCopyStaysAndIsNamed(): void {
		$id   = self::wpf( 'a', 'Kontakt', '2026-11-02 08:00:00' );
		$call = self::shown( 'wpforms', $id, '', '', true );
		$page = self::copy( 'page_a', 'kontakt', self::para( 'Alt.' ) . $call );
		self::wpf( 'a', 'Newsletter', '2026-11-02 08:00:00' );
		self::a_copy_with_wpforms();
		self::gone_on_b( $id );
		self::assertSame( 0, self::question() );
		$said = self::said();
		self::assertSame( array( array( 'form “Kontakt”' ) ), array_values( $said ) );
		self::assertStringContainsString( 'emoved', (string) key( $said ) );
		self::edited( array( $page => self::para( 'Neu.' ) . $call ) );
		self::assertSame( 1, self::question(), wp_json_encode( self::said(), JSON_UNESCAPED_UNICODE ) );
		self::copy( 'yes' );
		self::assertSame( array( self::para( 'Neu.' ) . $call, 'publish' ), array( self::copy( 'text_a', $page ), get_post_status( $id ) ) );
	}

	/**
	 * Prüft, a new form without a writer of its type: the page and the widgets
	 * that show it stay, the page with the sentence of any page with a new form,
	 * and the list names the form.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testANewFormOfWPFormsStaysWithItsPageWithoutAWriter( bool $block ): void {
		$plain = self::copy( 'page_a', 'schlicht' );
		self::a_copy_with_wpforms();
		$id = self::wpf( 'b', 'Anfrage', '2026-12-29 10:00:00' );
		self::on_b( self::args( 'page', 'ihre-anfrage', self::para( 'Schreiben Sie uns.' ) . self::shown( 'wpforms', $id, '', '', $block ) ) );
		self::edited( array( $plain => 'Neu.' ) );
		self::assertSame( 1, self::question() );
		self::copy( 'yes' );
		self::assertSame( array( 'Neu.', false, array() ), array( self::copy( 'text_a', $plain ), isset( self::copy( 'public_a' )['ihre-anfrage'] ), self::wpforms_of_a() ) );
		$said = self::said();
		self::assertSame( array( sprintf( self::STAYS, 'ihre-anfrage' ) ), self::stays() );
		self::assertSame( array( 'form “anfrage”' ), $said[ self::PRO ] ?? null, wp_json_encode( $said, JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Prüft, a new form on a new page, once this site has a writer for the type:
	 * the form is made first; the page then names it by its number here, in the
	 * shortcode and in the block, there as text. Two forms this site made since
	 * stay, also the one under the number the form has on the copy.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testANewFormOfWPFormsGoesBeforeThePageThatShowsIt( bool $block ): void {
		self::copy( 'page_a', 'schlicht' );
		self::a_copy_with_wpforms();
		self::written();
		$mine = array( self::wpf( 'a', 'Newsletter', '2026-12-29 11:00:00' ), self::wpf( 'a', 'Umfrage', '2026-12-29 11:00:00' ) );
		$was  = self::wpforms_of_a();
		$id   = self::wpf( 'b', 'Anfrage', '2026-12-29 10:00:00' );
		self::assertContains( $id, $mine, 'The case: that number is another form on the live site.' );
		$text = self::para( 'Schreiben Sie uns.' ) . self::shown( 'wpforms', $id, '', '', $block );
		self::on_b( self::args( 'page', 'ihre-anfrage', $text ) );
		self::question();
		self::copy( 'yes' );
		$now = self::wpforms_of_a();
		self::assertArrayHasKey( 'Anfrage', $now, wp_json_encode( self::said(), JSON_UNESCAPED_UNICODE ) );
		$here = $now['Anfrage'][0];
		self::assertNotContains( $here, array( $id, ...$mine ) );
		unset( $now['Anfrage'] );
		self::assertSame( $was, $now, 'What the live site made stays as it is.' );
		self::assertSame( str_replace( '"' . $id . '"', '"' . $here . '"', $text ), self::copy( 'public_a' )['ihre-anfrage'] ?? null );
		self::assertSame( array(), self::said() );
		self::question();
		self::assertNotSame( 'confirm', self::copy( 'click' )['phase'], 'Nothing is left for another click.' );
	}

	/**
	 * Prüft, the widgets of the live site that get a new form on the copy, by a
	 * block, by a text with its shortcode and by the widget of WPForms itself:
	 * without a writer of its type the area stays as it is; with one the form is
	 * made first and the area names it by its number here.
	 */
	#[TestWith( array( 'block' ) )]
	#[TestWith( array( 'text' ) )]
	#[TestWith( array( 'wpforms-widget' ) )]
	public function testANewFormOfWPFormsGoesBeforeTheWidgetsThatShowIt( string $base ): void {
		update_option( 'widget_' . $base, array( '_multiwidget' => 1 ) );
		update_option( 'widget_block', array( 2 => array( 'content' => 'Montag geschlossen' ), '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'block-2' ), 'array_version' => 3 ) );
		self::a_copy_with_wpforms();
		$id  = self::wpf( 'b', 'Anfrage', '2026-12-29 10:00:00' );
		$of  = static fn( int $id ): array => array( 'block' => array( 'content' => self::shown( 'wpforms', $id, '', '', true ) ), 'text' => array( 'title' => '', 'text' => "[wpforms id=\"$id\"]", 'filter' => true, 'visual' => true ), 'wpforms-widget' => array( 'title' => '', 'form_id' => $id, 'show_title' => false, 'show_desc' => false ) )[ $base ];
		$row = array( 'block' => array( 2 => array( 'content' => 'Montag geschlossen' ), 3 => $of( $id ), '_multiwidget' => 1 ) )[ $base ] ?? array( 3 => $of( $id ), '_multiwidget' => 1 );
		self::b(
			array(
				array( 'op' => 'update_option', 'name' => 'widget_' . $base, 'value' => $row ),
				array( 'op' => 'update_option', 'name' => 'sidebars_widgets', 'value' => array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'block-2', $base . '-3' ), 'array_version' => 3 ) ),
			)
		);
		$line = static function (): array {
			$source = \AB_MCP_Sync_Inventory::source( array( home_url() ), 60 );
			$read   = \AB_MCP_Sync_Db_Kinds::for_pair( 'widget_area' )->canonical( array( 'kind' => 'widget_area', 'ref' => 'sidebar-1', 'source' => $source ) );
			return array( $read['forms'] ?? array(), array_column( $read['refs'], 'id' ) );
		};
		self::question();
		$entry = array_values( array_filter( ( new \ReflectionMethod( SyncPickupPairsTest::class, 'entries' ) )->invoke( null ), static fn( array $one ): bool => 'widget_area' === $one['kind'] && 'sidebar-1' === ( $one['staging']['ref'] ?? null ) ) )[0];
		self::assertSame( array( 'locked', true ), array( $entry['action'], $entry['form'] ?? null ), (string) wp_json_encode( $entry ) );
		// Here, as the writer of the areas would leave it.
		$here = self::wpf( 'a', 'Anfrage', '2026-12-29 10:00:00' );
		update_option( 'widget_' . $base, array( 3 => $of( $here ), '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( $base . '-3' ), 'array_version' => 3 ) );
		wp_cache_flush();
		self::assertSame( array( array( \AB_MCP_Sync_Canon::encode( array( 'wpforms', (string) $here, '', $here, strtotime( '2026-12-29 10:00:00 UTC' ) ) ) ), array( $here ) ), $line() );
		// Its settings as the run rewrites them.
		$plan    = \AB_MCP_Sync_Refs::plan( array( 'post' => array( $id => 4711 ) ), array() );
		$changed = false;
		self::assertSame( $of( 4711 ), \AB_MCP_Sync_Refs::rewrite_widget( $base, $of( $id ), $plan, $changed ) );
	}

	/**
	 * Prüft, a new form that leads to a new page once it is sent: the page is
	 * made first and the form names it by its number here; where that page stays
	 * for a form of another plugin it shows, the form and the page that shows it
	 * stay as well.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testThePageAFormOfWPFormsLeadsToGoesBeforeIt( bool $stays ): void {
		self::copy( 'page_a', 'schlicht' );
		self::a_copy_with_wpforms();
		self::written();
		self::copy( 'page_a', 'neu-auf-live' );
		$thanks = self::on_b( self::args( 'page', 'danke', $stays ? self::code( '[gravityform id="3"]' ) : self::para( 'Danke.' ) ) );
		$id     = self::wpf(
			'b',
			'Anfrage',
			'2026-12-29 10:00:00',
			static function ( array $form ) use ( $thanks ): array {
				$form['settings']['confirmations'][1] = array( 'type' => 'page', 'page' => (string) $thanks ) + $form['settings']['confirmations'][1];
				return $form;
			}
		);
		self::on_b( self::args( 'page', 'ihre-anfrage', self::shown( 'wpforms', $id, '', '', false ) ) );
		// Without AlphaBridge Pro a click takes pieces: the page with the first, the form with what shows it with the next.
		foreach ( array( 1, 2 ) as $click ) {
			self::question();
			self::copy( 'yes' );
		}
		$pages = self::copy( 'public_a' );
		$now   = self::wpforms_of_a();
		self::assertSame( array( ! $stays, ! $stays, ! $stays ), array( isset( $pages['danke'] ), isset( $now['Anfrage'] ), isset( $pages['ihre-anfrage'] ) ), wp_json_encode( self::said(), JSON_UNESCAPED_UNICODE ) );
		if ( ! $stays ) {
			$page = get_page_by_path( 'danke' )->ID;
			self::assertNotSame( $thanks, $page, 'The case.' );
			self::assertSame( array( 'type' => 'page', 'page' => (string) $page ), array_intersect_key( json_decode( $now['Anfrage'][1], true )['settings']['confirmations'][1], array( 'type' => 1, 'page' => 1 ) ) );
			self::assertStringContainsString( trim( (string) wp_json_encode( home_url( '/datenschutz/' ) ), '"' ), $now['Anfrage'][1], 'An address of the copy is one of the live site.' );
			self::question();
			self::assertNotSame( 'confirm', self::copy( 'click' )['phase'], 'Nothing is left for another click.' );
		}
	}

	/**
	 * Prüft, a new form tied to a service, or one that takes payments, on a new
	 * page: both stay, also where this site has a writer for the type. One both
	 * sites have, and nobody changed, is not named, and a page that shows it
	 * goes live.
	 */
	#[TestWith( array( 'providers' ) )]
	#[TestWith( array( 'payments' ) )]
	public function testAFormOfWPFormsWithAnAccountOfItsSiteStays( string $what ): void {
		$with = static function ( array $form ) use ( $what ): array {
			$form[ $what ] = array( 'providers' => array( 'constant-contact-v3' => array( 'connection_1' => array( 'account_id' => '5', 'list_id' => 'a' ) ) ), 'payments' => array( 'stripe' => array( 'enable_one_time' => '1' ) ) )[ $what ];
			return $form;
		};
		$old  = self::wpf( 'a', 'Kontakt', '2026-11-02 08:00:00', $with );
		self::a_copy_with_wpforms();
		self::written();
		$id = self::wpf( 'b', 'Anfrage', '2026-12-29 10:00:00', $with );
		self::on_b( self::args( 'page', 'ihre-anfrage', self::shown( 'wpforms', $id, '', '', true ) ) );
		self::on_b( self::args( 'page', 'kontakt', self::shown( 'wpforms', $old, '', '', true ) ) );
		self::assertSame( 1, self::question(), wp_json_encode( self::said(), JSON_UNESCAPED_UNICODE ) );
		self::copy( 'yes' );
		self::assertSame( array( array( 'Kontakt' ), self::shown( 'wpforms', $old, '', '', true ), false ), array( array_keys( self::wpforms_of_a() ), self::copy( 'public_a' )['kontakt'] ?? null, isset( self::copy( 'public_a' )['ihre-anfrage'] ) ) );
		$said = self::said();
		self::assertEqualsCanonicalizing( array( 'form “anfrage”', 'page “ihre-anfrage”' ), array_merge( ...array_values( $said ) ), wp_json_encode( $said, JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Prüft, the paid version of WPForms on one of the two sites, or a copy of
	 * a version that knows no form of WPForms: no form is named, changed or not,
	 * a page with one both sites have goes live, and one with a new form stays
	 * with its sentence, also with a writer of the type.
	 */
	#[TestWith( array( 'live' ) )]
	#[TestWith( array( 'copy' ) )]
	#[TestWith( array( 'older' ) )]
	public function testWithThePaidWPFormsNoFormIsAPieceOfItsOwn( string $where ): void {
		$id      = self::wpf( 'a', 'Kontakt', '2026-11-02 08:00:00' );
		$changed = self::wpf( 'a', 'Umfrage', '2026-11-02 08:00:00' );
		$page    = self::copy( 'page_a', 'kontakt', self::para( 'Alt.' ) . self::shown( 'wpforms', $id, '', '', false ) );
		$was     = self::wpforms_of_a();
		self::a_copy_with_wpforms( $where );
		self::written();
		self::wpf( 'b', 'Umfrage', '', static fn( array $form ): array => array( 'field_id' => 9 ) + $form, $changed );
		$new = self::wpf( 'b', 'Anfrage', '2026-12-29 10:00:00' );
		self::on_b( self::args( 'page', 'ihre-anfrage', self::shown( 'wpforms', $new, '', '', false ) ) );
		$text = self::para( 'Neu.' ) . self::shown( 'wpforms', $id, '', '', false ) . self::shown( 'wpforms', $id, '', '', true );
		self::edited( array( $page => $text ) );
		if ( 'older' === $where ) {
			self::clicked_with( new PutLiveCopyFetcher( false ) );
		} else {
			self::assertSame( 1, self::question(), wp_json_encode( self::said(), JSON_UNESCAPED_UNICODE ) );
			self::assertSame( self::LIVE, self::copy( 'yes' ) );
		}
		self::assertSame( array( $text, $was, false ), array( self::copy( 'text_a', $page ), self::wpforms_of_a(), isset( self::copy( 'public_a' )['ihre-anfrage'] ) ) );
		$name = 'older' === $where ? 'Ihre-anfrage' : 'ihre-anfrage';
		self::assertSame( array( sprintf( self::STAYS, $name ) => array( 'page “' . $name . '”' ) ), self::said() );
	}

	/**
	 * Prüft, what makes two forms the same by their content: not the number
	 * each has for itself, but the order of its fields and of the choices of
	 * one. HTML in a message is read as such, and its number and time are its
	 * name, so that one of the same title made on the other site is another one.
	 */
	public function testAFormOfWPFormsIsComparedByItsContentAndOrder(): void {
		\AB_MCP_IT_WPForms::$pro = false;
		$id    = self::wpf( 'a', 'Kontakt', '2026-11-02 08:00:00' );
		$other = self::wpf( 'a', 'Kontakt', '2026-11-02 08:00:00' );
		$one   = self::read_here( $id );
		$two   = self::read_here( $other );
		self::assertNotSame( self::json( $id ), self::json( $other ), 'The case.' );
		self::assertSame( array( array(), $one['hash'] ), array( $one['locks'], $two['hash'] ) );
		self::assertSame( array( $id . ':' . strtotime( '2026-11-02 08:00:00 UTC' ), $other . ':' . strtotime( '2026-11-02 08:00:00 UTC' ) ), array( $one['identity']['theme'], $two['identity']['theme'] ) );
		self::wpf( 'a', 'Kontakt', '', static fn( array $form ): array => array( 'fields' => array_reverse( $form['fields'], true ) ) + $form, $other );
		self::assertNotSame( $one['hash'], self::read_here( $other )['hash'] );
	}

	/**
	 * Prüft, the package an assistant made with wp_site_export: a page refers to
	 * the form of WPForms it shows, by its shortcode and by its block, and waits
	 * for none this site has already. A live site of an older version is sent
	 * what it was sent before: the form is of no type it knows, and the page
	 * refers to none.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAPageRefersToTheFormOfWPFormsItShows( bool $block ): void {
		\AB_MCP_IT_WPForms::$pro = false;
		$form  = self::wpf( 'a', 'Kontakt', '2026-11-02 08:00:00' );
		$page  = self::copy( 'page_a', 'schreiben', self::shown( 'wpforms', $form, '', '', $block ) );
		$read  = static fn(): array => array_map( static fn( int $id ): array => \AB_MCP_Sync_Export::line( \AB_MCP_Sync_Inventory::entry( self::read_here( $id ) ) ), array( $form, $page ) );
		$names = static fn( array $line ): array => array( isset( $line['forms'] ), array_column( array_filter( $line['refs'], static fn( array $ref ): bool => str_contains( $ref['at'], 'wpforms' ) ), 'id' ) );
		$lines = \AB_MCP_Sync_Forms::for_order( null, $read );
		self::assertSame( array( array(), array( false, array( $form ) ) ), array( $lines[0]['locks'], $names( $lines[1] ) ) );
		$older = \AB_MCP_Sync_Forms::for_order( false, $read );
		self::assertSame( array( true, '', array( false, array() ) ), array( in_array( 'post_type:*', array_column( $older[0]['locks'], 'key' ), true ), $older[0]['identity']['theme'], $names( $older[1] ) ) );
		$of = static function ( array $here ) use ( $lines ): array {
			$report = \AB_MCP_Sync_Decision::report( $lines, $here, array(), '__return_true', array(), array(), null, null, null, array(), null, array( 'AB_MCP_Sync_Forms', 'judged' ) );
			return array_column( $report['entries'], 'action', 'subtype' );
		};
		self::assertEqualsCanonicalizing( array( 'wpforms' => 'pair', 'page' => 'create' ), $of( array( $lines[0] ) ) );
		if ( ! $block ) {
			// In a field nobody asks for the form: such a page goes as it is, its number too.
			$field   = array_values( array_filter( $lines[1]['refs'], static fn( array $ref ): bool => str_contains( $ref['at'], 'wpforms' ) ) );
			$field   = array( array( 'at' => 'meta:text:shortcode:wpforms.id' ) + $field[0] );
			$in      = array( $lines[0], array( 'refs' => $field ) + $lines[1] );
			$report  = \AB_MCP_Sync_Decision::report( $in, array(), array(), '__return_true', array(), array(), null, null, null, array(), null, array( 'AB_MCP_Sync_Forms', 'judged' ) );
			self::assertSame( 'create', array_column( $report['entries'], 'action', 'subtype' )['page'] );
			self::assertSame( array( $form => $form ), \AB_MCP_Sync_Forms::numbered( array( 'refs' => $field ), 'post', array( 'map' => array( 'post' => array() ) ) )['map']['post'] );
			self::assertSame( array( $form => 5 ), \AB_MCP_Sync_Forms::numbered( array( 'refs' => $field ), 'post', array( 'map' => array( 'post' => array( $form => 5 ) ) ) )['map']['post'], 'One with a pair is that of the pair.' );
		}
		self::assertEqualsCanonicalizing( array( 'wpforms' => 'create', 'page' => 'waits' ), $of( array() ) );
	}
}
