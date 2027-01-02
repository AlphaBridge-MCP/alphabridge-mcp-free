<?php
/**
 * The files of a staging copy this site makes of itself, on real folders, a
 * real database and over HTTP (AB_MCP_Own_Copy_Files, AB_MCP_Own_Copy_Dir):
 * what goes along and what stays away, as many as the check counted, in
 * pieces that can be repeated, and no file of this site changes.
 *
 * Most cases show the copy only the places they made themselves ($disk->only),
 * so they need not take a whole WordPress along. What a single name says:
 * tests/OwnCopyFilesTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Process;
use AB_MCP_Own_Copy as Copy;
use AB_MCP_Own_Copy_Check as Check;
use AB_MCP_Own_Copy_Dir as Dir;
use AB_MCP_Own_Copy_Disk as Disk;
use AB_MCP_Own_Copy_Files as Files;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-own-copy-folder.php';
require_once AB_MCP_DIR . 'includes/copy/class-own-copy-check.php';
require_once AB_MCP_DIR . 'includes/copy/class-own-copy-files.php';

/** The real disk, of which a case shows some places only, and the free bytes it says. */
final class OwnCopyFilesDisk extends Disk {

	/** @var string[]|null Paths below the folder of WordPress, each with what lies in it; null: all. */
	public $only = null;

	/** @var array<string,int> Names right in the folder of WordPress this disk cannot hold, each with its mode. */
	public $more = array();

	/** @var int|null|false False: the real answer. */
	public $free = false;

	/** @var bool Whether the folder of WordPress does not read. */
	public $shut = false;

	private static function below( string $path ): string {
		return trim( substr( $path, strlen( (string) realpath( ABSPATH ) ) ), '/' );
	}

	public function names( $dir ) {
		$names = parent::names( $dir );
		$at    = self::below( $dir );
		if ( $this->shut && '' === $at ) {
			return null;
		}
		$names = array_merge( (array) $names, '' === $at ? array_keys( $this->more ) : array() );
		return array_values( array_filter( $names, fn( $name ): bool => isset( $this->more[ $name ] ) || $this->shows( ltrim( "$at/$name", '/' ) . '/' ) ) );
	}

	private function shows( string $path ): bool {
		foreach ( $this->only ?? array( '' ) as $only ) {
			if ( '' === $only || 0 === strpos( $path, "$only/" ) || 0 === strpos( "$only/", $path ) ) {
				return true;
			}
		}
		return false;
	}

	public function stat( $path ) {
		$mode = $this->more[ self::below( $path ) ] ?? null;
		return null === $mode ? parent::stat( $path ) : array( 'mode' => $mode, 'size' => 1 );
	}

	public function free( $dir ) {
		return false === $this->free ? parent::free( $dir ) : $this->free;
	}
}

final class OwnCopyFilesTest extends TestCase {

	use OwnCopyFolder {
		setUp as private stands;
		tearDown as private falls;
	}

	/** The id of somebody else's order. */
	private const OTHER = '0123456789abcdef0123456789abcdef';

	/** @var OwnCopyFilesDisk */
	private $disk;

	protected function setUp(): void {
		$this->stands();
		$this->disk  = new OwnCopyFilesDisk();
		Check::$disk = $this->disk;
	}

	protected function tearDown(): void {
		Check::$disk = null;
		$this->falls();
	}

	/* ------------------------------------------------------------ helpers */

	/** Files of this site, each by its path below the folder of WordPress; they go with the case, and each folder made for them. The copy is shown their places only. */
	private function live( array $files ): void {
		foreach ( $files as $path => $text ) {
			$at = ABSPATH;
			foreach ( explode( '/', dirname( (string) $path ) ) as $name ) {
				$at .= '.' === $name ? '' : $name . '/';
				if ( ! is_dir( $at ) ) {
					$this->goes( $at );
					self::assertTrue( mkdir( $at ) );
				}
			}
			self::assertFileDoesNotExist( ABSPATH . $path );
			$this->goes( ABSPATH . $path );
			self::assertNotFalse( file_put_contents( ABSPATH . $path, $text ) );
			// Long ago, and each at another time.
			touch( ABSPATH . $path, 1700000000 + crc32( (string) $path ) % 1000000 );
			$this->disk->only[] = (string) $path;
		}
	}

	private function goes( string $path ): void {
		$this->undo[] = static fn() => AB_MCP_IT_Process::remove_tree( rtrim( $path, '/' ) );
	}

	/** A link of this site. */
	private function leads( string $path, string $to ): void {
		self::assertTrue( symlink( $to, ABSPATH . $path ) );
		$this->goes( ABSPATH . $path );
		$this->disk->only[] = $path;
	}

