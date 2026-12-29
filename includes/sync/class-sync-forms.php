<?php
/**
 * The forms of other plugins a page shows. The takeover brings no form, so
 * what calls one goes only where the call leads to the same form on both
 * sites.
 *
 * A CALL is a shortcode or a block of PLUGINS. On each site it leads to an
 * entry of that plugin, or to none, found as the plugin itself finds it:
 * Contact Form 7 by the beginning of the hash, else the number, else the
 * title; every other one by the number. TWO ENTRIES ARE THE SAME FORM where
 * their number and the time they were made are the same: the copy is an image
 * of the live site, so what was there before the copy was made agrees in both,
 * also once it was renamed or edited, and what came later never does.
 *
 * An object of the copy goes where the object it is written over on this site
 * makes the very same call already, or where the call leads to the same form
 * here. Else it stays, also where a call or its entry does not read.
 *
 * The copy sends with the line of an object each call and its entry there
 * (named(), field forms), to a live site that announced it takes them
 * (for_order()). Without them a call counts as one with no entry.
 *
 * Shortcodes are read as everywhere in the takeover
 * (AB_MCP_Sync_Refs::shortcode_units()): one written out as text ([[…]], or
 * in a code block, where the editor stores its bracket encoded) is no call.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-canon.php';
require_once __DIR__ . '/class-sync-refs.php';
require_once __DIR__ . '/class-sync-rows.php';

/**
 * Class AB_MCP_Sync_Forms
 */
final class AB_MCP_Sync_Forms {

	/** Contact Form 7, which finds a form by more than its number. */
	const CF7 = 'contact-form-7';

	/** The shortcode of its versions before 3.0, whose first attribute is a number of its own. */
	const CF7_OLD = 'contact-form';

	/**
	 * The plugins, the one list: their shortcodes, their block with the
	 * attribute that names the form, and where an entry is: a type of post
	 * (its time is post_date_gmt), or a table with the column of its time and,
	 * where it has one, the column and the value of an entry in its trash.
	 */
	const PLUGINS = array(
		self::CF7      => array(
			'shortcodes' => array( self::CF7, self::CF7_OLD ),
			'block'      => array( 'contact-form-7/contact-form-selector', 'id' ),
			'type'       => 'wpcf7_contact_form',
		),
		'wpforms'      => array(
			'shortcodes' => array( 'wpforms' ),
			'block'      => array( 'wpforms/form-selector', 'formId' ),
			'type'       => 'wpforms',
		),
		'forminator'   => array(
			'shortcodes' => array( 'forminator_form' ),
			'type'       => 'forminator_forms',
		),
		'ninja-forms'  => array(
			'shortcodes' => array( 'ninja_form' ),
			'table'      => array( 'nf3_forms', 'created_at' ),
		),
		'fluentform'   => array(
			'shortcodes' => array( 'fluentform' ),
			'table'      => array( 'fluentform_forms', 'created_at' ),
		),
		'formidable'   => array(
			'shortcodes' => array( 'formidable' ),
			'table'      => array( 'frm_forms', 'created_at', 'status', 'trash' ),
		),
		'gravityforms' => array(
			'shortcodes' => array( 'gravityform' ),
			'table'      => array( 'gf_form', 'date_created', 'is_trash', '1' ),
		),
	);

	/** The lock of an object that stays for a form: that of a number whose object is not the same one here, with the fact form. */
	const LOCK = '*:possible_reference';

	/** @var bool Whether the lines of this site name the calls of an object; false while it answers a live site that did not announce it takes them. */
	private static $named = true;

	/**
	 * Run something that reads this site for a live site that announced
	 * whether it takes the calls (AB_MCP_Sync_Order::FORMS).
	 *
	 * @param bool     $open Whether it announced it.
	 * @param callable $run  What reads.
	 * @return mixed What it gives.
	 */
	public static function for_order( $open, callable $run ) {
		$was         = self::$named;
		self::$named = true === $open;
		try {
			return $run();
		} finally {
			self::$named = $was;
		}
	}

	/**
	 * The field forms of a line: each call of the contents of an object with
	 * its entry on this site.
	 *
	 * @param string[] $texts The contents (post_content, texts_of_widget()).
	 * @return string[] Each a list as AB_MCP_Sync_Canon::encode() writes it: plugin, id, title, number and time of the entry (0 for none).
	 */
	public static function named( array $texts ) {
		$out = array();
		foreach ( self::$named ? self::calls( $texts ) : array() as $call ) {
			$entry = self::entry( $call );
			$out[] = AB_MCP_Sync_Canon::encode( array_merge( $call, array( $entry[0], $entry[1] ) ) );
		}
		return $out;
	}

