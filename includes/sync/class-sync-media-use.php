<?php
/**
 * Where this site uses a file of its media library: the one question a step
 * asks before it takes an image out. It reads the rows of the database alone,
 * writes nothing and keeps no answer, so a step that asks right before it
 * removes a file hears how the site is then.
 *
 * THE ANSWER, uses(): for each image none, used (with places, at most PLACES)
 * or unsure. An image taken out although something shows it is the harm, so
 * whatever is in doubt is unsure, never none: a query that failed, the time
 * that is over, a file list or a value that does not read, a number nobody
 * can say the meaning of. Unsure holds an image as used does.
 *
 * BY THE NAME of each of its files, all sizes, in every column of text of
 * every table of this site, as a whole name (another-logo.jpg is not
 * logo.jpg) and, where a folder stands before it, in that folder
 * (named()).
 *
 * BY ITS NUMBER, where a field names an image: the featured image, blocks and
 * shortcodes (AB_MCP_Sync_Refs), galleries and players without numbers, which
 * show what is attached to a page (bare()), menu items, widgets, the core
 * options, the settings of every theme, the fields of ACF and Elementor, each
 * by its reader. The same number in any other field of a post, a term, a user
 * or an option is unsure; where the core holds a plain number there, it is
 * none.
 *
 * NOT ASKED: the rows of the image itself, revisions, what lies in the trash
 * with its fields, transients, what this plugin keeps, what WordPress and
 * plugins note of a post for themselves (AB_MCP_Sync_Exclusions), the file
 * lists of other attachments (a file two of them share is the question of the
 * writer), and DIRECTORIES.
 *
 * NOT SEEN: a number in a table of a plugin, a name in a column of type blob,
 * packed or encoded data, and what the code of a theme names.
 *
 * It reads the rows page by page and looks the names and numbers of a row up
 * in PHP: measured with 20,000 posts and 200,000 fields, 100 images take as
 * long as one, where a LIKE for each name takes far longer.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-acf.php';
require_once __DIR__ . '/class-sync-canon.php';
require_once __DIR__ . '/class-sync-db-kinds.php';
require_once __DIR__ . '/class-sync-elementor.php';
require_once __DIR__ . '/class-sync-exclusions.php';
require_once __DIR__ . '/class-sync-field-refs.php';
require_once __DIR__ . '/class-sync-kinds.php';
require_once __DIR__ . '/class-sync-media.php';
require_once __DIR__ . '/class-sync-option-schema.php';
require_once __DIR__ . '/class-sync-refs.php';
require_once __DIR__ . '/class-sync-rows.php';
require_once __DIR__ . '/class-sync-urls.php';

/**
 * Class AB_MCP_Sync_Media_Use
 */
final class AB_MCP_Sync_Media_Use {

	/** The seconds one question takes at most; what is not answered by then is unsure. */
	const SECONDS = 5;

	/** Places named for each image at most. */
	const PLACES = 10;

	/** Rows read at a time. */
	const PAGE = 200;

	/**
	 * Bytes of a row read with its page, and of the larger ones read together
	 * after it (a row larger than that by itself): what is held at a time has
	 * a limit however long the pages of a site are.
	 */
	const SMALL = 16384;
	const BYTES = 4194304;

	/** Bytes of a cell read from a table that has no such key (rows_like()). */
	const LARGE = 131072;

	/**
	 * Tables that hold a row for every image or for every image of a page,
	 * copied from the contents and fields read here, also from a page in the
	 * trash. Measured with Yoast SEO 29.1, Rank Math 1.0.285, WooCommerce
	 * 11.4.1, Elementor 4.4.4 and ACF 6.8.13.1: only Yoast SEO keeps such.
	 */
	const DIRECTORIES = array( 'yoast_indexable', 'yoast_seo_links' );

	/** The columns of a post read as contents. */
	const CONTENTS = array( 'post_content', 'post_excerpt', 'post_content_filtered' );

