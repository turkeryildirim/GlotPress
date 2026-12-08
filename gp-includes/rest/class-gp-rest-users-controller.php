<?php
/**
 * GlotPress REST API users controller.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Handles the public user endpoints.
 *
 * Emails and roles are never exposed. The legacy public profile API returned neither, and a
 * public endpoint has no business disclosing them.
 *
 * @since 4.2.0
 */
class GP_REST_Users_Controller extends GP_REST_Controller {

	/**
	 * The base path of the resource.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	protected $rest_base = 'users';

	/**
	 * Default number of months a stats request looks back.
	 *
	 * @since 4.2.0
	 * @var int
	 */
	const DEFAULT_MONTHS = 2;

	/**
	 * Maximum number of recent translation sets in a stats response.
	 *
	 * @since 4.2.0
	 * @var int
	 */
	const RECENT_SETS_LIMIT = 5;

	/**
	 * Registers the routes.
	 *
	 * @since 4.2.0
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/me',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_current_item' ),
					'permission_callback' => array( $this, 'check_authentication' ),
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
							'description' => __( 'Unique identifier for the user.', 'glotpress' ),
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
			'/' . $this->rest_base . '/(?P<id>\d+)/stats',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_stats' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'id'     => array(
							'description' => __( 'Unique identifier for the user.', 'glotpress' ),
							'type'        => 'integer',
							'required'    => true,
						),
						'months' => array(
							'description'       => __( 'How many months of recent activity to include.', 'glotpress' ),
							'type'              => 'integer',
							'default'           => self::DEFAULT_MONTHS,
							'minimum'           => 1,
							'maximum'           => 24,
							'sanitize_callback' => 'rest_sanitize_request_arg',
							'validate_callback' => 'rest_validate_request_arg',
						),
					),
				),
			)
		);
	}

	/**
	 * Returns a single user.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_item( $request ) {
		$user = $this->get_user( (int) $request->get_param( 'id' ) );

		if ( ! $user ) {
			return $this->user_not_found();
		}

		return rest_ensure_response( $this->prepare_item_for_response( $user, $request ) );
	}

	/**
	 * Returns the current user.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function get_current_item( $request ) {
		return rest_ensure_response( $this->prepare_item_for_response( wp_get_current_user(), $request ) );
	}

	/**
	 * Returns the public statistics of a user.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_stats( $request ) {
		$user = $this->get_user( (int) $request->get_param( 'id' ) );

		if ( ! $user ) {
			return $this->user_not_found();
		}

		$months = (int) $request->get_param( 'months' );

		$data = array(
			'months'           => $months,
			'locales'          => $this->known_locales( $user ),
			'translation_sets' => $this->recent_translation_sets( $user, $months ),
			'permissions'      => $this->approved_sets( $user ),
		);

		$response = rest_ensure_response( $data );

		$response->add_link(
			'self',
			rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $user->ID . '/stats' )
		);

		$response->add_link(
			'up',
			rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $user->ID )
		);

		return $response;
	}

	/**
	 * Fetches a user by ID.
	 *
	 * @since 4.2.0
	 *
	 * @param int $id The user ID.
	 * @return WP_User|false The user, or false when it does not exist.
	 */
	protected function get_user( $id ) {
		if ( $id < 1 ) {
			return false;
		}

		$user = get_userdata( $id );

		if ( ! $user || ! $user->exists() ) {
			return false;
		}

		return $user;
	}

