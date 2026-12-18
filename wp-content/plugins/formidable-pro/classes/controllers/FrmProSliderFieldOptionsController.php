<?php
/**
 * Builder integration: renders the combined enhancements panel inside a
 * Slider field's options and enqueues the builder assets.
 *
 * @package FrmProSlider
 *
 * @since 7.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Class FrmProSliderFieldOptionsController
 *
 * @since 7.2
 */
class FrmProSliderFieldOptionsController {

	/**
	 * Renders slider settings from FrmProFieldRange::show_options().
	 *
	 * @since 7.2
	 *
	 * @param array|object $field Formidable field.
	 *
	 * @return void
	 */
	public static function render_field_options( $field ) {
		if ( FrmProSliderFieldHelper::SLIDER_TYPE !== FrmField::get_field_type( $field ) ) {
			return;
		}

		$field_id = absint( FrmProSliderFieldHelper::get_field_prop( $field, 'id', 0 ) );
		$form_id  = absint( FrmProSliderFieldHelper::get_field_prop( $field, 'form_id', 0 ) );

		// Unsaved (new) fields carry a temporary string ID. Field options are
		// keyed by the real integer ID, so the panel renders after the first save.
		if ( ! $field_id ) {
			return;
		}

		include FrmProAppHelper::plugin_path() . '/classes/views/frmpro-fields/back-end/slider/field-options.php';
	}

	/**
	 * Enqueue the slider settings script and shared styles on the builder page.
	 *
	 * @since 7.2
	 *
	 * @return void
	 */
	public static function enqueue_builder_assets() {
		if ( ! FrmAppHelper::is_form_builder_page() ) {
			return;
		}

		$url = FrmProAppHelper::plugin_url() . '/';
		$ver = FrmProDb::$plug_version;

		wp_enqueue_style( 'frm-slider-inputs', $url . 'css/slider.css', array(), $ver );
		wp_enqueue_style( 'formidable-settings-components' );
		wp_enqueue_script( 'frm-slider-builder', $url . 'js/admin/slider.js', array( 'frm-slider' ), $ver, true );
	}
}
