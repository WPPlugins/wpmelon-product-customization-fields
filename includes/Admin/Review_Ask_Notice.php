<?php
/**
 * Admin notice for the one-time review ask.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Admin;

use WPMelon\PCF\Services\Review_Ask;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the review ask (Services\Review_Ask) once it is due, to users who can
 * manage product options, on the screens where a store owner looks at how the
 * shop is doing: the Dashboard, the Products and Orders lists and Products →
 * Product Options. Never in the network admin, never on the storefront.
 *
 * The buttons post the choice to wpm-pcf/v1/review-ask; core's × counts as
 * "Maybe later". A failed request only means the notice shows again on the
 * next page. Without JavaScript the links still work and nothing is stored.
 */
class Review_Ask_Notice {

	/**
	 * Script and style handle (inline only).
	 */
	private const HANDLE = 'wpm-pcf-review-ask';

	/**
	 * Screens the notice shows on.
	 */
	private const SCREENS = [
		'dashboard',
		'edit-product',
		'edit-shop_order',
		'woocommerce_page_wc-orders',
		'product_page_' . Admin_Page::SLUG,
	];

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
		$this->ask = $ask;
	}

	/**
	 * Registers hooks.
	 */
	public function register(): void {
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
		add_action( 'admin_notices', [ $this, 'print_notice' ] );
	}

	/**
	 * Whether the notice shows for this screen and user now.
	 *
	 * @param \WP_Screen|null $screen  Current screen.
	 * @param int             $user_id User.
	 * @param int             $now     Unix time.
	 */
	public function should_show( ?\WP_Screen $screen, int $user_id, int $now ): bool {
		return self::is_eligible_screen( $screen )
			&& user_can( $user_id, 'manage_woocommerce' )
			&& $this->ask->is_due( $now );
	}

	/**
	 * Whether the notice belongs on a screen. The HPOS orders list and its
	 * order editor share one screen id; WooCommerce itself treats only the
	 * `edit` and `new` actions as the editor (a filtered list carries `action=-1`).
	 *
	 * @param \WP_Screen|null $screen Current screen.
	 */
	public static function is_eligible_screen( ?\WP_Screen $screen ): bool {
		if ( ! $screen || is_network_admin() || ! in_array( $screen->id, self::SCREENS, true ) ) {
			return false;
		}
		if ( 'woocommerce_page_wc-orders' === $screen->id ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check.
			$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
			return ! in_array( $action, [ 'edit', 'new' ], true );
		}
		return true;
	}

	/**
	 * Enqueues the inline script and styles, only where the notice shows.
	 */
	public function enqueue(): void {
		if ( ! $this->should_show( get_current_screen(), get_current_user_id(), time() ) ) {
			return;
		}

		// Inline-only handles: wp-api-fetch carries core's REST nonce middleware.
		wp_register_script( self::HANDLE, false, [ 'wp-api-fetch' ], WPM_PCF_VERSION, true );
		wp_add_inline_script( self::HANDLE, self::script() );
		wp_enqueue_script( self::HANDLE );

		wp_register_style( self::HANDLE, false, [], WPM_PCF_VERSION );
		wp_add_inline_style( self::HANDLE, self::styles() );
		wp_enqueue_style( self::HANDLE );
	}

	/**
	 * Prints the notice.
	 */
	public function print_notice(): void {
		echo $this->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render() escapes every part.
	}

	/**
	 * The notice's markup for the current screen and user, or '' when it does not show.
	 */
	public function render(): string {
		if ( ! $this->should_show( get_current_screen(), get_current_user_id(), time() ) ) {
			return '';
		}

		$later = $this->ask->can_snooze()
			? sprintf(
				'<button type="button" class="button" data-wpm-pcf-review-choice="%1$s">%2$s</button>',
				esc_attr( Review_Ask::CHOICE_LATER ),
				esc_html__( 'Maybe later', 'wpmelon-product-customization-fields' )
			)
			: '';

		return sprintf(
			'<div class="notice notice-info is-dismissible wpm-pcf-review-ask" data-wpm-pcf-review-ask>'
				. '<p><strong>%1$s</strong><br>%2$s</p>'
				. '<p class="wpm-pcf-review-ask__actions">'
				. '<a class="button button-primary" href="%3$s" target="_blank" rel="noopener noreferrer" data-wpm-pcf-review-choice="%4$s">%5$s</a>'
				. '%6$s'
				. '<button type="button" class="button-link" data-wpm-pcf-review-choice="%7$s">%8$s</button>'
				. '<span class="description wpm-pcf-review-ask__help">%9$s <a href="%10$s" target="_blank" rel="noopener noreferrer">%11$s</a></span>'
				. '</p></div>',
			esc_html__( 'An order with your product options just came in.', 'wpmelon-product-customization-fields' ),
			esc_html__( 'If Product Customization Fields is helping your shop, would you leave a quick review on WordPress.org? It helps other shop owners find it.', 'wpmelon-product-customization-fields' ),
			esc_url( Review_Ask::REVIEW_URL ),
			esc_attr( Review_Ask::CHOICE_REVIEW ),
			esc_html__( 'Leave a review', 'wpmelon-product-customization-fields' ),
			$later,
			esc_attr( Review_Ask::CHOICE_DISMISS ),
			esc_html__( 'Don’t ask again', 'wpmelon-product-customization-fields' ),
			esc_html__( 'Something’s not right?', 'wpmelon-product-customization-fields' ),
			esc_url( Review_Ask::SUPPORT_URL ),
			esc_html__( 'Tell us', 'wpmelon-product-customization-fields' )
		);
	}

	/**
	 * Posts the choice and removes the notice. Delegated, because core adds the
	 * × button on DOM ready. The review link keeps its default action, so the
	 * review form still opens in a new tab (a middle click on it counts too);
	 * the notice goes once that has run.
	 */
	private static function script(): string {
		return '(function(){'
			. 'function send(c){wp.apiFetch({path:"/wpm-pcf/v1/review-ask",method:"POST",data:{choice:c}}).catch(function(){});}'
			. 'function onClick(e){'
			. 'var t=e.target instanceof Element?e.target:null;if(!t){return;}'
			. 'if(e.type==="auxclick"&&(e.button!==1||!t.closest("a[data-wpm-pcf-review-choice]"))){return;}'
			. 'var n=t.closest("[data-wpm-pcf-review-ask]");if(!n){return;}'
			. 'if(t.closest(".notice-dismiss")){send("' . Review_Ask::CHOICE_LATER . '");return;}'
			. 'var b=t.closest("[data-wpm-pcf-review-choice]");if(!b){return;}'
			. 'send(b.getAttribute("data-wpm-pcf-review-choice"));'
			. 'setTimeout(function(){n.remove();},0);'
			. '}'
			. 'document.addEventListener("click",onClick);'
			. 'document.addEventListener("auxclick",onClick);'
			. '})();';
	}

	/**
	 * Lays out the action row with WordPress's own button styles.
	 */
	private static function styles(): string {
		return '.wpm-pcf-review-ask__actions{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px}'
			. '.wpm-pcf-review-ask__help{font-size:12px}';
	}
}