	/** A file or folder of this site has these rights, until the case is over. */
	private function rights( string $path, int $mode ): void {
		$was          = fileperms( ABSPATH . $path ) & 0777;
		$this->undo[] = static fn() => file_exists( ABSPATH . $path ) && chmod( ABSPATH . $path, $was );
		self::assertTrue( chmod( ABSPATH . $path, $mode ) );
	}

	/** An order at the step files. */
	private static function at_files( bool $with_rows = false ): array {
		$with_rows ? self::at_config_with_rows() : self::at_config();
		self::made();
		return Copy::state();
	}

	/** What the check counts. */
	private static function counted(): array {
		$walk = array( 'stack' => array( array( '', 0 ) ), 'bytes' => 0, 'files' => 0, 'closed' => 0, 'installations' => 0 );
		$said = Check::run( array( 'name' => 'staging', 'at' => array( 'tables' => 0, 'walk' => $walk ) ), INF );
		return array_diff_key( $said['at']['walk'], array( 'stack' => '' ) );
	}

	/** The order goes on with this worker for files, the one of its class unless named. Why it stops; no file of this site is another one then, but where the case changes some. */
	private static function step( ?callable $with = null, bool $changes = false ): string {
		$was  = self::files();
		$code = Copy::go_on( Copy::state()['id'], array( 'files' => $with ?? array( Files::class, 'run' ) ) )['code'];
		if ( ! $changes ) {
			self::assertSame( $was, self::files() );
		}
		return $code;
	}

	/** The worker of files, or $with, gets to its end: what it counted, as the check did. */
	private static function taken( ?callable $with = null, bool $changes = false ): array {
		self::assertSame( array( 'no_worker', 'report' ), array( self::step( $with, $changes ), Copy::state()['step'] ) );
		$figures = Copy::state()['figures']['files'];
		self::assertSame( array( 'files', 'bytes', 'closed', 'links', 'linked', 'changed', 'installations' ), array_keys( $figures ) );
		return $figures;
	}

	/** One entry or one piece a call, as its time is used up; $before is called with the order before each. */
	private static function slowly( ?callable $before = null, int &$calls = 0 ): callable {
		return static function ( array $order ) use ( $before, &$calls ): array {
			self::assertLessThan( 5000, ++$calls );
			null === $before || $before( $order );
			$said = Files::run( $order, 0.0 );
			self::assertMatchesRegularExpression( '/^[\x20-\x7e]+\z/', (string) json_encode( $said['at'], JSON_UNESCAPED_UNICODE ), 'JSON holds it, whatever a file is called' );
			return $said;
		};
	}

	private static function assertAsCounted( array $counted, array $figures ): void {
		$figures = array_intersect_key( $figures, $counted );
		ksort( $counted );
		ksort( $figures );
		self::assertSame( $counted, $figures, 'as many as the check counted' );
	}

	/** The files the copy has below a folder of it, and any link, each way in full, in order; but its wp-config.php. */
	private static function its( string $path = '' ): array {
		$names = array();
		clearstatcache();
		foreach ( (array) scandir( self::folder( '/' . $path ) ) as $name ) {
			$at = ltrim( "$path/$name", '/' );
			if ( in_array( $name, array( '.', '..' ), true ) || 'wp-config.php' === $at ) {
				continue;
			}
			$names[] = is_dir( self::folder( '/' . $at ) ) && ! is_link( self::folder( '/' . $at ) ) ? self::its( $at ) : array( $at );
		}
		$names = array_merge( array(), ...$names );
		sort( $names, SORT_STRING );
		return $names;
	}

	/** The copy has exactly these files, each with the bytes, the time and the rights it has here; its owner may always read and write. */
	private static function assertIts( array $paths ): void {
		sort( $paths, SORT_STRING );
		self::assertSame( $paths, self::its() );
		foreach ( $paths as $path ) {
			$own = ABSPATH . $path;
			$its = self::folder( '/' . $path );
			self::assertSame( array( sha1_file( $own ), filemtime( $own ), decoct( fileperms( $own ) & 0777 | 0600 ) ), array( sha1_file( $its ), filemtime( $its ), decoct( fileperms( $its ) & 0777 ) ), $path );
		}
	}

	private static function not_as_root(): void {
		if ( 0 === posix_geteuid() ) {
			self::markTestSkipped( 'This account may read and write everywhere.' );
		}
	}

	/* --------------------------------------------------------- the whole */

