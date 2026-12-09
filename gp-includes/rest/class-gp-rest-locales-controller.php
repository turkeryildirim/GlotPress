<?php
/**
 * GlotPress REST API locales controller.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Handles the read-only locales, single locale and locale projects endpoints.
 *
 * Locales are not database rows: they come from the static `GP_Locales` registry. Ordering
 * therefore has to be decided here. The legacy locales page sorts by `english_name`, so the
 * REST API does the same and uses the slug as a tie breaker to keep the order total and
 * pagination stable.
 *
 * @since 4.2.0
 */
class GP_REST_Locales_Controller extends GP_REST_Controller {

	/**
	 * The base path of the resource.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	protected $rest_base = 'locales';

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
			'/' . $this->rest_base . '/(?P<slug>[A-Za-z0-9_-]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'slug' => array(
							'description' => __( 'Slug of the locale.', 'glotpress' ),
							'type'        => 'string',
							'required'    => true,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<slug>[A-Za-z0-9_-]+)/projects',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_locale_projects' ),
					'permission_callback' => '__return_true',
					'args'                => $this->get_locale_projects_params(),
				),
				'schema' => array( $this, 'get_locale_projects_schema' ),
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

		$params['in_use'] = array(
			'description' => __( 'Limit the results to locales that have at least one translation set.', 'glotpress' ),
			'type'        => 'boolean',
			'default'     => false,
		);

		return $params;
	}

	/**
	 * Returns the locales.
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

		if ( $request->get_param( 'in_use' ) ) {
			$locales = array();

			foreach ( GP::$translation_set->existing_locales() as $locale_slug ) {
				$locale = GP_Locales::by_slug( $locale_slug );

				if ( $locale ) {
					$locales[] = $locale;
				}
			}
		} else {
			$locales = array_values( GP_Locales::locales() );
		}

		usort( $locales, array( $this, 'compare_locales' ) );

		$total = count( $locales );

		$data = array();
		foreach ( array_slice( $locales, $pagination['offset'], $pagination['per_page'] ) as $locale ) {
			$data[] = $this->prepare_response_for_collection(
				$this->prepare_item_for_response( $locale, $request )
			);
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers( $response, $total, $pagination, $request );
	}

	/**
	 * Returns a single locale.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_item( $request ) {
		$locale = GP_Locales::by_slug( $request->get_param( 'slug' ) );

		if ( ! $locale ) {
			return $this->not_found_error(
				'locale',
				__( 'The requested locale could not be found.', 'glotpress' )
			);
		}

		return rest_ensure_response( $this->prepare_item_for_response( $locale, $request ) );
	}

	/**
	 * Retrieves the collection parameters of the locale projects endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array Collection parameters.
	 */
	public function get_locale_projects_params() {
		$params = parent::get_collection_params();

		$params['slug'] = array(
			'description' => __( 'Slug of the locale.', 'glotpress' ),
			'type'        => 'string',
			'required'    => true,
		);

		$params['set'] = array(
			'description'       => __( 'Slug of the translation set to report for each project.', 'glotpress' ),
			'type'              => 'string',
			'default'           => 'default',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		return $params;
	}

	/**
	 * Returns the nested route a pagination link points at.
	 *
	 * The locale projects collection lives under its locale, so the links must keep both the
	 * locale slug and the `/projects` suffix. The locale collection itself is flat: its
	 * links must not gain the suffix, so the request's own route decides which of the two
	 * collections is being paginated.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return string The route, relative to the namespace.
	 */
	protected function get_pagination_route( WP_REST_Request $request ) {
		if ( ! preg_match( '/\/projects$/', (string) $request->get_route() ) ) {
			return $this->rest_base;
		}

		return $this->rest_base . '/' . rawurlencode( (string) $request->get_param( 'slug' ) ) . '/projects';
	}

	/**
	 * Returns the active projects of a locale, with the counts of one of its translation sets.
	 *
	 * One row per active project that has a translation set in the locale with the requested
	 * slug. Every row carries that set's own counts; a parent project does not absorb the
	 * counts of its sub projects, so a client can build any grouping it needs.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_locale_projects( $request ) {
		$locale_slug = (string) $request->get_param( 'slug' );

		if ( ! GP_Locales::by_slug( $locale_slug ) ) {
			return $this->not_found_error(
				'locale',
				__( 'The requested locale could not be found.', 'glotpress' )
			);
		}

		$pagination = $this->get_pagination( $request );
		if ( is_wp_error( $pagination ) ) {
			return $pagination;
		}

		$set_slug = (string) $request->get_param( 'set' );
		if ( '' === $set_slug ) {
			$set_slug = 'default';
		}

		global $wpdb;

		$from  = "FROM {$wpdb->gp_translation_sets} AS ts INNER JOIN {$wpdb->gp_projects} AS p ON p.id = ts.project_id";
		$where = $wpdb->prepare( ' WHERE ts.locale = %s AND ts.slug = %s AND p.active = 1', $locale_slug, $set_slug );

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) {$from} {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		if ( 0 === $total ) {
			return $this->not_found_error(
				'translation_set',
				__( 'The requested locale does not have a translation set with this slug.', 'glotpress' )
			);
		}

		$sets = GP::$translation_set->many(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT ts.* {$from} {$where} ORDER BY p.path ASC, ts.id ASC LIMIT %d OFFSET %d",
				$pagination['per_page'],
				$pagination['offset']
			)
		);

		$projects    = array();
		$project_ids = array_map( 'intval', array_unique( wp_list_pluck( $sets, 'project_id' ) ) );

		if ( $project_ids ) {
			$projects = GP::$project->many(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The list is built from %d placeholders only.
					'SELECT * FROM ' . $wpdb->gp_projects . ' WHERE id IN (' . implode( ',', array_fill( 0, count( $project_ids ), '%d' ) ) . ')',
					$project_ids
				)
			);
			$projects = array_column( $projects, null, 'id' );
		}

		$data = array();
		foreach ( $sets as $set ) {
			if ( ! isset( $projects[ (int) $set->project_id ] ) ) {
				continue;
			}

			$data[] = $this->prepare_response_for_collection(
				$this->prepare_locale_project_for_response( $set, $projects[ (int) $set->project_id ], $request )
			);
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers( $response, $total, $pagination, $request );
	}

	/**
	 * Prepares a locale project row for the response.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Translation_Set $set     The translation set.
	 * @param GP_Project         $project The project.
	 * @param WP_REST_Request    $request The request.
	 * @return WP_REST_Response The response.
	 */
	protected function prepare_locale_project_for_response( $set, $project, $request ) {
		$parent_id = (int) $project->parent_project_id;

		$data = array(
			'project'       => array(
				'id'                  => (int) $project->id,
				'name'                => (string) $project->name,
				'slug'                => (string) $project->slug,
				'path'                => (string) $project->path,
				'description'         => (string) $project->description,
				'parent_project_id'   => $parent_id > 0 ? $parent_id : null,
				'source_url_template' => (string) $project->source_url_template,
				'active'              => (bool) $project->active,
			),
			'set'           => array(
				'id'     => (int) $set->id,
				'name'   => (string) $set->name,
				'slug'   => (string) $set->slug,
				'locale' => (string) $set->locale,
			),
			'waiting_count' => (int) $set->waiting_count(),
			'current_count' => (int) $set->current_count(),
			'fuzzy_count'   => (int) $set->fuzzy_count(),
			'all_count'     => (int) $set->all_count(),
		);

		$response = rest_ensure_response( $data );

		$response->add_link(
			'up',
			rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $data['set']['locale'] )
		);

		$response->add_link(
			'project',
			rest_url( trailingslashit( $this->namespace ) . 'projects/' . $data['project']['id'] )
		);

		$response->add_link(
			'translation-set',
			rest_url( trailingslashit( $this->namespace ) . 'translation-sets/' . $data['set']['id'] )
		);

		return $response;
	}

