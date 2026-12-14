<?php
/**
 * REST: the review ask's choices.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\REST;

use WPMelon\PCF\Services\Review_Ask;

defined( 'ABSPATH' ) || exit;

/**
 * Stores a manager's answer to the review ask. Requires manage_woocommerce.
 *
 *   POST /review-ask { choice: review|later|dismiss }  { recorded: bool }
 *
 * recorded is false when nothing changed (the ask has not started or is
 * already closed), so repeating a request is harmless.
 */
class Review_Ask_Controller extends \WP_REST_Controller {

	/**
	 * Review ask.
	 *
	 * @var Review_Ask
	 */
	private Review_Ask $ask;

	/**
	 * Constructor.
	 *
	 * @param Review_Ask $ask Review ask.
	 */
	public function __construct( Review_Ask $ask ) {
		$this->namespace = 'wpm-pcf/v1';
		$this->rest_base = 'review-ask';
		$this->ask       = $ask;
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
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'record' ],
					'permission_callback' => [ $this, 'permissions_check' ],
					'args'                => [
						'choice' => [
							'type'     => 'string',
							'enum'     => [ Review_Ask::CHOICE_REVIEW, Review_Ask::CHOICE_LATER, Review_Ask::CHOICE_DISMISS ],
							'required' => true,
						],
					],
				],
			]
		);
	}

	/**
	 * Requires manage_woocommerce.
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
	 * POST /review-ask.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function record( $request ) {
		return rest_ensure_response( [ 'recorded' => $this->ask->record( (string) $request->get_param( 'choice' ), time() ) ] );
	}
}
