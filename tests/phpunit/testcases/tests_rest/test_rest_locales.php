<?php
/**
 * Tests for the REST API locales endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Locales_Controller
 */
class GP_Test_REST_Locales_Controller extends GP_UnitTestCase_REST {

	/**
	 * Returns the English names of the locales in a collection response.
	 *
	 * @param WP_REST_Response $response The response.
	 * @return string[] English names.
	 */
	private function names( $response ) {
		return wp_list_pluck( $response->get_data(), 'english_name' );
	}

	/**
	 * The collection lists every known locale.
	 */
	public function test_get_items_returns_all_locales() {
		$response = $this->dispatch( 'GET', '/locales', array( 'per_page' => GP_REST_Controller::MAX_PER_PAGE ) );
		$headers  = $response->get_headers();

		// Guard against a trivially passing test: the registry must be populated.
		$this->assertGreaterThan( 100, count( GP_Locales::locales() ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( count( GP_Locales::locales() ), (int) $headers['X-WP-Total'] );
		$this->assertNotEmpty( $response->get_data() );
		$this->assertIsArray( $response->get_data()[0] );
	}

	/**
	 * The default collection is paginated at ten items.
	 */
	public function test_get_items_defaults_to_ten_per_page() {
		$response = $this->dispatch( 'GET', '/locales' );

		$this->assertCount( GP_REST_Controller::DEFAULT_PER_PAGE, $response->get_data() );
	}

	/**
	 * Locales are ordered by English name.
	 */
	public function test_get_items_are_sorted_by_english_name() {
		$response = $this->dispatch( 'GET', '/locales', array( 'per_page' => GP_REST_Controller::MAX_PER_PAGE ) );
		$names    = $this->names( $response );

		$sorted = $names;
		sort( $sorted, SORT_STRING );

		$this->assertSame( $sorted, $names );
	}

	/**
	 * Pagination returns a different slice on the second page.
	 */
	public function test_get_items_paginate() {
		$first  = $this->dispatch( 'GET', '/locales', array( 'per_page' => 5, 'page' => 1 ) );
		$second = $this->dispatch( 'GET', '/locales', array( 'per_page' => 5, 'page' => 2 ) );

		$this->assertCount( 5, $first->get_data() );
		$this->assertCount( 5, $second->get_data() );
		$this->assertNotSame( $this->names( $first ), $this->names( $second ) );
	}

	/**
	 * The collection paginates through the RFC 5988 Link header, and the links keep the
	 * filters of the request.
	 */
	public function test_get_items_sends_the_link_header() {
		$response = $this->dispatch( 'GET', '/locales', array( 'per_page' => 5, 'in_use' => false ) );
		$headers  = $response->get_headers();

		$link = $headers['Link'];

		$this->assertStringContainsString( '/glotpress/v1/locales?', $link );
		$this->assertStringContainsString( 'page=2', $link );
		$this->assertStringContainsString( 'in_use', $link ); // The preserved filter.
		$this->assertStringContainsString( 'rel="next"', $link );
		$this->assertStringContainsString( 'rel="last"', $link );

		$last  = $this->dispatch( 'GET', '/locales', array( 'per_page' => 5, 'in_use' => false, 'page' => (int) $headers['X-WP-TotalPages'] ) );
		$link  = $last->get_headers()['Link'];

		$this->assertStringContainsString( 'rel="first"', $link );
		$this->assertStringContainsString( 'rel="prev"', $link );
		$this->assertStringNotContainsString( 'rel="next"', $link );
	}

	/**
	 * in_use limits the collection to locales that have a translation set.
	 */
	public function test_get_items_in_use_only_returns_locales_with_sets() {
		$this->factory->translation_set->create( array( 'locale' => 'de' ) );

		$response = $this->dispatch( 'GET', '/locales', array( 'in_use' => true ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( 'de' ), wp_list_pluck( $response->get_data(), 'slug' ) );
	}

	/**
	 * in_use=false is the default and returns every locale.
	 */
	public function test_get_items_in_use_defaults_to_false() {
		$response = $this->dispatch( 'GET', '/locales' );
		$headers  = $response->get_headers();

		$this->assertSame( count( GP_Locales::locales() ), (int) $headers['X-WP-Total'] );
	}

	/**
	 * Sad path: an invalid boolean is rejected.
	 */
	public function test_get_items_rejects_invalid_in_use() {
		$response = $this->dispatch( 'GET', '/locales', array( 'in_use' => 'maybe' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: page and offset together are rejected.
	 */
	public function test_get_items_rejects_page_and_offset_together() {
		$response = $this->dispatch(
			'GET',
			'/locales',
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
		$response = $this->dispatch( 'GET', '/locales', array( 'per_page' => GP_REST_Controller::MAX_PER_PAGE + 1 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * A single locale is returned by slug.
	 */
	public function test_get_item_returns_the_locale() {
		$response = $this->dispatch( 'GET', '/locales/de' );

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( 'de', $data['slug'] );
		$this->assertSame( 'German', $data['english_name'] );
		$this->assertSame( 'Deutsch', $data['native_name'] );
	}

	/**
	 * The item carries the documented fields with the documented types.
	 */
	public function test_get_item_returns_documented_fields() {
		$data = $this->dispatch( 'GET', '/locales/de' )->get_data();

		$string_fields = array(
			'slug',
			'english_name',
			'native_name',
			'text_direction',
			'plural_expression',
			'alphabet',
			'word_count_type',
		);

		foreach ( $string_fields as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertIsString( $data[ $field ] );
		}

		$this->assertArrayHasKey( 'nplurals', $data );
		$this->assertIsInt( $data['nplurals'] );

		$nullable_fields = array(
			'lang_code_iso_639_1',
			'lang_code_iso_639_2',
			'lang_code_iso_639_3',
			'country_code',
			'wp_locale',
			'google_code',
			'preferred_sans_serif_font_family',
			'facebook_locale',
		);

		foreach ( $nullable_fields as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertTrue( null === $data[ $field ] || is_string( $data[ $field ] ) );
		}
	}

	/**
	 * The item links to itself.
	 */
	public function test_get_item_links_to_self() {
		$response = $this->dispatch( 'GET', '/locales/de' );
		$links    = $response->get_links();

		$this->assertArrayHasKey( 'self', $links );
		$this->assertStringEndsWith( '/glotpress/v1/locales/de', $links['self'][0]['href'] );
	}

	/**
	 * Sad path: an unknown slug is a 404 with a stable code.
	 */
	public function test_get_item_unknown_slug_returns_not_found() {
		$response = $this->dispatch( 'GET', '/locales/zzz' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_locale_not_found', $response );
	}

	/**
	 * Sad path: a route that does not match the pattern is a route error.
	 */
	public function test_get_item_unknown_sub_route_returns_rest_no_route() {
		$response = $this->dispatch( 'GET', '/locales/de/extra' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * Sad path: an unsupported method is a route error.
	 */
	public function test_unsupported_method_returns_rest_no_route() {
		$response = $this->dispatch( 'POST', '/locales' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * OPTIONS documents the collection and the item schema.
	 */
	public function test_options_documents_the_schema() {
		$data = $this->dispatch( 'OPTIONS', '/locales' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertArrayHasKey( 'schema', $data );
		$this->assertArrayHasKey( 'slug', $data['schema']['properties'] );
		$this->assertArrayHasKey( 'nplurals', $data['schema']['properties'] );
	}

	/**
	 * Creates an active project with a translation set.
	 *
	 * @param string $locale       Locale slug.
	 * @param string $set_slug     Set slug.
	 * @param array  $project_args Extra project arguments.
	 * @return array `[ project, set ]`.
	 */
	private function locale_project( $locale = 'de', $set_slug = 'default', $project_args = array() ) {
		$project = $this->factory->project->create(
			$project_args + array(
				'name'   => 'Project',
				'slug'   => 'project',
				'active' => 1,
			)
		);

		$set = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => $locale,
				'slug'       => $set_slug,
			)
		);

		return array( $project, $set );
	}

	/**
	 * The locale projects endpoint lists one row per project with a matching set.
	 */
	public function test_get_locale_projects_lists_projects() {
		list( $project, $set ) = $this->locale_project( 'de' );

		$this->factory->translation->create(
			array(
				'original_id'        => $this->factory->original->create( array( 'project_id' => $project->id, 'status' => '+active' ) )->id,
				'translation_set_id' => $set->id,
				'translation_0'      => 'Hallo',
				'status'             => 'current',
			)
		);

		// A set of another locale, which must not appear.
		$this->locale_project( 'fr' );

		$response = $this->dispatch( 'GET', '/locales/de/projects' );

		$this->assertStatus( 200, $response );
		$this->assertCount( 1, $response->get_data() );

		$row = $response->get_data()[0];

		$this->assertSame( $project->id, $row['project']['id'] );
		$this->assertSame( 'Project', $row['project']['name'] );
		$this->assertSame( 'project', $row['project']['path'] );
		$this->assertNull( $row['project']['parent_project_id'] );
		$this->assertTrue( $row['project']['active'] );

		$this->assertSame( $set->id, $row['set']['id'] );
		$this->assertSame( 'default', $row['set']['slug'] );
		$this->assertSame( 'de', $row['set']['locale'] );
	}

	/**
	 * Each row reports the counts of its own set.
	 */
	public function test_get_locale_projects_reports_counts() {
		list( $project, $set ) = $this->locale_project( 'de' );

		$originals = array();
		foreach ( array( 'One', 'Two', 'Three' ) as $singular ) {
			$originals[] = $this->factory->original->create(
				array(
					'project_id' => $project->id,
					'singular'   => $singular,
					'status'     => '+active',
				)
			);
		}

		$statuses = array( 'current', 'waiting', 'fuzzy' );
		foreach ( $statuses as $index => $status ) {
			$this->factory->translation->create(
				array(
					'original_id'        => $originals[ $index ]->id,
					'translation_set_id' => $set->id,
					'translation_0'      => 'Translation ' . $index,
					'status'             => $status,
				)
			);
		}

		$row = $this->dispatch( 'GET', '/locales/de/projects' )->get_data()[0];

		$this->assertSame( 1, $row['current_count'] );
		$this->assertSame( 1, $row['waiting_count'] );
		$this->assertSame( 1, $row['fuzzy_count'] );
		$this->assertSame( 3, $row['all_count'] );
	}

	/**
	 * Hidden originals are not counted for anonymous callers.
	 */
	public function test_get_locale_projects_excludes_hidden_originals_from_counts() {
		list( $project, $set ) = $this->locale_project( 'de' );

		$visible = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Visible',
				'status'     => '+active',
			)
		);
		$this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hidden',
				'status'     => '+active',
				'priority'   => -2,
			)
		);

		$this->factory->translation->create(
			array(
				'original_id'        => $visible->id,
				'translation_set_id' => $set->id,
				'translation_0'      => 'Sichtbar',
				'status'             => 'current',
			)
		);

		$row = $this->dispatch( 'GET', '/locales/de/projects' )->get_data()[0];

		$this->assertSame( 1, $row['all_count'] );
		$this->assertSame( 1, $row['current_count'] );
	}

	/**
	 * Rows are ordered by project path, so a parent precedes its children.
	 */
	public function test_get_locale_projects_orders_by_project_path() {
		list( $parent, ) = $this->locale_project( 'de', 'default', array( 'name' => 'Root', 'slug' => 'root' ) );
		$this->locale_project( 'de', 'default', array( 'name' => 'Branch', 'slug' => 'branch', 'parent_project_id' => $parent->id ) );

		$rows = $this->dispatch( 'GET', '/locales/de/projects' )->get_data();

		$this->assertSame(
			array( 'root', 'root/branch' ),
			wp_list_pluck( wp_list_pluck( $rows, 'project' ), 'path' )
		);
	}

	/**
	 * Inactive projects are not listed.
	 */
	public function test_get_locale_projects_omits_inactive_projects() {
		$this->locale_project( 'de' );
		$this->locale_project( 'de', 'default', array( 'name' => 'Inactive', 'slug' => 'inactive', 'active' => 0 ) );

		$response = $this->dispatch( 'GET', '/locales/de/projects' );

		$this->assertCount( 1, $response->get_data() );
		$this->assertSame( 'project', $response->get_data()[0]['project']['path'] );
	}

	/**
	 * The set filter narrows to the projects that have a set with that slug.
	 */
	public function test_get_locale_projects_filters_by_set_slug() {
		$this->locale_project( 'de', 'default', array( 'name' => 'Default project', 'slug' => 'default-project' ) );
		list( $formal, ) = $this->locale_project( 'de', 'formal', array( 'name' => 'Formal project', 'slug' => 'formal-project' ) );

		$rows = $this->dispatch( 'GET', '/locales/de/projects', array( 'set' => 'formal' ) )->get_data();

		$this->assertCount( 1, $rows );
		$this->assertSame( $formal->id, $rows[0]['project']['id'] );
		$this->assertSame( 'formal', $rows[0]['set']['slug'] );
	}

	/**
	 * Pagination headers reflect the filtered total.
	 */
	public function test_get_locale_projects_sends_pagination_headers() {
		for ( $i = 0; $i < 3; $i++ ) {
			$this->locale_project( 'de', 'default', array( 'name' => 'Project ' . $i, 'slug' => 'project-' . $i ) );
		}

		$response = $this->dispatch( 'GET', '/locales/de/projects', array( 'per_page' => 2 ) );
		$headers  = $response->get_headers();

		$this->assertSame( 3, (int) $headers['X-WP-Total'] );
		$this->assertSame( 2, (int) $headers['X-WP-TotalPages'] );
		$this->assertCount( 2, $response->get_data() );
	}

	/**
	 * Pagination links keep the nested locale projects path.
	 */
	public function test_get_locale_projects_pagination_links_keep_the_nested_path() {
		for ( $i = 0; $i < 3; $i++ ) {
			$this->locale_project( 'de', 'default', array( 'name' => 'Project ' . $i, 'slug' => 'project-' . $i ) );
		}

		$request = new WP_REST_Request( 'GET', '/' . GP_REST_NAMESPACE . '/locales/de/projects' );
		$request->set_query_params( array( 'per_page' => 2 ) );

		$response = rest_do_request( $request );

		$this->assertStatus( 200, $response );

		$headers = $response->get_headers();

		$this->assertArrayHasKey( 'Link', $headers );
		$this->assertStringContainsString( '/locales/de/projects', $headers['Link'] );
		$this->assertStringContainsString( 'page=2', $headers['Link'] );
	}

	/**
	 * Rows link to the locale, the project and the translation set.
	 */
	public function test_get_locale_projects_links() {
		list( $project, $set ) = $this->locale_project( 'de' );

		$links = $this->dispatch( 'GET', '/locales/de/projects' )->get_data()[0]['_links'];

		$this->assertStringEndsWith( '/locales/de', $links['up'][0]['href'] );
		$this->assertStringEndsWith( '/projects/' . $project->id, $links['project'][0]['href'] );
		$this->assertStringEndsWith( '/translation-sets/' . $set->id, $links['translation-set'][0]['href'] );
	}

	/**
	 * Sad path: an unknown locale is a 404.
	 */
	public function test_get_locale_projects_unknown_locale_returns_not_found() {
		$response = $this->dispatch( 'GET', '/locales/zzz/projects' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_locale_not_found', $response );
	}

	/**
	 * Sad path: a set slug the locale does not have is a 404.
	 */
	public function test_get_locale_projects_unknown_set_slug_returns_not_found() {
		$this->locale_project( 'de' );

		$response = $this->dispatch( 'GET', '/locales/de/projects', array( 'set' => 'formal' ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * Sad path: page and offset together are rejected.
	 */
	public function test_get_locale_projects_rejects_page_and_offset_together() {
		$this->locale_project( 'de' );

		$response = $this->dispatch(
			'GET',
			'/locales/de/projects',
			array(
				'page'   => 1,
				'offset' => 1,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_pagination', $response );
	}

	/**
	 * OPTIONS documents the locale projects schema and its arguments.
	 */
	public function test_get_locale_projects_options_documents_the_schema() {
		$data = $this->dispatch( 'OPTIONS', '/locales/de/projects' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );

		foreach ( array( 'project', 'set', 'waiting_count', 'current_count', 'fuzzy_count', 'all_count' ) as $property ) {
			$this->assertArrayHasKey( $property, $data['schema']['properties'] );
		}

		$this->assertArrayHasKey( 'slug', $data['endpoints'][0]['args'] );
		$this->assertArrayHasKey( 'set', $data['endpoints'][0]['args'] );
	}
}
