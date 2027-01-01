<?php
/**
 * How a value of a staging copy this site makes of itself stands in a
 * statement (AB_MCP_Own_Copy_Db::literal()), and what becomes of bytes that
 * are no text (AB_MCP_Own_Copy_Rows::marked()). The copying itself, on a real
 * database: tests/integration/OwnCopyRowsTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Own_Copy_Db as Db;
use AB_MCP_Own_Copy_Rows as Rows;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/sync-run-stubs.php';
require_once __DIR__ . '/../includes/copy/class-own-copy.php';
require_once __DIR__ . '/../includes/copy/class-own-copy-rows.php';

final class OwnCopyRowsTest extends TestCase {

	#[TestWith( array( 'utf8mb4', false, null, 'NULL' ) )]
	#[TestWith( array( 'utf8mb4', false, '', "_utf8mb4 X''" ) )]
	#[TestWith( array( 'utf8mb4', false, "'ü\\\0%", "_utf8mb4 X'27c3bc5c0025'" ) )]
	#[TestWith( array( 'latin1', false, "\xfc", "_latin1 X'fc'" ) )]
	#[TestWith( array( '', false, '12', "X'3132'" ) )]
	#[TestWith( array( 'latin1', true, '18446744073709551615', '18446744073709551615' ) )]
	#[TestWith( array( 'latin1', true, '-0.50', '-0.50' ) )]
	#[TestWith( array( 'latin1', true, "1\n", "_latin1 X'310a'" ) )]
	#[TestWith( array( 'latin1', true, '1 OR 1', "_latin1 X'31204f522031'" ) )]
	#[TestWith( array( 'latin1', true, '', "_latin1 X''" ) )]
	public function testAValueIsANumberOrHex( string $charset, bool $number, ?string $value, string $literal ): void {
		self::assertSame( $literal, Db::literal( array( 'charset' => $charset, 'number' => $number ), $value ) );
	}

	#[TestWith( array( 'utf8mb4', 'a|ff|b', 'a?b' ) )]
	#[TestWith( array( 'utf8mb4', 'f09f9880|c3bc|e697a5', 'f09f9880|c3bc|e697a5' ) )]
	#[TestWith( array( 'utf8mb4', 'f09f98|a', '???a' ) )]
	#[TestWith( array( 'utf8mb4', 'c0af|e080af|f4908080', '?????????' ) )]
	#[TestWith( array( 'utf8mb4', 'c3|c3bc|e282', '?|c3bc|??' ) )]
	#[TestWith( array( 'utf8mb4', 'eda080', 'eda080' ) )]
	#[TestWith( array( 'utf8mb3', 'f09f9880|c3bc', '????|c3bc' ) )]
	#[TestWith( array( 'utf8', 'f09f9880|c3bc', '????|c3bc' ) )]
	#[TestWith( array( 'sjis', 'a|ff|b', 'a|ff|b' ) )]
	public function testEachByteThatIsInNoSignIsOneQuestionMark( string $charset, string $text, string $marked ): void {
		$bytes = static fn( string $parts ): string => implode( '', array_map( static fn( string $part ): string => 1 === preg_match( '/^(?:[0-9a-f]{2})+\z/', $part ) ? (string) hex2bin( $part ) : $part, explode( '|', $parts ) ) );
		$said  = Rows::marked( $bytes( $text ), $charset );
		self::assertSame( bin2hex( $bytes( $marked ) ), bin2hex( $said ) );
		self::assertSame( strlen( $bytes( $text ) ), strlen( $said ) );
	}
}
