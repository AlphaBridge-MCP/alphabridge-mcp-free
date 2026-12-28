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
 * approve one (AB_MCP_OAuth::approve_capability()), and on no staging copy.
 * Where signing in with
 * «Connect» is switched off, the button would end at a refusal; the notice
 * then leads to that switch instead.
 *
 * Once the first tool call has succeeded, the same place says what to ask,
 * with three examples that work with write access off as well, as every site
 * starts. Not earlier: a stored connection says that someone approved, not
 * that the app got through. A site whose assistants worked with it before
 * this notice existed does not see it (note_call()).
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
	 * Option: when the first tool call on this site succeeded (Unix time).
	 */
	const OPTION_FIRST_CALL = 'ab_mcp_first_call';

	/**
	 * The notice before the first connection and the one after the first
	 * call, by their names in USER_OFF.
	 */
	const CONNECT   = 'connect';
	const CONNECTED = 'connected';

	/**
	 * Remember that a tool call succeeded, if it is the first on this site.
	 * Called before AB_MCP_Review_Notice counts the call: what that counter
	 * already holds, or an answered request for a review, says that this site
	 * has been working for a while. Written once.
	 */
	public static function note_call() {
		if ( get_option( self::OPTION_FIRST_CALL, 0 ) ) {
			return;
		}
		$before = AB_MCP_Review_Notice::state();
		if ( $before['first_call'] > 0 || $before['dismissed'] ) {
			return;
		}
		update_option( self::OPTION_FIRST_CALL, time() );
	}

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
		// A staging copy holds what its live site stored: the first call, what an
		// account put away there. Its way to the AI is the card «Is your AI
		// connected?» (AB_MCP_Admin).
		if ( AB_MCP_Staging::ROLE_STAGING === AB_MCP_Staging::role() ) {
			return '';
		}
		return AB_MCP_Auth::has_working_connection() ? self::connected_html( $from ) : self::connect_html( $from );
	}

	/**
	 * After the first successful call: what to ask, and, while write access
	 * is off, where to switch it on.
	 *
	 * @param string $from Screen it stands on.
	 * @return string HTML, escaped.
	 */
	private static function connected_html( $from ) {
		if ( ! get_option( self::OPTION_FIRST_CALL, 0 ) || self::is_off( self::CONNECTED ) ) {
			return '';
		}
		$more = '';
		// Only an account that may open the settings can switch it on, and only
		// a connection approved for more than reading can write afterwards.
		if ( ! AB_MCP_Site_Mode::is_full() && current_user_can( 'manage_options' ) && AB_MCP_Auth::has_working_connection( true ) ) {
			$more = '<p>' . esc_html__( 'At the moment it can only read. To let it write as well, switch on write access.', 'alphabridge-mcp' ) . '</p>';
		}
		return self::notice_html(
			self::CONNECTED,
			$from,
			__( 'Connected. Ask your assistant, for example:', 'alphabridge-mcp' ),
			implode(
				' · ',
				array(
					__( '“Give me an overview of this site.”', 'alphabridge-mcp' ),
					__( '“Read my About page and suggest a better introduction.”', 'alphabridge-mcp' ),
					__( '“Which comments are waiting for approval?”', 'alphabridge-mcp' ),
				)
			),
			'' !== $more ? self::settings_button( 'ab-mode' ) : '',
			$more
		);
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
				// The words of the page the button leads to (AB_MCP_Admin::signin_off_html()).
				__( 'Apps cannot sign in to this site right now.', 'alphabridge-mcp' ) . ' '
					/* translators: %s: the button «Let apps sign in» on the settings page. */
					. sprintf( __( 'Click “%s” in the settings. After that, the button to connect Claude is here.', 'alphabridge-mcp' ), __( 'Let apps sign in', 'alphabridge-mcp' ) ),
				self::settings_button( 'ab-oauth-claude' )
			);
		}
		$buttons = '<a class="button button-primary" href="' . esc_url( self::start_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Connect Claude', 'alphabridge-mcp' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'alphabridge-mcp' ) . '</span></a> ';
		if ( $settings ) {
			$buttons .= '<a class="button" href="' . esc_url( AB_MCP_Guidance::settings_url( 'ab-connect' ) ) . '">' . esc_html__( 'Connect another app', 'alphabridge-mcp' ) . '</a> ';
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
	 * @param string $more    A further paragraph: HTML, already escaped.
	 * @return string HTML, escaped.
	 */
	private static function notice_html( $name, $from, $title, $text, $buttons, $more = '' ) {
		$off = wp_nonce_url( admin_url( 'admin-post.php?action=ab_mcp_connect_dismiss&notice=' . $name . '&from=' . $from ), 'ab_mcp_connect_dismiss' );
		return '<div class="notice notice-info ab-connect-notice"><p><strong>' . esc_html( $title ) . '</strong> ' . esc_html( $text ) . '</p>' . $more . '<p>'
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
		if ( ! in_array( $name, array( self::CONNECT, self::CONNECTED ), true ) || get_current_user_id() <= 0 ) {
			return;
		}
		$off          = get_user_option( self::USER_OFF );
		$off          = is_array( $off ) ? $off : array();
		$off[ $name ] = true;
		update_user_option( get_current_user_id(), self::USER_OFF, $off );
	}
}
