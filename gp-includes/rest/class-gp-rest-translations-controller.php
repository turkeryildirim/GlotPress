<?php
/**
 * GlotPress REST API translations controller.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Handles the read-only translation endpoints.
 *
 * Translations are always scoped to a translation set: without one the query would scan the
 * whole table, and no client needs a global translation feed.
 *
 * @since 4.2.0
 */
class GP_REST_Translations_Controller extends GP_REST_Controller {

	/**
	 * The base path of the resource.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	protected $rest_base = 'translations';

	/**
	 * The scopes the `term` filter can search.
	 *
	 * @since 4.2.0
	 * @var array
	 */
	const TERM_SCOPES = array( 'any', 'originals', 'translations', 'context', 'references', 'both' );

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
							'description' => __( 'Unique identifier for the translation.', 'glotpress' ),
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
			'description'       => __( 'Translation set to list the translations of.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 1,
			'required'          => true,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['status'] = array(
			'description'       => __( 'Limit results to translations with this status.', 'glotpress' ),
			'type'              => 'string',
			'enum'              => GP_Translation::$statuses,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['original_id'] = array(
			'description'       => __( 'Limit results to the translations of this original.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 1,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['user_id'] = array(
			'description'       => __( 'Limit results to translations last modified by this user.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 1,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['term'] = array(
			'description'       => __( 'Limit results to translations matching this string.', 'glotpress' ),
			'type'              => 'string',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['term_scope'] = array(
			'description'       => __( 'Where the term is searched: any, originals, translations, context, references or both.', 'glotpress' ),
			'type'              => 'string',
			'enum'              => self::TERM_SCOPES,
			'default'           => 'any',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['priority'] = array(
			'description'       => __( 'Limit results to translations whose original has any of these priorities: -2 hidden, -1 low, 0 normal, 1 high.', 'glotpress' ),
			'type'              => 'array',
			'items'             => array(
				'type' => 'integer',
				'enum' => array( -2, -1, 0, 1 ),
			),
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['warnings'] = array(
			'description'       => __( 'Limit results to translations that have warnings (true) or none (false).', 'glotpress' ),
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['with_context'] = array(
			'description'       => __( 'Only return translations whose original has a context.', 'glotpress' ),
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['with_comment'] = array(
			'description'       => __( 'Only return translations whose original has an extracted comment.', 'glotpress' ),
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['with_plural'] = array(
			'description'       => __( 'Only return translations whose original has a plural form.', 'glotpress' ),
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['before_date_added'] = array(
			'description'       => __( 'Only return translations added after this MySQL datetime.', 'glotpress' ),
			'type'              => 'string',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		return $params;
	}

	/**
	 * Returns the translations of a translation set.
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

		$set_id = (int) $request->get_param( 'translation_set_id' );

		$set = $set_id > 0 ? GP::$translation_set->get( $set_id ) : false;

		if ( ! $set ) {
			return $this->not_found_error(
				'translation_set',
				__( 'Invalid translation set ID.', 'glotpress' )
			);
		}

		$where = $this->build_where( $request, $set );

		global $wpdb;

		$from = "FROM {$wpdb->gp_translations} AS t INNER JOIN {$wpdb->gp_originals} AS o ON o.id = t.original_id";

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) {$from} WHERE 1=1 {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT t.*, o.singular, o.plural, o.context, o.references, o.comment, o.priority, o.status AS original_status, o.date_added AS original_added {$from} WHERE 1=1 {$where} ORDER BY t.id ASC LIMIT %d OFFSET %d",
				$pagination['per_page'],
				$pagination['offset']
			)
		);

		$data = array();
		foreach ( $rows as $row ) {
			$data[] = $this->prepare_response_for_collection(
				$this->prepare_row_for_response( $row, $request )
			);
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers( $response, $total, $pagination, $request );
	}

	/**
	 * Returns a single translation.
	 *
	 * A translation of a hidden original is reported as not found rather than forbidden for a
	 * caller without write access, so its existence is not disclosed.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_item( $request ) {
		$id = (int) $request->get_param( 'id' );

		if ( $id < 1 ) {
			return $this->not_found_error(
				'translation',
				__( 'Invalid translation ID.', 'glotpress' )
			);
		}

		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT t.*, o.singular, o.plural, o.context, o.references, o.comment, o.priority, o.status AS original_status, o.date_added AS original_added, o.project_id
				FROM {$wpdb->gp_translations} AS t
				INNER JOIN {$wpdb->gp_originals} AS o ON o.id = t.original_id
				WHERE t.id = %d",
				$id
			)
		);

		if ( ! $row || ! $this->can_view( $row ) ) {
			return $this->not_found_error(
				'translation',
				__( 'Invalid translation ID.', 'glotpress' )
			);
		}

		return rest_ensure_response( $this->prepare_row_for_response( $row, $request ) );
	}

	/**
	 * Checks whether the current user may see a translation row.
	 *
	 * Hidden originals (priority `-2`) are only visible to users who can write to the project.
	 *
	 * @since 4.2.0
	 *
	 * @param object $row Row with `project_id` and `priority`.
	 * @return bool Whether it may be viewed.
	 */
	protected function can_view( $row ) {
		if ( -2 !== (int) $row->priority ) {
			return true;
		}

		return GP::$permission->current_user_can( 'write', 'project', (int) $row->project_id );
	}

	/**
	 * Builds the WHERE clause for the collection query.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request    $request The request.
	 * @param GP_Translation_Set $set     The translation set being listed.
	 * @return string The WHERE clause, including the leading `AND`s.
	 */
	protected function build_where( $request, $set ) {
		global $wpdb;

		$where  = $wpdb->prepare( ' AND t.translation_set_id = %d AND o.project_id = %d', $set->id, $set->project_id );
		$where .= " AND o.status = '+active'";

		$status = $request->get_param( 'status' );
		if ( null !== $status ) {
			$where .= $wpdb->prepare( ' AND t.status = %s', $status );
		}

		$original_id = $request->get_param( 'original_id' );
		if ( null !== $original_id ) {
			$where .= $wpdb->prepare( ' AND o.id = %d', $original_id );
		}

		$user_id = $request->get_param( 'user_id' );
		if ( null !== $user_id ) {
			$where .= $wpdb->prepare( ' AND t.user_id = %d', $user_id );
		}

		$term = $request->get_param( 'term' );
		if ( null !== $term ) {
			$like   = '%' . $wpdb->esc_like( $term ) . '%';
			$scope  = $request->get_param( 'term_scope' );
			$fields = $this->term_fields( $scope );

			$conditions = array();
			foreach ( $fields as $field ) {
				$conditions[] = $wpdb->prepare( "{$field} LIKE %s", $like ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}

			$where .= ' AND ( ' . implode( ' OR ', $conditions ) . ' )';
		}

		$priorities = $request->get_param( 'priority' );
		if ( ! empty( $priorities ) ) {
			$priorities = array_map( 'intval', (array) $priorities );
			$where     .= ' AND o.priority IN ( ' . implode( ', ', $priorities ) . ' )';
		}

		$warnings = $request->get_param( 'warnings' );
		if ( null !== $warnings ) {
			$where .= $warnings
				? " AND t.warnings IS NOT NULL AND t.warnings != ''"
				: ' AND t.warnings IS NULL';
		}

		if ( $request->get_param( 'with_context' ) ) {
			$where .= ' AND o.context IS NOT NULL';
		}

		if ( $request->get_param( 'with_comment' ) ) {
			$where .= ' AND o.comment IS NOT NULL AND o.comment != \'\'';
		}

		if ( $request->get_param( 'with_plural' ) ) {
			$where .= ' AND o.plural IS NOT NULL';
		}

		$before = $request->get_param( 'before_date_added' );
		if ( null !== $before ) {
			$where .= $wpdb->prepare( ' AND t.date_added > %s', $before );
		}

		// Hidden originals are not disclosed to callers without write access.
		if ( ! GP::$permission->current_user_can( 'write', 'project', (int) $set->project_id ) ) {
			$where .= ' AND o.priority > -2';
		}

		return $where;
	}

	/**
	 * Returns the columns a term scope searches.
	 *
	 * The names mirror the scopes `GP_Translation::for_translation()` accepts, so filtering
	 * here and filtering in the editor mean the same thing.
	 *
	 * @since 4.2.0
	 *
	 * @param string $scope One of `TERM_SCOPES`.
	 * @return string[] Column names.
	 */
	protected function term_fields( $scope ) {
		switch ( $scope ) {
			case 'originals':
				return array( 'o.singular', 'o.plural' );
			case 'translations':
				return array( 't.translation_0', 't.translation_1' );
			case 'context':
				return array( 'o.context' );
			case 'references':
				return array( 'o.references' );
			case 'both':
				return array( 'o.singular', 't.translation_0', 'o.plural', 't.translation_1' );
			default:
				return array( 'o.singular', 't.translation_0', 'o.plural', 't.translation_1', 'o.context', 'o.references' );
		}
	}

	/**
	 * Cache of translation sets by ID, to avoid refetching one per row.
	 *
	 * @since 4.2.0
	 * @var array
	 */
	protected $set_cache = array();

	/**
	 * Prepares a joined translation/original row for the response.
	 *
	 * @since 4.2.0
	 *
	 * @param object          $row     Row with translation and original columns.
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function prepare_row_for_response( $row, $request ) {
		$set_id = (int) $row->translation_set_id;

		if ( ! isset( $this->set_cache[ $set_id ] ) ) {
			$this->set_cache[ $set_id ] = GP::$translation_set->get( $set_id );
		}

		$set    = $this->set_cache[ $set_id ];
		$locale = $set ? GP_Locales::by_slug( $set->locale ) : null;
		$count  = $locale ? (int) $locale->nplurals : 2;

		$forms = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$field   = 'translation_' . $i;
			$forms[] = isset( $row->$field ) ? (string) $row->$field : null;
		}

		$data = array(
			'id'                 => (int) $row->id,
			'original_id'        => (int) $row->original_id,
			'translation_set_id' => (int) $row->translation_set_id,
			'user_id'            => null === $row->user_id ? null : (int) $row->user_id,
			'status'             => (string) $row->status,
			'translations'       => $forms,
			'singular'           => (string) $row->singular,
			'plural'             => null === $row->plural ? null : (string) $row->plural,
			'context'            => null === $row->context ? null : (string) $row->context,
			'references'         => $this->split_references( $row->references ),
			'extracted_comments' => null === $row->comment ? null : (string) $row->comment,
			'priority'           => (int) $row->priority,
			'original_status'    => '-obsolete' === $row->original_status ? 'obsolete' : 'active',
			'date_added'         => (string) $row->date_added,
			'date_modified'      => null === $row->date_modified ? null : (string) $row->date_modified,
			'warnings'           => empty( $row->warnings ) ? null : maybe_unserialize( $row->warnings ),
			'row_id'             => (int) $row->original_id . '-' . (int) $row->id,
			'user'               => $this->user_summary( $row->user_id ),
			'user_last_modified' => $this->user_summary( $row->user_id_last_modified ),
			'flags'              => $this->flags( (int) $row->priority ),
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

		$response->add_link(
			'original',
			rest_url( trailingslashit( $this->namespace ) . 'originals/' . $data['original_id'] )
		);

		return $response;
	}

	/**
	 * Builds the public summary of a user.
	 *
	 * Email and roles are never exposed.
	 *
	 * @since 4.2.0
	 *
	 * @param int|null $user_id The user ID.
	 * @return array|null The summary, or null when there is no user.
	 */
	protected function user_summary( $user_id ) {
		$user_id = (int) $user_id;

		if ( $user_id < 1 ) {
			return null;
		}

		$user = get_userdata( $user_id );

		if ( ! $user ) {
			return null;
		}

		return array(
			'id'            => (int) $user->ID,
			'user_login'    => (string) $user->user_login,
			'display_name'  => (string) $user->display_name,
			'user_nicename' => (string) $user->user_nicename,
		);
	}

	/**
	 * Builds the flags list of a translation.
	 *
	 * @since 4.2.0
	 *
	 * @param int $priority Priority of the original.
	 * @return string[] Flags.
	 */
	protected function flags( $priority ) {
		if ( 0 === $priority || ! isset( GP_Original::$priorities[ $priority ] ) ) {
			return array();
		}

		return array( 'gp-priority: ' . GP_Original::$priorities[ $priority ] );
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
	 * Retrieves the translation schema.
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

		$user_summary = array(
			'type'       => array( 'object', 'null' ),
			'context'    => array( 'view' ),
			'readonly'   => true,
			'properties' => array(
				'id'            => array( 'type' => 'integer' ),
				'user_login'    => array( 'type' => 'string' ),
				'display_name'  => array( 'type' => 'string' ),
				'user_nicename' => array( 'type' => 'string' ),
			),
		);

		$this->schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'glotpress_translation',
			'type'       => 'object',
			'properties' => array(
				'id'                 => array(
					'description' => __( 'Unique identifier for the translation.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'original_id'        => array(
					'description' => __( 'ID of the original the translation belongs to.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'translation_set_id' => array(
					'description' => __( 'ID of the translation set the translation belongs to.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'user_id'            => array(
					'description' => __( 'ID of the user who last modified the translation, or null.', 'glotpress' ),
					'type'        => array( 'integer', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'status'             => array(
					'description' => __( 'Status of the translation.', 'glotpress' ),
					'type'        => 'string',
					'enum'        => GP_Translation::$statuses,
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'translations'       => array(
					'description' => __( 'Translation forms, one per plural form of the locale.', 'glotpress' ),
					'type'        => 'array',
					'items'       => array( 'type' => array( 'string', 'null' ) ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'singular'           => array(
					'description' => __( 'Singular source string of the original.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'plural'             => array_merge( $nullable_string, array( 'description' => __( 'Plural source string of the original.', 'glotpress' ) ) ),
				'context'            => array_merge( $nullable_string, array( 'description' => __( 'Gettext context of the original.', 'glotpress' ) ) ),
				'references'         => array(
					'description' => __( 'Files and line numbers the original was found in.', 'glotpress' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'extracted_comments' => array_merge( $nullable_string, array( 'description' => __( 'Extracted comment of the original.', 'glotpress' ) ) ),
				'priority'           => array(
					'description' => __( 'Priority of the original: -2 hidden, -1 low, 0 normal, 1 high.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'original_status'    => array(
					'description' => __( 'Status of the original: active or obsolete.', 'glotpress' ),
					'type'        => 'string',
					'enum'        => array( 'active', 'obsolete' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'date_added'         => array(
					'description' => __( 'Date the translation was added.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'date_modified'      => array_merge( $nullable_string, array( 'description' => __( 'Date the translation was modified.', 'glotpress' ) ) ),
				'warnings'           => array(
					'description' => __( 'Warnings of the translation, or null.', 'glotpress' ),
					'type'        => array( 'array', 'object', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'row_id'             => array(
					'description' => __( 'Legacy editor identifier, original ID and translation ID. `id` is the canonical identifier.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'user'               => $user_summary,
				'user_last_modified' => $user_summary,
				'flags'              => array(
					'description' => __( 'Translate flags, such as the priority flag.', 'glotpress' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);

		return $this->add_additional_fields_schema( $this->schema );
	}
}