	public function testAWholeSiteIsCopiedAndItsFrontPageLoadsBehindTheGuard(): void {
		self::at_files( true );
		$counted = self::counted();
		$figures = self::taken();
		self::assertAsCounted( $counted, $figures );
		self::assertGreaterThan( 4000, $figures['files'] );
		self::assertSame( array( 0, 1, array( 'wp-content%2Fplugins%2Falphabridge-mcp' ), 0, 0 ), array( $figures['closed'], $figures['links'], $figures['linked'], $figures['changed'], $figures['installations'] ), 'the plugin is a link here' );
		$its = self::its();
		self::assertCount( $figures['files'], $its );
		self::assertIts( $its );
		// It keeps WordPress from leading on to the folder, for which the server of these sites gives no index.php.
		mkdir( self::folder( '/wp-content/mu-plugins' ) );
		copy( __DIR__ . '/support/own-copy-probe.php', self::folder( '/wp-content/mu-plugins/it-probe.php' ) );
		$front = self::ask( '/index.php', self::key() );
		self::assertSame( 200, $front['status'] );
		self::assertStringContainsString( '</html>', $front['body'] );
		self::assertStringContainsString( self::address() . '/staging/wp-includes/', $front['body'] );
		self::assertSame( array( 503, '' ), array_slice( array_values( self::ask( '/index.php' ) ), 0, 2 ) );
	}

	/** Some files and folders with everything that can be told apart of them. */
	private function some(): array {
		$files = array(
			'it-files/b.txt'          => 'b',
			'it-files/a.php'          => '<?php // a',
			'it-files/empty.txt'      => '',
			'it-files/.htaccess'      => '# nobody',
			'it-files/sub/index.html' => 'index',
			'it-files/sub/deep/x.jpg' => str_repeat( 'x', 70000 ),
			'it-files/sub.txt'        => 'beside',
			'it-files/zoo/z.bin'      => str_repeat( "\0z", 4600000 ),
			'it-last.txt'             => 'last',
		);
		$this->live( $files );
		$this->rights( 'it-files/a.php', 0640 );
		$this->rights( 'it-files/b.txt', 0444 );
		$this->rights( 'it-files/sub.txt', 0666 );
		$this->rights( 'it-files/zoo/z.bin', 0604 );
		$this->rights( 'it-files/sub/deep', 0555 );
		$this->rights( 'it-files/zoo', 0750 );
		mkdir( ABSPATH . 'it-files/none' );
		$this->disk->only[] = 'it-files/none';
		return array_keys( $files );
	}

	public function testWithItsTimeUsedUpEachCallGetsOnToTheSameEnd(): void {
		$files = $this->some();
		self::at_files();
		$counted = self::counted();
		$calls   = 0;
		$figures = self::taken( self::slowly( null, $calls ) );
		self::assertAsCounted( $counted, $figures );
		self::assertSame( array( count( $files ), 0, 0, array(), 0, 0 ), array_values( array_diff_key( $figures, array( 'bytes' => 0 ) ) ) );
		self::assertGreaterThan( count( $files ) + 6, $calls );
		self::assertDirectoryExists( self::folder( '/it-files/none' ), 'an empty folder too' );
		self::assertIts( $files );
		self::assertSame( array( '755', '755', '750' ), array_map( static fn( string $path ): string => decoct( fileperms( self::folder( $path ) ) & 0777 ), array( '/it-files/sub', '/it-files/sub/deep', '/it-files/zoo' ) ), 'its owner may always write there' );
	}

	public function testAPieceThatWasDoneAndNotStoredIsDoneOnceMoreWithoutATrace(): void {
		$files = $this->some();
		$id    = self::at_files()['id'];
		$left  = 0;
		self::taken( static function ( array $order ) use ( $id, &$left ): array {
			Files::run( $order, 0.0 );
			$folder = '/' . implode( '/', array_slice( $order['at']['way'] ?? array( '' ), 0, -1 ) );
			if ( is_dir( self::folder( $folder ) ) ) {
				// What a request that was killed leaves beside what it wrote.
				file_put_contents( self::folder( $folder . '/.ab-mcp-' . $id . '-' . bin2hex( random_bytes( 16 ) ) . '.jpg' ), 'half' );
				++$left;
			}
			return Files::run( $order, 0.0 );
		} );
		self::assertGreaterThan( count( $files ), $left );
		self::assertIts( $files );
	}

	public function testWhatIsThereAlreadyIsNotCopiedAgainButHasItsRights(): void {
		$files = $this->some();
		self::at_files();
		$inodes = static fn(): array => array_map( static fn( string $path ): int => (int) fileinode( self::folder( '/' . $path ) ), $files );
		$was    = array();
		self::taken( static function ( array $order ) use ( $inodes, &$was ): array {
			self::assertTrue( Files::run( $order, INF )['done'] );
			$was = $inodes();
			chmod( self::folder( '/it-files/a.php' ), 0666 );
			chmod( self::folder( '/it-files/zoo' ), 0777 );
			return Files::run( $order, INF );
		} );
		self::assertSame( $was, $inodes() );
		self::assertSame( 0750, fileperms( self::folder( '/it-files/zoo' ) ) & 0777 );
		self::assertIts( $files );
	}

