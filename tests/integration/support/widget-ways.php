<?php
/**
 * The ways of WordPress that take a widget out of its area, for a case that
 * calls them in a process of a site (SyncStructureOutTest), and the next
 * visit of the widgets screen, in a process of its own.
 *
 * @package AlphaBridge_MCP
 */

/** The areas of this process, those of a classic theme. */
function ab_it_widget_areas(): void {
	foreach ( array( 'sidebar-1', 'sidebar-2' ) as $id ) {
		register_sidebar( array( 'id' => $id, 'name' => $id ) );
	}
}

/** The widgets screen visited (retrieve_widgets()): the areas with their widgets as stored, and the numbers of the text widgets with settings. */
function ab_it_widgets_visited(): array {
	ab_it_widget_areas();
	retrieve_widgets();
	return array( array_diff_key( (array) get_option( 'sidebars_widgets' ), array( 'array_version' => 1 ) ), array_values( array_filter( array_keys( (array) get_option( 'widget_text' ) ), 'is_int' ) ) );
}

/** A new text widget put into an area as the block editor for widgets does: its id, or what WordPress refused. */
function ab_it_widget_new( string $area, string $title, string $text ): string {
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	ab_it_widget_areas();
	$request = new WP_REST_Request( 'POST', '/wp/v2/widgets' );
	$request->set_body_params( array( 'id_base' => 'text', 'sidebar' => $area, 'instance' => array( 'raw' => array( 'title' => $title, 'text' => $text ) ) ) );
	$answer = rest_do_request( $request );
	return $answer->is_error() ? (string) wp_json_encode( $answer->get_data() ) : (string) $answer->get_data()['id'];
}

/** A widget taken out of its area by one of the ways; what WordPress refused, else nothing. */
function ab_it_widget_without( string $way, string $area, string $id ): array {
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	ab_it_widget_areas();
	$base   = substr( $id, 0, (int) strrpos( $id, '-' ) );
	$number = (int) substr( $id, strlen( $base ) + 1 );
	$lists  = (array) get_option( 'sidebars_widgets' );
	$left   = array_values( array_diff( $lists[ $area ], array( $id ) ) );
	if ( 'screen' === $way ) {
		// «Delete» of the classic widgets screen (admin-ajax.php, save-widget).
		require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
		$die = static fn(): callable => static function (): void {
			throw new RuntimeException( 'wp_die' );
		};
		add_filter( 'wp_die_handler', $die );
		$_POST = array( 'savewidgets' => wp_create_nonce( 'save-sidebar-widgets' ), 'id_base' => $base, 'widget-id' => $id, 'sidebar' => $area, 'multi_number' => '', 'widget_number' => (string) $number, 'delete_widget' => '1' );
		$_REQUEST = $_POST;
		ob_start();
		try {
			wp_ajax_save_widget();
		} catch ( RuntimeException $e ) {
			unset( $e );
		} finally {
			ob_end_clean();
			remove_filter( 'wp_die_handler', $die );
		}
	} elseif ( 'editor' === $way ) {
		// The block editor for widgets: the widget deleted, then the area saved.
		rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/sidebars' ) );
		foreach ( array( array( 'DELETE', "/wp/v2/widgets/$id", array( 'force' => true ) ), array( 'PUT', "/wp/v2/sidebars/$area", array( 'widgets' => $left ) ) ) as list( $method, $route, $body ) ) {
			$request = new WP_REST_Request( $method, $route );
			$request->set_body_params( $body );
			$answer = rest_do_request( $request );
			if ( $answer->is_error() ) {
				return array( $answer->get_status(), $answer->get_data() );
			}
		}
	} else {
		// The Customizer: with its widget forms the widget goes to the
		// inactive ones, with blocks it is in no list any more.
		require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
		require_once ABSPATH . WPINC . '/class-wp-customize-widgets.php';
		$manager = new WP_Customize_Manager();
		$widgets = new WP_Customize_Widgets( $manager );
		$values  = array( $area => $left ) + ( 'customizer' === $way ? array( 'wp_inactive_widgets' => array_merge( (array) ( $lists['wp_inactive_widgets'] ?? array() ), array( $id ) ) ) : array() );
		foreach ( $values as $of => $ids ) {
			$setting = "sidebars_widgets[$of]";
			$manager->add_setting( $setting, $widgets->get_setting_args( $setting ) );
			$manager->set_post_value( $setting, $ids );
			$manager->get_setting( $setting )->save();
		}
	}
	return array();
}

