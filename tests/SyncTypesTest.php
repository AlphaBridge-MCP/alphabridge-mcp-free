<?php
/**
 * Which content types of other plugins the takeover takes like a page
 * (AB_MCP_Sync_Types): by the type and the plugin that registers it, once, and
 * with a page visitors can open. Who registers a type is given here; that it
 * is read from the call itself, the click of AlphaBridge Pro proves with
 * plugins of its own.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Canon;
use AB_MCP_Sync_Decision;
use AB_MCP_Sync_Exclusions;
use AB_MCP_Sync_Kinds;
use AB_MCP_Sync_Types;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

require_once dirname( __DIR__ ) . '/includes/sync/class-sync-kinds.php';

final class SyncTypesTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['ab_test_viewable'] = array();
		AB_MCP_Sync_Types::$answers  = true;
	}

	protected function tearDown(): void {
		unset( $GLOBALS['ab_test_viewable'] );
		AB_MCP_Sync_Types::$answers     = false;
		AB_MCP_Sync_Exclusions::$forms = true;
		self::seen( array() );
		self::made( array() );
	}

	/** Who registered which type: its name and the folder of the plugin for each time. */
	private static function seen( array $types ): void {
		( new ReflectionProperty( AB_MCP_Sync_Types::class, 'seen' ) )->setValue( null, array( 'type' => $types ) );
		$GLOBALS['ab_test_viewable'] = array_keys( $types );
	}

	/** What the person made, as read from the rows: the plugin and the types. */
	private static function made( array $types ): void {
		( new ReflectionProperty( AB_MCP_Sync_Types::class, 'made' ) )->setValue( null, array( 'type' => array_map( static fn( array $names ): array => array_fill_keys( $names, true ), $types ) ) );
	}

	/** The types, each with who registers it, what the person made there, and the plugin it goes as ('' where it stays). */
	public static function types(): array {
		$made = array( 'custom-post-type-ui' => array( 'referenz' ), 'advanced-custom-fields' => array( 'mitglied' ) );
		return array(
			'of the list'                                   => array( 'portfolio', array( 'portfolio-post-type' ), array(), 'portfolio-post-type' ),
			'of the list, of another plugin'                => array( 'portfolio', array( 'visual-portfolio' ), array(), 'visual-portfolio' ),
			'of the same name, of a plugin not in the list' => array( 'portfolio', array( 'auxin-portfolio' ), array(), '' ),
			'of the same name, of a theme'                  => array( 'portfolio', array( '' ), array(), '' ),
			'registered by two plugins'                     => array( 'portfolio', array( 'portfolio-post-type', 'visual-portfolio' ), array(), '' ),
			'registered twice by one'                       => array( 'portfolio', array( 'portfolio-post-type', 'portfolio-post-type' ), array(), '' ),
			'of another name, of a plugin of the list'      => array( 'vp_lists', array( 'visual-portfolio' ), array(), '' ),
			'made in Custom Post Type UI'                   => array( 'referenz', array( 'custom-post-type-ui' ), $made, 'custom-post-type-ui' ),
			'made in Advanced Custom Fields'                => array( 'mitglied', array( 'advanced-custom-fields' ), $made, 'advanced-custom-fields' ),
			'made there, with its other edition here'       => array( 'mitglied', array( 'advanced-custom-fields-pro' ), $made, 'advanced-custom-fields' ),
			'registered there from a file, in no row'       => array( 'projekt', array( 'advanced-custom-fields' ), $made, '' ),
			'in the row of one, registered by another'      => array( 'referenz', array( 'ein-plugin' ), $made, '' ),
			'of a plugin nobody measured'                   => array( 'inserat', array( 'inserate' ), array(), '' ),
		);
	}

	/**
	 * Prüft: a type goes only by its name and its one plugin, and the kind says
	 * the same; for a live site of an older version none does.
	 * Sonst: what visitors send in, or the entries of another plugin, go live.
	 */
	#[DataProvider( 'types' )]
	public function testATypeGoesByItsNameAndItsPlugin( string $type, array $by, array $made, string $as ): void {
		self::made( $made + array( 'custom-post-type-ui' => array(), 'advanced-custom-fields' => array() ) );
		self::seen( array( $type => $by ) );
		self::assertSame( array( $as, '' !== $as, '' !== $as ? array( $type ) : array() ), array( AB_MCP_Sync_Types::of( $type ), AB_MCP_Sync_Types::goes( $type ), AB_MCP_Sync_Types::all() ) );
		self::assertSame( '' !== $as ? array( 'post', 'z8' ) : array( null, 'locked' ), array( AB_MCP_Sync_Kinds::post_type( $type )['kind'], AB_MCP_Sync_Kinds::post_type( $type )['status'] ) );
		AB_MCP_Sync_Exclusions::$forms = false;
		self::assertFalse( AB_MCP_Sync_Types::goes( $type ), 'A live site of an older version is told what it was told before.' );
	}

	/**
	 * Prüft: a type nobody can open stays, and a type of WordPress is never
	 * asked here, whoever registers one of its name.
	 * Sonst: orders and logs of a plugin count as contents.
	 */
	public function testATypeWithoutAPageStays(): void {
		self::seen( array( 'portfolio' => array( 'portfolio-post-type' ) ) );
		$GLOBALS['ab_test_viewable'] = array();
		self::assertSame( array( '', null ), array( AB_MCP_Sync_Types::of( 'portfolio' ), AB_MCP_Sync_Kinds::post_type( 'portfolio' )['kind'] ) );
		self::assertSame( 'post_type:page', AB_MCP_Sync_Kinds::post_type( 'page' )['key'] );
	}

	/**
	 * Prüft: a line of the copy keeps its state where the type goes here as of
	 * the same plugin; of another plugin, or where it does not go here, it has
	 * the lock of every other type, once, and the name this site gives it. A
	 * page and a category are left as they are.
	 * Sonst: the fields of one plugin lie under the type of another.
	 */
	public function testALineOfTheCopyGoesOnlyWithTheSamePlugin(): void {
		self::seen( array( 'portfolio' => array( 'portfolio-post-type' ) ) );
		$line = static fn( string $type, string $theme, array $locks = array() ): array => array( 'kind' => 'post', 'identity' => array( 'post_type' => $type, 'theme' => $theme ), 'locks' => $locks );
		$lock = AB_MCP_Sync_Types::lock() + array( 'at' => 'type' );
		self::assertSame( 'post_type:*', $lock['key'] );
		self::assertSame( $line( 'portfolio', 'portfolio-post-type' ), AB_MCP_Sync_Types::received( $line( 'portfolio', 'portfolio-post-type' ) ) );
		self::assertSame( $line( 'portfolio', 'portfolio-post-type', array( $lock ) ), AB_MCP_Sync_Types::received( $line( 'portfolio', 'visual-portfolio' ) ) );
		self::assertSame( $line( 'referenz', '', array( $lock ) ), AB_MCP_Sync_Types::received( $line( 'referenz', 'custom-post-type-ui' ) ) );
		self::assertSame( $line( 'inserat', '', array( $lock ) ), AB_MCP_Sync_Types::received( $line( 'inserat', '', array( $lock ) ) ) );
		foreach ( array( $line( 'page', '' ), array( 'kind' => 'term', 'identity' => array( 'taxonomy' => 'branche' ) ) ) as $other ) {
			self::assertSame( $other, AB_MCP_Sync_Types::received( $other ) );
		}
	}

	/**
	 * Prüft: a testimonial with the field that says a visitor sent it in.
	 * Sonst: what a visitor wrote goes live with a click.
	 */
	public function testAnEntryAVisitorSentInIsKnownByItsField(): void {
		$meta = static fn( string ...$keys ): array => array_map( static fn( string $key ): array => array( 'key' => $key, 'value' => '1' ), $keys );
		self::assertSame( array( true, false, false ), array( AB_MCP_Sync_Types::sent_in( 'wpm-testimonial', $meta( 'email', 'submit_date' ) ), AB_MCP_Sync_Types::sent_in( 'wpm-testimonial', $meta( 'email' ) ), AB_MCP_Sync_Types::sent_in( 'portfolio', $meta( 'submit_date' ) ) ) );
	}

	/**
	 * Prüft: an object whose base a version before noted is unchanged where
	 * its hash as that version read it is the base, on either side, and changed
	 * where neither hash is. The fields that version compared are left out now,
	 * and for a live site of such a version they are not.
	 * Sonst: an update makes what only the live site changed a conflict, and the
	 * copy writes over it.
	 */
	public function testAnObjectIsUnchangedWhereTheVersionBeforeReadItAsItsBase(): void {
		require_once dirname( __DIR__ ) . '/includes/sync/class-sync-decision.php';
		$line  = static fn( string $hash, ?string $before ): array => array( 'post_status' => 'publish', 'complete' => true, 'canon' => AB_MCP_Sync_Canon::VERSION, 'hash' => str_repeat( $hash, 64 ) ) + ( null === $before ? array() : array( 'before' => array( str_repeat( 'd', 64 ), str_repeat( $before, 64 ) ) ) );
		$state = static fn( array $line, string $side ): string => AB_MCP_Sync_Decision::side_state( $side, $line, array( 'kind' => 'post', 'canon' => AB_MCP_Sync_Canon::VERSION ), str_repeat( 'a', 64 ), array(), 'page' )[0];
		foreach ( array( 's', 'l' ) as $side ) {
			self::assertSame( array( 'unchanged', 'unchanged', 'changed', 'changed' ), array( $state( $line( 'a', null ), $side ), $state( $line( 'b', 'a' ), $side ), $state( $line( 'b', 'c' ), $side ), $state( $line( 'b', null ), $side ) ) );
		}
		foreach ( array( '_vp_views_count', '_vp_words_count' ) as $key ) {
			self::assertTrue( AB_MCP_Sync_Exclusions::post_meta( $key ) );
			AB_MCP_Sync_Exclusions::$forms = false;
			self::assertFalse( AB_MCP_Sync_Exclusions::post_meta( $key ) );
			AB_MCP_Sync_Exclusions::$forms = true;
		}
	}

	/**
	 * Prüft: on a host without the function that says who calls, a plugin
	 * registers its type and its taxonomy as on any other, and the type stays,
	 * as its plugin is not known.
	 * Sonst: every page of the site ends with a fatal error.
	 */
	public function testAHostWithoutTheFunctionThatSaysWhoCallsKnowsNoPlugin(): void {
		$trace = new ReflectionProperty( AB_MCP_Sync_Types::class, 'trace' );
		$trace->setValue( null, 'ab_nicht_auf_diesem_server' );
		try {
			AB_MCP_Sync_Types::type_registered( 'portfolio', (object) array() );
			AB_MCP_Sync_Types::taxonomy_registered( 'portfolio_category', 'portfolio', array() );
		} finally {
			$trace->setValue( null, 'debug_backtrace' );
		}
		$GLOBALS['ab_test_viewable'] = array( 'portfolio' );
		self::assertSame( array( 'type' => array( 'portfolio' => array( '' ) ), 'taxonomy' => array( 'portfolio_category' => array( '' ) ) ), ( new ReflectionProperty( AB_MCP_Sync_Types::class, 'seen' ) )->getValue() );
		self::assertSame( array( '', array() ), array( AB_MCP_Sync_Types::of( 'portfolio' ), AB_MCP_Sync_Types::all() ) );
	}
}