	public function testWhatProtectsAFolderComesFirstIntoIt(): void {
		$names = array( '.a', '.htaccess', '0.txt', 'INDEX.html', 'a', 'index.php', 'sub/file', 'web.config' );
		$this->live( array_fill_keys( array_map( static fn( string $name ): string => 'it-files/' . $name, $names ), 'x' ) );
		self::at_files();
		$came = array();
		self::taken( self::slowly( static function () use ( &$came ): void {
			$now  = is_dir( self::folder( '/it-files' ) ) ? array_diff( (array) scandir( self::folder( '/it-files' ) ), array( '.', '..' ) ) : array();
			$came = array_merge( $came, array_diff( $now, $came ) );
		} ) );
		self::assertSame( array( '.htaccess', 'web.config', 'INDEX.html', 'index.php', '.a', '0.txt', 'a', 'sub' ), $came );
	}

	/* ------------------------------------------------- this site goes on */

	public function testWhatChangesOnThisSiteBetweenTwoPiecesMakesNoOtherFileStayAway(): void {
		$this->live( array_fill_keys( array_map( static fn( string $name ): string => "it-files/$name.txt", range( 'b', 'j' ) ), 'as it was' ) );
		$this->disk->only = array( 'it-files' );
		self::at_files();
		$changed = false;
		$figures = self::taken( self::slowly( static function ( array $order ) use ( &$changed ): void {
			if ( $changed || array( 'it-files', 'd.txt' ) !== ( $order['at']['way'] ?? null ) ) {
				return;
			}
			$changed = true;
			unlink( ABSPATH . 'it-files/d.txt' );
			unlink( ABSPATH . 'it-files/f.txt' );
			foreach ( array( 'a', 'd1', 'h', 'z' ) as $name ) {
				file_put_contents( ABSPATH . "it-files/$name.txt", 'as it is now' );
			}
		} ), true );
		self::assertTrue( $changed );
		self::assertSame( array_map( static fn( string $name ): string => "it-files/$name.txt", array( 'b', 'c', 'd', 'd1', 'e', 'g', 'h', 'i', 'j', 'z' ) ), self::its() );
		self::assertSame( array( 'as it was', 'as it is now', 'as it is now' ), array_map( static fn( string $name ): string => (string) file_get_contents( self::folder( "/it-files/$name.txt" ) ), array( 'd', 'd1', 'h' ) ) );
		self::assertSame( array( 10, 0 ), array( $figures['files'], $figures['closed'] ) );
	}

	/** A folder on the way is gone, a file, or a link by the next piece: nothing more comes out of it. */
	#[TestWith( array( 'gone' ) )]
	#[TestWith( array( 'a file' ) )]
	#[TestWith( array( 'a link' ) )]
	public function testAFolderThatIsNoneAnyMoreIsLeftAndTheRestGoesOn( string $what ): void {
		$this->live( array( 'it-files/sub/a.txt' => 'a', 'it-files/sub/b.txt' => 'b', 'it-files/z.txt' => 'z' ) );
		$this->disk->only = array( 'it-files' );
		$elsewhere        = AB_MCP_IT_Process::temp_dir();
		$this->undo[]     = static fn() => AB_MCP_IT_Process::remove_tree( $elsewhere );
		file_put_contents( $elsewhere . '/c.txt', 'not of this site' );
		self::at_files();
		$figures = self::taken( self::slowly( static function ( array $order ) use ( $what, $elsewhere ): void {
			if ( array( 'it-files', 'sub', 'a.txt' ) === ( $order['at']['way'] ?? null ) && is_dir( ABSPATH . 'it-files/sub' ) && ! is_link( ABSPATH . 'it-files/sub' ) ) {
				AB_MCP_IT_Process::remove_tree( ABSPATH . 'it-files/sub' );
				'a file' !== $what || file_put_contents( ABSPATH . 'it-files/sub', 'x' );
				'a link' !== $what || symlink( $elsewhere, ABSPATH . 'it-files/sub' );
			}
		} ), true );
		self::assertSame( array( 'it-files/sub/a.txt', 'it-files/z.txt' ), self::its() );
		self::assertSame( array( 2, 0 ), array( $figures['files'], $figures['closed'] ) );
	}

	/* ------------------------------------------------------ what goes along */

	public function testTheFolderOfTheCopyAndAnAbandonedOneStayAway(): void {
		$this->live( array(
			'staging-2/wp-config.php' => "<?php\ndefine( '" . Dir::MARK . "', '" . self::OTHER . "' );\n",
			'staging-2/readme.html'   => 'an abandoned one',
			'it-other/wp-config.php'  => "<?php\ndefine( 'OTHER', '" . self::OTHER . "' );\n",
			'it-other/file.txt'       => 'goes',
			'it-other/staging/x.txt'  => 'goes too',
		) );
		$this->disk->only[] = 'staging';
		self::at_files();
		$counted = self::counted();
		$figures = self::taken();
		self::assertAsCounted( $counted, $figures );
		self::assertIts( array( 'it-other/file.txt', 'it-other/staging/x.txt' ) );
		self::assertSame( 0, $figures['installations'] );
	}