	/**
	 * The texts of a widget that WordPress shows as contents
	 * (AB_MCP_Sync_Refs::WIDGETS).
	 *
	 * @param string $base     The widget (text, block, …).
	 * @param mixed  $settings Its settings, unpacked.
	 * @return string[]
	 */
	public static function texts_of_widget( $base, $settings ) {
		$fields = array_keys( AB_MCP_Sync_Refs::WIDGETS[ $base ] ?? array(), 'content', true );
		return array_values( array_filter( array_intersect_key( is_array( $settings ) ? $settings : array(), array_flip( $fields ) ), 'is_string' ) );
	}

	/**
	 * Whether an object of the copy stays there for a form it shows.
	 *
	 * @param string[] $there The field forms of its line.
	 * @param string[] $here  That of the object it would be written over on this site; none for a new one.
	 * @return bool
	 */
	public static function holds( array $there, array $here ) {
		return array() !== self::held( $there, $here );
	}

	/**
	 * The calls that hold an object (holds()).
	 *
	 * @param string[] $there See holds().
	 * @param string[] $here  See holds().
	 * @return array[] Each as read() gives it; without a plugin where it does not read.
	 */
	private static function held( array $there, array $here ) {
		$out  = array();
		$same = array();
		foreach ( $here as $text ) {
			$call = self::read( $text );
			if ( null !== $call ) {
				$same[ self::key( $call ) ] = true;
			}
		}
		foreach ( $there as $text ) {
			$call = self::read( $text );
			if ( null === $call ) {
				$out[] = array( '?', '', '', 0, 0 );
				continue;
			}
			if ( isset( $same[ self::key( $call ) ] ) ) {
				continue;
			}
			$entry = self::entry( $call );
			if ( $entry[0] < 1 || $entry[1] < 1 || array( $call[3], $call[4] ) !== $entry ) {
				$out[] = $call;
			}
		}
		return $out;
	}

	/**
	 * The same asked of the contents of a package, before the first write and
	 * right before the write of an object: also where its line names no call,
	 * as that of an older copy, and for what the report did not hold back.
	 *
	 * @param array           $line    The line of the package.
	 * @param string          $kind    Its kind.
	 * @param string|int|null $live_id The object here, null for a new one.
	 * @param array           $source  AB_MCP_Sync_Inventory::source() of this site.
	 * @return WP_Error|null
	 */
	public static function refusal( array $line, $kind, $live_id, array $source ) {
		$texts = array();
		if ( 'post' === $kind ) {
			$texts[] = AB_MCP_Sync_Post_Writer::bytes( $line['content']['row']['post_content'] ?? '' );
		} elseif ( 'widget_area' === $kind ) {
			foreach ( (array) ( $line['content']['meta'] ?? array() ) as $one ) {
				$read  = AB_MCP_Sync_Canon::unserialized( (string) AB_MCP_Sync_Post_Writer::bytes( $one[1] ) );
				$texts = array_merge( $texts, self::texts_of_widget( (string) preg_replace( '/-\d+\z/', '', (string) AB_MCP_Sync_Post_Writer::bytes( $one[0] ) ), $read['ok'] ? $read['value'] : null ) );
			}
		}
		$calls = self::calls( $texts );
		if ( array() === $calls ) {
			return null;
		}
		$known = array();
		foreach ( (array) ( $line['forms'] ?? array() ) as $text ) {
			$call = self::read( $text );
			if ( null !== $call ) {
				$known[ self::key( $call ) ] = $text;
			}
		}
		$there = array_map( static fn( array $call ): string => $known[ self::key( $call ) ] ?? AB_MCP_Sync_Canon::encode( array_merge( $call, array( 0, 0 ) ) ), $calls );
		$of    = null === $live_id ? null : AB_MCP_Sync_Db_Kinds::for_pair( $kind );
		$here  = null === $of ? array() : $of->canonical( array( 'kind' => $kind, 'ref' => (string) $live_id, 'source' => $source ) );
		$held  = self::held( $there, is_array( $here ) ? (array) ( $here['forms'] ?? array() ) : array() );
		if ( array() === $held ) {
			return null;
		}
		$missing = array_map( static fn( array $call ): array => array( 'space' => $call[0], 'id' => $call[3] > 0 ? $call[3] : (int) $call[1] ), $held );
		return AB_MCP_Sync_Post_Writer::locked( self::LOCK, AB_MCP_Sync_Post_Writer::missing_text( $missing ), array( 'form' => '1' ) );
	}

	/**
	 * The calls of contents, each once.
	 *
	 * @param string[] $texts The contents.
	 * @return array<int,array{0:string,1:string,2:string}> Plugin, id as written, title (Contact Form 7).
	 */
	private static function calls( array $texts ) {
		$out = array();
		foreach ( $texts as $text ) {
			$text = (string) $text;
			foreach ( self::PLUGINS as $plugin => $of ) {
				foreach ( $of['shortcodes'] as $tag ) {
					// The name of the block of each holds that of its shortcode as well.
					if ( false !== strpos( $text, $tag ) ) {
						$parser = new WP_Block_Parser();
						self::walk( $parser->parse( $text ), $out, 0 );
						continue 3;
					}
				}
			}
		}
		return array_values( $out );
	}

