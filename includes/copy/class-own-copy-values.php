<?php
/**
 * What a value of this site says in the staging copy it makes of itself
 * (AB_MCP_Own_Copy_Rows): the copy lies in a folder below this site, so its
 * address and its folder are those of this site with one more name behind
 * them, and that name is all that is put in. What stands there stays as it is
 * written, and back() gives the very bytes of this site again. It only
 * computes; it asks no database and no function of WordPress.
 *
 * THE ADDRESS, in every text: after "//", so with either scheme or none, the
 * host in upper or lower case; in the forms of AB_MCP_Replace_Engine, as the
 * takeover reads them. THE FOLDER, where a path begins; one of a single name
 * only before "/wp-" (IN_WORDPRESS). Both with their slashes as they stand
 * there: "/", "\/" with any number of strokes (JSON, and JSON in JSON) or
 * "%2F"; the name that is put in gets the same. Neither is found where the
 * name goes on behind it (AB_MCP_Sync_Canon::BOUNDARY; behind "%2F" what the
 * next signs say decoded).
 *
 * THE PREFIX, in names only: <prefix>user_roles of the options, and each
 * meta_key of the accounts that begins with it.
 *
 * NAMES STAY but for that prefix: an option_name, a meta_key, and the keys and
 * fields in a serialized value. Something is looked up by them, and the
 * takeover compares them as they are.
 *
 * A SERIALIZED VALUE is read by its records, never with unserialize(), so an
 * object is no more than its text, and each length is counted anew in bytes;
 * a value in a value too. What does not read to its end stays as it is, and
 * so does what would be longer than its column: where the address or the
 * folder of this site stands in it, it is counted (kept).
 *
 * Everything else stays as on this site: what is encoded (Base64) or
 * encrypted, another name of its host ("www."), links that begin with "/"
 * (a page of the copy gives them out with its folder, AB_MCP_Own_Copy_Inside),
 * and bytes without a character set. JSON is a text: a serialized value in it
 * gets the address and keeps its lengths.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-replace-engine.php';
require_once dirname( __DIR__ ) . '/sync/class-sync-canon.php';

/**
 * Class AB_MCP_Own_Copy_Values
 */
final class AB_MCP_Own_Copy_Values {