	public function testWhatStaysAwayAndWhatGoesByTheSameNameInAPlugin(): void {
		$root    = array( '.htaccess', 'web.config', '.user.ini', 'php.ini', 'wordfence-waf.php', '.env', '.env.local', '.git/config', '.svn/entries', '.hg/store', 'debug.log', 'error_log', 'php_errorlog', 'dump.sql', 'dump.SQL.gz', 'dump.sql.zip', 'site.wpress', 'site.jpa', 'wp-config.php.bak', '.wp-config.php.swp', 'WP-Config.old' );
		$content = array( 'maintenance.php', 'Fatal-Error-Handler.php', 'debug.log', 'error_log', 'php_errorlog', 'cache/x', 'upgrade/x', 'backups-of-may/x', 'uploads/wc-logs/x', 'uploads/forminator/x', 'uploads/ab-mcp-undo/x' );
		$stay    = array_merge( $root, array_map( static fn( string $path ): string => "wp-content/$path", $content ), array( 'it-files/wp-config.php', 'it-files/deep/wp-config-old.php' ) );
		$plugin  = array_map( static fn( string $path ): string => "wp-content/plugins/it-plugin/$path", array_merge( $root, $content, array( 'wp-config.php', 'wp-admin/setup-config.php' ) ) );
		$go      = array_merge( array_unique( $plugin ), array( 'it-files/.htaccess', 'it-files/debug.log', 'it-files/dump.sql', 'it-files/.env', '.well-known/x', 'wp-content/uploads/debug.txt' ) );
		$this->live( array_fill_keys( array_merge( $stay, $go ), 'x' ) );
		$this->disk->only = array_merge( $this->disk->only, array( 'wp-config.php', 'wp-config-sample.php', 'wp-admin/setup-config.php', 'wp-admin/index.php' ) );
		self::at_files();
		$counted = self::counted();
		$figures = self::taken();
		self::assertAsCounted( $counted, $figures );
		self::assertIts( array_merge( $go, array( 'wp-config-sample.php', 'wp-admin/index.php' ) ) );
		self::assertSame( array( 0, 0, 0 ), array( $figures['closed'], $figures['links'], $figures['installations'] ) );
	}

	public function testALinkIsNeitherFollowedNorMade(): void {
		$elsewhere    = AB_MCP_IT_Process::temp_dir();
		$this->undo[] = static fn() => AB_MCP_IT_Process::remove_tree( $elsewhere );
		mkdir( $elsewhere . '/folder' );
		file_put_contents( $elsewhere . '/folder/secret.txt', 'not of this site' );
		$this->live( array( 'it-files/a.txt' => 'a' ) );
		$this->leads( 'it-files/file ä', $elsewhere . '/folder/secret.txt' );
		$this->leads( 'it-files/folder', $elsewhere . '/folder' );
		$this->leads( 'it-files/nowhere', $elsewhere . '/nowhere' );
		$this->leads( 'wp-content/cache', $elsewhere . '/folder' );
		self::at_files();
		$figures = self::taken();
		self::assertIts( array( 'it-files/a.txt' ) );
		self::assertSame( array( 1, 3, array( 'it-files%2Ffile%20%C3%A4', 'it-files%2Ffolder', 'it-files%2Fnowhere' ) ), array( $figures['files'], $figures['links'], $figures['linked'] ) );
	}

	public function testWhatDoesNotReadStaysAwayAndIsCounted(): void {
		self::not_as_root();
		$this->live( array_fill_keys( array( 'it-files/a.txt', 'it-files/closed.txt', 'it-files/folder/x.txt', 'it-files/names/x.txt', 'it-files/guarded/.htaccess', 'it-files/guarded/x.txt', 'it-files/iis/web.config', 'it-files/linked/x.txt', 'it-files/z.txt' ), 'x' ) );
		$this->leads( 'it-files/linked/.htaccess', ABSPATH . 'it-files/a.txt' );
		$this->rights( 'it-files/closed.txt', 0 );
		$this->rights( 'it-files/folder', 0 );
		$this->rights( 'it-files/names', 0444 );
		$this->rights( 'it-files/guarded/.htaccess', 0200 );
		$this->rights( 'it-files/iis/web.config', 0 );
		self::at_files();
		$counted = self::counted();
		$figures = self::taken();
		self::assertSame( array( 'bytes' => 2, 'files' => 2, 'closed' => 6, 'installations' => 0 ), $counted );
		self::assertAsCounted( $counted, $figures );
		self::assertIts( array( 'it-files/a.txt', 'it-files/z.txt' ) );
	}

