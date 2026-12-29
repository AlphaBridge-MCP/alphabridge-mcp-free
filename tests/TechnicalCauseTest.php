<?php
/**
 * A message of a write, a folder or a lock that did not work says, after
 * its way, what it hangs on technically (AB_MCP_Guidance::with_cause()): one
 * case per sentence, with the whole message in English and in German, and
 * the sentence never twice in one message.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Guidance;
use AB_MCP_Protected_Store;
use AB_MCP_Staging;
use AB_MCP_Sync_Media_Package;
use AB_MCP_Sync_Run;
use AB_MCP_Tools_Menus_Users;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

require_once __DIR__ . '/../includes/class-protected-store.php';
require_once __DIR__ . '/../includes/sync/class-sync-run.php';
require_once __DIR__ . '/../includes/sync/class-sync-media-package.php';
require_once __DIR__ . '/../includes/tools/class-tools-menus-users.php';

final class TechnicalCauseTest extends TestCase {

	/** @var object|null */
	private $wpdb;

	protected function setUp(): void {
		ab_test_reset();
		$this->wpdb      = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = new class() {
			/** @var string */
			public $prefix = 'wp_';
			/** @var string */
			public $dbname = 'site';
			public function prepare( $query, ...$args ) {
				return vsprintf( str_replace( '%s', "'%s'", (string) $query ), $args );
			}
			/** The database server that gives no named locks. */
			public function get_var( $query ) {
				return null;
			}
		};
	}

	protected function tearDown(): void {
		if ( null === $this->wpdb ) {
			unset( $GLOBALS['wpdb'] );
		} else {
			$GLOBALS['wpdb'] = $this->wpdb;
		}
		ab_test_reset();
	}

	/** The texts of the German file, as WordPress reads them. */
	private static function german(): array {
		$data = (string) file_get_contents( __DIR__ . '/../languages/alphabridge-mcp-de_DE.mo' );
		$h    = unpack( 'Vrev/Vn/Vorig/Vtrans', substr( $data, 4, 16 ) );
		$out  = array();
		for ( $i = 0; $i < $h['n']; $i++ ) {
			$o = unpack( 'Vlen/Voff', substr( $data, $h['orig'] + 8 * $i, 8 ) );
			$t = unpack( 'Vlen/Voff', substr( $data, $h['trans'] + 8 * $i, 8 ) );
			$out[ substr( $data, $o['off'], $o['len'] ) ] = substr( $data, $t['off'], $t['len'] );
		}
		return $out;
	}

	/** Each sentence: what gives a message with it, the message in English and in German. */
	public static function messages(): array {
		return array(
			'a write to the options table' => array(
				static fn() => AB_MCP_Staging::store_failed(),
				'Nothing was saved: the role of this site did not read back from the database (the database refused or changed the write). Once the database of this site accepts changes again, try again. Technical detail: this is stored in the options table of the database. The database user of WordPress needs the rights INSERT, UPDATE and DELETE on that table.',
				'Nichts wurde gespeichert: Die Rolle dieser Website wurde nicht aus der Datenbank zurückgelesen (die Datenbank hat das Schreiben verweigert oder verändert). Sobald die Datenbank dieser Website wieder Änderungen annimmt, versuche es noch einmal. Technische Angabe: Das wird in der Options-Tabelle der Datenbank gespeichert. Der Datenbankbenutzer von WordPress braucht auf dieser Tabelle die Rechte INSERT, UPDATE und DELETE.',
			),
			'no protected store' => array(
				static fn() => AB_MCP_Protected_Store::message( 'none', array( 'uploads' => 'unusable' ) ),
				'There is no protected store, so nothing is exported, imported or taken over. In the uploads folder: the folder cannot be used. What you can do: in the file manager of your hosting, create a folder named ab-mcp-store next to the folder WordPress is in (not inside it) and give it write permission. If the server has no place that visitors cannot read, block web access to folders whose name begins with ab-mcp-store in the settings of your hosting instead (nginx needs a rule such as location ~ /ab-mcp-store- { deny all; }). Then try again. Technical detail: the safe place is outside the web root. In the uploads folder, Apache and LiteSpeed read the .htaccess of the folder, IIS its web.config.',
				'Es gibt keine geschützte Ablage; darum wird nichts exportiert, importiert oder übernommen. Im Upload-Ordner: Der Ordner lässt sich nicht verwenden. Das kannst du tun: Leg im Dateimanager deines Hostings neben dem Ordner, in dem WordPress liegt (nicht darin), einen Ordner mit dem Namen ab-mcp-store an und gib ihm Schreibrechte. Fehlt auf dem Server ein Ort, den Besucher nicht lesen können, sperre stattdessen in den Einstellungen deines Hostings den Zugriff aus dem Web auf Ordner, deren Name mit ab-mcp-store beginnt (nginx braucht eine Regel wie location ~ /ab-mcp-store- { deny all; }). Versuch es danach nochmals. Technische Angabe: Der sichere Ort liegt außerhalb des Web-Roots. Im Upload-Ordner lesen Apache und LiteSpeed die .htaccess des Ordners, IIS seine web.config.',
			),
			'no temporary file' => array(
				static fn() => AB_MCP_Sync_Media_Package::extract( array(), array(), __DIR__ ),
				'A temporary file for a file of the package could not be written, so nothing of the attachment was laid. Free some space, for example by deleting files you no longer need, or set WP_TEMP_DIR in wp-config.php (first make a copy of that file) to a folder PHP may write to (an administrator can do that); then call again. Technical detail: WordPress uses WP_TEMP_DIR or, where it is not set, the temporary folder of the system (get_temp_dir()).',
				'Eine temporäre Datei für eine Datei des Pakets ließ sich nicht schreiben; darum wurde nichts vom Anhang abgelegt. Platz schaffen, zum Beispiel Dateien löschen, die nicht mehr gebraucht werden, oder WP_TEMP_DIR in der wp-config.php (zuerst eine Kopie dieser Datei machen) auf einen Ordner setzen, in den PHP schreiben darf (das kann ein Administrator); danach erneut aufrufen. Technische Angabe: WordPress nutzt WP_TEMP_DIR oder, wo das nicht gesetzt ist, den temporären Ordner des Systems (get_temp_dir()).',
			),
			'a record that does not read back' => array(
				static fn() => AB_MCP_Sync_Run::wrote(
					array( 'run_id' => 7, 'type' => 'push', 'plan' => array( 'objects' => array() ) ),
					array( 'run_id' => 7, 'seq' => 2, 'op' => 'write', 'parts' => array(), 'unread' => array( 'parts' ) ),
					false
				),
				'The record of step 2 of run 7 (parts) does not read back as it was written, so nothing is decided on it: no way back that rests on it is planned or put back. That record is damaged. Check its object by hand in wp-admin. Technical detail: the record is in the table wp_ab_mcp_staging_steps.',
				'Der Datensatz von Schritt 2 von Lauf 7 (parts) liest sich nicht so zurück, wie er geschrieben wurde, darum wird darauf nichts entschieden: Kein Rückweg, der darauf beruht, wird geplant oder zurückgelegt. Dieser Datensatz ist beschädigt. Das Objekt des Schritts in wp-admin von Hand prüfen. Technische Angabe: Der Datensatz steht in der Tabelle wp_ab_mcp_staging_steps.',
			),
			'no named lock' => array(
				static fn() => ( new ReflectionMethod( AB_MCP_Tools_Menus_Users::class, 'take_role_lock' ) )->invoke( null ),
				'The database server granted no lock to keep role changes and user deletions apart, so nothing was changed. Try again. If this keeps happening, the database of this site gives no named locks (GET_LOCK) at the moment; until it does, change roles and delete users in wp-admin under Users. Technical detail: this needs a steady connection to the database and named locks (GET_LOCK).',
				'Der Datenbankserver hat keine Sperre gewährt, die Rollenänderungen und Benutzerlöschungen auseinanderhält, darum wurde nichts geändert. Erneut versuchen. Passiert das wiederholt, gibt die Datenbank dieser Website zurzeit keine benannten Sperren (GET_LOCK) her; bis sie es wieder tut, Rollen in wp-admin unter Benutzer ändern und Benutzer dort löschen. Technische Angabe: Das braucht eine stabile Verbindung zur Datenbank und benannte Sperren (GET_LOCK).',
			),
		);
	}

	#[DataProvider( 'messages' )]
	public function testTheMessageEndsWithItsTechnicalCause( callable $gives, string $english, string $german ): void {
		$text = static function () use ( $gives ): string {
			$got = $gives();
			return is_wp_error( $got ) ? $got->get_error_message() : (string) $got;
		};
		self::assertSame( $english, $text() );
		$GLOBALS['ab_test_translations'] = self::german();
		self::assertSame( $german, $text() );
	}

	public function testNoMessageCarriesTheSameCauseTwice(): void {
		$once = AB_MCP_Guidance::with_cause( 'It was not saved.', 'options' );
		self::assertSame( $once, AB_MCP_Guidance::with_cause( $once, 'options' ), 'Added again.' );
		$around = 'The step did not end: ' . $once . ' Try again.';
		self::assertSame( $around, AB_MCP_Guidance::with_cause( $around, 'options' ), 'A message around one that carries it.' );
		$GLOBALS['ab_test_translations'] = self::german();
		self::assertSame( $around, AB_MCP_Guidance::with_cause( $around, 'options' ), 'Nor in the other language.' );
	}

	public function testAnEnglishMessageGetsTheEnglishSentenceAndAnUnknownWordNone(): void {
		foreach ( array_keys( AB_MCP_Guidance::CAUSES ) as $cause ) {
			$GLOBALS['ab_test_translations'] = array();
			$english                         = AB_MCP_Guidance::with_cause( 'It was not saved.', $cause, 'wp_x', false );
			self::assertSame( $english, AB_MCP_Guidance::with_cause( 'It was not saved.', $cause, 'wp_x' ), 'The English sentence is the text that is translated.' );
			$GLOBALS['ab_test_translations'] = self::german();
			self::assertSame( $english, AB_MCP_Guidance::with_cause( 'It was not saved.', $cause, 'wp_x', false ) );
			self::assertStringStartsWith( 'It was not saved. Technische Angabe: ', AB_MCP_Guidance::with_cause( 'It was not saved.', $cause, 'wp_x' ) );
		}
		self::assertSame( 'It was not saved.', AB_MCP_Guidance::with_cause( 'It was not saved.', 'no such word' ) );
	}
}
