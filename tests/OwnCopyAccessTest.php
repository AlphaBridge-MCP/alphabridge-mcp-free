<?php
/**
 * The rules of a web server in a folder, as a staging copy this site makes of
 * itself reads and writes them (AB_MCP_Own_Copy_Access): which .htaccess and
 * which web.config keep somebody out, so their folder stays away, and the
 * .htaccess the copy has itself. On real folders:
 * tests/integration/OwnCopyFilesTest.php and OwnCopyConfigTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Own_Copy_Access as Access;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** In its own processes: the class is loaded by the cases alone. */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
final class OwnCopyAccessTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../includes/copy/class-own-copy-access.php';
		ab_test_reset();
	}

	/** @return array<string,array{string[],bool}> */
	public static function htaccess(): array {
		$files = static fn( string $arg, string $name = 'FilesMatch' ): string => "<$name $arg>\nDeny from all\n</$name>";
		return array(
			'nothing'                     => array( array( '', "\n\n", "# Deny from all\n", "  # a\r\n\t\r\n", '#' ), false ),
			'what keeps nobody out'       => array( array(
				'Options -Indexes',
				"options +FollowSymLinks\nOPTIONS -ExecCGI",
				"<IfModule mod_headers.c>\nHeader set X-Robots-Tag \"noindex\"\nHeader always unset ETag\n</IfModule>",
				"<IfModule mod_expires.c>\r\n  ExpiresActive On\r\n  ExpiresByType image/webp \"access plus 1 year\"\r\n  ExpiresDefault A300\r\n</ifmodule>",
				"FileETag None\nAddType image/webp .webp\nAddCharset utf-8 .css\nAddDefaultCharset UTF-8\nAddEncoding gzip .svgz",
				"<IfModule mod_deflate.c>\n<IfModule mod_filter.c>\nAddOutputFilterByType DEFLATE \\\n  text/html \\\n  text/css\nSetOutputFilter DEFLATE\nDeflateCompressionLevel 6\nAddOutputFilterByType BROTLI_COMPRESS;DEFLATE text/css\n</IfModule>\n</IfModule>",
				"<IfModule mod_php7.c>\nphp_flag engine off\nphp_value upload_max_filesize 64M\n</IfModule>",
				'SetHandler none', 'RemoveHandler .php', 'ForceType application/octet-stream',
				"IndexIgnore *\nIndexOptions -FancyIndexing\nDirectoryIndex index.html",
				"AddHandler cgi-script .php .phtml .php3 .pl .py .jsp .asp .htm .shtml .sh .cgi\nOptions -ExecCGI",
				"<Files *>\n  SetHandler none\n  SetHandler default-handler\n  RemoveHandler .cgi .php .phtml .pl .py\n  RemoveType .cgi .php\n  <IfModule mod_php8.c>\n  php_flag engine off\n  </IfModule>\n</Files>\n<IfModule headers_module>\nHeader set X-Robots-Tag \"noindex\"\n</IfModule>",
				"<FilesMatch \"\\.pdf$\">\nHeader set X-Robots-Tag \"noindex\"\n</FilesMatch>",
			), false ),
			'only for programs'           => array( array(
				$files( '*.php', 'Files' ),
				$files( '"*.php"', 'files' ),
				$files( "'*.cgi'", 'Files' ),
				$files( 'xmlrpc.php', 'Files' ),
				$files( '~ "\.(php|pl)$"', 'Files' ),
				$files( '"\.php$"' ),
				$files( '\.(?:php|phtml|cgi|pl)$' ),
				$files( '"(?i)^.*\.(php[0-9]?|php5|phtml)$"' ),
				$files( '"\.(?i:php)$"' ),
				$files( '"\.(php\d?|php[3-8]*|pl)$"' ),
				$files( '*.phar', 'Files' ),
				$files( '"\.(php|phtml|phar|py|sh|html)$"' ),
				$files( '"\.(?:html?|js|php[1-7]?|pht|phtml?|phps|aspx?|jsp|rb|fcgi)$"' ),
				$files( '"\.php$|\.phtml$"' ),
				$files( '.htaccess', 'Files' ), $files( '.ht*', 'Files' ), $files( '".htpasswd"', 'Files' ), $files( '~ "^\.ht"', 'Files' ), $files( '"^\.ht"' ), $files( '"^\.htaccess$"' ), $files( '"\.htaccess$"' ), $files( '"\.htpasswd"' ), $files( '"^\.(htaccess|htpasswd)$"' ),
				$files( '"(?i)\.php$|^.*\.(pl|py)$"' ),
				"<FilesMatch \"\\.(?i:php)$\">\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n</FilesMatch>\nOptions -Indexes",
			), false ),
			'what does'                   => array( array(
				'Deny from all', 'deny from all', "\tDENY FROM ALL", 'Order allow,deny', 'Order deny,allow', 'Allow from 192.0.2.1', 'Allow from all', 'Satisfy any',
				'Require all denied', 'Require valid-user', 'Require all granted', 'AuthType Basic', 'AuthUserFile /srv/.htpasswd',
				'Redirect 403 /', 'RedirectMatch 404 .*', 'RewriteEngine On', 'RewriteRule .* - [F]', 'ErrorDocument 403 /no', 'SetEnvIf Referer x ok', "<Files *>\nSetHandler none\nDeny from all\n</Files>", "<Files *>\n<IfModule a>\nRequire all denied\n</IfModule>\n</Files>",
				"<Files *.php>\nDeny from all\n</Files>\n<Files *>\nDeny from all\n</Files>",
				"<Limit GET>\nDeny from all\n</Limit>", "<LimitExcept POST>\n</LimitExcept>", "<If \"true\">\n</If>", "<RequireAll>\n</RequireAll>", '<IfVersion >= 2.4>', "Options -Indexes\nDeny from all",
				"<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>",
				'AddOutputFilterByType INCLUDES text/html', 'SetOutputFilter x',
			), true ),
			'for more than programs'      => array( array(
				$files( '*.pdf', 'Files' ), $files( '*', 'Files' ), $files( '*.php*', 'Files' ), $files( '"*.pdf" x.php', 'Files' ), $files( 'a b.php', 'Files' ), $files( '', 'Files' ), $files( ' ', 'Files' ), $files( '~', 'Files' ), $files( '~ "\.pdf$"', 'Files' ), $files( '*.html', 'Files' ),
				$files( '"\.(php|pdf)$"' ), $files( '"\.(php|)$"' ), $files( '"\.php"' ), $files( '".pl$"' ), $files( '"\.(php|pl)|pdf$"' ), $files( '".*"' ), $files( '"\.php$|\.pdf$"' ), $files( '"(?!\.php$)"' ), $files( '"\.(ph.*)$"' ), $files( '"\.(html|js)$"' ), $files( '"\.html$"' ), $files( '.h*', 'Files' ), $files( '"^\.h"' ), $files( '"\.ht"' ), $files( '~ "\.ht"', 'Files' ), $files( '".ht*"' ), $files( '"^.ht"' ), $files( '^\.ht', 'Files' ), $files( '"\.(htaccess|pdf)$"' ), $files( '"^\.ht|\.pdf$"' ), $files( '"\.(php|html|txt)$"' ), $files( '"\.php$|.*"' ),
				$files( '*.php', 'Files' ) . "\nDeny from all",
			), true ),
			'what does not add up'        => array( array(
				'<IfModule mod_php.c>', '</IfModule>', "<IfModule a>\n</Files>", "<Files *.php>\nDeny from all", "<Files *.php>\n</FilesMatch>", "<Files *.php>\n<Files *.pdf>\n</Files>\n</Files>", "<FilesMatch \"\\.php$\">\n<FilesMatch \".*\">\nDeny from all\n</FilesMatch>",
				'Options -Indexes \\', 'x', "\xef\xbb\xbf# a", "\xff\xfe#\0", 'HeaderX y', 'Optionsx', "Opt\\\nions -Indexes\nDeny from all",
			), true ),
			'a stroke at the end of a line' => array( array(
				"# a comment \\\nDeny from all",
				"Options -Indexes \\ \nDeny from all",
				"AddType a .b \\\n\nDeny from all",
				"AddType a .b \\\n# c\nDeny from all",
				"Header\\\nX y",
				"Options -Indexes\rDeny from all",
				"# a comment\rDeny from all\n",
				"Options -Indexes\0",
			), true ),
		);
	}

	#[DataProvider( 'htaccess' )]
	public function testWhichHtaccessKeepsSomebodyOut( array $texts, bool $restricts ): void {
		foreach ( $texts as $text ) {
			self::assertSame( $restricts, Access::restricts( '.htaccess', $text ), $text );
		}
	}

	/** @return array<string,array{string[],bool}> */
	public static function iis(): array {
		$in = static fn( string $text ): string => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\r\n<configuration>\r\n\t<system.webServer>$text</system.webServer>\r\n</configuration>\r\n";
		return array(
			'what keeps nobody out' => array( array(
				$in( '' ),
				'<configuration/>',
				'<configuration><system.webServer /></configuration>',
				$in( "\n<staticContent><remove fileExtension=\".webp\" /><mimeMap fileExtension=\".webp\" mimeType=\"image/webp\" /></staticContent>\n<httpProtocol>\n<customHeaders><add name=\"a\" value=\"b\" /></customHeaders></httpProtocol><caching enabled=\"false\" />" ),
				$in( '<!-- <authorization> --><caching/>' ),
				"\xef\xbb\xbf" . $in( '<staticContent/>' ),
				"\xef\xbb\xbf<configuration/>",
			), false ),
			'what does'             => array( array(
				$in( '<security><authorization><remove users="*" /></authorization></security>' ),
				$in( '<staticContent /><security><requestFiltering /></security><staticContent></staticContent>' ),
				$in( '<caching/><handlers><clear /></handlers><caching/>' ),
				$in( '<rewrite><rules /></rewrite>' ),
				$in( '<defaultDocument />' ),
				"\xef\xbb\xbf" . $in( '<security><authorization/></security>' ),
				'<configuration><system.web><authorization><deny users="*" /></authorization></system.web></configuration>',
				'<configuration><location path="."><system.webServer></system.webServer></location></configuration>',
			), true ),
			'what does not add up'  => array( array( '', 'x', '<configuration>', '<configuration><system.webServer>', $in( '<staticContent>' ), $in( '<!-- ' ), "\xff\xfe<\0c\0" ), true ),
		);
	}

	#[DataProvider( 'iis' )]
	public function testWhichWebConfigKeepsSomebodyOut( array $texts, bool $restricts ): void {
		foreach ( $texts as $text ) {
			self::assertSame( $restricts, Access::restricts( 'web.config', $text ), $text );
		}
	}

	public function testItsOwnRulesAreThoseOfWordPressForItsFolder(): void {
		$rules = Access::rules( 'https://www.example.com/blog/staging-2' );
		self::assertSame(
			"# BEGIN WordPress\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]\nRewriteBase /blog/staging-2/\n"
			. "RewriteRule ^index\\.php$ - [L]\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule . /blog/staging-2/index.php [L]\n</IfModule>\n# END WordPress\n",
			$rules
		);
		self::assertStringContainsString( "\nRewriteBase /staging/\n", Access::rules( 'https://example.com/staging' ) );
	}
}
