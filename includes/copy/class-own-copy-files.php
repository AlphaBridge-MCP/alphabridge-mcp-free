<?php
/**
 * The files of a staging copy this site makes of itself (AB_MCP_Own_Copy,
 * step files): everything below the folder of WordPress goes along, folder by
 * folder, as far as AB_MCP_Own_Copy_Check::entry() lets it, the same answer
 * the check counted by. This site is only read; the copy is written by
 * AB_MCP_Own_Copy_Dir alone.
 *
 * In each folder what protects it comes first (order()), so nothing lies in a
 * protected folder of the copy before that does. Where this site protects a
 * folder by a rule at another place (its main folder, its server), the copy
 * has none of it. A link is neither followed nor made. A folder or a file PHP
 * may not read stays away, and the rest goes on.
 *
 * WHERE IT STANDS is a name, never a number, as this site goes on meanwhile:
 * way holds, for each folder from that of WordPress down to the one it is in,
 * the name done last there, '' for none yet; so all but the last of them are
 * the way to that folder. A name that is gone is no matter: the next one in
 * the order comes. Names are written in percent signs: one need not be UTF-8,
 * and JSON holds nothing else. Each folder is read and put in order once a
 * call at most. part is the large file it is in the middle of
 * (AB_MCP_Own_Copy_Dir::take_over()), null for none.
 *
 * Codes: those of AB_MCP_Own_Copy_Dir; disk: less is free than the reserve of
 * the check; unread: the folder of WordPress does not read. What is there of a
 * large file is then gone, as far as it is still this order's to remove.
 *
 * Done, at says files and bytes (what the copy has), closed (folders and files
 * that did not read), links (how many) and linked (the first NAMED of them),
 * changed (files that were never still, so what came is from several moments)
 * and installations (folders of another WordPress).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-own-copy-check.php';
require_once __DIR__ . '/class-own-copy-dir.php';

/**
 * Class AB_MCP_Own_Copy_Files
 */
final class AB_MCP_Own_Copy_Files {

	/** Links at names. */
	const NAMED = 5;

	/** @var array The order. */
	private $order;

	/** @var array Where it stands. */
	private $at;

	/** @var AB_MCP_Own_Copy_Dir */
	private $dir;

	/** @var array AB_MCP_Own_Copy_Check::places(). */
	private $places;

	/** @var array<int,string[]> The names still to come in each folder on the way this call has read, the next one last. */
	private $names = array();

	/**
	 * @param array $order Order.
	 */
	private function __construct( array $order ) {
		$this->order  = $order;
		$this->dir    = new AB_MCP_Own_Copy_Dir( $order );
		$this->places = AB_MCP_Own_Copy_Check::places();
		$this->at     = $order['at'] + array(
			'way'           => array( '' ),
			'part'          => null,
			'files'         => 0,
			'bytes'         => 0,
			'closed'        => 0,
			'links'         => 0,
			'linked'        => array(),
			'changed'       => 0,
			'installations' => 0,
		);
	}

	/**
	 * The worker (AB_MCP_Own_Copy).
	 *
	 * @param array $order Order.
	 * @param float $until When the time of the request is used up.
	 * @return array{done:bool,at:array,code:string}
	 */
	public static function run( array $order, $until ) {
		$files = new self( $order );
		$code  = $files->go( $until );
		if ( ! in_array( $code, array( '', 'lost', 'not_ours' ), true ) ) {
			// Without the lock what lies there is that of the request that has it.
			$files->drop();
		}
		$at   = $files->at;
		$done = '' === $code && array() === $at['way'];
		if ( $done && 0 === $at['files'] ) {
			return array(
				'done' => false,
				'at'   => array(),
				'code' => 'unread',
			);
		}
		if ( $done ) {
			unset( $at['way'], $at['part'] );
		}
		return array(
			'done' => $done,
			'at'   => $at,
			'code' => $code,
		);
	}

	/**
	 * Go on until the time is used up: an entry of a folder, or a piece of a
	 * large file, at least.
	 *
	 * @param float $until When the time is used up.
	 * @return string Code.
	 */
	private function go( $until ) {
		$room = 0;
		for ( $first = true; array() !== $this->at['way']; $first = false ) {
			if ( ! $first && microtime( true ) >= $until ) {
				return '';
			}
			if ( null !== $this->at['part'] || hrtime( true ) >= $room ) {
				if ( AB_MCP_Own_Copy_Check::low( $this->order['figures']['check'] ?? array() ) ) {
					return 'disk';
				}
				$room = hrtime( true ) + 1000000000;
			}
			$top    = count( $this->at['way'] ) - 1;
			$folder = implode( '/', array_map( 'rawurldecode', array_slice( $this->at['way'], 0, $top ) ) );
			$code   = isset( $this->names[ $top ] ) ? '' : $this->open( $folder, $top );
			if ( '' !== $code ) {
				return $code;
			}
			$name = array_pop( $this->names[ $top ] );
			if ( null === $name ) {
				unset( $this->names[ $top ] );
				array_pop( $this->at['way'] );
				$code = $this->drop();
			} else {
				$code = $this->entry( ltrim( $folder . '/' . $name, '/' ), $name, $top );
			}
			if ( '' !== $code ) {
				return $code;
			}
		}
		return '';
	}

