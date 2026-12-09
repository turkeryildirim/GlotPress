<?php
/**
 * GlotPress REST API base controller.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Base class for all GlotPress REST controllers.
 *
 * Provides the shared services every controller needs: the namespace, collection pagination
 * arguments and headers, the error vocabulary, and the bridge between WordPress
 * authentication and GlotPress authorisation.
 *
 * @since 4.2.0
 */
abstract class GP_REST_Controller extends WP_REST_Controller {

	/**
	 * Default number of items per page.
	 *
	 * @since 4.2.0
	 * @var int
	 */
	const DEFAULT_PER_PAGE = 10;

	/**
	 * Maximum number of items per page.
	 *
	 * @since 4.2.0
	 * @var int
	 */
	const MAX_PER_PAGE = 100;

	/**
	 * The namespace for the routes.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	protected $namespace = GP_REST_NAMESPACE;

	/**
	 * The base path of the resource, relative to the namespace.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	protected $rest_base = '';

	/**
	 * Cached item schema.
	 *
	 * Declared here so controllers do not create a dynamic property, which PHP 8.2 deprecates.
	 *
	 * @since 4.2.0
	 * @var array|null
	 */
	protected $schema;

	/**
	 * Retrieves the collection parameters shared by every collection endpoint.
	 *
	 * Only the arguments that apply to every collection live here. Controllers that support
	 * ordering or filtering add their own arguments on top of this list.
	 *
	 * @since 4.2.0
	 *
	 * @return array Collection parameters.
	 */
	public function get_collection_params() {
		return array(
			'page'     => array(
				'description'       => __( 'Current page of the collection.', 'glotpress' ),
				'type'              => 'integer',
				'default'           => 1,
				'minimum'           => 1,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'per_page' => array(
				'description'       => __( 'Maximum number of items to be returned in result set.', 'glotpress' ),
				'type'              => 'integer',
				'default'           => self::DEFAULT_PER_PAGE,
				'minimum'           => 1,
				'maximum'           => self::MAX_PER_PAGE,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'offset'   => array(
				'description'       => __( 'Number of items to skip before returning results.', 'glotpress' ),
				'type'              => 'integer',
				'minimum'           => 0,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Resolves the pagination arguments of a request.
	 *
	 * `page` and `offset` describe the same thing in two incompatible ways, so sending both is
	 * rejected rather than silently preferring one.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return array|WP_Error Array with `per_page`, `offset` and `page` keys, or an error.
	 */
	protected function get_pagination( WP_REST_Request $request ) {
		$query_params = $request->get_query_params();

		if ( isset( $query_params['page'], $query_params['offset'] ) ) {
			return gp_rest_error(
				'glotpress_invalid_pagination',
				__( 'The page and offset parameters cannot be used together.', 'glotpress' )
			);

		}

		$per_page = absint( $request->get_param( 'per_page' ) );
		if ( $per_page < 1 ) {
			$per_page = self::DEFAULT_PER_PAGE;
		}

		$page = absint( $request->get_param( 'page' ) );
		if ( $page < 1 ) {
			$page = 1;
		}

		$offset = null === $request->get_param( 'offset' )
			? ( $page - 1 ) * $per_page
			: absint( $request->get_param( 'offset' ) );

		return array(
			'per_page' => $per_page,
			'page'     => $page,
			'offset'   => $offset,
		);
	}

	/**
	 * Adds the pagination headers to a collection response.
	 *
	 * Sends `X-WP-Total` and `X-WP-TotalPages` always, and an RFC 5988 `Link` header with the
	 * first, previous, next and last pages where they exist. A paged `Link` header is only
	 * meaningful when the collection is addressed by page, so when the caller paginated with
	 * `offset` the totals are still sent but `Link` is omitted.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Response $response    The response to add the headers to.
	 * @param int              $total_items Total number of items matching the query.
	 * @param array            $pagination  Pagination data from `get_pagination()`.
	 * @param WP_REST_Request  $request     The request.
	 * @return WP_REST_Response The response with pagination headers.
	 */
	protected function add_pagination_headers( $response, $total_items, $pagination, WP_REST_Request $request ) {
		$per_page = (int) $pagination['per_page'];
		$page     = (int) $pagination['page'];

		$max_pages = $per_page > 0 ? (int) ceil( $total_items / $per_page ) : 0;

		$response->header( 'X-WP-Total', (int) $total_items );
		$response->header( 'X-WP-TotalPages', $max_pages );

		if ( null !== $request->get_param( 'offset' ) ) {
			return $response;
		}

		$links = array();

		if ( $page > 1 ) {
			$links[] = $this->build_pagination_link( $request, 1, 'first' );
			$links[] = $this->build_pagination_link( $request, $page - 1, 'prev' );
		}

		if ( $page < $max_pages ) {
			$links[] = $this->build_pagination_link( $request, $page + 1, 'next' );
			$links[] = $this->build_pagination_link( $request, $max_pages, 'last' );
		}

		if ( $links ) {
			$response->header( 'Link', implode( ', ', $links ) );
		}

		return $response;
	}

	/**
	 * Builds a single RFC 5988 pagination link.
	 *
	 * The current query arguments are preserved so ordering and filters survive pagination.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @param int             $page    Page number to link to.
	 * @param string          $rel     Link relation: `first`, `prev`, `next` or `last`.
	 * @return string The link.
	 */
	protected function build_pagination_link( WP_REST_Request $request, $page, $rel ) {
		$url = rest_url( trailingslashit( $this->namespace ) . ltrim( $this->get_pagination_route( $request ), '/' ) );

		$query_args = $request->get_query_params();
		unset( $query_args['offset'] );
		$query_args['page'] = $page;

		$url = add_query_arg( urlencode_deep( $query_args ), $url );

		return sprintf( '<%s>; rel="%s"', $url, $rel );
	}

	/**
	 * Returns the route a pagination link points at.
	 *
	 * Nested collections, whose path carries more than the base resource, override this so
	 * the links keep their parent path. Query arguments are added by the caller.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return string The route, relative to the namespace.
	 */
	protected function get_pagination_route( WP_REST_Request $request ) {
		return $this->rest_base;
	}

	/**
	 * Creates an error for a resource that does not exist.
	 *
	 * @since 4.2.0
	 *
	 * @param string $resource_name Resource name used in the error code, e.g. `project`.
	 * @param string $message       Optional. Human readable message.
	 * @return WP_Error The error.
	 */
	protected function not_found_error( $resource_name, $message = '' ) {
		if ( '' === $message ) {
			$message = __( 'The requested resource could not be found.', 'glotpress' );
		}

		return gp_rest_error(
			'glotpress_' . $resource_name . '_not_found',
			$message,
			array( 'status' => 404 )
		);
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
	 * Checks whether the current user may see an original.
	 *
	 * Originals with priority `-2` are hidden; only users who may write to the project see
	 * them. Every endpoint that serialises or filters originals and their translations uses
	 * this one rule so visibility can never drift between resources.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Original $original   The original.
	 * @param int|null    $project_id Optional. Project to check; defaults to the original's.
	 * @return bool Whether the original is visible.
	 */
	protected function can_view_original( $original, $project_id = null ) {
		if ( -2 !== (int) $original->priority ) {
			return true;
		}

		if ( null === $project_id ) {
			$project_id = (int) $original->project_id;
		}

		return GP::$permission->current_user_can( 'write', 'project', (int) $project_id );
	}

	/**
	 * Creates an error for an unknown locale slug.
	 *
	 * @since 4.2.0
	 *
	 * @return WP_Error The error.
	 */
	protected function invalid_locale_error() {
		return gp_rest_error(
			'glotpress_invalid_locale',
			__( 'The requested locale does not exist.', 'glotpress' )
		);
	}

	/**
	 * Creates an error for invalid request arguments.
	 *
	 * @since 4.2.0
	 *
	 * @param string $message Optional. Human readable message.
	 * @return WP_Error The error.
	 */
	protected function invalid_param_error( $message = '' ) {
		if ( '' === $message ) {
			$message = __( 'Invalid parameter.', 'glotpress' );
		}

		return gp_rest_error( 'rest_invalid_param', $message );
	}

	/**
	 * Validates a locale argument: it must exist in the GlotPress locale registry.
	 *
	 * Shared by every endpoint that takes a locale as an argument. Core wraps the error
	 * into the WordPress-standard argument shape, with the detail under `data.params`.
	 *
	 * @since 4.2.0
	 *
	 * @param string $locale The locale slug.
	 * @return true|WP_Error True when valid, an error otherwise.
	 */
	public function validate_locale( $locale ) {
		if ( GP_Locales::by_slug( (string) $locale ) ) {
			return true;
		}

		return $this->invalid_locale_error();
	}

	/**
	 * Returns the format keys the import endpoints accept.
	 *
	 * Every registered format can be imported except `php`, which is export-only, matching
	 * the legacy import screens.
	 *
	 * @since 4.2.0
	 *
	 * @return string[] The format keys.
	 */
	protected function import_format_keys() {
		return array_values( array_diff( array_keys( GP::$formats ), array( 'php' ) ) );
	}

	/**
	 * Builds the `{ url, format, filename }` body the export-file endpoints return.
	 *
	 * Both export-file routes answer with the same three keys, so the shape is defined once.
	 * The `url` always points at a legacy non-REST download route — that coupling is
	 * documented in `docs/rest-api/README.md`.
	 *
	 * @since 4.2.0
	 *
	 * @param string $url      The download URL.
	 * @param string $format   The format key, or `csv` for glossaries.
	 * @param string $filename The suggested filename.
	 * @return WP_REST_Response The response.
	 */
	protected function export_file_response( $url, $format, $filename ) {
		return rest_ensure_response(
			array(
				'url'      => $url,
				'format'   => $format,
				'filename' => $filename,
			)
		);
	}

	/**
	 * Strips the create-only defaults from a PATCH argument list.
	 *
	 * WordPress injects an argument's `default` for every unsent key, which would silently
	 * overwrite stored values on a partial update. Update endpoints therefore declare their
	 * arguments without defaults, and any argument list reused from a create endpoint goes
	 * through this helper first.
	 *
	 * @since 4.2.0
	 *
	 * @param array $params The create arguments.
	 * @return array The arguments without defaults.
	 */
	protected function without_param_defaults( $params ) {
		foreach ( $params as $name => $param ) {
			unset( $params[ $name ]['default'] );
		}

		return $params;
	}

	/**
	 * Creates the error returned when the caller is authenticated but not authorised.
	 *
	 * A `403` never states whether the resource exists, so it cannot be used to enumerate IDs.
	 *
	 * @since 4.2.0
	 *
	 * @param string $message Optional. Human readable message.
	 * @return WP_Error The error.
	 */
	protected function forbidden_error( $message = '' ) {
		if ( '' === $message ) {
			$message = __( 'You are not allowed to do that.', 'glotpress' );
		}

		return gp_rest_error(
			'glotpress_forbidden',
			$message
		);
	}

	/**
	 * Checks a GlotPress permission for the current user.
	 *
	 * WordPress establishes who is making the request (cookie and nonce, Application
	 * Passwords, or any authentication plugin). GlotPress then decides whether that user holds
	 * the requested permission. The two failures are reported differently: an unauthenticated
	 * caller gets `401 rest_forbidden`, an authenticated caller without the permission gets
	 * `403 glotpress_forbidden`.
	 *
	 * The check goes through `GP_Permission::current_user_can()` rather than querying the
	 * permissions table, so the `gp_pre_can_user` and `gp_can_user` filters keep working for
	 * plugins that extend the permission model.
	 *
	 * @since 4.2.0
	 *
	 * @param string   $action      GlotPress action, e.g. `write`.
	 * @param string   $object_type GlotPress object type, e.g. `project`.
	 * @param int|null $object_id   Object ID, or null for a global check.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	protected function check_permission( $action, $object_type, $object_id = null ) {
		$auth = $this->check_authenticated();

		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		if ( ! GP::$permission->current_user_can( $action, $object_type, $object_id ) ) {
			return $this->forbidden_error();
		}

		return true;
	}

	/**
	 * Checks that the request is authenticated on a GlotPress-authorised route.
	 *
	 * Every `permission_callback` that checks a GlotPress right starts here, so the
	 * unauthenticated answer is defined once: `401 rest_forbidden`, the same split
	 * `check_permission()` documents. (Routes that are only about the caller — `/settings` —
	 * use `check_authentication()` and its `rest_not_logged_in` convention instead.)
	 *
	 * @since 4.2.0
	 *
	 * @return true|WP_Error True when authenticated, an error otherwise.
	 */
	protected function check_authenticated() {
		if ( ! is_user_logged_in() ) {
			return gp_rest_error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to do that.', 'glotpress' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return true;
	}

	/**
	 * Checks that the request is authenticated.
	 *
	 * GlotPress authorizes against its own permission model, but the "self" resources — the
	 * current user and their settings — only need to know who is calling, like the legacy
	 * pages that require a login. The unauthenticated response follows the WordPress core
	 * convention for such routes.
	 *
	 * @since 4.2.0
	 *
	 * @return true|WP_Error True when authenticated, an error otherwise.
	 */
	public function check_authentication() {
		if ( ! is_user_logged_in() ) {
			return gp_rest_error(
				'rest_not_logged_in',
				__( 'You are not currently logged in.', 'glotpress' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return true;
	}
}
