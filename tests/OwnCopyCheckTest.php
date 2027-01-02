<?php
/**
 * The check before a staging copy this site makes of itself
 * (AB_MCP_Own_Copy_Check), the parts that need no site: which tables are
 * those of another installation in the same database, and which files a copy
 * leaves out by their names. Every question on a real site, and the order with
 * it: tests/integration/OwnCopyCheckTest.php; the files themselves:
 * tests/integration/OwnCopyFilesTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Own_Copy_Check as Check;
use PHPUnit\Framework\Attributes\DataProvider;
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

	/** Where the folders of the content lie in these cases: the plugins not in it. */
	private const PLACES = array( 'root' => '/srv/site', 'content' => 'content', 'uploads' => 'content/files', 'plugins' => 'add-ons', 'themes' => 'content/themes', 'mu' => 'content/mu-plugins' );

	/** @return array<string,array{string[],bool}> */
	public static function names(): array {
		$root    = array( '.htaccess', '.HTACCESS', 'web.config', '.user.ini', 'php.ini', 'PHP.ini', 'wordfence-waf.php', '.env', '.env.production', 'debug.log', 'a.LOG', 'error_log', 'php_errorlog', 'a.sql', 'a.sql.gz', 'a.SQL.zip', "a\n.sql", 'a.wpress', 'a.jpa' );
		$config  = array( 'wp-config.php', 'WP-Config.php', 'wp-config.php.bak', 'wp-config.php~', 'wp-config-2024.php', 'wp-config.txt', '.wp-config.php.swp', 'wp-config-sample.php.old', '2026-01-02-wp-config.php.bak', 'my-wp-config.php', 'site_WP-CONFIG.zip' );
		$secret  = array( '.env', '.ENV.local', '.git', '.svn', '.hg', 'a.sql', 'a.SQL.gz', 'a.sql.zip' );
		$server  = array( 'web.config', '.user.ini', 'php.ini', 'wordfence-waf.php', 'debug.log', 'error_log', 'a.wpress', 'a.jpa' );
		$content = array( 'object-cache.php', 'advanced-cache.php', 'DB.php', 'install.php', 'php-error.php', 'debug.log', 'error_log', 'php_errorlog' );
		$at      = static fn( string $folder, array $names ): array => array_map( static fn( string $name ): string => $folder . '/' . $name, $names );
		return array(
			'right in the folder of WordPress'              => array( array_merge( $root, $config ), true ),
			'a wp-config.php and other secrets further down' => array( array_merge( ...array_map( static fn( string $folder ): array => $at( $folder, array_merge( $config, $secret ) ), array( 'shop', 'a/b/c', 'content', 'content/other', 'content/files', 'content/files/2026', 'wp-includes' ) ) ), true ),
			'beside the plugins and the themes'             => array( array_merge( $at( 'add-ons', array_merge( $config, $secret ) ), $at( 'content/themes', array_merge( $config, $secret ) ) ), true ),
			'the setup, which loads past the wp-config.php' => array( array( 'wp-admin/setup-config.php', 'wp-admin/Setup-Config.php' ), true ),
			'right in wp-content'                           => array( $at( 'content', $content ), true ),
			'what people sent, and caches'                  => array( $at( 'content/files', array( 'forminator/a.pdf', 'WPForms/a.pdf', 'wc-logs/a', 'elementor/css/post-1.css' ) ), true ),
			'further down'                                   => array( array_merge( $at( 'shop', $server ), $at( 'content/other', array_merge( $server, $content ) ), $at( 'content/files/2026', $content ), $at( 'add-ons', $server ) ), false ),
			'in a plugin, wherever those are'               => array( array_merge( $at( 'add-ons/a', array_merge( $root, $config, $content ) ), $at( 'add-ons/a/b/c', array_merge( $config, $root ) ) ), false ),
			'in the must-use plugins'                       => array( $at( 'content/mu-plugins', array_merge( $root, $config, $content ) ), false ),
			'in a theme'                                    => array( $at( 'content/themes/a', array_merge( $root, $config, $content ) ), false ),
			'what only looks like it'                       => array( array( 'wp-config-sample.php', 'shop/wp-config-sample.php', 'wp-config-help.png', 'content/files/2026/how-to-edit-wp-config.pdf', 'htaccess', 'a.sql.txt', 'a.login', 'environment.txt', 'index.php', 'wp-load.php', 'wp-admin/install.php', 'wp-admin/includes/setup-config.php', '.well-known', 'content/index.php', "content/\xff.log.jpg" ), false ),
		);
	}

	#[DataProvider( 'names' )]
	public function testWhatACopyLeavesOutByItsName( array $paths, bool $out ): void {
		foreach ( $paths as $path ) {
			self::assertSame( $out, Check::left_out( $path, false, self::PLACES ), $path );
		}
	}

	#[TestWith( array( '.git', true ) )]
	#[TestWith( array( '.svn', true ) )]
	#[TestWith( array( '.hg', true ) )]
	#[TestWith( array( 'content/cache', true ) )]
	#[TestWith( array( 'content/Backups-of-may', true ) )]
	#[TestWith( array( 'content/files/forminator', true ) )]
	#[TestWith( array( 'content/files/ab-mcp-undo', true ) )]
	#[TestWith( array( 'content/files', false ) )]
	#[TestWith( array( 'content', false ) )]
	#[TestWith( array( 'add-ons', false ) )]
	#[TestWith( array( 'shop/.git', true ) )]
	#[TestWith( array( 'add-ons/.git', true ) )]
	#[TestWith( array( 'shop/wp-config-old', false ) )]
	#[TestWith( array( 'add-ons/a/.git', false ) )]
	#[TestWith( array( 'add-ons/cache', false ) )]
	public function testWhichFoldersACopyLeavesOutByTheirNames( string $path, bool $out ): void {
		self::assertSame( $out, Check::left_out( $path, true, self::PLACES ) );
	}

	/** Without that, the copy would be copied into itself. */
	public function testTheFolderOfTheCopyIsNotPartOfIt(): void {
		Check::$disk = new class() extends \AB_MCP_Own_Copy_Disk {
			public function stat( $path ) {
				return 1 === preg_match( '#^/srv/site/(?:staging|staging-2|shop/staging)\z#', $path ) ? array( 'mode' => 0040755, 'size' => 96 ) : null;
			}
			public function readable( $path ) {
				return true;
			}
		};
		$kinds = array_map( static fn( string $path ): string => Check::entry( $path, self::PLACES, 'staging' )[0], array( 'staging', 'staging-2', 'shop/staging', 'gone' ) );
		self::assertSame( array( '', 'folder', 'folder', '' ), $kinds );
	}

	/** A disk with these links, each with where it leads; what has a point in its name is a file, all else a folder. */
	private static function links( array $links ): void {
		Check::$disk       = new class() extends \AB_MCP_Own_Copy_Disk {
			public $links = array();
			public function stat( $path ) {
				if ( 1 === preg_match( '#/(?:wp-load\.php|wp-includes/version\.php|\.htaccess|web\.config)\z#', $path ) && ! array_key_exists( $path, $this->links ) ) {
					return null;
				}
				return array( 'mode' => array_key_exists( $path, $this->links ) ? 0120755 : ( false === strpos( basename( $path ), '.' ) ? 0040755 : 0100644 ), 'size' => 7, 'dev' => 1, 'ino' => $this->same[ $path ] ?? crc32( $path ) );
			}
			public $same = array();
			public function real( $path ) {
				return array_key_exists( $path, $this->links ) ? $this->links[ $path ] : $path;
			}
			public function readable( $path ) {
				return false === strpos( $path, 'shut' );
			}
		};
		foreach ( $links as $path => $to ) {
			Check::$disk->links[ self::PLACES['root'] . '/' . $path ] = $to;
		}
	}

	#[TestWith( array( 'add-ons/a', '/opt/shared/a', 'folder' ) )]
	#[TestWith( array( 'add-ons/a.php', '/opt/shared/a.php', 'file' ) )]
	#[TestWith( array( 'content/themes/a', '/opt/shared/a', 'folder' ) )]
	#[TestWith( array( 'content/mu-plugins/a.php', '/opt/shared/a.php', 'file' ) )]
	#[TestWith( array( 'wp-includes', '/opt/wordpress/wp-includes', 'folder' ) )]
	#[TestWith( array( 'wp-admin', '/opt/wordpress/wp-admin', 'folder' ) )]
	#[TestWith( array( 'wp-settings.php', '/opt/wordpress/wp-settings.php', 'file' ) )]
	#[TestWith( array( 'xmlrpc.php', '/opt/wordpress/xmlrpc.php', 'file' ) )]
	#[TestWith( array( 'index.php', '/srv/site/shop/index.php', 'links' ) )]
	#[TestWith( array( 'add-ons/.htaccess', '/opt/shared/rules', 'links' ) )]
	#[TestWith( array( 'content/mu-plugins/web.config', '/opt/shared/web.config', 'links' ) )]
	#[TestWith( array( 'info.php', '/opt/tools/info.php', 'links' ) )]
	#[TestWith( array( 'add-ons/a', '/srv/site-two/a', 'folder' ) )]
	#[TestWith( array( 'add-ons/a', '/srv/site/shared/a', 'links' ) )]
	#[TestWith( array( 'add-ons/a', '/srv/site/staging/a', 'links' ) )]
	#[TestWith( array( 'add-ons/a', '/srv/site', 'links' ) )]
	#[TestWith( array( 'add-ons/a', '/srv', 'links' ) )]
	#[TestWith( array( 'add-ons/a', '/', 'links' ) )]
	#[TestWith( array( 'add-ons/a', '/opt/shut/a', 'links' ) )]
	#[TestWith( array( 'add-ons/a', null, 'links' ) )]
	#[TestWith( array( 'add-ons/a/b', '/opt/shared/b', 'links' ) )]
	#[TestWith( array( 'content/a', '/opt/shared/a', 'links' ) )]
	#[TestWith( array( 'content/files/a.jpg', '/opt/shared/a.jpg', 'links' ) )]
	#[TestWith( array( 'content/languages', '/opt/shared/languages', 'links' ) )]
	#[TestWith( array( 'shop', '/opt/shop', 'links' ) )]
	#[TestWith( array( 'shop/wp-admin', '/opt/wordpress/wp-admin', 'links' ) )]
	public function testWhichLinksGoAlongAsWhatTheyLeadTo( string $path, ?string $to, string $kind ): void {
		self::links( array( $path => $to ) );
		$said = Check::entry( $path, self::PLACES, 'staging' );
		self::assertSame( $kind, $said[0] );
		if ( 'links' !== $kind ) {
			self::assertSame( $to, $said[2] );
		}
	}

	/** A folder that has two names is known by what it is: else the copy would go into itself. */
	public function testAFolderAboveThisOneIsKnownUnderAnotherNameToo(): void {
		self::links( array( 'add-ons/a' => '/mnt/b', 'add-ons/c' => '/mnt/d/e' ) );
		Check::$disk->same = array( '/srv' => 5, '/mnt/b' => 5, '/srv/site' => 6, '/mnt/d' => 6 );
		self::assertSame( array( 'links', 'links' ), array( Check::entry( 'add-ons/a', self::PLACES )[0], Check::entry( 'add-ons/c', self::PLACES )[0] ) );
	}
}
