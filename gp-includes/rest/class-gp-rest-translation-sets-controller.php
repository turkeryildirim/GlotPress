<?php
/**
 * GlotPress REST API translation sets controller.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Handles the read-only translation set endpoints.
 *
 * @since 4.2.0
 */
class GP_REST_Translation_Sets_Controller extends GP_REST_Controller {

	/**
	 * The base path of the resource.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	protected $rest_base = 'translation-sets';

	/**
	 * Registers the routes.
	 *
	 * @since 4.2.0
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => '__return_true',
					'args'                => $this->get_collection_params(),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'check_create_permission' ),
					'args'                => $this->get_create_params(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/batch',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'batch_items' ),
					'permission_callback' => array( $this, 'check_batch_permission' ),
					'args'                => $this->get_batch_params(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'id' => array(
							'description' => __( 'Unique identifier for the translation set.', 'glotpress' ),
							'type'        => 'integer',
							'required'    => true,
						),
					),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'check_update_permission' ),
					'args'                => $this->get_update_params(),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'check_delete_permission' ),
					'args'                => array(
						'id' => array(
							'description' => __( 'Unique identifier for the translation set.', 'glotpress' ),
							'type'        => 'integer',
							'required'    => true,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Retrieves the collection parameters.
	 *
	 * @since 4.2.0
	 *
	 * @return array Collection parameters.
	 */
	public function get_collection_params() {
		$params = parent::get_collection_params();

		$params['project_id'] = array(
			'description'       => __( 'Limit results to the translation sets of a project.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 1,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['locale'] = array(
			'description'       => __( 'Limit results to translation sets in this locale.', 'glotpress' ),
			'type'              => 'string',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['slug'] = array(
			'description'       => __( 'Limit results to translation sets with this slug.', 'glotpress' ),
			'type'              => 'string',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		return $params;
	}

	/**
	 * Returns the translation sets.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_items( $request ) {
		$pagination = $this->get_pagination( $request );
		if ( is_wp_error( $pagination ) ) {
			return $pagination;
		}

		$locale = $request->get_param( 'locale' );
		if ( null !== $locale && ! GP_Locales::by_slug( $locale ) ) {
			return $this->invalid_locale_error();
		}

		$where = $this->build_where( $request );

		global $wpdb;

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->gp_translation_sets} WHERE 1=1 {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		$sets = GP::$translation_set->many(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM {$wpdb->gp_translation_sets} WHERE 1=1 {$where} ORDER BY project_id ASC, name ASC, id ASC LIMIT %d OFFSET %d",
				$pagination['per_page'],
				$pagination['offset']
			)
		);

		$data = array();
		foreach ( $sets as $set ) {
			$data[] = $this->prepare_response_for_collection(
				$this->prepare_item_for_response( $set, $request )
			);
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers( $response, $total, $pagination, $request );
	}

	/**
	 * Returns a single translation set.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_item( $request ) {
		$set = $this->get_set( (int) $request->get_param( 'id' ) );

		if ( ! $set ) {
			return $this->not_found_error(
				'translation_set',
				__( 'Invalid translation set ID.', 'glotpress' )
			);
		}

		return rest_ensure_response( $this->prepare_item_for_response( $set, $request ) );
	}

	/**
	 * Fetches a translation set by ID.
	 *
	 * @since 4.2.0
	 *
	 * @param int $id The set ID.
	 * @return GP_Translation_Set|false The set, or false when it does not exist.
	 */
	protected function get_set( $id ) {
		return $id > 0 ? GP::$translation_set->get( $id ) : false;
	}

	/**
	 * Retrieves the arguments of the create endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_create_params() {
		return array(
			'project_id' => array(
				'description'       => __( 'Project the set belongs to.', 'glotpress' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'locale'     => array(
				'description'       => __( 'Locale of the set.', 'glotpress' ),
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => array( $this, 'validate_locale' ),
			),
			'name'       => array(
				'description'       => __( 'Name of the set. Defaults to the locale\'s English name.', 'glotpress' ),
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'slug'       => array(
				'description'       => __( 'Slug of the set.', 'glotpress' ),
				'type'              => 'string',
				'default'           => 'default',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Retrieves the arguments of the update endpoint.
	 *
	 * Only the sent keys change; the set's project and locale are fixed, like the plan's
	 * argument list.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_update_params() {
		return array(
			'id'   => array(
				'description' => __( 'Unique identifier for the translation set.', 'glotpress' ),
				'type'        => 'integer',
				'required'    => true,
			),
			'name' => array(
				'description'       => __( 'Name of the set.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'slug' => array(
				'description'       => __( 'Slug of the set.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Validates the locale argument: it must exist in the GlotPress locale registry.
	 *
	 * @since 4.2.0
	 *
	 * @param string $locale The locale slug.
	 * @return true|WP_Error True when valid, an error otherwise.
	 */
	public function validate_locale( $locale ) {
		if ( GP_Locales::by_slug( (string) $locale ) ) {
			return true;
		}

		return new WP_Error(
			'glotpress_invalid_locale',
			__( 'The requested locale does not exist.', 'glotpress' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * Checks whether the current user may create a translation set.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_create_permission( $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to do that.', 'glotpress' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		$project_id = $request->get_param( 'project_id' );

		if ( null === $project_id || ! is_numeric( $project_id ) ) {
			return true;
		}

		if ( ! GP::$project->get( (int) $project_id ) ) {
			return $this->not_found_error(
				'project',
				__( 'Invalid project ID.', 'glotpress' )
			);
		}

		return $this->check_permission( 'write', 'project', (int) $project_id );
	}

	/**
	 * Checks whether the current user may edit a translation set.
	 *
	 * Editing a set requires the write right on the project it belongs to.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_update_permission( $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to do that.', 'glotpress' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		$set = $this->get_set( (int) $request->get_param( 'id' ) );

		if ( ! $set ) {
			return $this->not_found_error(
				'translation_set',
				__( 'Invalid translation set ID.', 'glotpress' )
			);
		}

		return $this->check_permission( 'write', 'project', (int) $set->project_id );
	}

	/**
	 * Checks whether the current user may delete a translation set.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_delete_permission( $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to do that.', 'glotpress' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		$set = $this->get_set( (int) $request->get_param( 'id' ) );

		if ( ! $set ) {
			return $this->not_found_error(
				'translation_set',
				__( 'Invalid translation set ID.', 'glotpress' )
			);
		}

		return $this->check_permission( 'delete', 'project', (int) $set->project_id );
	}

	/**
	 * Creates a translation set.
	 *
	 * A project and locale can have only one set per slug, so a duplicate answers 409
	 * instead of surfacing the database's unique key as a storage failure.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function create_item( $request ) {
		$project = GP::$project->get( (int) $request->get_param( 'project_id' ) );

		if ( ! $project ) {
			return $this->not_found_error(
				'project',
				__( 'Invalid project ID.', 'glotpress' )
			);
		}

		$locale = GP_Locales::by_slug( (string) $request->get_param( 'locale' ) );
		$slug   = (string) $request->get_param( 'slug' );
		$name   = (string) $request->get_param( 'name' );

		if ( GP::$translation_set->by_project_id_slug_and_locale( $project->id, $slug, $locale->slug ) ) {
			return new WP_Error(
				'glotpress_duplicate_translation_set',
				__( 'A translation set with this slug already exists for this project and locale.', 'glotpress' ),
				array( 'status' => 409 )
			);
		}

		$set = GP::$translation_set->create_and_select(
			array(
				'project_id' => $project->id,
				'locale'     => $locale->slug,
				'slug'       => $slug,
				'name'       => '' === $name ? $locale->english_name : $name,
			)
		);

		if ( ! $set ) {
			return new WP_Error(
				'glotpress_translation_set_storage_failed',
				__( 'Error in creating translation set!', 'glotpress' ),
				array( 'status' => 500 )
			);
		}

		$response = rest_ensure_response( $this->prepare_item_for_response( $set, $request ) );
		$response->set_status( 201 );
		$response->header( 'Location', rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $set->id ) );

		return $response;
	}

	/**
	 * Retrieves the arguments of the batch endpoint.
	 *
	 * A batch names locales — a set with the slug `default` is created for each — or
	 * explicit set definitions. The two cannot be combined, like the other batch endpoints'
	 * argument pairs.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_batch_params() {
		return array(
			'project_id' => array(
				'description'       => __( 'Project to create the sets in.', 'glotpress' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'locales'    => array(
				'description'       => __( 'Locales to create a set for, each with the slug `default` and the locale\'s English name. Required unless `sets` is used.', 'glotpress' ),
				'type'              => 'array',
				'items'             => array(
					'type' => 'string',
				),
				'minItems'          => 1,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'sets'       => array(
				'description'       => __( 'Sets to create, each with a required `locale` and optional `slug` and `name`. Required unless `locales` is used.', 'glotpress' ),
				'type'              => 'array',
				'items'             => array(
					'type'       => 'object',
					'properties' => array(
						'locale' => array(
							'description' => __( 'Locale of the set.', 'glotpress' ),
							'type'        => 'string',
							'required'    => true,
						),
						'slug'   => array(
							'description' => __( 'Slug of the set. Defaults to `default`.', 'glotpress' ),
							'type'        => 'string',
						),
						'name'   => array(
							'description' => __( 'Name of the set. Defaults to the locale\'s English name.', 'glotpress' ),
							'type'        => 'string',
						),
					),
				),
				'minItems'          => 1,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'dry_run'    => array(
				'description'       => __( 'Preview the results without creating anything.', 'glotpress' ),
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Checks whether the current user may create sets in a project in bulk.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_batch_permission( $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to do that.', 'glotpress' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		$project_id = $request->get_param( 'project_id' );

		if ( null === $project_id || ! is_numeric( $project_id ) ) {
			return true;
		}

		if ( ! GP::$project->get( (int) $project_id ) ) {
			return $this->not_found_error(
				'project',
				__( 'Invalid project ID.', 'glotpress' )
			);
		}

		return $this->check_permission( 'write', 'project', (int) $project_id );
	}

	/**
	 * Creates sets for a project in bulk, one result per set.
	 *
	 * A batch names locales or explicit set definitions. An existing set is skipped, an
	 * unknown locale is reported, and with `dry_run` the batch reports what it would do
	 * without creating anything — replacing the legacy mass-create form and its preview.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function batch_items( $request ) {
		$project = GP::$project->get( (int) $request->get_param( 'project_id' ) );

		if ( ! $project ) {
			return $this->not_found_error(
				'project',
				__( 'Invalid project ID.', 'glotpress' )
			);
		}

		$use_locales = null !== $request->get_param( 'locales' );

		if ( $use_locales && null !== $request->get_param( 'sets' ) ) {
			return new WP_Error(
				'rest_invalid_param',
				__( 'Send either locales, or sets, not both.', 'glotpress' ),
				array( 'status' => 400 )
			);
		}

		if ( ! $use_locales && null === $request->get_param( 'sets' ) ) {
			return new WP_Error(
				'rest_invalid_param',
				__( 'Either locales, or sets, is required.', 'glotpress' ),
				array( 'status' => 400 )
			);
		}

		$dry_run = (bool) $request->get_param( 'dry_run' );

		// One entry per requested set, in the request's order.
		$entries = array();
		if ( $use_locales ) {
			foreach ( (array) $request->get_param( 'locales' ) as $locale ) {
				$entries[] = array(
					'locale' => (string) $locale,
					'slug'   => 'default',
					'name'   => null,
				);
			}
		} else {
			foreach ( (array) $request->get_param( 'sets' ) as $set ) {
				$slug = isset( $set['slug'] ) ? (string) $set['slug'] : '';

				$entries[] = array(
					'locale' => isset( $set['locale'] ) ? (string) $set['locale'] : '',
					'slug'   => '' === $slug ? 'default' : $slug,
					'name'   => isset( $set['name'] ) ? (string) $set['name'] : null,
				);
			}
		}

		$results   = array();
		$seen      = array();
		$create_ok = 'created';

		if ( $dry_run ) {
			$create_ok = 'would_create';
		}

		foreach ( $entries as $entry ) {
			$result = array(
				'locale' => $entry['locale'],
				'slug'   => $entry['slug'],
			);

			$locale = GP_Locales::by_slug( $entry['locale'] );

			if ( ! $locale ) {
				$result['result'] = 'invalid_locale';
				$results[]        = $result;
				continue;
			}

			$result['name'] = null === $entry['name'] ? $locale->english_name : $entry['name'];

			// A repeated request entry, or a set that already exists, is reported and skipped.
			$pair = $locale->slug . '|' . $entry['slug'];

			if ( isset( $seen[ $pair ] ) ) {
				$result['result'] = 'exists';

				// A created run records the new set's ID; a dry run records a marker.
				if ( is_int( $seen[ $pair ] ) ) {
					$result['set_id'] = $seen[ $pair ];
				}

				$results[] = $result;
				continue;
			}

			$existing = GP::$translation_set->by_project_id_slug_and_locale( $project->id, $entry['slug'], $locale->slug );

			if ( $existing ) {
				$seen[ $pair ]    = (int) $existing->id;
				$result['result'] = 'exists';
				$result['set_id'] = (int) $existing->id;
				$results[]        = $result;
				continue;
			}

			if ( $dry_run ) {
				$seen[ $pair ]    = true;
				$result['result'] = $create_ok;
				$results[]        = $result;
				continue;
			}

			$set = GP::$translation_set->create(
				array(
					'project_id' => $project->id,
					'locale'     => $locale->slug,
					'slug'       => $entry['slug'],
					'name'       => $result['name'],
				)
			);

			if ( ! $set ) {
				$result['result'] = 'error';
				$results[]        = $result;
				continue;
			}

			$seen[ $pair ]    = (int) $set->id;
			$result['result'] = $create_ok;
			$result['set']    = $this->prepare_item_for_response( $set, $request )->get_data();
			$results[]        = $result;
		}

		return rest_ensure_response(
			array(
				'project_id' => (int) $project->id,
				'dry_run'    => $dry_run,
				'results'    => $results,
			)
		);
	}

	/**
	 * Updates a translation set. Only the sent keys change.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function update_item( $request ) {
		$set = $this->get_set( (int) $request->get_param( 'id' ) );

		if ( ! $set ) {
			return $this->not_found_error(
				'translation_set',
				__( 'Invalid translation set ID.', 'glotpress' )
			);
		}

		$slug = $request->get_param( 'slug' );

		if ( null !== $slug && (string) $slug !== (string) $set->slug ) {
			$duplicate = GP::$translation_set->by_project_id_slug_and_locale( (int) $set->project_id, (string) $slug, (string) $set->locale );

			if ( $duplicate && (int) $duplicate->id !== (int) $set->id ) {
				return new WP_Error(
					'glotpress_duplicate_translation_set',
					__( 'A translation set with this slug already exists for this project and locale.', 'glotpress' ),
					array( 'status' => 409 )
				);
			}
		}

		if ( null !== $request->get_param( 'name' ) ) {
			$set->name = (string) $request->get_param( 'name' );
		}

		if ( null !== $slug ) {
			$set->slug = (string) $slug;
		}

		$saved = $set->validate() ? $set->save() : false;

		if ( null === $saved || false === $saved ) {
			return new WP_Error(
				'glotpress_translation_set_storage_failed',
				__( 'Error in updating translation set!', 'glotpress' ),
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response( $this->prepare_item_for_response( $set, $request ) );
	}

	/**
	 * Deletes a translation set, with its translations, glossary and permissions.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function delete_item( $request ) {
		$set = $this->get_set( (int) $request->get_param( 'id' ) );

		if ( ! $set ) {
			return $this->not_found_error(
				'translation_set',
				__( 'Invalid translation set ID.', 'glotpress' )
			);
		}

		if ( ! $set->delete() ) {
			return new WP_Error(
				'glotpress_translation_set_storage_failed',
				__( 'Error deleting translation set!', 'glotpress' ),
				array( 'status' => 500 )
			);
		}

		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Builds the WHERE clause for the collection query.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return string The WHERE clause, including the leading `AND`s.
	 */
	protected function build_where( $request ) {
		global $wpdb;

		$where = '';

		$project_id = $request->get_param( 'project_id' );
		if ( null !== $project_id ) {
			$where .= $wpdb->prepare( ' AND project_id = %d', $project_id );
		}

		$locale = $request->get_param( 'locale' );
		if ( null !== $locale ) {
			$where .= $wpdb->prepare( ' AND locale = %s', $locale );
		}

		$slug = $request->get_param( 'slug' );
		if ( null !== $slug ) {
			$where .= $wpdb->prepare( ' AND slug = %s', $slug );
		}

		return $where;
	}

	/**
	 * Creates the error returned for an unknown locale filter.
	 *
	 * @since 4.2.0
	 *
	 * @return WP_Error The error.
	 */
	protected function invalid_locale_error() {
		return new WP_Error(
			'glotpress_invalid_locale',
			__( 'The requested locale does not exist.', 'glotpress' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * Prepares a translation set for the response.
	 *
	 * Counts are always included: a list of sets is used to show progress, so a client that
	 * had to fetch every set again to get its counts would double the traffic for no gain.
	 * The counts respect the current user's visibility, so an anonymous caller sees the
	 * public counts only.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Translation_Set $item    The translation set.
	 * @param WP_REST_Request    $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function prepare_item_for_response( $item, $request ) {
		$locale = GP_Locales::by_slug( $item->locale );

		$current_count = (int) $item->current_count();

		$data = array(
			'id'                     => (int) $item->id,
			'name'                   => (string) $item->name,
			'slug'                   => (string) $item->slug,
			'project_id'             => (int) $item->project_id,
			'locale'                 => (string) $item->locale,
			'wp_locale'              => $locale ? $locale->wp_locale : null,
			'current_count'          => $current_count,
			'untranslated_count'     => (int) $item->untranslated_count(),
			'waiting_count'          => (int) $item->waiting_count(),
			'changesrequested_count' => (int) $item->changesrequested_count(),
			'fuzzy_count'            => (int) $item->fuzzy_count(),
			'warnings_count'         => (int) $item->warnings_count(),
			'all_count'              => (int) $item->all_count(),
			'percent_translated'     => (int) $item->percent_translated(),
			// The legacy payload returns false here; null is clearer for "no translations yet".
			'last_modified'          => $current_count ? $item->last_modified() : null,
		);

		$response = rest_ensure_response( $data );

		$response->add_link(
			'self',
			rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $data['id'] )
		);

		$response->add_link(
			'collection',
			rest_url( trailingslashit( $this->namespace ) . $this->rest_base )
		);

		$response->add_link(
			'up',
			rest_url( trailingslashit( $this->namespace ) . 'projects/' . $data['project_id'] )
		);

		return $response;
	}

	/**
	 * Retrieves the translation set schema.
	 *
	 * @since 4.2.0
	 *
	 * @return array The schema.
	 */
	public function get_item_schema() {
		if ( $this->schema ) {
			return $this->add_additional_fields_schema( $this->schema );
		}

		$readonly_int = array(
			'type'     => 'integer',
			'context'  => array( 'view' ),
			'readonly' => true,
		);

		$this->schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'glotpress_translation_set',
			'type'       => 'object',
			'properties' => array(
				'id'                     => array(
					'description' => __( 'Unique identifier for the translation set.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'name'                   => array(
					'description' => __( 'Name of the translation set.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'slug'                   => array(
					'description' => __( 'Slug of the translation set.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'project_id'             => array(
					'description' => __( 'ID of the project the translation set belongs to.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'locale'                 => array(
					'description' => __( 'Locale slug of the translation set.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'wp_locale'              => array(
					'description' => __( 'WordPress locale code.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'current_count'          => array_merge( $readonly_int, array( 'description' => __( 'Number of current translations.', 'glotpress' ) ) ),
				'untranslated_count'     => array_merge( $readonly_int, array( 'description' => __( 'Number of untranslated originals.', 'glotpress' ) ) ),
				'waiting_count'          => array_merge( $readonly_int, array( 'description' => __( 'Number of waiting translations.', 'glotpress' ) ) ),
				'changesrequested_count' => array_merge( $readonly_int, array( 'description' => __( 'Number of translations with changes requested.', 'glotpress' ) ) ),
				'fuzzy_count'            => array_merge( $readonly_int, array( 'description' => __( 'Number of fuzzy translations.', 'glotpress' ) ) ),
				'warnings_count'         => array_merge( $readonly_int, array( 'description' => __( 'Number of translations with warnings.', 'glotpress' ) ) ),
				'all_count'              => array_merge( $readonly_int, array( 'description' => __( 'Number of originals in the project.', 'glotpress' ) ) ),
				'percent_translated'     => array_merge( $readonly_int, array( 'description' => __( 'Percentage of originals that are translated.', 'glotpress' ) ) ),
				'last_modified'          => array(
					'description' => __( 'Date the most recent translation was modified, or null when there are none.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);

		return $this->add_additional_fields_schema( $this->schema );
	}
}
