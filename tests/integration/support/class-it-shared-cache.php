<?php
/**
 * A persistent object cache of the group "options" as the common drop-ins
 * keep one: what a request has read stays in its own memory, and what it
 * writes goes into a store all requests share (here a file). Put in place
 * of the cache of WordPress by start(), in this process and in a child
 * (AB_MCP_IT_Process, a call of the plan).
 *
 * @package AlphaBridge_MCP
 */

/**
 * Class AB_MCP_IT_Shared_Cache
 */
final class AB_MCP_IT_Shared_Cache extends WP_Object_Cache {

	/** @var string The file of the store. */
	private $file = '';

	/**
	 * Put a cache over this file in place; the one before is returned.
	 *
	 * @param string $file The file, made where it is missing.
	 * @return bool
	 */
	public static function start( $file ) {
		$cache                      = new self();
		$cache->file                = (string) $file;
		$GLOBALS['wp_object_cache'] = $cache; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the point of this class.
		wp_using_ext_object_cache( true );
		return true;
	}

	/** @return array<string,mixed> */
	private function store() {
		return is_file( $this->file ) ? (array) unserialize( (string) file_get_contents( $this->file ) ) : array(); // phpcs:ignore
	}

	public function get( $key, $group = 'default', $force = false, &$found = null ) {
		$value = parent::get( $key, $group, $force, $found );
		if ( $found || 'options' !== $group ) {
			return $value;
		}
		$store = $this->store();
		if ( ! array_key_exists( $key, $store ) ) {
			return false;
		}
		parent::set( $key, $store[ $key ], $group );
		return parent::get( $key, $group, $force, $found );
	}

	public function add( $key, $data, $group = 'default', $expire = 0 ) {
		if ( 'options' === $group ) {
			$this->get( $key, $group, false, $found );
			return $found ? false : $this->set( $key, $data, $group, $expire );
		}
		return parent::add( $key, $data, $group, $expire );
	}

	public function set( $key, $data, $group = 'default', $expire = 0 ) {
		if ( 'options' === $group ) {
			file_put_contents( $this->file, serialize( array( $key => $data ) + $this->store() ) ); // phpcs:ignore
		}
		return parent::set( $key, $data, $group, $expire );
	}

	public function delete( $key, $group = 'default', $deprecated = false ) {
		if ( 'options' === $group ) {
			file_put_contents( $this->file, serialize( array_diff_key( $this->store(), array( $key => true ) ) ) ); // phpcs:ignore
		}
		return parent::delete( $key, $group );
	}
}