	/**
	 * Returns the locales a user has contributed to.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_User $user The user.
	 * @return array[] Locale summaries, ordered by contribution count.
	 */
	protected function known_locales( $user ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ts.locale, COUNT(*) AS count
				FROM {$wpdb->gp_translations} AS t
				INNER JOIN {$wpdb->gp_translation_sets} AS ts ON ts.id = t.translation_set_id
				WHERE t.user_id = %d
				GROUP BY ts.locale
				ORDER BY count DESC, ts.locale ASC",
				$user->ID
			)
		);

		$locales = array();

		foreach ( $rows as $row ) {
			$locale = GP_Locales::by_slug( $row->locale );

			$locales[] = array(
				'locale'       => (string) $row->locale,
				'english_name' => $locale ? (string) $locale->english_name : null,
				'native_name'  => $locale ? (string) $locale->native_name : null,
				'count'        => (int) $row->count,
			);
		}

		return $locales;
	}

	/**
	 * Returns the translation sets a user worked on recently.
	 *
	 * `project_id` and the set ID are kept, unlike the legacy payload which stripped them: a
	 * client needs them to follow up with `/translation-sets/{id}` and `/projects/{id}`.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_User $user   The user.
	 * @param int     $months How many months back to look.
	 * @return array[] Translation set summaries, most recent first.
	 */
	protected function recent_translation_sets( $user, $months ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT translation_set_id, MAX(date_added) AS last_modified
				FROM {$wpdb->gp_translations}
				WHERE date_added >= DATE_SUB(NOW(), INTERVAL %d MONTH)
					AND user_id = %d
					AND status != 'rejected'
				GROUP BY translation_set_id
				ORDER BY last_modified DESC
				LIMIT %d",
				$months,
				$user->ID,
				self::RECENT_SETS_LIMIT
			)
		);

		$sets = array();

		foreach ( $rows as $row ) {
			$set = GP::$translation_set->get( (int) $row->translation_set_id );

			if ( ! $set ) {
				continue;
			}

			$count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->gp_translations} WHERE user_id = %d AND status != 'rejected' AND translation_set_id = %d",
					$user->ID,
					$set->id
				)
			);

			$locale = GP_Locales::by_slug( $set->locale );

			$sets[] = array(
				'id'            => (int) $set->id,
				'project_id'    => (int) $set->project_id,
				'name'          => (string) $set->name,
				'slug'          => (string) $set->slug,
				'locale'        => (string) $set->locale,
				'english_name'  => $locale ? (string) $locale->english_name : null,
				'last_modified' => (string) $row->last_modified,
				'count'         => $count,
			);
		}

		return $sets;
	}

	/**
	 * Returns the translation sets a user may approve.
	 *
	 * The legacy public profile showed this list as `permissions`. Only `approve` rows that
	 * resolve to an existing translation set are included, which is what the legacy
	 * implementation did and what a profile page is expected to show.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_User $user The user.
	 * @return array[] Translation set summaries.
	 */
	protected function approved_sets( $user ) {
		$permissions = GP::$permission->find_many_no_map(
			array(
				'user_id' => $user->ID,
				'action'  => 'approve',
			)
		);

		$sets = array();

		foreach ( $permissions as $permission ) {
			$object_id = GP::$validator_permission->project_id_locale_slug_set_slug( $permission->object_id );

			// Admin permissions have no set part.
			if ( ! isset( $object_id[1] ) ) {
				continue;
			}

			$set = GP::$translation_set->find_one(
				array(
					'project_id' => $object_id[0],
					'locale'     => $object_id[1],
					'slug'       => $object_id[2],
				)
			);

			if ( ! $set ) {
				continue;
			}

			$locale = GP_Locales::by_slug( $set->locale );

			$sets[] = array(
				'id'           => (int) $set->id,
				'project_id'   => (int) $set->project_id,
				'name'         => (string) $set->name,
				'slug'         => (string) $set->slug,
				'locale'       => (string) $set->locale,
				'english_name' => $locale ? (string) $locale->english_name : null,
			);
		}

		return $sets;
	}

	/**
	 * Prepares a user for the response.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_User         $item    The user.
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function prepare_item_for_response( $item, $request ) {
		$data = array(
			'id'            => (int) $item->ID,
			'user_login'    => (string) $item->user_login,
			'display_name'  => (string) $item->display_name,
			'user_nicename' => (string) $item->user_nicename,
			'registered'    => (string) $item->user_registered,
		);

		$response = rest_ensure_response( $data );

		$response->add_link(
			'self',
			rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $data['id'] )
		);

		$response->add_link(
			'stats',
			rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $data['id'] . '/stats' )
		);

		return $response;
	}

	/**
	 * Creates the error returned for a user that does not exist.
	 *
	 * @since 4.2.0
	 *
	 * @return WP_Error The error.
	 */
	protected function user_not_found() {
		return $this->not_found_error(
			'user',
			__( 'Invalid user ID.', 'glotpress' )
		);
	}

	/**
	 * Retrieves the user schema.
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
			'title'      => 'glotpress_user',
			'type'       => 'object',
			'properties' => array(
				'id'            => array(
					'description' => __( 'Unique identifier for the user.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'user_login'    => array(
					'description' => __( 'Login name of the user.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'display_name'  => array(
					'description' => __( 'Display name of the user.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'user_nicename' => array(
					'description' => __( 'URL-friendly name of the user.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'registered'    => array(
					'description' => __( 'Date the user registered, in MySQL format.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);

		return $this->add_additional_fields_schema( $this->schema );
	}
}
