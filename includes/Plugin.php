<?php
/**
 * Plugin bootstrap.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF;

use WPMelon\PCF\Fields\Checkbox_Field;
use WPMelon\PCF\Fields\Color_Swatch_Field;
use WPMelon\PCF\Fields\Date_Field;
use WPMelon\PCF\Fields\Email_Field;
use WPMelon\PCF\Fields\Field_Type_Registry;
use WPMelon\PCF\Fields\File_Field;
use WPMelon\PCF\Fields\Heading_Field;
use WPMelon\PCF\Fields\Label_Swatch_Field;
use WPMelon\PCF\Fields\Number_Field;
use WPMelon\PCF\Fields\Paragraph_Field;
use WPMelon\PCF\Fields\Phone_Field;
use WPMelon\PCF\Fields\Radio_Field;
use WPMelon\PCF\Fields\Select_Field;
use WPMelon\PCF\Fields\Text_Field;
use WPMelon\PCF\Fields\Textarea_Field;
use WPMelon\PCF\Fields\Time_Field;
use WPMelon\PCF\Fields\Url_Field;
use WPMelon\PCF\Model\Group_Repository;
use WPMelon\PCF\Model\Schema_Sanitizer;
use WPMelon\PCF\Services\Assignment_Resolver;
use WPMelon\PCF\Services\Condition_Evaluator;
use WPMelon\PCF\Services\Price_Calculator;
use WPMelon\PCF\Services\Price_Display;
use WPMelon\PCF\Services\Selection_Resolver;
use WPMelon\PCF\Services\Settings;
use WPMelon\PCF\Services\Translations;
use WPMelon\PCF\Services\Upload_Service;
use WPMelon\PCF\Services\Upload_Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Wires services and modules.
 *
 * Services are built lazily on first use, never at plugins_loaded: Pro (and
 * third parties) add field types, price types and operators with filters
 * registered later in plugins_loaded, and the registries must see them.
 */
final class Plugin {

	/**
	 * Singleton.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Lazily built services, keyed by name.
	 *
	 * @var array<string, object>
	 */
	private array $services = [];

	/**
	 * Returns the singleton, booting it on first call.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Registers hooks for every module.
	 */
	private function boot(): void {
		add_action( 'init', [ Group_Repository::class, 'register_post_type' ] );
		add_action( 'save_post_' . Group_Repository::POST_TYPE, [ $this->groups(), 'maybe_bump_for_post' ] );
		add_action( 'deleted_post', [ $this->groups(), 'maybe_bump_for_post' ] );
		add_action( 'rest_api_init', [ $this, 'register_rest_routes' ] );
		$this->translations()->register();

		( new Frontend\Product_Form_Renderer( $this ) )->register();
		( new Frontend\Frontend_Assets( $this ) )->register();
		( new Frontend\Loop_Add_To_Cart( $this ) )->register();
		( new Frontend\Express_Pay_Guard( $this ) )->register();
		( new Cart\Cart_Handler( $this ) )->register();
		( new Cart\Store_Api_Handler() )->register();
		$this->cart_pricing()->register();
		( new Cart\Cart_Fees( $this ) )->register();
		( new Order\Order_Item_Handler( $this ) )->register();
		( new Cron\Upload_Cleanup( $this->uploads() ) )->register();

		if ( is_admin() ) {
			( new Admin\Admin_Page( $this ) )->register();
			( new Admin\Product_Data_Tab( $this ) )->register();
			( new Admin\Paused_Groups_Notice( $this ) )->register();
			( new Admin\File_Download_Handler( $this->uploads() ) )->register();
		}
	}

	/**
	 * Registers REST controllers (filterable for Pro).
	 */
	public function register_rest_routes(): void {
		$controllers = [
			new REST\Groups_Controller( $this->groups(), $this->sanitizer(), $this->selections() ),
			new REST\Lookup_Controller(),
			new REST\Uploads_Controller( $this->selections(), $this->uploads(), new Upload_Validator() ),
			new REST\Settings_Controller( $this->settings() ),
		];

		/**
		 * Filters the REST controllers registered under wpm-pcf/v1.
		 *
		 * @param \WP_REST_Controller[] $controllers Controllers.
		 * @param Plugin                $plugin      Plugin instance.
		 */
		$controllers = (array) apply_filters( 'wpm_pcf_rest_controllers', $controllers, $this );

		foreach ( $controllers as $controller ) {
			if ( $controller instanceof \WP_REST_Controller ) {
				$controller->register_routes();
			}
		}
	}

