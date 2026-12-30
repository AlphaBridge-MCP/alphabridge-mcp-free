<?php
/**
 * The way to where a sentence of «Takeover» sends the person, in wp-admin of
 * this site (Thomas 30.12.2026 09:02:25 and 09:11:32): a link right under it
 * that looks like a button and leads to the very place, in a new tab, so that
 * the list stays. It changes nothing, and no sentence is another for it.
 *
 * The one place that makes an address of a kind and a number, and that asks
 * whether this person may go there: without the right, without the thing
 * (gone, or in the trash) and without a place there is no link. The sentences
 * say which way is theirs: AB_MCP_Transfer_Held::text(), and of
 * AB_MCP_Transfer_View out_text(), stays_text() and refused_text(). Nothing of
 * it is in an answer to an assistant.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Put_Live_Way
 */
final class AB_MCP_Put_Live_Way {

	/** To the thing itself the sentence is of, where it is edited: a page, an image, a category, a menu. */
	const PIECE = 'piece';

	/** The same of what the site editor keeps. */
	const EDITOR = 'editor';

	/** To the menus, open at the one the sentence is of where it is here. */
	const MENUS = 'menus';

	/** To one screen, whatever the sentence is of. */
	const WIDGETS = 'widgets';
	const MEDIA   = 'media';
	const READING = 'reading';
	const WRITING = 'writing';

	/** To where Elementor has what it shows switched on and off. */
	const ELEMENTOR = 'elementor';

	/** To a popup, whose number here follows it (popup()). */
	const POPUP = 'popup:';

	/** The screens: their address in wp-admin and the right WordPress asks for there. */
	const SCREENS = array(
		self::MEDIA   => array( 'upload.php', 'upload_files' ),
		self::READING => array( 'options-reading.php', 'manage_options' ),
		self::WRITING => array( 'options-writing.php', 'manage_options' ),
	);

	/**
	 * The way to a popup of this site.
	 *
	 * @param mixed $id Its number here; none where nobody knows it.
	 * @return string '' for no way.
	 */
	public static function popup( $id ) {
		return (int) $id > 0 ? self::POPUP . (int) $id : '';
	}

	/**
	 * Whether a way leads to each thing its sentence is of, so that each has
	 * its own in its row; else it stands once, under the sentence.
	 *
	 * @param string $way The way.
	 * @return bool
	 */
	public static function of_each( $way ) {
		return in_array( $way, array( self::PIECE, self::EDITOR, self::MENUS ), true );
	}

	/**
	 * Where in wp-admin a thing is edited here: its own page, of a menu item
	 * that of its menu, of a menu the menu screen with it, of a widget and its
	 * area that of all widgets.
	 *
	 * @param string     $kind    Its kind.
	 * @param string     $subtype Its type or taxonomy.
	 * @param int|string $live    Its number here.
	 * @return string The address, not escaped; '' where this account has none, or it is not here or in the trash.
	 */
	public static function url( $kind, $subtype, $live ) {
		switch ( $kind ) {
			case 'menu_item':
				$menus = (int) $live > 0 ? wp_get_object_terms( (int) $live, 'nav_menu', array( 'fields' => 'ids' ) ) : array();
				return is_array( $menus ) && array() !== $menus ? self::url( 'menu', '', $menus[0] ) : '';
			case 'menu':
				$menus = self::menus();
				return '' !== $menus && (int) $live > 0 && get_term( (int) $live, 'nav_menu' ) instanceof WP_Term ? $menus . '?action=edit&menu=' . (int) $live : '';
			case 'widget':
			case 'widget_area':
				return current_user_can( 'edit_theme_options' ) && current_theme_supports( 'widgets' ) ? admin_url( 'widgets.php' ) : '';
			case 'term':
				return (int) $live > 0 ? (string) get_edit_term_link( (int) $live, $subtype ) : '';
			case 'post':
			case 'attachment':
				$post = (int) $live > 0 ? get_post( (int) $live ) : null;
				return is_object( $post ) && 'trash' !== $post->post_status ? (string) get_edit_post_link( (int) $live, 'raw' ) : '';
		}
		return '';
	}

	/**
	 * The screen of the menus.
	 *
	 * @return string Its address; '' where this account or the theme has none.
	 */
	private static function menus() {
		return current_user_can( 'edit_theme_options' ) && current_theme_supports( 'menus' ) ? admin_url( 'nav-menus.php' ) : '';
	}

