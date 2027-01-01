<?php
/**
 * The check before a staging copy this site makes of itself
 * (AB_MCP_Own_Copy_Check), the parts that need no site: which tables are
 * those of another installation in the same database. Every question on a
 * real site, and the order with it: tests/integration/OwnCopyCheckTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Own_Copy_Check as Check;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** In its own processes: the check loads classes of the takeover the other tests do without. */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
final class OwnCopyCheckTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../includes/copy/class-own-copy-check.php';
		ab_test_reset();
	}

	public function testANetworkHasNoCopy(): void {
		$GLOBALS['ab_test_multisite'] = true;
		self::assertSame( array( 'done' => false, 'at' => array(), 'code' => 'multisite' ), Check::run( array( 'name' => 'staging', 'at' => array() ), INF ) );
	}

	/** The tables of a WordPress that tell it from a plugin, and one more. */
	private static function installation( string $prefix, string $more ): array {
		return array( $prefix . 'options', $prefix . 'posts', $prefix . 'term_taxonomy', $prefix . $more );
	}

	public function testAnotherInstallationIsKnownByThreeTables(): void {
		$tables = array_merge(
			self::installation( 'wp_', 'orders' ),
			self::installation( 'WP_Shop_', 'orders' ),
			self::installation( 'old', 'links' ),
			array( 'wp_sfoptions', 'wp_sfposts', 'options', 'posts', 'term_taxonomy' )
		);
		self::assertSame( array( 'wp_shop_', 'old' ), Check::other_installations( $tables, 'wp_' ) );
		self::assertSame( array( 'wp_', 'old' ), Check::other_installations( $tables, 'wp_SHOP_' ) );
	}

	#[TestWith( array( 'wp_orders', 'wp_', '' ) )]
	#[TestWith( array( 'WP_shop_orders', 'wp_', 'wp_shop_' ) )]
	#[TestWith( array( 'wp_shopping', 'wp_', '' ) )]
	#[TestWith( array( 'wp_shop_orders', 'wp_shop_', '' ) )]
	#[TestWith( array( 'wp_orders', 'wp_shop_', 'wp_' ) )]
	#[TestWith( array( 'other', 'wp_', '' ) )]
	public function testATableIsOfTheInstallationWithTheLongestPrefix( string $table, string $own, string $of ): void {
		$others = Check::other_installations( array_merge( self::installation( 'wp_', 'orders' ), self::installation( 'wp_shop_', 'orders' ) ), $own );
		self::assertSame( $of, Check::installation_of( $table, $others, $own ) );
	}
}
