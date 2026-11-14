<?php
/**
 * REST: option groups.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\REST;

use WPMelon\PCF\Model\Group;
use WPMelon\PCF\Model\Group_Repository;
use WPMelon\PCF\Model\Schema_Sanitizer;
use WPMelon\PCF\Services\Selection_Resolver;

defined( 'ABSPATH' ) || exit;

/**
 * CRUD for option groups under `wpm-pcf/v1/groups`. Requires manage_woocommerce.
 *
 *   GET    /groups                  list (all statuses)
 *   POST   /groups                  create (scope defaults to `none`)
 *   GET    /groups/{id}             read
 *   PUT    /groups/{id}             update (partial: only the keys sent)
 *   DELETE /groups/{id}             delete permanently
 *   POST   /groups/{id}/duplicate   copy (starts disabled)
 *   POST   /groups/reorder          { ids: int[] }
 */
class Groups_Controller extends \WP_REST_Controller {

	/**
	 * Group storage.
	 *
	 * @var Group_Repository
	 */
	private Group_Repository $repository;

	/**
	 * Input sanitizer.
	 *
	 * @var Schema_Sanitizer
	 */
	private Schema_Sanitizer $sanitizer;

	/**
	 * Used to report groups that are paused (unsupported constructs).
	 *
	 * @var Selection_Resolver
	 */
	private Selection_Resolver $resolver;

	/**
	 * Constructor.
	 *
	 * @param Group_Repository   $repository Group storage.
	 * @param Schema_Sanitizer   $sanitizer  Input sanitizer.
	 * @param Selection_Resolver $resolver   Selection resolver.
	 */
	public function __construct( Group_Repository $repository, Schema_Sanitizer $sanitizer, Selection_Resolver $resolver ) {
		$this->namespace  = 'wpm-pcf/v1';
		$this->rest_base  = 'groups';
		$this->repository = $repository;
		$this->sanitizer  = $sanitizer;
		$this->resolver   = $resolver;
	}

