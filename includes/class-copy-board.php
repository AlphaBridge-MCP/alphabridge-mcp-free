<?php
/**
 * What the live site sees of «Show the copy to someone» and of the «Restore
 * points» on this staging copy, and the steps it may have done here (R1,
 * R3a): the state as a fixed list of values (read()), never a sentence, since
 * the live site writes its own; and one step of STEPS (act()), by the same
 * methods as the buttons of the two cards on this copy
 * (AB_MCP_Preview_Protection::share(), make_private(),
 * AB_MCP_Restore_Points::set_point(), back_to()) and, for a point to go, by
 * its id on the list the person saw (remove_shown()). Going back takes two:
 * point_ask reads what it would do now (question()), and point_back does it
 * only while that is still what the person confirmed (R3b).
 *
 * This class asks nobody who may: AB_MCP_Sync_Order::cleared() does, the
 * one place before every step, under the account of the permission. The live
 * site calls nothing here but state(), which reads what a copy sent.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Copy_Board
 */
final class AB_MCP_Copy_Board {

	/**
	 * The steps the live site may have done here, each with the form of what
	 * its page showed: SHOWN of the sharing; the print of the restore points
	 * (print_of()), and to remove one or to ask about going back to it its id
	 * after it; to go back, the print of the question the person confirmed
	 * (question()), and the id. Every other is no step.
	 */
	const STEPS = array(
		'share'        => self::SHOWN,
		'private'      => self::SHOWN,
		'point_save'   => '/^[0-9a-f]{16}\z/',
		'point_remove' => '/^[0-9a-f]{16}:[0-9a-f]{16}\z/',
		'point_ask'    => '/^[0-9a-f]{16}:[0-9a-f]{16}\z/',
		'point_back'   => '/^[0-9a-f]{16}:[0-9a-f]{16}\z/',
	);

	/** Why a step about the restore points was not done, beside stale: the copy is busy, all points are used, they do not read or could not be written, or they do not hold there (its list says why); and why going back changed nothing: a part of the point cannot be put back, it is too much for one go, or it did not get to its end. */
	const POINT_CODES = array( 'busy', 'full', 'unread', 'unavailable', 'image', 'too_big', 'not_finished' );

	/** What back_to() of the restore points refused, as a word: nothing changed. An error that is not here: whether it did is not known. */
	const BACK_SAID = array(
		'ab_mcp_restore_not_staging'  => 'role',
		'ab_mcp_restore_stale'        => 'stale',
		'ab_mcp_restore_incomplete'   => 'stale',
		'ab_mcp_restore_state_unread' => 'unread',
		'ab_mcp_restore_point_busy'   => 'busy',
		'ab_mcp_restore_engine'       => 'unavailable',
		'ab_mcp_restore_image'        => 'image',
		'ab_mcp_restore_too_big'      => 'too_big',
		'ab_mcp_restore_not_finished' => 'not_finished',
	);

	/** The codes of a copy that took no step (AB_MCP_Sync_Order::cleared()): its role, the address its table names, fetching switched off, the account of the permission, the key. */
	const REFUSED = array( 'not_staging', 'address', 'no_permit', 'permit_account', 'key' );

	/** The form of AB_MCP_Preview_Protection::fingerprint(): what a page showed; empty where nothing was decided yet. */
	const SHOWN = '/^(?:[0-9a-f]{16})?\z/';

	/** The form of a password as the live site takes it: characters one sees, nothing longer; '' for none. */
	const PASSWORD = '/^[!-~]{0,64}\z/';

	/** The state of the sharing without the password, as the live site keeps it: each value with its gettype(). */
	const FIELDS = array(
		'on'     => 'boolean',
		'shared' => 'boolean',
		'until'  => 'integer',
		'ended'  => 'integer',
		'days'   => 'integer',
		'shown'  => 'string',
		'step'   => 'boolean',
	);

	/** The restore points as the live site keeps them (points()), beside the points themselves: each value with its gettype(). */
	const LIST_FIELDS = array(
		'why'          => 'string',
		'table'        => 'string',
		'engine'       => 'string',
		'max'          => 'integer',
		'offer'        => 'boolean',
		'first'        => 'boolean',
		'room'         => 'string',
		'back'         => 'string',
		'back_time'    => 'integer',
		'written'      => 'integer',
		'trash'        => 'integer',
		'kept'         => 'integer',
		'expired'      => 'integer',
		'expired_days' => 'integer',
		'ended'        => 'integer',
		'ended_at'     => 'integer',
		'shown'        => 'string',
	);

