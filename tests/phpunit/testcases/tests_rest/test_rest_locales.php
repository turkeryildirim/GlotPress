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

	/**
	 * Creates a family for the progress tests: one plugin under a parent, with two
	 * sub-projects that each hold a set of the locale.
	 *
	 * @param string $name   Plugin name; used for the slug and path.
	 * @param int    $parent Parent project ID.
	 * @return array `[ plugin, dev_set, stable_set ]`.
	 */
	private function progress_plugin( $name, $parent = 0 ) {
		$plugin = $this->factory->project->create(
			array(
				'name'               => $name,
				'slug'               => $name,
				'parent_project_id'  => $parent,
				'active'             => 1,
			)
		);

		$sets = array();
		foreach ( array( 'dev', 'stable' ) as $sub ) {
			$sub_project = $this->factory->project->create(
				array(
					'name'              => $sub,
					'slug'              => $sub,
					'parent_project_id' => $plugin->id,
					'active'            => 1,
				)
			);

			$sets[ $sub ] = $this->factory->translation_set->create(
				array(
					'project_id' => $sub_project->id,
					'locale'     => 'de',
					'slug'       => 'default',
				)
			);
		}

		return array( $plugin, $sets['dev'], $sets['stable'] );
	}

	/**
	 * Creates an original with a translation in the given set and status.
	 *
	 * @param GP_Translation_Set $set    The set.
	 * @param string             $status Translation status.
	 * @param array              $args   Extra arguments.
	 * @return GP_Translation The translation.
	 */
	private function progress_translation( $set, $status, $args = array() ) {
		$original = $this->factory->original->create(
			array(
				'project_id' => $set->project_id,
				'status'     => '+active',
			) + ( isset( $args['original'] ) ? $args['original'] : array() )
		);

		return $this->factory->translation->create(
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translation_0'      => 'Uebersetzung',
				'status'             => $status,
			) + ( isset( $args['translation'] ) ? $args['translation'] : array() )
		);
	}

	/**
	 * The progress rows roll a plugin's sub-project sets into one row.
	 */
	public function test_get_locale_projects_progress_rolls_up_counts() {
		list( , $dev, $stable ) = $this->progress_plugin( 'alpha' );

		$this->progress_translation( $dev, 'current' );
		$this->progress_translation( $dev, 'waiting' );
		$this->progress_translation( $stable, 'current' );
		$this->progress_translation( $stable, 'fuzzy' );

		// An original without any translation, which is part of the rollup.
		$this->factory->original->create( array( 'project_id' => $stable->project_id, 'status' => '+active' ) );

		$response = $this->dispatch( 'GET', '/locales/de/projects/progress' );

		$this->assertStatus( 200, $response );
		$this->assertCount( 1, $response->get_data() );

		$row = $response->get_data()[0];

		$this->assertSame( 'alpha', $row['project']['slug'] );
		$this->assertSame( 'de', $row['locale'] );
		$this->assertSame( 'default', $row['set'] );

		$this->assertSame( 2, $row['current_count'] );
		$this->assertSame( 1, $row['waiting_count'] );
		$this->assertSame( 1, $row['fuzzy_count'] );
		$this->assertSame( 1, $row['untranslated_count'] );
		$this->assertSame( 5, $row['all_count'] );
		$this->assertSame( 40, $row['percent_translated'] ); // floor( 2 / 5 * 100 ).
	}

	/**
	 * A row answers the same fields for every column, and links to its project.
	 */
	public function test_get_locale_projects_progress_row_shape_and_links() {
		list( $plugin, , ) = $this->progress_plugin( 'alpha' );

		$response = $this->dispatch( 'GET', '/locales/de/projects/progress' );

		$row   = $response->get_data()[0];
		$links = $row['_links'];

		$this->assertSame( $plugin->id, $row['project']['id'] );
		$this->assertSame( 'alpha', $row['project']['path'] );

		foreach ( array( 'current_count', 'untranslated_count', 'waiting_count', 'fuzzy_count', 'warnings_count', 'changesrequested_count', 'all_count', 'percent_translated' ) as $field ) {
			$this->assertArrayHasKey( $field, $row );
		}

		$this->assertStringEndsWith( '/locales/de', $links['up'][0]['href'] );
		$this->assertStringEndsWith( '/projects/' . $plugin->id, $links['project'][0]['href'] );
	}

	/**
	 * order_by ranks the rows by the rolled-up count, either direction.
	 */
	public function test_get_locale_projects_progress_orders_by_waiting() {
		list( , $busy_dev ) = $this->progress_plugin( 'alpha' );
		list( , $calm_dev ) = $this->progress_plugin( 'beta' );

		$this->progress_translation( $busy_dev, 'waiting' );
		$this->progress_translation( $busy_dev, 'waiting' );
		$this->progress_translation( $calm_dev, 'waiting' );

		$most = $this->dispatch( 'GET', '/locales/de/projects/progress', array( 'order_by' => 'waiting' ) );

		$this->assertSame( array( 'alpha', 'beta' ), wp_list_pluck( wp_list_pluck( $most->get_data(), 'project' ), 'path' ) );

		$least = $this->dispatch( 'GET', '/locales/de/projects/progress', array( 'order_by' => 'waiting', 'order' => 'asc' ) );

		$this->assertSame( array( 'beta', 'alpha' ), wp_list_pluck( wp_list_pluck( $least->get_data(), 'project' ), 'path' ) );
	}

	/**
	 * The default ordering is the percent, most complete first.
	 */
	public function test_get_locale_projects_progress_orders_by_percent_by_default() {
		list( , $half_dev ) = $this->progress_plugin( 'alpha' );
		list( , $full_dev ) = $this->progress_plugin( 'beta' );

		$this->progress_translation( $half_dev, 'current' );
		$this->factory->original->create( array( 'project_id' => $half_dev->project_id, 'status' => '+active' ) );

		$this->progress_translation( $full_dev, 'current' );

		$response = $this->dispatch( 'GET', '/locales/de/projects/progress' );

		$this->assertSame( array( 'beta', 'alpha' ), wp_list_pluck( wp_list_pluck( $response->get_data(), 'project' ), 'path' ) );
		$this->assertSame( array( 100, 50 ), wp_list_pluck( $response->get_data(), 'percent_translated' ) );
	}

	/**
	 * The percent band is inclusive and reflected in the totals.
	 */
	public function test_get_locale_projects_progress_percent_band() {
		list( , $full_dev ) = $this->progress_plugin( 'alpha' );
		list( , $half_dev ) = $this->progress_plugin( 'beta' );

		$this->progress_translation( $full_dev, 'current' );
		$this->progress_translation( $half_dev, 'current' );
		$this->factory->original->create( array( 'project_id' => $half_dev->project_id, 'status' => '+active' ) );

		// The half project only.
		$between = $this->dispatch( 'GET', '/locales/de/projects/progress', array( 'percent_min' => 50, 'percent_max' => 99 ) );

		$this->assertCount( 1, $between->get_data() );
		$this->assertSame( 'beta', $between->get_data()[0]['project']['path'] );
		$this->assertSame( 1, (int) $between->get_headers()['X-WP-Total'] );

		// The band bounds are inclusive.
		$at_bounds = $this->dispatch( 'GET', '/locales/de/projects/progress', array( 'percent_min' => 50, 'percent_max' => 100 ) );

		$this->assertSame( 2, (int) $at_bounds->get_headers()['X-WP-Total'] );
	}

	/**
	 * project_id scopes the collection to the active children of one project.
	 */
	public function test_get_locale_projects_progress_scopes_to_a_parent_project() {
		$family = $this->factory->project->create( array( 'name' => 'Family', 'slug' => 'family', 'active' => 1 ) );

		list( $inside, , ) = $this->progress_plugin( 'inside', $family->id );
		$this->progress_plugin( 'outside' );

		$this->factory->translation_set->create(
			array(
				'project_id' => $family->id,
				'locale'     => 'de',
				'slug'       => 'default',
			)
		);

		$response = $this->dispatch( 'GET', '/locales/de/projects/progress', array( 'project_id' => $family->id ) );

		$this->assertCount( 1, $response->get_data() );

		$row = $response->get_data()[0];

		// The family's own set is not one of its children.
		$this->assertSame( $inside->id, $row['project']['id'] );
		$this->assertSame( 0, $row['all_count'] );
	}

	/**
	 * Sets under inactive sub-projects, and inactive plugins, never reach a row.
	 */
	public function test_get_locale_projects_progress_omits_inactive_projects() {
		$active = $this->factory->project->create( array( 'name' => 'Active', 'slug' => 'active', 'active' => 1 ) );
		$this->factory->translation_set->create( array( 'project_id' => $active->id, 'locale' => 'de' ) );

		$inactive = $this->factory->project->create( array( 'name' => 'Inactive', 'slug' => 'inactive', 'active' => 0 ) );
		$this->factory->translation_set->create( array( 'project_id' => $inactive->id, 'locale' => 'de' ) );

		// An active sub-project under an inactive parent: the locale page's orphan rule.
		$orphan = $this->factory->project->create( array( 'name' => 'Orphan', 'slug' => 'orphan', 'parent_project_id' => $inactive->id, 'active' => 1 ) );
		$this->factory->translation_set->create( array( 'project_id' => $orphan->id, 'locale' => 'de' ) );

		$response = $this->dispatch( 'GET', '/locales/de/projects/progress' );

		$this->assertSame( array( 'active' ), wp_list_pluck( wp_list_pluck( $response->get_data(), 'project' ), 'slug' ) );
	}

	/**
	 * The hidden-original rule applies to the rolled-up counts, like every other count.
	 */
	public function test_get_locale_projects_progress_counts_respect_hidden_originals() {
		list( , $dev ) = $this->progress_plugin( 'alpha' );

		$this->progress_translation( $dev, 'current' );
		$this->progress_translation(
			$dev,
			'current',
			array(
				'original' => array(
					'priority' => -2,
				),
			)
		);

		$public  = $this->dispatch( 'GET', '/locales/de/projects/progress' );
		$writer = $this->factory->user->create();
		GP::$permission->create(
			array(
				'user_id'     => $writer,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => $dev->project_id,
			)
		);
		wp_set_current_user( $writer );

		$private = $this->dispatch( 'GET', '/locales/de/projects/progress' );

		$this->assertSame( 1, $public->get_data()[0]['current_count'] );
		$this->assertSame( 1, $public->get_data()[0]['all_count'] );

		$this->assertSame( 2, $private->get_data()[0]['current_count'] );
		$this->assertSame( 2, $private->get_data()[0]['all_count'] );
	}

	/**
	 * The Link header keeps the nested path, the scope and the band.
	 */
	public function test_get_locale_projects_progress_sends_the_link_header() {
		$family = $this->factory->project->create( array( 'name' => 'Family', 'slug' => 'family', 'active' => 1 ) );

		$this->progress_plugin( 'alpha', $family->id );
		$this->progress_plugin( 'beta', $family->id );

		$response = $this->dispatch(
			'GET',
			'/locales/de/projects/progress',
			array(
				'project_id'  => $family->id,
				'per_page'    => 1,
				'percent_min' => 0,
			)
		);
		$headers  = $response->get_headers();

		$this->assertSame( 2, (int) $headers['X-WP-Total'] );

		$link = $headers['Link'];

		$this->assertStringContainsString( '/locales/de/projects/progress?', $link );
		$this->assertStringContainsString( 'project_id', $link );
		$this->assertStringContainsString( 'percent_min', $link );
		$this->assertStringContainsString( 'page=2', $link );
		$this->assertStringContainsString( 'rel="next"', $link );
		$this->assertStringContainsString( 'rel="last"', $link );
	}

	/**
	 * Builds a multi-level progress fixture: a family holding two plugins (two sub-project sets
	 * each), and an unrelated plugin.
	 *
	 * @return array The projects, by name.
	 */
	private function progress_tree() {
		$family = $this->factory->project->create( array( 'name' => 'Family', 'slug' => 'family', 'active' => 1 ) );

		list( $alpha, $alpha_dev, $alpha_stable ) = $this->progress_plugin( 'alpha', $family->id );
		list( $beta, $beta_dev, $beta_stable )    = $this->progress_plugin( 'beta', $family->id );
		list( $gamma, $gamma_dev, )               = $this->progress_plugin( 'gamma' );

		$this->progress_translation( $alpha_dev, 'current' );
		$this->progress_translation( $alpha_dev, 'waiting' );
		$this->progress_translation( $alpha_stable, 'current' );
		$this->progress_translation( $beta_dev, 'fuzzy' );
		$this->progress_translation( $beta_stable, 'current' );
		$this->progress_translation( $beta_stable, 'current' );
		$this->progress_translation( $beta_stable, 'waiting' );
		$this->progress_translation( $gamma_dev, 'current' );
		$this->factory->original->create( array( 'project_id' => $gamma_dev->project_id, 'status' => '+active' ) );

		return compact( 'family', 'alpha', 'beta', 'gamma' );
	}

	/**
	 * Reduces progress rows to a comparable shape.
	 *
	 * @param array $rows Response data.
	 * @return array The rows.
	 */
	private function progress_snapshot( $rows ) {
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				$row['project']['path'],
				$row['project']['parent_project_id'],
				$row['current_count'],
				$row['waiting_count'],
				$row['fuzzy_count'],
				$row['warnings_count'],
				$row['changesrequested_count'],
				$row['untranslated_count'],
				$row['all_count'],
				$row['percent_translated'],
			);
		}

		return $out;
	}

	/**
	 * The whole output of the progress endpoint over a multi-level tree is pinned: ordering,
	 * rollups, scope and band.
	 */
	public function test_get_locale_projects_progress_multi_level_output_is_stable() {
		$tree = $this->progress_tree();
		$fam  = (int) $tree['family']->id;

		$all = $this->dispatch( 'GET', '/locales/de/projects/progress' );

		$this->assertSame(
			array(
				array( 'family', null, 4, 2, 1, 0, 0, 0, 7, 57 ),
				array( 'gamma', null, 1, 0, 0, 0, 0, 1, 2, 50 ),
			),
			$this->progress_snapshot( $all->get_data() )
		);

		$scoped = $this->dispatch( 'GET', '/locales/de/projects/progress', array( 'project_id' => $fam ) );

		$this->assertSame(
			array(
				array( 'family/alpha', $fam, 2, 1, 0, 0, 0, 0, 3, 66 ),
				array( 'family/beta', $fam, 2, 1, 1, 0, 0, 0, 4, 50 ),
			),
			$this->progress_snapshot( $scoped->get_data() )
		);

		$band = $this->dispatch( 'GET', '/locales/de/projects/progress', array( 'project_id' => $fam, 'percent_max' => 60 ) );

		$this->assertSame( array( 'family/beta' ), wp_list_pluck( wp_list_pluck( $band->get_data(), 'project' ), 'path' ) );
		$this->assertSame( 1, (int) $band->get_headers()['X-WP-Total'] );

		$paged = $this->dispatch( 'GET', '/locales/de/projects/progress', array( 'order_by' => 'translated', 'order' => 'asc', 'per_page' => 1, 'page' => 2 ) );

		$this->assertSame( array( 'family' ), wp_list_pluck( wp_list_pluck( $paged->get_data(), 'project' ), 'path' ) );
		$this->assertSame( 2, (int) $paged->get_headers()['X-WP-Total'] );
	}

	/**
	 * Projects are bulk-loaded: the controller's own project queries do not grow with the
	 * number of sets. (The permission recursion behind the set counts walks the ancestors on
	 * its own and is not counted here.)
	 */
	public function test_get_locale_projects_progress_bulk_loads_projects() {
		$this->progress_tree();

		global $wpdb;

		$count  = 0;
		$filter = static function ( $query ) use ( &$count, $wpdb ) {
			if ( false === strpos( $query, "FROM {$wpdb->gp_projects}" ) || false !== strpos( $query, 'INNER JOIN' ) ) {
				return $query;
			}

			$callers = wp_list_pluck( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ), 'function' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace

			if ( ! in_array( 'gp_recurse_project_permissions', $callers, true ) ) {
				++$count;
			}

			return $query;
		};

		add_filter( 'query', $filter );
		$response = $this->dispatch( 'GET', '/locales/de/projects/progress' );
		remove_filter( 'query', $filter );

		$this->assertStatus( 200, $response );
		// Three levels at most (sub-project, plugin, family), never one query per project.
		$this->assertLessThanOrEqual( 3, $count );
		$this->assertGreaterThan( 0, $count );
	}

	/**
	 * A parent cycle in the data cannot hang the request.
	 */
	public function test_get_locale_projects_progress_survives_a_parent_cycle() {
		global $wpdb;

		// A walk without a guard would spin; fail the run instead of hanging it.
		set_time_limit( 20 );

		$a = $this->factory->project->create( array( 'name' => 'A', 'slug' => 'a', 'active' => 1 ) );
		$b = $this->factory->project->create( array( 'name' => 'B', 'slug' => 'b', 'active' => 1 ) );

		$this->factory->translation_set->create( array( 'project_id' => $a->id, 'locale' => 'de' ) );

		$wpdb->update( $wpdb->gp_projects, array( 'parent_project_id' => $b->id ), array( 'id' => $a->id ) );
		$wpdb->update( $wpdb->gp_projects, array( 'parent_project_id' => $a->id ), array( 'id' => $b->id ) );

		$response = $this->dispatch( 'GET', '/locales/de/projects/progress' );

		$this->assertStatus( 200, $response );
		$this->assertSame( 0, (int) $response->get_headers()['X-WP-Total'] );

		set_time_limit( 0 );
	}

	/**
	 * Sad path: an unknown locale is a 404.
	 */
	public function test_get_locale_projects_progress_unknown_locale_returns_not_found() {
		$response = $this->dispatch( 'GET', '/locales/zzz/projects/progress' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_locale_not_found', $response );
	}

	/**
	 * Sad path: a set slug no project of the locale has is a 404.
	 */
	public function test_get_locale_projects_progress_unknown_set_slug_returns_not_found() {
		$this->progress_plugin( 'alpha' );

		$response = $this->dispatch( 'GET', '/locales/de/projects/progress', array( 'set' => 'missing' ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * Sad path: an unknown scope project is a 404.
	 */
	public function test_get_locale_projects_progress_unknown_scope_returns_not_found() {
		$response = $this->dispatch( 'GET', '/locales/de/projects/progress', array( 'project_id' => 999999 ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * Sad path: the ordering arguments are validated.
	 */
	public function test_get_locale_projects_progress_rejects_invalid_ordering() {
		$this->progress_plugin( 'alpha' );

		$response = $this->dispatch( 'GET', '/locales/de/projects/progress', array( 'order_by' => 'name' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );

		$response = $this->dispatch( 'GET', '/locales/de/projects/progress', array( 'order' => 'up' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: the band bounds are validated, and a crossed band is rejected.
	 */
	public function test_get_locale_projects_progress_rejects_a_crossed_band() {
		$this->progress_plugin( 'alpha' );

		$response = $this->dispatch( 'GET', '/locales/de/projects/progress', array( 'percent_min' => 90, 'percent_max' => 10 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );

		$response = $this->dispatch( 'GET', '/locales/de/projects/progress', array( 'percent_min' => 101 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: page and offset together are rejected.
	 */
	public function test_get_locale_projects_progress_rejects_page_and_offset_together() {
		$this->progress_plugin( 'alpha' );

		$response = $this->dispatch(
			'GET',
			'/locales/de/projects/progress',
			array(
				'page'   => 1,
				'offset' => 1,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_pagination', $response );
	}

	/**
	 * OPTIONS documents the progress schema and its arguments.
	 */
	public function test_get_locale_projects_progress_options_documents_the_schema() {
		$data = $this->dispatch( 'OPTIONS', '/locales/de/projects/progress' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );

		foreach ( array( 'project', 'locale', 'set', 'current_count', 'untranslated_count', 'waiting_count', 'fuzzy_count', 'warnings_count', 'all_count', 'percent_translated' ) as $property ) {
			$this->assertArrayHasKey( $property, $data['schema']['properties'] );
		}

		foreach ( array( 'slug', 'set', 'project_id', 'order_by', 'order', 'percent_min', 'percent_max' ) as $arg ) {
			$this->assertArrayHasKey( $arg, $data['endpoints'][0]['args'] );
		}
	}
}
