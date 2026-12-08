<?php
/**
 * GlotPress REST API locales controller.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Handles the read-only locales and single locale endpoints.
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
}
