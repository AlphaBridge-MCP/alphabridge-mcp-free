<?php
/**
 * A staging copy this site makes of itself: its order (AB_MCP_Own_Copy) and
 * where it goes (AB_MCP_Own_Copy_Place).
 *
 * @package AlphaBridge_MCP
 */

$order = 'includes/copy/class-own-copy.php';
$place = 'includes/copy/class-own-copy-place.php';
$test  = static fn( string $name ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]OwnCopyTest::' . $name . '( |$)/' );

return array(
	array(
		'id'      => 'own-copy/stored-before-the-next-piece',
		'clause'  => 'work(): what a piece gave is stored before the next one begins, not at the end of the request',
		'file'    => $order,
		'search'  => "\$code = self::save( \$raw, \$order, self::piece( \$order, \$workers[ \$order['step'] ] ?? null, \$until ) );",
		'replace' => "\$order = array_merge( \$order, self::piece( \$order, \$workers[ \$order['step'] ] ?? null, \$until ) );\n\t\t\t\$code = 'running' === \$order['state'] && microtime( true ) < \$until ? '' : self::save( \$raw, \$order, array() );",
		'run'     => $test( 'testAfterAnAbortTheNextRequestGoesOnWhereItStood' ),
		'expect'  => '/testAfterAnAbortTheNextRequestGoesOnWhereItStood/',
	),
	array(
		'id'      => 'own-copy/unread-is-not-none',
		'clause'  => 'row(): a row the database does not give is not a missing one',
		'file'    => $order,
		'search'  => 'return false === $rows ? false : $value;',
		'replace' => 'return $value;',
		'run'     => $test( 'testARowThatDoesNotReadIsNeverWrittenOver' ),
		'expect'  => '/testARowThatDoesNotReadIsNeverWrittenOver/',
	),
	array(
		'id'      => 'own-copy/a-day',
		'clause'  => 'expired(): an order runs for TTL and no longer',
		'file'    => $order,
		'search'  => "return time() > \$order['until'];",
		'replace' => 'return false;',
		'run'     => $test( 'testAfterADayAnUnfinishedOrderRunsNoMore' ),
		'expect'  => '/testAfterADayAnUnfinishedOrderRunsNoMore/',
	),
	array(
		'id'      => 'own-copy/one-request-at-a-time',
		'clause'  => 'alone(): nothing is read or run without the lock',
		'file'    => $order,
		'search'  => "if ( '1' !== \$got ) {",
		'replace' => 'if ( false ) {',
		'run'     => $test( 'testWithoutTheLockNothingRuns' ),
		'expect'  => '/testWithoutTheLockNothingRuns/',
	),
	array(
		'id'      => 'own-copy/overlap-both-ways',
		'clause'  => 'overlaps(): two prefixes overlap whichever of them begins the other',
		'file'    => $place,
		'search'  => 'min( strlen( $a ), strlen( $b ) )',
		'replace' => 'strlen( $a )',
		'run'     => array( 'vendor/bin/phpunit', '--no-progress', '-c', 'tests/integration/phpunit.xml.dist', '--filter', '/[^A-Za-z0-9_]OwnCopyPlaceTest::testTwoPrefixesOverlapWhereOneBeginsTheOther( |$)/' ),
		'expect'  => '/testTwoPrefixesOverlapWhereOneBeginsTheOther/',
	),
);