/** The type of widget of a plugin that is active in this process, its widgets with the settings stored so far. */
function ab_it_widget_plugin(): void {
	if ( ! class_exists( 'AB_IT_Acme_Widget', false ) ) {
		class AB_IT_Acme_Widget extends WP_Widget {
			public function __construct() {
				parent::__construct( 'acme', 'Acme' );
			}
			public function widget( $args, $instance ) {}
		}
	}
	register_widget( 'AB_IT_Acme_Widget' );
	$GLOBALS['wp_widget_factory']->widgets['AB_IT_Acme_Widget']->_register();
}

/** One of these calls while that plugin is active. */
function ab_it_widget_plugin_on( string $call, ...$args ) {
	ab_it_widget_plugin();
	return $call( ...$args );
}

/** Where a widget is as stored: its list, nowhere, or gone where it has no settings any more. */
function ab_it_widget_where( string $id ): string {
	$at = strrpos( $id, '-' );
	if ( ! isset( ( (array) get_option( 'widget_' . substr( $id, 0, $at ) ) )[ (int) substr( $id, $at + 1 ) ] ) ) {
		return 'gone';
	}
	foreach ( (array) get_option( 'sidebars_widgets' ) as $list => $ids ) {
		if ( in_array( $id, (array) $ids, true ) ) {
			return (string) $list;
		}
	}
	return 'nowhere';
}

/** The widgets screen opened: where this widget is then. */
function ab_it_widget_page( string $id ): string {
	ab_it_widgets_visited();
	return ab_it_widget_where( $id );
}

/** The same while AlphaBridge is off as well, so that nothing notes it. */
function ab_it_widget_page_unnoted( string $id ): string {
	remove_action( 'update_option_sidebars_widgets', array( 'AB_MCP_Sync_Widget_Struck', 'stored' ) );
	return ab_it_widget_page( $id );
}

/** The classic widgets screen opened (wp-admin/widgets-form.php up to retrieve_widgets()): where this widget is then. */
function ab_it_widget_page_classic( string $id ): string {
	ab_it_widget_areas();
	add_filter( 'use_widgets_block_editor', '__return_false' );
	$GLOBALS['pagenow'] = 'widgets.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the screen, as WordPress names it.
	do_action( 'sidebar_admin_setup' );
	register_sidebar( array( 'id' => 'wp_inactive_widgets', 'name' => 'Inactive Widgets' ) );
	retrieve_widgets();
	return ab_it_widget_where( $id );
}

/** Another theme with the same areas switched on: where this widget is then. */
function ab_it_widget_theme( string $id ): string {
	ab_it_widget_areas();
	do_action( 'after_switch_theme', 'Before', wp_get_theme() );
	return ab_it_widget_where( $id );
}

/** An area saved with these widgets by the block editor for widgets: where this widget is then, or what WordPress refused. */
function ab_it_widget_saved( string $area, array $ids, string $id ): string {
	ab_it_widget_areas();
	$request = new WP_REST_Request( 'PUT', "/wp/v2/sidebars/$area" );
	$request->set_body_params( array( 'widgets' => $ids ) );
	$answer = rest_do_request( $request );
	return $answer->is_error() ? (string) wp_json_encode( $answer->get_data() ) : ab_it_widget_where( $id );
}

/** A widget deleted for good by one of the ways: where it is then. */
function ab_it_widget_deleted( string $way, string $area, string $id ): string {
	$said = ab_it_widget_without( $way, $area, $id );
	return array() === $said ? ab_it_widget_where( $id ) : (string) wp_json_encode( $said );
}