	/** One restore point of them. */
	const POINT_FIELDS = array(
		'id'         => 'string',
		'time'       => 'integer',
		'expires'    => 'integer',
		'origin'     => 'string',
		'changes'    => array( 'integer', 'NULL' ),
		'incomplete' => 'integer',
	);

	/** The question before «Back to» a point (question()): each value with its gettype(). */
	const ASK_FIELDS = array(
		'id'      => 'string',
		'written' => 'integer',
		'trash'   => 'integer',
		'kept'    => 'integer',
		'bin'     => 'boolean',
		'shown'   => 'string',
	);

	/** What the texts may be: words of this plugin, the name of a table and its engine, a print and an id; so never a sentence. */
	const WORDS = array(
		'why'    => '/^(?:|network|role|pair|tables|engine|server|unread)\z/',
		'table'  => '/^[\w?]{0,64}\z/',
		'engine' => '/^[\w?]{0,64}\z/',
		'room'   => '/^(?:|full|unread)\z/',
		'back'   => '/^(?:|going|failed|done)\z/',
		'shown'  => self::SHOWN,
		'id'     => '/^[0-9a-f]{16}\z/',
		'origin' => '/^(?:auto|hand)\z/',
	);

	/**
	 * Is this list of steps on an order sheet none (the state alone), or
	 * exactly one of STEPS with the state its page showed?
	 *
	 * @param mixed $refs The refs of the sheet.
	 * @return bool
	 */
	public static function listed( $refs ) {
		if ( array() === $refs ) {
			return true;
		}
		$step = is_array( $refs ) && array( 0 ) === array_keys( $refs ) ? $refs[0] : null;
		$form = is_array( $step ) && array( 'kind', 'ref' ) === array_keys( $step ) && is_string( $step['kind'] ) ? ( self::STEPS[ $step['kind'] ] ?? '' ) : '';
		return '' !== $form && is_string( $step['ref'] ) && 1 === preg_match( $form, $step['ref'] );
	}

	/**
	 * Is this step one about the restore points, not about the sharing?
	 *
	 * @param string $kind One of STEPS, '' for none.
	 * @return bool
	 */
	public static function about_points( $kind ) {
		return 0 === strpos( $kind, 'point_' );
	}

	/**
	 * Does this step only read, as the question for the state alone does?
	 *
	 * @param string $kind One of STEPS, '' for none.
	 * @return bool
	 */
	public static function reads( $kind ) {
		return in_array( $kind, array( '', 'point_ask' ), true );
	}

	/**
	 * Is this step one of «Back to» a restore point, its question or the
	 * going back itself?
	 *
	 * @param string $kind One of STEPS, '' for none.
	 * @return bool
	 */
	public static function goes_back( $kind ) {
		return in_array( $kind, array( 'point_ask', 'point_back' ), true );
	}

	/**
	 * The state of this copy for its live site: of its sharing, and its
	 * restore points, of these exactly the values the live site keeps.
	 *
	 * @return array sharing(), and points: known() of points().
	 */
	public static function read() {
		return self::sharing() + array( 'points' => self::known( self::points() ) );
	}

	/**
	 * The state of the sharing on this copy. The password only while the
	 * copy is shared and only for the account that is signed in
	 * (AB_MCP_Preview_Protection::share_password()); '' for none.
	 *
	 * @return array{on:bool,shared:bool,until:int,ended:int,days:int,shown:string,step:bool,share_password:string}
	 *               shown: what names this state, for the next step; step:
	 *               whether the card on this copy asks the person for one
	 *               more step (the loader is missing, or the addresses of
	 *               this copy do not fit).
	 */
	public static function sharing() {
		$state = AB_MCP_Preview_Protection::state();
		return array(
			'on'             => $state['on'],
			'shared'         => $state['shared'],
			'until'          => (int) $state['until'],
			'ended'          => (int) $state['ended'],
			'days'           => AB_MCP_Preview_Protection::share_days(),
			'shown'          => AB_MCP_Preview_Protection::fingerprint(),
			'step'           => $state['on'] && ( ! AB_MCP_Preview_Protection::loader_current() || ! AB_MCP_Admin::address_fits() ),
			'share_password' => (string) AB_MCP_Preview_Protection::share_password(),
		);
	}