	public function testAnotherWordPressStaysAwayAsAWhole(): void {
		$shop = static fn( string $at ): array => array( "$at/wp-load.php" => 'x', "$at/wp-includes/version.php" => 'x', "$at/wp-config.php" => 'its password', "$at/wp-content/plugins/p/p.php" => 'x' );
		$this->live( $shop( 'it-shop' ) + $shop( 'wp-content/it-shop' ) + $shop( 'wp-content/backups-it' ) + array( 'it-next/wp-load.php' => 'goes' ) );
		self::at_files();
		$counted = self::counted();
		$figures = self::taken();
		self::assertSame( array( 'bytes' => 4, 'files' => 1, 'closed' => 0, 'installations' => 3 ), $counted );
		self::assertAsCounted( $counted, $figures );
		self::assertIts( array( 'it-next/wp-load.php' ) );
	}

	public function testEveryNameComesAlong(): void {
		$names = array( 'ä ö.txt', ' first', 'it\'s "quoted".txt', "two\nlines.txt", '%41.txt', '100%.txt', '#?&.txt', '$a {$b}.php', '-rf', '0' );
		if ( false !== @file_put_contents( ABSPATH . "it-\xff", '' ) ) {
			unlink( ABSPATH . "it-\xff" );
			$names[] = "\xff\xfe.jpg";
		}
		$all = array();
		foreach ( $names as $name ) {
			$all[] = "it-files/$name";
			$all[] = "it-files/in $name/$name";
		}
		$this->live( array_fill_keys( $all, 'x' ) );
		self::at_files();
		self::assertSame( count( $all ), self::taken( self::slowly() )['files'] );
		self::assertIts( $all );
	}

	/** Names this disk may refuse, which another one has: a link, a folder that does not read, and what is gone again. */
	public function testANameThatIsNoTextIsNoReasonToStop(): void {
		$this->live( array( 'it-files/a.txt' => 'a' ) );
		$this->disk->more = array( "it-\xff\xfe" => 0120755, "it-\x80" => 0040755, "\xc3(" => 0120755 );
		self::at_files();
		$figures = self::taken( self::slowly() );
		self::assertSame( array( 1, 1, 2, array( 'it-%FF%FE', '%C3%28' ) ), array( $figures['files'], $figures['closed'], $figures['links'], $figures['linked'] ) );
	}

	/* -------------------------------------------------------- large files */

	public function testALargeFileComesInPiecesOfLittleMemory(): void {
		$this->live( array( 'it-files/a.txt' => 'a', 'it-files/film.mp4' => '', 'it-files/z.txt' => 'z' ) );
		$film = ABSPATH . 'it-files/film.mp4';
		$file = fopen( $film, 'wb' );
		for ( $n = 0; $n < 300; $n++ ) {
			fwrite( $file, str_repeat( hash( 'sha256', "$n", true ), 32768 ) );
		}
		fclose( $file );
		self::at_files();
		$calls = 0;
		$most  = 0;
		$beside = static fn(): array => (array) glob( self::folder( '/it-files/.ab-mcp-*' ) );
		self::taken( static function ( array $order ) use ( &$calls, &$most, $beside ): array {
			++$calls;
			if ( 20 === $calls ) {
				// A request that was killed: it wrote more than is stored.
				Files::run( $order, 0.0 );
				self::assertCount( 1, $beside() );
				self::assertGreaterThan( $order['at']['part']['at'], filesize( $beside()[0] ) );
				self::assertSame( 0600, fileperms( $beside()[0] ) & 0777, 'nobody else reads it before it is whole' );
				self::assertFileDoesNotExist( self::folder( '/it-files/film.mp4' ) );
			}
			if ( 40 === $calls ) {
				// Somebody cleaned up: it begins again.
				unlink( $beside()[0] );
			}
			memory_reset_peak_usage();
			$has  = memory_get_usage();
			$said = Files::run( $order, 0.0 );
			$most = max( $most, memory_get_peak_usage() - $has );
			return $said;
		} );
		self::assertGreaterThan( 75 + 20, $calls );
		self::assertLessThan( 140, $calls );
		self::assertGreaterThan( 0, $most );
		self::assertLessThan( 16 * 1024 ** 2, $most );
		self::assertIts( array( 'it-files/a.txt', 'it-files/film.mp4', 'it-files/z.txt' ) );
	}

