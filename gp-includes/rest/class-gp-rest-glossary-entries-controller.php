<?php
/**
 * GlotPress REST API glossary entries controller.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Handles the read-only glossary entry endpoints.
 *
 * @since 4.2.0
 */
class GP_REST_Glossary_Entries_Controller extends GP_REST_Controller {

	/**
	 * The base path of the resource.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	protected $rest_base = 'glossary-entries';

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
							'description' => __( 'Unique identifier for the glossary entry.', 'glotpress' ),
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
					'permission_callback' => array( $this, 'check_update_permission' ),
					'args'                => array(
						'id' => array(
							'description' => __( 'Unique identifier for the glossary entry.', 'glotpress' ),
							'type'        => 'integer',
							'required'    => true,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/import',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'import_items' ),
					'permission_callback' => array( $this, 'check_create_permission' ),
					'args'                => $this->get_import_params(),
				),
				'schema' => array( $this, 'get_import_report_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/import-file',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'import_items_from_file' ),
					'permission_callback' => array( $this, 'check_create_permission' ),
					'args'                => $this->get_import_file_params(),
				),
				'schema' => array( $this, 'get_import_report_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/export',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'export_items' ),
					'permission_callback' => '__return_true',
					'args'                => $this->get_glossary_id_params(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/export-file',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'export_file_item' ),
					'permission_callback' => '__return_true',
					'args'                => $this->get_glossary_id_params(),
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

		$params['glossary_id'] = array(
			'description'       => __( 'Glossary to list the entries of. Required unless `translation_set_id` and `extended` are used.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 1,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['translation_set_id'] = array(
			'description'       => __( 'Translation set whose effective glossary is listed. Only valid with `extended=true`.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 1,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['extended'] = array(
			'description'       => __( 'Merge the project glossary with the locale glossary, as the translation editor does. Requires `translation_set_id` instead of `glossary_id`.', 'glotpress' ),
			'type'              => 'boolean',
			'default'           => false,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['term'] = array(
			'description'       => __( 'Only return the entries whose term matches exactly, case-insensitively.', 'glotpress' ),
			'type'              => 'string',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		return $params;
	}

	/**
	 * Returns the glossary entries.
	 *
	 * A caller either names a glossary with `glossary_id`, or asks for the merged glossary the
	 * editor uses with `translation_set_id` + `extended=true`. The two are mutually exclusive:
	 * an extended listing spans more than one glossary, so a single `glossary_id` would
	 * contradict the result.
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

		$glossary_id = $request->get_param( 'glossary_id' );
		$set_id      = $request->get_param( 'translation_set_id' );
		$extended    = (bool) $request->get_param( 'extended' );

		if ( $extended && null === $set_id ) {
			return $this->invalid_param_error( __( 'The extended parameter requires a translation_set_id.', 'glotpress' ) );
		}

		if ( ! $extended && null !== $set_id ) {
			return $this->invalid_param_error( __( 'The translation_set_id parameter requires extended=true. Use glossary_id to list a single glossary.', 'glotpress' ) );
		}

		if ( ! $extended && null === $glossary_id ) {
			return $this->invalid_param_error( __( 'Either glossary_id, or translation_set_id with extended=true, is required.', 'glotpress' ) );
		}

		$term = $request->get_param( 'term' );

		if ( $extended ) {
			return $this->get_extended_items( (int) $set_id, $term, $pagination, $request );
		}

		$glossary = (int) $glossary_id > 0 ? GP::$glossary->get( (int) $glossary_id ) : false;

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		$where = '';

		global $wpdb;

		if ( null !== $term ) {
			$where .= $wpdb->prepare( ' AND LOWER(term) = LOWER(%s)', $term );
		}

		$total = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->gp_glossary_entries} WHERE glossary_id = %d {$where}", $glossary->id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		$entries = GP::$glossary_entry->many(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM {$wpdb->gp_glossary_entries} WHERE glossary_id = %d {$where} ORDER BY term ASC, part_of_speech ASC, id ASC LIMIT %d OFFSET %d",
				$glossary->id,
				$pagination['per_page'],
				$pagination['offset']
			)
		);

		$data = array();
		foreach ( $entries as $entry ) {
			$data[] = $this->prepare_response_for_collection(
				$this->prepare_item_for_response( $entry, $request )
			);
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers( $response, $total, $pagination, $request );
	}

	/**
	 * Returns the merged entries of a translation set's effective and locale glossaries.
	 *
	 * Mirrors the legacy `extended=1` behaviour: the project glossary is used, falling back to
	 * a parent project's glossary, and the locale glossary's entries are merged in without
	 * overriding a project entry with the same term and part of speech.
	 *
	 * @since 4.2.0
	 *
	 * @param int             $set_id     The translation set ID.
	 * @param string|null     $term       Optional exact term filter.
	 * @param array           $pagination Pagination data.
	 * @param WP_REST_Request $request    The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	protected function get_extended_items( $set_id, $term, $pagination, $request ) {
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

		$locale_glossary = GP::$glossary->by_locale_and_set_slug( $set->locale, $set->slug );

		if ( $locale_glossary && $glossary && (int) $locale_glossary->id === (int) $glossary->id ) {
			$locale_glossary = false;
		}

		$entries = array();

		if ( $glossary ) {
			$entries = $this->entries_for_glossary( $glossary, $term );
		}

		if ( $locale_glossary ) {
			$entries = $this->entries_for_glossary( $locale_glossary, $term, $entries );
		}

		$total = count( $entries );

		$entries = array_slice( $entries, $pagination['offset'], $pagination['per_page'] );

		$data = array();
		foreach ( $entries as $entry ) {
			$data[] = $this->prepare_response_for_collection(
				$this->prepare_item_for_response( $entry, $request )
			);
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers( $response, $total, $pagination, $request );
	}

	/**
	 * Returns the entries of a glossary, optionally merged into an existing list.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Glossary $glossary The glossary.
	 * @param string|null $term     Optional exact term filter.
	 * @param array       $entries  Optional. Entries to merge into. Default empty array.
	 * @return GP_Glossary_Entry[] The entries.
	 */
	protected function entries_for_glossary( $glossary, $term, $entries = array() ) {
		$found = null === $term
			? GP::$glossary_entry->by_glossary_id( $glossary->id )
			: GP::$glossary_entry->by_glossary_id_and_term( $glossary->id, $term );

		if ( ! empty( $entries ) ) {
			$found = GP_Glossary::merge_entries( $entries, $found );
		}

		usort(
			$found,
			function ( $a, $b ) {
				$by_term = strcasecmp( (string) $a->term, (string) $b->term );
				if ( 0 !== $by_term ) {
					return $by_term;
				}

				$by_speech = strcasecmp( (string) $a->part_of_speech, (string) $b->part_of_speech );
				if ( 0 !== $by_speech ) {
					return $by_speech;
				}

				return (int) $a->id - (int) $b->id;
			}
		);

		return $found;
	}

