<?php
/**
 * Shared presentation and utility helpers for slider fields.
 *
 * @package FrmProSlider
 *
 * @since 7.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Class FrmProSliderFieldHelper
 *
 * @since 7.2
 */
class FrmProSliderFieldHelper {

	/**
	 * Formidable's Slider field stores the internal type string 'range'
	 * (it renders as <input type="range">). The UI label is "Slider".
	 *
	 * @var string
	 *
	 * @since 7.2
	 */
	const SLIDER_TYPE = 'range';

	/**
	 * Read a top-level COLUMN from a Formidable field whether it arrives as an
	 * array or an object (Formidable passes either depending on context).
	 *
	 * @since 7.2
	 *
	 * @param array|object $field    Formidable field.
	 * @param string       $key      Column name.
	 * @param mixed        $fallback Value returned when the column is absent.
	 *
	 * @return mixed
	 */
	public static function get_field_prop( $field, $key, $fallback = '' ) {
		if ( is_array( $field ) ) {
			return $field[ $key ] ?? $fallback;
		}
		return $field->$key ?? $fallback;
	}

	/**
	 * Return whether a Slider field is configured as a double-handle range
	 * slider (field option is_range_slider). A range slider selects a low/high
	 * pair rather than a single value, so it has no single number to
	 * redistribute, Linked Slider groups do not apply to it.
	 *
	 * @since 7.2
	 *
	 * @param array|object $field Formidable field.
	 *
	 * @return bool
	 */
	public static function is_range_slider( $field ) {
		// FrmField::get_option() resolves both field shapes and both nesting
		// levels (top-level key during a builder save, field_options otherwise).
		return ! empty( FrmField::get_option( $field, 'is_range_slider' ) );
	}

	/**
	 * Return whether a field is a single-value Slider (a Slider that is not a
	 * double-handle range slider). Only these support Linked Slider groups.
	 *
	 * @since 7.2
	 *
	 * @param array|object $field Formidable field.
	 *
	 * @return bool
	 */
	public static function is_single_value_slider( $field ) {
		return self::SLIDER_TYPE === FrmField::get_field_type( $field ) && ! self::is_range_slider( $field );
	}

	/**
	 * Return the slider (range) fields on a form, optionally excluding one
	 * field and/or restricting to single-value sliders.
	 *
	 * The type query itself is Formidable's, FrmField::get_all_types_in_form()
	 * reads from Formidable's own field transients, so the result is shared with
	 * the rest of the request instead of warmed separately here, and the
	 * cache-miss path orders by field_order (the order the builder shows). Only
	 * the two add-on-specific filters stay local.
	 *
	 * Note the $inc_sub default of 'exclude': fields inside a repeater or an
	 * embedded form are left out, which is what a Linked Slider Group wants —
	 * a repeated row has no single value to hold a share of the group total.
	 *
	 * @since 7.2
	 *
	 * @param int  $form_id           Form ID.
	 * @param int  $exclude_field_id  Field ID to omit (0 to keep all).
	 * @param bool $single_value_only Exclude double-handle range sliders.
	 *
	 * @return array Field objects of type 'range'.
	 */
	public static function get_slider_fields( $form_id, $exclude_field_id = 0, $single_value_only = false ) {
		$form_id          = absint( $form_id );
		$exclude_field_id = absint( $exclude_field_id );

		if ( ! $form_id ) {
			return array();
		}

		// No $limit argument on purpose: get_all_types_in_form() returns a single
		// field OBJECT rather than an array when the limit is 1.
		$fields = FrmField::get_all_types_in_form( $form_id, self::SLIDER_TYPE );

		if ( ! is_array( $fields ) ) {
			return array();
		}

		$result = array();

		foreach ( $fields as $field ) {
			if ( $exclude_field_id && (int) $field->id === $exclude_field_id ) {
				continue;
			}

			if ( $single_value_only && ! self::is_single_value_slider( $field ) ) {
				continue;
			}

			$result[] = $field;
		}

		return $result;
	}

	/**
	 * Render both builder value displays so settings can switch them immediately.
	 *
	 * @since 7.2
	 *
	 * @param array|object $field   Formidable field.
	 * @param string       $display Formatted value markup.
	 * @param array        $values  Numeric slider values.
	 *
	 * @return string
	 */
	public static function builder_value_html( $field, $display, $values ) {
		$precise    = FrmProSliderFieldOptions::get( $field, FrmProSliderFieldOptions::PRECISE_INPUT );
		$attributes = array( 'data-frmpro-slider-display' => '' );

		if ( $precise ) {
			$attributes['hidden'] = 'hidden';
		}

		$numbers = array( 'class' => 'frmpro-slider-precise-preview' );

		if ( ! $precise ) {
			$numbers['class'] .= ' frm_hidden';
		}

		$tag = count( $values ) > 1 ? 'div' : 'span';

		$html = '<' . $tag . FrmAppHelper::array_to_html_params( $attributes ) . '>' . $display . '</' . $tag . '>'
			. '<span' . FrmAppHelper::array_to_html_params( $numbers ) . '>' . self::precise_input_html( $field, $values, true ) . '</span>';

		return count( $values ) > 1 ? '<div>' . $html . '</div>' : $html;
	}

	/**
	 * Render optional number controls without duplicating submitted field values.
	 *
	 * @since 7.2
	 *
	 * @param array|object $field      Formidable field.
	 * @param array        $values     One value or the two range endpoints.
	 * @param bool         $is_builder Whether the controls are on the builder canvas.
	 *
	 * @return string
	 */
	public static function precise_input_html( $field, $values, $is_builder = false ) {
		$html = '<span class="frmpro-slider-numbers">';
		$name = self::get_field_prop( $field, 'name', '' );

		foreach ( $values as $index => $value ) {
			/* translators: %s: slider field name. */
			$label = sprintf( __( '%s, exact value', 'formidable-pro' ), $name );

			if ( count( $values ) > 1 ) {
				/* translators: %s: slider field name. */
				$label = sprintf( 0 === $index ? __( '%s, minimum value', 'formidable-pro' ) : __( '%s, maximum value', 'formidable-pro' ), $name );
			}

			$attributes = array(
				'type'                 => 'number',
				'class'                => 'frmpro-slider-number',
				'aria-label'           => $label,
				'inputmode'            => 'decimal',
				'value'                => $value,
				'min'                  => FrmField::get_option( $field, 'minnum' ),
				'max'                  => FrmField::get_option( $field, 'maxnum' ),
				'step'                 => FrmField::get_option( $field, 'step' ),
				'data-frmpro-endpoint' => $index,
			);

			if ( $is_builder || FrmField::get_option( $field, 'read_only' ) ) {
				$attributes['disabled'] = 'disabled';
			}

			$html .= '<input' . FrmAppHelper::array_to_html_params( $attributes ) . ' />';
		}

		return $html . '</span>';
	}
}
