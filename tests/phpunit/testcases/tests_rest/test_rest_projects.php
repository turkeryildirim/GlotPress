<?php
/**
 * Tests for the REST API projects endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Projects_Controller
 */
class GP_Test_REST_Projects_Controller extends GP_UnitTestCase_REST {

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
	 * The collection lists every project, including children.
	 */
	public function test_get_items_returns_all_projects() {
		$parent = $this->factory->project->create( array( 'name' => 'Parent' ) );
		$child  = $this->factory->project->create(
			array(
				'name'              => 'Child',
				'parent_project_id' => $parent->id,
			)
		);

		$response = $this->dispatch( 'GET', '/projects' );

		$this->assertStatus( 200, $response );
		$this->assertEqualSets( array( $parent->id, $child->id ), $this->ids( $response ) );
	}

	/**
	 * parent_project_id=0 reproduces the legacy top-level-only behaviour.
	 */
	public function test_get_items_filters_by_top_level() {
		$parent = $this->factory->project->create( array( 'name' => 'Parent' ) );
		$this->factory->project->create(
			array(
				'name'              => 'Child',
				'parent_project_id' => $parent->id,
			)
		);

		$response = $this->dispatch( 'GET', '/projects', array( 'parent_project_id' => 0 ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $parent->id ), $this->ids( $response ) );
	}

	/**
	 * parent_project_id limits the collection to direct children.
	 */
	public function test_get_items_filters_by_parent_project_id() {
		$parent = $this->factory->project->create( array( 'name' => 'Parent' ) );
		$child  = $this->factory->project->create(
			array(
				'name'              => 'Child',
				'parent_project_id' => $parent->id,
			)
		);
		$this->factory->project->create( array( 'name' => 'Elsewhere' ) );

		$response = $this->dispatch( 'GET', '/projects', array( 'parent_project_id' => $parent->id ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $child->id ), $this->ids( $response ) );
	}

	/**
	 * path filters to a single project.
	 */
	public function test_get_items_filters_by_path() {
		$parent = $this->factory->project->create( array( 'name' => 'Parent' ) );
		$child  = $this->factory->project->create(
			array(
				'name'              => 'Child',
				'parent_project_id' => $parent->id,
			)
		);
		$this->factory->project->create( array( 'name' => 'Other' ) );

		$expected = GP::$project->get( $child->id );

		$response = $this->dispatch( 'GET', '/projects', array( 'path' => $expected->path ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $child->id ), $this->ids( $response ) );
	}

	/**
	 * locale limits the collection to projects with a translation set in it.
	 */
	public function test_get_items_filters_by_locale() {
		$translated = $this->factory->project->create( array( 'name' => 'Translated' ) );
		$this->factory->project->create( array( 'name' => 'Untranslated' ) );

		$this->factory->translation_set->create(
			array(
				'project_id' => $translated->id,
				'locale'     => 'de',
			)
		);

		$response = $this->dispatch( 'GET', '/projects', array( 'locale' => 'de' ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $translated->id ), $this->ids( $response ) );
	}

