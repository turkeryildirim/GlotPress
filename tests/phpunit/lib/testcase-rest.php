<?php
/**
 * GlotPress REST API test case.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

require_once __DIR__ . '/testcase.php';

/**
 * Base test case for the GlotPress REST API.
 *
 * Deliberately extends `GP_UnitTestCase` rather than `WP_Test_REST_Controller_Testcase`:
 * the availability of that class varies with the version of the WordPress test suite
 * installed, which would make the suite environment sensitive. Requests are dispatched with
 * `rest_do_request()` instead.
 *
 * This file is not collected by PHPUnit because the suite only matches files prefixed with
 * `test_`. Each REST test file requires it explicitly; the test bootstrap only auto-loads the
 * three older base classes.
 *
 * @since 4.2.0
 */
class GP_UnitTestCase_REST extends GP_UnitTestCase {

	/**
	 * The REST server used to dispatch requests.
	 *
	 * @var WP_REST_Server
	 */
	protected $server;

	/**
	 * Prepares a fresh REST server and registers the routes.
	 */
	public function setUp(): void {
		parent::setUp();

		// GP_UnitTestCase::clean_up_global_scope() empties the locale registry before every
		// test. Its shared instance is still set, so GP_Locales::instance() will not rebuild
		// it. Endpoints that read locales need the full registry, so recreate it.
		unset( $GLOBALS['gp_locales'] );
		GP_Locales::instance();

		global $wp_rest_server;

		$this->server    = new WP_REST_Server();
		$wp_rest_server  = $this->server;

		do_action( 'rest_api_init' );
	}

	/**
	 * Discards the REST server so routes do not leak between tests.
	 */
	public function tearDown(): void {
		global $wp_rest_server;

		$wp_rest_server = null;
		$this->server   = null;

		parent::tearDown();
	}

	/**
	 * Dispatches a request against the GlotPress namespace.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route relative to the namespace, e.g. `/projects`.
	 * @param array  $params Request parameters.
	 * @return WP_REST_Response The response.
	 */
	protected function dispatch( $method, $route, $params = array() ) {
		$request = new WP_REST_Request( $method, '/' . GP_REST_NAMESPACE . $route );

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_do_request( $request );
	}

	/**
	 * Asserts the response status.
	 *
	 * @param int               $expected Expected status code.
	 * @param WP_REST_Response  $response The response.
	 * @param string            $message  Optional. Assertion message.
	 */
	protected function assertStatus( $expected, $response, $message = '' ) {
		$this->assertSame( $expected, $response->get_status(), $message );
	}

	/**
	 * Asserts the response is an error with the given code.
	 *
	 * @param string           $expected Expected error code.
	 * @param WP_REST_Response $response The response.
	 * @param string           $message  Optional. Assertion message.
	 */
	protected function assertErrorCode( $expected, $response, $message = '' ) {
		$data = $response->get_data();

		$this->assertIsArray( $data, $message );

		if ( is_array( $data ) ) {
			$this->assertArrayHasKey( 'code', $data, $message );
			$this->assertSame( $expected, $data['code'], $message );
		}
	}
}