	public function testALargeFileThatChangesBeginsAgainAndOneThatAlwaysGrowsComesToAnEnd(): void {
		$this->live( array( 'it-files/grows.log.txt' => str_repeat( 'x', 9000000 ), 'it-files/once.bin' => str_repeat( 'a', 9000000 ), 'it-files/shrinks.bin' => str_repeat( 's', 9000000 ) ) );
		self::at_files();
		$once    = false;
		$figures = self::taken( self::slowly( static function ( array $order ) use ( &$once ): void {
			$path = $order['at']['part']['path'] ?? '';
			if ( 'it-files%2Fgrows.log.txt' === $path ) {
				file_put_contents( ABSPATH . 'it-files/grows.log.txt', str_repeat( 'y', 100000 ), FILE_APPEND );
			}
			if ( 'it-files%2Fonce.bin' === $path && ! $once ) {
				$once = true;
				file_put_contents( ABSPATH . 'it-files/once.bin', str_repeat( 'b', 9000001 ) );
			}
			if ( 'it-files%2Fshrinks.bin' === $path ) {
				clearstatcache();
				file_put_contents( ABSPATH . 'it-files/shrinks.bin', str_repeat( 's', (int) max( 10, filesize( ABSPATH . 'it-files/shrinks.bin' ) - 1500000 ) ) );
			}
		} ), true );
		self::assertSame( array( 3, 2 ), array( $figures['files'], $figures['changed'] ) );
		self::assertSame( array( 'it-files/grows.log.txt', 'it-files/once.bin', 'it-files/shrinks.bin' ), self::its() );
		self::assertTrue( str_repeat( 'b', 9000001 ) === file_get_contents( self::folder( '/it-files/once.bin' ) ) );
		clearstatcache();
		$grown = (int) filesize( self::folder( '/it-files/grows.log.txt' ) );
		self::assertGreaterThan( 9000000, $grown );
		self::assertLessThan( filesize( ABSPATH . 'it-files/grows.log.txt' ), $grown );
		self::assertSame( $figures['bytes'], $grown + 9000001 + filesize( self::folder( '/it-files/shrinks.bin' ) ) );
	}

	/** Between two pieces of a large file another one comes before it, or it is gone itself. */
	public function testWhatComesBetweenTwoPiecesOfALargeFileLeavesNothingBehind(): void {
		$this->live( array( 'it-files/a.txt' => 'a', 'it-files/film.mp4' => str_repeat( 'x', 9000000 ), 'it-files/gone.mp4' => str_repeat( 'y', 9000000 ) ) );
		$this->disk->only = array( 'it-files' );
		self::at_files();
		self::taken( self::slowly( static function ( array $order ): void {
			$path = $order['at']['part']['path'] ?? '';
			if ( 'it-files%2Ffilm.mp4' === $path && ! file_exists( ABSPATH . 'it-files/b.txt' ) ) {
				file_put_contents( ABSPATH . 'it-files/b.txt', 'b' );
			}
			if ( 'it-files%2Fgone.mp4' === $path && file_exists( ABSPATH . 'it-files/gone.mp4' ) ) {
				unlink( ABSPATH . 'it-files/gone.mp4' );
			}
		} ), true );
		self::assertIts( array( 'it-files/a.txt', 'it-files/b.txt', 'it-files/film.mp4' ) );
	}

	/* --------------------------------------------------- where it may not go on */

	public function testAFolderThatBecomesALinkToThisSiteIsNotWrittenInto(): void {
		$this->live( array( 'it-files/sub/a.txt' => 'a', 'it-files/sub/b.txt' => 'b', 'it-target/keep.txt' => 'of this site' ) );
		$this->disk->only = array( 'it-files' );
		self::at_files();
		$code = self::step( self::slowly( static function ( array $order ): void {
			if ( array( 'it-files', 'sub', 'a.txt' ) === ( $order['at']['way'] ?? null ) && ! is_link( self::folder( '/it-files/sub' ) ) ) {
				AB_MCP_IT_Process::remove_tree( self::folder( '/it-files/sub' ) );
				symlink( ABSPATH . 'it-target', self::folder( '/it-files/sub' ) );
			}
		} ) );
		self::assertSame( array( 'outside', array( 'it-files', 'sub', 'a.txt' ) ), array( $code, Copy::state()['at']['way'] ) );
		self::assertSame( array( '.', '..', 'keep.txt' ), scandir( ABSPATH . 'it-target' ) );
	}

	#[TestWith( array( 'symlink', 'outside' ) )]
	#[TestWith( array( 'link', 'file' ) )]
	public function testAPlaceOfALargeFileThatBecomesALinkIsNotWrittenInto( string $link, string $says ): void {
		$this->live( array( 'it-files/film.mp4' => str_repeat( 'x', 9000000 ), 'it-target.txt' => str_repeat( 'of this site', 800000 ) ) );
		$this->disk->only = array( 'it-files' );
		self::at_files();
		$code = self::step( self::slowly( static function ( array $order ) use ( $link ): void {
			if ( isset( $order['at']['part'] ) ) {
				$beside = self::folder( '/it-files/' . $order['at']['part']['beside'] );
				unlink( $beside );
				$link( ABSPATH . 'it-target.txt', $beside );
			}
		} ) );
		self::assertSame( $says, $code );
		self::assertSame( sha1( str_repeat( 'of this site', 800000 ) ), sha1_file( ABSPATH . 'it-target.txt' ) );
	}