	/**
	 * Returns a single glossary entry.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_item( $request ) {
		$id = (int) $request->get_param( 'id' );

		$entry = $id > 0 ? GP::$glossary_entry->get( $id ) : false;

		if ( ! $entry ) {
			return $this->not_found_error(
				'glossary_entry',
				__( 'Invalid glossary entry ID.', 'glotpress' )
			);
		}

		return rest_ensure_response( $this->prepare_item_for_response( $entry, $request ) );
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
			'glossary_id'    => array(
				'description'       => __( 'Glossary to add the entry to.', 'glotpress' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'term'           => array(
				'description'       => __( 'The glossary term, in ASCII characters.', 'glotpress' ),
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => array( $this, 'validate_term' ),
			),
			'translation'    => array(
				'description'       => __( 'Translation of the term.', 'glotpress' ),
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'part_of_speech' => array(
				'description'       => __( 'Part of speech of the term.', 'glotpress' ),
				'type'              => 'string',
				'enum'              => array_keys( GP::$glossary_entry->parts_of_speech ),
				'default'           => 'noun',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'comment'        => array(
				'description'       => __( 'Comment about the term.', 'glotpress' ),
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
	 * Everything except the ID is optional: a PATCH changes only the sent keys.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_update_params() {
		$params = array(
			'id' => array(
				'description' => __( 'Unique identifier for the glossary entry.', 'glotpress' ),
				'type'        => 'integer',
				'required'    => true,
			),
		);

		$update = array_diff_key( $this->get_create_params(), array( 'glossary_id' => '' ) );
		unset( $update['term']['required'] );

		// A PATCH changes only the sent keys. The create defaults would be injected by
		// WordPress before the callback and silently overwrite the stored values.
		foreach ( $update as $name => $param ) {
			unset( $update[ $name ]['default'] );
		}

		return $params + $update;
	}

	/**
	 * Validates the term argument against the model's own rule: a term must not be empty and
	 * must consist of printable characters.
	 *
	 * @since 4.2.0
	 *
	 * @param string $term The term.
	 * @return true|WP_Error True when valid, an error otherwise.
	 */
	public function validate_term( $term ) {
		$term = (string) $term;

		// The model trims the term before validating it, so a blank term is empty there too.
		if ( '' === trim( $term ) ) {
			return new WP_Error(
				'rest_invalid_param',
				__( 'The term must not be empty.', 'glotpress' ),
				array( 'status' => 400 )
			);
		}

		if ( ! gp_is_ascii_string( $term ) ) {
			return new WP_Error(
				'rest_invalid_param',
				__( 'The term must consist of printable characters.', 'glotpress' ),
				array( 'status' => 400 )
			);
		}

		return true;
	}

