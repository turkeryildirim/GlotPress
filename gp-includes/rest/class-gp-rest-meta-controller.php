<?php
/**
 * GlotPress REST API object meta controller.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Handles the object meta endpoints.
 *
 * The `gp_meta` table is an extension surface: plugins store arbitrary key/value data against
 * GlotPress objects with the `gp_get_meta()` and `gp_update_meta()` helpers, and GlotPress
 * itself never reads it. The REST endpoints expose that data over HTTP for the six object
 * types GlotPress defines. The object is validated, and the read and write rules match the
 * object's own endpoints: a hidden original or a translation of one is a `404` for callers
 * who cannot write to the project, and writing meta requires the same right as writing the
 * object itself.
 *
 * @since 4.2.0
 */
class GP_REST_Meta_Controller extends GP_REST_Controller {

	/**
	 * The base path of the resource.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	protected $rest_base = 'meta';

	/**
	 * The object types meta can be stored for.
	 *
	 * The key is the `object_type` column value and doubles as the not-found error resource
	 * name; the value names the `GP` property that loads the object.
	 *
	 * @since 4.2.0
	 * @var array
	 */
	const THINGS = array(
		'project'         => 'project',
		'original'        => 'original',
		'translation'     => 'translation',
		'translation_set' => 'translation_set',
		'glossary'        => 'glossary',
		'glossary_entry'  => 'glossary_entry',
	);

