<?php
/**
 * A snippet of a snippet plugin is changed only with the snippet tools
 * (includes/class-code-posts.php), on site A with the two post types as
 * WPCode 2.4.4 and Woody Code Snippets 2.8.3 register them: the first under
 * map_meta_cap, the second under names of its own.
 *
 * - Every content tool that writes leaves it byte for byte and says so.
 * - Search and replace changes the rest and names the snippet.
 * - A tool added later is covered without a line of its own; the snippet
 *   tools, the tools that switch plugins and every reader stay as they are.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_REST_Controller;
use AB_MCP_Tool_Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CodePostsTest extends TestCase {

	private const TOOLS = array(
		'content'           => 'Content',
		'search-bulk'       => 'Search_Bulk',
		'search-replace'    => 'Search_Replace',
		'seo'               => 'Seo',
		'builder-write'     => 'Builder_Write',
		'media'             => 'Media',
		'taxonomy-comments' => 'Taxonomy_Comments',
		'undo-core'         => 'Undo_Core',
	);

	private const CODE = "update_option( 'ab_it_snippet', 'before' );";

	private const SAYS = 'This is a code snippet of a snippet plugin';

	/** @var AB_MCP_Tool_Registry */
	private static $registry;

	protected function setUp(): void {
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );
		AB_MCP_IT_Sites::reset( 'a' );
		wp_set_current_user( 1 );
		( new \ReflectionProperty( \AB_MCP_Auth::class, 'current_scope' ) )->setValue( null, 'full' );
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
		\AB_MCP_Settings::set( 'staging_first', 'off' );
		\AB_MCP_Settings::set( 'rate_limit_per_min', 100000 );
		kses_remove_filters();
		// With AlphaBridge MCP Pro on, its snippet tools are named instead.
		remove_all_filters( 'ab_mcp_code_snippet_text' );
		self::$registry = new AB_MCP_Tool_Registry();
		foreach ( self::TOOLS as $file => $class ) {
			require_once AB_MCP_DIR . 'includes/tools/class-tools-' . $file . '.php';
			( '\\AB_MCP_Tools_' . $class )::register( self::$registry );
		}
		self::types( true );
		add_filter( 'user_has_cap', array( self::class, 'snippet_caps' ) );
	}

	protected function tearDown(): void {
		remove_filter( 'user_has_cap', array( self::class, 'snippet_caps' ) );
		self::types( false );
	}

	/** The account holds the rights the two plugins give an administrator. */
	public static function snippet_caps( array $all ): array {
		return $all + array_fill_keys( array( 'wpcode_edit_snippets', 'wpcode_activate_snippets', 'edit_wbcr-snippets', 'read_wbcr-snippets', 'delete_wbcr-snippets', 'edit_wbcr-snippetss', 'edit_others_wbcr-snippetss', 'publish_wbcr-snippetss', 'read_private_wbcr-snippetss', 'delete_wbcr-snippetss' ), true );
	}

	private static function types( bool $on ): void {
		foreach ( array( 'wpcode', 'wbcr-snippets' ) as $type ) {
			if ( post_type_exists( $type ) ) {
				unregister_post_type( $type );
			}
		}
		if ( ! $on ) {
			return;
		}
		$edit = array_fill_keys( array( 'edit_posts', 'edit_others_posts', 'delete_posts', 'read_private_posts', 'create_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts' ), 'wpcode_edit_snippets' );
		register_post_type(
			'wpcode',
			array(
				'public'          => false,
				'capability_type' => array( 'wpcode_snippet', 'wpcode_snippets' ),
				'map_meta_cap'    => true,
				'capabilities'    => $edit + array( 'publish_posts' => 'wpcode_activate_snippets', 'read' => 'read' ),
				'supports'        => array( 'title', 'editor', 'revisions' ),
			)
		);
		register_post_type(
			'wbcr-snippets',
			array(
				'public'          => false,
				'capability_type' => 'wbcr-snippets',
				'capabilities'    => array( 'create_posts' => 'edit_wbcr-snippetss' ),
				'supports'        => array( 'title', 'editor', 'revisions' ),
			)
		);
		register_taxonomy( 'ab_it_tag', array( 'post', 'wpcode', 'wbcr-snippets' ) );
	}

	private static function post( string $type, string $content = self::CODE ): int {
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => $type,
					'post_status'  => 'publish',
					'post_title'   => 'A before',
					'post_content' => $content,
				)
			),
			true
		);
		self::assertIsInt( $id );
		update_post_meta( $id, 'ab_it_scope', 'before' );
		return $id;
	}

	/** Everything the database holds of the posts of a type. */
	private static function stored( string $type ): array {
		global $wpdb;
		$ids = "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s OR post_parent IN ( SELECT ID FROM {$wpdb->posts} WHERE post_type = %s )";
		return array(
			$wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID IN ( $ids ) ORDER BY ID", $type, $type ), ARRAY_A ),
			$wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->postmeta} WHERE post_id IN ( $ids ) ORDER BY meta_id", $type, $type ), ARRAY_A ),
			$wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->term_relationships} WHERE object_id IN ( $ids ) ORDER BY object_id, term_taxonomy_id", $type, $type ), ARRAY_A ),
		);
	}

	/** @return mixed */
	private static function tool( string $name, array $args, ?array $def = null ) {
		$def = $def ?? self::$registry->get( $name );
		self::assertIsArray( $def, $name );
		$answer = AB_MCP_REST_Controller::run_tool( $name, $def, $args );
		if ( is_array( $answer ) && ! empty( $answer['confirm_required'] ) ) {
			$answer = AB_MCP_REST_Controller::run_tool( $name, $def, $args + array( 'confirm_token' => $answer['confirm_token'] ) );
		}
		return $answer;
	}

	/** A tool of its own, as a later version or another plugin adds one. */
	private static function later_tool( callable $do, string $cap = 'manage_options' ): array {
		return array(
			'description' => 'A tool of a later version.',
			'capability'  => $cap,
			'inputSchema' => array( 'type' => 'object', 'properties' => array() ),
			'callback'    => $do,
		);
	}

	private static function assertSaysSnippet( $answer, string $way ): void {
		self::assertInstanceOf( \WP_Error::class, $answer, $way );
		self::assertSame( 'ab_mcp_code_snippet', $answer->get_error_code(), $way . ': ' . $answer->get_error_message() );
		self::assertStringStartsWith( self::SAYS, $answer->get_error_message(), $way );
	}

	/** @return array<string,array{0:string}> */
	public static function snippetTypes(): array {
		return array( 'WPCode' => array( 'wpcode' ), 'Woody' => array( 'wbcr-snippets' ) );
	}

	#[DataProvider( 'snippetTypes' )]
	public function testEveryContentToolLeavesASnippetAsItIs( string $type ): void {
		$id   = self::post( $type );
		$term = wp_insert_term( 'Chosen', 'ab_it_tag' );
		wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => self::CODE . ' // 2' ) ) );
		$revisions = wp_get_post_revisions( $id );
		self::assertNotEmpty( $revisions );
		$stored = self::stored( $type );
		$ways   = array(
			'content'       => array( 'wp_update_post', array( 'id' => $id, 'content' => 'changed' ) ),
			'title'         => array( 'wp_update_post', array( 'id' => $id, 'title' => 'changed' ) ),
			'status'        => array( 'wp_update_post', array( 'id' => $id, 'status' => 'draft' ) ),
			'terms'         => array( 'wp_update_post', array( 'id' => $id, 'terms' => array( 'ab_it_tag' => array( (int) $term['term_id'] ) ) ) ),
			'fields'        => array( 'wp_update_post', array( 'id' => $id, 'meta' => array( 'ab_it_scope' => 'changed' ) ) ),
			'revision'      => array( 'wp_update_post', array( 'id' => (int) array_key_first( $revisions ), 'content' => 'changed' ) ),
			'meta'          => array( 'wp_update_post_meta', array( 'id' => $id, 'key' => 'ab_it_scope', 'value' => 'changed' ) ),
			'restore'       => array( 'wp_restore_revision', array( 'revision_id' => (int) array_key_last( $revisions ) ) ),
			'trash'         => array( 'wp_delete_post', array( 'id' => $id ) ),
			'delete'        => array( 'wp_delete_post', array( 'id' => $id, 'force' => true ) ),
			'duplicate'     => array( 'wp_duplicate_post', array( 'id' => $id ) ),
			'create'        => array( 'wp_create_post', array( 'type' => $type, 'title' => 'New', 'content' => 'new', 'status' => 'publish' ) ),
			'seo'           => array( 'wp_seo_set', array( 'id' => $id, 'title' => 'changed' ) ),
			'page builder'  => array( 'wp_update_builder_element', array( 'id' => $id, 'element_id' => 'x', 'fields' => array( 'text' => 'changed' ), 'apply' => true, 'layout_hash' => 'x' ) ),
			'attached file' => array( 'wp_upload_media', array( 'filename' => 'a.txt', 'content' => base64_encode( 'a' ), 'post_id' => $id ) ),
			'comment'       => array( 'wp_reply_comment', array( 'post_id' => $id, 'content' => 'A comment' ) ),
		);
		foreach ( $ways as $way => list( $name, $args ) ) {
			$answer = self::tool( $name, $args );
			self::assertSame( $stored, self::stored( $type ), $way );
			if ( 'seo' === $way && is_wp_error( $answer ) && 'ab_mcp_code_snippet' !== $answer->get_error_code() ) {
				continue; // No SEO plugin here: said before the post is looked at.
			}
			self::assertSaysSnippet( $answer, $way );
		}
	}

	#[DataProvider( 'snippetTypes' )]
	public function testTheStatusOfManyPostsLeavesTheSnippetAmongThem( string $type ): void {
		$id     = self::post( $type );
		$page   = self::post( 'page' );
		$stored = self::stored( $type );
		foreach ( array( 'draft', 'trash' ) as $status ) {
			$answer = self::tool( 'wp_bulk_update_status', array( 'ids' => array( $id, $page ), 'status' => $status ) );
			self::assertIsArray( $answer );
			self::assertSame( array( $page ), $answer['ids'] );
			self::assertSame( array( $id ), $answer['forbidden'] );
			self::assertSame( array( $id ), $answer['code_snippets']['ids'] );
			self::assertStringStartsWith( self::SAYS, $answer['code_snippets']['note'] );
			self::assertSame( $stored, self::stored( $type ) );
		}
	}

	#[DataProvider( 'snippetTypes' )]
	public function testSearchAndReplaceChangesTheRestAndNamesTheSnippet( string $type ): void {
		$id     = self::post( $type );
		$other  = self::post( $type, 'Nothing to find here, only Before in another case.' );
		$page   = self::post( 'page' );
		wp_update_post( array( 'ID' => $other, 'post_title' => 'B' ) );
		update_post_meta( $other, 'ab_it_scope', 'x' );
		$stored = self::stored( $type );
		foreach ( array( false, true ) as $regex ) {
			foreach ( array( false, true ) as $apply ) {
				wp_update_post( wp_slash( array( 'ID' => $page, 'post_content' => self::CODE ) ) );
				$answer = self::tool( 'wp_search_replace', array( 'search' => 'before', 'replace' => 'after', 'regex' => $regex, 'apply' => $apply, 'exclude_revisions' => false ) );
				self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
				self::assertSame( $stored, self::stored( $type ) );
				foreach ( array( 'posts', 'postmeta' ) as $table ) {
					self::assertContains( $id, $answer['tables'][ $table ]['code_snippets'], $table );
					self::assertNotContains( $other, $answer['tables'][ $table ]['code_snippets'], $table );
					self::assertCount( 1, preg_grep( '/^' . self::SAYS . '/', $answer['tables'][ $table ]['notes'] ), $table );
					self::assertNotContains( $id, array_column( $answer['tables'][ $table ]['samples'], 'posts' === $table ? 'id' : 'post_id' ), $table );
				}
			}
			self::assertStringContainsString( 'after', get_post( $page )->post_content, 'the page is changed' );
			update_post_meta( $page, 'ab_it_scope', 'before' );
		}
	}

	#[DataProvider( 'snippetTypes' )]
	public function testTheUndoPointOfAContentToolIsRefusedForASnippet( string $type ): void {
		global $wpdb;
		// Each point as a call on an ordinary post left it, before the post
		// counted as a snippet.
		$calls = array(
			'wp_update_post'        => static fn( $id ) => array( 'id' => $id, 'content' => 'changed', 'status' => 'draft' ),
			'wp_bulk_update_status' => static fn( $id ) => array( 'ids' => array( $id ), 'status' => 'private' ),
			'wp_update_post_meta'   => static fn( $id ) => array( 'id' => $id, 'key' => 'ab_it_scope', 'value' => 'changed' ),
		);
		foreach ( $calls as $name => $args ) {
			$id    = self::post( 'page' );
			$token = self::tool( $name, $args( $id ) )['undo'];
			self::assertIsString( $token, $name );
			$wpdb->update( $wpdb->posts, array( 'post_type' => $type ), array( 'ID' => $id ) );
			clean_post_cache( $id );
			$stored = self::stored( $type );
			foreach ( array( array( 'dry_run' => true ), array(), array( 'force' => true ) ) as $how ) {
				$answer = self::tool( 'wp_undo', array( 'token' => $token ) + $how );
				self::assertIsArray( $answer, $name );
				self::assertNotEmpty( $answer['blocked'], $name );
				self::assertContains( $id, $answer['code_snippets']['ids'], $name );
				self::assertStringStartsWith( self::SAYS, $answer['code_snippets']['note'], $name );
				self::assertSame( $stored, self::stored( $type ), $name );
			}
		}
	}

	#[DataProvider( 'snippetTypes' )]
	public function testAToolOfALaterVersionFindsASnippetClosed( string $type ): void {
		$id     = self::post( $type );
		$page   = self::post( 'page' );
		$stored = self::stored( $type );
		$writes = array(
			'into the type'   => static fn() => wp_update_post( array( 'ID' => $page, 'post_type' => $type ), true ),
			'out of the type' => static fn() => wp_update_post( array( 'ID' => $id, 'post_type' => 'page' ), true ),
			'a new one'       => static fn() => wp_insert_post( array( 'post_type' => $type, 'post_title' => 'New' ), true ),
			'in the trash'    => static fn() => wp_trash_post( $id ) ? true : new \WP_Error( 'x', 'x' ),
			'for good'        => static fn() => wp_delete_post( $id, true ) ? true : new \WP_Error( 'x', 'x' ),
			'a new field'     => static fn() => add_post_meta( $id, 'ab_it_new', '1' ) ? true : new \WP_Error( 'x', 'x' ),
			'a field'         => static fn() => update_post_meta( $id, 'ab_it_scope', 'changed' ) ? true : new \WP_Error( 'x', 'x' ),
			'a field gone'    => static fn() => delete_post_meta( $id, 'ab_it_scope' ) ? true : new \WP_Error( 'x', 'x' ),
		);
		foreach ( $writes as $way => $do ) {
			foreach ( array( 'ab_it_later_tool', 'wp_run_ability' ) as $name ) {
				self::assertSaysSnippet( self::tool( $name, array(), self::later_tool( $do ) ), $name . ', ' . $way );
				self::assertSame( $stored, self::stored( $type ), $name . ', ' . $way );
				self::assertSame( 'page', get_post_type( $page ), $way );
			}
		}
		// An ability asks the right to edit before it reads, too.
		$asks = self::later_tool( static fn() => array( 'may' => current_user_can( 'edit_post', $id ) ) );
		self::assertSame( array( 'may' => true ), self::tool( 'wp_run_ability', array(), $asks ) );
		self::assertFalse( self::tool( 'ab_it_later_tool', array(), $asks )['may'] );
	}

	#[DataProvider( 'snippetTypes' )]
	public function testTheSnippetToolsAndTheOnesThatSwitchPluginsWriteASnippet( string $type ): void {
		$id = self::post( $type );
		foreach ( array( 'wp_save_php_snippet', 'wp_toggle_php_snippet', 'wp_delete_php_snippet', 'ab_it_activate' ) as $i => $name ) {
			$do = self::later_tool(
				static fn() => array( 'saved' => wp_update_post( array( 'ID' => $id, 'post_title' => 'By ' . $i ), true ) ),
				'ab_it_activate' === $name ? 'activate_plugins' : 'manage_options'
			);
			self::assertSame( array( 'saved' => $id ), self::tool( $name, array(), $do ) );
			self::assertSame( 'By ' . $i, get_post( $id )->post_title );
		}
	}

	#[DataProvider( 'snippetTypes' )]
	public function testReadingASnippetStaysAsItIs( string $type ): void {
		wp_set_current_user( 1 );
		$id = self::post( $type );
		wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => self::CODE . ' // 2', 'post_status' => 'draft', 'post_author' => 0 ) ) );
		$calls = array(
			'wp_get_post'       => array( 'id' => $id, 'include_content' => true ),
			'wp_get_post_meta'  => array( 'id' => $id ),
			'wp_list_posts'     => array( 'type' => $type, 'status' => 'any' ),
			'wp_list_revisions' => array( 'id' => $id ),
			'wp_search'         => array( 'query' => 'before', 'type' => $type, 'status' => 'any' ),
		);
		foreach ( $calls as $name => $args ) {
			$def    = self::$registry->get( $name );
			$direct = call_user_func( $def['callback'], $args );
			self::assertIsArray( $direct, $name );
			self::assertEquals( $direct, self::tool( $name, $args ), $name );
		}
	}

	public function testWithoutASnippetNothingIsSaidAndTheWatchEndsWithTheCall(): void {
		self::types( false );
		$page   = self::post( 'page' );
		$answer = self::tool( 'wp_bulk_update_status', array( 'ids' => array( $page ), 'status' => 'draft' ) );
		self::assertArrayNotHasKey( 'code_snippets', $answer );
		$answer = self::tool( 'wp_search_replace', array( 'search' => 'before', 'replace' => 'after', 'apply' => true ) );
		self::assertArrayNotHasKey( 'code_snippets', $answer );
		foreach ( $answer['tables'] as $table ) {
			self::assertArrayNotHasKey( 'code_snippets', $table );
		}
		$answer = self::tool( 'wp_create_post', array( 'type' => 'wpcode', 'title' => 'New' ) );
		self::assertInstanceOf( \WP_Error::class, $answer );
		self::assertNotSame( 'ab_mcp_code_snippet', $answer->get_error_code(), 'the type does not exist here' );
		foreach ( array( 'map_meta_cap', 'wp_insert_post_empty_content', 'pre_delete_post', 'update_post_metadata' ) as $hook ) {
			self::assertFalse( has_filter( $hook, array( 'AB_MCP_Code_Posts', 'map_meta_cap' === $hook ? 'refuse_right' : ( 'wp_insert_post_empty_content' === $hook ? 'refuse_save' : 'refuse_write' ) ) ), $hook );
		}
	}

	/** WPCode runs its active snippets from an option, so that row is code too. */
	public function testTheOptionWPCodeRunsSnippetsFromIsLeftAsItIs(): void {
		update_option( 'wpcode_snippets', array( 'everywhere' => array( array( 'id' => 7, 'code' => self::CODE ) ) ) );
		update_option( 'ab_it_text', 'before' );
		$answer = self::tool( 'wp_search_replace', array( 'search' => 'before', 'replace' => 'after', 'tables' => array( 'options' ), 'apply' => true ) );
		self::assertIsArray( $answer );
		self::assertSame( array( 'ab_it_text' ), array_column( $answer['tables']['options']['samples'], 'option' ) );
		wp_cache_flush();
		self::assertSame( self::CODE, get_option( 'wpcode_snippets' )['everywhere'][0]['code'] );
		self::assertSame( 'after', get_option( 'ab_it_text' ) );
		// What wp_update_option and wp_delete_option ask (AlphaBridge MCP Pro).
		self::assertInstanceOf( \WP_Error::class, \AB_MCP_Option_Guard::option_write_refused( 'wpcode_snippets' ) );
		self::assertInstanceOf( \WP_Error::class, \AB_MCP_Option_Guard::option_write_refused( ' WPCode_Snippets ' ) );
		self::assertFalse( \AB_MCP_Option_Guard::option_write_refused( 'wpcode_settings' ) );
	}

	/** An account that may not edit snippets reads the answer it always got, and learns of none. */
	public function testAnAccountWithoutTheRightGetsTheAnswerOfItsRole(): void {
		$id     = self::post( 'wpcode' );
		$editor = wp_insert_user( array( 'user_login' => 'ab_it_editor', 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
		remove_filter( 'user_has_cap', array( self::class, 'snippet_caps' ) );
		wp_set_current_user( $editor );
		$answer = self::tool( 'wp_update_post', array( 'id' => $id, 'title' => 'changed' ) );
		self::assertSame( 'ab_mcp_forbidden', $answer->get_error_code() );
		$answer = self::tool( 'wp_bulk_update_status', array( 'ids' => array( $id ), 'status' => 'draft' ) );
		self::assertSame( array( $id ), $answer['forbidden'] );
		self::assertArrayNotHasKey( 'code_snippets', $answer );
	}
}
