<?php
/**
 * Tests for the REST API originals endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Originals_Controller
 */
class GP_Test_REST_Originals_Controller extends GP_UnitTestCase_REST {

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
	 * The collection lists the originals of a project.
	 */
	public function test_get_items_returns_originals() {
		$project = $this->factory->project->create();

		$one = $this->factory->original->create( array( 'project_id' => $project->id ) );
		$two = $this->factory->original->create( array( 'project_id' => $project->id ) );

		// Another project's originals never leak in.
		$other = $this->factory->project->create();
		$this->factory->original->create( array( 'project_id' => $other->id ) );

		$response = $this->dispatch( 'GET', '/originals', array( 'project_id' => $project->id ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $one->id, $two->id ), $this->ids( $response ) );
	}

	/**
	 * Sad path: project_id is required.
	 */
	public function test_get_items_requires_project_id() {
		$response = $this->dispatch( 'GET', '/originals' );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_missing_callback_param', $response );
	}

	/**
	 * Sad path: an unknown project is a 404.
	 */
	public function test_get_items_unknown_project_returns_not_found() {
		$response = $this->dispatch( 'GET', '/originals', array( 'project_id' => 999999 ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * status filters by the sign-free status name.
	 */
	public function test_get_items_filters_by_status() {
		$project = $this->factory->project->create();

		$active = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'status'     => '+active',
			)
		);
		$this->factory->original->create(
			array(
				'project_id' => $project->id,
				'status'     => '-obsolete',
			)
		);

		$only_active = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'status'     => 'active',
			)
		);
		$this->assertSame( array( $active->id ), $this->ids( $only_active ) );

