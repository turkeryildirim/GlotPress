<?php
/**
 * Wire-level contract tests for the GlotPress REST API.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Controller
 */
class GP_Test_REST_Contract extends GP_UnitTestCase_REST {

	/**
	 * Served responses carry the JSON content type.
	 *
	 * `Content-Type` is applied by `WP_REST_Server::serve_request()`, the one code path every
	 * endpoint's response goes through, so it is asserted here once at the wire level rather
	 * than repeated per endpoint. The routes picked below cover the response shapes the
	 * namespace produces: a collection, an item, and an error.
	 */
	public function test_served_responses_have_the_json_content_type() {
		$this->factory->project->create();

		// A collection.
		$served = $this->serve( 'GET', '/projects' );

		$this->assertSame( 200, $served['status'] );
		$this->assertJsonContentType( $served );
		$this->assertIsArray( $served['body'] );

		// An item.
		$project = $this->factory->project->create( array( 'name' => 'Served' ) );
		$served  = $this->serve( 'GET', '/projects/' . $project->id );

		$this->assertSame( 200, $served['status'] );
		$this->assertJsonContentType( $served );
		$this->assertSame( $project->id, $served['body']['id'] );

		// An error: still JSON, so a client can read the code.
		$served = $this->serve( 'GET', '/projects/999999' );

		$this->assertSame( 404, $served['status'] );
		$this->assertJsonContentType( $served );
		$this->assertSame( 'glotpress_project_not_found', $served['body']['code'] );
	}

	/**
	 * The pagination headers and the Link header survive serving: what the endpoint sets is
	 * what goes over the wire.
	 */
	public function test_served_collection_sends_the_pagination_headers() {
		$this->factory->project->create( array( 'name' => 'Alpha' ) );
		$this->factory->project->create( array( 'name' => 'Beta' ) );

		$served = $this->serve( 'GET', '/projects', array( 'per_page' => 1 ) );

		$this->assertSame( 200, $served['status'] );
		$this->assertJsonContentType( $served );

		$headers = $served['headers'];

		$this->assertSame( 2, (int) $headers['X-WP-Total'] );
		$this->assertSame( 2, (int) $headers['X-WP-TotalPages'] );
		$this->assertArrayHasKey( 'Link', $headers );
		$this->assertStringContainsString( 'rel="next"', $headers['Link'] );
		$this->assertStringContainsString( 'rel="last"', $headers['Link'] );
		$this->assertStringContainsString( 'per_page=1', $headers['Link'] );

		$this->assertCount( 1, $served['body'] );
	}

	/**
	 * The served body is the JSON encoding of the dispatched response.
	 */
	public function test_served_body_matches_the_dispatched_response() {
		$this->factory->project->create( array( 'name' => 'Alpha' ) );
		$this->factory->project->create( array( 'name' => 'Beta' ) );

		$served    = $this->serve( 'GET', '/projects' );
		$dispatched = $this->dispatch( 'GET', '/projects' );

		$this->assertSame( $dispatched->get_data(), $served['body'] );
		$this->assertSame( $dispatched->get_status(), $served['status'] );
	}
}
