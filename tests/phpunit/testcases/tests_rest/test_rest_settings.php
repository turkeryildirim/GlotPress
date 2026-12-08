<?php
/**
 * Tests for the REST API settings endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Settings_Controller
 */
class GP_Test_REST_Settings_Controller extends GP_UnitTestCase_REST {

	/**
	 * Creates a user and makes them the current one.
	 *
	 * @return int The user ID.
	 */
	private function act_as_user() {
		$user_id = $this->factory->user->create();
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * The defaults match the ones the legacy settings page shows.
	 */
	public function test_get_item_returns_the_defaults() {
		$this->act_as_user();

		$response = $this->dispatch( 'GET', '/settings' );

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( 15, $data['per_page'] );
		$this->assertSame( array( 'by' => 'priority', 'how' => 'desc' ), $data['default_sort'] );
		$this->assertSame( gp_get_site_timezone_choice(), $data['timezone'] );
	}

	/**
	 * The stored settings are returned.
	 */
	public function test_get_item_returns_the_stored_settings() {
		$user_id = $this->act_as_user();

		update_user_option( $user_id, 'gp_per_page', 30 );
		update_user_option( $user_id, 'gp_default_sort', array( 'by' => 'translation', 'how' => 'asc' ) );
		update_user_option( $user_id, 'gp_timezone', 'Europe/Berlin' );

		$data = $this->dispatch( 'GET', '/settings' )->get_data();

		$this->assertSame( 30, $data['per_page'] );
		$this->assertSame( array( 'by' => 'translation', 'how' => 'asc' ), $data['default_sort'] );
		$this->assertSame( 'Europe/Berlin', $data['timezone'] );
	}

	/**
	 * The response links to itself and to the current user.
	 */
	public function test_get_item_links() {
		$this->act_as_user();

		$links = $this->dispatch( 'GET', '/settings' )->get_links();

		$this->assertStringEndsWith( '/settings', $links['self'][0]['href'] );
		$this->assertStringEndsWith( '/users/me', $links['up'][0]['href'] );
	}

	/**
	 * A PATCH updates every setting and returns the result.
	 */
	public function test_patch_item_updates_every_setting() {
		$user_id = $this->act_as_user();

		$response = $this->dispatch(
			'PATCH',
			'/settings',
			array(
				'per_page'     => 42,
				'default_sort' => array(
					'by'  => 'length',
					'how' => 'asc',
				),
				'timezone'     => 'Europe/Berlin',
			)
		);

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( 42, $data['per_page'] );
		$this->assertSame( array( 'by' => 'length', 'how' => 'asc' ), $data['default_sort'] );
		$this->assertSame( 'Europe/Berlin', $data['timezone'] );

		$this->assertSame( '42', get_user_option( 'gp_per_page', $user_id ) );
		$this->assertSame( 'Europe/Berlin', get_user_option( 'gp_timezone', $user_id ) );
	}

	/**
	 * A PATCH changes only the sent keys.
	 */
	public function test_patch_item_is_partial() {
		$user_id = $this->act_as_user();

		update_user_option( $user_id, 'gp_per_page', 30 );
		update_user_option( $user_id, 'gp_timezone', 'Europe/Berlin' );

		$response = $this->dispatch( 'PATCH', '/settings', array( 'per_page' => 7 ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( 7, $response->get_data()['per_page'] );
		$this->assertSame( 'Europe/Berlin', $response->get_data()['timezone'] );
	}

	/**
	 * A PATCH of default_sort keeps the key that was not sent.
	 */
	public function test_patch_item_merges_default_sort_keys() {
		$user_id = $this->act_as_user();

		update_user_option( $user_id, 'gp_default_sort', array( 'by' => 'translation', 'how' => 'desc' ) );

		$data = $this->dispatch( 'PATCH', '/settings', array( 'default_sort' => array( 'by' => 'length' ) ) )->get_data();

		$this->assertSame( array( 'by' => 'length', 'how' => 'desc' ), $data['default_sort'] );
	}

	/**
	 * An empty timezone makes the user follow the site again.
	 */
	public function test_patch_item_empty_timezone_follows_the_site() {
		$user_id = $this->act_as_user();

		update_user_option( $user_id, 'gp_timezone', 'Europe/Berlin' );

		$response = $this->dispatch( 'PATCH', '/settings', array( 'timezone' => '' ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( gp_get_site_timezone_choice(), $response->get_data()['timezone'] );
		$this->assertFalse( get_user_option( 'gp_timezone', $user_id ) );
	}

	/**
	 * The site timezone itself is not stored.
	 */
	public function test_patch_item_site_timezone_is_not_stored() {
		$user_id = $this->act_as_user();

		$response = $this->dispatch( 'PATCH', '/settings', array( 'timezone' => gp_get_site_timezone_choice() ) );

		$this->assertStatus( 200, $response );
		$this->assertFalse( get_user_option( 'gp_timezone', $user_id ) );
	}

	/**
	 * Sad path: an unknown sort field is rejected.
	 */
	public function test_patch_item_rejects_unknown_sort_by() {
		$this->act_as_user();

		$response = $this->dispatch( 'PATCH', '/settings', array( 'default_sort' => array( 'by' => 'banana' ) ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: an unknown sort direction is rejected.
	 */
	public function test_patch_item_rejects_unknown_sort_how() {
		$this->act_as_user();

		$response = $this->dispatch( 'PATCH', '/settings', array( 'default_sort' => array( 'how' => 'up' ) ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: a timezone WordPress does not know is rejected.
	 */
	public function test_patch_item_rejects_unknown_timezone() {
		$this->act_as_user();

		$response = $this->dispatch( 'PATCH', '/settings', array( 'timezone' => 'Mars/Phobos' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: a non-positive per_page is rejected.
	 */
	public function test_patch_item_rejects_invalid_per_page() {
		$this->act_as_user();

		$response = $this->dispatch( 'PATCH', '/settings', array( 'per_page' => 0 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: GET requires authentication.
	 */
	public function test_get_item_requires_authentication() {
		$response = $this->dispatch( 'GET', '/settings' );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_not_logged_in', $response );
	}

	/**
	 * Sad path: PATCH requires authentication.
	 */
	public function test_patch_item_requires_authentication() {
		$response = $this->dispatch( 'PATCH', '/settings', array( 'per_page' => 20 ) );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_not_logged_in', $response );
	}

	/**
	 * Sad path: only GET and PATCH are supported.
	 */
	public function test_unsupported_method_returns_rest_no_route() {
		$this->act_as_user();

		$response = $this->dispatch( 'POST', '/settings' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * OPTIONS documents the schema and the update arguments.
	 */
	public function test_options_documents_the_schema() {
		$this->act_as_user();

		$data = $this->dispatch( 'OPTIONS', '/settings' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertSame( 'glotpress_settings', $data['schema']['title'] );

		foreach ( array( 'per_page', 'default_sort', 'timezone' ) as $property ) {
			$this->assertArrayHasKey( $property, $data['schema']['properties'] );
		}

		$patch = null;
		foreach ( $data['endpoints'] as $endpoint ) {
			if ( in_array( 'PATCH', $endpoint['methods'], true ) ) {
				$patch = $endpoint;
			}
		}

		$this->assertNotNull( $patch );
		$this->assertArrayHasKey( 'per_page', $patch['args'] );
		$this->assertArrayHasKey( 'default_sort', $patch['args'] );
		$this->assertArrayHasKey( 'timezone', $patch['args'] );
	}
}
