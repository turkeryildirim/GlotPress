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
		$response = $this->dispatch( 'POST', '/translation-sets' );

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
}