	/** The types of post shown inside other pages: a gallery without numbers there shows what is attached to any of them. */
	const ELSEWHERE = array( 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation' );

	/** Fields of a menu item with a number that is no image: the item above, and since when it belongs to no menu. */
	const PLAIN_META = array( '_menu_item_menu_item_parent', '_menu_item_orphaned' );

	/** Options of the core with a number no schema names (AB_MCP_Sync_Option_Schema::CORE): one that is an image, and those that are none. */
	const IMAGE_OPTIONS = array( 'site_logo' );
	const PLAIN_OPTIONS = array( 'mailserver_port', 'user_count' );

	/**
	 * Options in which a theme keeps what its Customizer shows, copied from its
	 * settings with their values: no page reads them, and the theme makes them
	 * anew as the Customizer opens, so an image out of the settings would seem
	 * in use for good. Read in Astra 4.14.5 (prepare_customizer_javascript_configs()).
	 */
	const THEME_COPIES = array( 'astra_partials_config_cache' );

	/** Settings of a theme the core keeps there, with numbers that are no image. */
	const PLAIN_THEME = array( 'custom_css_post_id', 'nav_menu_locations' );

	/** Fields of a user the core keeps, without the prefix of the site, and how the names of the others end (the items per page of a list). */
	const PLAIN_USER     = array( 'user_level', 'dashboard_quick_press_last_post_id', 'user-settings-time', 'nav_menu_recently_edited' );
	const PLAIN_USER_END = '_per_page';

	/**
	 * Core shortcodes that show what is attached to a page where they name no
	 * file: the types they show, and the attributes that name one
	 * (gallery_shortcode(), wp_playlist_shortcode(), wp_audio_shortcode(),
	 * wp_video_shortcode(), wp-includes/media.php).
	 */
	const ATTACHED = array(
		'gallery'  => array( array( 'image/' ), array( 'ids', 'include' ) ),
		'playlist' => array( array( 'audio/', 'video/' ), array( 'ids', 'include' ) ),
		'audio'    => array( array( 'audio/' ), array( 'src', 'mp3', 'ogg', 'flac', 'm4a', 'wav' ) ),
		'video'    => array( array( 'video/' ), array( 'src', 'mp4', 'm4v', 'webm', 'ogv', 'flv' ) ),
	);

	/** The characters of a file name this search knows. */
	const LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789._-';

	/** The clock; a callable returning seconds, null for microtime(). Set by tests only. */
	public static $clock = null;

	/** @var array<int,true> The images asked. */
	private $ids = array();

	/** @var array<int,true> Those whose files cannot be searched by name. */
	private $unnamed = array();

	/** @var array<string,array{0:int,1:string}[]> Name in lower case => the images with such a file, and its folder. */
	private $names = array();

	/** @var string[] What the names of each image begin with (table_of()). */
	private $stems = array();

	/** @var string The pattern of the endings of the names, '' without one. */
	private $ends = '';

	/** @var string The pattern of a number as long as the shortest asked. */
	private $digits = '';

	/** @var array<int,array{0:int,1:string,2:bool}> Attached images: the post above, the type, whether that post is outside the trash. */
	private $children = array();

	/** @var string The path of the uploads in an address, in lower case, '' where not known. */
	private $base = '';

	/** @var array AB_MCP_Sync_Canon::context(). */
	private $ctx = array();

	/** @var float Until when. */
	private $until = 0.0;

	/** @var bool Whether something was not read. */
	private $failed = false;

	/** @var array<int,array<string,array>> By image, the places that use it. */
	private $sure = array();

	/** @var array<int,array<string,array>> By image, the places that may. */
	private $doubt = array();

	/** @var array<int,array|false> Posts asked for a field: type and status. */
	private $posts = array();

	/**
	 * Where this site uses each of these files of its media library.
	 *
	 * @param int[] $ids     Attachments.
	 * @param float $seconds The time it takes at most.
	 * @return array<int,array{state:string,places:array<int,array{in:string,id:int|string,at:string}>}>
	 *         By id: none, used or unsure, and where: post, term, user, option
	 *         or the name of a table, the id there (of an option its name) and
	 *         the column, the field or the setting. For unsure the places that
	 *         are in doubt, none where the search did not end or could
	 *         not look for a name of its files.
	 */
	public static function uses( array $ids, $seconds = self::SECONDS ) {
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		if ( array() === $ids ) {
			return array();
		}
		$ask        = new self();
		$ask->until = self::now() + (float) $seconds;
		$ask->search( $ids );
		$out = array();
		foreach ( $ids as $id ) {
			$sure       = $ask->sure[ $id ] ?? array();
			$doubt      = $ask->doubt[ $id ] ?? array();
			$known      = ! $ask->failed && isset( $ask->ids[ $id ] ) && ! isset( $ask->unnamed[ $id ] );
			$out[ $id ] = array(
				'state'  => array() !== $sure ? 'used' : ( $known && array() === $doubt ? 'none' : 'unsure' ),
				// Of a search that did not end none in doubt: whoever looks there only would delete what the rest may show.
				'places' => array_values( array() !== $sure ? $sure : ( $known ? $doubt : array() ) ),
			);
		}
		return $out;
	}

	private function __construct() {}

	/* ---------------------------------------------------------- the search */

	/**
	 * @param int[] $ids Attachments.
	 */
	private function search( array $ids ) {
		global $wpdb;
		$columns = AB_MCP_Sync_Media::text_columns();
		$keys    = $this->int_keys();
		$own     = AB_MCP_Sync_Canon::own_addresses();
		if ( null === $columns || null === $keys || null === $own || ! isset( $columns[ $wpdb->posts ] ) || ! $this->ask( $ids ) ) {
			$this->failed = true;
			return;
		}
		$this->ctx         = AB_MCP_Sync_Canon::context( $own, null, AB_MCP_Sync_Urls::routes(), $own );
		$this->ctx['utf8'] = AB_MCP_Sync_Rows::utf8();
		$this->in_posts( $columns[ $wpdb->posts ] );
		$this->in_meta( 'post', $wpdb->postmeta, 'meta_id', 'post_id' );
		$this->in_options();
		$this->in_meta( 'term', $wpdb->termmeta, 'meta_id', 'term_id' );
		$this->in_meta( 'user', $wpdb->usermeta, 'umeta_id', 'user_id' );
		$read = array( $wpdb->posts, $wpdb->postmeta, $wpdb->options, $wpdb->termmeta, $wpdb->usermeta );
		foreach ( self::DIRECTORIES as $name ) {
			$read[] = $wpdb->prefix . $name;
		}
		foreach ( $columns as $table => $list ) {
			if ( ! in_array( $table, $read, true ) && 0 !== strpos( $table, $wpdb->prefix . 'ab_mcp_' ) ) {
				$this->in_table( $table, $list, $keys[ $table ] ?? '' );
			}
		}
	}

	/**
	 * What is looked for: the names, numbers and pages of the images.
	 *
	 * @param int[] $ids Attachments.
	 * @return bool False where a row could not be read.
	 */
	private function ask( array $ids ) {
		global $wpdb;
		$rows = $this->select( "SELECT ID, post_type, post_parent, post_mime_type FROM {$wpdb->posts} WHERE ID IN ( " . implode( ', ', $ids ) . ' )' );
		if ( null === $rows ) {
			return false;
		}
		$ends    = array();
		$parents = array();
		foreach ( $rows as $row ) {
			if ( 'attachment' !== $row['post_type'] ) {
				continue; // No file of the library: not known, so unsure.
			}
			$id               = (int) $row['ID'];
			$this->ids[ $id ] = true;
			$list             = AB_MCP_Sync_Media::list_here( $id );
			$paths            = null === $list || array() !== $list['problems'] ? array() : array_column( $list['files'], 'path' );
			$stem             = null;
			foreach ( $paths as $path ) {
				$at   = (int) strrpos( '/' . $path, '/' );
				$name = AB_MCP_Sync_Media::fold( substr( $path, $at ) );
				if ( 1 !== preg_match( '/^[a-z0-9._-]*[a-z0-9_-]\.([a-z0-9]+)\z/', $name, $m ) ) {
					$this->unnamed[ $id ] = true;
					continue;
				}
				$ends[ $m[1] ]          = true;
				$this->names[ $name ][] = array( $id, AB_MCP_Sync_Media::fold( rtrim( substr( $path, 0, $at ), '/' ) ) );
				$stem                   = null === $stem ? $name : substr( $name, 0, strspn( $name ^ $stem, "\0" ) );
			}
			if ( null === $stem ) {
				$this->unnamed[ $id ] = true;
			} else {
				$this->stems[] = $stem;
			}
			if ( (int) $row['post_parent'] > 0 ) {
				$parents[]             = (int) $row['post_parent'];
				$this->children[ $id ] = array( (int) $row['post_parent'], (string) $row['post_mime_type'], true );
			}
		}
		$above = AB_MCP_Sync_Rows::there( 'post', array_values( array_unique( $parents ) ) );
		if ( null === $above ) {
			return false;
		}
		foreach ( $this->children as $id => $child ) {
			$this->children[ $id ][2] = 'trash' !== ( $above[ $child[0] ]['post_status'] ?? 'trash' );
		}
		$this->ends   = array() === $ends ? '' : '/\.(?:' . implode( '|', array_map( 'strval', array_keys( $ends ) ) ) . ')(?![A-Za-z0-9_-])/i';
		$this->digits = '/[0-9]{' . ( array() === $this->ids ? 1 : strlen( (string) min( array_keys( $this->ids ) ) ) ) . ',}/';
		$this->base   = strtolower( trim( (string) wp_parse_url( (string) AB_MCP_Sync_Rows::uploads_url(), PHP_URL_PATH ), '/' ) );
		return true;
	}

	/**
	 * @param string[] $columns The columns of text of the posts.
	 */
	private function in_posts( array $columns ) {
		global $wpdb;
		foreach ( $this->rows( $wpdb->posts, 'ID', $columns, "post_type <> 'revision' AND post_status <> 'trash'" ) as $id => $row ) {
			$type = (string) ( $row['post_type'] ?? '' );
			if ( AB_MCP_Sync_Exclusions::post_type( $type ) ) {
				continue;
			}
			if ( 'attachment' === $type ) {
				unset( $row['guid'] ); // The address of its own file (the head of this class).
			}
			if ( ! $this->hit( $row ) ) {
				continue;
			}
			foreach ( $row as $column => $cell ) {
				$place = self::place( 'post', $id, $column );
				$this->by_name( $cell, $place );
				if ( in_array( $column, self::CONTENTS, true ) ) {
					$this->value( $cell, $place, in_array( $type, self::ELSEWHERE, true ) ? 0 : $id );
				}
			}
		}
	}

	/**
	 * @param string $in     post, term or user.
	 * @param string $table  Its table of fields.
	 * @param string $key    The key of a row.
	 * @param string $object The column with the object.
	 */
	private function in_meta( $in, $table, $key, $object ) {
		$files = 'post' === $in ? "meta_key NOT IN ( '" . implode( "', '", AB_MCP_Sync_Media::META_KEYS ) . "' )" : '1 = 1';
		foreach ( $this->rows( $table, $key, array( $object, 'meta_key', 'meta_value' ), $files ) as $row ) {
			$raw = (string) $row['meta_value'];
			if ( ! $this->hit( array( $raw ) ) ) {
				continue;
			}
			$id    = (int) $row[ $object ];
			$name  = (string) $row['meta_key'];
			$place = self::place( $in, $id, $name );
			if ( 'post' !== $in ) {
				$this->by_name( $raw, $place );
				if ( 'user' !== $in || ! self::plain_user( $name ) ) {
					$this->value( $raw, $place, 0 );
				}
				continue;
			}
			$post = $this->post( $id );
			if ( AB_MCP_Sync_Exclusions::post_meta( $name ) || ( is_array( $post ) && ( 'trash' === $post['post_status'] || AB_MCP_Sync_Exclusions::post_type( $post['post_type'] ) ) ) ) {
				continue;
			}
			$this->by_name( $raw, $place );
			$this->field( $id, is_array( $post ) ? (string) $post['post_type'] : '', $name, $raw, $place );
		}
	}

	/**
	 * The numbers in a field of a post, by what the field is.
	 *
	 * @param int    $id    Post.
	 * @param string $type  Its type.
	 * @param string $key   Meta key.
	 * @param string $raw   As stored.
	 * @param array  $place Place.
	 */
	private function field( $id, $type, $key, $raw, array $place ) {
		$numbers = $this->numbers( $raw );
		$target  = AB_MCP_Sync_Field_Refs::target( $key );
		if ( '_menu_item_object_id' === $key ) {
			foreach ( $numbers as $n ) {
				$items = AB_MCP_Sync_Rows::items_with( $key, $n, 'post_type' );
				if ( null === $items ) {
					$this->failed = true;
				} elseif ( in_array( $id, $items, true ) ) {
					$this->add( true, $n, $place );
				}
			}
			return;
		}
		if ( in_array( $key, self::PLAIN_META, true ) || in_array( $key, AB_MCP_Sync_Field_Refs::PLAIN, true ) || 'term' === ( $target['space'] ?? '' ) ) {
			return;
		}
		if ( '_thumbnail_id' === $key || null !== $target ) {
			$this->value( $raw, $place, $id, true );
			return;
		}
		if ( in_array( $key, array( AB_MCP_Sync_Elementor::DATA, AB_MCP_Sync_Elementor::SETTINGS ), true ) ) {
			$this->elementor( $id, $key, $raw, $place );
			return;
		}
		$acf = $this->acf( $id, $type, $key );
		if ( in_array( $acf, array( 'plain', 'password' ), true ) || 0 === strpos( $acf, 'term' ) ) {
			return;
		}
		if ( 'content' === $acf ) {
			$this->text( $raw, $place, $id );
			return;
		}
		$this->value( $raw, $place, $id, in_array( $acf, array( 'attachment', 'post', 'posts', 'links', 'icon' ), true ) );
	}

	/**
	 * What kind a field of ACF is (AB_MCP_Sync_Acf::KINDS), '' for none.
	 *
	 * @param int    $id   Post.
	 * @param string $type Its type.
	 * @param string $key  Meta key.
	 * @return string
	 */
	private function acf( $id, $type, $key ) {
		if ( ! function_exists( 'acf_get_field' ) ) {
			return '';
		}
		$rows = AB_MCP_Sync_Rows::meta( 'post', $id );
		if ( null === $rows ) {
			$this->failed = true;
			return '';
		}
		return (string) ( AB_MCP_Sync_Acf::fields( $rows, $type )[ $key ][1] ?? '' );
	}

	/**
	 * A page of Elementor: the numbers it names a file or a link by, those
	 * nobody knows, and the texts in it.
	 *
	 * @param int    $id    Post.
	 * @param string $key   Meta key.
	 * @param string $raw   As stored.
	 * @param array  $place Place.
	 */
	private function elementor( $id, $key, $raw, array $place ) {
		$named = AB_MCP_Sync_Elementor::named( $key, $raw );
		if ( null === $named ) {
			$this->doubts( $this->numbers( $raw ), $place );
			return;
		}
		foreach ( $named as list( $n ) ) {
			$this->add( true, (int) $n, $place );
		}
		$this->doubts( (array) AB_MCP_Sync_Elementor::numbers( $key, $raw ), $place );
		$value = AB_MCP_Sync_Canon::unserialized( $raw )['value'];
		$this->walk( is_string( $value ) ? AB_MCP_Sync_Canon::json_text( $value ) : $value, $place, $id, null );
	}

	/** The options, each by what it is. */
	private function in_options() {
		global $wpdb;
		$where = $wpdb->prepare( 'option_name NOT LIKE %s AND option_name NOT LIKE %s', $wpdb->esc_like( '_transient_' ) . '%', $wpdb->esc_like( '_site_transient_' ) . '%' );
		foreach ( $this->rows( $wpdb->options, 'option_id', array( 'option_name', 'option_value' ), $where ) as $row ) {
			$name = (string) $row['option_name'];
			$raw  = (string) $row['option_value'];
			if ( ! $this->hit( array( $raw ) ) || in_array( $name, self::THEME_COPIES, true ) || AB_MCP_Sync_Exclusions::option( $name ) ) {
				continue;
			}
			$place  = self::place( 'option', $name, '' );
			$schema = AB_MCP_Sync_Option_Schema::CORE[ $name ] ?? null;
			$is     = AB_MCP_Sync_Kinds::option( $name );
			if ( null !== $schema ) {
				if ( 'post' === ( $schema['space'] ?? '' ) ) {
					$this->value( $raw, $place, 0, true );
				}
			} elseif ( 0 === strpos( $name, 'widget_' ) ) {
				$this->widgets( substr( $name, 7 ), $raw, $place );
			} elseif ( 0 === strpos( $name, 'theme_mods_' ) || isset( AB_MCP_Sync_Kinds::THEME_ROWS[ $name ] ) ) {
				$this->theme( $name, $raw, $place );
			} elseif ( 'option' === $is['kind'] && ! in_array( $name, self::PLAIN_OPTIONS, true ) ) {
				$this->value( $raw, $place, 0, in_array( $name, self::IMAGE_OPTIONS, true ) );
			}
			// Last: a widget or a setting that names it is noted by itself (add()).
			$this->by_name( $raw, $place );
		}
	}

	/**
	 * The widgets of one kind, wherever they stand, also in no area.
	 *
	 * @param string $base  Kind of widget.
	 * @param string $raw   The row.
	 * @param array  $place Place.
	 */
	private function widgets( $base, $raw, array $place ) {
		$read = AB_MCP_Sync_Canon::unserialized( $raw );
		if ( ! $read['ok'] || ! is_array( $read['value'] ) ) {
			$this->doubts( $this->numbers( $raw ), $place );
			return;
		}
		foreach ( $read['value'] as $n => $settings ) {
			if ( ! is_array( $settings ) ) {
				continue; // _multiwidget.
			}
			$at = array( 'at' => $base . '-' . $n ) + $place;
			$this->by_name( serialize( $settings ), $at ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- the settings as the row stores them.
			if ( ! in_array( $base, AB_MCP_Sync_Refs::CORE_WIDGETS, true ) ) {
				$this->walk( $settings, $at, 0, false );
				continue;
			}
			$acc = AB_MCP_Sync_Canon::acc();
			AB_MCP_Sync_Canon::structure( $settings, $this->ctx, $acc, 'widget_area', '', AB_MCP_Sync_Kind_Widget_Area::leaf( $base, $this->ctx, $acc, '' ) );
			$this->found( $acc, $this->numbers( serialize( $settings ) ), $at ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- the settings as the row stores them.
			$this->walk( $settings, $at, 0, null );
		}
	}

	/**
	 * The settings of a theme, of any that ever ran here. A measure by its name
	 * (AB_MCP_Sync_Refs::theme_measure()) is no image, where it is one number,
	 * not one of a list and none of a gallery: a site with few objects has
	 * images with the numbers 10 or 20, as a theme has sizes.
	 *
	 * @param string $name  The option that holds them.
	 * @param string $raw   The row.
	 * @param array  $place Place.
	 */
	private function theme( $name, $raw, array $place ) {
		$read = AB_MCP_Sync_Canon::theme_row( $raw );
		if ( ! $read['ok'] ) {
			$this->doubts( $this->numbers( $raw ), $place );
			return;
		}
		$is_image = static fn( $path ) => AB_MCP_Sync_Refs::theme_image( $name, $path ) ? true : ( AB_MCP_Sync_Refs::theme_measure( $path ) && 1 !== preg_match( '/galler|\.\d+\z/i', $path ) ? null : false );
		foreach ( is_array( $read['value'] ) ? $read['value'] : array( '' => $read['value'] ) as $key => $value ) {
			if ( ! in_array( (string) $key, self::PLAIN_THEME, true ) && ! AB_MCP_Sync_Kinds::theme_never( $key ) ) {
				$this->by_name( is_string( $value ) ? $value : serialize( $value ), array( 'at' => (string) $key ) + $place ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- the setting as the row stores it.
				$this->walk( $value, array( 'at' => (string) $key ) + $place, 0, $is_image, (string) $key );
			}
		}
	}

	/**
	 * Any other table: the names, and the numbers in blocks and shortcodes.
	 * Without one whole number as its key it cannot be read page by page, so
	 * the database looks for how the names begin.
	 *
	 * @param string   $table   Table.
	 * @param string[] $columns Its columns of text.
	 * @param string   $key     The column of its key, '' without such.
	 */
	private function in_table( $table, array $columns, $key ) {
		foreach ( '' === $key ? $this->rows_like( $table, $columns ) : $this->rows( $table, $key, $columns, '1 = 1' ) as $id => $row ) {
			if ( ! $this->hit( $row ) ) {
				continue;
			}
			foreach ( $row as $column => $cell ) {
				$place = self::place( $table, '' === $key ? '' : $id, $column );
				$this->by_name( $cell, $place );
				if ( ! is_serialized( $cell ) && null === AB_MCP_Sync_Canon::json_text( $cell ) ) {
					$this->text( $cell, $place, null );
				}
			}
		}
	}

	/* --------------------------------------------------- names and numbers */

	/**
	 * Whether one of these texts names an image asked, or could show one that
	 * is attached to a page.
	 *
	 * @param string[] $cells Texts.
	 * @return bool
	 */
	private function hit( array $cells ) {
		$all = implode( "\n", $cells );
		return array() !== $this->named( $all ) || array() !== $this->numbers( $all ) || ( array() !== $this->children && 1 === preg_match( '/\[(?:gallery|playlist|audio|video)/', $all ) );
	}

	/**
	 * The images asked whose number stands in a text, on its own among other
	 * characters: 142 is not 42.
	 *
	 * @param string $text Text.
	 * @return int[]
	 */
	private function numbers( $text ) {
		$out = array();
		if ( false === preg_match_all( $this->digits, $text, $m ) ) {
			$this->failed = true;
			return $out;
		}
		foreach ( $m[0] as $n ) {
			if ( isset( $this->ids[ $n ] ) ) {
				$out[ $n ] = (int) $n;
			}
		}
		return array_values( $out );
	}

	/**
	 * The images asked a text names by a file: a name stands whole where
	 * nothing of a name is before it, an escape of JSON or of an address read
	 * as one, and nothing after it (logo.jpg.webp, a file made beside it,
	 * names it too).
	 *
	 * @param string $text Text.
	 * @return array<int,bool> Image => whether it is surely that file.
	 */
	private function named( $text ) {
		$out = array();
		if ( '' === $this->ends ) {
			return $out;
		}
		if ( false === preg_match_all( $this->ends, $text, $hits, PREG_OFFSET_CAPTURE ) ) {
			$this->failed = true;
			return $out;
		}
		foreach ( $hits[0] as list( $end, $at ) ) {
			$from   = max( 0, $at - 1024 );
			$before = substr( $text, $from, $at - $from );
			$cut    = strlen( $before ) - strspn( strrev( $before ), self::LETTERS );
			$left   = substr( $before, 0, $cut );
			$name   = substr( $before, $cut );
			$starts = array( $cut );
			// \nlogo.jpg, \u002Flogo.jpg, %2Flogo.jpg, %252Flogo.jpg.
			if ( 1 === preg_match( '\\' === substr( $left, -1 ) ? '/^(?:u[0-9A-Fa-f]{4}|[bfnrt])/' : '/^(?:25)*[0-9A-Fa-f]{2}/', $name, $m ) && in_array( substr( $left, -1 ), array( '\\', '%' ), true ) ) {
				$starts[] = $cut + strlen( $m[0] );
			}
			foreach ( $starts as $start ) {
				foreach ( $this->names[ AB_MCP_Sync_Media::fold( substr( $before, $start ) . $end ) ] ?? array() as list( $id, $folder ) ) {
					$is = $this->in_folder( substr( $before, 0, $start ), $folder );
					if ( null !== $is ) {
						$out[ $id ] = $is || ( $out[ $id ] ?? false );
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Whether the folder before a name is the one of the file: true for it,
	 * wherever the address begins, and for a name alone; null for another
	 * folder of the uploads (2025/01 is not 2026/12); false where nobody can
	 * say.
	 *
	 * @param string $before The text before the name.
	 * @param string $folder The folder of the file under the uploads, in lower case.
	 * @return bool|null
	 */
	private function in_folder( $before, $folder ) {
		$before = (string) preg_replace( '~\\\\+(?:/|u002F)|%(?:25)*2F|&#0*47;|&#x0*2F;~i', '/', $before );
		if ( '/' !== substr( $before, -1 ) ) {
			return true;
		}
		$path = 1 === preg_match( '~[^\s"\'<>()\[\]{}|,;=\\\\]*\z~', $before, $m ) ? $m[0] : '';
		$path = '/' . trim( (string) preg_replace( '~/+~', '/', AB_MCP_Sync_Media::fold( $path ) ), '/' ) . '/';
		$at   = '' === $this->base ? false : strrpos( $path, '/' . $this->base . '/' );
		$ends = '' !== $folder && str_ends_with( $path, '/' . $folder . '/' );
		if ( false !== $at ) {
			$under = trim( substr( $path, $at + strlen( $this->base ) + 2 ), '/' );
			return $under === $folder ? true : ( $ends ? false : null );
		}
		return $ends ? true : ( 1 === preg_match( '~/[0-9]{4}/[0-9]{2}/\z~', $path ) ? null : false );
	}

	/**
	 * @param string $cell  Text.
	 * @param array  $place Place.
	 */
	private function by_name( $cell, array $place ) {
		foreach ( $this->named( $cell ) as $id => $sure ) {
			$this->add( $sure, $id, $place );
		}
	}

	/* -------------------------------------------------------------- values */

	/**
	 * The numbers in a stored value, however it is packed, and those in its
	 * texts.
	 *
	 * @param string    $raw   As stored.
	 * @param array     $place Place.
	 * @param int       $own   The page it stands on, 0 for any (bare()).
	 * @param bool      $sure  Whether its numbers are images.
	 */
	private function value( $raw, array $place, $own, $sure = false ) {
		if ( $this->hit( array( $raw ) ) ) {
			$this->walk( $raw, $place, $own, $sure );
		}
	}

	/**
	 * @param mixed              $value Value.
	 * @param array              $place Place.
	 * @param int                $own   See value().
	 * @param bool|null|callable $sure  Whether a number is an image, or what says so by its path (null there: it is none); null: only the texts are read.
	 * @param string             $path  Its path.
	 * @param int                $depth Depth.
	 */
	private function walk( $value, array $place, $own, $sure, $path = '', $depth = 0 ) {
		if ( $depth > AB_MCP_Sync_Canon::MAX_DEPTH ) {
			$this->doubts( array_keys( $this->ids ), $place );
			return;
		}
		if ( is_array( $value ) || is_object( $value ) ) {
			$value = is_object( $value ) ? get_object_vars( $value ) : $value;
			$list  = array_keys( $value ) === array_keys( array_keys( $value ) );
			foreach ( $value as $key => $item ) {
				if ( null !== $sure && ! $list && is_int( $key ) && isset( $this->ids[ $key ] ) ) {
					$this->add( false, $key, $place );
				}
				$this->walk( $item, $place, $own, $sure, '' === $path ? (string) $key : $path . '.' . $key, $depth + 1 );
			}
			return;
		}
		if ( is_int( $value ) || is_float( $value ) || is_string( $value ) ) {
			$text = (string) $value;
			$is   = is_callable( $sure ) ? $sure( $path ) : $sure;
			// A measure is one number: several in a text are a list, whatever its name says.
			$is = null === $is && null !== $sure && 1 !== preg_match( '/^\s*[0-9]+\s*\z/', $text ) ? false : $is;
			foreach ( null === $is ? array() : $this->listed( $text ) as $n ) {
				$this->add( $is, $n, $place );
			}
		}
		if ( ! is_string( $value ) ) {
			return;
		}
		$read  = AB_MCP_Sync_Canon::unserialized( $value );
		$inner = is_serialized( $value ) ? $read['value'] : AB_MCP_Sync_Canon::json_text( $value );
		if ( ! $read['ok'] || false === $inner ) {
			$this->doubts( $this->numbers( $value ), $place );
		} elseif ( null !== $inner && $inner !== $value ) {
			$this->walk( $inner, $place, $own, $sure, $path, $depth + 1 );
		} else {
			$this->text( $value, $place, $own );
		}
	}

	/**
	 * The numbers a text is made of: one, or a list with commas, bars,
	 * semicolons or spaces, each alone or after the name of a type
	 * (42|full, image:42).
	 *
	 * @param string $text Text.
	 * @return int[] Those asked.
	 */
	private function listed( $text ) {
		$text  = trim( $text );
		$parts = 1 === preg_match( '/^[0-9]+(?:\s+[0-9]+)*\z/', $text ) ? preg_split( '/\s+/', $text ) : preg_split( '/\s*[,;|]\s*/', $text );
		$out   = array();
		foreach ( (array) $parts as $part ) {
			if ( 1 !== preg_match( '/^[\w.:=-]{0,80}\z/', $part ) ) {
				return array(); // Prose.
			}
			if ( 1 === preg_match( '/^(?:[A-Za-z_][\w-]*[:=])?([1-9][0-9]*)\z/', $part, $m ) && isset( $this->ids[ $m[1] ] ) ) {
				$out[] = (int) $m[1];
			}
		}
		return $out;
	}

	/**
	 * A text as the content of a post: its blocks, shortcodes, images and
	 * links, read by AB_MCP_Sync_Refs, or as one address (AB_MCP_Sync_Urls).
	 * A number in the text itself is none.
	 *
	 * @param string   $text  Text.
	 * @param array    $place Place.
	 * @param int|null $own   See value(); null where no gallery is shown.
	 */
	private function text( $text, array $place, $own ) {
		$numbers = false === strpbrk( $text, '[<' ) && false === strpos( $text, '://' ) ? array() : $this->numbers( $text );
		if ( array() !== $numbers ) {
			$acc = AB_MCP_Sync_Canon::acc();
			AB_MCP_Sync_Refs::content( $text, $this->ctx, $acc, 'post', '' );
			$this->found( $acc, $numbers, $place );
			// What a block or shortcode of a plugin holds, in any spelling.
			foreach ( AB_MCP_Sync_Refs::embedded( $text )['items'] as $item ) {
				$tag = explode( ':', $item['at'], 2 );
				if ( 'block' === $tag[0] ? 0 !== strpos( $tag[1], 'core/' ) : ! isset( AB_MCP_Sync_Refs::SHORTCODES[ $tag[1] ] ) && ! isset( AB_MCP_Sync_Refs::SHORTCODE_PLAIN[ $tag[1] ] ) ) {
					$this->walk( $item['value'], $place, 0, false, '', 1 );
				}
			}
		}
		if ( array() === $numbers && 1 === preg_match( '/^[^\s?]*\?\S*=\S*\z/', trim( $text ) ) ) {
			// An address without a host, alone in a field or a setting: /?attachment_id=42 is the page of the image.
			foreach ( AB_MCP_Sync_Urls::hits_of( trim( $text ), $this->ctx ) as $hit ) {
				if ( ! isset( $hit['id'] ) ) {
					$this->doubts( $this->numbers( $text ), $place );
				} elseif ( 'post' === $hit['space'] ) {
					$this->add( true, (int) $hit['id'], $place );
				}
			}
		}
		if ( null !== $own ) {
			$this->bare( $text, $place, $own );
		}
	}

	/**
	 * The images attached to the page a gallery or a player without a file
	 * shows: the page it names, else the one it stands on.
	 *
	 * @param string $text  Text.
	 * @param array  $place Place.
	 * @param int    $own   The page it stands on, 0 for any.
	 */
	private function bare( $text, array $place, $own ) {
		if ( array() === $this->children || false === strpos( $text, '[' ) ) {
			return;
		}
		foreach ( AB_MCP_Sync_Refs::shortcode_units( $text ) as $unit ) {
			list( $types, $given ) = self::ATTACHED[ $unit['tag'] ] ?? array( array(), array() );
			if ( array() === $types || array() !== array_filter( array_intersect_key( $unit['atts'], array_flip( $given ) ) ) ) {
				continue;
			}
			$page = 'image/' === $types[0] || 2 === count( $types ) ? (int) ( $unit['atts']['id'] ?? 0 ) : 0;
			$page = 0 === $page ? (int) $own : $page;
			foreach ( $this->children as $id => list( $above, $mime, $shown ) ) {
				if ( ( 0 === $page ? $shown : $page === $above ) && array() !== array_filter( $types, static fn( $type ) => 0 === strpos( $mime, $type ) ) ) {
					$this->add( true, $id, $place );
				}
			}
		}
	}

	/* ------------------------------------------------------------- answers */

	/**
	 * What a reader of AB_MCP_Sync_Refs noted: a reference is a use, a number
	 * without a schema in doubt, and so is every number of a text it could
	 * not read to its end.
	 *
	 * @param array $acc     Accumulator.
	 * @param int[] $numbers The images whose number stands in the text.
	 * @param array $place   Place.
	 */
	private function found( array $acc, array $numbers, array $place ) {
		$refs = array();
		foreach ( $acc['refs'] as $ref ) {
			if ( 'post' === $ref['space'] ) {
				$refs[ (int) $ref['id'] ] = true;
			}
		}
		$whole    = array() === $acc['spelling'] && array() === $acc['deep'] && array() === $acc['locks'] && array() === $acc['unread'];
		$possible = array_column( $acc['possible'], 'value' );
		foreach ( $numbers as $n ) {
			if ( isset( $refs[ $n ] ) || ! $whole || in_array( $n, $possible, true ) ) {
				$this->add( isset( $refs[ $n ] ), $n, $place );
			}
		}
	}

	/**
	 * @param int[] $numbers Numbers.
	 * @param array $place   Place.
	 */
	private function doubts( array $numbers, array $place ) {
		foreach ( $numbers as $n ) {
			$this->add( false, $n, $place );
		}
	}

	/**
	 * Note a place, once for each object, in an option once for each widget or
	 * setting it holds, and the option itself only where none of them is
	 * noted; never one in the rows of the image itself.
	 *
	 * @param bool  $sure  Whether it uses the image.
	 * @param int   $id    Image.
	 * @param array $place Place.
	 */
	private function add( $sure, $id, array $place ) {
		if ( ! isset( $this->ids[ $id ] ) || ( 'post' === $place['in'] && $id === $place['id'] ) ) {
			return;
		}
		$object = $place['in'] . ':' . $place['id'];
		if ( 'option' === $place['in'] ) {
			$parts = array_filter( array_keys( ( $sure ? $this->sure : $this->doubt )[ $id ] ?? array() ), static fn( $known ) => 0 === strpos( $known, $object . ':' ) );
			if ( '' === $place['at'] && array() !== $parts ) {
				return;
			}
			$object .= '' === $place['at'] ? '' : ':' . $place['at'];
		}
		if ( $sure && count( $this->sure[ $id ] ?? array() ) < self::PLACES ) {
			$this->sure[ $id ][ $object ] = $this->sure[ $id ][ $object ] ?? $place;
		} elseif ( ! $sure && count( $this->doubt[ $id ] ?? array() ) < self::PLACES ) {
			$this->doubt[ $id ][ $object ] = $this->doubt[ $id ][ $object ] ?? $place;
		}
	}

	/**
	 * @param string     $in Where: post, term, user, option or a table.
	 * @param int|string $id The object there.
	 * @param string     $at Its column, field or setting.
	 * @return array{in:string,id:int|string,at:string}
	 */
	private static function place( $in, $id, $at ) {
		return array(
			'in' => (string) $in,
			'id' => $id,
			'at' => (string) $at,
		);
	}

	/**
	 * Whether a field of a user is one of the core with a plain number.
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	private static function plain_user( $key ) {
		global $wpdb;
		$name = 0 === strpos( $key, $wpdb->prefix ) ? substr( $key, strlen( $wpdb->prefix ) ) : $key;
		return in_array( $name, self::PLAIN_USER, true ) || str_ends_with( $name, self::PLAIN_USER_END );
	}

	/* ------------------------------------------------------------- reading */

	/**
	 * Type and status of the post of a field.
	 *
	 * @param int $id Post.
	 * @return array|false False where there is none.
	 */
	private function post( $id ) {
		if ( ! isset( $this->posts[ $id ] ) ) {
			$rows = AB_MCP_Sync_Rows::there( 'post', array( $id ) );
			if ( null === $rows ) {
				$this->failed = true;
			}
			$this->posts[ $id ] = $rows[ $id ] ?? false;
		}
		return $this->posts[ $id ];
	}

	/**
	 * The rows of a table in the order of its key, a page at a time, each as
	 * the texts of its columns. Ends where a query fails or the time is over;
	 * the answer is then not whole.
	 *
	 * @param string   $table   Table.
	 * @param string   $key     Its key, one whole number.
	 * @param string[] $columns Columns.
	 * @param string   $where   Condition.
	 * @return Generator<int,array<string,string>>
	 */
	private function rows( $table, $key, array $columns, $where ) {
		$name  = self::quoted( $key );
		$from  = ' FROM ' . self::quoted( $table ) . ' WHERE ';
		$after = null;
		do {
			$rows  = $this->select( "SELECT {$name} AS ab_key, " . self::cells( $columns, self::SMALL ) . $from . $where . ( null === $after ? '' : " AND {$name} > {$after}" ) . " ORDER BY {$name} ASC LIMIT " . self::PAGE );
			$more  = is_array( $rows ) && self::PAGE === count( $rows );
			$large = array();
			$bytes = 0;
			foreach ( $rows ?? array() as $row ) {
				$after = (int) $row['ab_key'];
				$size  = (int) $row['ab_bytes'];
				unset( $row['ab_key'], $row['ab_bytes'] );
				if ( $size <= self::SMALL ) {
					yield $after => array_map( 'strval', $row );
					continue;
				}
				$bytes = array() === $large || $bytes + $size > self::BYTES ? $size : $bytes + $size;
				if ( $size === $bytes ) {
					$large[] = array();
				}
				$large[ count( $large ) - 1 ][] = $after;
			}
			unset( $rows, $row );
			foreach ( $large as $keys ) {
				$whole = $this->select( "SELECT {$name} AS ab_key, " . implode( ', ', array_map( array( self::class, 'quoted' ), $columns ) ) . $from . "{$name} IN ( " . implode( ', ', $keys ) . ' )' );
				foreach ( $whole ?? array() as $row ) {
					$key = (int) $row['ab_key'];
					unset( $row['ab_key'] );
					yield $key => array_map( 'strval', $row );
				}
			}
		} while ( $more );
	}

	/**
	 * The rows of a table without such a key in which the names of an image
	 * begin, at most PAGE; with more, or with a large one, every image is in
	 * doubt there.
	 *
	 * @param string   $table   Table.
	 * @param string[] $columns Columns.
	 * @return array<int,array<string,string>>
	 */
	private function rows_like( $table, array $columns ) {
		global $wpdb;
		$likes = array();
		foreach ( array_unique( $this->stems ) as $stem ) {
			$name = $wpdb->prepare( '%s', '%' . $wpdb->esc_like( $stem ) . '%' );
			foreach ( array_map( array( self::class, 'quoted' ), $columns ) as $column ) {
				// Both in lower case, so with a binary collation too (AB_MCP_Sync_Media::named_by()).
				$likes[] = "LOWER( REPLACE( {$column}, 'I', 'i' ) ) LIKE LOWER( {$name} )";
			}
		}
		$left = max( 1, (int) ( 1000 * ( $this->until - self::now() ) ) );
		$rows = array() === $likes ? array() : $this->select( "SELECT /*+ MAX_EXECUTION_TIME({$left}) */ " . self::cells( $columns, self::LARGE ) . ' FROM ' . self::quoted( $table ) . ' WHERE ' . implode( ' OR ', $likes ) . ' LIMIT ' . ( self::PAGE + 1 ) );
		$out  = array();
		foreach ( $rows ?? array() as $row ) {
			if ( count( $rows ) > self::PAGE || (int) $row['ab_bytes'] > self::LARGE ) {
				$this->doubts( array_keys( $this->ids ), self::place( $table, '', '' ) );
			}
			unset( $row['ab_bytes'] );
			$out[] = array_map( 'strval', $row );
		}
		return $out;
	}

	/**
	 * The columns of a page, a large cell left out, and the bytes of the row.
	 *
	 * @param string[] $columns Columns.
	 * @param int      $large   The bytes above which a cell is left out.
	 * @return string
	 */
	private static function cells( array $columns, $large ) {
		$bytes = array();
		$cells = array();
		foreach ( $columns as $column ) {
			$name    = self::quoted( $column );
			$bytes[] = "COALESCE( LENGTH( {$name} ), 0 )";
			$cells[] = "IF( LENGTH( {$name} ) > " . $large . ", NULL, {$name} ) AS {$name}";
		}
		return implode( ' + ', $bytes ) . ' AS ab_bytes, ' . implode( ', ', $cells );
	}

	/**
	 * The tables of this site with one whole number as their key.
	 *
	 * @return array<string,string>|null Table => column; null where the schema does not read.
	 */
	private function int_keys() {
		global $wpdb;
		$rows = $this->select( $wpdb->prepare( "SELECT TABLE_NAME AS t, COLUMN_NAME AS c, DATA_TYPE AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s AND COLUMN_KEY = 'PRI'", $wpdb->esc_like( (string) $wpdb->prefix ) . '%' ) );
		if ( null === $rows ) {
			return null;
		}
		$keys = array();
		foreach ( $rows as $row ) {
			$keys[ (string) $row['t'] ][] = 1 === preg_match( '/int\z/i', (string) $row['d'] ) ? (string) $row['c'] : '';
		}
		return array_map( static fn( array $one ) => 1 === count( $one ) ? $one[0] : '', $keys );
	}

	/**
	 * @param string $name Table or column.
	 * @return string
	 */
	private static function quoted( $name ) {
		return '`' . str_replace( '`', '``', (string) $name ) . '`';
	}

	/**
	 * One query within the time; null where it failed or the time is over.
	 *
	 * @param string $sql Statement.
	 * @return array[]|null
	 */
	private function select( $sql ) {
		global $wpdb;
		if ( $this->failed || self::now() > $this->until ) {
			$this->failed = true;
			return null;
		}
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- names in backticks, whole numbers and escaped texts, built by the callers; the rows as they are now are the point.
		if ( '' !== (string) $wpdb->last_error || ! is_array( $rows ) ) {
			$this->failed = true;
			return null;
		}
		return $rows;
	}

	/**
	 * @return float Seconds.
	 */
	private static function now() {
		return null !== self::$clock ? (float) call_user_func( self::$clock ) : microtime( true );
	}
}