	/**
	 * @param array $blocks Parsed blocks.
	 * @param array $out    Calls by key().
	 * @param int   $depth  Nesting; what is nested deeper is locked by the canonical form.
	 */
	private static function walk( array $blocks, array &$out, $depth ) {
		foreach ( $depth > AB_MCP_Sync_Refs::MAX_NESTING ? array() : $blocks as $block ) {
			$name = (string) ( $block['blockName'] ?? '' );
			foreach ( self::PLUGINS as $plugin => $of ) {
				if ( $name === ( $of['block'][0] ?? null ) ) {
					$atts = (array) ( $block['attrs'] ?? array() );
					$cf7  = self::CF7 === $plugin;
					$id   = $cf7 && ! empty( $atts['hash'] ) ? $atts['hash'] : ( $atts[ $of['block'][1] ] ?? '' );
					// One nobody chose a form in shows none.
					if ( ! empty( $id ) || ( $cf7 && ! empty( $atts['title'] ) ) ) {
						self::add( $out, $plugin, $id, $cf7 ? $atts['title'] ?? '' : '' );
					}
					// Its shortcode inside says the same.
					continue 2;
				}
			}
			foreach ( (array) ( $block['innerContent'] ?? array() ) as $chunk ) {
				foreach ( is_string( $chunk ) ? AB_MCP_Sync_Refs::shortcode_units( $chunk ) : array() as $unit ) {
					foreach ( $unit['escaped'] ? array() : self::PLUGINS as $plugin => $of ) {
						if ( in_array( $unit['tag'], $of['shortcodes'], true ) ) {
							$old = self::CF7_OLD === $unit['tag'];
							self::add( $out, $plugin, $old ? '~' . (int) reset( $unit['atts'] ) : $unit['atts']['id'] ?? '', self::CF7 === $plugin && ! $old ? $unit['atts']['title'] ?? '' : '' );
						}
					}
				}
			}
			self::walk( (array) ( $block['innerBlocks'] ?? array() ), $out, $depth + 1 );
		}
	}

	/**
	 * @param array  $out    Calls by key().
	 * @param string $plugin Plugin.
	 * @param mixed  $id     As written.
	 * @param mixed  $title  As written.
	 */
	private static function add( array &$out, $plugin, $id, $title ) {
		$call                      = array( (string) $plugin, is_scalar( $id ) ? trim( (string) $id ) : '', is_scalar( $title ) ? trim( (string) $title ) : '' );
		$out[ self::key( $call ) ] = $call;
	}

	/**
	 * What makes a call the very same one.
	 *
	 * @param array $call Call, with or without its entry.
	 * @return string
	 */
	private static function key( array $call ) {
		return implode( "\0", array_slice( $call, 0, 3 ) );
	}

	/**
	 * An entry of the field forms (named()).
	 *
	 * @param mixed $text As the line has it.
	 * @return array{0:string,1:string,2:string,3:int,4:int}|null Null where it is none.
	 */
	private static function read( $text ) {
		$call = is_string( $text ) ? json_decode( $text, true ) : null;
		return is_array( $call ) && array( 'string', 'string', 'string', 'integer', 'integer' ) === array_map( 'gettype', $call ) && isset( self::PLUGINS[ $call[0] ] ) ? $call : null;
	}

	/**
	 * The entry a call leads to on this site.
	 *
	 * @param array $call Call.
	 * @return array{0:int,1:int} Its number and the time it was made; 0 for none, or one that does not read.
	 */
	private static function entry( array $call ) {
		list( $plugin, $id, $title ) = $call;
		$of     = self::PLUGINS[ $plugin ];
		$number = 1 === preg_match( '/^[1-9][0-9]{0,18}\z/', $id ) ? (int) $id : 0;
		if ( isset( $of['table'] ) ) {
			return $number > 0 ? AB_MCP_Sync_Rows::form_row( $of['table'], $number ) : array( 0, 0 );
		}
		if ( self::CF7 !== $plugin ) {
			return $number > 0 ? AB_MCP_Sync_Rows::form_post( $of['type'], 'number', $number ) : array( 0, 0 );
		}
		// wpcf7_contact_form_tag_func().
		if ( '~' === substr( $id, 0, 1 ) ) {
			return AB_MCP_Sync_Rows::form_post( $of['type'], 'old', (int) substr( $id, 1 ) );
		}
		$ways = array(
			'hash'   => 1 === preg_match( '/^[0-9a-f]{7,}\z/', $id ) ? $id : null,
			'number' => (int) $id > 0 ? (int) $id : null,
			'title'  => '' !== $title ? $title : null,
		);
		foreach ( array_filter( $ways, 'is_scalar' ) as $by => $value ) {
			$entry = AB_MCP_Sync_Rows::form_post( $of['type'], $by, $value );
			if ( $entry[0] > 0 ) {
				return $entry;
			}
		}
		return array( 0, 0 );
	}
}