	/**
	 * Registers routes.
	 */
	public function register_routes(): void {
		$permission = [ $this, 'permissions_check' ];
		$id_arg     = [
			'id' => [
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			],
		];

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_items' ],
					'permission_callback' => $permission,
				],
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'create_item' ],
					'permission_callback' => $permission,
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/reorder',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'reorder_items' ],
				'permission_callback' => $permission,
				'args'                => [
					'ids' => [
						'type'     => 'array',
						'items'    => [ 'type' => 'integer' ],
						'required' => true,
					],
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_item' ],
					'permission_callback' => $permission,
					'args'                => $id_arg,
				],
				[
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => [ $this, 'update_item' ],
					'permission_callback' => $permission,
					'args'                => $id_arg,
				],
				[
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => [ $this, 'delete_item' ],
					'permission_callback' => $permission,
					'args'                => $id_arg,
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/duplicate',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'duplicate_item' ],
				'permission_callback' => $permission,
				'args'                => $id_arg,
			]
		);
	}

	/**
	 * Every route requires manage_woocommerce.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function permissions_check( $request ) {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}
		return new \WP_Error(
			'wpm_pcf_forbidden',
			__( 'Sorry, you are not allowed to manage product options.', 'wpmelon-product-customization-fields' ),
			[ 'status' => rest_authorization_required_code() ]
		);
	}

	/**
	 * GET /groups.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function get_items( $request ): \WP_REST_Response {
		return rest_ensure_response( array_map( [ $this, 'present' ], $this->repository->all() ) );
	}

	/**
	 * GET /groups/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( $request ) {
		$group = $this->repository->find( (int) $request['id'] );
		if ( null === $group ) {
			return $this->not_found();
		}
		return rest_ensure_response( $this->present( $group ) );
	}

	/**
	 * POST /groups.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( $request ) {
		$params = (array) $request->get_json_params();
		$fields = $this->sanitizer->sanitize_fields( $params['fields'] ?? [] );
		$error  = $this->sanitizer->validate_fields( $fields );
		if ( null !== $error ) {
			return $error;
		}

		$group = new Group(
			0,
			$this->sanitizer->sanitize_title( $params['title'] ?? '' ),
			array_key_exists( 'enabled', $params ) ? rest_sanitize_boolean( $params['enabled'] ) : true,
			$this->repository->next_menu_order(),
			$fields,
			$this->sanitizer->sanitize_assignment( $params['assignment'] ?? null )
		);

		return $this->save( $group, 201 );
	}

	/**
	 * PUT /groups/{id}: updates only the keys present in the body.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_item( $request ) {
		$group = $this->repository->find( (int) $request['id'] );
		if ( null === $group ) {
			return $this->not_found();
		}

		$params = (array) $request->get_json_params();
		if ( array_key_exists( 'title', $params ) ) {
			$group->title = $this->sanitizer->sanitize_title( $params['title'] );
		}
		if ( array_key_exists( 'enabled', $params ) ) {
			$group->enabled = rest_sanitize_boolean( $params['enabled'] );
		}
		if ( array_key_exists( 'fields', $params ) ) {
			$group->fields = $this->sanitizer->sanitize_fields( $params['fields'] );
			$error         = $this->sanitizer->validate_fields( $group->fields );
			if ( null !== $error ) {
				return $error;
			}
		}
		if ( array_key_exists( 'assignment', $params ) ) {
			$group->assignment = $this->sanitizer->sanitize_assignment( $params['assignment'] );
		}

		return $this->save( $group, 200 );
	}

	/**
	 * DELETE /groups/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_item( $request ) {
		$id = (int) $request['id'];
		if ( ! $this->repository->delete( $id ) ) {
			return $this->not_found();
		}
		return rest_ensure_response(
			[
				'deleted' => true,
				'id'      => $id,
			]
		);
	}

	/**
	 * POST /groups/{id}/duplicate.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function duplicate_item( $request ) {
		try {
			$copy = $this->repository->duplicate( (int) $request['id'] );
		} catch ( \RuntimeException $e ) {
			return $this->save_failed( $e );
		}
		if ( null === $copy ) {
			return $this->not_found();
		}
		$response = rest_ensure_response( $this->present( $copy ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * POST /groups/reorder.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function reorder_items( $request ): \WP_REST_Response {
		$this->repository->reorder( array_map( 'absint', (array) $request['ids'] ) );
		return rest_ensure_response( array_map( [ $this, 'present' ], $this->repository->all() ) );
	}

	/**
	 * Group as returned to the admin app.
	 *
	 * @param Group $group Group.
	 * @return array<string, mixed>
	 */
	public function present( Group $group ): array {
		$data = $group->to_array();
		// Empty settings must stay a JSON object, not [].
		foreach ( $data['fields'] as $i => $field ) {
			if ( empty( $field['settings'] ) ) {
				$data['fields'][ $i ]['settings'] = new \stdClass();
			}
		}
		$data['unsupported'] = $this->resolver->unsupported_reasons( $group );
		return $data;
	}

	/**
	 * Saves and responds.
	 *
	 * @param Group $group  Group.
	 * @param int   $status HTTP status on success.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function save( Group $group, int $status ) {
		try {
			$saved = $this->repository->save( $group );
		} catch ( \RuntimeException $e ) {
			return $this->save_failed( $e );
		}
		$response = rest_ensure_response( $this->present( $saved ) );
		$response->set_status( $status );
		return $response;
	}

	/**
	 * 404 error.
	 */
	private function not_found(): \WP_Error {
		return new \WP_Error( 'wpm_pcf_group_not_found', __( 'Option group not found.', 'wpmelon-product-customization-fields' ), [ 'status' => 404 ] );
	}

	/**
	 * 500 error for a failed write.
	 *
	 * @param \RuntimeException $e Failure.
	 */
	private function save_failed( \RuntimeException $e ): \WP_Error {
		return new \WP_Error(
			'wpm_pcf_save_failed',
			/* translators: %s: error message from WordPress. */
			sprintf( __( 'The option group could not be saved: %s', 'wpmelon-product-customization-fields' ), $e->getMessage() ),
			[ 'status' => 500 ]
		);
	}
}
