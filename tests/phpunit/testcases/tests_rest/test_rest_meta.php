<?php
/**
 * Tests for the REST API object meta endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Meta_Controller
 */
class GP_Test_REST_Meta_Controller extends GP_UnitTestCase_REST {

	/**
	 * Creates one object of every type, all belonging to one project.
	 *
	 * @return array The created objects, keyed by type.
	 */
	private function bundle() {
		$project = $this->factory->project->create( array( 'active' => 1 ) );
		$set      = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);
		$original    = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'status'     => '+active',
			)
		);
		$translation = $this->factory->translation->create(
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translation_0'      => 'Hallo',
			)
		);
		$glossary    = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );
		$entry       = GP::$glossary_entry->create_and_select(
			array(
				'glossary_id'    => $glossary->id,
				'term'           => 'welt',
				'part_of_speech' => 'noun',
				'translation'    => 'Welt',
				'last_edited_by' => 1,
			)
		);

		return compact( 'project', 'set', 'original', 'translation', 'glossary', 'entry' );
	}

	/**
	 * Creates a user and makes them the current one.
	 *
	 * @param int $user_id Optional. User ID. Default 0, which logs out.
	 * @return int The user ID.
	 */
	private function act_as( $user_id = 0 ) {
		wp_set_current_user( $user_id );
		return $user_id;
	}

	/**
	 * The map of an object's meta is returned.
	 */
	public function test_get_items_returns_the_meta_map() {
		$bundle = $this->bundle();

		gp_update_meta( $bundle['project']->id, 'deadline', '2026-01-31', 'project' );
		gp_update_meta( $bundle['project']->id, 'owner', 'team-a', 'project' );

		$response = $this->dispatch(
			'GET',
			'/meta',
			array(
				'object_type' => 'project',
				'object_id'   => $bundle['project']->id,
			)
		);

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( '2026-01-31', $data->deadline );
		$this->assertSame( 'team-a', $data->owner );
	}

	/**
	 * An object without meta is an empty map, not a missing one.
	 */
	public function test_get_items_returns_an_empty_object_without_meta() {
		$bundle = $this->bundle();

		$response = $this->dispatch(
			'GET',
			'/meta',
			array(
				'object_type' => 'project',
				'object_id'   => $bundle['project']->id,
			)
		);

		$this->assertStatus( 200, $response );
		$this->assertInstanceOf( 'stdClass', $response->get_data() );
		$this->assertSame( array(), (array) $response->get_data() );
	}

	/**
	 * Every documented object type is served.
	 */
	public function test_get_items_serves_every_object_type() {
		$bundle = $this->bundle();

		$ids = array(
			'project'         => $bundle['project']->id,
			'original'        => $bundle['original']->id,
			'translation'     => $bundle['translation']->id,
			'translation_set' => $bundle['set']->id,
			'glossary'        => $bundle['glossary']->id,
			'glossary_entry'  => $bundle['entry']->id,
		);

		foreach ( $ids as $type => $id ) {
			gp_update_meta( $id, 'note', $type, $type );

			$data = $this->dispatch(
				'GET',
				'/meta',
				array(
					'object_type' => $type,
					'object_id'   => $id,
				)
			)->get_data();

			$this->assertSame( $type, $data->note, "The meta of a {$type} is returned." );
		}
	}

	/**
	 * Sad path: the meta of a hidden original is not disclosed to anonymous callers.
	 */
	public function test_get_items_hidden_original_meta_returns_not_found() {
		$original = $this->factory->original->create( array( 'priority' => -2 ) );

		gp_update_meta( $original->id, 'note', 'secret', 'original' );

		$response = $this->dispatch(
			'GET',
			'/meta',
			array(
				'object_type' => 'original',
				'object_id'   => $original->id,
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_original_not_found', $response );
	}

	/**
	 * The meta of a hidden original is visible to writers.
	 */
	public function test_get_items_hidden_original_meta_is_visible_to_writers() {
		$original = $this->factory->original->create( array( 'priority' => -2 ) );

		gp_update_meta( $original->id, 'note', 'secret', 'original' );

		$this->act_as( $this->factory->user->create_admin() );

		$data = $this->dispatch(
			'GET',
			'/meta',
			array(
				'object_type' => 'original',
				'object_id'   => $original->id,
			)
		)->get_data();

		$this->assertSame( 'secret', $data->note );
	}

	/**
	 * Sad path: the meta of a translation of a hidden original is not disclosed.
	 */
	public function test_get_items_hidden_translation_meta_returns_not_found() {
		$original = $this->factory->original->create( array( 'priority' => -2 ) );
		$set      = $this->factory->translation_set->create();

		$translation = $this->factory->translation->create(
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translation_0'      => 'Hallo',
			)
		);

		gp_update_meta( $translation->id, 'note', 'secret', 'translation' );

		$response = $this->dispatch(
			'GET',
			'/meta',
			array(
				'object_type' => 'translation',
				'object_id'   => $translation->id,
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_not_found', $response );
	}

	/**
	 * Sad path: an unknown object is a 404 with the type's own code.
	 */
	public function test_get_items_unknown_object_returns_not_found() {
		$response = $this->dispatch(
			'GET',
			'/meta',
			array(
				'object_type' => 'project',
				'object_id'   => 999999,
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * Sad path: object_type is required.
	 */
	public function test_get_items_missing_object_type_returns_missing_param() {
		$response = $this->dispatch( 'GET', '/meta', array( 'object_id' => 1 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_missing_callback_param', $response );
	}

	/**
	 * Sad path: object_id is required.
	 */
	public function test_get_items_missing_object_id_returns_missing_param() {
		$response = $this->dispatch( 'GET', '/meta', array( 'object_type' => 'project' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_missing_callback_param', $response );
	}

	/**
	 * Sad path: an object type GlotPress does not define is rejected.
	 */
	public function test_get_items_rejects_unknown_object_type() {
		$response = $this->dispatch(
			'GET',
			'/meta',
			array(
				'object_type' => 'banana',
				'object_id'   => 1,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: object_id 0 is rejected.
	 */
	public function test_get_items_rejects_zero_object_id() {
		$response = $this->dispatch(
			'GET',
			'/meta',
			array(
				'object_type' => 'project',
				'object_id'   => 0,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * A meta value is stored and echoed back.
	 */
	public function test_put_item_stores_a_value() {
		$bundle = $this->bundle();

		$this->act_as( $this->factory->user->create_admin() );

		$response = $this->dispatch(
			'PUT',
			'/meta',
			array(
				'object_type' => 'project',
				'object_id'   => $bundle['project']->id,
				'key'         => 'deadline',
				'value'       => '2026-01-31',
			)
		);

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( 'deadline', $data['key'] );
		$this->assertSame( '2026-01-31', $data['value'] );
		$this->assertSame( '2026-01-31', gp_get_meta( 'project', $bundle['project']->id, 'deadline' ) );
	}

	/**
	 * Storing the same key again replaces the value.
	 */
	public function test_put_item_updates_an_existing_value() {
		$bundle = $this->bundle();

		gp_update_meta( $bundle['project']->id, 'deadline', '2026-01-31', 'project' );

		$this->act_as( $this->factory->user->create_admin() );

		$response = $this->dispatch(
			'PUT',
			'/meta',
			array(
				'object_type' => 'project',
				'object_id'   => $bundle['project']->id,
				'key'         => 'deadline',
				'value'       => '2026-02-28',
			)
		);

		$this->assertStatus( 200, $response );
		$this->assertSame( '2026-02-28', gp_get_meta( 'project', $bundle['project']->id, 'deadline' ) );
	}

	/**
	 * The key is sanitized as the PHP meta API sanitizes it.
	 */
	public function test_put_item_sanitizes_the_key() {
		$bundle = $this->bundle();

		$this->act_as( $this->factory->user->create_admin() );

		$response = $this->dispatch(
			'PUT',
			'/meta',
			array(
				'object_type' => 'project',
				'object_id'   => $bundle['project']->id,
				'key'         => ' dead line! ',
				'value'       => 'soon',
			)
		);

		$this->assertStatus( 200, $response );
		$this->assertSame( 'deadline', $response->get_data()['key'] );
		$this->assertSame( 'soon', gp_get_meta( 'project', $bundle['project']->id, 'deadline' ) );
	}

	/**
	 * Project writers may store meta for their project and its objects.
	 */
	public function test_put_item_allows_project_writers_for_project_scoped_types() {
		$bundle = $this->bundle();

		$writer = $this->factory->user->create();
		GP::$permission->create(
			array(
				'user_id'     => $writer,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => $bundle['project']->id,
			)
		);
		$this->act_as( $writer );

		$writes = array(
			'project'         => $bundle['project']->id,
			'original'        => $bundle['original']->id,
			'translation'     => $bundle['translation']->id,
			'translation_set' => $bundle['set']->id,
		);

		foreach ( $writes as $type => $id ) {
			$response = $this->dispatch(
				'PUT',
				'/meta',
				array(
					'object_type' => $type,
					'object_id'   => $id,
					'key'         => 'note',
					'value'       => 'ok',
				)
			);

			$this->assertStatus( 200, $response, "A project writer may store meta for a {$type}." );
		}
	}

	/**
	 * Validators may store meta for glossaries and glossary entries.
	 */
	public function test_put_item_allows_validators_for_glossary_types() {
		$bundle = $this->bundle();

		$validator = $this->factory->user->create();
		GP::$validator_permission->create(
			array(
				'user_id'     => $validator,
				'action'      => 'approve',
				'project_id'  => $bundle['project']->id,
				'locale_slug' => $bundle['set']->locale,
				'set_slug'    => $bundle['set']->slug,
			)
		);
		$this->act_as( $validator );

		foreach ( array( 'glossary' => $bundle['glossary']->id, 'glossary_entry' => $bundle['entry']->id ) as $type => $id ) {
			$response = $this->dispatch(
				'PUT',
				'/meta',
				array(
					'object_type' => $type,
					'object_id'   => $id,
					'key'         => 'note',
					'value'       => 'ok',
				)
			);

			$this->assertStatus( 200, $response, "A validator may store meta for a {$type}." );
		}
	}

	/**
	 * Sad path: anonymous callers may not store meta.
	 */
	public function test_put_item_requires_authentication() {
		$bundle = $this->bundle();

		$this->act_as( 0 );

		$response = $this->dispatch(
			'PUT',
			'/meta',
			array(
				'object_type' => 'project',
				'object_id'   => $bundle['project']->id,
				'key'         => 'note',
				'value'       => 'no',
			)
		);

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: an authenticated caller without the right is forbidden.
	 */
	public function test_put_item_forbids_users_without_the_permission() {
		$bundle = $this->bundle();

		$this->act_as( $this->factory->user->create() );

		$response = $this->dispatch(
			'PUT',
			'/meta',
			array(
				'object_type' => 'project',
				'object_id'   => $bundle['project']->id,
				'key'         => 'note',
				'value'       => 'no',
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: a validator of one set is not a writer of the project.
	 */
	public function test_put_item_forbids_validators_for_project_scoped_types() {
		$bundle = $this->bundle();

		$validator = $this->factory->user->create();
		GP::$validator_permission->create(
			array(
				'user_id'     => $validator,
				'action'      => 'approve',
				'project_id'  => $bundle['project']->id,
				'locale_slug' => $bundle['set']->locale,
				'set_slug'    => $bundle['set']->slug,
			)
		);
		$this->act_as( $validator );

		$response = $this->dispatch(
			'PUT',
			'/meta',
			array(
				'object_type' => 'project',
				'object_id'   => $bundle['project']->id,
				'key'         => 'note',
				'value'       => 'no',
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: a hidden original is a 404 for a caller who cannot write.
	 */
	public function test_put_item_hidden_original_is_not_found_for_strangers() {
		$original = $this->factory->original->create( array( 'priority' => -2 ) );

		$this->act_as( $this->factory->user->create() );

		$response = $this->dispatch(
			'PUT',
			'/meta',
			array(
				'object_type' => 'original',
				'object_id'   => $original->id,
				'key'         => 'note',
				'value'       => 'no',
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_original_not_found', $response );
	}

	/**
	 * Sad path: an unknown object is a 404 for a permitted caller too.
	 */
	public function test_put_item_unknown_object_returns_not_found() {
		$this->act_as( $this->factory->user->create_admin() );

		$response = $this->dispatch(
			'PUT',
			'/meta',
			array(
				'object_type' => 'project',
				'object_id'   => 999999,
				'key'         => 'note',
				'value'       => 'no',
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * Sad path: key is required.
	 */
	public function test_put_item_missing_key_returns_missing_param() {
		$bundle = $this->bundle();

		$this->act_as( $this->factory->user->create_admin() );

		$response = $this->dispatch(
			'PUT',
			'/meta',
			array(
				'object_type' => 'project',
				'object_id'   => $bundle['project']->id,
				'value'       => 'no key',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_missing_callback_param', $response );
	}

	/**
	 * Sad path: value is required.
	 */
	public function test_put_item_missing_value_returns_missing_param() {
		$bundle = $this->bundle();

		$this->act_as( $this->factory->user->create_admin() );

		$response = $this->dispatch(
			'PUT',
			'/meta',
			array(
				'object_type' => 'project',
				'object_id'   => $bundle['project']->id,
				'key'         => 'note',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_missing_callback_param', $response );
	}

	/**
	 * Sad path: only scalar values are accepted.
	 */
	public function test_put_item_rejects_non_scalar_values() {
		$bundle = $this->bundle();

		$this->act_as( $this->factory->user->create_admin() );

		$response = $this->dispatch(
			'PUT',
			'/meta',
			array(
				'object_type' => 'project',
				'object_id'   => $bundle['project']->id,
				'key'         => 'note',
				'value'       => array( 1, 2, 3 ),
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: a key without usable characters is rejected, not stored under an empty key.
	 */
	public function test_put_item_rejects_a_key_without_usable_characters() {
		$bundle = $this->bundle();

		$this->act_as( $this->factory->user->create_admin() );

		$response = $this->dispatch(
			'PUT',
			'/meta',
			array(
				'object_type' => 'project',
				'object_id'   => $bundle['project']->id,
				'key'         => '!!!',
				'value'       => 'no',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: only PUT is supported for writing.
	 */
	public function test_unsupported_method_returns_rest_no_route() {
		$bundle = $this->bundle();

		$this->act_as( $this->factory->user->create_admin() );

		$response = $this->dispatch( 'POST', '/meta', array( 'object_type' => 'project', 'object_id' => $bundle['project']->id ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * OPTIONS documents the arguments of both endpoints.
	 */
	public function test_options_documents_the_schema() {
		$data = $this->dispatch( 'OPTIONS', '/meta' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertSame( 'glotpress_meta', $data['schema']['title'] );

		$methods = array();
		foreach ( $data['endpoints'] as $endpoint ) {
			foreach ( $endpoint['methods'] as $method ) {
				$methods[ $method ] = $endpoint;
			}
		}

		$this->assertArrayHasKey( 'GET', $methods );
		$this->assertArrayHasKey( 'PUT', $methods );

		foreach ( array( 'object_type', 'object_id' ) as $arg ) {
			$this->assertArrayHasKey( $arg, $methods['GET']['args'] );
			$this->assertArrayHasKey( $arg, $methods['PUT']['args'] );
		}

		$this->assertArrayHasKey( 'key', $methods['PUT']['args'] );
		$this->assertArrayHasKey( 'value', $methods['PUT']['args'] );
	}
}
