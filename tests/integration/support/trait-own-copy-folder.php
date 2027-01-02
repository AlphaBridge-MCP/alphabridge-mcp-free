<?php
/**
 * What the cases of the folder of a staging copy share (OwnCopyHelpers): an
 * order at the step config and after it, what the copy answers over HTTP, and
 * whatever a case does, no file of this site is another one afterwards.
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
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

require_once __DIR__ . '/trait-own-copy-helpers.php';
require_once AB_MCP_DIR . 'includes/copy/class-own-copy-config.php';

trait OwnCopyFolder {

	use OwnCopyHelpers {
		setUp as private begins;
		tearDown as private ends;
	}

	/** @var array<string,string> The files of this site before the case. */
	private $files = array();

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

	/** Each file of this site by its bytes, or by what would change with them; what lies in a folder that may not be entered by its name only. */
	private static function files(): array {
		clearstatcache();
		$files = array();
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( ABSPATH, RecursiveDirectoryIterator::SKIP_DOTS ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD ) as $path => $file ) {
			if ( 0 !== strpos( $path, self::folder( '/' ) ) ) {
				$files[ $path ] = false === @lstat( $path ) ? '' : ( $file->isLink() ? readlink( $path ) : ( 'wp-config.php' === $file->getFilename() ? sha1_file( $path ) : $file->getSize() . ' ' . $file->getMTime() ) . ' ' . $file->getPerms() );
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

	/** The header this site comes in with. */
	private static function key(): array {
		return array( Config::HEADER => Config::key( Copy::state() ) );
	}
}
