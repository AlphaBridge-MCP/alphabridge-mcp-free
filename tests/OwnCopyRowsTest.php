<?php
/**
 * What becomes of bytes that are no text in the rows of a staging copy this
 * site makes of itself (AB_MCP_Own_Copy_Rows::marked()). The copying itself,
 * on a real database: tests/integration/OwnCopyRowsTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Own_Copy_Rows as Rows;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** In its own processes: the rows load classes of the takeover the other tests do without. */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
final class OwnCopyRowsTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../includes/copy/class-own-copy-rows.php';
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

	/** Half a pair of UTF-16 is a sign for some servers and none for others; a whole one in UTF-8 stays. */
	public function testHalfAPairIsNoSignWhereTheServerSaysSo(): void {
		foreach ( array( 'utf8mb4', 'utf8mb3' ) as $charset ) {
			self::assertSame( "a\xed\xa0\xbd\xed\xb8\x80\xed\x9f\xbf\xee\x80\x80", Rows::marked( "a\xed\xa0\xbd\xed\xb8\x80\xed\x9f\xbf\xee\x80\x80", $charset ) );
			self::assertSame( "a??????\xed\x9f\xbf\xee\x80\x80", Rows::marked( "a\xed\xa0\xbd\xed\xb8\x80\xed\x9f\xbf\xee\x80\x80", $charset, true ) );
		}
		self::assertSame( "\xf0\x9f\x98\x80?", Rows::marked( "\xf0\x9f\x98\x80\xff", 'utf8mb4', true ) );
		self::assertSame( "\xed\xa0\xbd", Rows::marked( "\xed\xa0\xbd", 'sjis', true ) );
	}
}
