<?php
/**
 * The buttons beside a page or post «Takeover» says something of that a person
 * would else do elsewhere in wp-admin (Thomas 30.12.2026 09:02:25), here on the
 * live site, never on the copy:
 *
 * RESTORE, out of the trash of this site, under what «Undo» did not bring back
 * (AB_MCP_Sync_Out::not_back()), what was deleted here and stays on the copy
 * for it (gone of AB_MCP_Transfer::why_stays()), and a row changed on both
 * sites that lies in the trash here (gone of its decide). It comes back with
 * the status it had, not as a draft, and with its comments
 * (AB_MCP_Post_Status::untrash_as()).
 *
 * PUBLISH, of a draft a click left here (AB_MCP_Transfer_Held::draft_here()),
 * beside a link that shows it: as it is by now, with whatever the person
 * changed on it since.
 *
 * TRASH, into the trash of this site, under a sentence that says to put there
 * what was deleted on the copy and stays here (AB_MCP_Transfer_View::
 * OUT_TRASH, and what a click left as it was changed after «Yes»). Never for
 * good: on a site without a trash there is no button, and an old one does
 * nothing (movable()). Beside the answer stands RESTORE.
 *
 * Nothing else is touched this way: the form names a number and what it does,
 * and AB_MCP_Put_Live::post() takes only what the page names for that now
 * (AB_MCP_Transfer_View::named_posts()).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-kses-guard.php';

/**
 * Class AB_MCP_Put_Live_Post
 */
final class AB_MCP_Put_Live_Post {

	/** The action of its form (admin-post.php) after «ab_mcp_», and the beginning of its nonce; no option. */
	const ACTION = 'put_live_post';

	/** What a button does. */
	const RESTORE = 'restore';
	const PUBLISH = 'publish';
	const TRASH   = 'trash';

	/* --------------------------------------------------------- what is here */

	/**
	 * The status of a post as its row has it now, past the caches.
	 *
	 * @param int $id Its number here.
	 * @return string|null '' where there is none, null where it cannot be read.
	 */
	public static function status( $id ) {
		$row = (int) $id > 0 ? AB_MCP_Sync_Rows::post( (int) $id ) : false;
		return is_array( $row ) ? (string) $row['post_status'] : ( false === $row ? '' : null );
	}

	/**
	 * Whether something deleted here is back: here by a status a person gives
	 * it, out of the trash.
	 *
	 * @param int $id Its number here.
	 * @return bool
	 */
	public static function is_back( $id ) {
		return in_array( self::status( $id ), array( 'publish', 'future', 'draft', 'pending', 'private', 'inherit' ), true );
	}

	/**
	 * Whether the person may do this with exactly this post: take it out of
	 * the trash as WordPress asks for it (delete_post), and where that makes it
	 * visible the right to publish its type; publish it (publish_post); or put
	 * it in the trash (delete_post). One that is not here any more is nobody's:
	 * the click then says that the page was out of date.
	 *
	 * @param string $what RESTORE, PUBLISH or TRASH.
	 * @param int    $id   Its number here.
	 * @return bool
	 */
	public static function may( $what, $id ) {
		if ( '' === self::status( $id ) ) {
			return true;
		}
		if ( self::PUBLISH === $what ) {
			return current_user_can( 'publish_post', (int) $id );
		}
		if ( self::TRASH === $what ) {
			return current_user_can( 'delete_post', (int) $id );
		}
		$status = self::before( $id );
		return self::RESTORE === $what && current_user_can( 'delete_post', (int) $id )
			&& ( AB_MCP_Post_Status::may_publish( (int) $id ) || ( ! AB_MCP_Post_Status::status_goes_live( $status ) && ! AB_MCP_Post_Status::newly_inherits( (int) $id, $status ) ) );
	}

	/**
	 * Whether the button stands: the post is where it takes it from now, the
	 * person may, and the save keeps all of it (whole()).
	 *
	 * @param string $what RESTORE, PUBLISH or TRASH.
	 * @param int    $id   Its number here.
	 * @return bool
	 */
	private static function can( $what, $id ) {
		$at = self::TRASH === $what ? self::movable( $id ) : ( self::PUBLISH === $what ? 'draft' : 'trash' ) === self::status( $id );
		return $at && self::may( $what, $id ) && self::whole( $id );
	}

