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

	/**
	 * The OpenAPI contract documents every registered route and method, and nothing else.
	 *
	 * `docs/rest-api/openapi.yaml` is generated from the live route index and
	 * `README.md`; this test is the drift guard — a route added without regenerating the
	 * document, or a route removed from the code but left in the document, fails here.
	 */
	public function test_openapi_document_matches_the_registered_routes() {
		$yaml_path = dirname( __DIR__, 4 ) . '/docs/rest-api/openapi.yaml';

		$this->assertFileExists( $yaml_path );

		$yaml = file_get_contents( $yaml_path );

		// The registered surface, as the route index sees it.
		$prefix = '/' . GP_REST_NAMESPACE;
		$registered = array();
		$operations = 0;

		foreach ( $this->server->get_routes() as $route => $endpoints ) {
			if ( 0 !== strpos( $route, $prefix . '/' ) ) {
				continue;
			}

			$template = substr( preg_replace( '/\(\?P<(\w+)>[^)]*\)/', '{$1}', $route ), strlen( $prefix ) );
			if ( '' === $template ) {
				// The namespace index route the server registers for the space.
				continue;
			}

			$registered[ $template ] = array();

			foreach ( $endpoints as $endpoint ) {
				foreach ( array_keys( $endpoint['methods'] ) as $method ) {
					if ( in_array( $method, array( 'OPTIONS', 'HEAD' ), true ) ) {
						continue;
					}
					$registered[ $template ][] = strtolower( $method );
					$operations++;
				}
			}
		}

		$this->assertNotEmpty( $registered );

		// The document's paths section, parsed by indentation: path keys are two spaces
		// deep, their operations four spaces.
		$this->assertSame( 1, preg_match( '/^paths:$(.*?)^components:/ms', $yaml, $section_match ) );

		$documented = array();
		$current = null;

		foreach ( explode( "\n", $section_match[1] ) as $line ) {
			if ( preg_match( '/^  (\/\S+):$/', $line, $path_match ) ) {
				$current = $path_match[1];
				$documented[ $current ] = array();
			} elseif ( null !== $current && preg_match( '/^    (get|post|put|patch|delete):$/', $line, $method_match ) ) {
				$documented[ $current ][] = $method_match[1];
			}
		}

		// Every registered route and method is documented, and no extra path exists.
		$this->assertSame( array_keys( $registered ), array_keys( $documented ), 'The documented paths must match the registered routes exactly.' );

		foreach ( $registered as $template => $methods ) {
			$this->assertSame( $methods, $documented[ $template ], "The methods of {$template} must match the document." );
		}

		// One operation block per (route, method) pair: the operationId count pins it.
		$this->assertSame( $operations, substr_count( $yaml, "\n      operationId: " ) );

		// Each documented path appears exactly once in the document.
		foreach ( array_keys( $registered ) as $template ) {
			$this->assertSame( 1, preg_match( '/^  ' . preg_quote( $template, '/' ) . ':$/m', $yaml ) );
		}
	}
}
