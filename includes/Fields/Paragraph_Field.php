<?php
/**
 * Paragraph content element.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A paragraph of plain text (the field description; line breaks kept). The
 * label only names it in the admin.
 */
class Paragraph_Field extends Abstract_Content_Element {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'paragraph';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Paragraph', 'wpmelon-product-customization-fields' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field schema.
	 */
	public function render_element( array $field ): string {
		return $this->text_html( $field );
	}
}
