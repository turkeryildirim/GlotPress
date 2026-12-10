<?php
/**
 * Tests for the REST API translations endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Translations_Controller
 */
class GP_Test_REST_Translations_Controller extends GP_UnitTestCase_REST {

	/**
	 * Creates a translation in a set.
	 *
	 * @param GP_Translation_Set $set  The translation set.
	 * @param array              $args Extra arguments.
	 * @return GP_Translation The translation.
	 */
	private function make_translation( $set, $args = array() ) {
		return $this->factory->translation->create_with_original_for_translation_set( $set, $args );
	}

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
	 * The collection lists the translations of a set.
	 */
	public function test_get_items_returns_translations() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$one = $this->make_translation( $set );
		$two = $this->make_translation( $set );

		// Another set's translations never leak in.
		$other = $this->factory->translation_set->create_with_project_and_locale();
		$this->make_translation( $other );

		$response = $this->dispatch( 'GET', '/translations', array( 'translation_set_id' => $set->id ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $one->id, $two->id ), $this->ids( $response ) );
	}

	/**
	 * Sad path: translation_set_id is required.
	 */
	public function test_get_items_requires_translation_set_id() {
		$response = $this->dispatch( 'GET', '/translations' );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_missing_callback_param', $response );
	}

	/**
	 * Sad path: an unknown set is a 404.
	 */
	public function test_get_items_unknown_set_returns_not_found() {
		$response = $this->dispatch( 'GET', '/translations', array( 'translation_set_id' => 999999 ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * status filters the collection.
	 */
	public function test_get_items_filters_by_status() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$current = $this->make_translation( $set, array( 'status' => 'current' ) );
		$this->make_translation( $set, array( 'status' => 'waiting' ) );

		$response = $this->dispatch(
			'GET',
			'/translations',
			array(
				'translation_set_id' => $set->id,
				'status'             => 'current',
			)
		);

		$this->assertSame( array( $current->id ), $this->ids( $response ) );
	}

	/**
	 * Sad path: an unknown status is rejected.
	 */
	public function test_get_items_rejects_invalid_status() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$response = $this->dispatch(
			'GET',
			'/translations',
			array(
				'translation_set_id' => $set->id,
				'status'             => 'gone',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * original_id narrows to one original.
	 */
	public function test_get_items_filters_by_original_id() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$wanted = $this->make_translation( $set );
		$this->make_translation( $set );

		$response = $this->dispatch(
			'GET',
			'/translations',
			array(
				'translation_set_id' => $set->id,
				'original_id'        => $wanted->original_id,
			)
		);

		$this->assertSame( array( $wanted->id ), $this->ids( $response ) );
	}

	/**
	 * user_id narrows to one author.
	 */
	public function test_get_items_filters_by_user_id() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$author = $this->factory->user->create();

		$wanted = $this->make_translation( $set, array( 'user_id' => $author ) );
		$this->make_translation( $set );

		$response = $this->dispatch(
			'GET',
			'/translations',
			array(
				'translation_set_id' => $set->id,
				'user_id'            => $author,
			)
		);

		$this->assertSame( array( $wanted->id ), $this->ids( $response ) );
	}

	/**
	 * term searches the translation forms by default.
	 */
	public function test_get_items_filters_by_term() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$wanted = $this->make_translation( $set, array( 'translation_0' => 'Hallo Welt' ) );
		$this->make_translation( $set, array( 'translation_0' => 'Auf Wiedersehen' ) );

		$response = $this->dispatch(
			'GET',
			'/translations',
			array(
				'translation_set_id' => $set->id,
				'term'               => 'hallo',
			)
		);

		$this->assertSame( array( $wanted->id ), $this->ids( $response ) );
	}

	/**
	 * term_scope=originals searches the source strings only.
	 */
	public function test_get_items_term_scope_originals() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$wanted = $this->make_translation( $set, array( 'translation_0' => 'Hallo' ) );
		$wanted->original->update( array( 'singular' => 'Hello world' ) );

		$other = $this->make_translation( $set, array( 'translation_0' => 'Hello again' ) );
		$other->original->update( array( 'singular' => 'Goodbye' ) );

		$response = $this->dispatch(
			'GET',
			'/translations',
			array(
				'translation_set_id' => $set->id,
				'term'               => 'hello',
				'term_scope'         => 'originals',
			)
		);

		$this->assertSame( array( $wanted->id ), $this->ids( $response ) );
	}

	/**
	 * term searches every plural form, not just the first two.
	 */
	public function test_get_items_term_searches_all_plural_forms() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$wanted = $this->make_translation(
			$set,
			array(
				'translation_0' => 'One file',
				'translation_5' => 'Many files',
			)
		);
		$this->make_translation( $set, array( 'translation_0' => 'One folder' ) );

		foreach ( array( 'translations', 'both', 'any' ) as $scope ) {
			$response = $this->dispatch(
				'GET',
				'/translations',
				array(
					'translation_set_id' => $set->id,
					'term'               => 'many',
					'term_scope'         => $scope,
				)
			);

			$this->assertSame( array( $wanted->id ), $this->ids( $response ), $scope );
		}
	}

	/**
	 * Sad path: an unknown term scope is rejected.
	 */
	public function test_get_items_rejects_invalid_term_scope() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$response = $this->dispatch(
			'GET',
			'/translations',
			array(
				'translation_set_id' => $set->id,
				'term'               => 'x',
				'term_scope'         => 'everywhere',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: wildcards in term are escaped.
	 */
	public function test_get_items_term_escapes_wildcards() {
		$set = $this->factory->translation_set->create_with_project_and_locale();
		$this->make_translation( $set );

		$response = $this->dispatch(
			'GET',
			'/translations',
			array(
				'translation_set_id' => $set->id,
				'term'               => '%',
			)
		);

		$this->assertSame( array(), $this->ids( $response ) );
	}

	/**
	 * priority filters on the original's priority.
	 */
	public function test_get_items_filters_by_priority() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$high = $this->make_translation( $set );
		$high->original->update( array( 'priority' => 1 ) );

		$this->make_translation( $set );

		$response = $this->dispatch(
			'GET',
			'/translations',
			array(
				'translation_set_id' => $set->id,
				'priority'           => array( 1 ),
			)
		);

		$this->assertSame( array( $high->id ), $this->ids( $response ) );
	}

	/**
	 * with_context, with_comment and with_plural narrow on the original's fields.
	 */
	public function test_get_items_with_context_comment_and_plural() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$plain = $this->make_translation( $set );

		$special = $this->make_translation( $set );
		$special->original->update(
			array(
				'context' => 'menu',
				'comment' => 'Shown in the menu',
				'plural'  => 'Items',
			)
		);

		foreach ( array( 'with_context', 'with_comment', 'with_plural' ) as $filter ) {
			$response = $this->dispatch(
				'GET',
				'/translations',
				array(
					'translation_set_id' => $set->id,
					$filter              => true,
				)
			);

			$this->assertSame( array( $special->id ), $this->ids( $response ), $filter );
		}

		$this->assertNotSame( $plain->id, $special->id );
	}

	/**
	 * warnings=true only returns translations that carry warnings.
	 */
	public function test_get_items_filters_by_warnings() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$clean = $this->make_translation( $set );
		$warned = $this->make_translation( $set );

		global $wpdb;
		$wpdb->update(
			$wpdb->gp_translations,
			array( 'warnings' => maybe_serialize( array( 'placeholder_mismatch' => 'Missing placeholder' ) ) ),
			array( 'id' => $warned->id )
		);

		$with = $this->dispatch(
			'GET',
			'/translations',
			array(
				'translation_set_id' => $set->id,
				'warnings'           => true,
			)
		);

		$this->assertSame( array( $warned->id ), $this->ids( $with ) );

		$without = $this->dispatch(
			'GET',
			'/translations',
			array(
				'translation_set_id' => $set->id,
				'warnings'           => false,
			)
		);

		$this->assertSame( array( $clean->id ), $this->ids( $without ) );
	}

	/**
	 * before_date_added only returns translations added after the given datetime.
	 */
	public function test_get_items_filters_by_before_date_added() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$wanted = $this->make_translation( $set );
		$old    = $this->make_translation( $set );

		global $wpdb;
		$wpdb->update(
			$wpdb->gp_translations,
			array( 'date_added' => '2000-01-01 00:00:00' ),
			array( 'id' => $old->id )
		);

		$response = $this->dispatch(
			'GET',
			'/translations',
			array(
				'translation_set_id' => $set->id,
				'before_date_added'  => '2001-01-01 00:00:00',
			)
		);

		$this->assertSame( array( $wanted->id ), $this->ids( $response ) );
	}

	/**
	 * Hidden originals are omitted for callers without write access.
	 */
	public function test_get_items_hides_hidden_originals() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$public = $this->make_translation( $set );
		$hidden = $this->make_translation( $set );
		$hidden->original->update( array( 'priority' => -2 ) );

		$response = $this->dispatch( 'GET', '/translations', array( 'translation_set_id' => $set->id ) );

		$this->assertSame( array( $public->id ), $this->ids( $response ) );
	}

	/**
	 * Hidden originals are listed for users who can write to the project.
	 */
	public function test_get_items_shows_hidden_originals_to_writers() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$this->make_translation( $set );
		$hidden = $this->make_translation( $set );
		$hidden->original->update( array( 'priority' => -2 ) );

		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch( 'GET', '/translations', array( 'translation_set_id' => $set->id ) );

		$this->assertSame( 2, (int) $response->get_headers()['X-WP-Total'] );
		$this->assertContains( $hidden->id, $this->ids( $response ) );
	}

	/**
	 * Pagination headers reflect the filtered total.
	 */
	public function test_get_items_sends_pagination_headers() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		for ( $i = 0; $i < 3; $i++ ) {
			$this->make_translation( $set );
		}

		$response = $this->dispatch(
			'GET',
			'/translations',
			array(
				'translation_set_id' => $set->id,
				'per_page'           => 2,
			)
		);
		$headers  = $response->get_headers();

		$this->assertSame( 3, (int) $headers['X-WP-Total'] );
		$this->assertSame( 2, (int) $headers['X-WP-TotalPages'] );
		$this->assertCount( 2, $response->get_data() );
	}

	/**
	 * The collection paginates through the RFC 5988 Link header, and the links keep the
	 * filters of the request.
	 */
	public function test_get_items_sends_the_link_header() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$this->make_translation( $set );
		$this->make_translation( $set );

		$response = $this->dispatch(
			'GET',
			'/translations',
			array(
				'translation_set_id' => $set->id,
				'per_page'           => 1,
			)
		);
		$headers  = $response->get_headers();

		$link = $headers['Link'];

		$this->assertStringContainsString( '/glotpress/v1/translations?', $link );
		$this->assertStringContainsString( 'translation_set_id', $link );
		$this->assertStringContainsString( 'page=2', $link );
		$this->assertStringContainsString( 'rel="next"', $link );
		$this->assertStringContainsString( 'rel="last"', $link );
	}

	/**
	 * Pagination links preserve array filters instead of crashing.
	 */
	public function test_get_items_pagination_links_keep_array_filters() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		for ( $i = 0; $i < 3; $i++ ) {
			$this->make_translation( $set );
		}

		$request = new WP_REST_Request( 'GET', '/' . GP_REST_NAMESPACE . '/translations' );
		$request->set_query_params(
			array(
				'translation_set_id' => $set->id,
				'priority'           => array( 0 ),
				'per_page'           => 2,
			)
		);

		$response = rest_do_request( $request );

		$this->assertStatus( 200, $response );

		$headers = $response->get_headers();

		$this->assertArrayHasKey( 'Link', $headers );
		$this->assertStringContainsString( 'page=2', $headers['Link'] );
		$this->assertStringContainsString( 'priority%5B0%5D=0', $headers['Link'] );
	}

	/**
	 * Sad path: page and offset together are rejected.
	 */
	public function test_get_items_rejects_page_and_offset_together() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$response = $this->dispatch(
			'GET',
			'/translations',
			array(
				'translation_set_id' => $set->id,
				'page'               => 1,
				'offset'             => 1,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_pagination', $response );
	}

	/**
	 * A single translation is returned by ID, with its original's data.
	 */
	public function test_get_item_returns_the_translation() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$translation = $this->make_translation( $set, array( 'translation_0' => 'Hallo Welt' ) );
		$translation->original->update(
			array(
				'singular' => 'Hello world',
				'context'  => 'greeting',
			)
		);

		$response = $this->dispatch( 'GET', '/translations/' . $translation->id );

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( $translation->id, $data['id'] );
		$this->assertSame( $translation->original_id, $data['original_id'] );
		$this->assertSame( $set->id, $data['translation_set_id'] );
		$this->assertSame( 'Hello world', $data['singular'] );
		$this->assertSame( 'greeting', $data['context'] );
		$this->assertSame( 'Hallo Welt', $data['translations'][0] );
		$this->assertSame( $translation->original_id . '-' . $translation->id, $data['row_id'] );
	}

	/**
	 * The item carries the documented fields with the documented types.
	 */
	public function test_get_item_returns_documented_fields() {
		$set         = $this->factory->translation_set->create_with_project_and_locale();
		$translation = $this->make_translation( $set );

		$data = $this->dispatch( 'GET', '/translations/' . $translation->id )->get_data();

		foreach ( array( 'singular', 'status', 'original_status', 'date_added', 'row_id' ) as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertIsString( $data[ $field ] );
		}

		foreach ( array( 'id', 'original_id', 'translation_set_id', 'priority' ) as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertIsInt( $data[ $field ] );
		}

		foreach ( array( 'translations', 'references', 'flags' ) as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertIsArray( $data[ $field ] );
		}

		foreach ( array( 'plural', 'context', 'extracted_comments', 'date_modified' ) as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertTrue( null === $data[ $field ] || is_string( $data[ $field ] ) );
		}

		$this->assertArrayHasKey( 'warnings', $data );
		$this->assertArrayHasKey( 'user', $data );
		$this->assertArrayHasKey( 'user_last_modified', $data );
	}

	/**
	 * The author is summarised without exposing the email.
	 */
	public function test_get_item_summarises_the_author() {
		$set   = $this->factory->translation_set->create_with_project_and_locale();
		$user  = $this->factory->user->create(
			array(
				'user_login'   => 'translator',
				'display_name' => 'The Translator',
			)
		);

		$translation = $this->make_translation( $set, array( 'user_id' => $user ) );

		$data = $this->dispatch( 'GET', '/translations/' . $translation->id )->get_data();

		$this->assertSame( $user, $data['user']['id'] );
		$this->assertSame( 'translator', $data['user']['user_login'] );
		$this->assertArrayNotHasKey( 'user_email', $data['user'] );
	}

	/**
	 * A high priority original adds the priority flag.
	 */
	public function test_get_item_reports_the_priority_flag() {
		$set         = $this->factory->translation_set->create_with_project_and_locale();
		$translation = $this->make_translation( $set );

		$translation->original->update( array( 'priority' => 1 ) );

		$data = $this->dispatch( 'GET', '/translations/' . $translation->id )->get_data();

		$this->assertSame( array( 'gp-priority: high' ), $data['flags'] );
	}

	/**
	 * Sad path: a translation of a hidden original is not disclosed to anonymous callers.
	 */
	public function test_get_item_hidden_returns_not_found_to_anonymous() {
		$set         = $this->factory->translation_set->create_with_project_and_locale();
		$translation = $this->make_translation( $set );

		$translation->original->update( array( 'priority' => -2 ) );

		$response = $this->dispatch( 'GET', '/translations/' . $translation->id );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_not_found', $response );
	}

	/**
	 * A translation of a hidden original is visible to writers.
	 */
	public function test_get_item_hidden_is_visible_to_writers() {
		$set         = $this->factory->translation_set->create_with_project_and_locale();
		$translation = $this->make_translation( $set );

		$translation->original->update( array( 'priority' => -2 ) );

		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch( 'GET', '/translations/' . $translation->id );

		$this->assertStatus( 200, $response );
	}

	/**
	 * The item links to itself, the collection, the set and the original.
	 */
	public function test_get_item_links() {
		$set         = $this->factory->translation_set->create_with_project_and_locale();
		$translation = $this->make_translation( $set );

		$links = $this->dispatch( 'GET', '/translations/' . $translation->id )->get_links();

		$this->assertArrayHasKey( 'self', $links );
		$this->assertArrayHasKey( 'collection', $links );
		$this->assertArrayHasKey( 'up', $links );
		$this->assertArrayHasKey( 'original', $links );
	}

	/**
	 * Sad path: an unknown ID is a 404 with a stable code.
	 */
	public function test_get_item_unknown_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/translations/999999' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_not_found', $response );
	}

	/**
	 * Sad path: ID 0 is not a translation.
	 */
	public function test_get_item_zero_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/translations/0' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_not_found', $response );
	}

	/**
	 * Sad path: an unsupported method is a route error.
	 */
	public function test_unsupported_method_returns_rest_no_route() {
		$response = $this->dispatch( 'PUT', '/translations' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );

		$response = $this->dispatch( 'POST', '/translations/1' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * OPTIONS documents the collection and the item schema.
	 */
	public function test_options_documents_the_schema() {
		$data = $this->dispatch( 'OPTIONS', '/translations' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertArrayHasKey( 'schema', $data );
		$this->assertArrayHasKey( 'translations', $data['schema']['properties'] );
		$this->assertArrayHasKey( 'row_id', $data['schema']['properties'] );
		$this->assertArrayHasKey( 'translation_set_id', $data['endpoints'][0]['args'] );
	}

	/**
	 * Creates a project translation set with an explicit locale.
	 *
	 * @param string $locale Locale slug.
	 * @return array `[ project, set ]`.
	 */
	private function write_set( $locale = 'de' ) {
		$project = $this->factory->project->create( array( 'active' => 1 ) );
		$set     = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => $locale,
			)
		);

		return array( $project, $set );
	}

	/**
	 * Creates a translation of a specific original.
	 *
	 * @param GP_Translation_Set $set      The translation set.
	 * @param GP_Original        $original The original.
	 * @param array              $args     Extra arguments.
	 * @return GP_Translation The translation.
	 */
	private function translation_of( $set, $original, $args = array() ) {
		return $this->factory->translation->create(
			$args + array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translation_0'      => 'A translation',
			)
		);
	}

	/**
	 * Creates a user with validator rights on a set and makes them the current one.
	 *
	 * @param GP_Translation_Set $set The translation set.
	 * @return int The user ID.
	 */
	private function act_as_validator( $set ) {
		$user_id = $this->factory->user->create();

		GP::$validator_permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'approve',
				'project_id'  => $set->project_id,
				'locale_slug' => $set->locale,
				'set_slug'    => $set->slug,
			)
		);

		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * A logged-in user submits a translation.
	 */
	public function test_post_item_submits_a_translation() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$user_id = $this->factory->user->create();
		wp_set_current_user( $user_id );

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Hallo Welt' ),
			)
		);

		$this->assertStatus( 201, $response );
		$this->assertStringEndsWith( '/translations/' . $response->get_data()['id'], $response->get_headers()['Location'] );

		$data = $response->get_data();

		$this->assertSame( 'waiting', $data['status'] );
		$this->assertSame( $user_id, $data['user_id'] );
		$this->assertSame( array( 'Hallo Welt', null ), $data['translations'] );
		$this->assertSame( 'Hello world', $data['singular'] );

		$stored = GP::$translation->get( $data['id'] );

		$this->assertSame( 'waiting', $stored->status );
		$this->assertSame( 'Hallo Welt', $stored->translation_0 );
	}

	/**
	 * Every plural form of the locale is stored.
	 */
	public function test_post_item_stores_the_plural_forms() {
		list( $project, $set ) = $this->write_set( 'de' );
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'One file',
				'plural'     => '%s files',
				'status'     => '+active',
			)
		);

		wp_set_current_user( $this->factory->user->create() );

		$data = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Eine Datei', '%s Dateien' ),
			)
		)->get_data();

		$this->assertSame( array( 'Eine Datei', '%s Dateien' ), $data['translations'] );
	}

	/**
	 * Extra forms cannot be silently stored outside the locale's plural count.
	 */
	public function test_post_item_rejects_excess_plural_forms() {
		list( $project, $set ) = $this->write_set( 'de' );
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'One file',
				'plural'     => 'Many files',
				'status'     => '+active',
			)
		);
		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Eine Datei', 'Viele Dateien', 'Extra' ),
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
		$this->assertEmpty( GP::$translation->find_many( array( 'original_id' => $original->id ) ) );
	}

	/**
	 * A validator may submit straight to current, superseding the previous one.
	 */
	public function test_post_item_allows_a_validator_to_store_current() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$previous = $this->translation_of( $set, $original, array( 'status' => 'current', 'translation_0' => 'Moin Welt' ) );

		$this->act_as_validator( $set );

		$data = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Hallo Welt' ),
				'status'             => 'current',
			)
		)->get_data();

		$this->assertSame( 'current', $data['status'] );

		// The previous current row is preserved as `old`, keeping the history.
		$this->assertSame( 'old', GP::$translation->get( $previous->id )->status );
	}

	/**
	 * Warnings are recalculated and stored.
	 */
	public function test_post_item_recalculates_warnings() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello %s',
				'status'     => '+active',
			)
		);

		wp_set_current_user( $this->factory->user->create() );

		$data = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Hallo Welt' ),
			)
		)->get_data();

		$this->assertIsArray( $data['warnings'] );
		$this->assertArrayHasKey( 'placeholders', $data['warnings'][0] );
	}

	/**
	 * A submission may resubmit content whose declined row was withdrawn by its author.
	 */
	public function test_post_item_allows_resubmitting_withdrawn_suggestions() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$author = $this->factory->user->create();
		$this->translation_of(
			$set,
			$original,
			array(
				'status'                => 'rejected',
				'translation_0'         => 'Hallo Welt',
				'user_id'               => $author,
				'user_id_last_modified' => $author,
			)
		);

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Hallo Welt' ),
			)
		);

		$this->assertStatus( 201, $response );
	}

	/**
	 * Sad path: anonymous callers may not submit.
	 */
	public function test_post_item_requires_authentication() {
		list( , $set ) = $this->write_set();

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => 1,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Hallo Welt' ),
			)
		);

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: approving needs the approve right.
	 */
	public function test_post_item_rejects_approving_without_the_right() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Hallo Welt' ),
				'status'             => 'current',
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown set is a 404.
	 */
	public function test_post_item_unknown_set_returns_not_found() {
		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => 1,
				'translation_set_id' => 999999,
				'translations'       => array( 'Hallo Welt' ),
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * Sad path: an unknown original is a 404.
	 */
	public function test_post_item_unknown_original_returns_not_found() {
		list( , $set ) = $this->write_set();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => 999999,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Hallo Welt' ),
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_original_not_found', $response );
	}

	/**
	 * Sad path: an original of another project cannot be translated into this set.
	 */
	public function test_post_item_rejects_an_original_of_another_project() {
		list( , $set ) = $this->write_set();

		$other_project = $this->factory->project->create();
		$original      = $this->factory->original->create(
			array(
				'project_id' => $other_project->id,
				'singular'   => 'Elsewhere',
				'status'     => '+active',
			)
		);

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Irgendwo' ),
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: hidden originals are not disclosed to non-writers.
	 */
	public function test_post_item_hidden_original_is_not_found_for_strangers() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Internal',
				'status'     => '+active',
				'priority'   => -2,
			)
		);

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Intern' ),
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_original_not_found', $response );
	}

	/**
	 * Writers may translate hidden originals.
	 */
	public function test_post_item_hidden_original_is_submittable_by_writers() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Internal',
				'status'     => '+active',
				'priority'   => -2,
			)
		);

		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Intern' ),
			)
		);

		$this->assertStatus( 201, $response );
	}

	/**
	 * Sad path: an empty submission is rejected.
	 */
	public function test_post_item_rejects_empty_translations() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translations'       => array( '' ),
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: the required arguments must be sent.
	 */
	public function test_post_item_rejects_missing_arguments() {
		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'POST', '/translations', array( 'translations' => array( 'Hallo Welt' ) ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_missing_callback_param', $response );
	}

	/**
	 * Sad path: only waiting and current are submittable statuses.
	 */
	public function test_post_item_rejects_an_unknown_status() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Hallo Welt' ),
				'status'             => 'fuzzy',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: a submission with blocking errors is rejected.
	 */
	public function test_post_item_rejects_blocking_errors() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello %s',
				'status'     => '+active',
			)
		);

		wp_set_current_user( $this->factory->user->create() );

		// References %2$s, which the original does not pass to sprintf().
		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Hallo %1$s und %2$s' ),
			)
		);

		$this->assertStatus( 422, $response );
		$this->assertErrorCode( 'glotpress_invalid_translation', $response );
		$this->assertNotEmpty( $response->get_data()['data']['messages'] );
	}

	/**
	 * Sad path: a refused approval does not leave the new row behind.
	 */
	public function test_post_item_does_not_leave_a_row_when_approval_is_refused() {
		list( $project, $set ) = $this->write_set();

		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello',
				'status'     => '+active',
			)
		);

		wp_set_current_user( $this->factory->user->create_admin() );

		add_filter( 'gp_pre_can_set_translation_status', '__return_false' );

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Hallo' ),
				'status'             => 'current',
			)
		);

		remove_filter( 'gp_pre_can_set_translation_status', '__return_false' );

		$this->assertStatus( 500, $response );
		$this->assertErrorCode( 'glotpress_translation_storage_failed', $response );
		$this->assertEmpty( GP::$translation->find_many( array( 'original_id' => $original->id ) ) );
	}

	/**
	 * Sad path: an identical current translation already exists.
	 */
	public function test_post_item_rejects_identical_current_translations() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$this->translation_of( $set, $original, array( 'status' => 'current', 'translation_0' => 'Hallo Welt' ) );

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Hallo Welt' ),
			)
		);

		$this->assertStatus( 409, $response );
		$this->assertErrorCode( 'glotpress_duplicate_translation', $response );
	}

	/**
	 * Sad path: an identical waiting suggestion already exists.
	 */
	public function test_post_item_rejects_identical_waiting_translations() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$this->translation_of( $set, $original, array( 'status' => 'waiting', 'translation_0' => 'Hallo Welt' ) );

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Hallo Welt' ),
			)
		);

		$this->assertStatus( 409, $response );
		$this->assertErrorCode( 'glotpress_duplicate_translation', $response );
	}

	/**
	 * Sad path: declined content is not silently resubmitted.
	 */
	public function test_post_item_rejects_resubmitting_declined_content() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$this->translation_of( $set, $original, array( 'status' => 'rejected', 'translation_0' => 'Moin Welt' ) );

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Moin Welt' ),
			)
		);

		$this->assertStatus( 409, $response );
		$this->assertErrorCode( 'glotpress_duplicate_translation', $response );
	}

	/**
	 * A validator approves a waiting suggestion.
	 */
	public function test_patch_item_approves_a_translation() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$previous = $this->translation_of( $set, $original, array( 'status' => 'current', 'translation_0' => 'Moin Welt' ) );
		$waiting  = $this->translation_of( $set, $original, array( 'status' => 'waiting', 'translation_0' => 'Hallo Welt' ) );

		$this->act_as_validator( $set );

		$response = $this->dispatch( 'PATCH', '/translations/' . $waiting->id, array( 'status' => 'current' ) );

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( 'current', $data['status'] );
		$this->assertSame( get_current_user_id(), $data['user_last_modified']['id'] );

		// The previous current row is preserved as `old`.
		$this->assertSame( 'old', GP::$translation->get( $previous->id )->status );
	}

	/**
	 * A validator rejects a translation.
	 */
	public function test_patch_item_rejects_a_translation() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$translation = $this->translation_of( $set, $original, array( 'status' => 'waiting' ) );

		$this->act_as_validator( $set );

		$response = $this->dispatch( 'PATCH', '/translations/' . $translation->id, array( 'status' => 'rejected' ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( 'rejected', $response->get_data()['status'] );
	}

	/**
	 * The author of a waiting suggestion may withdraw it without approval rights.
	 */
	public function test_patch_item_allows_the_author_to_withdraw_their_suggestion() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$author = $this->factory->user->create();
		$translation = $this->translation_of(
			$set,
			$original,
			array(
				'status'  => 'waiting',
				'user_id' => $author,
			)
		);

		wp_set_current_user( $author );

		$response = $this->dispatch( 'PATCH', '/translations/' . $translation->id, array( 'status' => 'rejected' ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( 'rejected', $response->get_data()['status'] );
	}

	/**
	 * A validator flags a translation as fuzzy.
	 */
	public function test_patch_item_moves_a_translation_to_fuzzy() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$translation = $this->translation_of( $set, $original, array( 'status' => 'waiting' ) );

		$this->act_as_validator( $set );

		$response = $this->dispatch( 'PATCH', '/translations/' . $translation->id, array( 'status' => 'fuzzy' ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( 'fuzzy', $response->get_data()['status'] );
	}

	/**
	 * Sad path: anonymous callers may not change a status.
	 */
	public function test_patch_item_requires_authentication() {
		$set = $this->factory->translation_set->create_with_project_and_locale();
		$translation = $this->make_translation( $set );

		$response = $this->dispatch( 'PATCH', '/translations/' . $translation->id, array( 'status' => 'current' ) );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: judging someone else's translation needs the approve right.
	 */
	public function test_patch_item_forbids_users_without_the_right() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$translation = $this->translation_of( $set, $original, array( 'status' => 'waiting' ) );

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'PATCH', '/translations/' . $translation->id, array( 'status' => 'rejected' ) );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: approving your own suggestion still needs the approve right.
	 */
	public function test_patch_item_forbids_the_author_from_approving_their_own_suggestion() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$author = $this->factory->user->create();
		$translation = $this->translation_of(
			$set,
			$original,
			array(
				'status'  => 'waiting',
				'user_id' => $author,
			)
		);

		wp_set_current_user( $author );

		$response = $this->dispatch( 'PATCH', '/translations/' . $translation->id, array( 'status' => 'current' ) );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown translation is a 404.
	 */
	public function test_patch_item_unknown_id_returns_not_found() {
		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'PATCH', '/translations/999999', array( 'status' => 'rejected' ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_not_found', $response );
	}

	/**
	 * Sad path: the status argument is required.
	 */
	public function test_patch_item_rejects_missing_status() {
		$set = $this->factory->translation_set->create_with_project_and_locale();
		$translation = $this->make_translation( $set );

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'PATCH', '/translations/' . $translation->id );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_missing_callback_param', $response );
	}

	/**
	 * Sad path: `old` marks superseded rows and cannot be requested.
	 */
	public function test_patch_item_rejects_status_old() {
		$set = $this->factory->translation_set->create_with_project_and_locale();
		$translation = $this->make_translation( $set );

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'PATCH', '/translations/' . $translation->id, array( 'status' => 'old' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: the translations argument points at the submit endpoint.
	 */
	public function test_patch_item_rejects_the_translations_argument() {
		$set = $this->factory->translation_set->create_with_project_and_locale();
		$translation = $this->make_translation( $set );

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'PATCH',
			'/translations/' . $translation->id,
			array(
				'status'       => 'rejected',
				'translations' => array( 'Neu' ),
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: approving a translation with blocking errors fails.
	 */
	public function test_patch_item_rejects_approving_a_translation_with_errors() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello %s',
				'status'     => '+active',
			)
		);

		// Rows created behind the editor's back can carry blocking errors: this one references
		// %2$s, which the original does not pass to sprintf().
		$translation = $this->translation_of(
			$set,
			$original,
			array(
				'status'       => 'waiting',
				'translation_0' => 'Hallo %1$s und %2$s',
			)
		);

		$this->act_as_validator( $set );

		$response = $this->dispatch( 'PATCH', '/translations/' . $translation->id, array( 'status' => 'current' ) );

		$this->assertStatus( 422, $response );
		$this->assertErrorCode( 'glotpress_invalid_translation', $response );
	}

	/**
	 * A validator deletes a translation.
	 */
	public function test_delete_item_deletes_a_translation() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$translation = $this->translation_of( $set, $original, array( 'status' => 'waiting' ) );

		$this->act_as_validator( $set );

		$response = $this->dispatch( 'DELETE', '/translations/' . $translation->id );

		$this->assertStatus( 204, $response );
		$this->assertNull( $response->get_data() );
		$this->assertFalse( GP::$translation->get( $translation->id ) );

		// The cached counts of the set are refreshed.
		$this->assertSame( 0, GP::$translation_set->get( $set->id )->waiting_count() );
	}

	/**
	 * The legacy deletion hook fires.
	 */
	public function test_delete_item_fires_the_hook() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$translation = $this->translation_of( $set, $original, array( 'status' => 'waiting' ) );

		$deleted = null;
		add_action(
			'gp_translation_deleted',
			function ( $gp_translation ) use ( &$deleted ) {
				$deleted = $gp_translation;
			}
		);

		$this->act_as_validator( $set );

		$this->dispatch( 'DELETE', '/translations/' . $translation->id );

		$this->assertNotNull( $deleted );
		$this->assertSame( (int) $translation->id, (int) $deleted->id );
	}

	/**
	 * Sad path: anonymous callers may not delete.
	 */
	public function test_delete_item_requires_authentication() {
		$response = $this->dispatch( 'DELETE', '/translations/1' );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: deleting needs the approve right, unlike withdrawing.
	 */
	public function test_delete_item_forbids_users_without_the_right() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$translation = $this->translation_of( $set, $original, array( 'status' => 'waiting' ) );

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'DELETE', '/translations/' . $translation->id );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: even the author needs the approve right to delete their suggestion.
	 */
	public function test_delete_item_forbids_the_author_of_a_waiting_suggestion() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$author = $this->factory->user->create();
		$translation = $this->translation_of(
			$set,
			$original,
			array(
				'status'  => 'waiting',
				'user_id' => $author,
			)
		);

		wp_set_current_user( $author );

		$response = $this->dispatch( 'DELETE', '/translations/' . $translation->id );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown translation is a 404.
	 */
	public function test_delete_item_unknown_id_returns_not_found() {
		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch( 'DELETE', '/translations/999999' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_not_found', $response );
	}

	/**
	 * Sad path: translations of hidden originals are not disclosed.
	 */
	public function test_delete_item_hidden_translation_returns_not_found_for_strangers() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Internal',
				'status'     => '+active',
				'priority'   => -2,
			)
		);

		$translation = $this->translation_of( $set, $original, array( 'status' => 'waiting' ) );

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'DELETE', '/translations/' . $translation->id );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_not_found', $response );
	}

	/**
	 * OPTIONS documents the submit and status arguments.
	 */
	public function test_write_options_document_the_arguments() {
		$data = $this->dispatch( 'OPTIONS', '/translations' )->get_data();

		$methods = array();
		foreach ( $data['endpoints'] as $endpoint ) {
			foreach ( $endpoint['methods'] as $method ) {
				$methods[ $method ] = $endpoint;
			}
		}

		$this->assertArrayHasKey( 'POST', $methods );

		foreach ( array( 'original_id', 'translation_set_id', 'translations', 'status' ) as $arg ) {
			$this->assertArrayHasKey( $arg, $methods['POST']['args'] );
		}

		$data = $this->dispatch( 'OPTIONS', '/translations/1' )->get_data();

		$methods = array();
		foreach ( $data['endpoints'] as $endpoint ) {
			foreach ( $endpoint['methods'] as $method ) {
				$methods[ $method ] = $endpoint;
			}
		}

		$this->assertArrayHasKey( 'PATCH', $methods );
		$this->assertArrayHasKey( 'status', $methods['PATCH']['args'] );
		$this->assertArrayHasKey( 'translations', $methods['PATCH']['args'] );
	}

	/**
	 * A translation with warnings, as the editor would have stored it.
	 *
	 * @param GP_Translation_Set $set      The translation set.
	 * @param GP_Original        $original The original.
	 * @param array              $warnings Warnings keyed by form and warning key.
	 * @param int|null           $user_id  Optional. The author.
	 * @return GP_Translation The translation.
	 */
	private function warned_translation( $set, $original, $warnings, $user_id = null ) {
		$args = array(
			'status'   => 'waiting',
			'warnings' => $warnings,
		);

		if ( null !== $user_id ) {
			$args['user_id'] = $user_id;
		}

		return $this->translation_of( $set, $original, $args );
	}

	/**
	 * The warnings with the key are discarded from every form.
	 */
	public function test_delete_warning_discards_the_warning() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello %s',
				'status'     => '+active',
			)
		);

		$translation = $this->warned_translation(
			$set,
			$original,
			array( 0 => array( 'placeholders' => 'Missing %s placeholder in translation.' ) )
		);

		$this->act_as_validator( $set );

		$response = $this->dispatch( 'DELETE', '/translations/' . $translation->id . '/warnings/placeholders' );

		$this->assertStatus( 200, $response );
		$this->assertNull( $response->get_data()['warnings'] );
		$this->assertNull( GP::$translation->get( $translation->id )->warnings );
	}

	/**
	 * Only the requested key is discarded.
	 */
	public function test_delete_warning_discards_only_the_key() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello %s',
				'status'     => '+active',
			)
		);

		$translation = $this->warned_translation(
			$set,
			$original,
			array(
				0 => array(
					'placeholders' => 'Missing %s placeholder in translation.',
					'length'       => 'Lengths do not match.',
				),
			)
		);

		$this->act_as_validator( $set );

		$data = $this->dispatch( 'DELETE', '/translations/' . $translation->id . '/warnings/placeholders' )->get_data();

		$this->assertArrayHasKey( 'length', $data['warnings'][0] );
		$this->assertArrayNotHasKey( 'placeholders', $data['warnings'][0] );
	}

	/**
	 * A key that appears on several forms is discarded everywhere.
	 */
	public function test_delete_warning_discards_the_key_from_every_form() {
		list( $project, $set ) = $this->write_set( 'de' );
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'One %s',
				'plural'     => '%s many',
				'status'     => '+active',
			)
		);

		$translation = $this->warned_translation(
			$set,
			$original,
			array(
				0 => array( 'placeholders' => 'Missing %s placeholder in translation.' ),
				1 => array( 'placeholders' => 'Missing %s placeholder in translation.' ),
			)
		);

		$this->act_as_validator( $set );

		$response = $this->dispatch( 'DELETE', '/translations/' . $translation->id . '/warnings/placeholders' );

		$this->assertStatus( 200, $response );
		$this->assertNull( $response->get_data()['warnings'] );
	}

	/**
	 * The legacy hook fires with the discarded warning.
	 */
	public function test_delete_warning_fires_the_hook() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello %s',
				'status'     => '+active',
			)
		);

		$translation = $this->warned_translation(
			$set,
			$original,
			array( 0 => array( 'placeholders' => 'Missing %s placeholder in translation.' ) )
		);

		$captured = null;
		add_action(
			'gp_warning_discarded',
			function ( ...$args ) use ( &$captured ) {
				$captured = $args;
			},
			10,
			5
		);

		$this->act_as_validator( $set );

		$this->dispatch( 'DELETE', '/translations/' . $translation->id . '/warnings/placeholders' );

		$this->assertNotNull( $captured );
		$this->assertSame( (int) $set->project_id, (int) $captured['project_id'] );
		$this->assertSame( (int) $translation->id, (int) $captured['translation'] );
		$this->assertSame( 'placeholders', $captured['warning'] );
	}

	/**
	 * The author of a waiting suggestion may discard its warnings.
	 */
	public function test_delete_warning_allows_the_author_of_a_waiting_suggestion() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello %s',
				'status'     => '+active',
			)
		);

		$author = $this->factory->user->create();
		$translation = $this->warned_translation(
			$set,
			$original,
			array( 0 => array( 'placeholders' => 'Missing %s placeholder in translation.' ) ),
			$author
		);

		wp_set_current_user( $author );

		$response = $this->dispatch( 'DELETE', '/translations/' . $translation->id . '/warnings/placeholders' );

		$this->assertStatus( 200, $response );
	}

	/**
	 * Sad path: anonymous callers may not discard warnings.
	 */
	public function test_delete_warning_requires_authentication() {
		$response = $this->dispatch( 'DELETE', '/translations/1/warnings/placeholders' );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: judging someone else's warnings needs the approve right.
	 */
	public function test_delete_warning_forbids_users_without_the_right() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello %s',
				'status'     => '+active',
			)
		);

		$translation = $this->warned_translation(
			$set,
			$original,
			array( 0 => array( 'placeholders' => 'Missing %s placeholder in translation.' ) )
		);

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'DELETE', '/translations/' . $translation->id . '/warnings/placeholders' );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: a key the translation does not have is a 404.
	 */
	public function test_delete_warning_unknown_key_returns_not_found() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello %s',
				'status'     => '+active',
			)
		);

		$translation = $this->warned_translation(
			$set,
			$original,
			array( 0 => array( 'placeholders' => 'Missing %s placeholder in translation.' ) )
		);

		$this->act_as_validator( $set );

		$response = $this->dispatch( 'DELETE', '/translations/' . $translation->id . '/warnings/length' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_warning_not_found', $response );
	}

	/**
	 * Sad path: an unknown translation is a 404.
	 */
	public function test_delete_warning_unknown_translation_returns_not_found() {
		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch( 'DELETE', '/translations/999999/warnings/placeholders' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_not_found', $response );
	}

	/**
	 * Sad path: only DELETE is supported on the warning route.
	 */
	public function test_delete_warning_unsupported_method_returns_rest_no_route() {
		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'POST', '/translations/1/warnings/placeholders' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * A validator approves several suggestions in one batch.
	 */
	public function test_batch_approves_translations() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$one = $this->translation_of( $set, $original, array( 'status' => 'waiting', 'translation_0' => 'Hallo Welt' ) );
		$two = $this->translation_of( $set, $original, array( 'status' => 'waiting', 'translation_0' => 'Moin Welt' ) );

		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'approve',
				'ids'                => array( $one->id, $two->id ),
			)
		);

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( 'approve', $data['action'] );
		$this->assertSame( (int) $set->id, $data['translation_set_id'] );

		$this->assertSame( 'ok', $data['results'][0]['result'] );
		$this->assertSame( 'current', $data['results'][0]['status'] );
		$this->assertSame( $one->id, $data['results'][0]['id'] );

		$this->assertSame( 'ok', $data['results'][1]['result'] );
		$this->assertSame( 'current', GP::$translation->get( $two->id )->status );
	}

	/**
	 * The batch accepts the editor's row IDs.
	 */
	public function test_batch_accepts_row_ids() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$translation = $this->translation_of( $set, $original, array( 'status' => 'waiting' ) );

		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'fuzzy',
				'ids'                => array( $original->id . '-' . $translation->id ),
			)
		);

		$this->assertStatus( 200, $response );
		$this->assertSame( 'ok', $response->get_data()['results'][0]['result'] );
		$this->assertSame( 'fuzzy', GP::$translation->get( $translation->id )->status );
	}

	/**
	 * Rejecting and requesting changes work through the batch.
	 */
	public function test_batch_rejects_and_requests_changes() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$one = $this->translation_of( $set, $original, array( 'status' => 'waiting' ) );
		$two = $this->translation_of( $set, $original, array( 'status' => 'waiting' ) );

		$this->act_as_validator( $set );

		$data = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'reject',
				'ids'                => array( $one->id ),
			)
		)->get_data();

		$this->assertSame( 'ok', $data['results'][0]['result'] );
		$this->assertSame( 'rejected', GP::$translation->get( $one->id )->status );

		$data = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'changesrequested',
				'ids'                => array( $two->id ),
			)
		)->get_data();

		$this->assertSame( 'ok', $data['results'][0]['result'] );
		$this->assertSame( 'changesrequested', GP::$translation->get( $two->id )->status );
	}

	/**
	 * IDs of other sets are reported, not touched.
	 */
	public function test_batch_reports_out_of_scope_ids() {
		list( , $set ) = $this->write_set();
		list( $other_project, $other_set ) = $this->write_set( 'fr' );
		$other_original = $this->factory->original->create(
			array(
				'project_id' => $other_project->id,
				'singular'   => 'Bonjour',
				'status'     => '+active',
			)
		);
		$other = $this->translation_of( $other_set, $other_original, array( 'status' => 'waiting' ) );

		$this->act_as_validator( $set );

		$data = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'approve',
				'ids'                => array( $other->id ),
			)
		)->get_data();

		$this->assertSame( 'out_of_scope', $data['results'][0]['result'] );
		$this->assertSame( $other_original->id . '-' . $other->id, $data['results'][0]['row_id'] );
		$this->assertSame( 'waiting', GP::$translation->get( $other->id )->status );
	}

	/**
	 * Cross-project visibility is checked against the original's own project.
	 */
	public function test_batch_cross_project_visibility() {
		list( $project, $set ) = $this->write_set();
		list( $other_project, $other_set ) = $this->write_set( 'fr' );
		$hidden = $this->factory->original->create(
			array(
				'project_id' => $other_project->id,
				'singular'   => 'Internal',
				'status'     => '+active',
				'priority'   => -2,
			)
		);
		$visible = $this->factory->original->create(
			array(
				'project_id' => $other_project->id,
				'singular'   => 'Public',
				'status'     => '+active',
			)
		);
		$hidden_translation  = $this->translation_of( $other_set, $hidden, array( 'status' => 'waiting' ) );
		$visible_translation = $this->translation_of( $other_set, $visible, array( 'status' => 'waiting' ) );
		$user_id             = $this->act_as_validator( $set );
		GP::$permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => $project->id,
			)
		);

		$status = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'approve',
				'ids'                => array( $hidden_translation->id ),
			)
		)->get_data();
		$this->assertSame( array( 'input' => (string) $hidden_translation->id, 'id' => (int) $hidden_translation->id, 'result' => 'not_found' ), $status['results'][0] );

		$copy = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'copy-original',
				'ids'                => array( $hidden->id . '-', $hidden_translation->id, $visible->id . '-', $visible_translation->id ),
			)
		)->get_data();
		$this->assertSame( array( 'input' => $hidden->id . '-', 'result' => 'not_found' ), $copy['results'][0] );
		$this->assertSame( array( 'input' => (string) $hidden_translation->id, 'result' => 'not_found' ), $copy['results'][1] );
		$this->assertSame( 'out_of_scope', $copy['results'][2]['result'] );
		$this->assertSame( $visible->id . '-', $copy['results'][2]['row_id'] );
		$this->assertSame( 'out_of_scope', $copy['results'][3]['result'] );
		$this->assertSame( 'waiting', GP::$translation->get( $hidden_translation->id )->status );
		$this->assertSame( 'waiting', GP::$translation->get( $visible_translation->id )->status );
	}

	/**
	 * Translations of hidden originals stay out of scope for non-writers.
	 */
	public function test_batch_reports_hidden_translations_as_not_found() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Internal',
				'status'     => '+active',
				'priority'   => -2,
			)
		);

		$translation = $this->translation_of( $set, $original, array( 'status' => 'waiting' ) );

		$this->act_as_validator( $set );

		$data = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'approve',
				'ids'                => array( $translation->id ),
			)
		)->get_data();

		$this->assertSame( 'not_found', $data['results'][0]['result'] );
		$this->assertArrayNotHasKey( 'row_id', $data['results'][0] );
		$this->assertArrayNotHasKey( 'status', $data['results'][0] );
		$this->assertSame( 'waiting', GP::$translation->get( $translation->id )->status );
	}

	/**
	 * Copying a hidden original reveals neither its row nor its translation state.
	 */
	public function test_batch_copy_hidden_original_is_not_found() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Internal',
				'status'     => '+active',
				'priority'   => -2,
			)
		);
		$translation = $this->translation_of( $set, $original, array( 'status' => 'waiting' ) );
		$this->act_as_validator( $set );

		$data = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'copy-original',
				'ids'                => array( $original->id . '-', $translation->id ),
			)
		)->get_data();

		$this->assertSame( array( 'input' => $original->id . '-', 'result' => 'not_found' ), $data['results'][0] );
		$this->assertSame( array( 'input' => (string) $translation->id, 'result' => 'not_found' ), $data['results'][1] );
		$this->assertSame( 'waiting', GP::$translation->get( $translation->id )->status );
	}

	/**
	 * Unknown and malformed IDs are reported per ID.
	 */
	public function test_batch_reports_unknown_and_invalid_ids() {
		list( , $set ) = $this->write_set();

		$this->act_as_validator( $set );

		$data = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'approve',
				'ids'                => array( 999999, 'not-a-row-id' ),
			)
		)->get_data();

		$this->assertSame( 'not_found', $data['results'][0]['result'] );
		$this->assertSame( 'invalid', $data['results'][1]['result'] );
	}

	/**
	 * An approval blocked by translation errors is refused, the rest still runs.
	 */
	public function test_batch_reports_refused_approvals() {
		list( $project, $set ) = $this->write_set();

		$broken_original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello %s',
				'status'     => '+active',
			)
		);
		$good_original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Goodbye world',
				'status'     => '+active',
			)
		);

		$broken = $this->translation_of(
			$set,
			$broken_original,
			array(
				'status'        => 'waiting',
				'translation_0' => 'Hallo %1$s und %2$s',
			)
		);
		$good = $this->translation_of( $set, $good_original, array( 'status' => 'waiting', 'translation_0' => 'Auf Wiedersehen' ) );

		$this->act_as_validator( $set );

		$data = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'approve',
				'ids'                => array( $broken->id, $good->id ),
			)
		)->get_data();

		$this->assertSame( 'refused', $data['results'][0]['result'] );
		$this->assertSame( 'waiting', GP::$translation->get( $broken->id )->status );

		$this->assertSame( 'ok', $data['results'][1]['result'] );
		$this->assertSame( 'current', GP::$translation->get( $good->id )->status );
	}

	/**
	 * copy-original copies an untranslated original into a current translation.
	 */
	public function test_batch_copy_original_copies_untranslated_originals() {
		list( $project, $set ) = $this->write_set( 'de' );
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$this->act_as_validator( $set );

		$data = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'copy-original',
				'ids'                => array( $original->id . '-' ),
			)
		)->get_data();

		$this->assertSame( 'copied', $data['results'][0]['result'] );
		$this->assertSame( 'current', $data['results'][0]['status'] );

		$translation = GP::$translation->get( $data['results'][0]['translation_id'] );

		$this->assertSame( 'Hello world', $translation->translation_0 );
		$this->assertSame( 'current', $translation->status );
	}

	/**
	 * copy-original skips originals that already have a translation.
	 */
	public function test_batch_copy_original_skips_translated_originals() {
		list( $project, $set ) = $this->write_set();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		$this->translation_of( $set, $original, array( 'status' => 'current' ) );

		$this->act_as_validator( $set );

		$data = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'copy-original',
				'ids'                => array( $original->id . '-' ),
			)
		)->get_data();

		$this->assertSame( 'skipped', $data['results'][0]['result'] );
	}

	/**
	 * copy-original refuses to copy a translation that fails the blocking checks.
	 */
	public function test_batch_copy_original_reports_failed_copies() {
		list( $project, $set ) = $this->write_set();

		// The copy would carry the original's control character into the translation.
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello' . "\x01" . 'world',
				'status'     => '+active',
			)
		);

		$this->act_as_validator( $set );

		$data = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'copy-original',
				'ids'                => array( $original->id . '-' ),
			)
		)->get_data();

		$this->assertSame( 'failed', $data['results'][0]['result'] );
	}

	/**
	 * Sad path: anonymous callers may not batch.
	 */
	public function test_batch_requires_authentication() {
		$response = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => 1,
				'action'             => 'approve',
				'ids'                => array( 1 ),
			)
		);

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: the batch needs the approve right on the set.
	 */
	public function test_batch_forbids_users_without_the_right() {
		list( , $set ) = $this->write_set();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'approve',
				'ids'                => array( 1 ),
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown set is a 404.
	 */
	public function test_batch_unknown_set_returns_not_found() {
		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => 999999,
				'action'             => 'approve',
				'ids'                => array( 1 ),
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * Sad path: an unknown action is rejected.
	 */
	public function test_batch_rejects_an_unknown_action() {
		list( , $set ) = $this->write_set();

		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'set-priority',
				'ids'                => array( 1 ),
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: ids are required and may not be empty.
	 */
	public function test_batch_requires_ids() {
		list( , $set ) = $this->write_set();

		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'approve',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_missing_callback_param', $response );

		$response = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'approve',
				'ids'                => array(),
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * OPTIONS documents the batch arguments.
	 */
	public function test_batch_options_document_the_arguments() {
		$data = $this->dispatch( 'OPTIONS', '/translations/batch' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );

		foreach ( array( 'translation_set_id', 'action', 'ids' ) as $arg ) {
			$this->assertArrayHasKey( $arg, $data['endpoints'][0]['args'] );
		}
	}

	/**
	 * Creates a project with two sub-projects that each hold a set of the locale.
	 *
	 * @return array `[ plugin, dev set, stable set ]`.
	 */
	private function strings_project() {
		$plugin = $this->factory->project->create(
			array(
				'name'   => 'Plugin',
				'slug'   => 'plugin',
				'active' => 1,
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
	 * Creates an original with a translation of the given status in the set.
	 *
	 * @param GP_Translation_Set $set    The set.
	 * @param string             $status The translation status.
	 * @param array              $args   Extra arguments for the original.
	 * @return GP_Translation The translation.
	 */
	private function string_unit( $set, $status, $args = array() ) {
		$original = $this->factory->original->create(
			array(
				'project_id' => $set->project_id,
				'status'     => '+active',
				'singular'   => 'Source ' . rand_str(),
			) + $args
		);

		return $this->factory->translation->create(
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translation_0'      => 'Eine Uebersetzung',
				'status'             => $status,
			)
		);
	}

	/**
	 * The strings collection spans the project's own set and its sub-projects' sets.
	 */
	public function test_get_project_strings_spans_the_sub_projects() {
		list( $plugin, $dev, $stable ) = $this->strings_project();

		$this->string_unit( $dev, 'current' );
		$this->string_unit( $stable, 'current' );
		$this->string_unit( $stable, 'waiting' );

		// An original with no translation at all: its row is part of the `all` collection.
		$this->factory->original->create( array( 'project_id' => $stable->project_id, 'status' => '+active' ) );

		// Another locale's set never leaks in.
		$this->string_unit( $this->factory->translation_set->create( array( 'project_id' => $plugin->id, 'locale' => 'fr' ) ), 'current' );

		$response = $this->dispatch( 'GET', '/projects/' . $plugin->id . '/strings', array( 'locale' => 'de' ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( 4, (int) $response->get_headers()['X-WP-Total'] );

		$set_ids = wp_list_pluck( $response->get_data(), 'translation_set_id' );

		$this->assertContains( $dev->id, $set_ids );
		$this->assertCount( 3, array_keys( $set_ids, $stable->id ) );

		foreach ( $response->get_data() as $row ) {
			$this->assertArrayHasKey( 'original_id', $row );
			$this->assertArrayHasKey( 'singular', $row );
		}
	}

	/**
	 * An untranslated row carries the original and null translation fields.
	 */
	public function test_get_project_strings_untranslated_rows() {
		list( $plugin, , $stable ) = $this->strings_project();

		$original = $this->factory->original->create( array( 'project_id' => $stable->project_id, 'status' => '+active' ) );

		$response = $this->dispatch( 'GET', '/projects/' . $plugin->id . '/strings', array( 'locale' => 'de', 'filter' => 'untranslated' ) );

		$this->assertStatus( 200, $response );
		$this->assertCount( 1, $response->get_data() );

		$row = $response->get_data()[0];

		$this->assertSame( $original->id, $row['original_id'] );
		$this->assertSame( $stable->id, $row['translation_set_id'] );
		$this->assertNull( $row['id'] );
		$this->assertNull( $row['status'] );
		$this->assertNull( $row['user_id'] );
		$this->assertNull( $row['row_id'] );
		$this->assertNull( $row['date_added'] );
		$this->assertContains( null, $row['translations'], 'Untranslated forms are null.' );
	}

	/**
	 * A rejected or old translation does not make a string translated.
	 */
	public function test_get_project_strings_untranslated_ignores_rejected_and_old() {
		list( $plugin, , $stable ) = $this->strings_project();

		$this->string_unit( $stable, 'rejected' );
		$this->string_unit( $stable, 'old' );

		$response = $this->dispatch( 'GET', '/projects/' . $plugin->id . '/strings', array( 'locale' => 'de', 'filter' => 'untranslated' ) );

		$this->assertSame( 2, (int) $response->get_headers()['X-WP-Total'] );
		$this->assertNull( $response->get_data()[0]['id'] );
	}

	/**
	 * The translated, waiting and fuzzy filters list the rows of that status.
	 */
	public function test_get_project_strings_filters_by_status() {
		list( $plugin, $dev, $stable ) = $this->strings_project();

		$current = $this->string_unit( $dev, 'current' );
		$waiting = $this->string_unit( $stable, 'waiting' );
		$fuzzy   = $this->string_unit( $stable, 'fuzzy' );

		$translated = $this->dispatch( 'GET', '/projects/' . $plugin->id . '/strings', array( 'locale' => 'de', 'filter' => 'translated' ) );

		$this->assertSame( array( $current->id ), $this->ids( $translated ) );

		$waiting_rows = $this->dispatch( 'GET', '/projects/' . $plugin->id . '/strings', array( 'locale' => 'de', 'filter' => 'waiting' ) );

		$this->assertSame( array( $waiting->id ), $this->ids( $waiting_rows ) );

		$fuzzy_rows = $this->dispatch( 'GET', '/projects/' . $plugin->id . '/strings', array( 'locale' => 'de', 'filter' => 'fuzzy' ) );

		$this->assertSame( array( $fuzzy->id ), $this->ids( $fuzzy_rows ) );
	}

	/**
	 * The warnings filter lists the rows carrying warnings, like the editor's Warnings view.
	 */
	public function test_get_project_strings_filters_by_warnings() {
		list( $plugin, , $stable ) = $this->strings_project();

		$warned = $this->string_unit( $stable, 'current' );
		$this->string_unit( $stable, 'waiting' );

		global $wpdb;
		$wpdb->update(
			$wpdb->gp_translations,
			array( 'warnings' => maybe_serialize( array( 'placeholder_mismatch' => 'Missing placeholder' ) ) ),
			array( 'id' => $warned->id )
		);

		$response = $this->dispatch( 'GET', '/projects/' . $plugin->id . '/strings', array( 'locale' => 'de', 'filter' => 'warnings' ) );

		$this->assertSame( array( $warned->id ), $this->ids( $response ) );

		$row = $response->get_data()[0];

		$this->assertSame( 'current', $row['status'] );
		$this->assertIsArray( $row['warnings'] );
	}

	/**
	 * Addressing a sub-project narrows the collection to that sub-project's set.
	 */
	public function test_get_project_strings_scoped_to_a_child_project() {
		list( $plugin, $dev, $stable ) = $this->strings_project();

		$this->string_unit( $dev, 'current' );
		$this->string_unit( $stable, 'current' );

		$sub_project = GP::$project->get( $stable->project_id );

		$response = $this->dispatch( 'GET', '/projects/' . $sub_project->id . '/strings', array( 'locale' => 'de', 'filter' => 'translated' ) );

		$this->assertSame( array( $stable->id ), wp_list_pluck( $response->get_data(), 'translation_set_id' ) );
	}

	/**
	 * translation_set_id narrows the collection to the strings of that one set.
	 */
	public function test_get_project_strings_scoped_to_one_translation_set() {
		list( $plugin, $dev, $stable ) = $this->strings_project();

		$this->string_unit( $dev, 'current' );
		$this->string_unit( $stable, 'current' );
		$this->factory->original->create( array( 'project_id' => $stable->project_id, 'status' => '+active' ) );

		$response = $this->dispatch(
			'GET',
			'/projects/' . $plugin->id . '/strings',
			array(
				'locale'             => 'de',
				'filter'             => 'all',
				'translation_set_id' => $dev->id,
			)
		);

		$this->assertStatus( 200, $response );
		$this->assertSame( 1, (int) $response->get_headers()['X-WP-Total'] );
		$this->assertSame( array( $dev->id ), wp_list_pluck( $response->get_data(), 'translation_set_id' ) );

		// The narrowing works for the untranslated category too, and the row names the set.
		$untranslated = $this->dispatch(
			'GET',
			'/projects/' . $plugin->id . '/strings',
			array(
				'locale'             => 'de',
				'filter'             => 'untranslated',
				'translation_set_id' => $stable->id,
			)
		);

		$this->assertSame( array( $stable->id ), wp_list_pluck( $untranslated->get_data(), 'translation_set_id' ) );
	}

	/**
	 * Sad path: an unknown translation_set_id is a 404.
	 */
	public function test_get_project_strings_unknown_translation_set_returns_not_found() {
		list( $plugin, , ) = $this->strings_project();

		$response = $this->dispatch(
			'GET',
			'/projects/' . $plugin->id . '/strings',
			array(
				'locale'             => 'de',
				'translation_set_id' => 999999,
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * Sad path: a set outside the addressed project, or of another locale, is rejected.
	 */
	public function test_get_project_strings_rejects_a_set_outside_the_scope() {
		list( $plugin, , $stable ) = $this->strings_project();

		// A set of the same locale, but belonging to a project outside the tree.
		list( $outside_project, $outside_set ) = $this->write_set();

		$response = $this->dispatch(
			'GET',
			'/projects/' . $plugin->id . '/strings',
			array(
				'locale'             => 'de',
				'translation_set_id' => $outside_set->id,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );

		// A set of the tree, but of another locale.
		$french = $this->factory->translation_set->create( array( 'project_id' => $stable->project_id, 'locale' => 'fr', 'slug' => 'default' ) );

		$response = $this->dispatch(
			'GET',
			'/projects/' . $plugin->id . '/strings',
			array(
				'locale'             => 'de',
				'translation_set_id' => $french->id,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Hidden originals are only listed for writers of the addressed project.
	 */
	public function test_get_project_strings_hides_hidden_originals_from_strangers() {
		list( $plugin, , $stable ) = $this->strings_project();

		$this->string_unit( $stable, 'current' );
		$hidden = $this->string_unit( $stable, 'current', array( 'priority' => -2 ) );

		$anonymous = $this->dispatch( 'GET', '/projects/' . $plugin->id . '/strings', array( 'locale' => 'de', 'filter' => 'translated' ) );

		$this->assertNotContains( $hidden->id, $this->ids( $anonymous ) );

		$writer = $this->factory->user->create();
		GP::$permission->create(
			array(
				'user_id'     => $writer,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => (string) $plugin->id,
			)
		);
		wp_set_current_user( $writer );

		$private = $this->dispatch( 'GET', '/projects/' . $plugin->id . '/strings', array( 'locale' => 'de', 'filter' => 'translated' ) );

		$this->assertContains( $hidden->id, $this->ids( $private ) );
	}

	/**
	 * The rows are actionable: a waiting row can be approved, an untranslated row submitted.
	 */
	public function test_get_project_strings_rows_are_actionable() {
		list( $plugin, $dev, $stable ) = $this->strings_project();

		$this->string_unit( $dev, 'waiting' );
		$this->factory->original->create( array( 'project_id' => $stable->project_id, 'status' => '+active' ) );

		// One user with the approve right on both sub-project sets.
		$user_id = $this->factory->user->create();
		foreach ( array( $dev, $stable ) as $set ) {
			GP::$validator_permission->create(
				array(
					'user_id'     => $user_id,
					'action'      => 'approve',
					'project_id'  => $set->project_id,
					'locale_slug' => $set->locale,
					'set_slug'    => $set->slug,
				)
			);
		}
		wp_set_current_user( $user_id );

		$waiting_row = $this->dispatch( 'GET', '/projects/' . $plugin->id . '/strings', array( 'locale' => 'de', 'filter' => 'waiting' ) )->get_data()[0];
		$empty_row   = $this->dispatch( 'GET', '/projects/' . $plugin->id . '/strings', array( 'locale' => 'de', 'filter' => 'untranslated' ) )->get_data()[0];

		$approved = $this->dispatch( 'PATCH', '/translations/' . $waiting_row['id'], array( 'status' => 'current' ) );

		$this->assertStatus( 200, $approved );
		$this->assertSame( 'current', $approved->get_data()['status'] );

		$submitted = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $empty_row['original_id'],
				'translation_set_id' => $empty_row['translation_set_id'],
				'translations'       => array( 'Neu', 'Neu' ),
				'status'             => 'current',
			)
		);

		$this->assertStatus( 201, $submitted );
	}

	/**
	 * The Link header keeps the project's path and the request's filters.
	 */
	public function test_get_project_strings_sends_the_link_header() {
		list( $plugin, $dev, $stable ) = $this->strings_project();

		$this->string_unit( $dev, 'waiting' );
		$this->string_unit( $stable, 'waiting' );

		$response = $this->dispatch(
			'GET',
			'/projects/' . $plugin->id . '/strings',
			array(
				'locale'   => 'de',
				'filter'   => 'waiting',
				'per_page' => 1,
			)
		);
		$headers  = $response->get_headers();

		$link = $headers['Link'];

		$this->assertStringContainsString( '/projects/' . $plugin->id . '/strings?', $link );
		$this->assertStringContainsString( 'filter', $link );
		$this->assertStringContainsString( 'page=2', $link );
		$this->assertStringContainsString( 'rel="next"', $link );
		$this->assertStringContainsString( 'rel="last"', $link );
	}

	/**
	 * Sad path: an unknown project is a 404.
	 */
	public function test_get_project_strings_unknown_project_returns_not_found() {
		$response = $this->dispatch( 'GET', '/projects/999999/strings', array( 'locale' => 'de' ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * Sad path: an unknown locale argument is rejected.
	 */
	public function test_get_project_strings_unknown_locale_is_rejected() {
		list( $plugin, , ) = $this->strings_project();

		$response = $this->dispatch( 'GET', '/projects/' . $plugin->id . '/strings', array( 'locale' => 'zzz' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
		$this->assertArrayHasKey( 'locale', $response->get_data()['data']['params'] );
	}

	/**
	 * Sad path: a set slug the project tree does not have is a 404.
	 */
	public function test_get_project_strings_unknown_set_slug_returns_not_found() {
		list( $plugin, , ) = $this->strings_project();

		$response = $this->dispatch( 'GET', '/projects/' . $plugin->id . '/strings', array( 'locale' => 'de', 'set' => 'missing' ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * Sad path: an unknown filter value is rejected.
	 */
	public function test_get_project_strings_rejects_an_unknown_filter() {
		list( $plugin, , ) = $this->strings_project();

		$response = $this->dispatch( 'GET', '/projects/' . $plugin->id . '/strings', array( 'locale' => 'de', 'filter' => 'everywhere' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: page and offset together are rejected.
	 */
	public function test_get_project_strings_rejects_page_and_offset_together() {
		list( $plugin, , ) = $this->strings_project();

		$response = $this->dispatch(
			'GET',
			'/projects/' . $plugin->id . '/strings',
			array(
				'locale' => 'de',
				'page'   => 1,
				'offset' => 1,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_pagination', $response );
	}

	/**
	 * Sad path: only GET is supported.
	 */
	public function test_get_project_strings_unsupported_method_returns_rest_no_route() {
		list( $plugin, , ) = $this->strings_project();

		$response = $this->dispatch( 'POST', '/projects/' . $plugin->id . '/strings', array( 'locale' => 'de' ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * OPTIONS documents the strings arguments.
	 */
	public function test_get_project_strings_options_document_the_arguments() {
		$data = $this->dispatch( 'OPTIONS', '/projects/1/strings' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );

		foreach ( array( 'id', 'locale', 'set', 'filter', 'page', 'per_page', 'offset' ) as $arg ) {
			$this->assertArrayHasKey( $arg, $data['endpoints'][0]['args'] );
		}

		$this->assertSame( GP_REST_Translations_Controller::STRINGS_FILTERS, $data['endpoints'][0]['args']['filter']['enum'] );
	}

	/**
	 * Creates an active original in a project.
	 *
	 * @param GP_Project $project The project.
	 * @param array      $args    Extra arguments.
	 * @return GP_Original The original.
	 */
	private function original_in( $project, $args = array() ) {
		return $this->factory->original->create(
			$args + array(
				'project_id' => $project->id,
				'singular'   => 'Source ' . rand_str(),
				'status'     => '+active',
			)
		);
	}

	/**
	 * Returns the targets of a Link header keyed by relation.
	 *
	 * @param string $link The Link header.
	 * @return string[] URLs by `rel`.
	 */
	private function parse_link_header( $link ) {
		preg_match_all( '/<([^>]+)>;\s*rel="(\w+)"/', $link, $matches, PREG_SET_ORDER );

		$urls = array();
		foreach ( $matches as $match ) {
			$urls[ $match[2] ] = $match[1];
		}

		return $urls;
	}

	/**
	 * The collection with a term filter returns the rows together with the matching total,
	 * which guards the LIMIT/OFFSET query against re-preparing the LIKE fragment.
	 */
	public function test_get_items_term_filter_returns_rows_with_a_matching_total() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$this->make_translation( $set, array( 'translation_0' => 'Hallo Welt' ) );
		$this->make_translation( $set, array( 'translation_0' => 'Hallo Erde' ) );
		$this->make_translation( $set, array( 'translation_0' => 'Tschuess' ) );

		$response = $this->dispatch(
			'GET',
			'/translations',
			array(
				'translation_set_id' => $set->id,
				'term'               => 'Hallo',
			)
		);
		$headers  = $response->get_headers();

		$this->assertStatus( 200, $response );
		$this->assertCount( 2, $response->get_data() );
		$this->assertSame( 2, (int) $headers['X-WP-Total'] );
	}

	/**
	 * Every user summary has exactly these keys.
	 *
	 * @return string[] The keys.
	 */
	private function user_summary_keys() {
		return array( 'id', 'user_login', 'display_name', 'user_nicename' );
	}

	/**
	 * The user summary key set is pinned on every endpoint that serialises a user.
	 */
	public function test_user_summary_keys_are_pinned_on_every_endpoint() {
		$expected = $this->user_summary_keys();

		list( $project, $set ) = $this->write_set();
		$author                = $this->factory->user->create();

		$original = $this->original_in( $project );
		$existing = $this->translation_of( $set, $original, array( 'status' => 'waiting', 'user_id' => $author ) );

		// Item GET.
		$item = $this->dispatch( 'GET', '/translations/' . $existing->id )->get_data();
		$this->assertSame( $expected, array_keys( $item['user'] ) );

		// Collection GET.
		$items = $this->dispatch( 'GET', '/translations', array( 'translation_set_id' => $set->id ) )->get_data();
		$this->assertSame( $expected, array_keys( $items[0]['user'] ) );

		// Project strings rows.
		$rows = $this->dispatch( 'GET', '/projects/' . $project->id . '/strings', array( 'locale' => 'de', 'filter' => 'waiting' ) )->get_data();
		$this->assertSame( $expected, array_keys( $rows[0]['user'] ) );

		// POST response.
		$other = $this->original_in( $project );
		wp_set_current_user( $author );
		$created = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $other->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Hallo' ),
			)
		);
		$this->assertStatus( 201, $created );
		$this->assertSame( $expected, array_keys( $created->get_data()['user'] ) );

		// PATCH response, with a last-modified user set by the validator.
		$this->act_as_validator( $set );
		$patched = $this->dispatch( 'PATCH', '/translations/' . $existing->id, array( 'status' => 'current' ) );
		$this->assertStatus( 200, $patched );
		$this->assertSame( $expected, array_keys( $patched->get_data()['user'] ) );
		$this->assertSame( $expected, array_keys( $patched->get_data()['user_last_modified'] ) );
	}

	/**
	 * Serialising a collection loads its authors with one users query, not one per row.
	 */
	public function test_get_items_warms_the_user_cache_for_the_collection() {
		global $wpdb;

		$set   = $this->factory->translation_set->create_with_project_and_locale();
		$users = array();

		for ( $i = 0; $i < 3; $i++ ) {
			$users[] = $this->factory->user->create();
			$this->make_translation( $set, array( 'user_id' => $users[ $i ] ) );
		}

		foreach ( $users as $user_id ) {
			clean_user_cache( $user_id );
		}

		$queries = 0;
		$counter = function ( $query ) use ( &$queries, $wpdb ) {
			if ( false !== strpos( $query, "FROM {$wpdb->users}" ) ) {
				++$queries;
			}

			return $query;
		};

		add_filter( 'query', $counter );
		$response = $this->dispatch( 'GET', '/translations', array( 'translation_set_id' => $set->id ) );
		remove_filter( 'query', $counter );

		$this->assertStatus( 200, $response );
		$this->assertCount( 3, $response->get_data() );
		$this->assertLessThanOrEqual( 1, $queries );
	}

	/**
	 * The pagination links keep the value of every filter, on each relation.
	 */
	public function test_get_items_link_header_preserves_filter_values() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		for ( $i = 0; $i < 3; $i++ ) {
			$this->make_translation( $set, array( 'status' => 'current', 'translation_0' => 'Hallo ' . $i ) );
		}

		$response = $this->dispatch(
			'GET',
			'/translations',
			array(
				'translation_set_id' => $set->id,
				'status'             => 'current',
				'term'               => 'Hallo',
				'per_page'           => 1,
				'page'               => 2,
			)
		);

		$this->assertStatus( 200, $response );

		$urls = $this->parse_link_header( $response->get_headers()['Link'] );

		$this->assertSame( array( 'first', 'prev', 'next', 'last' ), array_values( array_intersect( array( 'first', 'prev', 'next', 'last' ), array_keys( $urls ) ) ) );

		foreach ( $urls as $rel => $url ) {
			$query = array();
			wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

			$this->assertSame( 'current', $query['status'], "status is kept in $rel" );
			$this->assertSame( 'Hallo', $query['term'], "term is kept in $rel" );
			$this->assertSame( (string) $set->id, (string) $query['translation_set_id'], "set is kept in $rel" );
		}
	}

	/**
	 * Offset pagination sends no Link header.
	 */
	public function test_get_items_offset_pagination_sends_no_link_header() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		for ( $i = 0; $i < 3; $i++ ) {
			$this->make_translation( $set );
		}

		$response = $this->dispatch(
			'GET',
			'/translations',
			array(
				'translation_set_id' => $set->id,
				'per_page'           => 1,
				'offset'             => 1,
			)
		);

		$this->assertStatus( 200, $response );
		$this->assertArrayNotHasKey( 'Link', $response->get_headers() );
		$this->assertArrayHasKey( 'X-WP-Total', $response->get_headers() );
	}

	/**
	 * The project strings Link header keeps the filter values too.
	 */
	public function test_get_project_strings_link_header_preserves_filter_values() {
		list( $plugin, $dev, $stable ) = $this->strings_project();

		$this->string_unit( $dev, 'waiting' );
		$this->string_unit( $stable, 'waiting' );

		$response = $this->dispatch(
			'GET',
			'/projects/' . $plugin->id . '/strings',
			array(
				'locale'   => 'de',
				'filter'   => 'waiting',
				'per_page' => 1,
			)
		);

		$urls = $this->parse_link_header( $response->get_headers()['Link'] );

		$this->assertArrayHasKey( 'next', $urls );

		$query = array();
		wp_parse_str( (string) wp_parse_url( $urls['next'], PHP_URL_QUERY ), $query );

		$this->assertSame( 'waiting', $query['filter'] );
		$this->assertSame( 'de', $query['locale'] );
	}

	/**
	 * A row without a translation has no self link, since there is nothing to address.
	 */
	public function test_get_project_strings_untranslated_rows_have_no_self_link() {
		list( $plugin, $dev ) = $this->strings_project();

		$this->original_in( GP::$project->get( $dev->project_id ) );

		$response = $this->dispatch( 'GET', '/projects/' . $plugin->id . '/strings', array( 'locale' => 'de', 'filter' => 'untranslated' ) );
		$rows     = $response->get_data();

		$this->assertCount( 1, $rows );
		$this->assertNull( $rows[0]['id'] );
		$this->assertArrayNotHasKey( 'self', $rows[0]['_links'] );
		$this->assertArrayHasKey( 'collection', $rows[0]['_links'] );
		$this->assertArrayHasKey( 'original', $rows[0]['_links'] );
	}

	/**
	 * A hidden original of another project answers 404 exactly like a missing one.
	 */
	public function test_post_item_hidden_original_of_another_project_is_not_found() {
		list( , $set ) = $this->write_set();

		$other_project = $this->factory->project->create();
		$hidden        = $this->original_in( $other_project, array( 'priority' => -2 ) );

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $hidden->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Geheim' ),
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_original_not_found', $response );

		$missing = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => 999999,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Geheim' ),
			)
		);

		$this->assertSame( $missing->get_status(), $response->get_status() );
		$this->assertSame( $missing->as_error()->get_error_message(), $response->as_error()->get_error_message() );
	}

	/**
	 * A visible original of another project is still a 400.
	 */
	public function test_post_item_visible_original_of_another_project_stays_a_bad_request() {
		list( , $set ) = $this->write_set();

		$visible = $this->original_in( $this->factory->project->create() );

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $visible->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Irgendwo' ),
			)
		);

		$this->assertStatus( 400, $response );
	}

	/**
	 * Sad path: a translation identical to a fuzzy one is a conflict.
	 */
	public function test_post_item_rejects_identical_fuzzy_translations() {
		list( $project, $set ) = $this->write_set();
		$original              = $this->original_in( $project );

		$this->translation_of( $set, $original, array( 'status' => 'fuzzy', 'translation_0' => 'Hallo Welt' ) );

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translations',
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translations'       => array( 'Hallo Welt' ),
			)
		);

		$this->assertStatus( 409, $response );
		$this->assertErrorCode( 'glotpress_duplicate_translation', $response );
	}

	/**
	 * The author of a waiting suggestion may re-flag it as fuzzy, as the legacy gate allows.
	 */
	public function test_patch_item_allows_the_author_to_flag_their_waiting_suggestion_fuzzy() {
		list( $project, $set ) = $this->write_set();
		$original              = $this->original_in( $project );
		$author                = $this->factory->user->create();

		$translation = $this->translation_of( $set, $original, array( 'status' => 'waiting', 'user_id' => $author ) );

		wp_set_current_user( $author );

		$response = $this->dispatch( 'PATCH', '/translations/' . $translation->id, array( 'status' => 'fuzzy' ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( 'fuzzy', $response->get_data()['status'] );
	}

	/**
	 * Sad path: a translation of a hidden original cannot be patched by a stranger.
	 */
	public function test_patch_item_hidden_translation_returns_not_found_for_strangers() {
		list( $project, $set ) = $this->write_set();
		$original              = $this->original_in( $project, array( 'priority' => -2 ) );
		$author                = $this->factory->user->create();

		$translation = $this->translation_of( $set, $original, array( 'status' => 'waiting', 'user_id' => $author ) );

		wp_set_current_user( $author );

		$response = $this->dispatch( 'PATCH', '/translations/' . $translation->id, array( 'status' => 'rejected' ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_not_found', $response );
		$this->assertSame( 'waiting', GP::$translation->get( $translation->id )->status );
	}

	/**
	 * Sad path: the warnings of a hidden original's translation cannot be discarded by a stranger.
	 */
	public function test_delete_warning_hidden_translation_returns_not_found_for_strangers() {
		list( $project, $set ) = $this->write_set();
		$original              = $this->original_in( $project, array( 'priority' => -2 ) );
		$author                = $this->factory->user->create();

		$translation = $this->warned_translation( $set, $original, array( 0 => array( 'placeholders' => 'Missing' ) ), $author );

		wp_set_current_user( $author );

		$response = $this->dispatch( 'DELETE', '/translations/' . $translation->id . '/warnings/placeholders' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_not_found', $response );
	}

	/**
	 * Sad path: an anonymous status change with an invalid status is never accepted.
	 *
	 * WordPress validates the arguments before it runs the permission callback, so over HTTP
	 * the invalid status answers 400 first.
	 */
	public function test_patch_item_with_an_invalid_status_is_refused_for_anonymous_callers() {
		$set         = $this->factory->translation_set->create_with_project_and_locale();
		$translation = $this->make_translation( $set );

		$response = $this->dispatch( 'PATCH', '/translations/' . $translation->id, array( 'status' => 'old' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
		$this->assertNotSame( 'old', GP::$translation->get( $translation->id )->status );
	}

	/**
	 * The permission callback checks authentication before it looks at the status.
	 */
	public function test_check_update_permission_requires_authentication_for_an_invalid_status() {
		$controller = new GP_REST_Translations_Controller();
		$request    = new WP_REST_Request( 'PATCH', '/' . GP_REST_NAMESPACE . '/translations/1' );

		$request->set_param( 'id', 1 );
		$request->set_param( 'status', 'old' );

		$result = $controller->check_update_permission( $request );

		$this->assertWPError( $result );
		$this->assertSame( 'rest_forbidden', $result->get_error_code() );
		$this->assertSame( 401, $result->get_error_data()['status'] );
	}

	/**
	 * Sad path: more than 100 IDs in a batch are rejected.
	 */
	public function test_batch_rejects_more_than_one_hundred_ids() {
		list( , $set ) = $this->write_set();

		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'approve',
				'ids'                => range( 1, 101 ),
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );

		$ok = $this->dispatch(
			'POST',
			'/translations/batch',
			array(
				'translation_set_id' => $set->id,
				'action'             => 'approve',
				'ids'                => range( 1, 100 ),
			)
		);

		$this->assertStatus( 200, $ok );
	}

	/**
	 * The status endpoint documents the refused `translations` argument as a list of strings.
	 */
	public function test_patch_options_document_the_translations_argument_items() {
		$data = $this->dispatch( 'OPTIONS', '/translations/1' )->get_data();

		foreach ( $data['endpoints'] as $endpoint ) {
			if ( in_array( 'PATCH', $endpoint['methods'], true ) ) {
				$this->assertSame( array( 'type' => 'string' ), $endpoint['args']['translations']['items'] );
				return;
			}
		}

		$this->fail( 'No PATCH endpoint documented.' );
	}
}
