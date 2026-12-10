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
		gp_rest_register_route(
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

		gp_rest_register_route(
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

		gp_rest_register_route(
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

		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/import',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'import_items' ),
					'permission_callback' => array( $this, 'check_import_permission' ),
					'args'                => $this->get_import_params(),
				),
				'schema' => array( $this, 'get_import_report_schema' ),
			)
		);

		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/import-file',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'import_items_from_file' ),
					'permission_callback' => array( $this, 'check_import_permission' ),
					'args'                => $this->get_import_file_params(),
				),
				'schema' => array( $this, 'get_import_report_schema' ),
			)
		);

		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/export',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'export_items' ),
					'permission_callback' => '__return_true',
					'args'                => $this->get_export_params(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/export-file',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'export_file_item' ),
					'permission_callback' => '__return_true',
					'args'                => $this->get_export_file_params(),
				),
				'schema' => array( $this, 'get_export_file_schema' ),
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

		// The WHERE clause is already prepared and may hold a literal percent sign, so the
		// LIMIT and OFFSET are appended as integers instead of preparing the query again.
		$limit = ' LIMIT ' . absint( $pagination['per_page'] ) . ' OFFSET ' . absint( $pagination['offset'] );
		$sets  = GP::$translation_set->many( "SELECT * FROM {$wpdb->gp_translation_sets} WHERE 1=1 {$where} ORDER BY project_id ASC, name ASC, id ASC" . $limit ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		$this->prime_last_modified( $sets );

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
	 * Loads the last-modified dates of a page of sets with one query.
	 *
	 * `GP_Translation::last_modified()` runs one query per set and caches the answer; this
	 * fills the same cache — the newest `date_modified` of the set's current translations,
	 * an empty string when it has none — so the per-row calls that follow are cache hits.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Translation_Set[] $sets The sets of the page.
	 */
	protected function prime_last_modified( $sets ) {
		global $wpdb;

		$ids = array();
		foreach ( $sets as $set ) {
			if ( false === wp_cache_get( $set->id, 'translation_set_last_modified' ) ) {
				$ids[] = (int) $set->id;
			}
		}

		if ( ! $ids ) {
			return;
		}

		$id_list = implode( ',', array_map( 'absint', $ids ) );

		$rows = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			"SELECT translation_set_id, MAX(date_modified) AS last_modified FROM {$wpdb->gp_translations} WHERE status = 'current' AND translation_set_id IN ({$id_list}) GROUP BY translation_set_id"
		);

		$found = array();
		foreach ( (array) $rows as $row ) {
			$found[ (int) $row->translation_set_id ] = (string) $row->last_modified;
		}

		foreach ( $ids as $id ) {
			wp_cache_set( $id, isset( $found[ $id ] ) ? $found[ $id ] : '', 'translation_set_last_modified' );
		}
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
		$set = $this->get_translation_set_or_error( $request->get_param( 'id' ) );

		if ( is_wp_error( $set ) ) {
			return $set;
		}

		return rest_ensure_response( $this->prepare_item_for_response( $set, $request ) );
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
				'validate_callback' => 'rest_validate_request_arg',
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
	 * Checks whether the current user may create a translation set.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_create_permission( $request ) {
		$auth = $this->check_authenticated();

		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$project_id = $request->get_param( 'project_id' );

		if ( null === $project_id || ! is_numeric( $project_id ) ) {
			return true;
		}

		$project = $this->get_project_or_error( $project_id );

		if ( is_wp_error( $project ) ) {
			return $project;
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
		$auth = $this->check_authenticated();

		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$set = $this->get_translation_set_or_error( $request->get_param( 'id' ) );

		if ( is_wp_error( $set ) ) {
			return $set;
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
		$auth = $this->check_authenticated();

		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$set = $this->get_translation_set_or_error( $request->get_param( 'id' ) );

		if ( is_wp_error( $set ) ) {
			return $set;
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
		// Checked here, not in the argument's validate_callback, which core would wrap in
		// `rest_invalid_param`; the filter answers the same `glotpress_invalid_locale`.
		$locale = GP_Locales::by_slug( (string) $request->get_param( 'locale' ) );

		if ( ! $locale ) {
			return $this->invalid_locale_error();
		}

		$project = $this->get_project_or_error( $request->get_param( 'project_id' ) );

		if ( is_wp_error( $project ) ) {
			return $project;
		}

		$set = new GP_Translation_Set(
			array(
				'project_id' => $project->id,
				'locale'     => $locale->slug,
				'slug'       => (string) $request->get_param( 'slug' ),
				'name'       => (string) $request->get_param( 'name' ),
			)
		);

		if ( ! $set->validate() ) {
			return gp_rest_error( 'rest_invalid_param', __( 'Invalid translation set.', 'glotpress' ) );
		}

		if ( GP::$translation_set->by_project_id_slug_and_locale( $set->project_id, $set->slug, $set->locale ) ) {
			return gp_rest_error(
				'glotpress_duplicate_translation_set',
				__( 'A translation set with this slug already exists for this project and locale.', 'glotpress' )
			);
		}

		$set = GP::$translation_set->create_and_select( $set );

		if ( ! $set ) {
			return gp_rest_error(
				'glotpress_translation_set_storage_failed',
				__( 'Error in creating translation set!', 'glotpress' )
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
		$auth = $this->check_authenticated();

		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$project_id = $request->get_param( 'project_id' );

		if ( null === $project_id || ! is_numeric( $project_id ) ) {
			return true;
		}

		$project = $this->get_project_or_error( $project_id );

		if ( is_wp_error( $project ) ) {
			return $project;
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
		$project = $this->get_project_or_error( $request->get_param( 'project_id' ) );

		if ( is_wp_error( $project ) ) {
			return $project;
		}

		$use_locales = null !== $request->get_param( 'locales' );

		if ( $use_locales && null !== $request->get_param( 'sets' ) ) {
			return gp_rest_error(
				'rest_invalid_param',
				__( 'Send either locales, or sets, not both.', 'glotpress' )
			);

		}

		if ( ! $use_locales && null === $request->get_param( 'sets' ) ) {
			return gp_rest_error(
				'rest_invalid_param',
				__( 'Either locales, or sets, is required.', 'glotpress' )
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

			$candidate      = new GP_Translation_Set(
				array(
					'project_id' => $project->id,
					'locale'     => $locale->slug,
					'slug'       => $entry['slug'],
					'name'       => null === $entry['name'] ? '' : $entry['name'],
				)
			);
			$result['slug'] = $candidate->slug;
			$result['name'] = $candidate->name;

			if ( ! $candidate->validate() ) {
				$result['result'] = 'error';
				$results[]        = $result;
				continue;
			}

			// A repeated request entry, or a set that already exists, is reported and skipped.
			$pair = $candidate->locale . '|' . $candidate->slug;

			if ( isset( $seen[ $pair ] ) ) {
				$result['result'] = 'exists';

				// A created run records the new set's ID; a dry run records a marker.
				if ( is_int( $seen[ $pair ] ) ) {
					$result['set_id'] = $seen[ $pair ];
				}

				$results[] = $result;
				continue;
			}

			$existing = GP::$translation_set->by_project_id_slug_and_locale( $project->id, $candidate->slug, $candidate->locale );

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

			$set = GP::$translation_set->create( $candidate );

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
		$set = $this->get_translation_set_or_error( $request->get_param( 'id' ) );

		if ( is_wp_error( $set ) ) {
			return $set;
		}

		$original_slug = $set->slug;
		$fields        = array( 'locale' => $set->locale );
		foreach ( array( 'name', 'slug' ) as $field ) {
			$value = $request->get_param( $field );
			if ( null !== $value ) {
				$fields[ $field ] = $value;
			}
		}
		$set->set_fields( $fields );

		if ( ! $set->validate() ) {
			return gp_rest_error( 'rest_invalid_param', __( 'Invalid translation set.', 'glotpress' ) );
		}

		if ( $original_slug !== $set->slug ) {
			$duplicate = GP::$translation_set->by_project_id_slug_and_locale( $set->project_id, $set->slug, $set->locale );

			if ( $duplicate && (int) $duplicate->id !== (int) $set->id ) {
				return gp_rest_error(
					'glotpress_duplicate_translation_set',
					__( 'A translation set with this slug already exists for this project and locale.', 'glotpress' )
				);

			}
		}

		$saved = $set->save();

		if ( null === $saved || false === $saved ) {
			return gp_rest_error(
				'glotpress_translation_set_storage_failed',
				__( 'Error in updating translation set!', 'glotpress' )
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
		$set = $this->get_translation_set_or_error( $request->get_param( 'id' ) );

		if ( is_wp_error( $set ) ) {
			return $set;
		}

		if ( ! $set->delete() ) {
			return gp_rest_error(
				'glotpress_translation_set_storage_failed',
				__( 'Error deleting translation set!', 'glotpress' )
			);

		}

		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Retrieves the arguments of the JSON import endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_import_params() {
		return array(
			'id'      => array(
				'description' => __( 'Unique identifier for the translation set.', 'glotpress' ),
				'type'        => 'integer',
				'required'    => true,
			),
			'format'  => array(
				'description'       => __( 'Format of the translations file.', 'glotpress' ),
				'type'              => 'string',
				'enum'              => $this->import_format_keys(),
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'content' => array(
				'description'       => __( 'The translations file as text.', 'glotpress' ),
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'status'  => array(
				'description'       => __( 'Status to store the imported translations with. `current` needs the approve right.', 'glotpress' ),
				'type'              => 'string',
				'enum'              => array( 'waiting', 'current' ),
				'default'           => 'waiting',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Retrieves the arguments of the file import endpoint.
	 *
	 * The format is optional: without it, the format is resolved from the uploaded file's
	 * name, like the legacy import form.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_import_file_params() {
		return array(
			'id'     => array(
				'description' => __( 'Unique identifier for the translation set.', 'glotpress' ),
				'type'        => 'integer',
				'required'    => true,
			),
			'format' => array(
				'description'       => __( 'Format of the translations file. Defaults to the uploaded file\'s extension.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'status' => array(
				'description'       => __( 'Status to store the imported translations with. `current` needs the approve right.', 'glotpress' ),
				'type'              => 'string',
				'enum'              => array( 'waiting', 'current' ),
				'default'           => 'waiting',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Retrieves the arguments of the export endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_export_params() {
		return array(
			'id'     => array(
				'description' => __( 'Unique identifier for the translation set.', 'glotpress' ),
				'type'        => 'integer',
				'required'    => true,
			),
			'status' => array(
				'description'       => __( 'Limit the export to translations with this status. The default follows the export route: current strings and untranslated originals.', 'glotpress' ),
				'type'              => 'string',
				'enum'              => array_merge( array( 'current_or_untranslated' ), GP_Translation::$statuses ),
				'default'           => 'current_or_untranslated',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Retrieves the arguments of the export download endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_export_file_params() {
		return array(
			'id'     => array(
				'description' => __( 'Unique identifier for the translation set.', 'glotpress' ),
				'type'        => 'integer',
				'required'    => true,
			),
			'format' => array(
				'description'       => __( 'Format of the download.', 'glotpress' ),
				'type'              => 'string',
				'enum'              => array_keys( GP::$formats ),
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Checks whether the current user may import into a set.
	 *
	 * The gates are the legacy import form's: the approve right imports as `current`, the
	 * import-waiting right (or approve) imports as `waiting`.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_import_permission( $request ) {
		$auth = $this->check_authenticated();

		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$id = $request->get_param( 'id' );

		if ( null === $id || ! is_numeric( $id ) ) {
			return true;
		}

		$set = $this->get_translation_set_or_error( $id );

		if ( is_wp_error( $set ) ) {
			return $set;
		}

		$can_import_current = GP::$permission->current_user_can( 'approve', 'translation-set', (int) $set->id );
		$can_import_waiting = $can_import_current || GP::$permission->current_user_can( 'import-waiting', 'translation-set', (int) $set->id );

		if ( ! $can_import_current && ! $can_import_waiting ) {
			return $this->forbidden_error();
		}

		// The status is validated against the caller's rights, like the legacy form.
		$status = $request->get_param( 'status' );

		if ( 'current' === $status && ! $can_import_current ) {
			return $this->forbidden_error(
				__( 'You are not allowed to import translations with this status.', 'glotpress' )
			);
		}

		return true;
	}

	/**
	 * Imports translations from file text in the request body.
	 *
	 * The parser is the format's own reader — `GP_Format::read_translations_from_file()` —
	 * and the import is `GP_Translation_Set::import()`, the exact code paths the legacy
	 * import form runs.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function import_items( $request ) {
		$set = $this->get_translation_set_or_error( $request->get_param( 'id' ) );

		if ( is_wp_error( $set ) ) {
			return $set;
		}

		$format_key = (string) $request->get_param( 'format' );
		$format     = gp_array_get( GP::$formats, $format_key, null );

		// The request's file text goes through a temp file, like the legacy import's upload.
		return $this->with_temp_file(
			(string) $request->get_param( 'content' ),
			function ( $file ) use ( $set, $format, $format_key, $request ) {
				return $this->import_from_file( $set, $file, $format, $format_key, (string) $request->get_param( 'status' ) );
			},
			'glotpress_translation_set_storage_failed',
			__( 'Error in reading the file!', 'glotpress' ),
			'gp-translations-import'
		);
	}

	/**
	 * Imports translations from an uploaded file.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function import_items_from_file( $request ) {
		$set = $this->get_translation_set_or_error( $request->get_param( 'id' ) );

		if ( is_wp_error( $set ) ) {
			return $set;
		}

		$file = $this->validate_uploaded_file(
			$request,
			'file',
			__( 'The file argument is required and must be an uploaded translations file.', 'glotpress' )
		);

		if ( is_wp_error( $file ) ) {
			return $file;
		}

		// Without the format argument the format is resolved from the file's name, like the
		// legacy import form.
		$format_arg = $request->get_param( 'format' );
		$format     = gp_get_import_file_format( null === $format_arg ? '' : (string) $format_arg, isset( $file['name'] ) ? (string) $file['name'] : '' );

		if ( ! $format ) {
			return gp_rest_error(
				'glotpress_invalid_format',
				__( 'No such format.', 'glotpress' )
			);

		}

		$format_key = array_search( $format, GP::$formats, true );

		return $this->import_from_file( $set, $file['tmp_name'], $format, (string) $format_key, (string) $request->get_param( 'status' ) );
	}

	/**
	 * Runs the shared translations import and builds the report.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Translation_Set $set        The translation set.
	 * @param string             $file       The path of the translations file.
	 * @param GP_Format          $format     The format.
	 * @param string             $format_key The format's key.
	 * @param string             $status     The status to store the translations with.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	protected function import_from_file( $set, $file, $format, $format_key, $status ) {
		$project = $this->get_project_or_error( $set->project_id );

		if ( is_wp_error( $project ) ) {
			return $project;
		}

		$translations = $format->read_translations_from_file( $file, $project );

		if ( ! $translations ) {
			return gp_rest_error(
				'glotpress_import_failed',
				__( 'Couldn\'t load translations from file!', 'glotpress' )
			);

		}

		$imported = $set->import( $translations, $status );

		if ( false === $imported ) {
			return gp_rest_error(
				'glotpress_translation_set_storage_failed',
				__( 'Error in importing translations!', 'glotpress' )
			);

		}

		return rest_ensure_response(
			array(
				'translation_set_id' => (int) $set->id,
				'format'             => $format_key,
				'status'             => $status,
				'imported'           => (int) $imported,
			)
		);
	}

	/**
	 * Returns the export entries of a set as JSON.
	 *
	 * The entries are the export route's own selection — `GP_Translation::for_export()` —
	 * so the JSON rendition and the file download always agree on what a set contains.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function export_items( $request ) {
		$set = $this->get_translation_set_or_error( $request->get_param( 'id' ) );

		if ( is_wp_error( $set ) ) {
			return $set;
		}

		$project = $this->get_project_or_error( $set->project_id );

		if ( is_wp_error( $project ) ) {
			return $project;
		}

		$entries = GP::$translation->for_export(
			$project,
			$set,
			array( 'status' => (string) $request->get_param( 'status' ) )
		);

		$data = array();
		foreach ( $entries as $entry ) {
			$data[] = array(
				'context'      => null === $entry->context ? null : (string) $entry->context,
				'singular'     => (string) $entry->singular,
				'plural'       => null === $entry->plural ? null : (string) $entry->plural,
				'translations' => array_map(
					static function ( $form ) {
						return null === $form ? null : (string) $form;
					},
					(array) $entry->translations
				),
			);
		}

		return rest_ensure_response( $data );
	}

	/**
	 * Returns the URL of the file download route for a set.
	 *
	 * The download itself is the legacy non-REST export route, which stays alive: the REST
	 * response is JSON, and the client follows the URL to fetch the file.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function export_file_item( $request ) {
		$set = $this->get_translation_set_or_error( $request->get_param( 'id' ) );

		if ( is_wp_error( $set ) ) {
			return $set;
		}

		$project = $this->get_project_or_error( $set->project_id );

		if ( is_wp_error( $project ) ) {
			return $project;
		}

		$locale = GP_Locales::by_slug( $set->locale );

		if ( ! $locale ) {
			return gp_rest_error(
				'glotpress_invalid_locale',
				__( 'The requested locale does not exist.', 'glotpress' )
			);

		}

		$format_key = (string) $request->get_param( 'format' );
		$format     = gp_array_get( GP::$formats, $format_key, null );

		if ( ! $format ) {
			return gp_rest_error(
				'glotpress_invalid_format',
				__( 'No such format.', 'glotpress' )
			);

		}

		/** This filter is documented in gp-includes/routes/translation.php. */
		$export_locale = apply_filters( 'gp_export_locale', $locale->slug, $locale );

		$filename = sprintf( $format->filename_pattern . '.' . $format->extension, str_replace( '/', '-', $project->path ), $export_locale );

		/** This filter is documented in gp-includes/routes/translation.php. */
		$filename = apply_filters( 'gp_export_translations_filename', $filename, $format, $locale, $project, $set );

		$url = $this->absolute_url( gp_url_project_locale( $project->path, $set->locale, $set->slug . '/export-translations' ) );
		$url = add_query_arg( 'format', rawurlencode( $format_key ), $url );

		return $this->export_file_response( $url, $format_key, $filename );
	}

	/**
	 * Retrieves the import report schema.
	 *
	 * @since 4.2.0
	 *
	 * @return array The schema.
	 */
	public function get_import_report_schema() {
		return $this->add_additional_fields_schema(
			array(
				'$schema'    => 'http://json-schema.org/draft-04/schema#',
				'title'      => 'glotpress_translation_set_import_report',
				'type'       => 'object',
				'properties' => array(
					'translation_set_id' => array(
						'description' => __( 'The set the translations were imported into.', 'glotpress' ),
						'type'        => 'integer',
					),
					'format'             => array(
						'description' => __( 'The format the file was read as.', 'glotpress' ),
						'type'        => 'string',
					),
					'status'             => array(
						'description' => __( 'The status the translations were stored with.', 'glotpress' ),
						'type'        => 'string',
					),
					'imported'           => array(
						'description' => __( 'The number of translations added.', 'glotpress' ),
						'type'        => 'integer',
					),
				),
			)
		);
	}

	/**
	 * Retrieves the export download schema.
	 *
	 * @since 4.2.0
	 *
	 * @return array The schema.
	 */
	public function get_export_file_schema() {
		return $this->add_additional_fields_schema(
			array(
				'$schema'    => 'http://json-schema.org/draft-04/schema#',
				'title'      => 'glotpress_translation_set_export_file',
				'type'       => 'object',
				'properties' => array(
					'url'      => array(
						'description' => __( 'The URL of the file download route.', 'glotpress' ),
						'type'        => 'string',
						'format'      => 'uri',
					),
					'format'   => array(
						'description' => __( 'The file format of the download.', 'glotpress' ),
						'type'        => 'string',
					),
					'filename' => array(
						'description' => __( 'The file name of the download.', 'glotpress' ),
						'type'        => 'string',
					),
				),
			)
		);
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
