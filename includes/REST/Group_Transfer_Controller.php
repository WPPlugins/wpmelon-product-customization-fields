<?php
/**
 * REST: export and import of option groups.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\REST;

use WPMelon\PCF\Services\Group_Exporter;
use WPMelon\PCF\Services\Group_Importer;

defined( 'ABSPATH' ) || exit;

/**
 * JSON export and import under `wpm-pcf/v1/groups`. Requires manage_woocommerce
 * (and the REST nonce, like every cookie-authenticated route). The file never
 * touches the disk: export returns it as the response, import reads it from
 * the JSON request body.
 *
 *   GET  /groups/export?ids=1,2      the file (omit ids for every group)
 *   POST /groups/import?dry_run=1    the file as the body; dry_run saves nothing
 */
class Group_Transfer_Controller extends \WP_REST_Controller {

	/**
	 * Export builder.
	 *
	 * @var Group_Exporter
	 */
	private Group_Exporter $exporter;

	/**
	 * Importer.
	 *
	 * @var Group_Importer
	 */
	private Group_Importer $importer;

	/**
	 * Presents saved groups like the groups routes do.
	 *
	 * @var Groups_Controller
	 */
	private Groups_Controller $groups;

	/**
	 * Constructor.
	 *
	 * @param Group_Exporter    $exporter Export builder.
	 * @param Group_Importer    $importer Importer.
	 * @param Groups_Controller $groups   Groups controller (permissions, presentation).
	 */
	public function __construct( Group_Exporter $exporter, Group_Importer $importer, Groups_Controller $groups ) {
		$this->namespace = 'wpm-pcf/v1';
		$this->rest_base = 'groups';
		$this->exporter  = $exporter;
		$this->importer  = $importer;
		$this->groups    = $groups;
	}

	/**
	 * Registers routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/export',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'export_items' ],
				'permission_callback' => [ $this->groups, 'permissions_check' ],
				'args'                => [
					'ids' => [
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/import',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'import_items' ],
				'permission_callback' => [ $this->groups, 'permissions_check' ],
				'args'                => [
					'dry_run' => [
						'type'    => 'boolean',
						'default' => false,
					],
				],
			]
		);
	}

	/**
	 * GET /groups/export.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function export_items( $request ) {
		$ids = null;
		if ( null !== $request['ids'] && '' !== $request['ids'] ) {
			$ids = wp_parse_id_list( (string) $request['ids'] );
		}

		$file = $this->exporter->export( $ids );
		if ( null !== $ids && [] === $file['groups'] ) {
			return new \WP_Error( 'wpm_pcf_group_not_found', __( 'Option group not found.', 'wpmelon-product-customization-fields' ), [ 'status' => 404 ] );
		}
		return rest_ensure_response( $file );
	}

	/**
	 * POST /groups/import.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function import_items( $request ) {
		$dry_run = rest_sanitize_boolean( $request['dry_run'] );
		$bytes   = strlen( $request->get_body() );
		$data    = $request->get_json_params();

		$result = $dry_run ? $this->importer->plan( $data, $bytes ) : $this->importer->import( $data, $bytes );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$groups = [];
		foreach ( $result as $entry ) {
			$group = $entry['group'];
			$row   = [
				'title'    => $group->title,
				'fields'   => count( $group->fields ),
				'warnings' => $entry['warnings'],
			];
			if ( ! $dry_run ) {
				$row['group'] = $this->groups->present( $group );
			}
			$groups[] = $row;
		}

		$response = rest_ensure_response(
			[
				'dry_run' => $dry_run,
				'groups'  => $groups,
			]
		);
		$response->set_status( $dry_run ? 200 : 201 );
		return $response;
	}
}
