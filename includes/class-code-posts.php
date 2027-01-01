<?php
/**
 * Posts that are code: the snippets of a snippet plugin, which the site runs.
 *
 * WPCode keeps every snippet as a post of the type wpcode (its source 2.4.4:
 * includes/post-type.php), Woody Code Snippets as one of the type
 * wbcr-snippets and runs post_content from there (2.8.3: insert_php.php,
 * includes/class.execute.snippet.php). The rule: an assistant changes such a
 * post only with the snippet tools, which check the site with test requests;
 * every other tool that writes leaves it as it is.
 *
 * One place asks: AB_MCP_REST_Controller::run_tool() opens watch() around
 * every tool call, so a tool added later is covered without a line of its
 * own. While a tool is watched,
 *
 * - the right to edit, publish or delete such a post is refused
 *   (map_meta_cap), which every tool asks for before it writes a post, its
 *   fields, its terms or its revisions;
 * - a save, a deletion, a move into or out of the trash and a custom field of
 *   such a post are stopped where WordPress asks before it writes. That holds
 *   for what asks no right of one post: a new post of such a type, a post
 *   changed into or out of one, and the ability of another plugin. Of an
 *   ability only the writes are stopped: it asks the right to edit before it
 *   reads, too.
 *
 * Not watched: tools that only read, so reading stays as it is; the snippet
 * tools; and the tools that switch plugins, themes or WordPress itself, where
 * the snippet plugin's own routines run. The undo of a snippet tool runs in
 * unguarded().
 *
 * A post counts by its stored type, also while the snippet plugin is switched
 * off or has not registered the type in this request (Woody does so only in
 * wp-admin and for the REST API): the site runs it once the plugin is on.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Code_Posts
 */
final class AB_MCP_Code_Posts {

	/** The post types whose posts are code. */
	const TYPES = array( 'wpcode', 'wbcr-snippets' );

	/** The tools that change a snippet with test requests (AlphaBridge MCP Pro). */
	const SNIPPET_TOOLS = array( 'wp_save_php_snippet', 'wp_toggle_php_snippet', 'wp_delete_php_snippet' );

	/** Filters WordPress asks before it writes; each answers null, or anything else to stop. */
	const BEFORE_A_WRITE = array( 'pre_trash_post', 'pre_untrash_post', 'pre_delete_post', 'add_post_metadata', 'update_post_metadata', 'delete_post_metadata' );

	/** The tool that runs the abilities of other plugins. */
	const ABILITY_TOOL = 'wp_run_ability';

	/** @var string What is refused to the running tool: 'rights' and writes, only 'writes', or '' for nothing. */
	private static $on = '';

	/** @var string Type of the snippet the latest question about a post was refused for, '' if it was not. */
	private static $latest = '';

	/** @var array<int,string> Snippets this call was refused, id => type. */
	private static $refused = array();

	/** @var string Type of a snippet a write was stopped for, '' without one. */
	private static $stopped = '';

	/**
	 * The code type of a post, '' for any other post. A revision counts as
	 * the post it belongs to.
	 *
	 * @param int|WP_Post $post Post or id.
	 * @return string
	 */
	public static function type_of( $post ) {
		$id   = is_object( $post ) ? (int) ( $post->ID ?? 0 ) : ( is_numeric( $post ) ? (int) $post : 0 );
		$post = $id > 0 ? get_post( $id ) : null;
		if ( $post && 'revision' === $post->post_type ) {
			$post = (int) $post->post_parent > 0 ? get_post( (int) $post->post_parent ) : null;
		}
		return $post ? self::code_type( $post->post_type ) : '';
	}

	/**
	 * @param mixed $type Post type.
	 * @return string The code type it names, '' for any other.
	 */
	public static function code_type( $type ) {
		// The database compares types without regard to case.
		$type = is_scalar( $type ) ? strtolower( trim( (string) $type ) ) : '';
		return in_array( $type, self::TYPES, true ) ? $type : '';
	}

