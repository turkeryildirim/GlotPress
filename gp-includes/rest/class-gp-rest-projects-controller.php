<?php
/**
 * GlotPress REST API projects controller.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Handles the read-only projects endpoints.
 *
 * Unlike the legacy `/api/projects` route, the collection returns every project by default,
 * not only the top level ones. `parent_project_id=0` reproduces the legacy behaviour.
 *
 * @since 4.2.0
 */
class GP_REST_Projects_Controller extends GP_REST_Controller {

	/**
	 * The base path of the resource.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	protected $rest_base = 'projects';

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
							'description' => __( 'Unique identifier for the project.', 'glotpress' ),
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
					'args'                => $this->get_delete_params(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/branch',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'branch_item' ),
					'permission_callback' => array( $this, 'check_branch_permission' ),
					'args'                => $this->get_branch_params(),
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

		$params['parent_project_id'] = array(
			'description'       => __( 'Limit results to the direct children of a project. Use 0 for the top level projects.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 0,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['path'] = array(
			'description'       => __( 'Limit results to the project with this path.', 'glotpress' ),
			'type'              => 'string',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['locale'] = array(
			'description'       => __( 'Limit results to projects that have a translation set in this locale.', 'glotpress' ),
			'type'              => 'string',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['search'] = array(
			'description'       => __( 'Limit results to projects whose name or slug contains this string.', 'glotpress' ),
			'type'              => 'string',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['active'] = array(
			'description'       => __( 'Limit results by whether the project is active.', 'glotpress' ),
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		return $params;
	}

	/**
	 * Returns the projects.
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
			return new WP_Error(
				'glotpress_invalid_locale',
				__( 'The requested locale does not exist.', 'glotpress' ),
				array( 'status' => 400 )
			);
		}

		$where = $this->build_where( $request );

		global $wpdb;

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->gp_projects} WHERE 1=1 {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$projects = GP::$project->many(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM {$wpdb->gp_projects} WHERE 1=1 {$where} ORDER BY path ASC, id ASC LIMIT %d OFFSET %d",
				$pagination['per_page'],
				$pagination['offset']
			)
		);

		$data = array();
		foreach ( $projects as $project ) {
			$data[] = $this->prepare_response_for_collection(
				$this->prepare_item_for_response( $project, $request )
			);
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers( $response, $total, $pagination, $request );
	}

	/**
	 * Returns a single project.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_item( $request ) {
		$project = $this->get_project( (int) $request->get_param( 'id' ) );

		if ( ! $project ) {
			return $this->project_not_found();
		}

		return rest_ensure_response( $this->prepare_item_for_response( $project, $request ) );
	}

	/**
	 * Retrieves the arguments of the create endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_create_params() {
		$params = $this->get_content_params();

		// The defaults belong to the create endpoint only: a PATCH changes only the sent
		// keys, so an argument carrying a default would rewrite that field on every update.
		foreach ( array(
			'slug'                => '',
			'description'         => '',
			'parent_project_id'   => null,
			'source_url_template' => '',
			'active'              => true,
		) as $field => $default ) {
			$params[ $field ]['default'] = $default;
		}

		return array(
			'name' => array(
				'description'       => __( 'Name of the project.', 'glotpress' ),
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		) + $params;
	}

	/**
	 * Retrieves the editable project arguments, shared by the create and update endpoints.
	 *
	 * The arguments carry no defaults: the create endpoint adds them, and the update
	 * endpoint leaves an unsent argument null so the field is not touched.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_content_params() {
		return array(
			'slug'                => array(
				'description'       => __( 'Slug of the project. Defaults to the sanitized name.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'description'         => array(
				'description'       => __( 'Description of the project.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'parent_project_id'   => array(
				'description'       => __( 'ID of the parent project, or null for a top-level project.', 'glotpress' ),
				'type'              => array( 'integer', 'null' ),
				'minimum'           => 1,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'source_url_template' => array(
				'description'       => __( 'URL template of the source code.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'active'              => array(
				'description'       => __( 'Whether the project is active.', 'glotpress' ),
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Retrieves the arguments of the update endpoint.
	 *
	 * Only the sent keys change.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_update_params() {
		$params = array(
			'id' => array(
				'description' => __( 'Unique identifier for the project.', 'glotpress' ),
				'type'        => 'integer',
				'required'    => true,
			),
		);

		return $params + $this->get_content_params();
	}

	/**
	 * Retrieves the arguments of the delete endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_delete_params() {
		return array(
			'id'    => array(
				'description' => __( 'Unique identifier for the project.', 'glotpress' ),
				'type'        => 'integer',
				'required'    => true,
			),
			'force' => array(
				'description'       => __( 'Whether to delete the sub-projects, translation sets, translations, originals and glossaries under the project. Required when the project has any of those.', 'glotpress' ),
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Checks whether the current user may create a project.
	 *
	 * The gate is the legacy one: the `write` right on the parent project. A top-level
	 * project has no parent, so creating one needs a global `write` or an `admin` right,
	 * which is what `user_can()` falls back to for a null object.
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

		$parent_id = $request->get_param( 'parent_project_id' );

		// A non-numeric parent defers to the argument validation.
		if ( null !== $parent_id && ! is_numeric( $parent_id ) ) {
			return true;
		}

		if ( $parent_id ) {
			$parent = GP::$project->get( (int) $parent_id );

			if ( ! $parent ) {
				return $this->not_found_error(
					'project',
					__( 'Invalid project ID.', 'glotpress' )
				);
			}
		}

		return $this->check_permission( 'write', 'project', $parent_id ? (int) $parent_id : null );
	}

	/**
	 * Checks whether the current user may edit a project.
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

		$project = $this->get_project( (int) $request->get_param( 'id' ) );

		if ( ! $project ) {
			return $this->project_not_found();
		}

		return $this->check_permission( 'write', 'project', (int) $project->id );
	}

	/**
	 * Checks whether the current user may delete a project.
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

		$project = $this->get_project( (int) $request->get_param( 'id' ) );

		if ( ! $project ) {
			return $this->project_not_found();
		}

		return $this->check_permission( 'delete', 'project', (int) $project->id );
	}

	/**
	 * Creates a project.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function create_item( $request ) {
		$project = GP::$project->create_and_select( $this->project_args( $request ) );

		if ( ! $project ) {
			return new WP_Error(
				'glotpress_project_storage_failed',
				__( 'Error in creating project!', 'glotpress' ),
				array( 'status' => 500 )
			);
		}

		$response = rest_ensure_response( $this->prepare_item_for_response( $project, $request ) );
		$response->set_status( 201 );
		$response->header( 'Location', rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $project->id ) );

		return $response;
	}

	/**
	 * Updates a project. Only the sent keys change.
	 *
	 * The move rules are the legacy edit flow's: a project cannot be moved under itself or
	 * one of its sub-projects, and moving needs the `write` right on the new parent.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function update_item( $request ) {
		$project = $this->get_project( (int) $request->get_param( 'id' ) );

		if ( ! $project ) {
			return $this->project_not_found();
		}

		$new_parent_id = null !== $request->get_param( 'parent_project_id' ) ? (int) $request->get_param( 'parent_project_id' ) : null;

		if ( null !== $new_parent_id && $new_parent_id !== (int) $project->parent_project_id ) {
			if ( $new_parent_id > 0 ) {
				$parent = GP::$project->get( $new_parent_id );

				if ( ! $parent ) {
					return $this->not_found_error(
						'project',
						__( 'Invalid project ID.', 'glotpress' )
					);
				}
			}

			if ( $project->is_self_or_ancestor_of( $new_parent_id ) ) {
				return new WP_Error(
					'rest_invalid_param',
					__( 'A project cannot be moved under itself or one of its sub-projects.', 'glotpress' ),
					array( 'status' => 400 )
				);
			}

			if ( ! GP::$permission->current_user_can( 'write', 'project', $new_parent_id > 0 ? $new_parent_id : null ) ) {
				return $this->forbidden_error();
			}
		}

		foreach ( array_keys( $this->get_content_params() ) as $field ) {
			if ( null !== $request->get_param( $field ) ) {
				$project->$field = $request->get_param( $field );
			}
		}

		// Save with no arguments runs GP_Project::after_save(), which recomputes the path.
		$saved = $project->save();

		if ( null === $saved || false === $saved ) {
			return new WP_Error(
				'glotpress_project_storage_failed',
				__( 'Error in saving project!', 'glotpress' ),
				array( 'status' => 500 )
			);
		}

		$project->reload();

		return rest_ensure_response( $this->prepare_item_for_response( $project, $request ) );
	}

	/**
	 * Deletes a project.
	 *
	 * Without `force`, a project that has anything under it — sub-projects, originals, or
	 * translations through its sets — is refused, and the error names the counts. With
	 * `force`, the deletion cascades like the UI's delete button.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function delete_item( $request ) {
		$project = $this->get_project( (int) $request->get_param( 'id' ) );

		if ( ! $project ) {
			return $this->project_not_found();
		}

		if ( ! $request->get_param( 'force' ) ) {
			$counts = $this->deletion_blockers( $project );

			if ( $counts['sub_projects'] || $counts['originals'] || $counts['translations'] ) {
				return new WP_Error(
					'glotpress_project_has_children',
					__( 'The project has sub-projects, originals or translations. Send force=true to delete everything under it.', 'glotpress' ),
					array(
						'status' => 409,
						'counts' => $counts,
					)
				);
			}
		}

		if ( ! $project->delete() ) {
			return new WP_Error(
				'glotpress_project_storage_failed',
				__( 'Error in deleting project!', 'glotpress' ),
				array( 'status' => 500 )
			);
		}

		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Counts what a project deletion would take with it.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Project $project The project.
	 * @return array The counts of sub-projects, originals and translations.
	 */
	protected function deletion_blockers( $project ) {
		global $wpdb;

		$sub_projects = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->gp_projects} WHERE parent_project_id = %d", $project->id )
		);

		$originals = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->gp_originals} WHERE project_id = %d", $project->id )
		);

		$translations = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*)
				FROM {$wpdb->gp_translations} AS t
				INNER JOIN {$wpdb->gp_translation_sets} AS ts ON ts.id = t.translation_set_id
				WHERE ts.project_id = %d",
				$project->id
			)
		);

		return compact( 'sub_projects', 'originals', 'translations' );
	}

	/**
	 * Builds the editable project fields from a request.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return array The fields.
	 */
	protected function project_args( $request ) {
		$args = array(
			'name' => (string) $request->get_param( 'name' ),
		);

		foreach ( $this->get_content_params() as $field => $definition ) {
			$args[ $field ] = $request->get_param( $field );
		}

		// The model derives the slug from the name and sanitizes it.
		if ( null === $args['slug'] ) {
			$args['slug'] = '';
		}

		return $args;
	}

	/**
	 * Retrieves the arguments of the branch endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_branch_params() {
		$params = array(
			'id'                  => array(
				'description' => __( 'Unique identifier for the project to branch from.', 'glotpress' ),
				'type'        => 'integer',
				'required'    => true,
			),
			'name'                => array(
				'description'       => __( 'Name of the new project.', 'glotpress' ),
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'slug'                => array(
				'description'       => __( 'Slug of the new project. Defaults to the sanitized name.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'description'         => array(
				'description'       => __( 'Description of the new project. Defaults to the source project\'s.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'source_url_template' => array(
				'description'       => __( 'URL template of the source code. Defaults to the source project\'s.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'parent_project_id'   => array(
				'description'       => __( 'ID of the parent of the new project, or null for a top-level project.', 'glotpress' ),
				'type'              => array( 'integer', 'null' ),
				'minimum'           => 1,
				'default'           => null,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);

		return $params;
	}

	/**
	 * Checks whether the current user may branch a project.
	 *
	 * The gate is the legacy one: the `write` right on the project being branched, and on
	 * the parent the new project will live under.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_branch_permission( $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to do that.', 'glotpress' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		$project = $this->get_project( (int) $request->get_param( 'id' ) );

		if ( ! $project ) {
			return $this->project_not_found();
		}

		$parent_id = $request->get_param( 'parent_project_id' );

		if ( null !== $parent_id && ! is_numeric( $parent_id ) ) {
			return true;
		}

		if ( $parent_id ) {
			$parent = GP::$project->get( (int) $parent_id );

			if ( ! $parent ) {
				return $this->not_found_error(
					'project',
					__( 'Invalid project ID.', 'glotpress' )
				);
			}
		}

		$source = $this->check_permission( 'write', 'project', (int) $project->id );

		if ( is_wp_error( $source ) ) {
			return $source;
		}

		return $this->check_permission( 'write', 'project', $parent_id ? (int) $parent_id : null );
	}

	/**
	 * Branches a project: creates a new project and copies the source's contents.
	 *
	 * The copy is the legacy branch flow's `duplicate_project_contents_from()`: originals,
	 * translation sets, translations and glossaries for the project, then the same for
	 * every sub-project, keeping the hierarchy. The new project inherits the source's
	 * description, source URL template and active state when the request does not send
	 * them, like the legacy form, which prefills those fields.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function branch_item( $request ) {
		$project = $this->get_project( (int) $request->get_param( 'id' ) );

		if ( ! $project ) {
			return $this->project_not_found();
		}

		$data = array(
			'name'                => (string) $request->get_param( 'name' ),
			'slug'                => null !== $request->get_param( 'slug' ) ? (string) $request->get_param( 'slug' ) : '',
			'description'         => null !== $request->get_param( 'description' ) ? (string) $request->get_param( 'description' ) : (string) $project->description,
			'source_url_template' => null !== $request->get_param( 'source_url_template' ) ? (string) $request->get_param( 'source_url_template' ) : (string) $project->source_url_template,
			'parent_project_id'   => $request->get_param( 'parent_project_id' ),
			'active'              => (bool) $project->active,
		);

		$new_project = new GP_Project( $data );

		if ( ! $new_project->validate() ) {
			return new WP_Error(
				'glotpress_invalid_project',
				__( 'The project failed validation.', 'glotpress' ),
				array( 'status' => 422 )
			);
		}

		$created = GP::$project->create_and_select( $new_project );

		if ( ! $created ) {
			return new WP_Error(
				'glotpress_project_storage_failed',
				__( 'Error in creating project!', 'glotpress' ),
				array( 'status' => 500 )
			);
		}

		$created->duplicate_project_contents_from( $project );

		$response = rest_ensure_response( $this->prepare_item_for_response( $created, $request ) );
		$response->set_status( 201 );
		$response->header( 'Location', rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $created->id ) );

		return $response;
	}

	/**
	 * Fetches a project by ID.
	 *
	 * `GP_Project::get()` maps ID 0 to the special locale glossary project, which is an
	 * implementation detail and not addressable through the API.
	 *
	 * @since 4.2.0
	 *
	 * @param int $id The project ID.
	 * @return GP_Project|false The project, or false when it does not exist.
	 */
	protected function get_project( $id ) {
		if ( $id < 1 ) {
			return false;
		}

		$project = GP::$project->get( $id );

		return $project ? $project : false;
	}

	/**
	 * Builds the WHERE clause for the collection query.
	 *
	 * Every value is escaped for the query it belongs to; the clause is built as a string
	 * because the filters are optional and additive.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return string The WHERE clause, including the leading `AND`s.
	 */
	protected function build_where( $request ) {
		global $wpdb;

		$where = '';

		$parent = $request->get_param( 'parent_project_id' );
		if ( null !== $parent ) {
			// ID 0 means "top level", matching GP_Project::top_level().
			if ( 0 === (int) $parent ) {
				$where .= ' AND ( parent_project_id IS NULL OR parent_project_id < 1 )';
			} else {
				$where .= $wpdb->prepare( ' AND parent_project_id = %d', $parent );
			}
		}

		$path = $request->get_param( 'path' );
		if ( null !== $path ) {
			$where .= $wpdb->prepare( ' AND path = %s', $path );
		}

		$search = $request->get_param( 'search' );
		if ( null !== $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$where .= $wpdb->prepare( ' AND ( name LIKE %s OR slug LIKE %s )', $like, $like );
		}

		$active = $request->get_param( 'active' );
		if ( null !== $active ) {
			$where .= $wpdb->prepare( ' AND active = %d', $active ? 1 : 0 );
		}

		$locale = $request->get_param( 'locale' );
		if ( null !== $locale ) {
			$where .= $wpdb->prepare(
				" AND id IN ( SELECT project_id FROM {$wpdb->gp_translation_sets} WHERE locale = %s )",
				$locale
			);
		}

		return $where;
	}

	/**
	 * Prepares a project for the response.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Project      $item    The project.
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function prepare_item_for_response( $item, $request ) {
		$parent_id = (int) $item->parent_project_id;

		$data = array(
			'id'                  => (int) $item->id,
			'name'                => (string) $item->name,
			'slug'                => (string) $item->slug,
			'path'                => (string) $item->path,
			'description'         => (string) $item->description,
			'parent_project_id'   => $parent_id > 0 ? $parent_id : null,
			'source_url_template' => (string) $item->source_url_template,
			'active'              => (bool) $item->active,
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

		if ( null !== $data['parent_project_id'] ) {
			$response->add_link(
				'up',
				rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $data['parent_project_id'] )
			);
		}

		return $response;
	}

	/**
	 * Creates the error returned for a project that does not exist.
	 *
	 * @since 4.2.0
	 *
	 * @return WP_Error The error.
	 */
	protected function project_not_found() {
		return $this->not_found_error(
			'project',
			__( 'Invalid project ID.', 'glotpress' )
		);
	}

	/**
	 * Retrieves the project schema.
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
			'title'      => 'glotpress_project',
			'type'       => 'object',
			'properties' => array(
				'id'                  => array(
					'description' => __( 'Unique identifier for the project.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'name'                => array(
					'description' => __( 'Name of the project.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'slug'                => array(
					'description' => __( 'Slug of the project.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'path'                => array(
					'description' => __( 'Full path of the project, including its parent slugs.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'description'         => array(
					'description' => __( 'Description of the project.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'parent_project_id'   => array(
					'description' => __( 'ID of the parent project, or null for a top level project.', 'glotpress' ),
					'type'        => array( 'integer', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'source_url_template' => array(
					'description' => __( 'Template used to build source URLs for the project.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'active'              => array(
					'description' => __( 'Whether the project is active.', 'glotpress' ),
					'type'        => 'boolean',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);

		return $this->add_additional_fields_schema( $this->schema );
	}
}
