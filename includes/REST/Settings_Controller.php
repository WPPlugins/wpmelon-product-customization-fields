<?php
/**
 * REST: plugin settings.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\REST;

use WPMelon\PCF\Services\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Store-wide settings. Requires manage_woocommerce.
 *
 *   GET /settings               { remove_data: bool, … }
 *   PUT /settings { key: bool } partial update; unknown keys are ignored
 */
class Settings_Controller extends \WP_REST_Controller {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->namespace = 'wpm-pcf/v1';
		$this->rest_base = 'settings';
		$this->settings  = $settings;
	}

	/**
	 * Registers routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => fn() => rest_ensure_response( $this->settings->all() ),
					'permission_callback' => [ $this, 'permissions_check' ],
				],
				[
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => [ $this, 'update' ],
					'permission_callback' => [ $this, 'permissions_check' ],
				],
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
	 * PUT /settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function update( $request ): \WP_REST_Response {
		$body = $request->get_json_params();
		return rest_ensure_response( $this->settings->update( is_array( $body ) ? $body : $request->get_body_params() ) );
	}
}
