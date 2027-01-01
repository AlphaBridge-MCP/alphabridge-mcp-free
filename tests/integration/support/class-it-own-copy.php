<?php
/**
 * The step config of a staging copy a site makes of itself, in a process of
 * its own (AB_MCP_IT_Process::calls()): with the constants of the
 * wp-config.php the case gave that site. The secrets in it are never in the
 * answer.
 *
 * @package AlphaBridge_MCP
 */

require_once AB_MCP_DIR . 'includes/copy/class-own-copy.php';
require_once AB_MCP_DIR . 'includes/copy/class-own-copy-config.php';

/**
 * Class AB_MCP_IT_Own_Copy
 */
final class AB_MCP_IT_Own_Copy {

	/**
	 * The order of the site goes on with the worker of config alone.
	 *
	 * @return array{code:string,step:string,at:array,figures:array|null}
	 */
	public static function config() {
		$said  = AB_MCP_Own_Copy::go_on( AB_MCP_Own_Copy::state()['id'], array( 'config' => array( 'AB_MCP_Own_Copy_Config', 'run' ) ) );
		$order = AB_MCP_Own_Copy::state();
		return array(
			'code'    => $said['code'],
			'step'    => $order['step'],
			'at'      => $order['at'],
			'figures' => $order['figures']['config'] ?? null,
		);
	}
}