	/** The types of a column that holds text. */
	const TEXTS = array( 'char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'json' );

	/** Columns that hold a name. */
	const NAMES = array( 'option_name', 'meta_key' );

	/** How many serialized values inside one another are read: as many as the takeover reads. */
	const LAYERS = AB_MCP_Sync_Canon::MAX_LAYERS;

	/** AB_MCP_Sync_Canon::BOUNDARY for a text in percent signs. */
	const BOUNDARY_ENCODED = '(?![A-Za-z0-9_~-]|%(?![0-9A-Fa-f]{2})|(?i:%(?:2[5D]|5F|7E|3[0-9]|[46][1-9A-F]|[57][0-9A]))|(?:[.:]|%2[Ee]|%3[Aa])[A-Za-z0-9])';

	/** Where a path begins: not behind another folder or a host, but behind the "://" of a stream. */
	const PATH_BEGINS = '(?:(?<![A-Za-z0-9_.~%/\\\\-])|(?<=://)|(?<=:\\\\/\\\\/))';

	/** What follows a folder of one name ("/app"), which alone is a link to a page as well: wp-content, wp-admin, wp-config.php. */
	const IN_WORDPRESS = '(?=\g{1}wp-)';

	/** What a serialized value begins with. */
	const SERIALIZED = '/\A\s*(?:a:[0-9]+:\{|[sSOCE]:[0-9]+:")/';

	/** A text of a serialized value inside another way of writing, as JSON has it: its length, then a quote with a stroke before it. */
	const WRAPPED = '/(?<![a-z0-9])s:\d+:\\\\+"/i';

	/** One record of it, up to what has a length. */
	const RECORD = '/\G(?:N;|b:[01];|[iRr]:[+-]?[0-9]+;|d:(?:[0-9.eE+-]+|-?INF|NAN);|a:(0|[1-9][0-9]{0,17}):\{|[sSOCE]:(0|[1-9][0-9]{0,17}):")/';

	/** The name of a class, as PHP reads it here. */
	const CLASS_NAME = '/\A[A-Za-z0-9_\\\\\x7f-\xff]+\z/';

	/** What stands behind the name of a class: the number of its fields, or the length of its own form. */
	const CLASS_HOLDS = '/\G":(0|[1-9][0-9]{0,17}):\{/';

	/** What stands between the values in the own form of a list of PHP (ArrayObject, SplObjectStorage). */
	const BETWEEN = '/\G(?:[xm]:|[;:,])/';

	/** @var array{address:string,folders:string[],prefix:string,options:string,usermeta:string} This site. */
	private $site;

	/** @var string The name of the folder of the copy, below that of this site and below its address. */
	private $name;

	/** @var string The prefix of the copy. */
	private $prefix;

	/** @var bool Whether this is the way back. */
	private $back = false;

	/** @var string What finds the address and the folder; '' where nothing is to be found. */
	private $pattern = '';

	/** @var string[] A value without any of these, in upper or lower case, has neither. */
	private $words = array();

	/**
	 * @param array  $site   This site: address (that of its rows home and
	 *                       siteurl), folders (that of WordPress by each of
	 *                       its names), prefix, and the names of its tables
	 *                       options and usermeta.
	 * @param string $name   The name of the copy; '' where its address and
	 *                       its folder are those of this site.
	 * @param string $prefix The prefix of the copy.
	 */
	public function __construct( array $site, string $name, string $prefix ) {
		$this->site   = $site;
		$this->name   = $name;
		$this->prefix = $prefix;
		$this->find();
	}

	/**
	 * The same the other way: what the copy says, as this site says it.
	 *
	 * @return self
	 */
	public function back(): self {
		$back       = clone $this;
		$back->back = ! $this->back;
		$back->find();
		return $back;
	}

	/**
	 * An address as it is found here: without its scheme and without a slash
	 * at the end, its host in lower case.
	 *
	 * @param string $raw Address, as a row has it or as this gives it.
	 * @return string '' for none.
	 */
	public static function address( string $raw ): string {
		return 1 === preg_match( '#^(?:https?:)?(//[^/\s?\#]+)([^\s?\#]*?)/*\z#i', trim( $raw ), $m ) ? strtolower( $m[1] ) . $m[2] : '';
	}

	/* ------------------------------------------------------------- a row */

	/**
	 * A row as the copy has it.
	 *
	 * @param string  $table   Its table, by its name on this site.
	 * @param array[] $columns Its columns: name, type, charset ('' for bytes)
	 *                         and max, the most it holds (null: no end).
	 * @param array   $row     The bytes of each value, or null, by the places
	 *                         of the columns.
	 * @param array   $count   changed and kept: how many values, counted on.
	 * @return array
	 */
	public function row( string $table, array $columns, array $row, array &$count ): array {
		foreach ( $columns as $n => $column ) {
			if ( null === $row[ $n ] || '' === $column['charset'] || ! in_array( $column['type'], self::TEXTS, true ) ) {
				continue;
			}
			$kept = false;
			$name = strtolower( $column['name'] );
			$new  = in_array( $name, self::NAMES, true ) ? $this->named( $table, $name, $row[ $n ] ) : $this->value( $row[ $n ], $kept );
			if ( $new !== $row[ $n ] && self::too_long( $new, $column ) ) {
				$new  = $row[ $n ];
				$kept = true;
			}
			$count['changed'] += $new === $row[ $n ] ? 0 : 1;
			$count['kept']    += $kept ? 1 : 0;
			$row[ $n ]         = $new;
		}
		return $row;
	}

	/**
	 * A name with the prefix of the copy, where it has that of this site.
	 *
	 * @param string $table  Table.
	 * @param string $column Column.
	 * @param string $name   Name.
	 * @return string
	 */
	private function named( $table, $column, $name ) {
		$from = $this->back ? $this->prefix : $this->site['prefix'];
		$has  = 'option_name' === $column
			? 0 === strcasecmp( $table, $this->site['options'] ) && $from . 'user_roles' === $name
			: 0 === strcasecmp( $table, $this->site['usermeta'] ) && 0 === strncmp( $name, $from, strlen( $from ) );
		return $has ? ( $this->back ? $this->site['prefix'] : $this->prefix ) . substr( $name, strlen( $from ) ) : $name;
	}

	/**
	 * Whether a value has no room in its column: the database would cut it
	 * off without a word. A CHAR counts signs, a TEXT bytes; in a character
	 * set whose signs are not told here, each byte counts.
	 *
	 * @param string $value  Value.
	 * @param array  $column Column.
	 * @return bool
	 */
	private static function too_long( $value, array $column ) {
		if ( null === $column['max'] || strlen( $value ) <= (int) $column['max'] ) {
			return false;
		}
		$signs = in_array( $column['type'], array( 'char', 'varchar' ), true ) && 0 === strpos( $column['charset'], 'utf8' );
		return ! $signs || strlen( (string) preg_replace( '/[\x80-\xbf]+/', '', $value ) ) > (int) $column['max'];
	}

	/* ----------------------------------------------------------- a value */

	/**
	 * A value as the copy has it.
	 *
	 * @param string $value Value.
	 * @param bool   $kept  True where a part of it stayed that has the
	 *                      address or the folder; else as it was.
	 * @return string
	 */
	public function value( string $value, bool &$kept ): string {
		return $this->changed( $value, 0, $kept );
	}

	/**
	 * @param string $text  A value, or one inside another.
	 * @param int    $layer How many serialized values it stands in.
	 * @param bool   $kept  See value().
	 * @return string
	 */
	private function changed( $text, $layer, &$kept ) {
		if ( ! $this->names_it( $text ) ) {
			return $text;
		}
		if ( 1 !== preg_match( self::SERIALIZED, $text ) ) {
			if ( 1 === preg_match( self::WRAPPED, $text ) ) {
				// Its length would be wrong then, and the whole of it lost: better with the address of this site.
				$kept = $kept || 0 !== preg_match( $this->pattern, $text );
				return $text;
			}
			$new = preg_replace_callback( $this->pattern, array( $this, 'put' ), $text );
			if ( null === $new ) {
				$kept = true;
			}
			return $new ?? $text;
		}
		$at   = strspn( $text, " \t\n\r\0\x0B" );
		$lead = substr( $text, 0, $at );
		$some = false;
		$new  = $layer < self::LAYERS ? $this->serialized( $text, $at, $layer + 1, $some ) : null;
		if ( null === $new || '' !== trim( substr( $text, $at ) ) ) {
			$kept = $kept || 0 !== preg_match( $this->pattern, $text );
			return $text;
		}
		$kept = $kept || $some;
		return $lead . $new . substr( $text, $at );
	}

	/**
	 * Whether a text can have the address or the folder at all, in little
	 * time: most have not.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	private function names_it( $text ) {
		foreach ( $this->words as $word ) {
			if ( false !== stripos( $text, $word ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What goes for an address or a folder that is found.
	 *
	 * @param string[] $found What is found, and how its slashes are written.
	 * @return string
	 */
	private function put( array $found ) {
		$more = $found[1] . $this->name;
		return $this->back ? substr( $found[0], 0, -strlen( $more ) ) : $found[0] . $more;
	}

	/**
	 * Make the pattern and the words.
	 *
	 * @return void
	 */
	private function find() {
		$this->pattern = '';
		$this->words   = array();
		if ( '' === $this->name ) {
			return;
		}
		$ways = array();
		foreach ( AB_MCP_Replace_Engine::needles( self::address( $this->site['address'] ) ) as $needle ) {
			$parts = explode( '/', str_replace( '\/', '/', $needle['needle'] ) );
			if ( count( $parts ) > 2 ) {
				$this->words[] = $parts[2];
				$ways[]        = $this->way( '(?<!\\\\)', '\\\\*+/', $parts, 2 ) . AB_MCP_Sync_Canon::BOUNDARY;
				$ways[]        = str_replace( '\:', '(?:\:|%3[Aa])', $this->way( '', '%2[Ff]', $parts, 2 ) ) . self::BOUNDARY_ENCODED;
			}
		}
		foreach ( $this->site['folders'] as $folder ) {
			$parts = preg_split( '#[/\\\\]#', rtrim( $folder, '/\\' ) );
			// The root of the server is the beginning of every path and tells nothing.
			if ( count( $parts ) < 2 ) {
				continue;
			}
			$this->words[] = end( $parts );
			$drive         = '' === $parts[0] ? '' : '|\\\\++';
			$only          = '' === $parts[0] && 2 === count( $parts ) ? self::IN_WORDPRESS : '';
			$ways[]        = $this->way( self::PATH_BEGINS, '\\\\*+/' . $drive, $parts ) . AB_MCP_Sync_Canon::BOUNDARY . $only;
			$ways[]        = $this->way( self::PATH_BEGINS, '%2[Ff]', $parts ) . self::BOUNDARY_ENCODED . $only;
		}
		$this->words   = array_values( array_unique( $this->words ) );
		$this->pattern = array() === $ways ? '' : '#(?|' . implode( '|', array_unique( $ways ) ) . ')#';
	}

	/**
	 * The pattern of an address or a folder, its slashes all written alike.
	 *
	 * @param string   $begins What stands before it.
	 * @param string   $slash  How a slash is written.
	 * @param string[] $parts  What stands between the slashes.
	 * @param int      $host   The place of the host among them, -1 for none.
	 * @return string
	 */
	private function way( $begins, $slash, array $parts, $host = -1 ) {
		if ( $this->back ) {
			$parts[] = $this->name;
		}
		foreach ( $parts as $n => $part ) {
			$parts[ $n ] = $n === $host ? '(?i:' . preg_quote( $part, '#' ) . ')' : preg_quote( $part, '#' );
		}
		return $begins . array_shift( $parts ) . "($slash)" . implode( '\g{1}', $parts );
	}

	/* ------------------------------------------------ a serialized value */

	/**
	 * One serialized value, its texts changed and their lengths right.
	 *
	 * @param string $text  Where it stands in.
	 * @param int    $at    Where it begins; afterwards, where it ended.
	 * @param int    $layer How many serialized values its texts stand in.
	 * @param bool   $kept  See value().
	 * @return string|null Null where it does not read to its end.
	 */
	private function serialized( $text, &$at, $layer, &$kept ) {
		$out  = '';
		$from = $at;
		$open = array();
		do {
			$top = count( $open ) - 1;
			if ( $top >= 0 && 0 === $open[ $top ] ) {
				if ( '}' !== substr( $text, $at, 1 ) ) {
					return null;
				}
				++$at;
				array_pop( $open );
				continue;
			}
			$begins = $at;
			if ( 1 !== preg_match( self::RECORD, $text, $m, 0, $at ) ) {
				return null;
			}
			$at  += strlen( $m[0] );
			$kind = $m[0][0];
			// In a list, a key and its value by turns.
			$key = $top >= 0 && 0 === $open[ $top ] % 2;
			if ( $key && ! in_array( $kind, array( 'i', 's', 'S' ), true ) ) {
				return null;
			}
			if ( $top >= 0 ) {
				--$open[ $top ];
			}
			if ( 'a' === $kind ) {
				$open[] = 2 * (int) $m[1];
			}
			if ( ! isset( $m[2] ) ) {
				continue;
			}
			$long = (int) $m[2];
			if ( 'S' === $kind ) {
				$long = self::hex_length( $text, $at, $long );
			}
			$is  = (string) substr( $text, $at, $long );
			$at += $long;
			if ( strlen( $is ) !== $long ) {
				return null;
			}
			if ( 'O' === $kind || 'C' === $kind ) {
				if ( 1 !== preg_match( self::CLASS_NAME, $is ) || 1 !== preg_match( self::CLASS_HOLDS, $text, $m, 0, $at ) ) {
					return null;
				}
				$at += strlen( $m[0] );
				if ( 'O' === $kind ) {
					$open[] = 2 * (int) $m[1];
					continue;
				}
				$long = (int) $m[1];
				$own  = (string) substr( $text, $at, $long );
				$at  += $long + 1;
				if ( '}' !== substr( $text, $at - 1, 1 ) ) {
					return null;
				}
				$new = $this->own_form( $own, $layer, $kept );
				if ( $new !== $own ) {
					$out .= substr( $text, $from, $begins - $from ) . 'C:' . strlen( $is ) . ':"' . $is . '":' . strlen( $new ) . ':{' . $new . '}';
					$from = $at;
				}
				continue;
			}
			if ( '";' !== substr( $text, $at, 2 ) ) {
				return null;
			}
			$at += 2;
			if ( $key || 'E' === $kind ) {
				continue;
			}
			$plain = 'S' === $kind ? self::from_hex( $is ) : $is;
			if ( null === $plain ) {
				return null;
			}
			$new = $this->changed( $plain, $layer, $kept );
			if ( $new !== $plain ) {
				$out .= substr( $text, $from, $begins - $from ) . $kind . ':' . strlen( $new ) . ':"' . ( 'S' === $kind ? self::to_hex( $new ) : $new ) . '";';
				$from = $at;
			}
		} while ( array() !== $open );
		return $out . substr( $text, $from, $at - $from );
	}

	/**
	 * What a class has written by itself (C:): serialized values, one or
	 * several, as the lists of PHP write them, or JSON. Any other form can
	 * have lengths of its own and stays.
	 *
	 * @param string $own   What it has written.
	 * @param int    $layer How many serialized values it stands in.
	 * @param bool   $kept  See value().
	 * @return string
	 */
	private function own_form( $own, $layer, &$kept ) {
		if ( ! $this->names_it( $own ) ) {
			return $own;
		}
		$out  = '';
		$some = false;
		for ( $at = 0, $end = strlen( $own ); $at < $end; ) {
			if ( 1 === preg_match( self::BETWEEN, $own, $m, 0, $at ) ) {
				$out .= $m[0];
				$at  += strlen( $m[0] );
				continue;
			}
			$new = $layer < self::LAYERS ? $this->serialized( $own, $at, $layer + 1, $some ) : null;
			if ( null === $new ) {
				$out = null;
				break;
			}
			$out .= $new;
		}
		if ( null !== $out ) {
			$kept = $kept || $some;
			return $out;
		}
		if ( is_array( json_decode( $own, true ) ) ) {
			return $this->changed( $own, $layer, $kept );
		}
		$kept = $kept || 0 !== preg_match( $this->pattern, $own );
		return $own;
	}

	/**
	 * How many bytes a text takes whose bytes past ASCII are written "\c3"
	 * (S:).
	 *
	 * @param string $text Where it stands in.
	 * @param int    $at   Where it begins.
	 * @param int    $long How many bytes it says.
	 * @return int
	 */
	private static function hex_length( $text, $at, $long ) {
		$takes = $long;
		do {
			$was   = $takes;
			$takes = $long + 2 * substr_count( (string) substr( $text, $at, $was ), '\\' );
		} while ( $takes > $was && $at + $was < strlen( $text ) );
		return $takes;
	}

	/**
	 * @param string $hex A text of S:.
	 * @return string|null Null where it is not written the way to_hex() does,
	 *                     so there would be no way back to its bytes.
	 */
	private static function from_hex( $hex ) {
		$plain = (string) preg_replace_callback( '/\\\\([0-9a-f]{2})/', static fn( $m ) => (string) hex2bin( $m[1] ), $hex );
		return self::to_hex( $plain ) === $hex ? $plain : null;
	}

	/**
	 * @param string $plain Text.
	 * @return string As S: has it.
	 */
	private static function to_hex( $plain ) {
		return (string) preg_replace_callback( '/[^\x20-\x5b\x5d-\x7e]/', static fn( $m ) => '\\' . bin2hex( $m[0] ), $plain );
	}
}
