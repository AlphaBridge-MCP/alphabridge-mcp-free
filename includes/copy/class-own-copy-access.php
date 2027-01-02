<?php
/**
 * The rules of a web server in a folder, for a staging copy this site makes
 * of itself (AB_MCP_Own_Copy): what the .htaccess or web.config of a folder of
 * this site does, and the .htaccess of the copy.
 *
 * WHAT KEEPS SOMEBODY OUT (restricts()). Whether the server heeds such a file
 * in the copy cannot be told from inside, so a folder that has one does not go
 * along (AB_MCP_Own_Copy_Check::entry()). Named here is only what restricts
 * nothing; every other line does, one nobody understands too. The list:
 * comments and empty lines, the frame <IfModule>, Options, what a list of the
 * folder shows and which file stands for it, headers and times of expiry, kinds of files, character sets and compression, php_flag and
 * php_value, and who runs a file (SetHandler and its like): with those a
 * plugin turns programs off in its folder, and each file is still given out.
 * Any line may stand in a <Files> or <FilesMatch> that fits programs only
 * (PROGRAM), or those and pages (PAGE_RE), or the rules themselves (ITSELF);
 * in every other one only what may
 * stand outside. In a web.config: staticContent, httpProtocol and caching.
 *
 * THE RULES OF THE COPY (rules()) are those WordPress writes for its folder,
 * and nothing of those of this site. No line Options is among them: where the
 * host does not allow one, the server answers every request with an error.
 *
 * It only reads text; nothing of this site is run or changed.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Own_Copy_Access
 */
final class AB_MCP_Own_Copy_Access {

	/** Bytes of such a file at most; a longer one counts as not understood. */
	const LONGEST = 65536;

	/** Lines of a .htaccess that keep nobody out. */
	const HARMLESS = '#^(?:(?:Options|Header|Expires(?:Active|ByType|Default)|FileETag|AddType|AddCharset|AddDefaultCharset|AddEncoding|(?:Set|Add|Remove)Handler|RemoveType|ForceType|IndexIgnore|IndexOptions|DirectoryIndex|(?:Deflate|Brotli)[A-Za-z]+|php_flag|php_value)\s|(?:AddOutputFilterByType|AddOutputFilter|SetOutputFilter)\s+(?:DEFLATE|BROTLI_COMPRESS)(?:;(?:DEFLATE|BROTLI_COMPRESS))*(?:\s|\z))#i';

	/** The end of a name of a program, in a pattern of a shell and in a regular expression; and that of a page, which counts only beside a program: alone it may be somebody's invoice. */
	const PROGRAM    = '(?:php[0-9]?|phtml|pht|phps|phar|f?cgi|pl|py|sh|aspx?|jsp|rb)';
	const PROGRAM_RE = '(?:php(?:(?:[0-9]|\\\\d|\[[0-9-]+\])[?*+]?)?|phtml|pht|phps|phar|f?cgi|pl|py|sh|aspx?|jsp|rb)';
	const PAGE_RE    = '(?:s?html?|js)';

	/** The files of these rules themselves, in a pattern of a shell and in a regular expression: who may not read them still reads the folder. */
	const ITSELF    = '#^\.ht(?:access|passwd|\*)\z#i';
	const ITSELF_RE = '#^(?:\^\\\\\.ht|\^?\\\\\.ht(?:access|passwd)\$?|\^\\\\\.\((?:htaccess\|htpasswd|htpasswd\|htaccess)\)\$)\z#i';

	/**
	 * Whether a .htaccess or web.config may keep somebody out of its folder.
	 *
	 * @param string $name .htaccess or web.config.
	 * @param string $text Its text.
	 * @return bool True also for what is not understood.
	 */
	public static function restricts( $name, $text ) {
		return 'web.config' === $name ? ! self::open_by_iis( $text ) : ! self::open_by_apache( $text );
	}