	/**
	 * Read a folder on the way, and make the one of the copy. What is no
	 * folder (any more), or a link by now, has no names, and none is made.
	 *
	 * @param string $folder Path below the folder of WordPress; '' for that one.
	 * @param int    $top    Its place on the way.
	 * @return string Code.
	 */
	private function open( $folder, $top ) {
		$disk                = AB_MCP_Own_Copy_Check::disk();
		$at                  = $this->places['root'];
		$stat                = array( 'mode' => 0 );
		$this->names[ $top ] = array();
		foreach ( '' === $folder ? array() : explode( '/', $folder ) as $name ) {
			$at  .= '/' . $name;
			$stat = $disk->stat( $at );
			if ( in_array( $name, array( '', '.', '..' ), true ) || null === $stat || 0040000 !== ( $stat['mode'] & 0170000 ) ) {
				return '';
			}
		}
		$names = $disk->names( $at );
		if ( null === $names && '' === $folder ) {
			// Its end would be the end of all.
			unset( $this->names[ $top ] );
			return 'unread';
		}
		if ( null === $names ) {
			++$this->at['closed'];
			return '';
		}
		$this->names[ $top ] = self::order( $names, rawurldecode( $this->at['way'][ $top ] ) );
		return $this->dir->folder( $folder, $stat['mode'], rawurldecode( $this->at['part']['beside'] ?? '' ) );
	}

	/**
	 * The names of a folder that come after one, the next one last: first what
	 * protects it or is shown instead of its list, then the others, by their
	 * bytes, so each call has the same order, whatever the language of the
	 * server.
	 *
	 * @param string[] $names Names.
	 * @param string   $after The name done last; '' for none.
	 * @return string[]
	 */
	private static function order( array $names, $after ) {
		$as   = static function ( $name ) {
			$low = strtolower( $name );
			return ( '.htaccess' === $low ? '0' : ( 'web.config' === $low ? '1' : ( 0 === strpos( $low, 'index.' ) ? '2' : '3' ) ) ) . $name;
		};
		$last = '' === $after ? '' : $as( $after );
		$keys = array_filter(
			array_map( $as, $names ),
			static function ( $key ) use ( $last ) {
				return strcmp( $key, $last ) > 0;
			}
		);
		rsort( $keys, SORT_STRING );
		return array_map(
			static function ( $key ) {
				return substr( $key, 1 );
			},
			$keys
		);
	}

	/**
	 * One entry of a folder, or the next piece of it.
	 *
	 * @param string $path Path below the folder of WordPress.
	 * @param string $name Its name.
	 * @param int    $top  The place of its folder on the way.
	 * @return string Code.
	 */
	private function entry( $path, $name, $top ) {
		$kind = AB_MCP_Own_Copy_Check::entry( $path, $this->places, $this->order['name'] )[0];
		if ( 'file' !== $kind || rawurlencode( $path ) !== ( $this->at['part']['path'] ?? '' ) ) {
			// The large file it was in the middle of is gone, or another one comes before it by now.
			$code = $this->drop();
			if ( '' !== $code ) {
				return $code;
			}
		}
		if ( 'file' === $kind ) {
			$from             = $this->places['root'] . '/' . $path;
			$said             = $this->dir->take_over( $from, $path, $this->at['part'] );
			$this->at['part'] = $said['part'];
			if ( '' !== $said['code'] ) {
				return $said['code'];
			}
			if ( null !== $said['part'] ) {
				$this->names[ $top ][] = $name;
				return '';
			}
			if ( null !== $said['bytes'] ) {
				++$this->at['files'];
				$this->at['bytes']   += $said['bytes'];
				$this->at['changed'] += $said['changed'] ? 1 : 0;
			} elseif ( null !== AB_MCP_Own_Copy_Check::disk()->stat( $from ) ) {
				++$this->at['closed'];
			}
		} elseif ( 'links' === $kind || 'closed' === $kind || 'installations' === $kind ) {
			++$this->at[ $kind ];
			if ( 'links' === $kind && count( $this->at['linked'] ) < self::NAMED ) {
				$this->at['linked'][] = rawurlencode( $path );
			}
		}
		$this->at['way'][ $top ] = rawurlencode( $name );
		if ( 'folder' === $kind ) {
			$this->at['way'][] = '';
		}
		return '';
	}

	/**
	 * Remove what is there of a large file whose next piece does not come.
	 *
	 * @return string Code.
	 */
	private function drop() {
		if ( null === $this->at['part'] ) {
			return '';
		}
		$code = $this->dir->drop( $this->at['part'] );
		if ( '' === $code ) {
			$this->at['part'] = null;
		}
		return $code;
	}
}
