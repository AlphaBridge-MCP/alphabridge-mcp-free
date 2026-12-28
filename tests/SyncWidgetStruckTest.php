<?php
/**
 * The widgets WordPress took out of their areas by itself
 * (AB_MCP_Sync_Widget_Struck): which one is noted, and when the note goes.
 * What WordPress itself does, and the way to the live site:
 * tests/integration/SyncStructureOutTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Guard;
use AB_MCP_Sync_Widget_Struck;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/sync/class-sync-widget-struck.php';

final class SyncWidgetStruckTest extends TestCase {

	/** What stands in the globals before a case. */
	private array $had = array();

	protected function setUp(): void {
		foreach ( array( 'ab_test_options', 'ab_test_autoload', 'wp_registered_widgets', 'wpdb' ) as $name ) {
			$this->had[ $name ] = $GLOBALS[ $name ] ?? null;
		}
		$GLOBALS['wp_registered_widgets'] = array( 'text-2' => array() );
		$GLOBALS['ab_test_options']       = array(
			'widget_acme'   => array( 2 => array( 'title' => 'Kontakt' ), 3 => array( 'title' => 'Karte' ), '_multiwidget' => 1 ),
			'widget_my-map' => array( 4 => array( 'zoom' => 3 ) ),
			'widget_text'   => array( 2 => array( 'text' => 'a' ), 5 => array( 'text' => 'b' ) ),
		);
	}

	protected function tearDown(): void {
		foreach ( $this->had as $name => $value ) {
			$GLOBALS[ $name ] = $value;
		}
	}

	/** The lists of a site. */
	private static function lists( array $footer, array $none = array() ): array {
		return array( 'wp_inactive_widgets' => $none, 'orphaned_widgets_1' => array(), 'footer' => $footer, 'array_version' => 3 );
	}

	/** What is noted after the lists were stored. */
	private static function after( array $old, array $new ): array {
		AB_MCP_Sync_Widget_Struck::stored( $old, $new );
		return $GLOBALS['ab_test_options'][ AB_MCP_Sync_Widget_Struck::OPTION ] ?? array();
	}

	/**
	 * Prüft: noted is what stood in an area and is in no list now, with its
	 * settings and a type nobody registered. Not a widget of WordPress, not one
	 * whose type is registered (a person took it out), not one without
	 * settings, not one that only lay with the inactive ones or lies there now.
	 * The row is not autoloaded, and there is none before the first note.
	 * Sonst: what a person removed stays on the live site for good.
	 */
	public function testOnlyWhatWordPressTookOutIsNoted(): void {
		$all = array( 'text-2', 'text-5', 'acme-2', 'acme-9', 'my-map-4' );
		self::assertSame( array(), self::after( self::lists( $all ), self::lists( array( 'text-2' ), array( 'acme-2', 'my-map-4' ) ) ), 'With the inactive ones.' );
		self::assertSame( array(), self::after( self::lists( array(), array( 'acme-2' ) ), self::lists( array() ) ), 'It was with the inactive ones.' );
		$GLOBALS['wp_registered_widgets']['acme-2'] = array();
		self::assertSame( array(), self::after( self::lists( array( 'acme-2' ) ), self::lists( array() ) ), 'Its type is registered.' );
		self::assertArrayNotHasKey( AB_MCP_Sync_Widget_Struck::OPTION, $GLOBALS['ab_test_options'] );
		unset( $GLOBALS['wp_registered_widgets']['acme-2'] );
		self::assertSame( array( 'acme-2', 'my-map-4' ), self::after( self::lists( $all ), self::lists( array( 'text-2' ) ) ) );
		self::assertFalse( $GLOBALS['ab_test_autoload'][ AB_MCP_Sync_Widget_Struck::OPTION ] ?? null );
	}

	/**
	 * Prüft: a note stays while the widget is in no list or with the inactive
	 * ones, and as another one is noted; it goes once the widget is back in an
	 * area, or its settings are gone.
	 * Sonst: the widget disappears from the live site as its plugin is on
	 * again, or stays there although a person deleted it.
	 */
	public function testANoteGoesWithTheHandOfAPerson(): void {
		self::assertSame( array( 'acme-2' ), self::after( self::lists( array( 'acme-2', 'acme-3' ) ), self::lists( array( 'acme-3' ) ) ) );
		self::assertSame( array( 'acme-2', 'acme-3' ), self::after( self::lists( array( 'acme-3' ) ), self::lists( array() ) ) );
		self::assertSame( array( 'acme-2', 'acme-3' ), self::after( self::lists( array() ), self::lists( array(), array( 'acme-2', 'acme-3' ) ) ) );
		self::assertSame( array( 'acme-3' ), self::after( self::lists( array(), array( 'acme-2', 'acme-3' ) ), self::lists( array( 'acme-2' ), array( 'acme-3' ) ) ) );
		unset( $GLOBALS['ab_test_options']['widget_acme'][3] );
		self::assertSame( array(), self::after( self::lists( array( 'acme-2' ), array( 'acme-3' ) ), self::lists( array( 'acme-2' ) ) ) );
	}

	/**
	 * Prüft: a step of a takeover notes nothing, and what fails never reaches
	 * the person who saves their widgets.
	 * Sonst: what a click took out passes for WordPress, or a full disk of the
	 * database turns saved widgets into an error.
	 */
	public function testAStepOfATakeoverNotesNothingAndAFailureIsSilent(): void {
		require_once __DIR__ . '/../includes/class-kses-guard.php';
		require_once __DIR__ . '/../includes/sync/class-sync-guard.php';
		AB_MCP_Sync_Guard::$owner = true;
		try {
			self::assertSame( array(), self::after( self::lists( array( 'acme-2' ) ), self::lists( array() ) ) );
		} finally {
			AB_MCP_Sync_Guard::$owner = false;
		}
		$GLOBALS['wpdb'] = new class() {
			public array $quiet = array();
			public function suppress_errors( $quiet = true ): bool {
				$this->quiet[] = $quiet;
				return false;
			}
		};
		$GLOBALS['wp_registered_widgets'] = new class() extends \ArrayObject {
			public function offsetExists( mixed $key ): bool {
				throw new \RuntimeException( 'refused' );
			}
		};
		self::assertSame( array(), self::after( self::lists( array( 'acme-2' ) ), self::lists( array() ) ) );
		self::assertSame( array( true, false ), $GLOBALS['wpdb']->quiet );
	}
}
