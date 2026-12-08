<?php
/**
 * Tests for the REST API glossaries endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Glossaries_Controller
 */
class GP_Test_REST_Glossaries_Controller extends GP_UnitTestCase_REST {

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
	 * Creates a project translation set.
	 *
	 * @param string $locale Locale slug.
	 * @param int    $parent Optional parent project ID.
	 * @return array `[ project, set ]`.
	 */
	private function project_set( $locale = 'de', $parent = 0 ) {
		$args = $parent ? array( 'parent_project_id' => $parent ) : array();

		$project = $this->factory->project->create( $args );
		$set     = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => $locale,
			)
		);

		return array( $project, $set );
	}

	/**
	 * The collection lists glossaries.
	 */
	public function test_get_items_returns_glossaries() {
		list( , $set_one ) = $this->project_set();
		list( , $set_two ) = $this->project_set( 'fr' );

		$one = GP::$glossary->create_and_select(
			array(
				'translation_set_id' => $set_one->id,
				'description'        => 'First',
			)
		);
		$two = GP::$glossary->create_and_select(
			array(
				'translation_set_id' => $set_two->id,
				'description'        => 'Second',
			)
		);

		$response = $this->dispatch( 'GET', '/glossaries' );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $one->id, $two->id ), $this->ids( $response ) );
	}

	/**
	 * translation_set_id narrows to one set.
	 */
	public function test_get_items_filters_by_translation_set_id() {
		list( , $set_one ) = $this->project_set();
		list( , $set_two ) = $this->project_set( 'fr' );

		$wanted = GP::$glossary->create_and_select( array( 'translation_set_id' => $set_one->id ) );
		GP::$glossary->create_and_select( array( 'translation_set_id' => $set_two->id ) );

		$response = $this->dispatch( 'GET', '/glossaries', array( 'translation_set_id' => $set_one->id ) );

		$this->assertSame( array( $wanted->id ), $this->ids( $response ) );
	}

	/**
	 * Sad path: an unknown translation set is a 404.
	 */
	public function test_get_items_unknown_translation_set_returns_not_found() {
		$response = $this->dispatch( 'GET', '/glossaries', array( 'translation_set_id' => 999999 ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * locale filters by the locale of the set.
	 */
	public function test_get_items_filters_by_locale() {
		list( , $german ) = $this->project_set( 'de' );
		list( , $french ) = $this->project_set( 'fr' );

		$wanted = GP::$glossary->create_and_select( array( 'translation_set_id' => $german->id ) );
		GP::$glossary->create_and_select( array( 'translation_set_id' => $french->id ) );

		$response = $this->dispatch( 'GET', '/glossaries', array( 'locale' => 'de' ) );

		$this->assertSame( array( $wanted->id ), $this->ids( $response ) );
	}

	/**
	 * Sad path: an unknown locale is rejected.
	 */
	public function test_get_items_rejects_unknown_locale() {
		$response = $this->dispatch( 'GET', '/glossaries', array( 'locale' => 'zzz' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_locale', $response );
	}

	/**
	 * scope=locale only returns locale glossaries.
	 */
	public function test_get_items_filters_by_locale_scope() {
		list( , $project_set ) = $this->project_set();

		$locale_set = $this->factory->translation_set->create(
			array(
				'project_id' => 0,
				'locale'     => 'de',
			)
		);

		GP::$glossary->create_and_select( array( 'translation_set_id' => $project_set->id ) );
		$locale_glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $locale_set->id ) );

		$response = $this->dispatch( 'GET', '/glossaries', array( 'scope' => 'locale' ) );

		$this->assertSame( array( $locale_glossary->id ), $this->ids( $response ) );
	}

	/**
	 * scope=project only returns project glossaries.
	 */
	public function test_get_items_filters_by_project_scope() {
		list( , $project_set ) = $this->project_set();

		$locale_set = $this->factory->translation_set->create(
			array(
				'project_id' => 0,
				'locale'     => 'de',
			)
		);

		$project_glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $project_set->id ) );
		GP::$glossary->create_and_select( array( 'translation_set_id' => $locale_set->id ) );

		$response = $this->dispatch( 'GET', '/glossaries', array( 'scope' => 'project' ) );

		$this->assertSame( array( $project_glossary->id ), $this->ids( $response ) );
	}

	/**
	 * Sad path: an unknown scope is rejected.
	 */
	public function test_get_items_rejects_invalid_scope() {
		$response = $this->dispatch( 'GET', '/glossaries', array( 'scope' => 'global' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * effective=true falls back to the parent project's glossary.
	 */
	public function test_get_items_effective_falls_back_to_the_parent_project() {
		$parent = $this->factory->project->create();
		$child  = $this->factory->project->create( array( 'parent_project_id' => $parent->id ) );

		$parent_set = $this->factory->translation_set->create(
			array(
				'project_id' => $parent->id,
				'locale'     => 'de',
			)
		);
		$child_set  = $this->factory->translation_set->create(
			array(
				'project_id' => $child->id,
				'locale'     => 'de',
			)
		);

		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $parent_set->id ) );

		$response = $this->dispatch(
			'GET',
			'/glossaries',
			array(
				'translation_set_id' => $child_set->id,
				'effective'          => true,
			)
		);

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $glossary->id ), $this->ids( $response ) );
	}

	/**
	 * effective=true returns the set's own glossary when it has one.
	 */
	public function test_get_items_effective_prefers_the_set_glossary() {
		list( , $set ) = $this->project_set();

		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );

		$response = $this->dispatch(
			'GET',
			'/glossaries',
			array(
				'translation_set_id' => $set->id,
				'effective'          => true,
			)
		);

		$this->assertSame( array( $glossary->id ), $this->ids( $response ) );
	}

	/**
	 * effective=true returns an empty collection when nothing applies.
	 */
	public function test_get_items_effective_is_empty_without_a_glossary() {
		list( , $set ) = $this->project_set();

		$response = $this->dispatch(
			'GET',
			'/glossaries',
			array(
				'translation_set_id' => $set->id,
				'effective'          => true,
			)
		);

		$this->assertStatus( 200, $response );
		$this->assertSame( array(), $response->get_data() );
		$this->assertSame( 0, (int) $response->get_headers()['X-WP-Total'] );
	}

	/**
	 * Sad path: effective requires translation_set_id.
	 */
	public function test_get_items_effective_requires_translation_set_id() {
		$response = $this->dispatch( 'GET', '/glossaries', array( 'effective' => true ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Pagination headers reflect the filtered total.
	 */
	public function test_get_items_sends_pagination_headers() {
		for ( $i = 0; $i < 3; $i++ ) {
			list( , $set ) = $this->project_set();
			GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );
		}

		$response = $this->dispatch( 'GET', '/glossaries', array( 'per_page' => 2 ) );
		$headers  = $response->get_headers();

		$this->assertSame( 3, (int) $headers['X-WP-Total'] );
		$this->assertSame( 2, (int) $headers['X-WP-TotalPages'] );
		$this->assertCount( 2, $response->get_data() );
	}

	/**
	 * Sad path: page and offset together are rejected.
	 */
	public function test_get_items_rejects_page_and_offset_together() {
		$response = $this->dispatch(
			'GET',
			'/glossaries',
			array(
				'page'   => 1,
				'offset' => 1,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_pagination', $response );
	}

	/**
	 * A single glossary is returned by ID.
	 */
	public function test_get_item_returns_the_glossary() {
		list( , $set ) = $this->project_set();

		$glossary = GP::$glossary->create_and_select(
			array(
				'translation_set_id' => $set->id,
				'description'        => 'The project glossary',
			)
		);

		$response = $this->dispatch( 'GET', '/glossaries/' . $glossary->id );

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( $glossary->id, $data['id'] );
		$this->assertSame( $set->id, $data['translation_set_id'] );
		$this->assertSame( 'The project glossary', $data['description'] );
	}

	/**
	 * The item carries the documented fields with the documented types.
	 */
	public function test_get_item_returns_documented_fields() {
		list( , $set ) = $this->project_set();
		$glossary      = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );

		$data = $this->dispatch( 'GET', '/glossaries/' . $glossary->id )->get_data();

		$this->assertIsInt( $data['id'] );
		$this->assertIsInt( $data['translation_set_id'] );
		$this->assertIsString( $data['description'] );
	}

	/**
	 * The item links to itself, the collection and its set.
	 */
	public function test_get_item_links() {
		list( , $set ) = $this->project_set();
		$glossary      = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );

		$links = $this->dispatch( 'GET', '/glossaries/' . $glossary->id )->get_links();

		$this->assertArrayHasKey( 'self', $links );
		$this->assertStringEndsWith( '/glotpress/v1/glossaries/' . $glossary->id, $links['self'][0]['href'] );
		$this->assertArrayHasKey( 'collection', $links );
		$this->assertArrayHasKey( 'up', $links );
		$this->assertStringEndsWith( '/translation-sets/' . $set->id, $links['up'][0]['href'] );
	}

	/**
	 * Sad path: an unknown ID is a 404 with a stable code.
	 */
	public function test_get_item_unknown_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/glossaries/999999' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_glossary_not_found', $response );
	}

	/**
	 * Sad path: ID 0 is not a glossary.
	 */
	public function test_get_item_zero_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/glossaries/0' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_glossary_not_found', $response );
	}

	/**
	 * Sad path: a non-numeric ID does not match the route.
	 */
	public function test_get_item_non_numeric_id_returns_rest_no_route() {
		$response = $this->dispatch( 'GET', '/glossaries/abc' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * Sad path: an unsupported method is a route error.
	 */
	public function test_unsupported_method_returns_rest_no_route() {
		$response = $this->dispatch( 'POST', '/glossaries' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * OPTIONS documents the collection and the item schema.
	 */
	public function test_options_documents_the_schema() {
		$data = $this->dispatch( 'OPTIONS', '/glossaries' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertArrayHasKey( 'schema', $data );
		$this->assertArrayHasKey( 'translation_set_id', $data['schema']['properties'] );
		$this->assertArrayHasKey( 'scope', $data['endpoints'][0]['args'] );
		$this->assertArrayHasKey( 'effective', $data['endpoints'][0]['args'] );
	}
}