	/**
	 * Whether a page or post outside the trash can go there and come back as it
	 * was, and nothing else changes with it: this site keeps a trash (without
	 * one WordPress deletes it for good), it is neither the home page nor the
	 * posts page, whose place WordPress would empty, and no page is under it,
	 * whose address would be another. What does not read counts as held.
	 *
	 * @param int $id Its number here.
	 * @return bool
	 */
	private static function movable( $id ) {
		$row = (int) $id > 0 ? AB_MCP_Sync_Rows::post( (int) $id ) : false;
		if ( ! is_array( $row ) || in_array( $row['post_status'], array( '', 'trash', 'auto-draft' ), true ) || ! AB_MCP_Sync_Post_Writer::trashes( array( 'kind' => 'post', 'identity' => array( 'post_type' => $row['post_type'] ) ) ) ) {
			return false;
		}
		$places = AB_MCP_Sync_Out::places();
		return is_array( $places ) && ! isset( $places[ (int) $id ] ) && array() === AB_MCP_Sync_Rows::children( array( (int) $id ) );
	}

	/**
	 * Whether a save by this person leaves the text as it is: for an account
	 * without unfiltered_html WordPress takes out what it may not store, a
	 * script or a frame, also where only the status changes.
	 *
	 * @param int $id Its number here.
	 * @return bool
	 */
	private static function whole( $id ) {
		if ( ! AB_MCP_Kses_Guard::applies() ) {
			return true;
		}
		foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $column ) {
			if ( null !== AB_MCP_Kses_Guard::difference( (string) get_post_field( $column, (int) $id, 'raw' ), $column ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The status a post in the trash had before, by the note of WordPress; a
	 * draft where the note does not say, two of them say it apart, no plugin
	 * knows it any more, or the time it was planned for has passed: with that
	 * WordPress would publish it at once.
	 *
	 * @param int $id Its number here.
	 * @return string
	 */
	private static function before( $id ) {
		$all = array_unique( array_map( 'strval', (array) get_post_meta( (int) $id, '_wp_trash_meta_status' ) ) );
		$was = 1 === count( $all ) ? (string) reset( $all ) : '';
		$was = 'future' === $was && (int) strtotime( (string) get_post_field( 'post_date_gmt', (int) $id ) . ' UTC' ) < time() + MINUTE_IN_SECONDS ? '' : $was;
		$was = in_array( $was, array( '', 'trash', 'auto-draft' ), true ) || null === get_post_status_object( $was ) ? '' : $was;
		return '' !== $was ? $was : ( 'attachment' === get_post_type( (int) $id ) ? 'inherit' : 'draft' );
	}

	/* ------------------------------------------------------------ the click */

	/**
	 * Do what a button says, for AB_MCP_Put_Live::post(), under its lock.
	 *
	 * @param string $what  RESTORE, PUBLISH or TRASH.
	 * @param int    $id    A post the page names for it.
	 * @param bool   $again Whether the next click then takes what the copy changed of it (RESTORE).
	 * @return string|WP_Error|null What the page says once, '' for nothing; null where it is not as the button had it.
	 */
	public static function act( $what, $id, $again ) {
		$id = (int) $id;
		clean_post_cache( $id );
		if ( ! self::can( $what, $id ) ) {
			return null;
		}
		$name   = AB_MCP_Transfer_View::post_name( $id );
		$slug   = (string) get_post_meta( $id, '_wp_desired_post_slug', true );
		$from   = self::status( $id );
		$errors = count( (array) ( $GLOBALS['EZSQL_ERROR'] ?? array() ) );
		if ( self::PUBLISH === $what ) {
			$said = self::publish( $id );
		} else {
			$said = self::with_template( $id, static fn() => self::TRASH === $what ? self::trash( $id ) : AB_MCP_Post_Status::untrash_as( $id, self::before( $id ) ) );
		}
		$now  = self::status( $id );
		$done = self::TRASH === $what ? in_array( $now, array( 'trash', '' ), true ) : ( self::PUBLISH === $what ? 'draft' : 'trash' ) !== $now;
		if ( ! $done || null === $now ) {
			// What WordPress says, or the database, whose errors wpdb notes there also where it shows none.
			$noted = array_slice( (array) ( $GLOBALS['EZSQL_ERROR'] ?? array() ), $errors );
			$cause = array() === $noted ? ( is_wp_error( $said ) ? $said->get_error_message() : '' ) : (string) ( $noted[0]['error_str'] ?? '' );
			return self::failed( $what, $name, trim( wp_strip_all_tags( $cause ) ) );
		}
		if ( self::PUBLISH === $what ) {
			/* translators: %s: the title of a page or post. */
			return 'publish' === $now ? sprintf( __( '“%s” is published on the live site now.', 'alphabridge-mcp' ), $name ) : '';
		}
		if ( self::TRASH === $what ) {
			return 'trash' === $now ? self::trashed_text( $name, $from ) : '';
		}
		if ( '' === $now ) {
			return null;
		}
		$text = self::back_text( $name, $again );
		clean_post_cache( $id );
		$here = (string) get_permalink( $id );
		$was  = get_post( $id );
		if ( ! $was instanceof WP_Post ) {
			return $text;
		}
		$was = clone $was;
		// The address it would have with its old slug: none of its own where the site does not build it from that.
		$was->post_name = '' === $slug ? $was->post_name : $slug;
		if ( (string) get_permalink( $was ) !== $here ) {
			/* translators: %s: the address of a page. It follows «“Team” is back on the live site.». */
			$text .= ' ' . sprintf( __( 'Its address is now %s, because the old one is in use.', 'alphabridge-mcp' ), urldecode( $here ) );
		}
		return $text;
	}

	/**
	 * Publish a draft as it is: through wp_update_post(), which gives it an
	 * address of its own, and at once also where its date is still to come. Its
	 * tags and its template stay as they are: wp_update_post() would set the
	 * tags anew by their names, and take away a template the theme does not
	 * name.
	 *
	 * @param int $id The draft.
	 * @return int|WP_Error
	 */
	private static function publish( $id ) {
		$post = array(
			'ID'            => $id,
			'post_status'   => 'publish',
			'tags_input'    => null,
			'page_template' => null,
		);
		if ( (int) strtotime( (string) get_post_field( 'post_date_gmt', $id ) . ' UTC' ) > time() ) {
			$post += array(
				'post_date'     => current_time( 'mysql' ),
				'post_date_gmt' => current_time( 'mysql', true ),
				'edit_date'     => true,
			);
		}
		return wp_update_post( $post, true );
	}

	/**
	 * Lay a post into the trash or take it out, and keep the template it names:
	 * WordPress saves it on both ways, and stores default for one the active
	 * theme does not have (AB_MCP_Sync_Post_Writer::trash_out()).
	 *
	 * @param int      $id The post.
	 * @param callable $do The step.
	 * @return mixed What the step answers.
	 */
	private static function with_template( $id, callable $do ) {
		$key  = '_wp_page_template';
		$was  = AB_MCP_Sync_Post_Writer::meta_values_now( $id, $key );
		$said = $do();
		$is   = AB_MCP_Sync_Post_Writer::meta_values_now( $id, $key );
		if ( is_array( $was ) && array( 'default' ) === $is ) {
			AB_MCP_Sync_Post_Writer::restore_meta( $id, $key, $was, AB_MCP_Sync_Post_Writer::meta_hash( $is ) );
		}
		return $said;
	}

	/**
	 * Put a post in the trash. WordPress notes its address and gives it that of
	 * the trash BEFORE it saves that it is there; where that save fails, the
	 * post would stay public at another address. So where it is not in the
	 * trash after, it gets the noted address back, and then the notes go.
	 *
	 * @param int $id The post.
	 * @return mixed What wp_trash_post() answers.
	 */
	private static function trash( $id ) {
		global $wpdb;
		$said = AB_MCP_Post_Status::trash_post( $id );
		$row  = AB_MCP_Sync_Rows::post( $id );
		$was  = is_array( $row ) && 'trash' !== $row['post_status'] ? AB_MCP_Sync_Out::address_noted( $id, $row ) : null;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As WordPress wrote it; the cache is cleaned right below.
		if ( is_string( $was ) && ( $was === $row['post_name'] || false !== $wpdb->update( $wpdb->posts, array( 'post_name' => $was ), array( 'ID' => $id ) ) ) ) {
			foreach ( AB_MCP_Sync_Out::NOTES as $note ) {
				delete_post_meta( $id, $note );
			}
			clean_post_cache( $id );
		}
		return $said;
	}

	/**
	 * @param string $name The title of the post.
	 * @param string $from The status it had: only of a public one visitors saw something.
	 * @return string Plain text.
	 */
	private static function trashed_text( $name, $from ) {
		$status = get_post_status_object( (string) $from );
		/* translators: %s: the title of a page or post. */
		$text = sprintf( __( '“%s” is in the trash of the live site now.', 'alphabridge-mcp' ), $name );
		/* translators: It follows «“Team” is in the trash of the live site now.». */
		return is_object( $status ) && ! empty( $status->public ) ? $text . ' ' . __( 'Your visitors do not see it any more.', 'alphabridge-mcp' ) : $text;
	}

	/**
	 * @param string $name  The title of the post.
	 * @param bool   $again Whether the next click takes what the copy changed of it.
	 * @return string Plain text.
	 */
	public static function back_text( $name, $again ) {
		/* translators: %s: the title of a page or post. */
		return sprintf( $again ? self::again_text() : __( '“%s” is back on the live site.', 'alphabridge-mcp' ), $name );
	}

	/** @return string back_text() of one the next click takes, before its name stands in it. */
	private static function again_text() {
		/* translators: %s: the title of a page or post. «Put this state live» is the button of this page. */
		return __( '“%s” is back on the live site. Click Put this state live again.', 'alphabridge-mcp' );
	}

	/**
	 * Whether a text begins with back_text() of one the next click takes, so
	 * that the page puts the button of that click under it.
	 *
	 * @param string $text Plain text.
	 * @return bool
	 */
	public static function again_in( $text ) {
		$parts = array_map( static fn( string $part ): string => preg_quote( $part, '/' ), explode( '%s', self::again_text() ) );
		return 1 === preg_match( '/^' . implode( '.+', $parts ) . '/su', (string) $text );
	}

	/**
	 * @param string $what  RESTORE, PUBLISH or TRASH.
	 * @param string $name  The title of the post.
	 * @param string $cause What WordPress or the database says of it, '' for nothing.
	 * @return WP_Error With the cause as its data.
	 */
	private static function failed( $what, $name, $cause ) {
		switch ( $what ) {
			case self::PUBLISH:
				/* translators: %s: the title of a page or post. */
				$text = __( '“%s” could not be published. It is still a draft on the live site. Try again, or open the draft and publish it there.', 'alphabridge-mcp' );
				break;
			case self::TRASH:
				/* translators: %s: the title of a page or post. */
				$text = __( '“%s” could not be put in the trash. It is still on the live site. Try again, or put it in the trash there yourself.', 'alphabridge-mcp' );
				break;
			default:
				/* translators: %s: the title of a page or post. */
				$text = __( '“%s” could not be restored. It is still in the trash of the live site. Try again, or restore it there in the trash yourself.', 'alphabridge-mcp' );
		}
		return new WP_Error( 'ab_mcp_put_live_post_failed', sprintf( $text, $name ), array( 'cause' => $cause ) );
	}

	/* ------------------------------------------------------------- the page */

	/**
	 * The button that takes a post out of the trash of this site.
	 *
	 * @param int $id Its number here, 0 for none.
	 * @return string HTML, escaped; '' where it is not in the trash, or the person may not.
	 */
	public static function restore_button( $id ) {
		return self::button( self::RESTORE, $id, __( 'Restore it from the trash', 'alphabridge-mcp' ) );
	}

	/**
	 * The button that puts a page or post in the trash of this site.
	 *
	 * @param int $id Its number here, 0 for none.
	 * @return string HTML, escaped; '' where it cannot go there (movable()), or the person may not.
	 */
	public static function trash_button( $id ) {
		return self::button( self::TRASH, $id, __( 'Put it in the trash on the live site', 'alphabridge-mcp' ) );
	}

	/**
	 * The two buttons beside a draft a click left here: the link that shows
	 * it, in a new tab, and the one that publishes it.
	 *
	 * @param int $id The draft (AB_MCP_Transfer_Held::draft_here()), 0 for none.
	 * @return string HTML, escaped; '' for none.
	 */
	public static function draft_buttons( $id ) {
		if ( (int) $id < 1 ) {
			return '';
		}
		$url = (string) get_preview_post_link( (int) $id );
		return AB_MCP_Put_Live_Way::link( $url, __( 'Look at the draft', 'alphabridge-mcp' ) )
			. self::button( self::PUBLISH, $id, __( 'Publish the draft', 'alphabridge-mcp' ) );
	}

	/**
	 * The form of a button: its nonce is bound to the post and to what it does.
	 *
	 * @param string $what  RESTORE, PUBLISH or TRASH.
	 * @param int    $id    The post.
	 * @param string $label What it says.
	 * @return string HTML, escaped; '' where it cannot.
	 */
	private static function button( $what, $id, $label ) {
		if ( (int) $id < 1 || ! self::can( $what, $id ) ) {
			return '';
		}
		$html = '<form method="post" class="ab-turn-plugin" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( self::nonce( $what, $id ), '_wpnonce', true, false );
		foreach ( array( 'action' => 'ab_mcp_' . self::ACTION, 'post' => (string) (int) $id, 'do' => $what ) as $field => $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( $field ) . '" value="' . esc_attr( $value ) . '">';
		}
		return $html . '<button class="ab-btn ab-btn--ghost ab-btn--sm">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * The action the nonce of a form is made for.
	 *
	 * @param string $what RESTORE, PUBLISH or TRASH.
	 * @param int    $id   The post.
	 * @return string
	 */
	public static function nonce( $what, $id ) {
		return 'ab_mcp_' . self::ACTION . '_' . $what . '_' . (int) $id;
	}
}
