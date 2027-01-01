<?php
/**
 * The folder of a staging copy this site makes of itself and its
 * wp-config.php, on two real folders, a real database and over HTTP
 * (AB_MCP_Own_Copy_Dir, AB_MCP_Own_Copy_Config): nobody but this site comes
 * in until the copy is ready, it runs with its own tables and its own keys,
 * and no file of this site changes.
 *
 * Secrets are compared as true or false only, so no message shows one. What
 * a single line says: tests/OwnCopyConfigTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Process;
use AB_MCP_IT_Sites;
use AB_MCP_Own_Copy as Copy;
use AB_MCP_Own_Copy_Config as Config;
use AB_MCP_Own_Copy_Db as Db;
use AB_MCP_Own_Copy_Dir as Dir;
use mysqli;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use WP_Session_Tokens;

require_once __DIR__ . '/support/trait-own-copy-helpers.php';
require_once AB_MCP_DIR . 'includes/copy/class-own-copy-config.php';

final class OwnCopyConfigTest extends TestCase {

	use OwnCopyHelpers {
		setUp as private begins;
		tearDown as private ends;
	}

	/** The id of somebody else's order. */
	private const OTHER = '0123456789abcdef0123456789abcdef';

	/** A password with everything a text in PHP could trip over. */
	private const PASSWORD = "it'\\' \\\\ \$x {\$y} ?> <?php \"ä\" ü\\";

	/** @var array<string,string> The files of this site before the case. */
	private $files = array();

	/* ------------------------------------------------------------ helpers */

	protected function setUp(): void {
		self::assertFalse( file_exists( self::folder() ) || is_link( self::folder() ), 'no folder stands yet' );
		$this->begins();
		$this->files = self::files();
	}

	/** Whatever a case does: no file of this site is another one afterwards. */
	protected function tearDown(): void {
		$this->ends();
		AB_MCP_IT_Process::remove_tree( AB_MCP_IT_Sites::docroot( 'a' ) . '/staging' );
		self::assertSame( array(), array_diff_assoc( $this->files, self::files() ) + array_diff_assoc( self::files(), $this->files ) );
	}

	private static function folder( string $path = '' ): string {
		return ABSPATH . 'staging' . $path;
	}

	/** Each file of this site by its bytes, or by what would change with them. */
	private static function files(): array {
		clearstatcache();
		$files = array();
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( ABSPATH, RecursiveDirectoryIterator::SKIP_DOTS ) ) as $path => $file ) {
			if ( 0 !== strpos( $path, self::folder( '/' ) ) ) {
				$files[ $path ] = $file->isLink() ? readlink( $path ) : ( 'wp-config.php' === $file->getFilename() ? sha1_file( $path ) : $file->getSize() . ' ' . $file->getMTime() ) . ' ' . $file->getPerms();
			}
		}
		return $files;
	}

	/** An order at the step config; its copy has its badge and no other table. */
	private static function at_config(): array {
		self::at_tables();
		$done = static fn(): array => array( 'done' => true, 'at' => array(), 'code' => '' );
		self::go( static function ( array $order ) use ( $done ): array {
			self::assertSame( '', ( new Db( $order ) )->take() );
			return $done();
		}, $done );
		self::assertSame( array( 'config', array() ), array( Copy::state()['step'], Copy::state()['at'] ) );
		return Copy::state();
	}

	/** An order at the step config; its copy has every row. */
	private static function at_config_with_rows(): array {
		self::at_rows();
		self::copied();
		return Copy::state();
	}

	/** The order goes on with this worker for config, the one of its class unless named. Why it stops. */
	private static function config( ?callable $with = null ): string {
		return Copy::go_on( Copy::state()['id'], array( 'config' => $with ?? array( Config::class, 'run' ) ) )['code'];
	}

	/** The worker of config gets to its end: what it counted. */
	private static function made(): array {
		self::assertSame( array( 'no_worker', 'files' ), array( self::config(), Copy::state()['step'] ) );
		return Copy::state()['figures']['config'];
	}

	/** The same in a process that has the constants of the wp-config.php this site has now. */
	private static function in_process(): array {
		$plan = array(
			'require' => array( __DIR__ . '/support/class-it-own-copy.php' ),
			'calls'   => array( array( 'call' => 'AB_MCP_IT_Own_Copy::config', 'as' => 'said', 'expect' => 'result' ) ),
		);
		return AB_MCP_IT_Process::calls( 'a', $plan )['results']['said'];
	}

	/** What $run gives under the lock, called with the order. */
	private static function locked( callable $run ) {
		$said = null;
		self::assertSame( 'enough', self::config( static function ( array $order ) use ( $run, &$said ): array {
			$said = $run( $order );
			return array( 'done' => false, 'at' => $order['at'], 'code' => 'enough' );
		} ) );
		return $said;
	}

	/** The bytes of the wp-config.php of the copy, by their hash. */
	private static function its_file(): string {
		return (string) sha1_file( self::folder( '/wp-config.php' ) );
	}

	/** This site has another wp-config.php, and afterwards its own again. */
	private function own_config( callable $change ): void {
		$file         = ABSPATH . 'wp-config.php';
		$text         = (string) file_get_contents( $file );
		$at           = (int) filemtime( $file );
		$this->undo[] = static function () use ( $file, $text, $at ): void {
			file_put_contents( $file, $text );
			touch( $file, $at );
		};
		$new = $change( $text );
		self::assertTrue( $new !== $text, 'the case changes it' );
		file_put_contents( $file, $new );
	}

	/** Lines at the top of the wp-config.php of this site, instead of those that define the same. */
	private static function with_lines( array $values, string $more = '' ): callable {
		return static function ( string $text ) use ( $values, $more ): string {
			foreach ( $values as $name => $value ) {
				$text = (string) preg_replace( "/^define\( '$name', .*\n/m", '', $text );
				$more = "define( '$name', " . var_export( $value, true ) . " );\n" . $more;
			}
			return (string) preg_replace_callback( '/^<\?php\n/', static fn(): string => "<?php\n" . $more, $text );
		};
	}

	/** A file of this site that is gone afterwards. */
	private function file( string $path, string $text ): void {
		self::assertFileDoesNotExist( $path );
		file_put_contents( $path, $text );
		$this->undo[] = static fn() => unlink( $path );
	}

	/** WordPress itself in the folder of the copy, and a must-use plugin that says what it runs with. */
	private static function core( string $content = 'wp-content' ): void {
		foreach ( (array) glob( ABSPATH . '*.php' ) as $file ) {
			if ( 'wp-config.php' !== basename( $file ) ) {
				copy( $file, self::folder( '/' . basename( $file ) ) );
			}
		}
		// Its own, as its files ask for the folder above them.
		exec( 'cp -R ' . escapeshellarg( ABSPATH . 'wp-admin' ) . ' ' . escapeshellarg( self::folder( '/wp-admin' ) ), $out, $failed );
		self::assertSame( 0, $failed );
		symlink( ABSPATH . 'wp-includes', self::folder( '/wp-includes' ) );
		mkdir( self::folder( "/$content/mu-plugins" ), 0755, true );
		symlink( WP_CONTENT_DIR . '/themes', self::folder( "/$content/themes" ) );
		copy( __DIR__ . '/support/own-copy-probe.php', self::folder( "/$content/mu-plugins/it-probe.php" ) );
	}

	/** An answer of the copy. */
	private static function ask( string $path, array $headers = array(), ?array $body = null ): array {
		$said = wp_remote_request( self::address() . '/staging' . $path, array( 'method' => null === $body ? 'GET' : 'POST', 'headers' => $headers, 'body' => $body, 'redirection' => 0, 'timeout' => 60 ) );
		self::assertIsArray( $said, $path );
		return array(
			'status'  => wp_remote_retrieve_response_code( $said ),
			'body'    => (string) wp_remote_retrieve_body( $said ),
			'headers' => wp_remote_retrieve_headers( $said )->getAll(),
		);
	}

	/** What the copy says it runs with. */
	private static function probe( array $headers = array(), string $constants = '', ?array $body = null ): array {
		$said = self::ask( '/index.php?it_probe=1&constants=' . $constants, $headers, $body );
		self::assertSame( 200, $said['status'] );
		$all = json_decode( $said['body'], true );
		self::assertIsArray( $all, 'the copy answers with what it runs with' );
		return $all + array( 'cache' => $said['headers']['cache-control'] ?? '' );
	}

	/** The header this site comes in with. */
	private static function key(): array {
		return array( Config::HEADER => Config::key( Copy::state() ) );
	}

	/** An account of the database with PASSWORD, for the database of this site. */
	private function account(): void {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		// A server that began without its accounts has none until it reads them.
		$wpdb->query( 'FLUSH PRIVILEGES' );
		$wpdb->suppress_errors( $quiet );
		foreach ( array( '%', 'localhost' ) as $from ) {
			self::assertTrue( false !== $wpdb->query( "CREATE USER 'it_copy'@'$from' IDENTIFIED BY '" . $wpdb->_real_escape( self::PASSWORD ) . "'" ), 'the account is made' ); // phpcs:ignore WordPress.DB -- escaped here, without the placeholders of wpdb.
			$this->undo[] = static fn() => self::sql( "DROP USER 'it_copy'@'$from'" );
			self::sql( 'GRANT ALL ON `' . DB_NAME . "`.* TO 'it_copy'@'$from'" );
		}
		self::assertTrue( self::connects( self::PASSWORD ) );
		self::assertFalse( self::connects( self::PASSWORD . 'x' ), 'the server asks for the password' );
	}

	private static function connects( string $password ): bool {
		list( $host, $port, $socket ) = $GLOBALS['wpdb']->parse_db_host( DB_HOST );
		return @( new mysqli() )->real_connect( $host, 'it_copy', $password, DB_NAME, $port, $socket );
	}

	/* --------------------------------------------------------- the folder */

	public function testTheFolderIsMadeAndHoldsItsSettingsAndNothingElse(): void {
		self::at_config();
		$mode         = fileperms( ABSPATH . 'wp-config.php' ) & 0777;
		$this->undo[] = static fn() => chmod( ABSPATH . 'wp-config.php', $mode );
		chmod( ABSPATH . 'wp-config.php', 0640 );
		$pieces = array();
		self::config( static function ( array $order ) use ( &$pieces ): array {
			$pieces[] = array( $order['at'], is_dir( self::folder() ) );
			return Config::run( $order );
		} );
		self::assertSame( array( array( array(), false ), array( array( 'making' => true ), false ) ), $pieces, 'it is stored that the folder is about to be made, then it is made' );
		self::assertSame( 'files', Copy::state()['step'] );
		self::assertSame( array( '.', '..', 'wp-config.php' ), scandir( self::folder() ) );
		self::assertSame( 0640, fileperms( self::folder( '/wp-config.php' ) ) & 0777, 'as open as the one of this site' );
		self::assertSame( fileperms( ABSPATH ) & 0777, fileperms( self::folder() ) & 0777 );
		self::assertTrue( ( new Dir( Copy::state() ) )->owns() );
	}

	/** What has the name already stays as it is: nothing in it, nothing it leads to. */
	#[TestWith( array( 'a folder with a file' ) )]
	#[TestWith( array( 'an empty folder' ) )]
	#[TestWith( array( 'a file' ) )]
	#[TestWith( array( 'a link to an empty folder' ) )]
	#[TestWith( array( 'a link to this site' ) )]
	#[TestWith( array( 'a link to nowhere' ) )]
	#[TestWith( array( 'the folder of another order' ) )]
	public function testWhatHasTheNameAlreadyIsNotTouched( string $what ): void {
		self::at_config();
		$empty        = AB_MCP_IT_Process::temp_dir();
		$this->undo[] = static fn() => rmdir( $empty );
		$links        = array(
			'a link to an empty folder' => $empty,
			'a link to this site'       => rtrim( ABSPATH, '/' ),
			'a link to nowhere'         => $empty . '/nowhere',
		);
		if ( isset( $links[ $what ] ) ) {
			symlink( $links[ $what ], self::folder() );
			$this->undo[] = static fn() => unlink( self::folder() );
		} elseif ( 'a file' === $what ) {
			file_put_contents( self::folder(), 'mine' );
		} else {
			mkdir( self::folder() );
			if ( 'an empty folder' !== $what ) {
				file_put_contents( self::folder( '/wp-config.php' ), 'a folder with a file' === $what ? 'mine' : "<?php\ndefine( '" . Dir::MARK . "', '" . self::OTHER . "' );\n" );
			}
		}
		$all = static fn(): array => array( lstat( self::folder() )['ino'], is_link( self::folder() ) ? readlink( self::folder() ) : ( is_dir( self::folder() ) ? array_map( static fn( string $name ): string => $name . ( '.' === $name[0] ? '' : file_get_contents( self::folder( "/$name" ) ) ), scandir( self::folder() ) ) : file_get_contents( self::folder() ) ) );
		$was = $all();
		self::assertSame( 'folder_there', self::config() );
		// Somebody came while this order was about to make its own.
		if ( 'an empty folder' !== $what ) {
			self::assertSame( 'folder_there', self::config( static fn( array $order ): array => Config::run( array( 'at' => array( 'making' => true ) ) + $order ) ) );
			self::assertSame( array(), Copy::state()['at'], 'it is not about to make one any more' );
		}
		clearstatcache();
		self::assertSame( $was, $all() );
		self::assertSame( array( '.', '..' ), scandir( $empty ) );
	}

	/** A name that is none of a copy: the folder of WordPress, one above it, one of its own. */
	public function testAnotherFolderThanThatOfACopyIsRefused(): void {
		self::at_config();
		$text = "<?php\ndefine( '" . Dir::MARK . "', '" . Copy::state()['id'] . "' );\n";
		foreach ( array( '', '.', '..', '/', './staging', 'staging/..', 'wp-content', "staging\n", 'Staging', 'staging-1' ) as $name ) {
			$said = self::locked( static function ( array $order ) use ( $name, $text ): array {
				$dir = new Dir( array( 'name' => $name ) + $order );
				return array( $dir->take(), $dir->put( 'wp-config.php', $text, 0600 ), $dir->put( 'x.php', 'x', 0600 ), $dir->owns() );
			} );
			self::assertSame( array( 'outside', 'outside', 'outside', false ), $said, $name );
		}
		self::assertFalse( file_exists( self::folder() ) );
	}

	public function testNothingIsWrittenPastTheFolderOfTheCopy(): void {
		self::at_config();
		self::made();
		$its = self::its_file();
		mkdir( self::folder( '/sub' ) );
		symlink( WP_CONTENT_DIR, self::folder( '/wp-content' ) );
		symlink( ABSPATH . 'wp-config.php', self::folder( '/link.php' ) );
		symlink( ABSPATH . 'it-new.php', self::folder( '/new.php' ) );
		$put = static fn( string $path, string $bytes = 'x' ): string => Copy::go_on( Copy::state()['id'], array( 'files' => static function ( array $order ) use ( $path, $bytes ): array {
			return array( 'done' => false, 'at' => array(), 'code' => ( new Dir( $order ) )->put( $path, $bytes, 0644 ) ?: 'done' );
		} ) )['code'];
		foreach ( array( '../wp-config.php', '../staging/x.php', 'sub/../../index.php', '/x.php', ABSPATH . 'index.php', 'sub//x.php', './x.php', 'sub', 'none/x.php', 'wp-content/index.php', 'wp-content/new.php', 'link.php', 'new.php', '..\\x.php', "x.php\0", '', 'wp-config.php', 'WP-Config.php' ) as $path ) {
			self::assertSame( 'outside', $put( $path ), $path );
		}
		self::assertSame( array( 'done', 'done' ), array( $put( 'x.php' ), $put( 'sub/x.php', 'y' ) ) );
		self::assertSame( array( 'x', 'y', 0644 ), array( file_get_contents( self::folder( '/x.php' ) ), file_get_contents( self::folder( '/sub/x.php' ) ), fileperms( self::folder( '/x.php' ) ) & 0777 ) );
		self::assertSame( array( '.', '..', 'x.php' ), scandir( self::folder( '/sub' ) ) );
		self::assertFileDoesNotExist( ABSPATH . 'it-new.php' );
		self::assertSame( $its, self::its_file() );
		self::assertSame( 'lost', ( new Dir( Copy::state() ) )->put( 'x.php', 'z', 0644 ), 'without the lock' );
		unlink( self::folder( '/wp-config.php' ) );
		self::assertSame( 'not_ours', $put( 'x.php' ), 'without the badge' );
		self::assertSame( 'x', file_get_contents( self::folder( '/x.php' ) ) );
	}

	/* ------------------------------------------------- where it breaks off */

	public function testWhereTheServerLetsNothingBeWrittenTheOrderStopsAndNothingIsLeft(): void {
		if ( 0 === posix_geteuid() ) {
			self::markTestSkipped( 'This account may write everywhere.' );
		}
		self::at_config();
		$closed = function ( string $path, string $code ): void {
			$mode         = fileperms( $path ) & 0777;
			$this->undo[] = $open = static fn() => is_dir( $path ) && chmod( $path, $mode );
			chmod( $path, 0555 );
			self::assertSame( $code, self::config() );
			$open();
		};
		$closed( ABSPATH, 'folder' );
		self::assertFalse( file_exists( self::folder() ) );
		mkdir( self::folder() );
		$closed( self::folder(), 'file' );
		self::assertSame( array( '.', '..' ), scandir( self::folder() ) );
		self::made();
	}

	public function testARequestThatEndsAfterTheFolderIsMadeIsNoReasonToStop(): void {
		$id = self::at_config()['id'];
		self::config( static fn( array $order ): array => array( 'code' => 'ended' ) + Config::run( $order ) );
		mkdir( self::folder() );
		file_put_contents( self::folder( "/.ab-mcp-$id-0123456789abcdef0123456789abcdef.php" ), 'half' );
		self::made();
		self::assertSame( array( '.', '..', 'wp-config.php' ), scandir( self::folder() ), 'what the other request left is gone' );
	}

	public function testARequestThatEndsAfterTheFileIsWrittenLeavesItsKeysAsTheyAre(): void {
		self::at_config();
		self::config( static function ( array $order ): array {
			$said = Config::run( $order );
			return $said['done'] ? array( 'done' => false, 'at' => $order['at'], 'code' => 'ended' ) : $said;
		} );
		self::assertSame( array( 'making' => true ), Copy::state()['at'] );
		$its     = self::its_file();
		$figures = self::made();
		self::assertSame( $its, self::its_file() );
		self::assertGreaterThan( 0, $figures['constants'] );
	}

	/* ----------------------------------------------------------- the guard */

	public function testUntilItIsReadyOnlyThisSiteComesIn(): void {
		self::at_config_with_rows();
		self::made();
		self::core();
		$its = self::its_file();
		foreach ( array( '/index.php', '/wp-login.php', '/wp-admin/index.php', '/index.php?rest_route=/', '/wp-admin/install.php', '/wp-admin/admin-ajax.php', '/xmlrpc.php', '/wp-cron.php', '/wp-config.php' ) as $path ) {
			foreach ( array( array(), array( Config::HEADER => '' ), array( Config::HEADER => hash( 'sha256', Config::key( Copy::state() ) ) ) ) as $headers ) {
				$said = self::ask( $path, $headers );
				self::assertSame( array( 503, '' ), array( $said['status'], $said['body'] ), $path );
				self::assertSame( array( 'private, no-store', 'noindex' ), array( $said['headers']['cache-control'], $said['headers']['x-robots-tag'] ), $path );
				self::assertGreaterThan( 0, (int) $said['headers']['retry-after'] );
			}
		}
		foreach ( array( '/wp-admin/setup-config.php', '/wp-admin/setup-config.php?step=2' ) as $path ) {
			self::assertSame( 409, self::ask( $path, array(), array( 'dbname' => 'x', 'uname' => 'x', 'pwd' => 'x', 'dbhost' => 'x', 'prefix' => 'x_' ) )['status'] );
		}
		self::assertSame( $its, self::its_file() );

		$says = self::probe( self::key() );
		self::assertSame( array( 'abs1_', 'staging', 'staging', false, false ), array( $says['prefix'], $says['environment'], $says['folder'], $says['header'], $says['dropin'] ) );
		self::assertSame( array( self::address() . '/staging', self::address() . '/staging' ), array( $says['siteurl'], $says['home'] ) );
		self::assertSame( 'private, no-store', $says['cache'] );
		$front = self::ask( '/index.php', self::key() );
		self::assertSame( array( 200, 'private, no-store' ), array( $front['status'], $front['headers']['cache-control'] ) );
		// WordPress says it in other words here, and what the guard says stays.
		self::assertSame( 'private, no-store', self::ask( '/wp-login.php', self::key() )['headers']['cache-control'] );
	}

	public function testOnceItIsOpenItAnswersEverybodyAndRunsNoTask(): void {
		global $wpdb;
		self::at_config_with_rows();
		self::made();
		self::core();
		file_put_contents( self::folder( '/wp-content/object-cache.php' ), "<?php\ndefine( 'IT_DROPIN', true );\n" );
		$with = (string) file_get_contents( self::folder( '/wp-config.php' ) );
		$open = static fn(): string => Copy::go_on( Copy::state()['id'], array( 'files' => static fn( array $order ): array => array( 'done' => false, 'at' => array(), 'code' => Config::open( $order ) ?: 'open' ) ) )['code'];
		self::assertSame( array( 'open', 'open' ), array( $open(), $open() ) );
		$without = (string) file_get_contents( self::folder( '/wp-config.php' ) );
		self::assertTrue( substr( $with, -strlen( $without ) + strlen( "<?php\n" ) ) === substr( $without, strlen( "<?php\n" ) ) && strlen( $without ) < strlen( $with ), 'only the guard is gone' );
		self::assertSame( fileperms( ABSPATH . 'wp-config.php' ), fileperms( self::folder( '/wp-config.php' ) ) );

		self::assertSame( 200, self::ask( '/index.php' )['status'] );
		self::assertSame( 200, self::ask( '/wp-login.php' )['status'] );
		$says = self::probe( array( 'X-Forwarded-Proto' => 'https' ), 'DISABLE_WP_CRON,' . Dir::MARK );
		self::assertSame( array( 'abs1_', true, false ), array( $says['prefix'], $says['ssl'], $says['dropin'] ) );
		self::assertSame( array( 'DISABLE_WP_CRON' => true, Dir::MARK => Copy::state()['id'] ), $says['constants'] );
		self::assertFalse( self::probe()['ssl'] );

		$due = array( time() - 60 => array( 'it_due' => array( md5( serialize( array() ) ) => array( 'schedule' => false, 'args' => array() ) ) ), 'version' => 2 );
		$wpdb->query( $wpdb->prepare( "REPLACE INTO abs1_options ( option_name, option_value, autoload ) VALUES ( 'cron', %s, 'on' )", serialize( $due ) ) );
		$ran = static fn(): ?string => self::one( "SELECT option_value FROM abs1_options WHERE option_name = 'it_ran'" );
		self::assertSame( '', self::ask( '/wp-cron.php' )['body'] );
		self::ask( '/wp-cron.php?doing_wp_cron=1' );
		self::ask( '/index.php' );
		self::assertNull( $ran() );
		// It would run where wp-cron.php did not end there.
		file_put_contents( self::folder( '/wp-config.php' ), str_replace( "if ( defined( 'DOING_CRON' ) ) {", 'if ( false ) {', $without ) );
		self::ask( '/wp-cron.php' );
		self::assertSame( 'yes', $ran() );
	}

	public function testACookieOfThisSiteIsNotSignedForTheCopy(): void {
		self::at_config_with_rows();
		self::made();
		self::core();
		$user         = (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
		$this->undo[] = static fn() => WP_Session_Tokens::get_instance( $user )->destroy_all();
		$cookie       = wp_generate_auth_cookie( $user, time() + 3600, 'logged_in' );
		self::assertTrue( $user === wp_validate_auth_cookie( $cookie, 'logged_in' ), 'it counts here' );
		self::assertSame( array( false, array( 'auth_cookie_bad_hash' ) ), self::probe( self::key(), '', array( 'cookie' => $cookie ) )['cookie'] );
	}

	/* ------------------------------------------------------- its settings */

	/** With an account of the database whose password has every sign PHP reads. */
	public function testItConnectsWithAnyPassword(): void {
		$this->account();
		self::at_config_with_rows();
		$this->own_config( self::with_lines( array( 'DB_USER' => 'it_copy', 'DB_PASSWORD' => self::PASSWORD ) ) );
		$own = sha1_file( ABSPATH . 'wp-config.php' );
		self::assertSame( array( 'no_worker', 'files' ), array_slice( array_values( self::in_process() ), 0, 2 ) );
		self::assertSame( $own, sha1_file( ABSPATH . 'wp-config.php' ) );
		self::core();
		self::assertSame( 'abs1_', self::probe( self::key() )['prefix'] );
	}

	public function testOfTheOtherConstantsOnlyPlainOnesThatSayNothingOfThisSiteGoAlong(): void {
		self::at_config_with_rows();
		$more = "define( 'IT_NUMBER', 42 );\ndefine( 'IT_MINUS', -1 );\ndefine( \"IT_TEXT\", \"a text\" );\ndefine( 'IT_CALL', strtolower( 'A' ) );\ndefine( 'IT_SUM', 1 + 1 );\n"
			. "if ( false ) {\n\tdefine( 'IT_BRANCH', 'no' );\n} else {\n\tdefine( 'IT_BRANCH', strtolower( 'YES' ) );\n}\nif ( ! defined( 'IT_LATER' ) ) {\n\tdefine( 'IT_LATER', false );\n}\n";
		$this->own_config( self::with_lines( array(
			'WP_MEMORY_LIMIT'   => '300M',
			'IT_PATH'           => '/srv/files',
			'IT_ADDRESS'        => 'https://cdn.example.org',
			'IT_HOST'           => 'on ' . wp_parse_url( self::address(), PHP_URL_HOST ),
			'IT_TABLE'          => 'of ' . $GLOBALS['wpdb']->prefix . 'people',
			'CUSTOM_USER_TABLE' => $GLOBALS['wpdb']->users,
			'FTP_BASE'          => 'htdocs',
			'FS_METHOD'         => 'direct',
			'COOKIE_DOMAIN'     => '',
			'WP_CACHE'          => false,
			'WP_CONTENT_DIR'    => ABSPATH . 'wp-content',
		), $more ) );
		$said = self::in_process();
		self::assertSame( array( 'no_worker', 'files' ), array( $said['code'], $said['step'] ) );
		self::core();
		$went = array( 'WP_MEMORY_LIMIT' => '300M', 'IT_NUMBER' => 42, 'IT_MINUS' => -1, 'IT_TEXT' => 'a text', 'IT_LATER' => false, 'WP_DEFAULT_THEME' => 'twentytwentyfive', 'WP_DEBUG' => true );
		$not  = array_fill_keys( array( 'IT_CALL', 'IT_SUM', 'IT_BRANCH', 'IT_PATH', 'IT_ADDRESS', 'IT_HOST', 'IT_TABLE', 'CUSTOM_USER_TABLE', 'FTP_BASE', 'FS_METHOD', 'WP_HOME', 'WP_SITEURL' ), null );
		$says = self::probe( self::key(), implode( ',', array_keys( $went + $not ) ) );
		self::assertSame( $went + $not, $says['constants'] );
		$text = (string) file_get_contents( self::folder( '/wp-config.php' ) );
		foreach ( array( 'WP_CONTENT_DIR', 'WP_CACHE', 'COOKIE_DOMAIN', 'WP_DEBUG_LOG', 'WP_HOME', ABSPATH, self::address() . "'" ) as $none ) {
			self::assertFalse( strpos( $text, $none ), $none );
		}
		// Those of $not, and the content, the cache, the cookie and the log.
		self::assertSame( 16, $said['figures']['left'] );
		self::assertGreaterThanOrEqual( count( $went ), $said['figures']['constants'] );
	}

	public function testTheFoldersOfTheContentHaveTheirNamesThereToo(): void {
		self::at_config_with_rows();
		foreach ( array( 'it content' => WP_CONTENT_DIR, 'it-plugins' => WP_PLUGIN_DIR ) as $name => $is ) {
			symlink( $is, ABSPATH . $name );
			$this->undo[] = static fn() => unlink( ABSPATH . $name );
		}
		$this->own_config( self::with_lines( array( 'WP_CONTENT_URL' => self::address() . '/it%20content', 'WP_PLUGIN_URL' => self::address() . '/it-plugins', 'UPLOADS' => 'it content/files' ), "define( 'WP_CONTENT_DIR', __DIR__ . '/it content' );\ndefine( 'WP_PLUGIN_DIR', __DIR__ . '/it-plugins' );\n" ) );
		self::assertSame( 'files', self::in_process()['step'] );
		self::core( 'it content' );
		$says = self::probe( self::key(), 'UPLOADS,WP_CONTENT_DIR,WP_CONTENT_URL,WP_PLUGIN_DIR,WP_PLUGIN_URL,WPMU_PLUGIN_DIR' )['constants'];
		$its  = self::address() . '/staging';
		self::assertSame(
			array(
				'UPLOADS'         => 'it content/files',
				'WP_CONTENT_DIR'  => self::folder( '/it content' ),
				'WP_CONTENT_URL'  => $its . '/it%20content',
				'WP_PLUGIN_DIR'   => self::folder( '/it-plugins' ),
				'WP_PLUGIN_URL'   => $its . '/it-plugins',
				'WPMU_PLUGIN_DIR' => self::folder( '/it content/mu-plugins' ),
			),
			$says
		);
	}

	public function testItIsMadeToWhereThisSiteHasItsSettingsInTheFolderAbove(): void {
		self::at_config();
		$above = dirname( ABSPATH ) . '/wp-config.php';
		self::assertFileDoesNotExist( $above );
		$this->undo[] = static fn() => file_exists( $above ) ? rename( $above, ABSPATH . 'wp-config.php' ) : null;
		rename( ABSPATH . 'wp-config.php', $above );
		$own  = sha1_file( $above );
		$said = self::in_process();
		self::assertSame( array( 'no_worker', 'files' ), array( $said['code'], $said['step'] ) );
		self::assertGreaterThan( 0, $said['figures']['constants'], 'it was read' );
		self::assertSame( array( $own, fileperms( $above ) ), array( sha1_file( $above ), fileperms( self::folder( '/wp-config.php' ) ) ) );
	}

	/** A db.php of this site may take other values than wp-config.php says. */
	#[TestWith( array( 'DB_NAME', 'information_schema' ) )]
	#[TestWith( array( 'DB_HOST', '127.0.0.1:1' ) )]
	#[TestWith( array( 'DB_USER', 'it_nobody' ) )]
	public function testValuesThatDoNotLeadToTheTablesOfTheCopyStopIt( string $name, string $value ): void {
		if ( 'DB_USER' === $name ) {
			$this->account();
		}
		self::at_config();
		$db = AB_MCP_IT_Sites::state()['db'];
		$this->file( WP_CONTENT_DIR . '/db.php', '<?php $wpdb = new wpdb( ' . implode( ', ', array_map( static fn( string $part ): string => var_export( $db[ $part ], true ), array( 'user', 'password', 'name', 'host' ) ) ) . " );\n" );
		$this->own_config( self::with_lines( array( $name => $value ) + ( 'DB_USER' === $name ? array( 'DB_PASSWORD' => 'x' ) : array() ) ) );
		$said = self::in_process();
		self::assertSame( array( 'db_other', 'config' ), array( $said['code'], $said['step'] ) );
		self::assertFalse( file_exists( self::folder() ) );
	}
}