	/** Its end would be the end of all, with the rest of the site not there. */
	public function testWhereTheFolderOfThisSiteDoesNotReadTheOrderStops(): void {
		$this->live( array( 'it-files/a.txt' => 'a' ) );
		self::at_files();
		$code = self::step( self::slowly( function ( array $order ): void {
			$this->disk->shut = array() !== ( $order['at']['way'] ?? array() );
		} ) );
		self::assertSame( 'unread', $code );
	}

	public function testWithoutTheLockOrTheBadgeNothingIsWritten(): void {
		$this->live( array( 'it-files/a.txt' => 'a', 'it-files/b.txt' => 'b' ) );
		$order = self::at_files();
		self::assertSame( 'lost', Files::run( $order, INF )['code'] );
		self::assertSame( array(), self::its() );
		$code = self::step( self::slowly( static function ( array $order ): void {
			if ( array( 'it-files', 'a.txt' ) === ( $order['at']['way'] ?? null ) ) {
				file_put_contents( self::folder( '/wp-config.php' ), "<?php\ndefine( '" . Dir::MARK . "', '" . self::OTHER . "' );\n" );
			}
		} ) );
		self::assertSame( 'not_ours', $code );
		self::assertSame( array( 'it-files/a.txt' ), self::its() );
	}

	public function testWithoutRoomTheOrderStopsAndGoesOnWhereItStood(): void {
		$files = array( 'it-files/a.txt', 'it-files/film.mp4', 'it-files/z.txt' );
		$this->live( array( $files[0] => 'a', $files[1] => str_repeat( 'x', 9000000 ), $files[2] => 'z' ) );
		self::at_files();
		$code = self::step( self::slowly( function ( array $order ): void {
			$this->disk->free = isset( $order['at']['part'] ) ? 1000 : null;
		} ) );
		self::assertSame( array( 'disk', array( 'it-files', 'a.txt' ) ), array( $code, Copy::state()['at']['way'] ) );
		self::assertIts( array( 'it-files/a.txt' ) );
		$this->disk->free = null;
		self::assertSame( 3, self::taken()['files'] );
		self::assertIts( $files );
	}

	public function testWhereTheServerLetsNothingBeWrittenTheOrderStopsWithNoHalfFile(): void {
		self::not_as_root();
		$this->live( array( 'it-files/a.txt' => 'a', 'it-z.txt' => 'z' ) );
		self::at_files();
		$mode         = fileperms( self::folder() ) & 0777;
		$this->undo[] = $open = static fn() => chmod( self::folder(), $mode );
		chmod( self::folder(), 0555 );
		self::assertSame( 'folder', self::step() );
		$open();
		mkdir( self::folder( '/it-files' ) );
		chmod( self::folder(), 0555 );
		self::assertSame( 'file', self::step() );
		self::assertSame( array( 'it-files/a.txt' ), self::its() );
		$open();
		self::assertSame( 2, self::taken()['files'] );
		self::assertIts( array( 'it-files/a.txt', 'it-z.txt' ) );
	}

	/** The server cuts a file where the account may write no more. */
	public function testAFileThatComesOutShortIsNotKept(): void {
		if ( ! function_exists( 'posix_setrlimit' ) || ! function_exists( 'pcntl_signal' ) ) {
			self::markTestSkipped( 'PHP sets no limits here.' );
		}
		$this->live( array( 'it-files/a.txt' => 'a', 'it-files/b.bin' => str_repeat( 'b', 9000000 ) ) );
		self::at_files();
		$limits = posix_getrlimit();
		list( $soft, $hard ) = array_map( static fn( string $name ): int => is_numeric( $limits[ $name ] ) ? (int) $limits[ $name ] : POSIX_RLIMIT_INFINITY, array( 'soft filesize', 'hard filesize' ) );
		pcntl_signal( SIGXFSZ, SIG_IGN );
		$code = self::step( static function ( array $order ) use ( $soft, $hard ): array {
			self::assertTrue( posix_setrlimit( POSIX_RLIMIT_FSIZE, 6000000, $hard ) );
			try {
				return Files::run( $order, INF );
			} finally {
				posix_setrlimit( POSIX_RLIMIT_FSIZE, $soft, $hard );
			}
		} );
		pcntl_signal( SIGXFSZ, SIG_DFL );
		self::assertSame( 'file', $code );
		self::assertIts( array( 'it-files/a.txt' ) );
		self::assertSame( 2, self::taken()['files'] );
		self::assertIts( array( 'it-files/a.txt', 'it-files/b.bin' ) );
	}
}
