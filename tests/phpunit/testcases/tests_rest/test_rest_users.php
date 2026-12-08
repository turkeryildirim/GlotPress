<?php
/**
 * Tests for the REST API user endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Users_Controller
 */
class GP_Test_REST_Users_Controller extends GP_UnitTestCase_REST {

	/**
	 * Creates a user and returns its ID.
	 *
	 * @param array $args Extra arguments.
	 * @return int User ID.
	 */
	private function make_user( $args = array() ) {
		return $this->factory->user->create(
			$args + array(
				'user_login'   => 'translator',
				'display_name' => 'Translator',
			)
		);
	}

	/**
	 * Creates a translation set with a locale.
	 *
	 * @param string $locale Locale slug.
	 * @return GP_Translation_Set The set.
	 */
	private function make_set( $locale = 'de' ) {
		$project = $this->factory->project->create();

		return $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => $locale,
			)
		);
	}

	/**
	 * Backdates a translation.
	 *
	 * @param int $translation_id Translation ID.
	 * @param int $hours          Hours to subtract.
	 */
	private function backdate( $translation_id, $hours ) {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->gp_translations} SET date_added = DATE_SUB( NOW(), INTERVAL %d HOUR ) WHERE id = %d",
				$hours,
				$translation_id
			)
		);
	}

	/**
	 * A single user is returned by ID.
	 */
	public function test_get_item_returns_the_user() {
		$user_id = $this->make_user();

		$response = $this->dispatch( 'GET', '/users/' . $user_id );

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( $user_id, $data['id'] );
		$this->assertSame( 'translator', $data['user_login'] );
		$this->assertSame( 'Translator', $data['display_name'] );
		$this->assertNotSame( '', $data['user_nicename'] );
		$this->assertNotSame( '', $data['registered'] );
	}

	/**
	 * The item carries the documented fields, and never the email or the roles.
	 */
	public function test_get_item_returns_documented_fields() {
		$user_id = $this->make_user();

		$data = $this->dispatch( 'GET', '/users/' . $user_id )->get_data();

		$this->assertIsInt( $data['id'] );

		foreach ( array( 'user_login', 'display_name', 'user_nicename', 'registered' ) as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertIsString( $data[ $field ] );
		}

		$this->assertArrayNotHasKey( 'user_email', $data );
		$this->assertArrayNotHasKey( 'roles', $data );
		$this->assertArrayNotHasKey( 'user_pass', $data );
	}

	/**
	 * The item links to itself and its stats.
	 */
	public function test_get_item_links() {
		$user_id = $this->make_user();

		$links = $this->dispatch( 'GET', '/users/' . $user_id )->get_links();

		$this->assertArrayHasKey( 'self', $links );
		$this->assertStringEndsWith( '/glotpress/v1/users/' . $user_id, $links['self'][0]['href'] );
		$this->assertArrayHasKey( 'stats', $links );
		$this->assertStringEndsWith( '/users/' . $user_id . '/stats', $links['stats'][0]['href'] );
	}

	/**
	 * Sad path: an unknown ID is a 404 with a stable code.
	 */
	public function test_get_item_unknown_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/users/999999' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_user_not_found', $response );
	}

	/**
	 * Sad path: ID 0 is not a user.
	 */
	public function test_get_item_zero_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/users/0' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_user_not_found', $response );
	}

	/**
	 * Sad path: a non-numeric ID does not match the route.
	 */
	public function test_get_item_non_numeric_id_returns_rest_no_route() {
		$response = $this->dispatch( 'GET', '/users/abc' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * The current user is returned.
	 */
	public function test_get_me_returns_the_current_user() {
		$user_id = $this->factory->user->create( array( 'display_name' => 'Me' ) );
		wp_set_current_user( $user_id );

		$data = $this->dispatch( 'GET', '/users/me' )->get_data();

		$this->assertSame( $user_id, $data['id'] );
		$this->assertSame( 'Me', $data['display_name'] );
		$this->assertArrayNotHasKey( 'user_email', $data );
	}

	/**
	 * The me response links to the canonical user item and its stats.
	 */
	public function test_get_me_links() {
		$user_id = $this->factory->user->create();
		wp_set_current_user( $user_id );

		$links = $this->dispatch( 'GET', '/users/me' )->get_links();

		$this->assertStringEndsWith( '/users/' . $user_id, $links['self'][0]['href'] );
		$this->assertArrayHasKey( 'stats', $links );
	}

	/**
	 * Sad path: an anonymous caller is not logged in.
	 */
	public function test_get_me_requires_authentication() {
		$response = $this->dispatch( 'GET', '/users/me' );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_not_logged_in', $response );
	}

	/**
	 * Sad path: only GET is supported on the me route.
	 */
	public function test_get_me_unsupported_method_returns_rest_no_route() {
		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'POST', '/users/me' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * OPTIONS documents the me schema.
	 */
	public function test_get_me_options_documents_the_schema() {
		wp_set_current_user( $this->factory->user->create() );

		$data = $this->dispatch( 'OPTIONS', '/users/me' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertArrayHasKey( 'id', $data['schema']['properties'] );
	}

	/**
	 * The stats report the default window and the documented sections.
	 */
	public function test_get_stats_defaults_to_two_months() {
		$user_id = $this->make_user();

		$data = $this->dispatch( 'GET', '/users/' . $user_id . '/stats' )->get_data();

		$this->assertSame( 2, $data['months'] );

		foreach ( array( 'locales', 'translation_sets', 'permissions' ) as $section ) {
			$this->assertArrayHasKey( $section, $data );
			$this->assertIsArray( $data[ $section ] );
		}
	}

	/**
	 * The stats list the locales the user has contributed to.
	 */
	public function test_get_stats_lists_known_locales() {
		$user_id = $this->make_user();

		$german = $this->make_set( 'de' );
		$this->factory->translation->create_with_original_for_translation_set( $german, array( 'user_id' => $user_id ) );
		$this->factory->translation->create_with_original_for_translation_set( $german, array( 'user_id' => $user_id ) );

		$french = $this->make_set( 'fr' );
		$this->factory->translation->create_with_original_for_translation_set( $french, array( 'user_id' => $user_id ) );

		$locales = $this->dispatch( 'GET', '/users/' . $user_id . '/stats' )->get_data()['locales'];

		$this->assertCount( 2, $locales );

		$this->assertSame( 'de', $locales[0]['locale'] );
		$this->assertSame( 2, $locales[0]['count'] );
		$this->assertSame( 'German', $locales[0]['english_name'] );
		$this->assertSame( 'Deutsch', $locales[0]['native_name'] );

		$this->assertSame( 'fr', $locales[1]['locale'] );
		$this->assertSame( 1, $locales[1]['count'] );
	}

	/**
	 * Known locales count every translation, rejected included, like the legacy profile.
	 */
	public function test_get_stats_known_locales_count_rejected_translations() {
		$user_id = $this->make_user();

		$german = $this->make_set( 'de' );
		$this->factory->translation->create_with_original_for_translation_set(
			$german,
			array(
				'user_id' => $user_id,
				'status'  => 'rejected',
			)
		);

		$locales = $this->dispatch( 'GET', '/users/' . $user_id . '/stats' )->get_data()['locales'];

		$this->assertCount( 1, $locales );
		$this->assertSame( 1, $locales[0]['count'] );
	}

	/**
	 * Locales with the same count are ordered by slug.
	 */
	public function test_get_stats_locales_with_equal_counts_are_ordered_by_slug() {
		$user_id = $this->make_user();

		$french = $this->make_set( 'fr' );
		$this->factory->translation->create_with_original_for_translation_set( $french, array( 'user_id' => $user_id ) );

		$german = $this->make_set( 'de' );
		$this->factory->translation->create_with_original_for_translation_set( $german, array( 'user_id' => $user_id ) );

		$locales = $this->dispatch( 'GET', '/users/' . $user_id . '/stats' )->get_data()['locales'];

		$this->assertSame( array( 'de', 'fr' ), wp_list_pluck( $locales, 'locale' ) );
	}

	/**
	 * The stats list the sets the user has worked on recently, most recent first.
	 */
	public function test_get_stats_lists_recent_translation_sets() {
		$user_id = $this->make_user();

		$older = $this->make_set( 'de' );
		$older_translation = $this->factory->translation->create_with_original_for_translation_set( $older, array( 'user_id' => $user_id ) );
		$this->backdate( $older_translation->id, 1 );

		$newer = $this->make_set( 'fr' );
		$this->factory->translation->create_with_original_for_translation_set( $newer, array( 'user_id' => $user_id ) );
		$this->factory->translation->create_with_original_for_translation_set( $newer, array( 'user_id' => $user_id ) );

		$sets = $this->dispatch( 'GET', '/users/' . $user_id . '/stats' )->get_data()['translation_sets'];

		$this->assertCount( 2, $sets );

		$this->assertSame( $newer->id, $sets[0]['id'] );
		$this->assertSame( $newer->project_id, $sets[0]['project_id'] );
		$this->assertSame( 'French (France)', $sets[0]['english_name'] );
		$this->assertNotSame( '', $sets[0]['last_modified'] );
		$this->assertSame( 2, $sets[0]['count'] );

		$this->assertSame( $older->id, $sets[1]['id'] );
		$this->assertSame( 1, $sets[1]['count'] );
	}

	/**
	 * Rejected translations do not put a set in the recent list nor count towards it.
	 */
	public function test_get_stats_excludes_rejected_translations_from_recent_sets() {
		$user_id = $this->make_user();

		$rejected = $this->make_set( 'de' );
		$this->factory->translation->create_with_original_for_translation_set(
			$rejected,
			array(
				'user_id' => $user_id,
				'status'  => 'rejected',
			)
		);

		$current = $this->make_set( 'fr' );
		$this->factory->translation->create_with_original_for_translation_set( $current, array( 'user_id' => $user_id ) );

		$sets = $this->dispatch( 'GET', '/users/' . $user_id . '/stats' )->get_data()['translation_sets'];

		$this->assertCount( 1, $sets );
		$this->assertSame( $current->id, $sets[0]['id'] );
	}

	/**
	 * The months window decides which sets are recent.
	 */
	public function test_get_stats_respects_the_months_window() {
		global $wpdb;

		$user_id = $this->make_user();

		$set = $this->make_set( 'de' );
		$translation = $this->factory->translation->create_with_original_for_translation_set( $set, array( 'user_id' => $user_id ) );

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->gp_translations} SET date_added = DATE_SUB( NOW(), INTERVAL 6 MONTH ) WHERE id = %d",
				$translation->id
			)
		);

		$data = $this->dispatch( 'GET', '/users/' . $user_id . '/stats' )->get_data();

		$this->assertSame( array(), $data['translation_sets'] );

		$data = $this->dispatch( 'GET', '/users/' . $user_id . '/stats', array( 'months' => 12 ) )->get_data();

		$this->assertSame( 12, $data['months'] );
		$this->assertCount( 1, $data['translation_sets'] );
		$this->assertSame( $set->id, $data['translation_sets'][0]['id'] );
	}

	/**
	 * At most five recent sets are returned.
	 */
	public function test_get_stats_limits_recent_sets_to_five() {
		$user_id = $this->make_user();

		for ( $i = 0; $i < 6; $i++ ) {
			$set        = $this->make_set();
			$translation = $this->factory->translation->create_with_original_for_translation_set( $set, array( 'user_id' => $user_id ) );
			$this->backdate( $translation->id, 10 - $i );
		}

		$sets = $this->dispatch( 'GET', '/users/' . $user_id . '/stats' )->get_data()['translation_sets'];

		$this->assertCount( 5, $sets );
	}

	/**
	 * The stats list the sets the user may approve.
	 */
	public function test_get_stats_lists_approved_sets() {
		$user_id = $this->make_user();
		$set     = $this->make_set( 'de' );

		GP::$validator_permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'approve',
				'project_id'  => $set->project_id,
				'locale_slug' => $set->locale,
				'set_slug'    => $set->slug,
			)
		);

		$permissions = $this->dispatch( 'GET', '/users/' . $user_id . '/stats' )->get_data()['permissions'];

		$this->assertCount( 1, $permissions );

		$this->assertSame( $set->id, $permissions[0]['id'] );
		$this->assertSame( $set->project_id, $permissions[0]['project_id'] );
		$this->assertSame( $set->name, $permissions[0]['name'] );
		$this->assertSame( $set->slug, $permissions[0]['slug'] );
		$this->assertSame( 'de', $permissions[0]['locale'] );
		$this->assertSame( 'German', $permissions[0]['english_name'] );
	}

	/**
	 * Permissions that do not resolve to a set are skipped, as in the legacy profile.
	 */
	public function test_get_stats_skips_permissions_without_a_set() {
		$user_id = $this->make_user();

		// A validator permission for a set that no longer exists.
		GP::$validator_permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'approve',
				'project_id'  => 999999,
				'locale_slug' => 'de',
				'set_slug'    => 'default',
			)
		);

		// A permission in the flat translation-set format, which the profile never listed.
		$set = $this->make_set( 'fr' );
		GP::$permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'approve',
				'object_type' => 'translation-set',
				'object_id'   => $set->id,
			)
		);

		$permissions = $this->dispatch( 'GET', '/users/' . $user_id . '/stats' )->get_data()['permissions'];

		$this->assertSame( array(), $permissions );
	}

	/**
	 * The stats link to themselves and to the user.
	 */
	public function test_get_stats_links() {
		$user_id = $this->make_user();

		$links = $this->dispatch( 'GET', '/users/' . $user_id . '/stats' )->get_links();

		$this->assertArrayHasKey( 'self', $links );
		$this->assertStringEndsWith( '/users/' . $user_id . '/stats', $links['self'][0]['href'] );
		$this->assertArrayHasKey( 'up', $links );
		$this->assertStringEndsWith( '/users/' . $user_id, $links['up'][0]['href'] );
	}

	/**
	 * Sad path: an unknown user is a 404.
	 */
	public function test_get_stats_unknown_user_returns_not_found() {
		$response = $this->dispatch( 'GET', '/users/999999/stats' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_user_not_found', $response );
	}

	/**
	 * Sad path: months below 1 is rejected.
	 */
	public function test_get_stats_rejects_months_below_one() {
		$user_id = $this->make_user();

		$response = $this->dispatch( 'GET', '/users/' . $user_id . '/stats', array( 'months' => 0 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: months above 24 is rejected.
	 */
	public function test_get_stats_rejects_months_above_24() {
		$user_id = $this->make_user();

		$response = $this->dispatch( 'GET', '/users/' . $user_id . '/stats', array( 'months' => 25 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: a non-numeric months is rejected.
	 */
	public function test_get_stats_rejects_non_numeric_months() {
		$user_id = $this->make_user();

		$response = $this->dispatch( 'GET', '/users/' . $user_id . '/stats', array( 'months' => 'many' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: an unsupported method is a route error.
	 */
	public function test_unsupported_method_returns_rest_no_route() {
		$user_id = $this->make_user();

		$response = $this->dispatch( 'POST', '/users/' . $user_id );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * OPTIONS documents the item schema and the stats arguments.
	 */
	public function test_options_documents_the_schema() {
		$user_id = $this->make_user();

		$data = $this->dispatch( 'OPTIONS', '/users/' . $user_id )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertArrayHasKey( 'schema', $data );

		foreach ( array( 'id', 'user_login', 'display_name', 'user_nicename', 'registered' ) as $property ) {
			$this->assertArrayHasKey( $property, $data['schema']['properties'] );
		}

		$this->assertArrayHasKey( 'id', $data['endpoints'][0]['args'] );

		$data = $this->dispatch( 'OPTIONS', '/users/' . $user_id . '/stats' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertArrayHasKey( 'months', $data['endpoints'][0]['args'] );
	}
}