	/**
	 * Sad path: an unknown locale is rejected rather than silently matching nothing.
	 */
	public function test_get_items_rejects_unknown_locale() {
		$response = $this->dispatch( 'GET', '/projects', array( 'locale' => 'zzz' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_locale', $response );
	}

	/**
	 * search matches both the name and the slug.
	 */
	public function test_get_items_filters_by_search() {
		$alpha = $this->factory->project->create( array( 'name' => 'Alpha' ) );
		$this->factory->project->create( array( 'name' => 'Beta' ) );

		$by_name = $this->dispatch( 'GET', '/projects', array( 'search' => 'lph' ) );

		$this->assertStatus( 200, $by_name );
		$this->assertSame( array( $alpha->id ), $this->ids( $by_name ) );
	}

	/**
	 * Sad path: LIKE wildcards in search are treated literally.
	 */
	public function test_get_items_search_escapes_wildcards() {
		$this->factory->project->create( array( 'name' => 'Alpha' ) );

		$response = $this->dispatch( 'GET', '/projects', array( 'search' => '%' ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array(), $this->ids( $response ) );
	}

	/**
	 * active filters to active or inactive projects.
	 */
	public function test_get_items_filters_by_active() {
		$active   = $this->factory->project->create(
			array(
				'name'   => 'Active',
				'active' => 1,
			)
		);
		$inactive = $this->factory->project->create(
			array(
				'name'   => 'Inactive',
				'active' => 0,
			)
		);

		$only_active = $this->dispatch( 'GET', '/projects', array( 'active' => true ) );
		$this->assertSame( array( $active->id ), $this->ids( $only_active ) );

		$only_inactive = $this->dispatch( 'GET', '/projects', array( 'active' => false ) );
		$this->assertSame( array( $inactive->id ), $this->ids( $only_inactive ) );
	}

	/**
	 * The collection is ordered by path, so pagination is stable.
	 */
	public function test_get_items_are_ordered_by_path() {
		$this->factory->project->create( array( 'name' => 'Beta' ) );
		$this->factory->project->create( array( 'name' => 'Alpha' ) );

		$response = $this->dispatch( 'GET', '/projects' );
		$paths    = wp_list_pluck( $response->get_data(), 'path' );

		$sorted = $paths;
		sort( $sorted, SORT_STRING );

		$this->assertSame( $sorted, $paths );
	}

	/**
	 * Pagination headers reflect the filtered total.
	 */
	public function test_get_items_sends_pagination_headers() {
		$this->factory->project->create();
		$this->factory->project->create();
		$this->factory->project->create();

		$response = $this->dispatch( 'GET', '/projects', array( 'per_page' => 2 ) );
		$headers  = $response->get_headers();

		$this->assertSame( 3, (int) $headers['X-WP-Total'] );
		$this->assertSame( 2, (int) $headers['X-WP-TotalPages'] );
		$this->assertCount( 2, $response->get_data() );
	}

	/**
	 * per_page limits the collection; the second page holds the rest.
	 */
	public function test_get_items_paginate() {
		$first  = $this->factory->project->create( array( 'name' => 'Aaa' ) );
		$second = $this->factory->project->create( array( 'name' => 'Bbb' ) );

		$page_one = $this->dispatch( 'GET', '/projects', array( 'per_page' => 1, 'page' => 1 ) );
		$page_two = $this->dispatch( 'GET', '/projects', array( 'per_page' => 1, 'page' => 2 ) );

		$this->assertSame( array( $first->id ), $this->ids( $page_one ) );
		$this->assertSame( array( $second->id ), $this->ids( $page_two ) );
	}

	/**
	 * offset skips items.
	 */
	public function test_get_items_respects_offset() {
		$this->factory->project->create( array( 'name' => 'Aaa' ) );
		$second = $this->factory->project->create( array( 'name' => 'Bbb' ) );

		$response = $this->dispatch( 'GET', '/projects', array( 'offset' => 1 ) );

		$this->assertSame( array( $second->id ), $this->ids( $response ) );
	}

	/**
	 * Sad path: page and offset together are rejected.
	 */
	public function test_get_items_rejects_page_and_offset_together() {
		$response = $this->dispatch(
			'GET',
			'/projects',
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
		$response = $this->dispatch( 'GET', '/projects', array( 'per_page' => GP_REST_Controller::MAX_PER_PAGE + 1 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: an invalid active value is rejected.
	 */
	public function test_get_items_rejects_invalid_active() {
		$response = $this->dispatch( 'GET', '/projects', array( 'active' => 'maybe' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: a negative parent_project_id is rejected.
	 */
	public function test_get_items_rejects_negative_parent_project_id() {
		$response = $this->dispatch( 'GET', '/projects', array( 'parent_project_id' => -1 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * A single project is returned by ID.
	 */
	public function test_get_item_returns_the_project() {
		$project = $this->factory->project->create(
			array(
				'name'        => 'Plugins',
				'description' => 'All the plugins',
				'active'      => 1,
			)
		);

		$response = $this->dispatch( 'GET', '/projects/' . $project->id );

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( $project->id, $data['id'] );
		$this->assertSame( 'Plugins', $data['name'] );
		$this->assertSame( 'plugins', $data['slug'] );
		$this->assertSame( 'plugins', $data['path'] );
		$this->assertSame( 'All the plugins', $data['description'] );
		$this->assertTrue( $data['active'] );
		$this->assertNull( $data['parent_project_id'] );
	}

	/**
	 * The item carries the documented fields with the documented types.
	 */
	public function test_get_item_returns_documented_fields() {
		$project  = $this->factory->project->create();
		$response = $this->dispatch( 'GET', '/projects/' . $project->id );

		$data = $response->get_data();

		$string_fields = array(
			'name',
			'slug',
			'path',
			'description',
			'source_url_template',
		);

		foreach ( $string_fields as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertIsString( $data[ $field ] );
		}

		$this->assertArrayHasKey( 'id', $data );
		$this->assertIsInt( $data['id'] );

		$this->assertArrayHasKey( 'active', $data );
		$this->assertIsBool( $data['active'] );

		$this->assertArrayHasKey( 'parent_project_id', $data );
		$this->assertNull( $data['parent_project_id'] );
	}

	/**
	 * A child project reports its parent ID and an `up` link.
	 */
	public function test_get_item_reports_the_parent() {
		$parent = $this->factory->project->create( array( 'name' => 'Parent' ) );
		$child  = $this->factory->project->create(
			array(
				'name'              => 'Child',
				'parent_project_id' => $parent->id,
			)
		);

		$response = $this->dispatch( 'GET', '/projects/' . $child->id );

		$this->assertSame( $parent->id, $response->get_data()['parent_project_id'] );
		$this->assertArrayHasKey( 'up', $response->get_links() );
	}

	/**
	 * The item links to itself and to the collection.
	 */
	public function test_get_item_links_to_self() {
		$project  = $this->factory->project->create();
		$response = $this->dispatch( 'GET', '/projects/' . $project->id );
		$links    = $response->get_links();

		$this->assertArrayHasKey( 'self', $links );
		$this->assertStringEndsWith( '/glotpress/v1/projects/' . $project->id, $links['self'][0]['href'] );
		$this->assertArrayHasKey( 'collection', $links );
	}

	/**
	 * Sad path: an unknown ID is a 404 with a stable code.
	 */
	public function test_get_item_unknown_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/projects/999999' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * Sad path: ID 0 is the internal locale glossary project and is not addressable.
	 */
	public function test_get_item_zero_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/projects/0' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * Sad path: a non-numeric ID does not match the route.
	 */
	public function test_get_item_non_numeric_id_returns_rest_no_route() {
		$response = $this->dispatch( 'GET', '/projects/abc' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * Sad path: an unknown child route is a route error.
	 */
	public function test_get_item_unknown_sub_route_returns_rest_no_route() {
		$project  = $this->factory->project->create();
		$response = $this->dispatch( 'GET', '/projects/' . $project->id . '/extra' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * Sad path: an unsupported method is a route error.
	 */
	public function test_unsupported_method_returns_rest_no_route() {
		$response = $this->dispatch( 'POST', '/projects' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * OPTIONS documents the collection and the item schema.
	 */
	public function test_options_documents_the_schema() {
		$data = $this->dispatch( 'OPTIONS', '/projects' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertArrayHasKey( 'schema', $data );
		$this->assertArrayHasKey( 'parent_project_id', $data['schema']['properties'] );
		$this->assertArrayHasKey( 'active', $data['schema']['properties'] );
		$this->assertArrayHasKey( 'parent_project_id', $data['endpoints'][0]['args'] );
	}
}