	/**
	 * What a tool is refused for a snippet (see the class comment).
	 *
	 * @param string $name Tool name.
	 * @param array  $def  Tool definition.
	 * @return string 'rights', 'writes' or ''.
	 */
	public static function watches( $name, array $def ) {
		if ( AB_MCP_Tool_Registry::is_read_only( $name, $def )
			|| in_array( $name, self::SNIPPET_TOOLS, true )
			|| preg_match( '/_(plugins|themes|core)$/', (string) ( $def['capability'] ?? '' ) ) ) {
			return '';
		}
		return self::ABILITY_TOOL === $name ? 'writes' : 'rights';
	}

	/**
	 * Open the watch for one tool call.
	 *
	 * @param string $name Tool name.
	 * @param array  $def  Tool definition.
	 * @return array The state before, for release(): one tool can call another.
	 */
	public static function watch( $name, array $def ) {
		$before        = array( self::$on, self::$latest, self::$refused, self::$stopped );
		self::$on      = self::watches( $name, $def );
		self::$latest  = '';
		self::$refused = array();
		self::$stopped = '';
		if ( '' !== self::$on ) {
			self::hooks( true );
		}
		return $before;
	}

	/**
	 * @param array $before What watch() answered.
	 */
	public static function release( array $before ) {
		$was = self::$on;
		list( self::$on, self::$latest, self::$refused, self::$stopped ) = $before;
		if ( '' !== $was && '' === self::$on ) {
			self::hooks( false );
		}
	}

	/**
	 * Run something that may change a snippet: what the snippet tools did and
	 * an undo takes back, or a right asked only to read.
	 *
	 * @param callable $do What to run.
	 * @return mixed What it answers.
	 */
	public static function unguarded( callable $do ) {
		$was      = self::$on;
		self::$on = '';
		try {
			return $do();
		} finally {
			self::$on = $was;
		}
	}

	/**
	 * @param bool $on Whether the filters are to be there.
	 */
	private static function hooks( $on ) {
		$set = $on ? 'add_filter' : 'remove_filter';
		$set( 'map_meta_cap', array( __CLASS__, 'refuse_right' ), PHP_INT_MAX, 4 );
		$set( 'wp_insert_post_empty_content', array( __CLASS__, 'refuse_save' ), PHP_INT_MAX, 2 );
		foreach ( self::BEFORE_A_WRITE as $hook ) {
			$set( $hook, array( __CLASS__, 'refuse_write' ), PHP_INT_MAX, 2 );
		}
	}

	/**
	 * Filter map_meta_cap. A type without map_meta_cap asks under its own
	 * names (edit_wbcr-snippets), so those count too. An account that lacks
	 * the right anyway gets the answer it always got.
	 *
	 * @param string[] $caps    Capabilities needed.
	 * @param string   $cap     Capability asked for.
	 * @param int      $user_id Account.
	 * @param array    $args    The post first.
	 * @return string[]
	 */
	public static function refuse_right( $caps, $cap, $user_id, $args ) {
		if ( 'rights' !== self::$on ) {
			return $caps;
		}
		if ( ! isset( $args[0] ) ) {
			// A question about no object: the latest one is no longer about a post.
			self::$latest = '';
			return $caps;
		}
		$type  = self::type_of( $args[0] );
		$names = array( 'edit_post', 'delete_post', 'publish_post', 'edit_page', 'delete_page' );
		$pto   = '' !== $type ? get_post_type_object( $type ) : null;
		if ( $pto ) {
			array_push( $names, $pto->cap->edit_post, $pto->cap->delete_post );
		}
		if ( ! in_array( $cap, $names, true ) ) {
			return $caps;
		}
		self::$latest = '';
		if ( '' === $type ) {
			return $caps;
		}
		foreach ( (array) $caps as $needed ) {
			if ( ! user_can( $user_id, $needed ) ) {
				return $caps;
			}
		}
		self::$latest = $type;
		self::$refused[ is_object( $args[0] ) ? (int) $args[0]->ID : (int) $args[0] ] = $type;
		return array( 'do_not_allow' );
	}

