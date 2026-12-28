<?php
/**
 * The way from the activated plugin to the first connection.
 *
 * On the Dashboard and the Plugins screen, where activating the plugin leaves
 * whoever installed it, a WordPress notice names the one step left and carries
 * its button: it opens the hub in a new tab, with this site's address already
 * in it (start_url()), so nobody has to find the settings page or type an
 * address. It is there only while no connection works
 * (AB_MCP_Auth::has_working_connection()) and only for accounts that may
 * approve one (AB_MCP_OAuth::approve_capability()). Where signing in with
 * «Connect» is switched off, the button would end at a refusal; the notice
 * then leads to that switch instead.
 *
 * Each account puts a notice away for itself, on each site of a network of its
 * own: the dismissal is a user option (USER_OFF), which WordPress stores per
 * site. No «×»: WordPress's own close button only hides a notice until the
 * next page.
 *
 * Nothing is sent anywhere. The button is a link; the browser of the person
 * who clicks it takes the site's address and the language along, and nothing
 * else: no account, no key, no identifier.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Connect_Notice
 */
class AB_MCP_Connect_Notice {

	/**
	 * The page of the hub that checks a site and leads on to Claude.
	 */
	const START_URL = 'https://connect.alphabridge-mcp.com/start';

	/**
	 * The languages the hub speaks; any other reads English there.
	 */
	const LANGUAGES = array( 'de', 'en', 'fr', 'it', 'es', 'pt' );

	/**
	 * User option (per account and site): which notices this account has put
	 * away, name => true.
	 */
	const USER_OFF = 'alphabridge_mcp_notices_off';

	/**
	 * The notice before the first connection, by its name in USER_OFF.
	 */
	const CONNECT = 'connect';

	/**
	 * The address the button «Connect Claude» opens: the hub, with this
	 * site's address and the language of the page the button stands on.
	 *
	 * @return string
	 */
	public static function start_url() {
		$language = strtok( (string) determine_locale(), '_' );
		return self::START_URL
			. '?site=' . rawurlencode( home_url() )
			. '&lang=' . ( in_array( $language, self::LANGUAGES, true ) ? $language : 'en' );
	}

	/**
	 * The notice for one screen, or '' when there is nothing to say to this
	 * account.
	 *
	 * @param string $from Screen it stands on: 'dashboard' or 'plugins'.
	 * @return string HTML built from escaped parts.
	 */
	public static function render( $from ) {
		if ( ! in_array( $from, array( 'dashboard', 'plugins' ), true ) || ! current_user_can( AB_MCP_OAuth::approve_capability() ) ) {
			return '';
		}
		return AB_MCP_Auth::has_working_connection() ? '' : self::connect_html( $from );
	}

	/**
	 * Before the first connection: the step left and its button.
	 *
	 * @param string $from Screen it stands on.
	 * @return string HTML, escaped.
	 */
	private static function connect_html( $from ) {
		$settings = current_user_can( 'manage_options' );
		if ( self::is_off( self::CONNECT ) ) {
			return '';
		}
		if ( ! AB_MCP_OAuth::enabled() ) {
			// Only an account that may open the settings can take this step.
			return ! $settings ? '' : self::notice_html(
				self::CONNECT,
				$from,
				__( 'AlphaBridge is installed. Two steps are left.', 'alphabridge-mcp' ),
				__( 'Signing in with “Connect” is switched off on this site. Switch it on in the settings and save. After that, the button to connect Claude is here.', 'alphabridge-mcp' ),
				self::settings_button( 'ab-oauth-claude' )
			);
		}
		$buttons = '<a class="button button-primary" href="' . esc_url( self::start_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Connect Claude', 'alphabridge-mcp' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'alphabridge-mcp' ) . '</span></a> ';
		if ( $settings ) {
			$buttons .= '<a class="button" href="' . esc_url( AB_MCP_Guidance::settings_url( 'ab-choose' ) ) . '">' . esc_html__( 'Connect another app', 'alphabridge-mcp' ) . '</a> ';
		}
		return self::notice_html(
			self::CONNECT,
			$from,
			__( 'AlphaBridge is installed. One step is left: connect Claude.', 'alphabridge-mcp' ),
			__( 'The button checks your site and remembers its address, so you do not have to type it.', 'alphabridge-mcp' ),
			$buttons
		);
	}

	/**
	 * The button to a block of the settings page.
	 *
	 * @param string $anchor Id of the block.
	 * @return string HTML, escaped.
	 */
	private static function settings_button( $anchor ) {
		return '<a class="button button-primary" href="' . esc_url( AB_MCP_Guidance::settings_url( $anchor ) ) . '">' . esc_html__( 'Open settings', 'alphabridge-mcp' ) . '</a> ';
	}

	/**
	 * A notice of this class: what is so in bold, what to do, the buttons and
	 * the link that puts it away, which brings the browser back to the screen
	 * it came from.
	 *
	 * @param string $name    Its name in USER_OFF.
	 * @param string $from    Screen it stands on.
	 * @param string $title   Plain text.
	 * @param string $text    Plain text.
	 * @param string $buttons HTML, already escaped.
	 * @return string HTML, escaped.
	 */
	private static function notice_html( $name, $from, $title, $text, $buttons ) {
		$off = wp_nonce_url( admin_url( 'admin-post.php?action=ab_mcp_connect_dismiss&notice=' . $name . '&from=' . $from ), 'ab_mcp_connect_dismiss' );
		return '<div class="notice notice-info ab-connect-notice"><p><strong>' . esc_html( $title ) . '</strong> ' . esc_html( $text ) . '</p><p>'
			. $buttons
			. '<a class="button-link" style="margin-left:8px;line-height:2.15" href="' . esc_url( $off ) . '">' . esc_html__( 'Dismiss', 'alphabridge-mcp' ) . '</a></p></div>';
	}

	/**
	 * Whether the current account has put a notice away on this site.
	 *
	 * @param string $name Its name in USER_OFF.
	 * @return bool
	 */
	private static function is_off( $name ) {
		$off = get_user_option( self::USER_OFF );
		return is_array( $off ) && ! empty( $off[ $name ] );
	}

	/**
	 * Put a notice away for the current account on this site. A name this
	 * class does not know changes nothing.
	 *
	 * @param string $name Its name in USER_OFF.
	 */
	public static function dismiss( $name ) {
		if ( self::CONNECT !== $name || get_current_user_id() <= 0 ) {
			return;
		}
		$off          = get_user_option( self::USER_OFF );
		$off          = is_array( $off ) ? $off : array();
		$off[ $name ] = true;
		update_user_option( get_current_user_id(), self::USER_OFF, $off );
	}
}
