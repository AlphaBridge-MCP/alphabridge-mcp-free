<?php
/**
 * Email addresses, usernames and billing names leave the site only when the
 * call asks for them.
 *
 * Six readers carry such a field: wp_get_site_settings, wp_list_users,
 * wp_get_user, wp_wc_list_orders, wp_wc_get_order and wp_wc_list_customers.
 * Each field has a switch of its own (include_…), off by default. Without it
 * the key is not in the answer at all, rather than there and empty, which
 * would read as «this account has none».
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_REST_Controller;
use AB_MCP_Tool_Registry;
use AB_MCP_Tools_Menus_Users;
use AB_MCP_Tools_Options_Settings;
use AB_MCP_Tools_Shop;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use WP_REST_Request;

require_once __DIR__ . '/menus-shop-stubs.php';
require_once __DIR__ . '/../includes/tools/class-tools-menus-users.php';
require_once __DIR__ . '/../includes/tools/class-tools-options-settings.php';
require_once __DIR__ . '/../includes/tools/class-tools-shop.php';

final class PersonalFieldsOnRequestTest extends TestCase {

	/** Tool => its switches, each with the key it adds. */
	private const SWITCHES = array(
		'wp_get_site_settings' => array( 'include_admin_email' => 'admin_email' ),
		'wp_list_users'        => array( 'include_email' => 'email', 'include_login' => 'login' ),
		'wp_get_user'          => array( 'include_email' => 'email', 'include_login' => 'login' ),
		'wp_wc_list_orders'    => array( 'include_customer_name' => 'customer', 'include_email' => 'email' ),
		'wp_wc_get_order'      => array( 'include_customer_name' => 'customer', 'include_email' => 'email' ),
		'wp_wc_list_customers' => array( 'include_email' => 'email' ),
	);

	protected function setUp(): void {
		ab_test_reset();
		( new ReflectionProperty( \AB_MCP_Auth::class, 'current_scope' ) )->setValue( null, 'full' );
		update_option( 'blogname', 'Velo Muster' );
		update_option( 'admin_email', 'admin@example.test' );
		$GLOBALS['ab_test_can']       = static fn( string $cap, array $args ): bool => true;
		$GLOBALS['ab_test_user_more'] = 0;
		$GLOBALS['ab_test_user_rows'] = array(
			(object) array( 'ID' => 2, 'user_login' => 'anna-login', 'user_email' => 'anna@example.test', 'first_name' => 'Anna', 'last_name' => 'Muster', 'display_name' => 'Anna M.', 'roles' => array( 'editor' ) ),
		);
		$GLOBALS['ab_test_users'][7]  = (object) array(
			'ID'              => 7,
			'user_login'      => 'ben-login',
			'user_email'      => 'ben@example.test',
			'display_name'    => 'Ben B.',
			'first_name'      => 'Ben',
			'last_name'       => 'Beispiel',
			'roles'           => array( 'author' ),
			'user_registered' => '2026-09-21 10:00:00',
		);
	}

	private function registry(): AB_MCP_Tool_Registry {
		$r = new AB_MCP_Tool_Registry();
		foreach ( array( AB_MCP_Tools_Options_Settings::class => 'options', AB_MCP_Tools_Menus_Users::class => 'users', AB_MCP_Tools_Shop::class => 'woocommerce' ) as $class => $group ) {
			$r->set_current_group( $group, $group );
			$class::register( $r );
		}
		return $r;
	}

	/** The result of a tools/call, as a client gets it. */
	private function call( string $tool, array $arguments ): array {
		$request = new WP_REST_Request();
		$request->set_json_params(
			array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'method'  => 'tools/call',
				'params'  => array( 'name' => $tool, 'arguments' => $arguments ),
			)
		);
		return ( new AB_MCP_REST_Controller( $this->registry() ) )->handle( $request )->get_data()['result'];
	}

	private function shop(): void {
		require_once __DIR__ . '/woo-stubs.php';
		$GLOBALS['ab_test_wc'] = array(
			'orders'       => array(
				5 => array( 'id' => 5, 'status' => 'processing', 'total' => '89.00', 'currency' => 'CHF', 'billing_first_name' => 'Carla', 'billing_last_name' => 'Muster', 'billing_email' => 'carla@example.test', 'date' => '2026-10-27T09:00:00+01:00', 'payment_method_title' => 'Twint', 'customer_note' => 'Please ring twice.', 'items' => array( array( 'name' => 'City bike', 'quantity' => 1, 'total' => '89.00' ) ) ),
			),
			'order_counts' => array( 2 => 3 ),
		);
	}

	/* ---------------------------------------------------------- settings */

	public function testTheSettingsCarryTheAdminEmailOnlyOnRequest(): void {
		$rest = array( 'title', 'tagline', 'url', 'wp_url', 'timezone', 'language', 'posts_per_page', 'date_format', 'permalink' );
		foreach ( array( array(), array( 'include_admin_email' => false ) ) as $args ) {
			$res = AB_MCP_Tools_Options_Settings::get_site_settings( $args );
			self::assertSame( $rest, array_keys( $res ), 'The key is absent, not empty; the other settings stay.' );
			self::assertSame( 'Velo Muster', $res['title'] );
		}
		$res = AB_MCP_Tools_Options_Settings::get_site_settings( array( 'include_admin_email' => true ) );
		self::assertSame( 'admin@example.test', $res['admin_email'] );
		self::assertEqualsCanonicalizing( array_merge( $rest, array( 'admin_email' ) ), array_keys( $res ) );
	}

	public function testTheSwitchArrivesThroughTheEndpointAndOpensNothing(): void {
		self::assertArrayNotHasKey( 'admin_email', $this->call( 'wp_get_site_settings', array() )['structuredContent'] );
		self::assertSame( 'admin@example.test', $this->call( 'wp_get_site_settings', array( 'include_admin_email' => true ) )['structuredContent']['admin_email'] );

		$GLOBALS['ab_test_can'] = static fn( string $cap, array $args ): bool => 'manage_options' !== $cap;
		$res = $this->call( 'wp_get_site_settings', array( 'include_admin_email' => true ) );
		self::assertTrue( $res['isError'], 'The settings still need manage_options.' );
		self::assertStringNotContainsString( 'admin@example.test', (string) json_encode( $res ) );
	}

	/* ------------------------------------------------------------- users */

	/** @return array<string,array{0:array<string,bool>,1:string[]}> */
	public static function userSwitches(): array {
		return array(
			'nothing asked for' => array( array(), array() ),
			'both refused'      => array( array( 'include_email' => false, 'include_login' => false ), array() ),
			'email only'        => array( array( 'include_email' => true ), array( 'email' ) ),
			'login only'        => array( array( 'include_login' => true ), array( 'login' ) ),
			'both'              => array( array( 'include_email' => true, 'include_login' => true ), array( 'login', 'email' ) ),
		);
	}

	#[DataProvider( 'userSwitches' )]
	public function testAUserListCarriesEmailAndLoginEachOnRequest( array $args, array $expected ): void {
		$user = AB_MCP_Tools_Menus_Users::list_users( $args )['users'][0];
		self::assertEqualsCanonicalizing( array_merge( array( 'id', 'name', 'roles' ), $expected ), array_keys( $user ) );
		self::assertSame( array( 2, 'Anna M.', array( 'editor' ) ), array( $user['id'], $user['name'], $user['roles'] ) );
		self::assertSame( in_array( 'email', $expected, true ) ? 'anna@example.test' : null, $user['email'] ?? null );
		self::assertSame( in_array( 'login', $expected, true ) ? 'anna-login' : null, $user['login'] ?? null );
	}

	public function testASearchForAnAddressFindsTheAccountWithoutRepeatingIt(): void {
		$res = AB_MCP_Tools_Menus_Users::list_users( array( 'search' => 'anna@example.test' ) );
		self::assertSame( '*anna@example.test*', $GLOBALS['ab_test_user_query']['search'] );
		self::assertSame( 2, $res['users'][0]['id'] );
		self::assertStringNotContainsString( 'anna@example.test', (string) json_encode( $res ) );
	}

	#[DataProvider( 'userSwitches' )]
	public function testOneUserCarriesEmailAndLoginEachOnRequest( array $args, array $expected ): void {
		$user = AB_MCP_Tools_Menus_Users::get_user( array( 'id' => 7 ) + $args );
		self::assertEqualsCanonicalizing( array_merge( array( 'id', 'name', 'first_name', 'last_name', 'roles', 'registered' ), $expected ), array_keys( $user ) );
		self::assertSame( array( 'Ben B.', 'Ben', 'Beispiel' ), array( $user['name'], $user['first_name'], $user['last_name'] ) );
		self::assertSame( in_array( 'email', $expected, true ) ? 'ben@example.test' : null, $user['email'] ?? null );
		self::assertSame( in_array( 'login', $expected, true ) ? 'ben-login' : null, $user['login'] ?? null );
	}

	/* -------------------------------------------------------------- shop */

	/** @return array<string,array{0:array<string,bool>,1:string[]}> */
	public static function orderSwitches(): array {
		return array(
			'nothing asked for' => array( array(), array() ),
			'both refused'      => array( array( 'include_customer_name' => false, 'include_email' => false ), array() ),
			'name only'         => array( array( 'include_customer_name' => true ), array( 'customer' ) ),
			'email only'        => array( array( 'include_email' => true ), array( 'email' ) ),
			'both'              => array( array( 'include_customer_name' => true, 'include_email' => true ), array( 'customer', 'email' ) ),
		);
	}

	#[DataProvider( 'orderSwitches' )]
	public function testOrdersCarryBillingNameAndEmailEachOnRequest( array $args, array $expected ): void {
		$this->shop();
		$summary = array( 'id', 'status', 'total', 'currency', 'date' );
		$listed  = AB_MCP_Tools_Shop::list_orders( $args )['items'][0];
		$one     = AB_MCP_Tools_Shop::get_order( array( 'id' => 5 ) + $args );
		self::assertEqualsCanonicalizing( array_merge( $summary, $expected ), array_keys( $listed ), 'wp_wc_list_orders' );
		self::assertEqualsCanonicalizing( array_merge( $summary, array( 'items', 'payment_method', 'note_to_customer' ), $expected ), array_keys( $one ), 'wp_wc_get_order' );
		foreach ( array( $listed, $one ) as $order ) {
			self::assertSame( in_array( 'customer', $expected, true ) ? 'Carla Muster' : null, $order['customer'] ?? null );
			self::assertSame( in_array( 'email', $expected, true ) ? 'carla@example.test' : null, $order['email'] ?? null );
		}
		self::assertSame( 'Please ring twice.', $one['note_to_customer'], 'The note stays as it was.' );
	}

	public function testCustomersCarryTheirEmailOnRequestAndTheirNameAlways(): void {
		$this->shop();
		foreach ( array( array(), array( 'include_email' => false ) ) as $args ) {
			self::assertSame( array( array( 'id' => 2, 'name' => 'Anna Muster', 'order_count' => 3 ) ), AB_MCP_Tools_Shop::list_customers( $args )['customers'] );
		}
		$customer = AB_MCP_Tools_Shop::list_customers( array( 'include_email' => true ) )['customers'][0];
		self::assertSame( 'anna@example.test', $customer['email'] );
		self::assertSame( 'Anna Muster', $customer['name'] );
	}

	/* ------------------------------------------------------ definitions */

	public function testEverySwitchIsABooleanOffByDefaultAndNamedInTheDescription(): void {
		$r = $this->registry();
		foreach ( self::SWITCHES as $name => $switches ) {
			$def   = $r->get( $name );
			$props = (array) ( $def['inputSchema']['properties'] ?? array() );
			$found = array_values( array_filter( array_keys( $props ), static fn( string $key ): bool => 0 === strpos( $key, 'include_' ) ) );
			self::assertEqualsCanonicalizing( array_keys( $switches ), $found, $name );
			foreach ( array_keys( $switches ) as $switch ) {
				self::assertSame( 'boolean', $props[ $switch ]['type'], $name . '.' . $switch );
				self::assertFalse( $props[ $switch ]['default'], $name . '.' . $switch );
				self::assertStringContainsString( $switch, $def['description'], $name . ' names ' . $switch );
				self::assertNotContains( $switch, (array) ( $def['inputSchema']['required'] ?? array() ), $name . '.' . $switch );
			}
		}
	}

	public function testATextThatSendsToTheSettingsForTheEmailNamesTheSwitch(): void {
		require_once __DIR__ . '/../includes/tools/class-tools-system.php';
		$r = $this->registry();
		\AB_MCP_Tools_System::register( $r );
		foreach ( array( 'wp_site_info', 'wp_update_site_settings' ) as $name ) {
			self::assertStringContainsString( 'include_admin_email', $r->get( $name )['description'], $name );
		}
	}
}
