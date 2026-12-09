<?php
/**
 * Tests for the REST API translation set endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Translation_Sets_Controller
 */
class GP_Test_REST_Translation_Sets_Controller extends GP_UnitTestCase_REST {

	/**
	 * Returns the IDs in a collection response, in order.
	 *
	 * @param WP_REST_Response $response The response.
	 * @return int[] IDs.
	 */
	private function ids( $response ) {
		return wp_list_pluck( $response->get_data(), 'id' );
	}

	/**
	 * The collection lists translation sets.
	 */
	public function test_get_items_returns_sets() {
		$project = $this->factory->project->create();
		$set     = $this->factory->translation_set->create( array( 'project_id' => $project->id ) );

		$response = $this->dispatch( 'GET', '/translation-sets' );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $set->id ), $this->ids( $response ) );
	}

	/**
	 * project_id limits the collection to one project's sets.
	 */
	public function test_get_items_filters_by_project_id() {
		$project = $this->factory->project->create( array( 'name' => 'One' ) );
		$other   = $this->factory->project->create( array( 'name' => 'Two' ) );

		$wanted = $this->factory->translation_set->create( array( 'project_id' => $project->id ) );
		$this->factory->translation_set->create( array( 'project_id' => $other->id ) );

		$response = $this->dispatch( 'GET', '/translation-sets', array( 'project_id' => $project->id ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $wanted->id ), $this->ids( $response ) );
	}

	/**
	 * locale limits the collection to one locale.
	 */
	public function test_get_items_filters_by_locale() {
		$project = $this->factory->project->create();

		$german = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);
		$this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'fr',
				'slug'       => 'another',
			)
		);

		$response = $this->dispatch( 'GET', '/translation-sets', array( 'locale' => 'de' ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $german->id ), $this->ids( $response ) );
	}

	/**
	 * slug limits the collection to one slug.
	 */
	public function test_get_items_filters_by_slug() {
		$project = $this->factory->project->create();

		$default = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'slug'       => 'default',
			)
		);
		$this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'fr',
				'slug'       => 'informal',
			)
		);

		$response = $this->dispatch( 'GET', '/translation-sets', array( 'slug' => 'default' ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $default->id ), $this->ids( $response ) );
	}

	/**
	 * Sad path: an unknown locale is rejected rather than silently matching nothing.
	 */
	public function test_get_items_rejects_unknown_locale() {
		$response = $this->dispatch( 'GET', '/translation-sets', array( 'locale' => 'zzz' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_locale', $response );
	}

	/**
	 * The collection is ordered by project, then name, then ID.
	 */
	public function test_get_items_are_ordered() {
		$project = $this->factory->project->create();

		$beta  = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'name'       => 'Beta',
				'locale'     => 'de',
			)
		);
		$alpha = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'name'       => 'Alpha',
				'locale'     => 'de',
				'slug'       => 'second',
			)
		);

		$response = $this->dispatch( 'GET', '/translation-sets' );

		$this->assertSame( array( $alpha->id, $beta->id ), $this->ids( $response ) );
	}

	/**
	 * Pagination headers reflect the total.
	 */
	public function test_get_items_sends_pagination_headers() {
		$project = $this->factory->project->create();

		$this->factory->translation_set->create( array( 'project_id' => $project->id ) );
		$this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);
		$this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'fr',
				'slug'       => 'fr',
			)
		);

		$response = $this->dispatch( 'GET', '/translation-sets', array( 'per_page' => 2 ) );
		$headers  = $response->get_headers();

		$this->assertSame( 3, (int) $headers['X-WP-Total'] );
		$this->assertSame( 2, (int) $headers['X-WP-TotalPages'] );
		$this->assertCount( 2, $response->get_data() );
	}

	/**
	 * The collection paginates through the RFC 5988 Link header, and the links keep the
	 * filters of the request.
	 */
	public function test_get_items_sends_the_link_header() {
		$one = $this->factory->project->create();
		$two = $this->factory->project->create();

		$this->factory->translation_set->create( array( 'project_id' => $one->id, 'locale' => 'de' ) );
		$this->factory->translation_set->create( array( 'project_id' => $two->id, 'locale' => 'de' ) );

		$response = $this->dispatch( 'GET', '/translation-sets', array( 'per_page' => 1, 'locale' => 'de' ) );
		$headers  = $response->get_headers();

		$this->assertSame( 2, (int) $headers['X-WP-Total'] );

		$link = $headers['Link'];

		$this->assertStringContainsString( '/glotpress/v1/translation-sets?', $link );
		$this->assertStringContainsString( 'locale', $link );
		$this->assertStringContainsString( 'rel="next"', $link );
		$this->assertStringContainsString( 'rel="last"', $link );
	}

	/**
	 * offset skips items.
	 */
	public function test_get_items_respects_offset() {
		$project = $this->factory->project->create();

		$this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'name'       => 'Alpha',
			)
		);
		$second = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'name'       => 'Beta',
				'locale'     => 'de',
			)
		);

		$response = $this->dispatch( 'GET', '/translation-sets', array( 'offset' => 1 ) );

		$this->assertSame( array( $second->id ), $this->ids( $response ) );
	}

	/**
	 * Sad path: page and offset together are rejected.
	 */
	public function test_get_items_rejects_page_and_offset_together() {
		$response = $this->dispatch(
			'GET',
			'/translation-sets',
			array(
				'page'   => 1,
				'offset' => 1,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_pagination', $response );
	}

	/**
	 * Sad path: per_page above the maximum is rejected.
	 */
	public function test_get_items_rejects_per_page_above_maximum() {
		$response = $this->dispatch( 'GET', '/translation-sets', array( 'per_page' => GP_REST_Controller::MAX_PER_PAGE + 1 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: project_id below the minimum is rejected.
	 */
	public function test_get_items_rejects_invalid_project_id() {
		$response = $this->dispatch( 'GET', '/translation-sets', array( 'project_id' => 0 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * A single set is returned by ID.
	 */
	public function test_get_item_returns_the_set() {
		$project = $this->factory->project->create();
		$set     = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'name'       => 'German',
				'locale'     => 'de',
			)
		);

		$response = $this->dispatch( 'GET', '/translation-sets/' . $set->id );

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( $set->id, $data['id'] );
		$this->assertSame( 'German', $data['name'] );
		$this->assertSame( 'default', $data['slug'] );
		$this->assertSame( $project->id, $data['project_id'] );
		$this->assertSame( 'de', $data['locale'] );
		$this->assertSame( 'de_DE', $data['wp_locale'] );
	}

	/**
	 * The item carries the documented fields with the documented types.
	 */
	public function test_get_item_returns_documented_fields() {
		$set      = $this->factory->translation_set->create();
		$response = $this->dispatch( 'GET', '/translation-sets/' . $set->id );

		$data = $response->get_data();

		foreach ( array( 'name', 'slug', 'locale' ) as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertIsString( $data[ $field ] );
		}

		foreach ( array( 'id', 'project_id' ) as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertIsInt( $data[ $field ] );
		}

		$counts = array(
			'current_count',
			'untranslated_count',
			'waiting_count',
			'changesrequested_count',
			'fuzzy_count',
			'warnings_count',
			'all_count',
			'percent_translated',
		);

		foreach ( $counts as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertIsInt( $data[ $field ] );
		}

		$this->assertArrayHasKey( 'last_modified', $data );
	}

	/**
	 * Counts reflect the translations of the set.
	 */
	public function test_get_item_counts_reflect_translations() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$this->factory->translation->create_with_original_for_translation_set(
			$set,
			array( 'status' => 'current' )
		);
		$this->factory->translation->create_with_original_for_translation_set(
			$set,
			array( 'status' => 'waiting' )
		);

		// A third original without any translation.
		$this->factory->original->create( array( 'project_id' => $set->project_id ) );

		wp_cache_delete( $set->id, 'translation_set_status_breakdown' );

		$data = $this->dispatch( 'GET', '/translation-sets/' . $set->id )->get_data();

		$this->assertSame( 1, $data['current_count'] );
		$this->assertSame( 1, $data['waiting_count'] );
		$this->assertSame( 1, $data['untranslated_count'] );
		$this->assertSame( 3, $data['all_count'] );
		$this->assertSame( 33, $data['percent_translated'] );
	}

	/**
	 * last_modified is null while the set has no current translations.
	 */
	public function test_get_item_last_modified_is_null_without_translations() {
		$set = $this->factory->translation_set->create();

		$data = $this->dispatch( 'GET', '/translation-sets/' . $set->id )->get_data();

		$this->assertNull( $data['last_modified'] );
	}

	/**
	 * The item links to itself, the collection and its project.
	 */
	public function test_get_item_links() {
		$set      = $this->factory->translation_set->create();
		$response = $this->dispatch( 'GET', '/translation-sets/' . $set->id );
		$links    = $response->get_links();

		$this->assertArrayHasKey( 'self', $links );
		$this->assertStringEndsWith( '/glotpress/v1/translation-sets/' . $set->id, $links['self'][0]['href'] );
		$this->assertArrayHasKey( 'collection', $links );
		$this->assertArrayHasKey( 'up', $links );
		$this->assertStringEndsWith( '/glotpress/v1/projects/' . $set->project_id, $links['up'][0]['href'] );
	}

	/**
	 * Sad path: an unknown ID is a 404 with a stable code.
	 */
	public function test_get_item_unknown_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/translation-sets/999999' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * Sad path: ID 0 is not a translation set.
	 */
	public function test_get_item_zero_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/translation-sets/0' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * Sad path: a non-numeric ID does not match the route.
	 */
	public function test_get_item_non_numeric_id_returns_rest_no_route() {
		$response = $this->dispatch( 'GET', '/translation-sets/abc' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * Sad path: an unsupported method is a route error.
	 */
	public function test_unsupported_method_returns_rest_no_route() {
		$response = $this->dispatch( 'PUT', '/translation-sets' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * OPTIONS documents the collection and the item schema.
	 */
	public function test_options_documents_the_schema() {
		$data = $this->dispatch( 'OPTIONS', '/translation-sets' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertArrayHasKey( 'schema', $data );
		$this->assertArrayHasKey( 'project_id', $data['schema']['properties'] );
		$this->assertArrayHasKey( 'percent_translated', $data['schema']['properties'] );
		$this->assertArrayHasKey( 'project_id', $data['endpoints'][0]['args'] );
	}

	/**
	 * Creates a user with the write right on the given projects and makes them the
	 * current one.
	 *
	 * @param int[] $project_ids The projects the user may write to.
	 * @return int The user ID.
	 */
	private function act_as_writer_of( $project_ids ) {
		$user_id = $this->factory->user->create();

		foreach ( (array) $project_ids as $project_id ) {
			GP::$permission->create(
				array(
					'user_id'     => $user_id,
					'action'      => 'write',
					'object_type' => 'project',
					'object_id'   => $project_id,
				)
			);
		}

		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * A writer of the project creates a set.
	 */
	public function test_post_item_creates_a_set() {
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch(
			'POST',
			'/translation-sets',
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);

		$this->assertStatus( 201, $response );
		$this->assertStringEndsWith( '/translation-sets/' . $response->get_data()['id'], $response->get_headers()['Location'] );

		$data = $response->get_data();

		$this->assertSame( (int) $project->id, $data['project_id'] );
		$this->assertSame( 'de', $data['locale'] );
		$this->assertSame( 'German', $data['name'] );
		$this->assertSame( 'default', $data['slug'] );

		$stored = GP::$translation_set->get( $data['id'] );

		$this->assertSame( 'German', $stored->name );
	}

	/**
	 * The sent name and slug are used instead of the defaults.
	 */
	public function test_post_item_honours_the_sent_name_and_slug() {
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$data = $this->dispatch(
			'POST',
			'/translation-sets',
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
				'name'       => 'Deutsch (Sie)',
				'slug'       => 'formal',
			)
		)->get_data();

		$this->assertSame( 'Deutsch (Sie)', $data['name'] );
		$this->assertSame( 'formal', $data['slug'] );
	}

	/**
	 * Sad path: a project and locale can have only one set per slug.
	 */
	public function test_post_item_rejects_duplicate_sets() {
		$project = $this->factory->project->create();
		$this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
				'slug'       => 'default',
			)
		);

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/translation-sets',
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);

		$this->assertStatus( 409, $response );
		$this->assertErrorCode( 'glotpress_duplicate_translation_set', $response );
	}

	/**
	 * Sad path: anonymous callers may not create sets.
	 */
	public function test_post_item_requires_authentication() {
		$project = $this->factory->project->create();

		$response = $this->dispatch(
			'POST',
			'/translation-sets',
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: a validator of a set may not create sets in its project.
	 */
	public function test_post_item_forbids_users_without_the_right() {
		$project = $this->factory->project->create();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translation-sets',
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown project is a 404.
	 */
	public function test_post_item_unknown_project_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/translation-sets',
			array(
				'project_id' => 999999,
				'locale'     => 'de',
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * Sad path: the locale must exist. Argument validation reports it in the
	 * WordPress-standard shape, with the detail under `data.params`.
	 */
	public function test_post_item_rejects_unknown_locales() {
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/translation-sets',
			array(
				'project_id' => $project->id,
				'locale'     => 'zzz',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
		$this->assertArrayHasKey( 'locale', $response->get_data()['data']['params'] );
	}

	/**
	 * A PATCH changes only the sent keys.
	 */
	public function test_patch_item_updates_only_the_sent_keys() {
		$project = $this->factory->project->create();
		$set     = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
				'name'       => 'German',
				'slug'       => 'default',
			)
		);

		$this->act_as_writer_of( array( $project->id ) );

		$data = $this->dispatch( 'PATCH', '/translation-sets/' . $set->id, array( 'name' => 'Deutsch' ) )->get_data();

		$this->assertSame( 'Deutsch', $data['name'] );
		$this->assertSame( 'default', $data['slug'] );
		$this->assertSame( 'de', $data['locale'] );
	}

	/**
	 * Sad path: a slug collision within the project and locale is a 409.
	 */
	public function test_patch_item_rejects_slug_collisions() {
		$project = $this->factory->project->create();
		$set     = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
				'slug'       => 'default',
			)
		);
		$this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
				'slug'       => 'formal',
			)
		);

		$this->act_as_admin();

		$response = $this->dispatch( 'PATCH', '/translation-sets/' . $set->id, array( 'slug' => 'formal' ) );

		$this->assertStatus( 409, $response );
		$this->assertErrorCode( 'glotpress_duplicate_translation_set', $response );
	}

	/**
	 * Sad path: anonymous callers may not edit.
	 */
	public function test_patch_item_requires_authentication() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$response = $this->dispatch( 'PATCH', '/translation-sets/' . $set->id, array( 'name' => 'X' ) );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: editing needs the write right on the set's project.
	 */
	public function test_patch_item_forbids_users_without_the_right() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'PATCH', '/translation-sets/' . $set->id, array( 'name' => 'X' ) );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown set is a 404.
	 */
	public function test_patch_item_unknown_id_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch( 'PATCH', '/translation-sets/999999', array( 'name' => 'X' ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * Deleting a set takes its translations and glossary with it.
	 */
	public function test_delete_item_deletes_the_set_and_its_contents() {
		$project = $this->factory->project->create();
		$set     = $this->factory->translation_set->create( array( 'project_id' => $project->id, 'locale' => 'de' ) );

		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'status'     => '+active',
			)
		);
		$this->factory->translation->create(
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translation_0'      => 'Hallo',
			)
		);
		GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );

		$this->act_as_admin();

		$response = $this->dispatch( 'DELETE', '/translation-sets/' . $set->id );

		$this->assertStatus( 204, $response );
		$this->assertNull( $response->get_data() );
		$this->assertFalse( GP::$translation_set->get( $set->id ) );
		$this->assertSame( array(), GP::$translation->find_many( array( 'translation_set_id' => $set->id ) ) );
		$this->assertFalse( GP::$glossary->by_set_id( $set->id ) );
	}

	/**
	 * Sad path: anonymous callers may not delete.
	 */
	public function test_delete_item_requires_authentication() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$response = $this->dispatch( 'DELETE', '/translation-sets/' . $set->id );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: deleting needs the delete right on the set's project.
	 */
	public function test_delete_item_forbids_users_without_the_right() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		// The write right does not include deleting.
		$this->act_as_writer_of( array( $set->project_id ) );

		$response = $this->dispatch( 'DELETE', '/translation-sets/' . $set->id );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown set is a 404.
	 */
	public function test_delete_item_unknown_id_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch( 'DELETE', '/translation-sets/999999' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * Creates a GlotPress admin and makes them the current user.
	 *
	 * @return int The user ID.
	 */
	private function act_as_admin() {
		$user_id = $this->factory->user->create_admin();
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * OPTIONS documents the write arguments.
	 */
	public function test_write_options_document_the_arguments() {
		$data = $this->dispatch( 'OPTIONS', '/translation-sets' )->get_data();

		$methods = array();
		foreach ( $data['endpoints'] as $endpoint ) {
			foreach ( $endpoint['methods'] as $method ) {
				$methods[ $method ] = $endpoint;
			}
		}

		$this->assertArrayHasKey( 'POST', $methods );
		$this->assertArrayHasKey( 'project_id', $methods['POST']['args'] );
		$this->assertArrayHasKey( 'locale', $methods['POST']['args'] );

		$data = $this->dispatch( 'OPTIONS', '/translation-sets/1' )->get_data();

		$methods = array();
		foreach ( $data['endpoints'] as $endpoint ) {
			foreach ( $endpoint['methods'] as $method ) {
				$methods[ $method ] = $endpoint;
			}
		}

		$this->assertArrayHasKey( 'PATCH', $methods );
		$this->assertArrayHasKey( 'name', $methods['PATCH']['args'] );
		$this->assertArrayNotHasKey( 'project_id', $methods['PATCH']['args'] );
	}

	/**
	 * A writer creates sets for a list of locales in one batch.
	 */
	public function test_batch_creates_sets_for_locales() {
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array(
				'project_id' => $project->id,
				'locales'    => array( 'de', 'fr' ),
			)
		);

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( (int) $project->id, $data['project_id'] );
		$this->assertFalse( $data['dry_run'] );
		$this->assertCount( 2, $data['results'] );

		foreach ( $data['results'] as $result ) {
			$this->assertSame( 'created', $result['result'] );
			$this->assertSame( 'default', $result['slug'] );
			$this->assertSame( $result['locale'], $result['set']['locale'] );
			$this->assertSame( $result['name'], $result['set']['name'] );
		}

		$this->assertSame( 'German', $data['results'][0]['name'] );
		$this->assertSame( 'French (France)', $data['results'][1]['name'] );

		$sets = GP::$translation_set->by_project_id( $project->id );

		$this->assertCount( 2, $sets );
	}

	/**
	 * Explicit set definitions carry their own slug and name.
	 */
	public function test_batch_accepts_explicit_sets() {
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$data = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array(
				'project_id' => $project->id,
				'sets'       => array(
					array(
						'locale' => 'de',
						'slug'  => 'formal',
						'name'  => 'Deutsch (Sie)',
					),
				),
			)
		)->get_data();

		$this->assertSame( 'created', $data['results'][0]['result'] );
		$this->assertSame( 'formal', $data['results'][0]['slug'] );
		$this->assertSame( 'Deutsch (Sie)', $data['results'][0]['name'] );

		$set = GP::$translation_set->by_project_id_slug_and_locale( $project->id, 'formal', 'de' );

		$this->assertSame( 'Deutsch (Sie)', $set->name );
	}

	/**
	 * A dry run reports what would happen without creating anything.
	 */
	public function test_batch_dry_run_previews_without_creating() {
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$data = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array(
				'project_id' => $project->id,
				'locales'    => array( 'de', 'de' ),
				'dry_run'    => true,
			)
		)->get_data();

		$this->assertTrue( $data['dry_run'] );
		$this->assertSame( 'would_create', $data['results'][0]['result'] );
		$this->assertArrayNotHasKey( 'set', $data['results'][0] );

		// A repeated entry is reported as existing, without an ID in a dry run.
		$this->assertSame( 'exists', $data['results'][1]['result'] );
		$this->assertArrayNotHasKey( 'set_id', $data['results'][1] );

		// Nothing was created.
		$this->assertSame( array(), GP::$translation_set->by_project_id( $project->id ) );
	}

	/**
	 * Existing and invalid entries are reported per entry.
	 */
	public function test_batch_reports_existing_and_invalid_entries() {
		$project = $this->factory->project->create();
		$this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
				'slug'       => 'default',
			)
		);

		$this->act_as_admin();

		$data = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array(
				'project_id' => $project->id,
				'locales'    => array( 'de', 'zzz', 'fr' ),
			)
		)->get_data();

		$this->assertSame( 'exists', $data['results'][0]['result'] );
		$this->assertArrayHasKey( 'set_id', $data['results'][0] );

		$this->assertSame( 'invalid_locale', $data['results'][1]['result'] );

		$this->assertSame( 'created', $data['results'][2]['result'] );
		$this->assertCount( 2, GP::$translation_set->by_project_id( $project->id ) );
	}

	/**
	 * A repeated entry within one run is reported as existing.
	 */
	public function test_batch_reports_repeated_entries_as_existing() {
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$data = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array(
				'project_id' => $project->id,
				'locales'    => array( 'de', 'de' ),
			)
		)->get_data();

		$this->assertSame( 'created', $data['results'][0]['result'] );
		$this->assertSame( 'exists', $data['results'][1]['result'] );
		$this->assertArrayHasKey( 'set_id', $data['results'][1] );
		$this->assertCount( 1, GP::$translation_set->by_project_id( $project->id ) );
	}

	/**
	 * Sad path: the two list forms cannot be combined.
	 */
	public function test_batch_rejects_both_forms() {
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array(
				'project_id' => $project->id,
				'locales'    => array( 'de' ),
				'sets'       => array( array( 'locale' => 'fr' ) ),
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: one of the list forms is required.
	 */
	public function test_batch_requires_locales_or_sets() {
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array( 'project_id' => $project->id )
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: anonymous callers may not batch.
	 */
	public function test_batch_requires_authentication() {
		$response = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array(
				'project_id' => 1,
				'locales'    => array( 'de' ),
			)
		);

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: the batch needs the write right on the project.
	 */
	public function test_batch_forbids_users_without_the_right() {
		$project = $this->factory->project->create();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array(
				'project_id' => $project->id,
				'locales'    => array( 'de' ),
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown project is a 404.
	 */
	public function test_batch_unknown_project_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array(
				'project_id' => 999999,
				'locales'    => array( 'de' ),
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * OPTIONS documents the batch arguments.
	 */
	public function test_batch_options_document_the_arguments() {
		$data = $this->dispatch( 'OPTIONS', '/translation-sets/batch' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );

		foreach ( array( 'project_id', 'locales', 'sets', 'dry_run' ) as $arg ) {
			$this->assertArrayHasKey( $arg, $data['endpoints'][0]['args'] );
		}
	}

	/**
	 * Builds PO text for the import tests.
	 *
	 * @param array $entries Entries as arrays with `msgid`, `msgstr` and optional
	 *                        `comments` and `references`.
	 * @return string The PO text.
	 */
	private function po( $entries ) {
		$content = '';

		foreach ( $entries as $entry ) {
			if ( ! empty( $entry['comments'] ) ) {
				$content .= '#. ' . $entry['comments'] . "\n";
			}

			if ( ! empty( $entry['references'] ) ) {
				$content .= '#: ' . $entry['references'] . "\n";
			}

			$content .= 'msgid "' . $entry['msgid'] . '"' . "\n";
			$content .= 'msgstr "' . ( isset( $entry['msgstr'] ) ? $entry['msgstr'] : '' ) . '"' . "\n\n";
		}

		return $content;
	}

	/**
	 * Creates a project with a de set and one original.
	 *
	 * @return array `[ project, set, original ]`.
	 */
	private function import_fixture() {
		$project = $this->factory->project->create();
		$set     = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		return array( $project, $set, $original );
	}

	/**
	 * Creates a validator for a set and makes them the current one.
	 *
	 * @param GP_Translation_Set $set The translation set.
	 * @return int The user ID.
	 */
	private function act_as_validator( $set ) {
		$user_id = $this->factory->user->create();

		GP::$validator_permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'approve',
				'project_id'  => $set->project_id,
				'locale_slug' => $set->locale,
				'set_slug'    => $set->slug,
			)
		);

		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * An approver imports translations as waiting.
	 */
	public function test_import_items_imports_translations() {
		list( , $set, $original ) = $this->import_fixture();

		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => $this->po( array( array( 'msgid' => 'Hello world', 'msgstr' => 'Hallo Welt' ) ) ),
			)
		);

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( (int) $set->id, $data['translation_set_id'] );
		$this->assertSame( 'po', $data['format'] );
		$this->assertSame( 'waiting', $data['status'] );
		$this->assertSame( 1, $data['imported'] );

		$translation = GP::$translation->find_one(
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'status'             => 'waiting',
			)
		);

		$this->assertNotFalse( $translation );
		$this->assertSame( 'Hallo Welt', $translation->translation_0 );
	}

	/**
	 * An approver may import as current.
	 */
	public function test_import_items_imports_as_current_for_approvers() {
		list( , $set, ) = $this->import_fixture();

		$this->act_as_validator( $set );

		$data = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => $this->po( array( array( 'msgid' => 'Hello world', 'msgstr' => 'Hallo Welt' ) ) ),
				'status'  => 'current',
			)
		)->get_data();

		$this->assertSame( 'current', $data['status'] );
		$this->assertSame( 1, $data['imported'] );

		$this->assertSame(
			1,
			count( GP::$translation->find_many( array( 'translation_set_id' => $set->id, 'status' => 'current' ) ) )
		);
	}

	/**
	 * A waiting-only importer may import as waiting, but not as current.
	 */
	public function test_import_items_allows_waiting_importers_for_waiting_only() {
		list( , $set, ) = $this->import_fixture();

		$user_id = $this->factory->user->create();
		GP::$permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'import-waiting',
				'object_type' => 'translation-set',
				'object_id'   => $set->id,
			)
		);
		wp_set_current_user( $user_id );

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => $this->po( array( array( 'msgid' => 'Hello world', 'msgstr' => 'Hallo Welt' ) ) ),
			)
		);

		$this->assertStatus( 200, $response );
		$this->assertSame( 1, $response->get_data()['imported'] );

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => $this->po( array( array( 'msgid' => 'Hello world', 'msgstr' => 'Hallo Welt' ) ) ),
				'status'  => 'current',
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * The file import runs the same parser as the JSON import.
	 */
	public function test_import_items_from_file_uses_the_same_parser() {
		list( , $set, ) = $this->import_fixture();

		$this->act_as_validator( $set );

		$content = $this->po( array( array( 'msgid' => 'Hello world', 'msgstr' => 'Hallo Welt' ) ) );
		$file    = tempnam( get_temp_dir(), 'gp-test-import' );
		file_put_contents( $file, $content );

		// The REST server reads the upload into the request's file parameters, which
		// rest_do_request() does not populate from $_FILES.
		$request = new WP_REST_Request( 'POST', '/' . GP_REST_NAMESPACE . '/translation-sets/' . $set->id . '/import-file' );
		$request->set_file_params(
			array(
				'file' => array(
					'name'     => 'import.po',
					'type'     => 'text/x-po',
					'tmp_name' => $file,
					'error'    => UPLOAD_ERR_OK,
					'size'     => strlen( $content ),
				),
			)
		);

		$response = rest_do_request( $request );

		unlink( $file );

		$this->assertStatus( 200, $response );
		$this->assertSame( 'po', $response->get_data()['format'] );
		$this->assertSame( 1, $response->get_data()['imported'] );
	}

	/**
	 * A file whose strings match nothing reports zero.
	 */
	public function test_import_items_reports_zero_when_nothing_matches() {
		list( , $set, ) = $this->import_fixture();

		$this->act_as_validator( $set );

		$data = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => $this->po( array( array( 'msgid' => 'Not in the project', 'msgstr' => 'Nicht dabei' ) ) ),
			)
		)->get_data();

		$this->assertSame( 0, $data['imported'] );
	}

	/**
	 * Sad path: unparseable content is a 422.
	 */
	public function test_import_items_rejects_unparseable_content() {
		list( , $set, ) = $this->import_fixture();

		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => "this is not a PO file {\x01\x02",
			)
		);

		$this->assertStatus( 422, $response );
		$this->assertErrorCode( 'glotpress_import_failed', $response );
	}

	/**
	 * Sad path: anonymous callers may not import.
	 */
	public function test_import_items_requires_authentication() {
		list( , $set, ) = $this->import_fixture();

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => 'msgid ""',
			)
		);

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: importing needs one of the import rights.
	 */
	public function test_import_items_forbids_users_without_the_right() {
		list( , $set, ) = $this->import_fixture();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => 'msgid ""',
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown set is a 404.
	 */
	public function test_import_items_unknown_set_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/translation-sets/999999/import',
			array(
				'format'  => 'po',
				'content' => 'msgid ""',
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * Sad path: the JSON endpoint rejects an unknown format.
	 */
	public function test_import_items_rejects_an_unknown_format() {
		list( , $set, ) = $this->import_fixture();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'banana',
				'content' => 'msgid ""',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: only waiting and current are importable statuses.
	 */
	public function test_import_items_rejects_an_unknown_status() {
		list( , $set, ) = $this->import_fixture();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => 'msgid ""',
				'status'  => 'fuzzy',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: the file endpoint requires an uploaded file.
	 */
	public function test_import_items_from_file_requires_a_file() {
		list( , $set, ) = $this->import_fixture();

		$this->act_as_admin();

		$response = $this->dispatch( 'POST', '/translation-sets/' . $set->id . '/import-file' );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * The export returns the entries with their translations.
	 */
	public function test_export_items_returns_the_entries() {
		list( , $set, $original ) = $this->import_fixture();

		$this->factory->translation->create(
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translation_0'      => 'Hallo Welt',
				'status'             => 'current',
			)
		);

		$data = $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export' )->get_data();

		$this->assertCount( 1, $data );
		$this->assertSame( 'Hello world', $data[0]['singular'] );
		$this->assertNull( $data[0]['plural'] );
		$this->assertNull( $data[0]['context'] );
		$this->assertSame( array( 'Hallo Welt', null ), $data[0]['translations'] );
	}

	/**
	 * The default export follows the export route: current strings and untranslated
	 * originals; the status filter narrows it.
	 */
	public function test_export_items_status_filter() {
		list( , $set, $original ) = $this->import_fixture();

		$this->factory->translation->create(
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translation_0'      => 'Hallo Welt',
				'status'             => 'current',
			)
		);

		$other = $this->factory->original->create(
			array(
				'project_id' => $set->project_id,
				'singular'   => 'Goodbye world',
				'status'     => '+active',
			)
		);
		$this->factory->translation->create(
			array(
				'original_id'        => $other->id,
				'translation_set_id' => $set->id,
				'translation_0'      => 'Auf Wiedersehen',
				'status'             => 'waiting',
			)
		);

		// The default follows the export route: the current string and the untranslated one.
		$data = $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export' )->get_data();

		$this->assertCount( 2, $data );

		$data = $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export', array( 'status' => 'current' ) )->get_data();

		$this->assertCount( 1, $data );
		$this->assertSame( 'Hello world', $data[0]['singular'] );

		$data = $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export', array( 'status' => 'waiting' ) )->get_data();

		$this->assertCount( 1, $data );
		$this->assertSame( 'Goodbye world', $data[0]['singular'] );
	}

	/**
	 * Sad path: an unknown set is a 404.
	 */
	public function test_export_items_unknown_set_returns_not_found() {
		$response = $this->dispatch( 'GET', '/translation-sets/999999/export' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * The export download URL points at the legacy export route.
	 */
	public function test_export_file_item_returns_the_download_url() {
		list( $project, $set, ) = $this->import_fixture();

		$data = $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export-file', array( 'format' => 'po' ) )->get_data();

		$this->assertSame( 'po', $data['format'] );
		$this->assertSame( $project->path . '-de.po', $data['filename'] );
		$this->assertMatchesRegularExpression( '#/projects/' . $project->path . '/de/default/export-translations/?\\?format=po$#', $data['url'] );
	}

	/**
	 * Sad path: an unknown format is rejected.
	 */
	public function test_export_file_item_rejects_an_unknown_format() {
		list( , $set, ) = $this->import_fixture();

		$response = $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export-file', array( 'format' => 'banana' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: an unknown set is a 404.
	 */
	public function test_export_file_item_unknown_set_returns_not_found() {
		$response = $this->dispatch( 'GET', '/translation-sets/999999/export-file', array( 'format' => 'po' ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * OPTIONS documents the import and export arguments.
	 */
	public function test_import_export_options_document_the_arguments() {
		$data = $this->dispatch( 'OPTIONS', '/translation-sets/1/import' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertArrayHasKey( 'format', $data['endpoints'][0]['args'] );
		$this->assertArrayHasKey( 'content', $data['endpoints'][0]['args'] );

		$data = $this->dispatch( 'OPTIONS', '/translation-sets/1/export-file' )->get_data();

		$this->assertSame( 'glotpress_translation_set_export_file', $data['schema']['title'] );
		$this->assertArrayHasKey( 'format', $data['endpoints'][0]['args'] );
	}
}
