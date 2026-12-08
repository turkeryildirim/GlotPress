<?php
/**
 * GlotPress REST API glossaries controller.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Handles the read-only glossary endpoints.
 *
 * @since 4.2.0
 */
class GP_REST_Glossaries_Controller extends GP_REST_Controller {

	/**
	 * The base path of the resource.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	protected $rest_base = 'glossaries';

	/**
	 * The scopes a glossary can belong to.
	 *
	 * A locale glossary belongs to a translation set with `project_id = 0`, so the scope
	 * cannot be inferred from the set alone and is an explicit filter.
	 *
	 * @since 4.2.0
	 * @var array
	 */
	const SCOPES = array( 'project', 'locale' );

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
			'/' . $this->rest_base . '/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'id' => array(
							'description' => __( 'Unique identifier for the glossary.', 'glotpress' ),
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
							'description' => __( 'Unique identifier for the glossary.', 'glotpress' ),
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

		$params['translation_set_id'] = array(
			'description'       => __( 'Limit results to the glossary of this translation set.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 1,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['locale'] = array(
			'description'       => __( 'Limit results to glossaries in this locale.', 'glotpress' ),
			'type'              => 'string',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['scope'] = array(
			'description'       => __( 'Limit results to project or locale glossaries.', 'glotpress' ),
			'type'              => 'string',
			'enum'              => self::SCOPES,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['effective'] = array(
			'description'       => __( 'Return the single glossary the editor would use for `translation_set_id`, which may belong to a parent project. Requires `translation_set_id`.', 'glotpress' ),
			'type'              => 'boolean',
			'default'           => false,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		return $params;
	}

	/**
	 * Returns the glossaries.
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

		$set_id = $request->get_param( 'translation_set_id' );

		if ( $request->get_param( 'effective' ) ) {
			if ( null === $set_id ) {
				return new WP_Error(
					'rest_invalid_param',
					__( 'The effective parameter requires a translation_set_id.', 'glotpress' ),
					array( 'status' => 400 )
				);
			}

			return $this->get_effective_glossary( (int) $set_id, $request );
		}

		if ( null !== $set_id ) {
			$set = (int) $set_id > 0 ? GP::$translation_set->get( (int) $set_id ) : false;

			if ( ! $set ) {
				return $this->not_found_error(
					'translation_set',
					__( 'Invalid translation set ID.', 'glotpress' )
				);
			}
		}

		$where = $this->build_where( $request );

		global $wpdb;

		$from = "FROM {$wpdb->gp_glossaries} AS g INNER JOIN {$wpdb->gp_translation_sets} AS ts ON ts.id = g.translation_set_id";

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) {$from} WHERE 1=1 {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		$glossaries = GP::$glossary->many(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT g.* {$from} WHERE 1=1 {$where} ORDER BY g.id ASC LIMIT %d OFFSET %d",
				$pagination['per_page'],
				$pagination['offset']
			)
		);

		$data = array();
		foreach ( $glossaries as $glossary ) {
			$data[] = $this->prepare_response_for_collection(
				$this->prepare_item_for_response( $glossary, $request )
			);
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers( $response, $total, $pagination, $request );
	}

	/**
	 * Returns the glossary the editor would use for a translation set.
	 *
	 * The result is the set's own glossary, or the closest parent project's one, matching
	 * `GP_Glossary::by_set_or_parent_project()`. It is returned as a collection of zero or
	 * one item so the shape does not change with the filter.
	 *
	 * @since 4.2.0
	 *
	 * @param int             $set_id  The translation set ID.
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	protected function get_effective_glossary( $set_id, $request ) {
		$set = $set_id > 0 ? GP::$translation_set->get( $set_id ) : false;

		if ( ! $set ) {
			return $this->not_found_error(
				'translation_set',
				__( 'Invalid translation set ID.', 'glotpress' )
			);
		}

		$project = (int) $set->project_id > 0 ? GP::$project->get( (int) $set->project_id ) : null;

		$glossary = $project
			? GP::$glossary->by_set_or_parent_project( $set, $project )
			: GP::$glossary->by_set_id( $set->id );

		$data = array();

		if ( $glossary ) {
			$data[] = $this->prepare_response_for_collection(
				$this->prepare_item_for_response( $glossary, $request )
			);
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers(
			$response,
			count( $data ),
			array(
				'per_page' => 1,
				'page'     => 1,
				'offset'   => 0,
			),
			$request
		);
	}

	/**
	 * Returns a single glossary.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_item( $request ) {
		$id = (int) $request->get_param( 'id' );

		$glossary = $id > 0 ? GP::$glossary->get( $id ) : false;

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		return rest_ensure_response( $this->prepare_item_for_response( $glossary, $request ) );
	}

	/**
	 * Retrieves the arguments of the create endpoint.
	 *
	 * A glossary is created either for a named translation set, or as the locale glossary
	 * of a locale — the second resolves or creates the virtual locale set.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_create_params() {
		return array(
			'translation_set_id' => array(
				'description'       => __( 'Translation set to create the glossary for. Required unless `locale` with `scope=locale` is used.', 'glotpress' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'locale'             => array(
				'description'       => __( 'Locale to create the locale glossary of. Requires `scope=locale`.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => array( $this, 'validate_locale' ),
			),
			'scope'              => array(
				'description'       => __( 'Must be `locale` when `locale` is used.', 'glotpress' ),
				'type'              => 'string',
				'enum'              => array( 'locale' ),
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'description'        => array(
				'description'       => __( 'Description of the glossary.', 'glotpress' ),
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Retrieves the arguments of the update endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_update_params() {
		return array(
			'id'          => array(
				'description' => __( 'Unique identifier for the glossary.', 'glotpress' ),
				'type'        => 'integer',
				'required'    => true,
			),
			'description' => array(
				'description'       => __( 'Description of the glossary.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Validates the locale argument: it must exist in the GlotPress locale registry.
	 *
	 * Core wraps the error into the WordPress-standard argument shape, with the detail under
	 * `data.params`.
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
	 * Checks whether the current user may create a glossary.
	 *
	 * A set glossary needs the approve right on the set; the locale glossary needs the
	 * validator right for the locale, which is what the legacy locale glossary creation
	 * checks through `gp_can_create_locale_glossary()`.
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

		$set_id = $request->get_param( 'translation_set_id' );
		$locale = $request->get_param( 'locale' );

		// An unresolvable combination defers to the callback, which reports the 400.
		if ( ( null === $set_id || ! is_numeric( $set_id ) ) && null === $locale ) {
			return true;
		}

		if ( null !== $locale && null !== $set_id ) {
			return true;
		}

		if ( null !== $set_id ) {
			$set = GP::$translation_set->get( (int) $set_id );

			if ( ! $set ) {
				return $this->not_found_error(
					'translation_set',
					__( 'Invalid translation set ID.', 'glotpress' )
				);
			}

			return $this->check_permission( 'approve', 'translation-set', (int) $set->id );
		}

		if ( ! gp_can_create_locale_glossary( (string) $locale, 'default' ) ) {
			return new WP_Error(
				'glotpress_cannot_create_locale_glossary',
				__( 'You are not allowed to do that.', 'glotpress' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Checks whether the current user may edit a glossary.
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

		$glossary = $this->get_glossary( (int) $request->get_param( 'id' ) );

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		return $this->check_permission( 'approve', 'translation-set', (int) $glossary->translation_set_id );
	}

	/**
	 * Checks whether the current user may delete a glossary.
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

		$glossary = $this->get_glossary( (int) $request->get_param( 'id' ) );

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		return $this->check_permission( 'delete', 'translation-set', (int) $glossary->translation_set_id );
	}

	/**
	 * Creates a glossary.
	 *
	 * Either for a named translation set, like the legacy add form, or as the locale
	 * glossary of a locale, like the legacy locale glossary creation — which resolves or
	 * creates the virtual locale set first.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function create_item( $request ) {
		$set_id = $request->get_param( 'translation_set_id' );
		$locale = $request->get_param( 'locale' );

		if ( null !== $set_id && null !== $locale ) {
			return new WP_Error(
				'rest_invalid_param',
				__( 'Send either translation_set_id, or locale with scope=locale, not both.', 'glotpress' ),
				array( 'status' => 400 )
			);
		}

		if ( null === $set_id && null === $locale ) {
			return new WP_Error(
				'rest_invalid_param',
				__( 'Either translation_set_id, or locale with scope=locale, is required.', 'glotpress' ),
				array( 'status' => 400 )
			);
		}

		if ( null !== $set_id ) {
			$set = GP::$translation_set->get( (int) $set_id );

			if ( ! $set ) {
				return $this->not_found_error(
					'translation_set',
					__( 'Invalid translation set ID.', 'glotpress' )
				);
			}
		} else {
			$locale_object = GP_Locales::by_slug( (string) $locale );

			if ( ! $locale_object ) {
				return new WP_Error(
					'glotpress_invalid_locale',
					__( 'The requested locale does not exist.', 'glotpress' ),
					array( 'status' => 400 )
				);
			}

			// The locale glossary lives on the virtual locale project (id 0).
			$set = GP::$translation_set->by_project_id_slug_and_locale( 0, 'default', $locale_object->slug );

			if ( ! $set ) {
				$set = GP::$translation_set->create(
					array(
						'project_id' => 0,
						'name'       => $locale_object->english_name,
						'slug'       => 'default',
						'locale'     => $locale_object->slug,
					)
				);
			}

			if ( ! $set ) {
				return new WP_Error(
					'glotpress_glossary_storage_failed',
					__( 'Error in creating the locale glossary!', 'glotpress' ),
					array( 'status' => 500 )
				);
			}
		}

		if ( GP::$glossary->by_set_id( $set->id ) ) {
			return new WP_Error(
				'glotpress_duplicate_glossary',
				__( 'The glossary for this translation set already exists.', 'glotpress' ),
				array( 'status' => 409 )
			);
		}

		$glossary = GP::$glossary->create_and_select(
			array(
				'translation_set_id' => $set->id,
				'description'        => (string) $request->get_param( 'description' ),
			)
		);

		if ( ! $glossary ) {
			return new WP_Error(
				'glotpress_glossary_storage_failed',
				__( 'Error in creating glossary!', 'glotpress' ),
				array( 'status' => 500 )
			);
		}

		$response = rest_ensure_response( $this->prepare_item_for_response( $glossary, $request ) );
		$response->set_status( 201 );
		$response->header( 'Location', rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $glossary->id ) );

		return $response;
	}

	/**
	 * Updates a glossary's description.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function update_item( $request ) {
		$glossary = $this->get_glossary( (int) $request->get_param( 'id' ) );

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		if ( null !== $request->get_param( 'description' ) ) {
			$glossary->description = (string) $request->get_param( 'description' );
		}

		$saved = $glossary->validate() ? $glossary->save() : false;

		if ( null === $saved || false === $saved ) {
			return new WP_Error(
				'glotpress_glossary_storage_failed',
				__( 'Error in saving glossary!', 'glotpress' ),
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response( $this->prepare_item_for_response( $glossary, $request ) );
	}

	/**
	 * Deletes a glossary, with its entries.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function delete_item( $request ) {
		$glossary = $this->get_glossary( (int) $request->get_param( 'id' ) );

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		if ( ! $glossary->delete() ) {
			return new WP_Error(
				'glotpress_glossary_storage_failed',
				__( 'Error deleting glossary!', 'glotpress' ),
				array( 'status' => 500 )
			);
		}

		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Fetches a glossary by ID.
	 *
	 * @since 4.2.0
	 *
	 * @param int $id The glossary ID.
	 * @return GP_Glossary|false The glossary, or false when it does not exist.
	 */
	protected function get_glossary( $id ) {
		return $id > 0 ? GP::$glossary->get( $id ) : false;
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

		$set_id = $request->get_param( 'translation_set_id' );
		if ( null !== $set_id ) {
			$where .= $wpdb->prepare( ' AND g.translation_set_id = %d', $set_id );
		}

		$locale = $request->get_param( 'locale' );
		if ( null !== $locale ) {
			$where .= $wpdb->prepare( ' AND ts.locale = %s', $locale );
		}

		$scope = $request->get_param( 'scope' );
		if ( 'project' === $scope ) {
			$where .= ' AND ts.project_id > 0';
		} elseif ( 'locale' === $scope ) {
			$where .= ' AND ts.project_id = 0';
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
	 * Prepares a glossary for the response.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Glossary     $item    The glossary.
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function prepare_item_for_response( $item, $request ) {
		$data = array(
			'id'                 => (int) $item->id,
			'translation_set_id' => (int) $item->translation_set_id,
			'description'        => (string) $item->description,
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
			rest_url( trailingslashit( $this->namespace ) . 'translation-sets/' . $data['translation_set_id'] )
		);

		return $response;
	}

	/**
	 * Retrieves the glossary schema.
	 *
	 * @since 4.2.0
	 *
	 * @return array The schema.
	 */
	public function get_item_schema() {
		if ( $this->schema ) {
			return $this->add_additional_fields_schema( $this->schema );
		}

		$this->schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'glotpress_glossary',
			'type'       => 'object',
			'properties' => array(
				'id'                 => array(
					'description' => __( 'Unique identifier for the glossary.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'translation_set_id' => array(
					'description' => __( 'ID of the translation set the glossary belongs to.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'description'        => array(
					'description' => __( 'Description of the glossary.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);

		return $this->add_additional_fields_schema( $this->schema );
	}
}
