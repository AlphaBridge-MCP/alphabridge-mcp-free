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
}