	/**
	 * Filter wp_insert_post_empty_content, which wp_insert_post() asks before
	 * every save: a new snippet, a saved one, a post changed into or out of one.
	 *
	 * @param bool  $empty   Whether WordPress is to save nothing.
	 * @param array $postarr The post to save.
	 * @return bool
	 */
	public static function refuse_save( $empty, $postarr ) {
		$id   = (int) ( $postarr['ID'] ?? 0 );
		$type = self::type_of( $id );
		if ( '' === $type ) {
			$type = self::code_type( $postarr['post_type'] ?? '' );
		}
		if ( '' === $type && 'revision' === ( $postarr['post_type'] ?? '' ) ) {
			$type = self::type_of( $postarr['post_parent'] ?? 0 );
		}
		return self::stop( $type, $id ) ? true : $empty;
	}

	/**
	 * The filters of BEFORE_A_WRITE.
	 *
	 * @param mixed       $answer null, unless another filter answered.
	 * @param int|WP_Post $post   Post or id.
	 * @return mixed
	 */
	public static function refuse_write( $answer, $post ) {
		return self::stop( self::type_of( $post ), is_object( $post ) ? $post->ID : $post ) ? false : $answer;
	}

	/**
	 * @param string $type Code type, '' for any other post.
	 * @param mixed  $id   Post id, 0 for a new one.
	 * @return bool Whether the write is stopped.
	 */
	private static function stop( $type, $id ) {
		if ( '' === self::$on || '' === $type ) {
			return false;
		}
		self::$stopped = $type;
		if ( (int) $id > 0 ) {
			self::$refused[ (int) $id ] = $type;
		}
		return true;
	}

	/**
	 * The refusal for a snippet, where the latest question about a post was
	 * refused for that reason; otherwise the one given.
	 *
	 * @param WP_Error $other The refusal for an account without the right.
	 * @return WP_Error
	 */
	public static function why( WP_Error $other ) {
		return '' !== self::$latest ? self::refusal( self::$latest ) : $other;
	}

	/**
	 * The refusal for a new post of a code type, before anything is written.
	 *
	 * @param string $type Post type.
	 * @return WP_Error|null null for any other type, and outside a watched tool.
	 */
	public static function new_post_refusal( $type ) {
		$type = '' !== self::$on ? self::code_type( $type ) : '';
		return '' !== $type ? self::refusal( $type ) : null;
	}

	/**
	 * @param string $type Code type.
	 * @return WP_Error
	 */
	public static function refusal( $type ) {
		return new WP_Error( 'ab_mcp_code_snippet', self::text( $type ) );
	}

	/**
	 * What the assistant is told.
	 *
	 * @param string $type Code type.
	 * @return string
	 */
	public static function text( $type ) {
		/**
		 * The answer for a snippet of a snippet plugin. AlphaBridge MCP Pro
		 * names its snippet tools here.
		 *
		 * @param string $text Answer.
		 * @param string $type Post type of the snippet.
		 */
		return (string) apply_filters(
			'ab_mcp_code_snippet_text',
			__( 'This is a code snippet of a snippet plugin: the site runs its content, so the content tools do not change it. The person can change it on the page of the snippet plugin in wp-admin.', 'alphabridge-mcp' ),
			$type
		);
	}

	/**
	 * A tool's answer, with the reason where it left a snippet alone: a
	 * failure because a write was stopped says so, and an answer about
	 * several posts names the snippets among them.
	 *
	 * @param mixed $result What the tool answered.
	 * @return mixed
	 */
	public static function answer( $result ) {
		if ( is_wp_error( $result ) ) {
			return '' !== self::$stopped ? self::refusal( self::$stopped ) : $result;
		}
		if ( is_array( $result ) && ( array() !== self::$refused || '' !== self::$stopped ) ) {
			$type                    = '' !== self::$stopped ? self::$stopped : (string) reset( self::$refused );
			$result['code_snippets'] = array(
				'ids'  => array_keys( self::$refused ),
				'note' => self::text( $type ),
			);
		}
		return $result;
	}
}