		$only_obsolete = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'status'     => 'obsolete',
			)
		);
		$this->assertCount( 1, $only_obsolete->get_data() );
		$this->assertSame( 'obsolete', $only_obsolete->get_data()[0]['status'] );
	}

	/**
	 * priority accepts several values.
	 */
	public function test_get_items_filters_by_priority() {
		$project = $this->factory->project->create();

		$high = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'priority'   => 1,
			)
		);
		$this->factory->original->create(
			array(
				'project_id' => $project->id,
				'priority'   => 0,
			)
		);

		$response = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'priority'   => array( 1 ),
			)
		);

		$this->assertSame( array( $high->id ), $this->ids( $response ) );
	}

	/**
	 * term searches singular, plural and context.
	 */
	public function test_get_items_filters_by_term() {
		$project = $this->factory->project->create();

		$by_singular = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
			)
		);
		$by_context = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Settings',
				'context'    => 'Hello menu',
			)
		);
		$by_plural = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'One item',
				'plural'     => 'Hello items',
			)
		);
		$this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Goodbye',
			)
		);

		$response = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'term'       => 'hello',
			)
		);

		$this->assertEqualSets(
			array( $by_singular->id, $by_context->id, $by_plural->id ),
			$this->ids( $response )
		);
	}

	/**
	 * Sad path: LIKE wildcards in term are treated literally.
	 */
	public function test_get_items_term_escapes_wildcards() {
		$project = $this->factory->project->create();
		$this->factory->original->create( array( 'project_id' => $project->id ) );

		$response = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'term'       => '%',
			)
		);

		$this->assertSame( array(), $this->ids( $response ) );
	}

	/**
	 * Hidden originals are omitted for callers without write access.
	 */
	public function test_get_items_hides_hidden_originals() {
		$project = $this->factory->project->create();

		$public = $this->factory->original->create( array( 'project_id' => $project->id ) );
		$this->factory->original->create(
			array(
				'project_id' => $project->id,
				'priority'   => -2,
			)
		);

		$response = $this->dispatch( 'GET', '/originals', array( 'project_id' => $project->id ) );

		$this->assertSame( array( $public->id ), $this->ids( $response ) );
		$this->assertSame( 1, (int) $response->get_headers()['X-WP-Total'] );
	}

	/**
	 * Hidden originals are listed for users who can write to the project.
	 */
	public function test_get_items_shows_hidden_originals_to_writers() {
		$project = $this->factory->project->create();

		$this->factory->original->create( array( 'project_id' => $project->id ) );
		$hidden = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'priority'   => -2,
			)
		);

		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch( 'GET', '/originals', array( 'project_id' => $project->id ) );

		$this->assertSame( 2, (int) $response->get_headers()['X-WP-Total'] );
		$this->assertContains( $hidden->id, $this->ids( $response ) );
	}

	/**
	 * Pagination headers reflect the filtered total.
	 */
	public function test_get_items_sends_pagination_headers() {
		$project = $this->factory->project->create();

		for ( $i = 0; $i < 3; $i++ ) {
			$this->factory->original->create( array( 'project_id' => $project->id ) );
		}

		$response = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'per_page'   => 2,
			)
		);
		$headers  = $response->get_headers();

		$this->assertSame( 3, (int) $headers['X-WP-Total'] );
		$this->assertSame( 2, (int) $headers['X-WP-TotalPages'] );
		$this->assertCount( 2, $response->get_data() );
	}

	/**
	 * Sad path: an unknown status is rejected.
	 */
	public function test_get_items_rejects_invalid_status() {
		$project  = $this->factory->project->create();
		$response = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'status'     => 'gone',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: a priority outside the enum is rejected.
	 */
	public function test_get_items_rejects_invalid_priority() {
		$project  = $this->factory->project->create();
		$response = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'priority'   => array( 5 ),
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: page and offset together are rejected.
	 */
	public function test_get_items_rejects_page_and_offset_together() {
		$project  = $this->factory->project->create();
		$response = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'page'       => 1,
				'offset'     => 1,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_pagination', $response );
	}

	/**
	 * A single original is returned by ID.
	 */
	public function test_get_item_returns_the_original() {
		$project = $this->factory->project->create();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'plural'     => 'Hello worlds',
				'context'    => 'greeting',
			)
		);

		$response = $this->dispatch( 'GET', '/originals/' . $original->id );

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( $original->id, $data['id'] );
		$this->assertSame( $project->id, $data['project_id'] );
		$this->assertSame( 'Hello world', $data['singular'] );
		$this->assertSame( 'Hello worlds', $data['plural'] );
		$this->assertSame( 'greeting', $data['context'] );
		$this->assertSame( 'active', $data['status'] );
		$this->assertSame( 0, $data['priority'] );
	}

	/**
	 * The item carries the documented fields with the documented types.
	 */
	public function test_get_item_returns_documented_fields() {
		$original = $this->factory->original->create(
			array(
				'references' => "src/a.php:12\nsrc/b.php:34",
			)
		);

		$data = $this->dispatch( 'GET', '/originals/' . $original->id )->get_data();

		foreach ( array( 'singular', 'date_added' ) as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertIsString( $data[ $field ] );
		}

		foreach ( array( 'id', 'project_id', 'priority' ) as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertIsInt( $data[ $field ] );
		}

		foreach ( array( 'context', 'plural', 'comment' ) as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertTrue( null === $data[ $field ] || is_string( $data[ $field ] ) );
		}

		$this->assertArrayHasKey( 'references', $data );
		$this->assertSame( array( 'src/a.php:12', 'src/b.php:34' ), $data['references'] );
	}

	/**
	 * Sad path: a hidden original is not disclosed to anonymous callers.
	 */
	public function test_get_item_hidden_returns_not_found_to_anonymous() {
		$original = $this->factory->original->create( array( 'priority' => -2 ) );

		$response = $this->dispatch( 'GET', '/originals/' . $original->id );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_original_not_found', $response );
	}

	/**
	 * A hidden original is readable by users who can write to the project.
	 */
	public function test_get_item_hidden_is_visible_to_writers() {
		$original = $this->factory->original->create( array( 'priority' => -2 ) );

		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch( 'GET', '/originals/' . $original->id );

		$this->assertStatus( 200, $response );
		$this->assertSame( -2, $response->get_data()['priority'] );
	}

	/**
	 * The item links to itself, the collection and its project.
	 */
	public function test_get_item_links() {
		$original = $this->factory->original->create();
		$response = $this->dispatch( 'GET', '/originals/' . $original->id );
		$links    = $response->get_links();

		$this->assertArrayHasKey( 'self', $links );
		$this->assertStringEndsWith( '/glotpress/v1/originals/' . $original->id, $links['self'][0]['href'] );
		$this->assertArrayHasKey( 'collection', $links );
		$this->assertArrayHasKey( 'up', $links );
	}

	/**
	 * Sad path: an unknown ID is a 404 with a stable code.
	 */
	public function test_get_item_unknown_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/originals/999999' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_original_not_found', $response );
	}

	/**
	 * Sad path: ID 0 is not an original.
	 */
	public function test_get_item_zero_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/originals/0' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_original_not_found', $response );
	}

	/**
	 * Sad path: an unsupported method is a route error.
	 */
	public function test_unsupported_method_returns_rest_no_route() {
		$response = $this->dispatch( 'POST', '/originals' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * OPTIONS documents the collection and the item schema.
	 */
	public function test_options_documents_the_schema() {
		$data = $this->dispatch( 'OPTIONS', '/originals' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertArrayHasKey( 'schema', $data );
		$this->assertArrayHasKey( 'singular', $data['schema']['properties'] );
		$this->assertArrayHasKey( 'references', $data['schema']['properties'] );
		$this->assertArrayHasKey( 'project_id', $data['endpoints'][0]['args'] );
	}
}
