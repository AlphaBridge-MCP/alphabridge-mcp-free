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

final class PutLivePopupsTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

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
	}

	protected function tearDown(): void {
		\AB_MCP_Sync_Proposal::$limit = null;
		AB_MCP_Sync_Start::$clock     = null;
		AB_MCP_Sync_Pickup::$clock    = null;
		AB_MCP_Sync_Pickup::cancel();
		self::copy( 'leave_copy' );
		unregister_post_type( 'popup' );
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