	/**
	 * Orders locales by English name, then by slug.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Locale $a First locale.
	 * @param GP_Locale $b Second locale.
	 * @return int Comparison result.
	 */
	public function compare_locales( $a, $b ) {
		$by_name = strcmp( (string) $a->english_name, (string) $b->english_name );

		if ( 0 !== $by_name ) {
			return $by_name;
		}

		return strcmp( (string) $a->slug, (string) $b->slug );
	}

	/**
	 * Prepares a locale for the response.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Locale       $item    The locale.
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function prepare_item_for_response( $item, $request ) {
		$data = array(
			'slug'                             => (string) $item->slug,
			'english_name'                     => (string) $item->english_name,
			'native_name'                      => (string) $item->native_name,
			'text_direction'                   => (string) $item->text_direction,
			'lang_code_iso_639_1'              => $this->nullable_string( $item->lang_code_iso_639_1 ),
			'lang_code_iso_639_2'              => $this->nullable_string( $item->lang_code_iso_639_2 ),
			'lang_code_iso_639_3'              => $this->nullable_string( $item->lang_code_iso_639_3 ),
			'country_code'                     => $this->nullable_string( $item->country_code ),
			'wp_locale'                        => $this->nullable_string( $item->wp_locale ),
			'nplurals'                         => (int) $item->nplurals,
			'plural_expression'                => (string) $item->plural_expression,
			'google_code'                      => $this->nullable_string( $item->google_code ),
			'preferred_sans_serif_font_family' => $this->nullable_string( $item->preferred_sans_serif_font_family ),
			'facebook_locale'                  => $this->nullable_string( $item->facebook_locale ),
			'alphabet'                         => (string) $item->alphabet,
			'word_count_type'                  => (string) $item->word_count_type,
		);

		$response = rest_ensure_response( $data );

		$response->add_link(
			'self',
			rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $data['slug'] )
		);

		return $response;
	}

	/**
	 * Retrieves the locale schema.
	 *
	 * @since 4.2.0
	 *
	 * @return array The schema.
	 */
	public function get_item_schema() {
		if ( $this->schema ) {
			return $this->add_additional_fields_schema( $this->schema );
		}

		$nullable_string = array(
			'type'     => array( 'string', 'null' ),
			'context'  => array( 'view' ),
			'readonly' => true,
		);

		$this->schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'glotpress_locale',
			'type'       => 'object',
			'properties' => array(
				'slug'                             => array(
					'description' => __( 'Slug of the locale.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'english_name'                     => array(
					'description' => __( 'English name of the locale.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'native_name'                      => array(
					'description' => __( 'Native name of the locale.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'text_direction'                   => array(
					'description' => __( 'Text direction of the locale, ltr or rtl.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'lang_code_iso_639_1'              => array(
					'description' => __( 'ISO 639-1 language code.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'lang_code_iso_639_2'              => array(
					'description' => __( 'ISO 639-2 language code.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'lang_code_iso_639_3'              => array(
					'description' => __( 'ISO 639-3 language code.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'country_code'                     => array(
					'description' => __( 'ISO 3166 country code.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'wp_locale'                        => array(
					'description' => __( 'WordPress locale code.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'nplurals'                         => array(
					'description' => __( 'Number of plural forms.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'plural_expression'                => array(
					'description' => __( 'Plural expression of the locale.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'google_code'                      => array(
					'description' => __( 'Google translate code.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'preferred_sans_serif_font_family' => $nullable_string,
				'facebook_locale'                  => array(
					'description' => __( 'Facebook locale code.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'alphabet'                         => array(
					'description' => __( 'Alphabet of the locale.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'word_count_type'                  => array(
					'description' => __( 'How the locale counts words.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);

		return $this->add_additional_fields_schema( $this->schema );
	}

	/**
	 * Retrieves the schema of a locale project row.
	 *
	 * @since 4.2.0
	 *
	 * @return array The schema.
	 */
	public function get_locale_projects_schema() {
		$project = array(
			'type'       => 'object',
			'context'    => array( 'view' ),
			'readonly'   => true,
			'properties' => array(
				'id'                  => array(
					'description' => __( 'Unique identifier for the project.', 'glotpress' ),
					'type'        => 'integer',
				),
				'name'                => array(
					'description' => __( 'Name of the project.', 'glotpress' ),
					'type'        => 'string',
				),
				'slug'                => array(
					'description' => __( 'Slug of the project.', 'glotpress' ),
					'type'        => 'string',
				),
				'path'                => array(
					'description' => __( 'Path of the project.', 'glotpress' ),
					'type'        => 'string',
				),
				'description'         => array(
					'description' => __( 'Description of the project.', 'glotpress' ),
					'type'        => 'string',
				),
				'parent_project_id'   => array(
					'description' => __( 'ID of the parent project, or null for a top-level project.', 'glotpress' ),
					'type'        => array( 'integer', 'null' ),
				),
				'source_url_template' => array(
					'description' => __( 'URL template of the source code.', 'glotpress' ),
					'type'        => 'string',
				),
				'active'              => array(
					'description' => __( 'Whether the project is active.', 'glotpress' ),
					'type'        => 'boolean',
				),
			),
		);

		$set = array(
			'type'       => 'object',
			'context'    => array( 'view' ),
			'readonly'   => true,
			'properties' => array(
				'id'     => array(
					'description' => __( 'Unique identifier for the translation set.', 'glotpress' ),
					'type'        => 'integer',
				),
				'name'   => array(
					'description' => __( 'Name of the translation set.', 'glotpress' ),
					'type'        => 'string',
				),
				'slug'   => array(
					'description' => __( 'Slug of the translation set.', 'glotpress' ),
					'type'        => 'string',
				),
				'locale' => array(
					'description' => __( 'Slug of the locale of the translation set.', 'glotpress' ),
					'type'        => 'string',
				),
			),
		);

		$count = array(
			'context'  => array( 'view' ),
			'readonly' => true,
			'type'     => 'integer',
		);

		$schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'glotpress_locale_project',
			'type'       => 'object',
			'properties' => array(
				'project'       => array(
					'description' => __( 'The project.', 'glotpress' ),
					'type'        => 'object',
					'context'     => array( 'view' ),
					'readonly'    => true,
					'properties'  => $project['properties'],
				),
				'set'           => array(
					'description' => __( 'The translation set the counts belong to.', 'glotpress' ),
					'type'        => 'object',
					'context'     => array( 'view' ),
					'readonly'    => true,
					'properties'  => $set['properties'],
				),
				'waiting_count' => array(
					'description' => __( 'Number of waiting translations in the set.', 'glotpress' ),
				) + $count,
				'current_count' => array(
					'description' => __( 'Number of current translations in the set.', 'glotpress' ),
				) + $count,
				'fuzzy_count'   => array(
					'description' => __( 'Number of fuzzy translations in the set.', 'glotpress' ),
				) + $count,
				'all_count'     => array(
					'description' => __( 'Number of originals in the project.', 'glotpress' ),
				) + $count,
			),
		);

		return $this->add_additional_fields_schema( $schema );
	}
}