	/**
	 * The restore points of this copy, as its card «Restore points» and the
	 * one on the live site show them; with the first point where it is
	 * missing, and without those whose time is over
	 * (AB_MCP_Restore_Points::first_point(), tidy()).
	 *
	 * @return array why: why they do not hold here (AB_MCP_Restore_Points::
	 *               obstacle(), with table and engine), unread where they do
	 *               not read; '' where they hold. max: how many there may be.
	 *               offer: whether the card names Pro. first: whether the
	 *               first point could not be set. room: full, unread, or ''.
	 *               back: what came of the last «Back to»: going, failed,
	 *               done with written, trash and kept, or ''; with the time
	 *               of its point. expired, ended: how many fell, after how
	 *               many days, and when. shown: print_of(). points: the
	 *               newest first, each as it is stored, with the changes
	 *               since (null where they do not read) and since when it is
	 *               incomplete (0: complete).
	 */
	public static function points() {
		$list  = AB_MCP_Restore_Points::obstacle() + array(
			'max'    => AB_MCP_Restore_Points::max_points(),
			'offer'  => AB_MCP_Admin::pro_offered(),
			'room'   => '',
			'back'   => '',
			'shown'  => '',
			'points' => array(),
		) + array_map( static fn( $type ) => 'boolean' === $type ? false : 0, self::LIST_FIELDS );
		if ( '' !== $list['why'] ) {
			return $list;
		}
		$first = AB_MCP_Restore_Points::first_point();
		$state = AB_MCP_Restore_Points::tidy();
		if ( null === $state ) {
			return array( 'why' => 'unread' ) + $list;
		}
		$points  = $state['points'];
		$changes = AB_MCP_Restore_Points::changes( $points );
		$since   = array() === $points ? array() : AB_MCP_Restore_Points::incomplete( $points );
		$room    = AB_MCP_Restore_Points::full( $points );
		$rows    = array();
		foreach ( array_reverse( $points, true ) as $number => $point ) {
			$rows[] = array(
				'changes'    => isset( $changes[ $number ] ) ? (int) $changes[ $number ] : null,
				'incomplete' => $since[ $number ] ?? 0,
			) + $point;
		}
		return array(
			'first'        => is_string( $first ) && 'full' !== $first,
			'room'         => null === $room ? 'unread' : ( $room ? 'full' : '' ),
			'expired'      => $state['expired']['count'] ?? 0,
			'expired_days' => $state['expired']['days'] ?? 0,
			'ended'        => $state['ended']['count'] ?? 0,
			'ended_at'     => $state['ended']['at'] ?? 0,
			'shown'        => self::print_of( $points ),
			'points'       => $rows,
		) + self::back( $state ) + $list;
	}

	/**
	 * What came of the last «Back to» of this copy, for points(): failed
	 * where its time is over without a result of its run.
	 *
	 * @param array $state AB_MCP_Restore_Points::read_state().
	 * @return array back, back_time, written, trash, kept, as far as there is something to say.
	 */
	private static function back( array $state ) {
		$going  = AB_MCP_Restore_Points::going( $state );
		$result = $state['result'];
		if ( null !== $going ) {
			return array(
				'back'      => 'going',
				'back_time' => $going['time'],
			);
		}
		if ( null !== $state['going'] && ( null === $result || $result['run'] !== $state['going']['run'] ) ) {
			return array( 'back' => 'failed' );
		}
		return null === $result ? array() : array(
			'back'      => 'done',
			'back_time' => $result['time'],
		) + $result;
	}

	/**
	 * What names the restore points a page showed: which stand, and until
	 * when. Not what counts on with every change made on the copy.
	 *
	 * @param array[] $points The points as they are stored.
	 * @return string 16 hex digits.
	 */
	private static function print_of( array $points ) {
		$names = array();
		foreach ( $points as $point ) {
			$names[] = array( $point['id'], $point['time'], $point['expires'], $point['origin'] );
		}
		return substr( hash( 'sha256', (string) wp_json_encode( $names ) ), 0, 16 );
	}

	/**
	 * Do one step of STEPS on this copy, once.
	 *
	 * @param string $kind    One of STEPS.
	 * @param string $shown   What the page of the live site showed (read()), as in STEPS.
	 * @param int    $user_id The account of the permission.
	 * @return array{code:string,share_password:string,page_cache?:bool,ask?:array} code: '' where it is
	 *               done or stood so already; else why not, as
	 *               AB_MCP_Preview_Protection::share() says it (not_staging,
	 *               stale; store: whether it changed something is not known),
	 *               or one of POINT_CODES. share_password: of the sharing
	 *               just made, given here once also where this server cannot
	 *               store it. page_cache: only of private that is done: false
	 *               where the page cache of this copy could not be emptied.
	 *               ask: only of point_ask, and of a point_back that was not
	 *               done: question() as it is now.
	 */
	public static function act( $kind, $shown, $user_id ) {
		if ( self::about_points( $kind ) ) {
			$ask  = null;
			$code = self::goes_back( $kind ) ? self::back_step( $kind, $shown, $user_id, $ask ) : self::point_step( $kind, $shown, $user_id );
			return array(
				'code'           => 'role' === $code ? 'not_staging' : ( in_array( $code, array_merge( array( '', 'stale', 'store' ), self::POINT_CODES ), true ) ? $code : 'unavailable' ),
				'share_password' => '',
			) + ( null === $ask ? array() : array( 'ask' => $ask ) );
		}
		$done = 'share' === $kind
			? AB_MCP_Preview_Protection::share( $user_id, AB_MCP_Preview_Protection::SOURCE_FORM, $shown )
			: AB_MCP_Preview_Protection::make_private( $user_id, AB_MCP_Preview_Protection::SOURCE_FORM, $shown );
		return array(
			'code'           => $done['error'],
			'share_password' => $done['password'],
		) + ( 'private' === $kind && '' === $done['error'] ? array( 'page_cache' => array() === $done['page_cache']['failed'] ) : array() );
	}

