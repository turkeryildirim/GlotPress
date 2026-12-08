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