	/**
	 * Where Elementor has the switch of an element that is off here: in its
	 * Element Manager where somebody switched elements off there, else among
	 * the features in its settings, at the address Elementor itself gives.
	 *
	 * @return string Its address; '' where Elementor does not run here.
	 */
	private static function elementor() {
		$used = AB_MCP_Sync_Elementor::manager_used();
		if ( null === $used ) {
			return '';
		}
		$own = '';
		try {
			$own = ! $used && is_callable( array( '\Elementor\Settings', 'get_settings_tab_url' ) ) ? \Elementor\Settings::get_settings_tab_url( 'experiments' ) : '';
		} catch ( \Throwable $e ) {
			unset( $e ); // Another version of Elementor.
		}
		$own = is_string( $own ) && 0 === strpos( $own, admin_url() ) ? $own : admin_url( 'admin.php?page=elementor#tab-experiments' );
		return $used ? admin_url( 'admin.php?page=elementor-element-manager' ) : $own;
	}

	/**
	 * Where a way leads.
	 *
	 * @param string $way The way.
	 * @param array  $one What the sentence is of: kind, subtype and live, its number here.
	 * @return string The address, not escaped; '' for none.
	 */
	private static function to( $way, array $one ) {
		if ( isset( self::SCREENS[ $way ] ) ) {
			return current_user_can( self::SCREENS[ $way ][1] ) ? admin_url( self::SCREENS[ $way ][0] ) : '';
		}
		if ( self::ELEMENTOR === $way ) {
			return current_user_can( 'manage_options' ) ? self::elementor() : '';
		}
		if ( self::WIDGETS === $way ) {
			return self::url( 'widget_area', '', 0 );
		}
		if ( 0 === strpos( $way, self::POPUP ) ) {
			return self::url( 'post', '', substr( $way, strlen( self::POPUP ) ) );
		}
		$url = self::of_each( $way ) ? self::url( (string) ( $one['kind'] ?? '' ), (string) ( $one['subtype'] ?? '' ), $one['live'] ?? 0 ) : '';
		return '' === $url && self::MENUS === $way ? self::menus() : $url;
	}

	/**
	 * What the link of a way says.
	 *
	 * @param string $way The way.
	 * @return string Plain text.
	 */
	private static function label( $way ) {
		switch ( $way ) {
			case self::EDITOR:
				return __( 'Open it in the editor', 'alphabridge-mcp' );
			case self::MENUS:
				return __( 'Open the menus', 'alphabridge-mcp' );
			case self::WIDGETS:
				return __( 'Open the widgets', 'alphabridge-mcp' );
			case self::MEDIA:
				return __( 'Open Media on the live site', 'alphabridge-mcp' );
			case self::READING:
				/* translators: Settings → Reading: the menu of wp-admin, as WordPress names it in this language. */
				return __( 'Open Settings → Reading', 'alphabridge-mcp' );
			case self::WRITING:
				/* translators: Settings → Writing: the menu of wp-admin, as WordPress names it in this language. */
				return __( 'Open Settings → Writing', 'alphabridge-mcp' );
			case self::ELEMENTOR:
				return __( 'Open the settings of Elementor', 'alphabridge-mcp' );
		}
		return 0 === strpos( $way, self::POPUP ) ? __( 'Open this popup', 'alphabridge-mcp' ) : __( 'Open it on the live site', 'alphabridge-mcp' );
	}

	/**
	 * The link of a way.
	 *
	 * @param string $way The way of the sentence; '' for none.
	 * @param array  $one See to().
	 * @return string HTML, escaped; '' where there is none.
	 */
	public static function button( $way, array $one = array() ) {
		return '' === (string) $way ? '' : self::link( self::to( (string) $way, $one ), self::label( (string) $way ) );
	}

	/**
	 * The link of a way to a thing whose address url() gave already.
	 *
	 * @param string $way The way of the sentence.
	 * @param string $url The address.
	 * @return string HTML, escaped; '' where the way leads elsewhere, or there is no address.
	 */
	public static function button_to( $way, $url ) {
		return self::of_each( $way ) ? self::link( $url, self::label( $way ) ) : '';
	}

	/**
	 * A link that looks like a button and opens a new tab.
	 *
	 * @param string $url   Where it leads.
	 * @param string $label What it says.
	 * @return string HTML, escaped; '' without an address.
	 */
	public static function link( $url, $label ) {
		return '' === (string) $url ? '' : '<p><a class="ab-btn ab-btn--ghost ab-btn--sm" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'alphabridge-mcp' ) . '</span></a></p>';
	}
}