	/**
	 * The .htaccess of the copy: what WordPress writes for a folder
	 * (WP_Rewrite::mod_rewrite_rules()), between its marks, so that the
	 * WordPress of the copy finds it there.
	 *
	 * @param string $url The address of the copy.
	 * @return string
	 */
	public static function rules( $url ) {
		$base = rtrim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ) . '/';
		return "# BEGIN WordPress\n<IfModule mod_rewrite.c>\nRewriteEngine On\n"
			. "RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]\nRewriteBase $base\nRewriteRule ^index\\.php$ - [L]\n"
			. "RewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule . {$base}index.php [L]\n</IfModule>\n# END WordPress\n";
	}

	/**
	 * Whether this site has addresses a web server has to rewrite.
	 *
	 * @return bool
	 */
	public static function rewritten() {
		$structure = (string) get_option( 'permalink_structure' );
		return '' !== $structure && 1 !== preg_match( '#^/*index\.php#', $structure );
	}

	/**
	 * Whether each line of a .htaccess keeps nobody out, and each section has
	 * its end. A line goes on where a stroke ends it, as Apache reads it; but
	 * after a comment the next line counts by itself, as not every server
	 * reads that one alike.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	private static function open_by_apache( $text ) {
		// A sign no text has, or the end of a line as only some servers see it.
		if ( 1 === preg_match( '/\r(?!\n|\z)|[\x00-\x08\x0b\x0c\x0e-\x1f]/', $text ) ) {
			return false;
		}
		$in   = array();
		$free = false;
		$line = '';
		foreach ( explode( "\n", $text ) as $part ) {
			if ( '' === $line && '#' === substr( ltrim( $part ), 0, 1 ) ) {
				continue;
			}
			if ( 1 === preg_match( '/^(.*)\\\\\r?\z/s', $part, $goes_on ) ) {
				$line .= $goes_on[1];
				continue;
			}
			$says = trim( $line . $part );
			$line = '';
			if ( '' === $says ) {
				continue;
			}
			if ( array() !== $in && 0 === strcasecmp( '</' . end( $in ) . '>', $says ) ) {
				array_pop( $in );
				$free = false;
			} elseif ( array() !== array_intersect( $in, array( 'files', 'filesmatch' ) ) && 0 === stripos( $says, '<files' ) ) {
				// No section for files stands in another one.
				return false;
			} elseif ( $free ) {
				// For those files only, whatever it says.
				continue;
			} elseif ( 1 === preg_match( '#^<IfModule\s[^>]+>\z#i', $says ) ) {
				$in[] = 'ifmodule';
			} elseif ( 1 === preg_match( '#^<(Files|FilesMatch)\s(.+)>\z#is', $says, $files ) ) {
				$in[] = strtolower( $files[1] );
				$free = self::programs( strtolower( $files[1] ), trim( $files[2] ) );
			} elseif ( 1 !== preg_match( self::HARMLESS, $says ) ) {
				return false;
			}
		}
		return '' === $line && array() === $in;
	}

	/**
	 * Whether a section for files fits programs only, or those and pages, or
	 * the rules themselves.
	 *
	 * @param string $kind files or filesmatch.
	 * @param string $what What it fits.
	 * @return bool
	 */
	private static function programs( $kind, $what ) {
		$expression = 'filesmatch' === $kind || 0 === strpos( $what, '~' );
		$what       = 'files' === $kind && $expression ? ltrim( substr( $what, 1 ) ) : $what;
		if ( 1 !== preg_match( '#^(?:"([^"]+)"|\'([^\']+)\'|([^\s"\']+))\z#', $what, $plain ) ) {
			return false;
		}
		$plain = end( $plain );
		if ( 1 === preg_match( $expression ? self::ITSELF_RE : self::ITSELF, $plain ) ) {
			return true;
		}
		if ( ! $expression ) {
			return 1 === preg_match( '#^.*\.' . self::PROGRAM . '\z#is', $plain );
		}
		// One or more whole ends, each alone or several in one group.
		$one  = '(?:' . self::PROGRAM_RE . '|' . self::PAGE_RE . ')\??';
		$ends = '\^?(?:\.[*+])?\\\\\.(?:' . $one . '|\((?:\?i?:)?' . $one . '(?:\|' . $one . ')*\))\$';
		return 1 === preg_match( '#^(?:\(\?i\))?' . $ends . '(?:\|' . $ends . ')*\z#i', $plain )
			&& 1 === preg_match( '#(?:\.|[(|:])' . self::PROGRAM_RE . '\??[$|)]#i', $plain );
	}

	/**
	 * Whether a web.config has nothing but sections that keep nobody out.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	private static function open_by_iis( $text ) {
		// Editors of Windows put three bytes before the first sign.
		$rest = preg_replace( '#<!--.*?-->|^(?:\xef\xbb\xbf)?\s*<\?xml\s[^>]*\?>|^\xef\xbb\xbf#s', '', $text );
		$rest = preg_replace( '#<(staticContent|httpProtocol|caching)(?:\s[^>]*?)?(?:/>|>.*?</\1\s*>)#s', '', (string) $rest );
		return 1 === preg_match( '#^\s*<configuration\s*(?:/>|>\s*(?:<system\.webServer\s*(?:/>|>\s*</system\.webServer\s*>)\s*)*</configuration\s*>)\s*\z#', (string) $rest );
	}
}
