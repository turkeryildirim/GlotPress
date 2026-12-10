<?php
/**
 * GlotPress REST API translations controller.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Handles the translation endpoints.
 *
 * Translations are always scoped to a translation set: without one the query would scan the
 * whole table, and no client needs a global translation feed.
 *
 * The write endpoints follow the legacy data model, which never edits a row's text: a
 * submission always creates a new row, and history stays visible because approving supersedes
 * the previous current row as `old`. `POST /translations` is the single-row submit flow and
 * the import endpoints stay bulk-only.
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
	 * The statuses a submission can be stored with.
	 *
	 * The legacy single-string submit flow only ever stores `waiting` suggestions, or
	 * `current` when an approver submits one.
	 *
	 * @since 4.2.0
	 * @var array
	 */
	const SUBMITTABLE_STATUSES = array( 'waiting', 'current' );

	/**
	 * The statuses an existing translation can be moved to.
	 *
	 * `old` is excluded: it marks superseded rows and is set by approving, never requested.
	 *
	 * @since 4.2.0
	 * @var array
	 */
	const SETTABLE_STATUSES = array( 'current', 'waiting', 'rejected', 'fuzzy', 'changesrequested' );

	/**
	 * The categories the project strings endpoint can list.
	 *
	 * The names mirror the editor's filter toolbar, and every value maps to the same
	 * `GP_Translation::for_translation()` query the corresponding toolbar link produces.
	 *
	 * @since 4.2.0
	 * @var array
	 */
	const STRINGS_FILTERS = array( 'all', 'translated', 'untranslated', 'waiting', 'fuzzy', 'warnings' );

	/**
	 * Registers the routes.
	 *
	 * @since 4.2.0
	 */
	public function register_routes() {
		gp_rest_register_route(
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

		gp_rest_register_route(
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
							'description' => __( 'Unique identifier for the translation.', 'glotpress' ),
							'type'        => 'integer',
							'required'    => true,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base . '/batch',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'batch_items' ),
					'permission_callback' => array( $this, 'check_batch_permission' ),
					'args'                => $this->get_batch_params(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/warnings/(?P<key>[A-Za-z0-9_-]+)',
			array(
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'discard_warning' ),
					'permission_callback' => array( $this, 'check_warning_permission' ),
					'args'                => array(
						'id'  => array(
							'description' => __( 'Unique identifier for the translation.', 'glotpress' ),
							'type'        => 'integer',
							'required'    => true,
						),
						'key' => array(
							'description' => __( 'Key of the warnings to discard, present in every form of the translation.', 'glotpress' ),
							'type'        => 'string',
							'required'    => true,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		gp_rest_register_route(
			$this->namespace,
			'/projects/(?P<id>\d+)/strings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_project_strings' ),
					'permission_callback' => '__return_true',
					'args'                => $this->get_project_strings_params(),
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
			'description'       => __( 'Only return translations added AFTER this MySQL datetime (`date_added` is greater than the value). Despite the name, this is not an upper bound: it mirrors the legacy `before_date_added` filter of `GP_Translation::for_translation()`, which has the same meaning.', 'glotpress' ),
			'type'              => 'string',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		return $params;
	}

	/**
	 * Retrieves the arguments of the project strings endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_project_strings_params() {
		// The base pagination arguments only: this collection is scoped by its own
		// arguments, not by the set-scoped collection's filters.
		$params = parent::get_collection_params();

		$params['id'] = array(
			'description' => __( 'Unique identifier for the project. The strings of its own translation set and those of its sub-projects are listed.', 'glotpress' ),
			'type'        => 'integer',
			'required'    => true,
		);

		$params['locale'] = array(
			'description'       => __( 'Locale of the translation sets whose strings are listed.', 'glotpress' ),
			'type'              => 'string',
			'required'          => true,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => array( $this, 'validate_locale' ),
		);

		$params['set'] = array(
			'description'       => __( 'Slug of the translation sets whose strings are listed.', 'glotpress' ),
			'type'              => 'string',
			'default'           => 'default',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['translation_set_id'] = array(
			'description'       => __( 'Narrow the collection to the strings of this one translation set of the project, instead of every set the project tree holds for the locale and set slug.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 1,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['filter'] = array(
			'description'       => __( 'Which strings the collection holds: `all`, or one of the editor filter toolbar\'s categories — `translated`, `untranslated`, `waiting`, `fuzzy` or `warnings`.', 'glotpress' ),
			'type'              => 'string',
			'enum'              => self::STRINGS_FILTERS,
			'default'           => 'all',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		return $params;
	}

	/**
	 * Returns the strings of a project and its sub-projects, filtered by category.
	 *
	 * The categories are the editor's filter toolbar over REST: instead of addressing one
	 * translation set, the caller addresses a project — a whole plugin, or one of its
	 * sub-projects — and the collection spans every set the addressed project tree holds
	 * for the locale and set slug. Each row carries its own `translation_set_id`, so a
	 * client can tell the sets apart, and the row shape is the translation row shape:
	 * a `waiting` row can be approved with `PATCH /translations/{id}`, an `untranslated`
	 * row carries the `original_id` and `translation_set_id` a `POST /translations` needs.
	 *
	 * `untranslated` is what the toolbar's Untranslated filter shows: originals with no
	 * translation that is not `rejected` or `old`, which is also what
	 * `GP_Translation_Set::untranslated_count()` counts — the two endpoints cannot disagree.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_project_strings( $request ) {
		global $wpdb;

		$pagination = $this->get_pagination( $request );
		if ( is_wp_error( $pagination ) ) {
			return $pagination;
		}

		$project = $this->get_project_or_error( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $project ) ) {
			return $project;
		}

		$locale   = (string) $request->get_param( 'locale' );
		$set_slug = (string) $request->get_param( 'set' );

		// The addressed project plus its active sub-projects: together their sets make up
		// the collection, the way a plugin's locale page lists each sub-project's set.
		$project_ids = array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT id FROM {$wpdb->gp_projects} WHERE id = %d OR ( path LIKE %s AND active = '1' )",
					(int) $project->id,
					$wpdb->esc_like( $project->path ) . '/%'
				)
			)
		);

		$requested_set_id = $request->get_param( 'translation_set_id' );

		if ( null !== $requested_set_id ) {
			// One set of the tree: the caller resolved the set once and filters per set.
			$requested_set = $this->get_translation_set_or_error( (int) $requested_set_id );

			if ( is_wp_error( $requested_set ) ) {
				return $requested_set;
			}

			if (
				! in_array( (int) $requested_set->project_id, $project_ids, true ) ||
				(string) $requested_set->locale !== $locale ||
				(string) $requested_set->slug !== $set_slug
			) {
				return $this->invalid_param_error(
					__( 'The translation set does not belong to the addressed project, locale and set slug.', 'glotpress' )
				);
			}

			$sets = array( $requested_set );
		} else {
			$set_id_placeholders = implode( ',', array_fill( 0, count( $project_ids ), '%d' ) );
			$set_query_args      = array_merge( array( $locale, $set_slug ), $project_ids );

			$sets = GP::$translation_set->many(
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The %d list is built dynamically in $set_id_placeholders.
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
					"SELECT * FROM {$wpdb->gp_translation_sets} WHERE locale = %s AND slug = %s AND project_id IN ( {$set_id_placeholders} )",
					$set_query_args
				)
			);

			if ( ! $sets ) {
				return $this->not_found_error(
					'translation_set',
					__( 'No translation set with this slug exists for this project and locale.', 'glotpress' )
				);
			}
		}

		$set_ids = array_map( 'intval', wp_list_pluck( $sets, 'id' ) );
		$in_sets = implode( ',', $set_ids );

		// An untranslated row is an original of one of the sets' projects: without this
		// scoping every original outside the listed sets would read as untranslated.
		$set_project_ids = array_map( 'intval', array_unique( wp_list_pluck( $sets, 'project_id' ) ) );
		$in_projects     = implode( ',', $set_project_ids );

		$where = " AND o.status = '+active' AND o.project_id IN ( {$in_projects} )";

		// Hidden originals are disclosed only to writers of the addressed project — the
		// same rule the set-scoped collection applies, judged on the project the caller
		// chose to address.
		$where .= $this->hidden_originals_sql( (int) $project->id );

		$filter = (string) $request->get_param( 'filter' );

		if ( 'untranslated' === $filter || 'all' === $filter ) {
			// The toolbar's Untranslated and All views join from the originals side, so an
			// original with no translation keeps its row: the LEFT join skips `rejected`
			// and `old`, exactly as GP_Translation::for_translation() does.
			$join = "LEFT JOIN {$wpdb->gp_translations} AS t ON o.id = t.original_id AND t.translation_set_id IN ( {$in_sets} ) AND t.status NOT IN ( 'rejected', 'old' )";

			if ( 'untranslated' === $filter ) {
				$where .= ' AND t.translation_0 IS NULL';
			} else {
				$where .= " AND ( t.translation_0 IS NULL OR t.status IN ( 'current', 'waiting', 'fuzzy', 'changesrequested' ) )";
			}
		} else {
			$join = "INNER JOIN {$wpdb->gp_translations} AS t ON o.id = t.original_id AND t.translation_set_id IN ( {$in_sets} )";

			switch ( $filter ) {
				case 'translated':
					$where .= " AND t.status = 'current'";
					break;
				case 'waiting':
					$where .= " AND t.status = 'waiting'";
					break;
				case 'fuzzy':
					$where .= " AND t.status = 'fuzzy'";
					break;
				default: // 'warnings': the toolbar's Warnings view — every status but rejected/old, warnings present.
					$where .= " AND t.status IN ( 'current', 'waiting', 'fuzzy', 'changesrequested' ) AND t.warnings IS NOT NULL AND t.warnings != ''";
			}
		}

		$from  = "FROM {$wpdb->gp_originals} AS o {$join}";
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) {$from} WHERE 1=1 {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		// The LIMIT and OFFSET are interpolated as integers: the WHERE fragment is already
		// prepared and may hold literal percent signs, which a second prepare() would misread.
		$limit = absint( $pagination['per_page'] );
		$start = absint( $pagination['offset'] );

		// The `o.id AS original_id` alias follows `t.*`, so the original's own ID wins for
		// every row — for an untranslated row `t.*` is entirely null.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( "SELECT t.*, o.id AS original_id, o.singular, o.plural, o.context, o.references, o.comment, o.priority, o.status AS original_status, o.date_added AS original_added, o.project_id {$from} WHERE 1=1 {$where} ORDER BY o.id ASC, t.id ASC LIMIT {$limit} OFFSET {$start}" );

		$this->warm_user_cache( $rows );

		// An untranslated row carries no translation, so its set is not on the row: it is
		// the set of the original's own project, which the listed sets identify.
		$set_by_project = array();
		foreach ( $sets as $set ) {
			$set_by_project[ (int) $set->project_id ] = (int) $set->id;
		}

		$data = array();
		foreach ( $rows as $row ) {
			if ( null === $row->id && isset( $set_by_project[ (int) $row->project_id ] ) ) {
				$row->translation_set_id = $set_by_project[ (int) $row->project_id ];
			}

			$data[] = $this->prepare_response_for_collection(
				$this->prepare_row_for_response( $row, $request )
			);
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers( $response, $total, $pagination, $request );
	}

	/**
	 * Returns the route a pagination link points at.
	 *
	 * The project strings collection lives under its project, so the links keep the
	 * project's path; every other route this controller serves is flat.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return string The route, relative to the namespace.
	 */
	protected function get_pagination_route( WP_REST_Request $request ) {
		if ( preg_match( '/\/strings$/', (string) $request->get_route() ) ) {
			return 'projects/' . (int) $request->get_param( 'id' ) . '/strings';
		}

		return $this->rest_base;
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

		$set = $this->get_translation_set_or_error( (int) $request->get_param( 'translation_set_id' ) );

		if ( is_wp_error( $set ) ) {
			return $set;
		}

		$where = $this->build_where( $request, $set );

		global $wpdb;

		$from = "FROM {$wpdb->gp_translations} AS t INNER JOIN {$wpdb->gp_originals} AS o ON o.id = t.original_id";

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) {$from} WHERE 1=1 {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		// The LIMIT and OFFSET are interpolated as integers: the WHERE fragment is already
		// prepared and may hold literal percent signs, which a second prepare() would misread.
		$limit = absint( $pagination['per_page'] );
		$start = absint( $pagination['offset'] );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( "SELECT t.*, o.singular, o.plural, o.context, o.references, o.comment, o.priority, o.status AS original_status, o.date_added AS original_added {$from} WHERE 1=1 {$where} ORDER BY t.id ASC LIMIT {$limit} OFFSET {$start}" );

		$this->warm_user_cache( $rows );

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

		$row = $this->get_translation_row( $id );

		if ( ! $row || ! $this->can_view( $row ) ) {
			return $this->not_found_error(
				'translation',
				__( 'Invalid translation ID.', 'glotpress' )
			);
		}

		return rest_ensure_response( $this->prepare_row_for_response( $row, $request ) );
	}

	/**
	 * Loads a translation row joined with its original.
	 *
	 * @since 4.2.0
	 *
	 * @param int $id Translation ID.
	 * @return object|false The row, or false when it does not exist.
	 */
	protected function get_translation_row( $id ) {
		global $wpdb;

		if ( $id < 1 ) {
			return false;
		}

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT t.*, o.singular, o.plural, o.context, o.references, o.comment, o.priority, o.status AS original_status, o.date_added AS original_added, o.project_id
				FROM {$wpdb->gp_translations} AS t
				INNER JOIN {$wpdb->gp_originals} AS o ON o.id = t.original_id
				WHERE t.id = %d",
				$id
			)
		);
	}

	/**
	 * Retrieves the arguments of the submit endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_create_params() {
		return array(
			'original_id'        => array(
				'description'       => __( 'ID of the original the translation belongs to.', 'glotpress' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'translation_set_id' => array(
				'description'       => __( 'ID of the translation set the translation belongs to.', 'glotpress' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'translations'       => array(
				'description'       => __( 'The plural forms of the translation, one per plural form of the locale. Untranslated forms are empty strings.', 'glotpress' ),
				'type'              => 'array',
				'items'             => array(
					'type' => 'string',
				),
				'minItems'          => 1,
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'status'             => array(
				'description'       => __( 'Status to store the translation with. `current` requires approval rights.', 'glotpress' ),
				'type'              => 'string',
				'enum'              => self::SUBMITTABLE_STATUSES,
				'default'           => 'waiting',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Retrieves the arguments of the status endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_update_params() {
		return array(
			'id'           => array(
				'description' => __( 'Unique identifier for the translation.', 'glotpress' ),
				'type'        => 'integer',
				'required'    => true,
			),
			'status'       => array(
				'description'       => __( 'Status to move the translation to.', 'glotpress' ),
				'type'              => 'string',
				'enum'              => self::SETTABLE_STATUSES,
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'translations' => array(
				'description'       => __( 'Not supported. Changing the text is a new submission: use POST /translations.', 'glotpress' ),
				'type'              => 'array',
				'items'             => array(
					'type' => 'string',
				),
				'validate_callback' => array( $this, 'reject_translations_arg' ),
			),
		);
	}

	/**
	 * Rejects the `translations` argument on the status endpoint.
	 *
	 * Text changes are new submissions in the legacy data model, never updates of a row, so
	 * the argument is refused loudly instead of being ignored.
	 *
	 * @since 4.2.0
	 *
	 * @return WP_Error The error.
	 */
	public function reject_translations_arg() {
		return gp_rest_error(
			'rest_invalid_param',
			__( 'Changing the text is a new submission: use POST /translations.', 'glotpress' )
		);
	}

	/**
	 * Checks whether the current user may submit a translation.
	 *
	 * Runs as the submit endpoint's `permission_callback`, so it sees the arguments before
	 * they are validated and defers to the validation when they do not name a set: the
	 * resulting `400 rest_invalid_param` is more helpful than a speculative 404.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_create_permission( $request ) {
		$auth = $this->check_authenticated();

		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$set_id = $request->get_param( 'translation_set_id' );

		if ( null === $set_id || ! is_numeric( $set_id ) ) {
			return true;
		}

		$set = $this->get_translation_set_or_error( (int) $set_id );

		if ( is_wp_error( $set ) ) {
			return $set;
		}

		// The `status=current` approval gate is checked in the callback, where the original
		// is known to belong to the set's project.
		return $this->check_permission( 'edit', 'translation-set', (int) $set->id );
	}

	/**
	 * Submits a translation.
	 *
	 * Reproduces the legacy single-string submit flow: warnings are recalculated and stored,
	 * blocking errors reject the submission, identical current, waiting or fuzzy suggestions
	 * of the same original are refused, declined content is not silently resubmitted, and
	 * approving supersedes the previous current translation as `old`.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function create_item( $request ) {
		$set = $this->get_translation_set_or_error( (int) $request->get_param( 'translation_set_id' ) );

		if ( is_wp_error( $set ) ) {
			return $set;
		}

		$original = GP::$original->get( (int) $request->get_param( 'original_id' ) );

		// Hidden originals stay hidden to callers who cannot write to the original's own
		// project, and answer exactly like a missing one, before any other check can tell them apart.
		if ( ! $original || ! $this->can_view_original( $original ) ) {
			return $this->not_found_error(
				'original',
				__( 'Invalid original ID.', 'glotpress' )
			);
		}

		if ( (int) $original->project_id !== (int) $set->project_id ) {
			return gp_rest_error(
				'rest_invalid_param',
				__( 'The original does not belong to the translation set\'s project.', 'glotpress' )
			);

		}

		$locale = GP_Locales::by_slug( $set->locale );

		if ( ! $locale ) {
			return gp_rest_error(
				'rest_invalid_param',
				__( 'The translation set\'s locale is not a locale GlotPress knows.', 'glotpress' )
			);

		}

		$forms = array_values( (array) $request->get_param( 'translations' ) );
		$forms = array_map( 'strval', $forms );

		if ( count( $forms ) > min( (int) $locale->nplurals, (int) GP::$translation->get_static( 'number_of_plural_translations' ) ) ) {
			return gp_rest_error(
				'rest_invalid_param',
				__( 'Too many translation forms for this locale.', 'glotpress' )
			);
		}

		foreach ( array_keys( $forms ) as $index ) {
			if ( ! in_array( "translation_{$index}", GP::$translation->field_names, true ) ) {
				return gp_rest_error(
					'rest_invalid_param',
					__( 'Too many translation forms for this locale.', 'glotpress' )
				);
			}
		}

		if ( '' === trim( implode( '', $forms ) ) ) {
			return gp_rest_error(
				'rest_invalid_param',
				__( 'The translation must not be empty.', 'glotpress' )
			);

		}

		$status = (string) $request->get_param( 'status' );

		if ( 'current' === $status ) {
			$can_approve = GP::$permission->current_user_can( 'approve', 'translation-set', (int) $set->id )
				|| GP::$permission->current_user_can( 'write', 'project', (int) $set->project_id );

			if ( ! $can_approve ) {
				return $this->forbidden_error(
					__( 'You are not allowed to approve translations in this set.', 'glotpress' )
				);
			}
		}

		$warnings = GP::$translation_warnings->check( $original->singular, $original->plural, $forms, $locale, $original );
		$errors   = GP::$translation_errors->check( $original, $forms, $locale );

		if ( $errors ) {
			return $this->invalid_translation_error( array_unique( gp_array_flatten( (array) $errors ) ) );
		}

		// Identical current, waiting or fuzzy suggestions already exist.
		$project = GP::$project->get( (int) $set->project_id );

		// Like the editor, the forms are padded to the locale's plural count; `strval()`
		// normalizes the padding against rows stored with empty strings instead of nulls.
		$padded = array_map( 'strval', array_pad( $forms, (int) $locale->nplurals, null ) );

		foreach ( GP::$translation->for_translation(
			$project,
			$set,
			'no-limit',
			array(
				'original_id' => $original->id,
				'status'      => 'current_or_waiting_or_fuzzy',
			),
			array()
		) as $existing ) {
			if ( array_map( 'strval', $existing->translations ) === $padded ) {
				return gp_rest_error(
					'glotpress_duplicate_translation',
					sprintf(
						/* translators: %s: A translation status, like "waiting". */
						__( 'Identical %s translation already exists.', 'glotpress' ),
						$existing->translation_status
					),
				);
			}
		}

		// A waiting submission may not resubmit content that was already declined.
		if ( 'waiting' === $status ) {
			$blocked_reason = $set->get_blocked_suggestion_reason( $original->id, $forms );

			if ( $blocked_reason ) {
				if ( 'changesrequested' === $blocked_reason && apply_filters( 'gp_enable_changesrequested_status', false ) ) {
					$message = __( 'Identical translation with changes requested already exists.', 'glotpress' );
				} else {
					$message = __( 'Identical rejected translation already exists.', 'glotpress' );
				}

				return gp_rest_error( 'glotpress_duplicate_translation', $message );
			}
		}

		$data = array(
			'original_id'        => $original->id,
			'translation_set_id' => $set->id,
			'user_id'            => get_current_user_id(),
			'warnings'           => $warnings,
			'status'             => 'waiting',
		);

		// Reduce range by one since we're starting at 0, see GH#516.
		foreach ( range( 0, GP::$translation->get_static( 'number_of_plural_translations' ) - 1 ) as $i ) {
			if ( array_key_exists( $i, $forms ) ) {
				$data[ "translation_{$i}" ] = $forms[ $i ];
			}
		}

		$translation = GP::$translation->create( $data );

		if ( ! $translation ) {
			return $this->storage_failed_error();
		}

		if ( ! $translation->validate() ) {
			$translation->delete();

			return $this->invalid_translation_error( array() );
		}

		if ( ! $translation->set_status( $status ) ) {
			$errors = $translation->errors
				? array_unique( gp_array_flatten( (array) $translation->errors ) )
				: array();

			// The row created by this request must not survive a refused status change.
			$translation->delete();

			if ( $errors ) {
				return $this->invalid_translation_error( $errors );
			}

			return $this->storage_failed_error();
		}

		$row = $this->get_translation_row( $translation->id );

		$response = rest_ensure_response( $this->prepare_row_for_response( $row, $request ) );
		$response->set_status( 201 );
		$response->header( 'Location', rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $translation->id ) );

		return $response;
	}

	/**
	 * Checks whether the current user may move a translation to the requested status.
	 *
	 * The gate is the legacy one: the author of a waiting suggestion may withdraw or re-flag
	 * it without approval rights, while judging any translation — including approving or
	 * requesting changes — requires the approve right, which validator permissions grant.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_update_permission( $request ) {
		$auth = $this->check_authenticated();

		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$status = $request->get_param( 'status' );

		if ( null === $status || ! is_string( $status ) || ! in_array( $status, self::SETTABLE_STATUSES, true ) ) {
			return true;
		}

		$row = $this->get_translation_row( (int) $request->get_param( 'id' ) );

		if ( ! $row || ! $this->can_view( $row ) ) {
			return $this->not_found_error(
				'translation',
				__( 'Invalid translation ID.', 'glotpress' )
			);
		}

		$requires_approval = in_array( $status, array( 'current', 'changesrequested' ), true );

		// The author of a waiting suggestion may manage it — withdraw or re-flag it — but
		// approving it or requesting changes still needs approval rights.
		$own_waiting = get_current_user_id() === (int) $row->user_id && 'waiting' === $row->status;

		if ( $own_waiting && ! $requires_approval ) {
			return true;
		}

		if ( ! GP::$permission->current_user_can( 'approve', 'translation', (int) $row->id, array( 'translation' => $row ) ) ) {
			return $this->forbidden_error();
		}

		return true;
	}

	/**
	 * Moves a translation to another status.
	 *
	 * The transition itself is `GP_Translation::set_status()`, the exact code path the legacy
	 * approve, reject and re-flag buttons use, so superseding, demotions to `old` and cache
	 * cleaning behave identically.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function update_item( $request ) {
		$translation = GP::$translation->get( (int) $request->get_param( 'id' ) );

		if ( ! $translation ) {
			return $this->not_found_error(
				'translation',
				__( 'Invalid translation ID.', 'glotpress' )
			);
		}

		$status = (string) $request->get_param( 'status' );

		// Re-checked here so the `gp_pre_can_set_translation_status` filter applies even when
		// the permission callback already decided.
		if ( ! $translation->can_set_status( $status ) ) {
			return $this->forbidden_error();
		}

		if ( ! $translation->set_status( $status ) ) {
			if ( $translation->errors ) {
				return $this->invalid_translation_error( array_unique( gp_array_flatten( (array) $translation->errors ) ) );
			}

			return $this->storage_failed_error();
		}

		$row = $this->get_translation_row( $translation->id );

		return rest_ensure_response( $this->prepare_row_for_response( $row, $request ) );
	}

	/**
	 * Checks whether the current user may delete a translation.
	 *
	 * Deleting is new REST behaviour — nothing in the legacy UI deletes a translation — so the
	 * gate is the strictest one the legacy has for a single translation: the approve right,
	 * which validator permissions grant. Withdrawing your own suggestion is a status change
	 * (`PATCH` with `rejected`), which keeps the row and its history.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_delete_permission( $request ) {
		$auth = $this->check_authenticated();

		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$row = $this->get_translation_row( (int) $request->get_param( 'id' ) );

		if ( ! $row || ! $this->can_view( $row ) ) {
			return $this->not_found_error(
				'translation',
				__( 'Invalid translation ID.', 'glotpress' )
			);
		}

		if ( ! GP::$permission->current_user_can( 'approve', 'translation', (int) $row->id, array( 'translation' => $row ) ) ) {
			return $this->forbidden_error();
		}

		return true;
	}

	/**
	 * Deletes a translation.
	 *
	 * Nothing in the legacy UI deletes a translation; this endpoint gives validators the
	 * cleanup the UI never had. The row is removed entirely — unlike a status change, which
	 * keeps the history — and the translation set's cached counts are cleaned.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function delete_item( $request ) {
		$translation = GP::$translation->get( (int) $request->get_param( 'id' ) );

		if ( ! $translation ) {
			return $this->not_found_error(
				'translation',
				__( 'Invalid translation ID.', 'glotpress' )
			);
		}

		if ( ! $translation->delete() ) {
			return $this->storage_failed_error();
		}

		gp_clean_translation_set_cache( (int) $translation->translation_set_id );

		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Retrieves the arguments of the batch endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_batch_params() {
		return array(
			'translation_set_id' => array(
				'description'       => __( 'Translation set the batch operates on. IDs outside it are reported and never touched.', 'glotpress' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'action'             => array(
				'description'       => __( 'Bulk action to apply to every translation.', 'glotpress' ),
				'type'              => 'string',
				'enum'              => array( 'approve', 'reject', 'changesrequested', 'fuzzy', 'copy-original' ),
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'ids'                => array(
				'description'       => __( 'Translation IDs, or the editor row IDs (`original_id-translation_id`, with an empty translation part for untranslated originals, which `copy-original` addresses).', 'glotpress' ),
				'type'              => 'array',
				'items'             => array(
					'type' => array( 'integer', 'string' ),
				),
				'minItems'          => 1,
				'maxItems'          => self::MAX_PER_PAGE,
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Checks whether the current user may run a batch action on a set.
	 *
	 * Runs as the batch endpoint's `permission_callback` and defers to the validation when the
	 * set argument is unusable.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_batch_permission( $request ) {
		$auth = $this->check_authenticated();

		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$set_id = $request->get_param( 'translation_set_id' );

		if ( null === $set_id || ! is_numeric( $set_id ) ) {
			return true;
		}

		$set = $this->get_translation_set_or_error( (int) $set_id );

		if ( is_wp_error( $set ) ) {
			return $set;
		}

		return $this->check_permission( 'approve', 'translation-set', (int) $set->id );
	}

	/**
	 * Applies a bulk action to a set's translations, one result per ID.
	 *
	 * The actions are the legacy bulk route's: approving, rejecting, requesting changes and
	 * flagging fuzzy all go through `GP_Translation::set_status()`, and `copy-original`
	 * copies untranslated originals of the set into new translations, as the editor's copy
	 * button does. The legacy route silently drops IDs outside the set; the REST version
	 * reports every ID with its own result instead.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function batch_items( $request ) {
		$set = $this->get_translation_set_or_error( (int) $request->get_param( 'translation_set_id' ) );

		if ( is_wp_error( $set ) ) {
			return $set;
		}

		$action = (string) $request->get_param( 'action' );

		$results = array();
		foreach ( (array) $request->get_param( 'ids' ) as $id ) {
			$results[] = $this->batch_one( $set, $action, $id );
		}

		return rest_ensure_response(
			array(
				'action'             => $action,
				'translation_set_id' => (int) $set->id,
				'results'            => $results,
			)
		);
	}

	/**
	 * Applies the batch action to one ID and builds its result entry.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Translation_Set $set    The translation set.
	 * @param string             $action The bulk action.
	 * @param int|string         $id     A translation ID, or an editor row ID.
	 * @return array The result entry.
	 */
	protected function batch_one( $set, $action, $id ) {
		$input          = (string) $id;
		$translation_id = null;
		$original_id    = null;

		if ( is_int( $id ) || ctype_digit( (string) $id ) ) {
			$translation_id = (int) $id;
		} elseif ( preg_match( '/^(\d+)-(\d*)$/', $input, $matches ) ) {
			$original_id    = (int) $matches[1];
			$translation_id = '' === $matches[2] ? null : (int) $matches[2];
		} else {
			return array(
				'input'  => $input,
				'result' => 'invalid',
			);
		}

		if ( 'copy-original' === $action ) {
			return $this->batch_copy_original( $set, $input, $original_id, $translation_id );
		}

		$status_map = array(
			'approve'          => 'current',
			'reject'           => 'rejected',
			'changesrequested' => 'changesrequested',
			'fuzzy'            => 'fuzzy',
		);

		return $this->batch_set_status( $set, $status_map[ $action ], $input, $translation_id );
	}

	/**
	 * Moves one translation of the set to a status and builds its result entry.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Translation_Set $set             The translation set.
	 * @param string             $status          The target status.
	 * @param string             $input           The echoed ID from the request.
	 * @param int|null           $translation_id  The translation ID, or null when the input only
	 *                                          named an original.
	 * @return array The result entry.
	 */
	protected function batch_set_status( $set, $status, $input, $translation_id ) {
		$entry = array(
			'input'  => $input,
			'id'     => $translation_id,
			'result' => 'not_found',
		);

		if ( null === $translation_id ) {
			return $entry;
		}

		$translation = GP::$translation->get( $translation_id );

		if ( ! $translation ) {
			return $entry;
		}

		$original = GP::$original->get( (int) $translation->original_id );
		if ( ! $original || ! $this->can_view_original( $original ) ) {
			return $entry;
		}

		$entry['row_id'] = (int) $translation->original_id . '-' . (int) $translation->id;
		if ( (int) $translation->translation_set_id !== (int) $set->id ) {
			$entry['result'] = 'out_of_scope';
			return $entry;
		}

		if ( ! $translation->set_status( $status ) ) {
			$entry['result'] = $translation->errors ? 'refused' : 'error';
			return $entry;
		}

		$entry['result'] = 'ok';
		$entry['status'] = $status;

		return $entry;
	}

	/**
	 * Copies one untranslated original of the set and builds its result entry.
	 *
	 * Like the editor's copy button: the first form gets the singular, the others the plural;
	 * an original that already has a translation is skipped; a copy that cannot be approved
	 * stays a suggestion.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Translation_Set $set             The translation set.
	 * @param string             $input           The echoed ID from the request.
	 * @param int|null           $original_id    The original ID, or null when the input was a
	 *                                          translation ID.
	 * @param int|null           $translation_id The translation ID, or null.
	 * @return array The result entry.
	 */
	protected function batch_copy_original( $set, $input, $original_id, $translation_id ) {
		$entry = array(
			'input'  => $input,
			'result' => 'not_found',
		);

		if ( null === $original_id ) {
			$translation = GP::$translation->get( $translation_id );

			if ( ! $translation ) {
				return $entry;
			}

			$original = GP::$original->get( (int) $translation->original_id );
			if ( ! $original || ! $this->can_view_original( $original ) ) {
				return $entry;
			}
			if ( (int) $translation->translation_set_id !== (int) $set->id ) {
				$entry['result'] = 'out_of_scope';
				return $entry;
			}

			$original_id = (int) $translation->original_id;
		}

		$original = GP::$original->get( $original_id );

		if ( ! $original || '+active' !== $original->status ) {
			return $entry;
		}

		if ( ! $this->can_view_original( $original ) ) {
			return $entry;
		}

		$entry['row_id'] = (int) $original->id . '-';
		if ( (int) $original->project_id !== (int) $set->project_id ) {
			$entry['result'] = 'out_of_scope';
			return $entry;
		}

		$translated = GP::$translation->find_many(
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'status'             => array( 'current', 'waiting', 'fuzzy', 'changesrequested' ),
			)
		);

		if ( $translated ) {
			$entry['result'] = 'skipped';
			return $entry;
		}

		$locale = GP_Locales::by_slug( $set->locale );

		if ( ! $locale ) {
			$entry['result'] = 'error';
			return $entry;
		}

		// Like the copy button of the editor, the first form gets the singular and all others the plural.
		$forms = array( $original->singular );
		if ( null !== $original->plural ) {
			$forms = array_pad( $forms, (int) $locale->nplurals, $original->plural );
		}

		if ( GP::$translation_errors->check( $original, $forms, $locale ) ) {
			$entry['result'] = 'failed';
			return $entry;
		}

		$data = array(
			'original_id'        => $original->id,
			'translation_set_id' => $set->id,
			'user_id'            => get_current_user_id(),
			'status'             => 'waiting',
			'warnings'           => GP::$translation_warnings->check( $original->singular, $original->plural, $forms, $locale, $original ),
		);

		foreach ( $forms as $index => $form ) {
			$data[ "translation_{$index}" ] = $form;
		}

		$translation = GP::$translation->create( $data );

		if ( ! $translation || ! $translation->validate() ) {
			if ( $translation ) {
				$translation->delete();
			}

			$entry['result'] = 'failed';
			return $entry;
		}

		// Like a translation saved in the editor, a copy that can't be approved stays a suggestion.
		$translation->set_status( 'current' );

		$entry['result']         = 'copied';
		$entry['translation_id'] = (int) $translation->id;
		$entry['status']         = (string) $translation->status;

		return $entry;
	}

	/**
	 * Checks whether the current user may discard a translation's warnings.
	 *
	 * The gate is the legacy one: the author of a waiting suggestion may clear its warnings,
	 * anyone else needs the approve right, which validator permissions grant.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_warning_permission( $request ) {
		$auth = $this->check_authenticated();

		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$row = $this->get_translation_row( (int) $request->get_param( 'id' ) );

		if ( ! $row || ! $this->can_view( $row ) ) {
			return $this->not_found_error(
				'translation',
				__( 'Invalid translation ID.', 'glotpress' )
			);
		}

		// The author of a waiting suggestion may manage it, including its warnings.
		$own_waiting = get_current_user_id() === (int) $row->user_id && 'waiting' === $row->status;

		if ( $own_waiting ) {
			return true;
		}

		if ( ! GP::$permission->current_user_can( 'approve', 'translation', (int) $row->id, array( 'translation' => $row ) ) ) {
			return $this->forbidden_error();
		}

		return true;
	}

	/**
	 * Discards the warnings with one key from every plural form of a translation.
	 *
	 * The editor discards a warning on one form at a time; the endpoint removes the key from
	 * all of them, which is what a caller seeing the same warning on several forms wants.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function discard_warning( $request ) {
		$translation = GP::$translation->get( (int) $request->get_param( 'id' ) );

		if ( ! $translation ) {
			return $this->not_found_error(
				'translation',
				__( 'Invalid translation ID.', 'glotpress' )
			);
		}

		$key      = (string) $request->get_param( 'key' );
		$warnings = is_array( $translation->warnings ) ? $translation->warnings : array();

		$found = false;
		foreach ( $warnings as $index => $form_warnings ) {
			if ( is_array( $form_warnings ) && array_key_exists( $key, $form_warnings ) ) {
				$found = true;
				unset( $warnings[ $index ][ $key ] );

				if ( empty( $warnings[ $index ] ) ) {
					unset( $warnings[ $index ] );
				}
			}
		}

		if ( ! $found ) {
			return $this->not_found_error(
				'warning',
				__( 'The requested warning could not be found.', 'glotpress' )
			);
		}

		$set = GP::$translation_set->get( (int) $translation->translation_set_id );

		$warning = array(
			'project_id'      => $set ? (int) $set->project_id : 0,
			'translation_set' => (int) $translation->translation_set_id,
			'translation'     => (int) $translation->id,
			'warning'         => $key,
			'user'            => get_current_user_id(),
		);

		/**
		 * Fires before a warning gets discarded.
		 *
		 * @since 1.0.0
		 *
		 * @param array $warning {
		 *     @type string $project_id      ID of the project.
		 *     @type string $translation_set ID of the translation set.
		 *     @type string $translation     ID of the translation.
		 *     @type string $warning         The warning key.
		 *     @type int    $user            Current user's ID.
		 * }
		 */
		do_action_ref_array( 'gp_warning_discarded', $warning );

		$translation->warnings = $warnings;

		$saved = $translation->save();

		if ( false === $saved || null === $saved ) {
			return $this->storage_failed_error();
		}

		$row = $this->get_translation_row( $translation->id );

		return rest_ensure_response( $this->prepare_row_for_response( $row, $request ) );
	}

	/**
	 * Creates the error returned when a translation fails GlotPress's own checks.
	 *
	 * @since 4.2.0
	 *
	 * @param string[] $messages The messages of the failed checks.
	 * @return WP_Error The error.
	 */
	protected function invalid_translation_error( $messages ) {
		$message = $messages ? reset( $messages ) : __( 'The translation failed validation.', 'glotpress' );

		return gp_rest_error(
			'glotpress_invalid_translation',
			$message,
			array( 'messages' => array_values( (array) $messages ) )
		);
	}

	/**
	 * Creates the error returned when a translation could not be stored.
	 *
	 * @since 4.2.0
	 *
	 * @return WP_Error The error.
	 */
	protected function storage_failed_error() {
		return gp_rest_error(
			'glotpress_translation_storage_failed',
			__( 'Error in saving the translation!', 'glotpress' )
		);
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
		$where .= $this->hidden_originals_sql( (int) $set->project_id );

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
		$translation_fields = array();

		foreach ( range( 0, GP_Translation::$number_of_plural_translations - 1 ) as $index ) {
			$translation_fields[] = 't.translation_' . $index;
		}

		switch ( $scope ) {
			case 'originals':
				return array( 'o.singular', 'o.plural' );
			case 'translations':
				return $translation_fields;
			case 'context':
				return array( 'o.context' );
			case 'references':
				return array( 'o.references' );
			case 'both':
				return array_merge( array( 'o.singular' ), $translation_fields, array( 'o.plural' ) );
			default:
				return array_merge( array( 'o.singular' ), $translation_fields, array( 'o.plural', 'o.context', 'o.references' ) );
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
			'id'                 => null === $row->id ? null : (int) $row->id,
			'original_id'        => (int) $row->original_id,
			'translation_set_id' => (int) $row->translation_set_id,
			'user_id'            => null === $row->user_id ? null : (int) $row->user_id,
			'status'             => null === $row->status ? null : (string) $row->status,
			'translations'       => $forms,
			'singular'           => (string) $row->singular,
			'plural'             => null === $row->plural ? null : (string) $row->plural,
			'context'            => null === $row->context ? null : (string) $row->context,
			'references'         => $this->split_references( $row->references ),
			'extracted_comments' => null === $row->comment ? null : (string) $row->comment,
			'priority'           => (int) $row->priority,
			'original_status'    => '-obsolete' === $row->original_status ? 'obsolete' : 'active',
			'date_added'         => null === $row->date_added ? null : (string) $row->date_added,
			'date_modified'      => null === $row->date_modified ? null : (string) $row->date_modified,
			'warnings'           => empty( $row->warnings ) ? null : maybe_unserialize( $row->warnings ),
			'row_id'             => null === $row->id ? null : (int) $row->original_id . '-' . (int) $row->id,
			'user'               => $this->user_summary( $row->user_id ),
			'user_last_modified' => $this->user_summary( $row->user_id_last_modified ),
			'flags'              => $this->flags( (int) $row->priority ),
		);

		$response = rest_ensure_response( $data );

		// A row without a translation (an untranslated string) has nothing to address.
		if ( null !== $data['id'] ) {
			$response->add_link(
				'self',
				rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $data['id'] )
			);
		}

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
	 * Loads the users of a set of rows into the object cache with one query.
	 *
	 * Rows serialise their author and last editor through `get_userdata()`, which would
	 * otherwise query once per user per row.
	 *
	 * @since 4.2.0
	 *
	 * @param object[] $rows Rows with `user_id` and `user_id_last_modified`.
	 */
	protected function warm_user_cache( $rows ) {
		$ids = array();

		foreach ( (array) $rows as $row ) {
			foreach ( array( 'user_id', 'user_id_last_modified' ) as $field ) {
				if ( isset( $row->$field ) && (int) $row->$field > 0 ) {
					$ids[ (int) $row->$field ] = (int) $row->$field;
				}
			}
		}

		if ( $ids ) {
			cache_users( array_values( $ids ) );
		}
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
					'description' => __( 'Unique identifier for the translation, or null for an untranslated string.', 'glotpress' ),
					'type'        => array( 'integer', 'null' ),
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
					'description' => __( 'Status of the translation, or null for an untranslated string.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'enum'        => array_merge( GP_Translation::$statuses, array( null ) ),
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
					'description' => __( 'Date the translation was added, or null for an untranslated string.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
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
					'description' => __( 'Legacy editor identifier, original ID and translation ID, or null for an untranslated string. `id` is the canonical identifier.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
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