	/**
	 * Checks whether the current user may add an entry to a glossary.
	 *
	 * The gate is the legacy one: the approve right on the glossary's translation set.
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

		$glossary_id = $request->get_param( 'glossary_id' );

		if ( null === $glossary_id || ! is_numeric( $glossary_id ) ) {
			return true;
		}

		$glossary = GP::$glossary->get( (int) $glossary_id );

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		return $this->check_permission( 'approve', 'translation-set', (int) $glossary->translation_set_id );
	}

	/**
	 * Checks whether the current user may edit or delete one glossary entry.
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

		$id = $request->get_param( 'id' );

		if ( null === $id || ! is_numeric( $id ) ) {
			return true;
		}

		$entry = GP::$glossary_entry->get( (int) $id );

		if ( ! $entry ) {
			return $this->not_found_error(
				'glossary_entry',
				__( 'Invalid glossary entry ID.', 'glotpress' )
			);
		}

		$glossary = GP::$glossary->get( (int) $entry->glossary_id );

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary_entry',
				__( 'Invalid glossary entry ID.', 'glotpress' )
			);
		}

		return $this->check_permission( 'approve', 'translation-set', (int) $glossary->translation_set_id );
	}

	/**
	 * Adds an entry to a glossary.
	 *
	 * Reproduces the legacy add flow: the entry is validated against the model's rules, an
	 * entry identical in term, translation and part of speech is refused, and the creator is
	 * recorded as the last editor.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function create_item( $request ) {
		$glossary = GP::$glossary->get( (int) $request->get_param( 'glossary_id' ) );

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		$duplicate = GP::$glossary_entry->find_one(
			array(
				'glossary_id'    => $glossary->id,
				'term'           => (string) $request->get_param( 'term' ),
				'translation'    => (string) $request->get_param( 'translation' ),
				'part_of_speech' => (string) $request->get_param( 'part_of_speech' ),
			)
		);

		if ( $duplicate ) {
			return new WP_Error(
				'glotpress_duplicate_glossary_entry',
				__( 'Identical glossary entry already exists.', 'glotpress' ),
				array( 'status' => 409 )
			);
		}

		$entry = GP::$glossary_entry->create_and_select(
			array(
				'glossary_id'    => $glossary->id,
				'term'           => (string) $request->get_param( 'term' ),
				'translation'    => (string) $request->get_param( 'translation' ),
				'part_of_speech' => (string) $request->get_param( 'part_of_speech' ),
				'comment'        => (string) $request->get_param( 'comment' ),
				'last_edited_by' => get_current_user_id(),
			)
		);

		if ( ! $entry || ! $entry->validate() ) {
			if ( $entry ) {
				$entry->delete();
			}

			return new WP_Error(
				'glotpress_glossary_entry_storage_failed',
				__( 'Error in creating glossary entry!', 'glotpress' ),
				array( 'status' => 500 )
			);
		}

		$response = rest_ensure_response( $this->prepare_item_for_response( $entry, $request ) );
		$response->set_status( 201 );
		$response->header( 'Location', rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $entry->id ) );

		return $response;
	}

	/**
	 * Updates a glossary entry.
	 *
	 * Only the sent keys change; the entry stays in its glossary, like the legacy edit flow,
	 * where a client-supplied glossary_id must not move it elsewhere.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function update_item( $request ) {
		$entry = GP::$glossary_entry->get( (int) $request->get_param( 'id' ) );

		if ( ! $entry ) {
			return $this->not_found_error(
				'glossary_entry',
				__( 'Invalid glossary entry ID.', 'glotpress' )
			);
		}

		foreach ( array( 'term', 'translation', 'part_of_speech', 'comment' ) as $field ) {
			if ( null !== $request->get_param( $field ) ) {
				$entry->$field = (string) $request->get_param( $field );
			}
		}

		$entry->last_edited_by = get_current_user_id();

		$saved = $entry->validate() ? $entry->save() : false;

		if ( null === $saved || false === $saved ) {
			return new WP_Error(
				'glotpress_glossary_entry_storage_failed',
				__( 'Error in saving glossary entry!', 'glotpress' ),
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response( $this->prepare_item_for_response( $entry, $request ) );
	}

	/**
	 * Deletes a glossary entry.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function delete_item( $request ) {
		$entry = GP::$glossary_entry->get( (int) $request->get_param( 'id' ) );

		if ( ! $entry ) {
			return $this->not_found_error(
				'glossary_entry',
				__( 'Invalid glossary entry ID.', 'glotpress' )
			);
		}

		if ( ! $entry->delete() ) {
			return new WP_Error(
				'glotpress_glossary_entry_storage_failed',
				__( 'Error in deleting glossary entry!', 'glotpress' ),
				array( 'status' => 500 )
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
			'glossary_id' => $this->get_glossary_id_param(),
			'content'     => array(
				'description'       => __( 'The CSV text: a header row, then one entry per row — term, translation, part of speech, comment.', 'glotpress' ),
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Retrieves the arguments of the file import endpoint.
	 *
	 * The uploaded file is validated in the callback: WordPress does not merge multipart
	 * fields into the body parameters, so the `file` argument is checked against
	 * `get_file_params()` explicitly.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_import_file_params() {
		return array(
			'glossary_id' => $this->get_glossary_id_param(),
		);
	}

	/**
	 * Retrieves the shared glossary_id argument of the export endpoints.
	 *
	 * @since 4.2.0
	 *
	 * @return array The argument.
	 */
	public function get_glossary_id_params() {
		return array(
			'glossary_id' => $this->get_glossary_id_param(),
		);
	}

