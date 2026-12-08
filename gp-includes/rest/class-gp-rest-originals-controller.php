<?php
/**
 * GlotPress REST API originals controller.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Handles the read-only originals endpoints.
 *
 * Originals are scoped to a project: an unscoped query would scan the whole table, and no
 * client needs it.
 *
 * @since 4.2.0
 */
class GP_REST_Originals_Controller extends GP_REST_Controller {

	/**
	 * The base path of the resource.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	protected $rest_base = 'originals';

	/**
	 * The statuses an original can have, without the sign they are stored with.
	 *
	 * The database stores `+active` and `-obsolete`. A `+` in a query string decodes to a
	 * space, so the API accepts and returns the sign-free names instead.
	 *
	 * @since 4.2.0
	 * @var array
	 */
	const STATUSES = array( 'active', 'obsolete' );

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
							'description' => __( 'Unique identifier for the original.', 'glotpress' ),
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
			'description'       => __( 'Project to list the originals of.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 1,
			'required'          => true,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['status'] = array(
			'description'       => __( 'Limit results to originals with this status.', 'glotpress' ),
			'type'              => 'string',
			'enum'              => self::STATUSES,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['priority'] = array(
			'description'       => __( 'Limit results to originals with any of these priorities: -2 hidden, -1 low, 0 normal, 1 high.', 'glotpress' ),
			'type'              => 'array',
			'items'             => array(
				'type' => 'integer',
				'enum' => array( -2, -1, 0, 1 ),
			),
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['term'] = array(
			'description'       => __( 'Limit results to originals whose singular, plural or context contains this string.', 'glotpress' ),
			'type'              => 'string',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		return $params;
	}

	/**
	 * Returns the originals of a project.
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

		$project_id = (int) $request->get_param( 'project_id' );

		if ( ! GP::$project->get( $project_id ) ) {
			return $this->not_found_error(
				'project',
				__( 'Invalid project ID.', 'glotpress' )
			);
		}

		$where = $this->build_where( $request, $project_id );

		global $wpdb;

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->gp_originals} WHERE 1=1 {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		$originals = GP::$original->many(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM {$wpdb->gp_originals} WHERE 1=1 {$where} ORDER BY id ASC LIMIT %d OFFSET %d",
				$pagination['per_page'],
				$pagination['offset']
			)
		);

		$data = array();
		foreach ( $originals as $original ) {
			$data[] = $this->prepare_response_for_collection(
				$this->prepare_item_for_response( $original, $request )
			);
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers( $response, $total, $pagination, $request );
	}

	/**
	 * Returns a single original.
	 *
	 * A hidden original is reported as not found rather than forbidden for a caller without
	 * write access, so its existence is not disclosed.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_item( $request ) {
		$id = (int) $request->get_param( 'id' );

		$original = $id > 0 ? GP::$original->get( $id ) : false;

		if ( ! $original || ! $this->can_view( $original ) ) {
			return $this->not_found_error(
				'original',
				__( 'Invalid original ID.', 'glotpress' )
			);
		}

		return rest_ensure_response( $this->prepare_item_for_response( $original, $request ) );
	}

	/**
	 * Checks whether the current user may see an original.
	 *
	 * Hidden originals (priority `-2`) are only visible to users who can write to the project.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Original $original The original.
	 * @return bool Whether it may be viewed.
	 */
	protected function can_view( $original ) {
		if ( -2 !== (int) $original->priority ) {
			return true;
		}

		return GP::$permission->current_user_can( 'write', 'project', (int) $original->project_id );
	}

	/**
	 * Builds the WHERE clause for the collection query.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request    The request.
	 * @param int             $project_id The project being listed.
	 * @return string The WHERE clause, including the leading `AND`s.
	 */
	protected function build_where( $request, $project_id ) {
		global $wpdb;

		$where = $wpdb->prepare( ' AND project_id = %d', $project_id );

		$status = $request->get_param( 'status' );
		if ( null !== $status ) {
			$where .= $wpdb->prepare( ' AND status = %s', $this->status_to_stored( $status ) );
		}

		$priorities = $request->get_param( 'priority' );
		if ( ! empty( $priorities ) ) {
			$priorities = array_map( 'intval', (array) $priorities );
			$where     .= ' AND priority IN ( ' . implode( ', ', $priorities ) . ' )';
		}

		$term = $request->get_param( 'term' );
		if ( null !== $term ) {
			$like   = '%' . $wpdb->esc_like( $term ) . '%';
			$where .= $wpdb->prepare( ' AND ( singular LIKE %s OR plural LIKE %s OR context LIKE %s )', $like, $like, $like );
		}

		// Hidden originals are not disclosed to callers without write access.
		if ( ! GP::$permission->current_user_can( 'write', 'project', $project_id ) ) {
			$where .= ' AND priority <> -2';
		}

		return $where;
	}

	/**
	 * Maps an API status name to the value stored in the database.
	 *
	 * @since 4.2.0
	 *
	 * @param string $status One of `active` or `obsolete`.
	 * @return string The stored status.
	 */
	protected function status_to_stored( $status ) {
		return 'obsolete' === $status ? '-obsolete' : '+active';
	}

	/**
	 * Maps a stored status to the name used by the API.
	 *
	 * @since 4.2.0
	 *
	 * @param string $status The stored status.
	 * @return string One of `active` or `obsolete`.
	 */
	protected function status_from_stored( $status ) {
		return '-obsolete' === $status ? 'obsolete' : 'active';
	}

	/**
	 * Prepares an original for the response.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Original     $item    The original.
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function prepare_item_for_response( $item, $request ) {
		$data = array(
			'id'         => (int) $item->id,
			'project_id' => (int) $item->project_id,
			'context'    => $this->nullable_string( $item->context ),
			'singular'   => (string) $item->singular,
			'plural'     => $this->nullable_string( $item->plural ),
			'references' => $this->split_references( $item->references ),
			'comment'    => $this->nullable_string( $item->comment ),
			'status'     => $this->status_from_stored( (string) $item->status ),
			'priority'   => (int) $item->priority,
			'date_added' => (string) $item->date_added,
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
	 * Splits the whitespace separated references field into a list.
	 *
	 * @since 4.2.0
	 *
	 * @param string|null $references The stored references.
	 * @return string[] The references.
	 */
	protected function split_references( $references ) {
		if ( null === $references || '' === trim( (string) $references ) ) {
			return array();
		}

		return preg_split( '/\s+/', (string) $references, -1, PREG_SPLIT_NO_EMPTY );
	}

	/**
	 * Casts a value to a string, preserving null.
	 *
	 * @since 4.2.0
	 *
	 * @param mixed $value The value.
	 * @return string|null The string, or null.
	 */
	protected function nullable_string( $value ) {
		return null === $value ? null : (string) $value;
	}

	/**
	 * Retrieves the original schema.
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
			'title'      => 'glotpress_original',
			'type'       => 'object',
			'properties' => array(
				'id'         => array(
					'description' => __( 'Unique identifier for the original.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'project_id' => array(
					'description' => __( 'ID of the project the original belongs to.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'context'    => array(
					'description' => __( 'Gettext context of the original.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'singular'   => array(
					'description' => __( 'Singular source string.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'plural'     => array(
					'description' => __( 'Plural source string.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'references' => array(
					'description' => __( 'Files and line numbers the original was found in.', 'glotpress' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'comment'    => array(
					'description' => __( 'Extracted comment of the original.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'status'     => array(
					'description' => __( 'Status of the original: active or obsolete.', 'glotpress' ),
					'type'        => 'string',
					'enum'        => self::STATUSES,
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'priority'   => array(
					'description' => __( 'Priority: -2 hidden, -1 low, 0 normal, 1 high.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'date_added' => array(
					'description' => __( 'Date the original was added.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);

		return $this->add_additional_fields_schema( $this->schema );
	}
}
