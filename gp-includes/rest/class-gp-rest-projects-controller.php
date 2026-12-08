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