	/**
	 * Group storage.
	 */
	public function groups(): Group_Repository {
		return $this->service( 'groups', static fn() => new Group_Repository() );
	}

	/**
	 * Field type registry (built-ins + `wpm_pcf_field_types`).
	 */
	public function field_types(): Field_Type_Registry {
		return $this->service(
			'field_types',
			fn() => Field_Type_Registry::with_filters(
				[
					new Text_Field(),
					new Textarea_Field(),
					new Email_Field(),
					new Url_Field(),
					new Phone_Field(),
					new Number_Field(),
					new Select_Field(),
					new Radio_Field(),
					new Checkbox_Field(),
					new Color_Swatch_Field(),
					new Label_Swatch_Field(),
					new Date_Field(),
					new Time_Field(),
					new File_Field( $this->uploads() ),
					new Heading_Field(),
					new Paragraph_Field(),
				]
			)
		);
	}

	/**
	 * Price calculator (built-ins + `wpm_pcf_price_types`).
	 */
	public function prices(): Price_Calculator {
		return $this->service(
			'prices',
			static function () {
				/**
				 * Filters additional price types: name => fn( array $spec, float $base, array $context ): float.
				 *
				 * @param array<string, callable> $types Extra price types.
				 */
				$extra = (array) apply_filters( 'wpm_pcf_price_types', [] );
				return new Price_Calculator( wc_get_price_decimals(), array_filter( $extra, 'is_callable' ) );
			}
		);
	}

	/**
	 * Store-wide settings.
	 */
	public function settings(): Settings {
		return $this->service( 'settings', static fn() => new Settings() );
	}

	/**
	 * Customer upload storage.
	 */
	public function uploads(): Upload_Service {
		return $this->service( 'uploads', static fn() => new Upload_Service() );
	}

	/**
	 * Option prices in the cart (one instance: it remembers base prices).
	 */
	public function cart_pricing(): Cart\Cart_Pricing {
		return $this->service( 'cart_pricing', fn() => new Cart\Cart_Pricing( $this ) );
	}

	/**
	 * Option price display (tax display basis, plain-text suffixes).
	 */
	public function price_display(): Price_Display {
		return $this->service( 'price_display', static fn() => new Price_Display() );
	}

	/**
	 * Condition evaluator (built-ins + `wpm_pcf_condition_operators`).
	 */
	public function conditions(): Condition_Evaluator {
		return $this->service(
			'conditions',
			static function () {
				/**
				 * Filters additional condition operators: name => fn( mixed $value, mixed $rule_value ): bool.
				 *
				 * @param array<string, callable> $operators Extra operators.
				 */
				$extra = (array) apply_filters( 'wpm_pcf_condition_operators', [] );
				return new Condition_Evaluator( array_filter( $extra, 'is_callable' ) );
			}
		);
	}

	/**
	 * WPML / Polylang adapter (one instance: its hooks are registered at boot).
	 */
	public function translations(): Translations {
		return $this->service( 'translations', fn() => new Translations( $this->groups() ) );
	}

	/**
	 * Which groups apply to a product.
	 */
	public function assignment(): Assignment_Resolver {
		return $this->service( 'assignment', fn() => new Assignment_Resolver( $this->groups(), $this->translations() ) );
	}

	/**
	 * Server-side evaluation of option input.
	 */
	public function selections(): Selection_Resolver {
		return $this->service(
			'selections',
			fn() => new Selection_Resolver( $this->assignment(), $this->field_types(), $this->conditions(), $this->prices(), $this->translations() )
		);
	}

	/**
	 * Admin input sanitizer.
	 */
	public function sanitizer(): Schema_Sanitizer {
		return $this->service( 'sanitizer', fn() => new Schema_Sanitizer( $this->field_types() ) );
	}

	/**
	 * Drops every built service (tests, or after registries change).
	 */
	public function reset_services(): void {
		$keep           = array_intersect_key( $this->services, array_flip( [ 'groups', 'cart_pricing', 'translations' ] ) );
		$this->services = $keep;
	}

	/**
	 * Builds a service once.
	 *
	 * @template T of object
	 * @param string        $name    Service name.
	 * @param callable(): T $factory Factory.
	 * @return T
	 */
	private function service( string $name, callable $factory ) {
		if ( ! isset( $this->services[ $name ] ) ) {
			$this->services[ $name ] = $factory();
		}
		return $this->services[ $name ];
	}
}
