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
		$response = $this->dispatch( 'POST', '/translations' );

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
}
