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
}