	/**
	 * Builds the glossary_id argument definition.
	 *
	 * @since 4.2.0
	 *
	 * @return array The argument.
	 */
	protected function get_glossary_id_param() {
		return array(
			'description'       => __( 'Unique identifier for the glossary.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 1,
			'required'          => true,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);
	}

	/**
	 * Imports glossary entries from CSV text in the request body.
	 *
	 * The parser is the one the legacy import screen runs, `GP_Glossary_Entry::import_entries_from_csv()`,
	 * so a CSV file behaves identically wherever it enters GlotPress.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function import_items( $request ) {
		$glossary = GP::$glossary->get( (int) $request->get_param( 'glossary_id' ) );

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		$set = GP::$translation_set->get( (int) $glossary->translation_set_id );

		if ( ! $set ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		// The request's CSV text goes through a temp file, like the legacy import's upload;
		// WP_Filesystem is not loaded for REST requests and wp_tempnam() is an admin-only
		// helper, so the plain temp-file API is used.
		$file = tempnam( get_temp_dir(), 'gp-glossary-import' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( ! $file || false === file_put_contents( $file, (string) $request->get_param( 'content' ) ) ) {
			if ( $file ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				unlink( $file );
			}

			return new WP_Error(
				'glotpress_glossary_entry_storage_failed',
				__( 'Error in reading glossary entries!', 'glotpress' ),
				array( 'status' => 500 )
			);
		}

		$report = $this->import_from_csv_file( $file, $glossary, $set );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- wp_delete_file() is an admin-only helper.
		unlink( $file );

		return $report;
	}

	/**
	 * Imports glossary entries from an uploaded CSV file.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function import_items_from_file( $request ) {
		$glossary = GP::$glossary->get( (int) $request->get_param( 'glossary_id' ) );

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		$set = GP::$translation_set->get( (int) $glossary->translation_set_id );

		if ( ! $set ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		$file_params = $request->get_file_params();
		$file        = isset( $file_params['file'] ) && is_array( $file_params['file'] ) ? $file_params['file'] : null;

		if (
			! isset( $file['tmp_name'] ) ||
			! is_string( $file['tmp_name'] ) ||
			'' === $file['tmp_name'] ||
			( isset( $file['error'] ) && UPLOAD_ERR_OK !== $file['error'] ) ||
			! is_readable( $file['tmp_name'] )
		) {
			return new WP_Error(
				'rest_invalid_param',
				__( 'The file argument is required and must be an uploaded CSV file.', 'glotpress' ),
				array( 'status' => 400 )
			);
		}

		return $this->import_from_csv_file( $file['tmp_name'], $glossary, $set );
	}

	/**
	 * Runs the shared CSV importer and builds the import report.
	 *
	 * @since 4.2.0
	 *
	 * @param string             $file     The path of the CSV file.
	 * @param GP_Glossary        $glossary The glossary to import into.
	 * @param GP_Translation_Set $set The glossary's translation set.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	protected function import_from_csv_file( $file, $glossary, $set ) {
		$result = GP::$glossary_entry->import_entries_from_csv( $file, (int) $glossary->id, $set->locale, get_current_user_id() );

		if ( null === $result ) {
			return new WP_Error(
				'glotpress_import_failed',
				__( 'The CSV file could not be read.', 'glotpress' ),
				array( 'status' => 422 )
			);
		}

		if ( false === $result ) {
			return new WP_Error(
				'glotpress_import_failed',
				__( 'Unexpected values in the CSV file header row.', 'glotpress' ),
				array( 'status' => 422 )
			);
		}

		$errors = array();
		foreach ( $result['invalid'] as $invalid_entry ) {
			$errors[] = array(
				'term' => '' === $invalid_entry['term'] ? null : (string) $invalid_entry['term'],
				'row'  => (int) $invalid_entry['row'],
			);
		}

		return rest_ensure_response(
			array(
				'glossary_id' => (int) $glossary->id,
				'imported'    => (int) $result['added'],
				'invalid'     => count( $result['invalid'] ),
				'existing'    => (int) $result['existing'],
				'errors'      => $errors,
			)
		);
	}

	/**
	 * Returns every entry of a glossary, ordered by term.
	 *
	 * An export is a whole glossary, so the list is not paginated.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function export_items( $request ) {
		$glossary = GP::$glossary->get( (int) $request->get_param( 'glossary_id' ) );

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		$data = array();

		foreach ( GP::$glossary_entry->by_glossary_id( $glossary->id ) as $entry ) {
			$data[] = $this->prepare_response_for_collection(
				$this->prepare_item_for_response( $entry, $request )
			);
		}

		return rest_ensure_response( $data );
	}

	/**
	 * Returns the URL of the CSV download route for a glossary.
	 *
	 * The download itself is the legacy non-REST route, which stays alive: the REST response
	 * is JSON, and the client follows the URL to fetch the file.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function export_file_item( $request ) {
		$glossary = GP::$glossary->get( (int) $request->get_param( 'glossary_id' ) );

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		$set = GP::$translation_set->get( (int) $glossary->translation_set_id );

		if ( ! $set ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		if ( (int) $set->project_id > 0 ) {
			$project = GP::$project->get( (int) $set->project_id );

			if ( ! $project ) {
				return $this->not_found_error(
					'project',
					__( 'Invalid project ID.', 'glotpress' )
				);
			}

			$url      = home_url( gp_url_join( gp_url_project_locale( $project->path, $set->locale, $set->slug ), array( 'glossary', '-export' ) ) );
			$filename = sprintf( '%s-%s-glossary.csv', str_replace( '/', '-', $project->path ), $set->locale );
		} else {
			// A locale glossary exports through the languages route.
			$url      = home_url( gp_url( gp_url_join( 'languages', $set->locale, $set->slug, 'glossary', '-export' ) ) );
			$filename = sprintf( '%s-glossary.csv', $set->locale );
		}

		return rest_ensure_response(
			array(
				'url'      => $url,
				'format'   => 'csv',
				'filename' => $filename,
			)
		);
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
				'title'      => 'glotpress_glossary_entry_import_report',
				'type'       => 'object',
				'properties' => array(
					'glossary_id' => array(
						'description' => __( 'The glossary the entries were imported into.', 'glotpress' ),
						'type'        => 'integer',
					),
					'imported'    => array(
						'description' => __( 'The number of entries added.', 'glotpress' ),
						'type'        => 'integer',
					),
					'invalid'     => array(
						'description' => __( 'The number of rows skipped because they are invalid.', 'glotpress' ),
						'type'        => 'integer',
					),
					'existing'    => array(
						'description' => __( 'The number of rows skipped because identical entries exist.', 'glotpress' ),
						'type'        => 'integer',
					),
					'errors'      => array(
						'description' => __( 'The invalid rows, as `term` (null when blank) and `row` (the row number in the file).', 'glotpress' ),
						'type'        => 'array',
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
				'title'      => 'glotpress_glossary_entry_export_file',
				'type'       => 'object',
				'properties' => array(
					'url'      => array(
						'description' => __( 'The URL of the CSV download route.', 'glotpress' ),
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
	 * Creates an error for an argument combination that cannot be satisfied.
	 *
	 * @since 4.2.0
	 *
	 * @param string $message The message.
	 * @return WP_Error The error.
	 */
	protected function invalid_param_error( $message ) {
		return new WP_Error( 'rest_invalid_param', $message, array( 'status' => 400 ) );
	}

	/**
	 * Prepares a glossary entry for the response.
	 *
	 * The editor-only fields (`last_edited_by`, `user_login`, `user_display_name`) are not
	 * exposed: they add no value to a read-only glossary and would disclose who edited what.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Glossary_Entry $item    The glossary entry.
	 * @param WP_REST_Request   $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function prepare_item_for_response( $item, $request ) {
		$data = array(
			'id'             => (int) $item->id,
			'glossary_id'    => (int) $item->glossary_id,
			'term'           => (string) $item->term,
			'part_of_speech' => (string) $item->part_of_speech,
			'translation'    => (string) $item->translation,
			'comment'        => (string) $item->comment,
			'date_modified'  => null === $item->date_modified ? null : (string) $item->date_modified,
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
			rest_url( trailingslashit( $this->namespace ) . 'glossaries/' . $data['glossary_id'] )
		);

		return $response;
	}

	/**
	 * Retrieves the glossary entry schema.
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
			'title'      => 'glotpress_glossary_entry',
			'type'       => 'object',
			'properties' => array(
				'id'             => array(
					'description' => __( 'Unique identifier for the glossary entry.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'glossary_id'    => array(
					'description' => __( 'ID of the glossary the entry belongs to.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'term'           => array(
					'description' => __( 'Glossary term.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'part_of_speech' => array(
					'description' => __( 'Part of speech of the term.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'translation'    => array(
					'description' => __( 'Translation of the term.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'comment'        => array(
					'description' => __( 'Comment about the term.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'date_modified'  => array(
					'description' => __( 'Date the entry was last modified.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);

		return $this->add_additional_fields_schema( $this->schema );
	}
}
