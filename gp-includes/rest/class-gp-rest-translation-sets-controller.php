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
		$id = (int) $request->get_param( 'id' );

		$set = $id > 0 ? GP::$translation_set->get( $id ) : false;

		if ( ! $set ) {
			return $this->not_found_error(
				'translation_set',
				__( 'Invalid translation set ID.', 'glotpress' )
			);
		}

		return rest_ensure_response( $this->prepare_item_for_response( $set, $request ) );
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
