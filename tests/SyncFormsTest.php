<?php
/**
 * The rules of the forms the takeover reads as objects (AB_MCP_Sync_Forms),
 * without a database. The click itself: integration/PutLiveFormsTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare(strict_types=1);

namespace AlphaBridge\Tests;

use AB_MCP_IT_WPForms;
use AB_MCP_Sync_Forms;
use AB_MCP_Sync_Refs;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/sync/class-sync-forms.php';
require_once __DIR__ . '/integration/support/wpforms-lite.php';

final class SyncFormsTest extends TestCase {

	protected function tearDown(): void {
		AB_MCP_IT_WPForms::$pro = true;
	}

	/**
	 * Prüft, the page a confirmation of a form of WPForms leads to: a number is
	 * a reference, without a counterpart here one that is missing; a value that
	 * is none (a list, an object, a text) leads nowhere, as one of another type.
	 */
	#[TestWith( array( '7', 'page', array( 7 ) ) )]
	#[TestWith( array( array( '7' ), 'page', array() ) )]
	#[TestWith( array( array( 'id' => '7' ), 'page', array() ) )]
	#[TestWith( array( 'previous_page', 'page', array() ) )]
	#[TestWith( array( '7', 'message', array() ) )]
	public function testAConfirmationLeadsToAPageOnlyByItsNumber( $page, string $type, array $missing ): void {
		AB_MCP_IT_WPForms::$pro = false;
		$raw  = (string) json_encode( array( 'id' => '5', 'settings' => array( 'confirmations' => array( '1' => array( 'type' => $type, 'page' => $page ) ) ) ) );
		$read = AB_MCP_Sync_Forms::rewritten( 'wpforms', $raw, AB_MCP_Sync_Refs::plan( array(), array() ) );
		self::assertSame( array( $raw, false, $missing ), array( $read['content'], $read['changed'], array_column( $read['missing'], 'id' ) ) );
	}

	/**
	 * Prüft, the number a form of WPForms names in its JSON: that of this site, a
	 * text or a number as it was, all else byte for byte; none (0) for one that has
	 * none here yet. A post of another type, and what does not read, stays.
	 */
	public function testAFormOfWPFormsNamesTheNumberItHasHere(): void {
		$raw = '{"fields":{"2":{"id":"2","label":"Gr\\u00f6sse <b>\\/<\\/b>","choices":{}},"1":{"id":"1","sizes":[]}},"id":"12","field_id":3}';
		self::assertSame( str_replace( '"id":"12"', '"id":"40"', $raw ), AB_MCP_Sync_Forms::numbered_as( 'wpforms', $raw, 40 ) );
		self::assertSame( str_replace( '"id":"12"', '"id":"0"', $raw ), AB_MCP_Sync_Forms::numbered_as( 'wpforms', $raw, 0 ) );
		self::assertSame( '{"id":40}', AB_MCP_Sync_Forms::numbered_as( 'wpforms', '{"id":12}', 40 ) );
		self::assertSame( array( null, null ), array( AB_MCP_Sync_Forms::numbered_as( 'page', $raw, 40 ), AB_MCP_Sync_Forms::numbered_as( 'wpforms', 'kein JSON', 40 ) ) );
		self::assertSame( array( true, false, false, false ), array( AB_MCP_Sync_Forms::names_itself( 'wpforms', $raw, 12 ), AB_MCP_Sync_Forms::names_itself( 'wpforms', $raw, 40 ), AB_MCP_Sync_Forms::names_itself( 'page', $raw, 12 ), AB_MCP_Sync_Forms::names_itself( 'wpforms', '{"fields":{}}', 0 ) ) );
	}

	/**
	 * Prüft, what WPForms Lite sends of a form: its first notification alone,
	 * where they are on, it is not off, and it has an address.
	 */
	public function testWPFormsLiteSendsTheFirstNotificationOfAForm(): void {
		$of = static fn( array $set ): ?string => AB_MCP_Sync_Forms::mail_of( (string) json_encode( array( 'settings' => $set ) ) )['email'] ?? null;
		$on = array( 'notification_enable' => '1', 'notifications' => array( '3' => array( 'email' => 'eins@example.com' ), '1' => array( 'email' => 'zwei@example.com' ) ) );
		self::assertSame( 'eins@example.com', $of( $on ) );
		self::assertSame( 'eins@example.com', $of( array( 'notifications' => array( '3' => array( 'enable' => '1', 'email' => 'eins@example.com' ) ) ) + $on ) );
		foreach ( array( array( 'notification_enable' => '0' ), array( 'notification_enable' => '' ), array( 'notifications' => array() ), array( 'notifications' => array( '3' => array( 'enable' => '0', 'email' => 'eins@example.com' ), '1' => array( 'email' => 'zwei@example.com' ) ) ), array( 'notifications' => array( '3' => array( 'email' => '' ), '1' => array( 'email' => 'zwei@example.com' ) ) ) ) as $off ) {
			self::assertNull( $of( $off + $on ), (string) json_encode( $off ) );
		}
		self::assertNull( AB_MCP_Sync_Forms::mail_of( 'kein JSON' ) );
	}
}