	/**
	 * Set a restore point on this copy, or remove one, only while its points
	 * are the ones the page showed (print_of()): asked under the point lock,
	 * so no other point is set in between, or under the lock the point falls
	 * under.
	 *
	 * @param string $kind    point_save or point_remove.
	 * @param string $ref     The print, and after it the id of the point to remove.
	 * @param int    $user_id The account of the permission.
	 * @return string '' where it is done; stale, busy, full, unread, or what AB_MCP_Restore_Points::applies() gives.
	 */
	private static function point_step( $kind, $ref, $user_id ) {
		list( $shown, $id ) = explode( ':', $ref . ':' );
		$fits               = static fn( array $points ) => hash_equals( self::print_of( $points ), $shown );
		$why                = AB_MCP_Restore_Points::applies();
		if ( '' !== $why ) {
			return $why;
		}
		if ( 'point_remove' === $kind ) {
			return null === AB_MCP_Restore_Points::tidy() ? 'unread' : AB_MCP_Restore_Points::remove_shown( $id, $fits );
		}
		if ( ! AB_MCP_Restore_Points::take_point_lock( AB_MCP_Restore_Points::POINT_WAIT ) ) {
			return 'busy';
		}
		try {
			$state = AB_MCP_Restore_Points::tidy();
			if ( null === $state || ! $fits( $state['points'] ) ) {
				return null === $state ? 'unread' : 'stale';
			}
			$done = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, $user_id );
			return is_string( $done ) ? $done : '';
		} finally {
			AB_MCP_Restore_Points::give_point_lock();
		}
	}

	/**
	 * «Back to» a restore point of this copy, asked for on its live site, in
	 * two steps. point_ask changes nothing: it gives the question as it is
	 * now, while the points are the ones the page showed. point_back goes
	 * back only while the question is still the one the person confirmed:
	 * reckoned anew under the point lock, so no call of the AI changes the
	 * copy in between; else it gives the question as it is now, and nothing
	 * changes. The run goes on where the live site does not wait any longer:
	 * its list then says what came of it (back()).
	 *
	 * @param string     $kind    point_ask or point_back.
	 * @param string     $ref     The print, and after it the id of the point.
	 * @param int        $user_id The account of the permission.
	 * @param array|null $ask     Set to the question as it is now, where the person is to see it.
	 * @return string '' where it is done; stale, busy, unread, image, too_big,
	 *                not_finished: nothing changed; store: whether the copy went
	 *                back is not known; or what AB_MCP_Restore_Points::
	 *                applies() gives.
	 */
	private static function back_step( $kind, $ref, $user_id, &$ask ) {
		list( $shown, $id ) = explode( ':', $ref );
		$why                = AB_MCP_Restore_Points::applies();
		if ( '' !== $why ) {
			return $why;
		}
		$back = 'point_back' === $kind;
		if ( $back && ! AB_MCP_Restore_Points::take_point_lock( AB_MCP_Restore_Points::POINT_WAIT ) ) {
			return 'busy';
		}
		try {
			$state = AB_MCP_Restore_Points::tidy();
			if ( null === $state || null !== AB_MCP_Restore_Points::going( $state ) ) {
				return null === $state ? 'unread' : 'busy';
			}
			$number = array_search( $id, array_column( $state['points'], 'id', 'number' ), true );
			if ( false === $number || ( ! $back && ! hash_equals( self::print_of( $state['points'] ), $shown ) ) ) {
				return 'stale';
			}
			$now = self::question( $state, $number );
			if ( is_string( $now ) ) {
				return $now;
			}
			$ask = $now;
			if ( ! $back ) {
				return '';
			}
			if ( ! hash_equals( $now['shown'], $shown ) ) {
				return 'stale';
			}
			ignore_user_abort( true );
			$done = AB_MCP_Restore_Points::back_to( $number, $user_id );
			if ( ! is_wp_error( $done ) ) {
				$ask = null;
				return '';
			}
			return self::BACK_SAID[ $done->get_error_code() ] ?? 'store';
		} finally {
			if ( $back ) {
				AB_MCP_Restore_Points::give_point_lock();
			}
		}
	}

	/**
	 * The question before «Back to» a point, from the same reckoning as the
	 * one on this copy (AB_MCP_Restore_Points::preview()), with what names it:
	 * the points as they are, this one, the numbers, whether there is a trash,
	 * the last «Back to», and the last point that was set. So a confirmation
	 * holds once, and not after the numbers changed.
	 *
	 * @param array $state  AB_MCP_Restore_Points::read_state().
	 * @param int   $number The number of the point.
	 * @return array|string ASK_FIELDS; else stale, where the point is
	 *                      incomplete by now, or unread.
	 */
	private static function question( array $state, $number ) {
		$point = $state['points'][ $number ];
		if ( 0 !== ( AB_MCP_Restore_Points::incomplete( array( $number => $point ) )[ $number ] ?? 0 ) ) {
			return 'stale';
		}
		$count = AB_MCP_Restore_Points::preview( $point );
		if ( null === $count ) {
			return 'unread';
		}
		$ask = array(
			'id'      => $point['id'],
			'written' => $count['written'],
			'trash'   => $count['trash'],
			'kept'    => $count['kept'],
			'bin'     => AB_MCP_Restore_Points::has_trash(),
		);
		return $ask + array( 'shown' => substr( hash( 'sha256', (string) wp_json_encode( array( self::print_of( $state['points'] ), $ask, $state['result']['run'] ?? '', $state['next'] ) ) ), 0, 16 ) );
	}

	/**
	 * On the live site: the question in what a copy sent, or as it is kept
	 * there, exactly the values of ASK_FIELDS.
	 *
	 * @param mixed $ask What came.
	 * @return array|null Null where one value is none of these.
	 */
	public static function asked( $ask ) {
		return self::only( $ask, self::ASK_FIELDS );
	}

	/**
	 * On the live site: the state in what a copy sent (read()), or as it is
	 * kept there, exactly the values of FIELDS, so never the password and
	 * never a text of the copy; null where one of them is none. Beside them
	 * its restore points (known()), null where it sent none, as a copy of an
	 * older version. What a copy of a later version sends besides is left out.
	 *
	 * @param mixed $data The answer of the copy, or the state as kept.
	 * @return array{on:bool,shared:bool,until:int,ended:int,days:int,shown:string,step:bool,points:array|null}|null
	 */
	public static function state( $data ) {
		$state = self::only( $data, self::FIELDS );
		return null !== $state && ( $state['on'] || ! $state['shared'] )
			? $state + array( 'points' => self::known( $data['points'] ?? null ) ) : null;
	}

	/**
	 * The restore points in what a copy sent, or as they are kept: exactly
	 * the values of LIST_FIELDS and of POINT_FIELDS for each point, their
	 * texts as in WORDS.
	 *
	 * @param mixed $data points() of the copy.
	 * @return array|null Null where one value is none of these.
	 */
	private static function known( $data ) {
		$list = self::only( $data, self::LIST_FIELDS );
		if ( null === $list || ! is_array( $data['points'] ?? null ) || ! array_is_list( $data['points'] ) ) {
			return null;
		}
		$list['points'] = array();
		foreach ( $data['points'] as $point ) {
			$point = self::only( $point, self::POINT_FIELDS );
			if ( null === $point ) {
				return null;
			}
			$list['points'][] = $point;
		}
		return $list;
	}

	/**
	 * Exactly these values of what a copy sent, or of what is kept: each of
	 * its type, no number below 0, and a text of WORDS as it is there.
	 *
	 * @param mixed $data   What came.
	 * @param array $fields Name => gettype(), or several.
	 * @return array|null Null where one of them is none.
	 */
	private static function only( $data, array $fields ) {
		$out = array();
		foreach ( $fields as $name => $type ) {
			$value = is_array( $data ) ? $data[ $name ] ?? null : null;
			if ( ! in_array( gettype( $value ), (array) $type, true ) || ( is_int( $value ) && $value < 0 ) ) {
				return null;
			}
			if ( is_string( $value ) && 1 !== preg_match( self::WORDS[ $name ], $value ) ) {
				return null;
			}
			$out[ $name ] = $value;
		}
		return $out;
	}
}
