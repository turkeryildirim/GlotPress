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
	 * A search (which carries a literal percent sign in its LIKE) still lists rows, and the
	 * total matches the rows. Guards the nested prepare() on WordPress older than 4.8.3.
	 */
	public function test_get_items_search_lists_rows_with_a_matching_total() {
		$this->factory->project->create( array( 'name' => 'Alpha one' ) );
		$this->factory->project->create( array( 'name' => 'Alpha two' ) );
		$this->factory->project->create( array( 'name' => 'Beta' ) );

		$response = $this->dispatch( 'GET', '/projects', array( 'search' => 'Alpha' ) );

		$this->assertStatus( 200, $response );
		$this->assertCount( 2, $response->get_data() );
		$this->assertSame( '2', (string) $response->get_headers()['X-WP-Total'] );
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
	 * The collection paginates through the RFC 5988 Link header.
	 */
	public function test_get_items_sends_the_link_header() {
		$this->factory->project->create( array( 'name' => 'Alpha' ) );
		$this->factory->project->create( array( 'name' => 'Beta' ) );
		$this->factory->project->create( array( 'name' => 'Gamma' ) );

		$response = $this->dispatch( 'GET', '/projects', array( 'per_page' => 1 ) );
		$headers  = $response->get_headers();

		$link = $headers['Link'];

		$this->assertStringContainsString( '/glotpress/v1/projects?', $link );
		$this->assertStringContainsString( 'page=2', $link );
		$this->assertStringContainsString( 'rel="next"', $link );
		$this->assertStringContainsString( 'rel="last"', $link );
		$this->assertStringNotContainsString( 'rel="first"', $link );

		// A filter survives pagination: the links keep the search term.
		$response = $this->dispatch( 'GET', '/projects', array( 'per_page' => 1, 'search' => 'a' ) );
		$link     = $response->get_headers()['Link'];

		$this->assertStringContainsString( 'search', $link );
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
		$response = $this->dispatch( 'PUT', '/projects' );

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

	/**
	 * Creates a user with the GlotPress admin right and makes them the current one.
	 *
	 * @return int The user ID.
	 */
	private function act_as_admin() {
		$user_id = $this->factory->user->create_admin();
		wp_set_current_user( $user_id );

		return $user_id;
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
	 * A new top-level project is created.
	 */
	public function test_post_item_creates_a_project() {
		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/projects',
			array(
				'name'        => 'My Plugin',
				'description' => 'A plugin project.',
			)
		);

		$this->assertStatus( 201, $response );
		$this->assertStringEndsWith( '/projects/' . $response->get_data()['id'], $response->get_headers()['Location'] );

		$data = $response->get_data();

		$this->assertSame( 'My Plugin', $data['name'] );
		$this->assertSame( 'my-plugin', $data['slug'] );
		$this->assertSame( 'my-plugin', $data['path'] );
		$this->assertSame( 'A plugin project.', $data['description'] );
		$this->assertNull( $data['parent_project_id'] );
		$this->assertTrue( $data['active'] );

		$stored = GP::$project->get( $data['id'] );

		$this->assertSame( 'my-plugin', $stored->path );
	}

	/**
	 * A sub-project is created under its parent.
	 */
	public function test_post_item_creates_a_sub_project() {
		$this->act_as_admin();

		$parent = $this->factory->project->create();

		$data = $this->dispatch(
			'POST',
			'/projects',
			array(
				'name'              => 'Child',
				'parent_project_id'  => $parent->id,
			)
		)->get_data();

		$this->assertSame( (int) $parent->id, $data['parent_project_id'] );
		$this->assertSame( $parent->path . '/child', $data['path'] );
	}

	/**
	 * A writer of the parent may create a sub-project under it.
	 */
	public function test_post_item_allows_a_writer_of_the_parent() {
		$parent = $this->factory->project->create();

		$this->act_as_writer_of( array( $parent->id ) );

		$response = $this->dispatch(
			'POST',
			'/projects',
			array(
				'name'             => 'Child',
				'parent_project_id' => $parent->id,
			)
		);

		$this->assertStatus( 201, $response );
	}

	/**
	 * Sad path: anonymous callers may not create projects.
	 */
	public function test_post_item_requires_authentication() {
		$response = $this->dispatch( 'POST', '/projects', array( 'name' => 'X' ) );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: writing to one project does not grant creating under another.
	 */
	public function test_post_item_forbids_a_writer_of_another_project() {
		$parent = $this->factory->project->create();
		$other  = $this->factory->project->create();

		$this->act_as_writer_of( array( $other->id ) );

		$response = $this->dispatch(
			'POST',
			'/projects',
			array(
				'name'             => 'Child',
				'parent_project_id' => $parent->id,
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: creating a top-level project needs a global right, not one project's.
	 */
	public function test_post_item_forbids_project_writers_from_top_level() {
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch( 'POST', '/projects', array( 'name' => 'Top level' ) );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown parent is a 404.
	 */
	public function test_post_item_unknown_parent_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/projects',
			array(
				'name'             => 'Child',
				'parent_project_id' => 999999,
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * Sad path: the name is required.
	 */
	public function test_post_item_rejects_missing_name() {
		$this->act_as_admin();

		$response = $this->dispatch( 'POST', '/projects', array( 'description' => 'No name' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_missing_callback_param', $response );
	}

	/**
	 * Model validation rejects an empty name or a slug that sanitizes to empty.
	 *
	 * @dataProvider invalid_project_fields
	 */
	public function test_post_item_rejects_invalid_project( $fields ) {
		$this->act_as_admin();
		$response = $this->dispatch( 'POST', '/projects', $fields );
		$this->assertStatus( 422, $response );
		$this->assertErrorCode( 'glotpress_invalid_project', $response );
	}

	/**
	 * Invalid project fields for creation.
	 *
	 * @return array Test cases.
	 */
	public function invalid_project_fields() {
		return array(
			'empty name' => array( array( 'name' => '', 'slug' => 'valid' ) ),
			'invalid slug' => array( array( 'name' => 'Valid', 'slug' => '!!!' ) ),
		);
	}

	/**
	 * An invalid partial update leaves the stored project unchanged.
	 */
	public function test_patch_item_rejects_invalid_project() {
		$project = $this->factory->project->create( array( 'name' => 'Before', 'slug' => 'before' ) );
		$this->act_as_writer_of( array( $project->id ) );
		$response = $this->dispatch( 'PATCH', '/projects/' . $project->id, array( 'slug' => '!!!' ) );
		$this->assertStatus( 422, $response );
		$this->assertErrorCode( 'glotpress_invalid_project', $response );
		$stored = GP::$project->get( $project->id );
		$this->assertSame( 'Before', $stored->name );
		$this->assertSame( 'before', $stored->slug );
	}

	/**
	 * A PATCH changes only the sent keys.
	 */
	public function test_patch_item_updates_only_the_sent_keys() {
		$project = $this->factory->project->create( array( 'name' => 'Old', 'description' => 'Old description.' ) );

		$this->act_as_writer_of( array( $project->id ) );

		$data = $this->dispatch( 'PATCH', '/projects/' . $project->id, array( 'description' => 'New description.' ) )->get_data();

		$this->assertSame( 'Old', $data['name'] );
		$this->assertSame( 'New description.', $data['description'] );
	}

	/**
	 * PATCH renames a project like the legacy edit form, and keeps its slug.
	 */
	public function test_patch_item_renames_the_project() {
		$project = $this->factory->project->create( array( 'name' => 'Old', 'slug' => 'old' ) );

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch( 'PATCH', '/projects/' . $project->id, array( 'name' => 'New' ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( 'New', $response->get_data()['name'] );
		$this->assertSame( 'old', $response->get_data()['slug'] );
	}

	/**
	 * An empty name fails the model validation.
	 */
	public function test_patch_item_rejects_an_empty_name() {
		$project = $this->factory->project->create( array( 'name' => 'Old' ) );

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch( 'PATCH', '/projects/' . $project->id, array( 'name' => '' ) );

		$this->assertStatus( 422, $response );
		$this->assertErrorCode( 'glotpress_invalid_project', $response );
	}

	/**
	 * A writer of a top-level project only may PATCH back the GET body, whose
	 * parent_project_id is null, without needing the global write right.
	 */
	public function test_patch_item_top_level_null_parent_needs_only_project_write() {
		$project = $this->factory->project->create( array( 'description' => 'Old' ) );

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch(
			'PATCH',
			'/projects/' . $project->id,
			array(
				'description'       => 'Changed',
				'parent_project_id' => null,
			)
		);

		$this->assertStatus( 200, $response );
		$this->assertSame( 'Changed', $response->get_data()['description'] );
		$this->assertNull( $response->get_data()['parent_project_id'] );
	}

	/**
	 * Changing the slug recomputes the path.
	 */
	public function test_patch_item_recomputes_the_path_on_slug_change() {
		$project = $this->factory->project->create( array( 'name' => 'Old', 'slug' => 'old' ) );

		$this->act_as_writer_of( array( $project->id ) );

		$data = $this->dispatch( 'PATCH', '/projects/' . $project->id, array( 'slug' => 'renamed' ) )->get_data();

		$this->assertSame( 'renamed', $data['slug'] );
		$this->assertSame( 'renamed', $data['path'] );
	}

	/**
	 * A writer of both projects may move a project under a new parent.
	 */
	public function test_patch_item_moves_a_project_under_a_new_parent() {
		$project = $this->factory->project->create( array( 'slug' => 'mover' ) );
		$parent  = $this->factory->project->create( array( 'slug' => 'new-home' ) );

		$this->act_as_writer_of( array( $project->id, $parent->id ) );

		$data = $this->dispatch( 'PATCH', '/projects/' . $project->id, array( 'parent_project_id' => $parent->id ) )->get_data();

		$this->assertSame( (int) $parent->id, $data['parent_project_id'] );
		$this->assertSame( 'new-home/mover', $data['path'] );
	}

	/**
	 * A project can be detached from its parent with an explicit null.
	 */
	public function test_patch_item_moves_a_project_to_the_top_level() {
		$parent  = $this->factory->project->create( array( 'slug' => 'old-home' ) );
		$project = $this->factory->project->create(
			array(
				'slug'              => 'mover',
				'parent_project_id' => $parent->id,
			)
		);

		$this->act_as_admin();

		$data = $this->dispatch( 'PATCH', '/projects/' . $project->id, array( 'parent_project_id' => null ) )->get_data();

		$this->assertNull( $data['parent_project_id'] );
		$this->assertSame( 'mover', $data['path'] );
		$this->assertNull( GP::$project->get( $project->id )->parent_project_id );
	}

	/**
	 * Sad path: a project cannot be moved under itself.
	 */
	public function test_patch_item_rejects_moving_under_itself() {
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch( 'PATCH', '/projects/' . $project->id, array( 'parent_project_id' => $project->id ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: a project cannot be moved under one of its sub-projects.
	 */
	public function test_patch_item_rejects_moving_under_a_sub_project() {
		$project = $this->factory->project->create();
		$child   = $this->factory->project->create( array( 'parent_project_id' => $project->id ) );

		$this->act_as_writer_of( array( $project->id, $child->id ) );

		$response = $this->dispatch( 'PATCH', '/projects/' . $project->id, array( 'parent_project_id' => $child->id ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: moving needs the write right on the new parent.
	 */
	public function test_patch_item_forbids_moving_without_write_on_the_new_parent() {
		$project = $this->factory->project->create();
		$parent  = $this->factory->project->create();

		// May edit the project, but not create under the other project.
		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch( 'PATCH', '/projects/' . $project->id, array( 'parent_project_id' => $parent->id ) );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: anonymous callers may not edit.
	 */
	public function test_patch_item_requires_authentication() {
		$project = $this->factory->project->create();

		$response = $this->dispatch( 'PATCH', '/projects/' . $project->id, array( 'description' => 'X' ) );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: editing needs the write right.
	 */
	public function test_patch_item_forbids_users_without_the_right() {
		$project = $this->factory->project->create();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'PATCH', '/projects/' . $project->id, array( 'description' => 'X' ) );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown project is a 404.
	 */
	public function test_patch_item_unknown_id_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch( 'PATCH', '/projects/999999', array( 'description' => 'X' ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * Sad path: an unknown new parent is a 404.
	 */
	public function test_patch_item_unknown_parent_returns_not_found() {
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch( 'PATCH', '/projects/' . $project->id, array( 'parent_project_id' => 999999 ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * An empty project deletes without force.
	 */
	public function test_delete_item_deletes_an_empty_project() {
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch( 'DELETE', '/projects/' . $project->id );

		$this->assertStatus( 204, $response );
		$this->assertNull( $response->get_data() );
		$this->assertFalse( GP::$project->get( $project->id ) );
	}

	/**
	 * An empty translation set still requires force, and force removes it.
	 */
	public function test_delete_item_with_empty_translation_set_requires_force() {
		$project = $this->factory->project->create();
		$set = $this->factory->translation_set->create( array( 'project_id' => $project->id ) );
		$this->act_as_admin();
		$response = $this->dispatch( 'DELETE', '/projects/' . $project->id );
		$this->assertStatus( 409, $response );
		$this->assertErrorCode( 'glotpress_project_has_children', $response );
		$this->assertSame( 1, $response->get_data()['data']['counts']['translation_sets'] );
		$this->assertInstanceOf( 'GP_Translation_Set', GP::$translation_set->get( $set->id ) );
		$response = $this->dispatch( 'DELETE', '/projects/' . $project->id, array( 'force' => true ) );
		$this->assertStatus( 204, $response );
		$this->assertFalse( GP::$translation_set->get( $set->id ) );
	}

	/**
	 * With force, the deletion takes the sub-project, originals and translations with it.
	 */
	public function test_delete_item_with_force_cascades() {
		$project = $this->factory->project->create();
		$child   = $this->factory->project->create( array( 'parent_project_id' => $project->id ) );
		$set     = $this->factory->translation_set->create( array( 'project_id' => $project->id ) );
		$original = $this->factory->original->create( array( 'project_id' => $project->id, 'status' => '+active' ) );
		$this->factory->translation->create(
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translation_0'      => 'Hallo',
			)
		);

		$this->act_as_admin();

		$response = $this->dispatch( 'DELETE', '/projects/' . $project->id, array( 'force' => true ) );

		$this->assertStatus( 204, $response );
		$this->assertFalse( GP::$project->get( $project->id ) );
		$this->assertFalse( GP::$project->get( $child->id ) );
		$this->assertSame( array(), GP::$translation_set->by_project_id( $project->id ) );
		$this->assertSame( array(), GP::$original->by_project_id( $project->id ) );
	}

	/**
	 * Sad path: without force, a project with anything under it is refused and kept.
	 */
	public function test_delete_item_without_force_reports_the_cascade() {
		$project = $this->factory->project->create();
		$this->factory->project->create( array( 'parent_project_id' => $project->id ) );
		$set     = $this->factory->translation_set->create( array( 'project_id' => $project->id ) );
		$original = $this->factory->original->create( array( 'project_id' => $project->id, 'status' => '+active' ) );
		$this->factory->translation->create(
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translation_0'      => 'Hallo',
			)
		);

		$this->act_as_admin();

		$response = $this->dispatch( 'DELETE', '/projects/' . $project->id );

		$this->assertStatus( 409, $response );
		$this->assertErrorCode( 'glotpress_project_has_children', $response );

		$this->assertSame(
			array(
				'sub_projects' => 1,
				'originals'    => 1,
				'translation_sets' => 1,
				'translations' => 1,
			),
			$response->get_data()['data']['counts']
		);

		// Nothing was deleted.
		$this->assertInstanceOf( 'GP_Project', GP::$project->get( $project->id ) );
	}

	/**
	 * Sad path: anonymous callers may not delete.
	 */
	public function test_delete_item_requires_authentication() {
		$project = $this->factory->project->create();

		$response = $this->dispatch( 'DELETE', '/projects/' . $project->id );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: the write right does not include deleting.
	 */
	public function test_delete_item_forbids_users_without_the_right() {
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch( 'DELETE', '/projects/' . $project->id );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown project is a 404.
	 */
	public function test_delete_item_unknown_id_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch( 'DELETE', '/projects/999999' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * OPTIONS documents the write arguments.
	 */
	public function test_write_options_document_the_arguments() {
		$data = $this->dispatch( 'OPTIONS', '/projects' )->get_data();

		$methods = array();
		foreach ( $data['endpoints'] as $endpoint ) {
			foreach ( $endpoint['methods'] as $method ) {
				$methods[ $method ] = $endpoint;
			}
		}

		$this->assertArrayHasKey( 'POST', $methods );
		$this->assertArrayHasKey( 'name', $methods['POST']['args'] );
		$this->assertArrayHasKey( 'parent_project_id', $methods['POST']['args'] );

		$data = $this->dispatch( 'OPTIONS', '/projects/1' )->get_data();

		$methods = array();
		foreach ( $data['endpoints'] as $endpoint ) {
			foreach ( $endpoint['methods'] as $method ) {
				$methods[ $method ] = $endpoint;
			}
		}

		$this->assertArrayHasKey( 'PATCH', $methods );
		$this->assertArrayHasKey( 'name', $methods['PATCH']['args'] );
		$this->assertFalse( $methods['PATCH']['args']['name']['required'] );

		$this->assertArrayHasKey( 'DELETE', $methods );
		$this->assertArrayHasKey( 'force', $methods['DELETE']['args'] );
	}

	/**
	 * A branch copies the source's contents and hierarchy.
	 */
	public function test_branch_item_copies_the_source_contents() {
		$source = $this->factory->project->create(
			array(
				'name'        => 'Source',
				'slug'        => 'source',
				'description' => 'The source.',
				'active'      => 1,
			)
		);
		$set     = $this->factory->translation_set->create( array( 'project_id' => $source->id, 'locale' => 'de' ) );
		$original = $this->factory->original->create(
			array(
				'project_id' => $source->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);
		$this->factory->translation->create(
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translation_0'      => 'Hallo Welt',
			)
		);
		$this->factory->project->create(
			array(
				'name'             => 'Sub',
				'slug'             => 'sub',
				'parent_project_id' => $source->id,
			)
		);

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/projects/' . $source->id . '/branch',
			array( 'name' => 'Branch' )
		);

		$this->assertStatus( 201, $response );

		$data = $response->get_data();

		$this->assertStringEndsWith( '/projects/' . $data['id'], $response->get_headers()['Location'] );

		$this->assertSame( 'Branch', $data['name'] );
		$this->assertSame( 'branch', $data['path'] );
		$this->assertSame( 'The source.', $data['description'] );
		$this->assertTrue( $data['active'] );

		// The originals, sets and translations were copied.
		$branch_originals = GP::$original->by_project_id( $data['id'] );

		$this->assertCount( 1, $branch_originals );
		$this->assertSame( 'Hello world', $branch_originals[0]->singular );

		$branch_set = GP::$translation_set->by_project_id_slug_and_locale( $data['id'], 'default', 'de' );

		$this->assertNotFalse( $branch_set );

		$branch_translations = GP::$translation->find_many( array( 'translation_set_id' => $branch_set->id ) );

		$this->assertCount( 1, $branch_translations );
		$this->assertSame( 'Hallo Welt', $branch_translations[0]->translation_0 );

		// The sub-project was copied and keeps the hierarchy.
		$this->assertInstanceOf( 'GP_Project', GP::$project->by_path( 'branch/sub' ) );
	}

	/**
	 * The branch inherits the source's description, source URL and active state.
	 */
	public function test_branch_item_defaults_to_the_source_values() {
		$source = $this->factory->project->create(
			array(
				'name'               => 'Source',
				'slug'               => 'source',
				'description'        => 'Inherited.',
				'source_url_template' => 'https://example.com/%s',
				'active'             => 1,
			)
		);

		$this->act_as_admin();

		$data = $this->dispatch(
			'POST',
			'/projects/' . $source->id . '/branch',
			array( 'name' => 'Branch' )
		)->get_data();

		$this->assertSame( 'Inherited.', $data['description'] );
		$this->assertSame( 'https://example.com/%s', $data['source_url_template'] );
		$this->assertTrue( $data['active'] );
	}

	/**
	 * Sad path: anonymous callers may not branch.
	 */
	public function test_branch_item_requires_authentication() {
		$source = $this->factory->project->create();

		$response = $this->dispatch( 'POST', '/projects/' . $source->id . '/branch', array( 'name' => 'Branch' ) );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: writing to the target parent does not grant branching from the source.
	 */
	public function test_branch_item_forbids_a_writer_of_the_target_parent_only() {
		$source = $this->factory->project->create();
		$parent = $this->factory->project->create();

		$this->act_as_writer_of( array( $parent->id ) );

		$response = $this->dispatch(
			'POST',
			'/projects/' . $source->id . '/branch',
			array(
				'name'             => 'Branch',
				'parent_project_id' => $parent->id,
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: writing to the source does not grant creating under another parent.
	 */
	public function test_branch_item_forbids_a_writer_of_the_source_only() {
		$source = $this->factory->project->create();
		$parent = $this->factory->project->create();

		$this->act_as_writer_of( array( $source->id ) );

		$response = $this->dispatch(
			'POST',
			'/projects/' . $source->id . '/branch',
			array(
				'name'             => 'Branch',
				'parent_project_id' => $parent->id,
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown source is a 404.
	 */
	public function test_branch_item_unknown_source_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch( 'POST', '/projects/999999/branch', array( 'name' => 'Branch' ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * Sad path: an unknown parent is a 404.
	 */
	public function test_branch_item_unknown_parent_returns_not_found() {
		$source = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/projects/' . $source->id . '/branch',
			array(
				'name'             => 'Branch',
				'parent_project_id' => 999999,
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * Sad path: the name is required.
	 */
	public function test_branch_item_rejects_missing_name() {
		$source = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch( 'POST', '/projects/' . $source->id . '/branch' );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_missing_callback_param', $response );
	}

	/**
	 * OPTIONS documents the branch arguments.
	 */
	public function test_branch_options_document_the_arguments() {
		$data = $this->dispatch( 'OPTIONS', '/projects/1/branch' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );

		foreach ( array( 'id', 'name', 'slug', 'description', 'source_url_template', 'parent_project_id' ) as $arg ) {
			$this->assertArrayHasKey( $arg, $data['endpoints'][0]['args'] );
		}
	}

	/**
	 * Builds PO text for the originals import tests.
	 *
	 * @param array $entries Entries as arrays with `msgid` and optional `comments` and
	 *                       `references`.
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
			$content .= "msgstr \"\"\n\n";
		}

		return $content;
	}

	/**
	 * A writer imports new originals into a project.
	 */
	public function test_import_originals_adds_new_strings() {
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch(
			'POST',
			'/projects/' . $project->id . '/import-originals',
			array(
				'format'  => 'po',
				'content' => $this->po(
					array(
						array( 'msgid' => 'Hello world' ),
						array( 'msgid' => 'Goodbye world' ),
					)
				),
			)
		);

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( (int) $project->id, $data['project_id'] );
		$this->assertSame( 'po', $data['format'] );
		$this->assertSame( 2, $data['added'] );
		$this->assertSame( 0, $data['updated'] );
		$this->assertSame( 0, $data['fuzzied'] );
		$this->assertSame( 0, $data['obsoleted'] );
		$this->assertSame( 0, $data['errors'] );

		$originals = GP::$original->by_project_id( $project->id );

		$this->assertCount( 2, $originals );
	}

	/**
	 * A re-import updates changed strings and obsoletes removed ones.
	 */
	public function test_import_originals_updates_and_obsoletes() {
		$project = $this->factory->project->create();
		$this->act_as_writer_of( array( $project->id ) );

		// First import: two strings, one with references.
		$this->dispatch(
			'POST',
			'/projects/' . $project->id . '/import-originals',
			array(
				'format'  => 'po',
				'content' => $this->po(
					array(
						array( 'msgid' => 'Hello world' ),
						array( 'msgid' => 'Goodbye world' ),
					)
				),
			)
		);

		// Second import: the same two strings, but the first gained references — the
		// importer updates it and leaves the second alone.
		$data = $this->dispatch(
			'POST',
			'/projects/' . $project->id . '/import-originals',
			array(
				'format'  => 'po',
				'content' => $this->po(
					array(
						array( 'msgid' => 'Hello world', 'references' => 'src/hello.php:12' ),
						array( 'msgid' => 'Goodbye world' ),
					)
				),
			)
		)->get_data();

		$this->assertSame( 0, $data['added'] );
		$this->assertSame( 1, $data['updated'] );
		$this->assertSame( 0, $data['obsoleted'] );

		$hello = GP::$original->find_one(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
			)
		);

		$this->assertSame( 'src/hello.php:12', $hello->references );

		// Third import: only the first string — the second becomes obsolete.
		$data = $this->dispatch(
			'POST',
			'/projects/' . $project->id . '/import-originals',
			array(
				'format'  => 'po',
				'content' => $this->po( array( array( 'msgid' => 'Hello world', 'references' => 'src/hello.php:12' ) ) ),
			)
		)->get_data();

		$this->assertSame( 1, $data['obsoleted'] );

		$goodbye = GP::$original->find_one(
			array(
				'project_id' => $project->id,
				'singular'   => 'Goodbye world',
			)
		);

		$this->assertSame( '-obsolete', $goodbye->status );
	}

	/**
	 * The file import runs the same parser as the JSON import.
	 */
	public function test_import_originals_from_file_uses_the_same_parser() {
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$content = $this->po( array( array( 'msgid' => 'Hello world' ) ) );
		$file    = tempnam( get_temp_dir(), 'gp-test-originals' );
		file_put_contents( $file, $content );

		// The REST server reads the upload into the request's file parameters, which
		// rest_do_request() does not populate from $_FILES.
		$request = new WP_REST_Request( 'POST', '/' . GP_REST_NAMESPACE . '/projects/' . $project->id . '/import-originals-file' );
		$request->set_file_params(
			array(
				'file' => array(
					'name'     => 'originals.po',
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
		$this->assertSame( 1, $response->get_data()['added'] );
	}

	/**
	 * Sad path: unparseable content is a 422.
	 */
	public function test_import_originals_rejects_unparseable_content() {
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/projects/' . $project->id . '/import-originals',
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
	public function test_import_originals_requires_authentication() {
		$project = $this->factory->project->create();

		$response = $this->dispatch(
			'POST',
			'/projects/' . $project->id . '/import-originals',
			array(
				'format'  => 'po',
				'content' => 'msgid ""',
			)
		);

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: importing needs the write right.
	 */
	public function test_import_originals_forbids_users_without_the_right() {
		$project = $this->factory->project->create();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/projects/' . $project->id . '/import-originals',
			array(
				'format'  => 'po',
				'content' => 'msgid ""',
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown project is a 404.
	 */
	public function test_import_originals_unknown_project_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/projects/999999/import-originals',
			array(
				'format'  => 'po',
				'content' => 'msgid ""',
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * Sad path: the JSON endpoint rejects an unknown format.
	 */
	public function test_import_originals_rejects_an_unknown_format() {
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/projects/' . $project->id . '/import-originals',
			array(
				'format'  => 'banana',
				'content' => 'msgid ""',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: the file endpoint requires an uploaded file.
	 */
	public function test_import_originals_from_file_requires_a_file() {
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch( 'POST', '/projects/' . $project->id . '/import-originals-file' );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: anonymous callers may not upload originals.
	 */
	public function test_import_originals_from_file_requires_authentication() {
		$project = $this->factory->project->create();

		$response = $this->dispatch( 'POST', '/projects/' . $project->id . '/import-originals-file' );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: uploading originals needs the write right.
	 */
	public function test_import_originals_from_file_forbids_users_without_the_right() {
		$project = $this->factory->project->create();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'POST', '/projects/' . $project->id . '/import-originals-file' );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an upload that failed or is unreadable is a 400.
	 */
	public function test_import_originals_from_file_rejects_an_invalid_upload() {
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$request = new WP_REST_Request( 'POST', '/' . GP_REST_NAMESPACE . '/projects/' . $project->id . '/import-originals-file' );
		$request->set_file_params(
			array(
				'file' => array(
					'name'     => 'originals.po',
					'tmp_name' => '/nonexistent/upload',
					'error'    => UPLOAD_ERR_PARTIAL,
					'size'     => 0,
				),
			)
		);

		$response = rest_do_request( $request );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * OPTIONS documents the import arguments.
	 */
	public function test_import_originals_options_document_the_arguments() {
		$data = $this->dispatch( 'OPTIONS', '/projects/1/import-originals' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertSame( 'glotpress_project_originals_import_report', $data['schema']['title'] );

		foreach ( array( 'id', 'format', 'content' ) as $arg ) {
			$this->assertArrayHasKey( $arg, $data['endpoints'][0]['args'] );
		}
	}
}