	/**
	 * The loaded objects of the current request, memoised for the permission check and the
	 * callback, keyed by `type:id`.
	 *
	 * @since 4.2.0
	 * @var array
	 */
	protected $objects = array();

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
					'args'                => $this->get_object_params(),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'put_item' ),
					'permission_callback' => array( $this, 'check_write_permission' ),
					'args'                => $this->get_put_params(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Retrieves the parameters that identify an object.
	 *
	 * @since 4.2.0
	 *
	 * @return array The parameters.
	 */
	public function get_object_params() {
		return array(
			'object_type' => array(
				'description'       => __( 'Type of the object the meta belongs to.', 'glotpress' ),
				'type'              => 'string',
				'enum'              => array_keys( self::THINGS ),
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'object_id'   => array(
				'description'       => __( 'ID of the object the meta belongs to.', 'glotpress' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Retrieves the parameters of the write endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The parameters.
	 */
	public function get_put_params() {
		return $this->get_object_params() + array(
			'key'   => array(
				'description'       => __( 'Meta key. Characters other than letters, numbers and underscores are removed.', 'glotpress' ),
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'value' => array(
				'description'       => __( 'Value to store. Scalars only: strings, integers, numbers and booleans.', 'glotpress' ),
				'type'              => array( 'string', 'integer', 'number', 'boolean' ),
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Returns the meta of an object as a key/value map.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_items( $request ) {
		$object = $this->load_object( $request );

		if ( null === $object ) {
			return $this->invalid_params_error();
		}

		if ( is_wp_error( $object ) ) {
			return $object;
		}

		$read = $this->check_read_access( $request->get_param( 'object_type' ), $object );
		if ( is_wp_error( $read ) ) {
			return $read;
		}

		$meta = gp_get_meta( $request->get_param( 'object_type' ), (int) $request->get_param( 'object_id' ) );

		// An object without meta is an empty map, not a missing one.
		return rest_ensure_response( (object) ( is_array( $meta ) ? $meta : array() ) );
	}

	/**
	 * Stores a meta value for an object.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function put_item( $request ) {
		$object = $this->load_object( $request );

		if ( null === $object ) {
			return $this->invalid_params_error();
		}

		if ( is_wp_error( $object ) ) {
			return $object;
		}

		$key = gp_sanitize_meta_key( (string) $request->get_param( 'key' ) );

		if ( '' === $key ) {
			return $this->invalid_params_error(
				__( 'The key must contain at least one letter, number or underscore.', 'glotpress' )
			);
		}

		$result = gp_update_meta(
			(int) $request->get_param( 'object_id' ),
			$key,
			$request->get_param( 'value' ),
			$request->get_param( 'object_type' )
		);

		if ( false === $result ) {
			return new WP_Error(
				'glotpress_meta_storage_failed',
				__( 'The meta value could not be stored.', 'glotpress' ),
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response(
			array(
				'key'   => $key,
				'value' => $request->get_param( 'value' ),
			)
		);
	}

	/**
	 * Checks whether the current user may store meta for the requested object.
	 *
	 * Runs as the write endpoint's `permission_callback`, so it sees the arguments before
	 * they are validated and defers to the validation when they do not identify an object:
	 * the resulting `400 rest_invalid_param` is more helpful than a not-found error.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_write_permission( $request ) {
		$object = $this->load_object( $request );

		if ( null === $object ) {
			return true;
		}

		if ( is_wp_error( $object ) ) {
			return $object;
		}

		$type = (string) $request->get_param( 'object_type' );

		// The hidden rule first: a caller who cannot even see the object gets a 404.
		$read = $this->check_read_access( $type, $object );
		if ( is_wp_error( $read ) ) {
			return $read;
		}

		switch ( $type ) {
			case 'project':
				return $this->check_permission( 'write', 'project', (int) $object->id );
			case 'original':
				return $this->check_permission( 'write', 'project', (int) $object->project_id );
			case 'translation':
				$set = GP::$translation_set->get( (int) $object->translation_set_id );
				return $this->check_permission( 'write', 'project', $set ? (int) $set->project_id : null );
			case 'translation_set':
				return $this->check_permission( 'write', 'project', (int) $object->project_id );
			case 'glossary':
				return $this->check_permission( 'approve', 'translation-set', (int) $object->translation_set_id );
			case 'glossary_entry':
				$glossary = GP::$glossary->get( (int) $object->glossary_id );
				return $this->check_permission( 'approve', 'translation-set', $glossary ? (int) $glossary->translation_set_id : null );
		}

		return true;
	}

	/**
	 * Loads the object the request refers to.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return GP_Thing|WP_Error|null The object, a not-found error, or null when the arguments
	 *                                do not identify an object and validation should report them.
	 */
	protected function load_object( $request ) {
		$type   = $request->get_param( 'object_type' );
		$raw_id = $request->get_param( 'object_id' );

		if ( ! is_string( $type ) || ! isset( self::THINGS[ $type ] ) ) {
			return null;
		}

		if ( null === $raw_id || ! is_numeric( $raw_id ) ) {
			return null;
		}

		$id = (int) $raw_id;
		if ( $id < 1 ) {
			return null;
		}

		$cache_key = $type . ':' . $id;
		if ( array_key_exists( $cache_key, $this->objects ) ) {
			return $this->objects[ $cache_key ];
		}

		$thing  = GP::${ self::THINGS[ $type ] };
		$object = $thing->get( $id );

		if ( ! $object ) {
			return $this->not_found_error(
				$type,
				__( 'The requested object could not be found.', 'glotpress' )
			);
		}

		$this->objects[ $cache_key ] = $object;

		return $object;
	}

	/**
	 * Checks whether the current user may read the object's meta.
	 *
	 * Meta follows the object: everything GlotPress reads publicly stays public, but the meta
	 * of a hidden original, or of a translation of one, is a `404` for callers who cannot
	 * write to the project, like the original itself.
	 *
	 * @since 4.2.0
	 *
	 * @param string   $type  The object type.
	 * @param GP_Thing $thing The object.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	protected function check_read_access( $type, $thing ) {
		$hidden = $this->hidden_original( $type, $thing );

		if ( null === $hidden ) {
			return true;
		}

		// The same check the original's own endpoint makes: writers see hidden strings.
		if ( GP::$permission->current_user_can( 'write', 'project', (int) $hidden->project_id ) ) {
			return true;
		}

		return $this->not_found_error(
			$type,
			__( 'The requested object could not be found.', 'glotpress' )
		);
	}

	/**
	 * Returns the original that hides the object, or null when the object is public.
	 *
	 * @since 4.2.0
	 *
	 * @param string   $type  The object type.
	 * @param GP_Thing $thing The object.
	 * @return GP_Original|null The hiding original, or null.
	 */
	protected function hidden_original( $type, $thing ) {
		if ( 'original' === $type ) {
			return -2 === (int) $thing->priority ? $thing : null;
		}

		if ( 'translation' === $type ) {
			$original = GP::$original->get( (int) $thing->original_id );

			if ( $original && -2 === (int) $original->priority ) {
				return $original;
			}
		}

		return null;
	}

	/**
	 * Creates an error for invalid arguments.
	 *
	 * @since 4.2.0
	 *
	 * @param string $message Optional. Human readable message.
	 * @return WP_Error The error.
	 */
	protected function invalid_params_error( $message = '' ) {
		if ( '' === $message ) {
			$message = __( 'The object_type and object_id arguments do not identify a GlotPress object.', 'glotpress' );
		}

		return new WP_Error( 'rest_invalid_param', $message, array( 'status' => 400 ) );
	}

	/**
	 * Retrieves the meta map schema.
	 *
	 * @since 4.2.0
	 *
	 * @return array The schema.
	 */
	public function get_item_schema() {
		return $this->add_additional_fields_schema(
			array(
				'$schema'     => 'http://json-schema.org/draft-04/schema#',
				'title'       => 'glotpress_meta',
				'type'        => 'object',
				/* translators: The meta map is open; keys and value types are up to the caller. */
				'description' => __( 'The meta of an object, as a key/value map. A value can be any JSON type, because the PHP meta API also stores arrays and objects; the REST write endpoint stores scalars only.', 'glotpress' ),
			)
		);
	}
}
