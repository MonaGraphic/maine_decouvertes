<?php
/**
 * Loads linked slider behavior for the current form.
 *
 * @since 7.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Class FrmProSliderFrontendController
 *
 * @since 7.2
 */
class FrmProSliderFrontendController {

	/**
	 * Build the combined payload, or null when nothing is configured.
	 *
	 * @since 7.2
	 *
	 * @param array $fields Slider fields in the rendered form.
	 *
	 * @return array|null
	 */
	private static function build_payload( $fields ) {
		if ( ! $fields ) {
			return null;
		}

		// Linked groups apply only to single-value sliders: a double-handle range
		// slider stores a low/high pair, so it has no single number to hold a
		// share of the group total.
		$single_value = array();

		foreach ( $fields as $field ) {
			if ( FrmProSliderFieldHelper::is_single_value_slider( $field ) ) {
				$single_value[] = $field;
			}
		}

		$groups = FrmProSliderLinkedGroups::get_frontend_payload( $single_value );

		// Every slider gets assets, even with no group: slider.js keeps each handle
		// centered on its value, and the stylesheet lays it out.
		return array(
			'groups' => $groups,
		);
	}

	/**
	 * Text slider.js shows when it has to change a value the person typed. The
	 * {tokens} are filled in by the script.
	 *
	 * @since 7.2
	 *
	 * @return array<string,string>
	 */
	private static function get_messages() {
		return array(
			/* translators: {value}: value the slider was set to, {group}: group name, {total}: group total. */
			'fixed'    => __( 'Set to {value} instead of {requested}, because {group} must add up to exactly {total}.', 'formidable-pro' ),
			/* translators: {value}: value the slider was set to, {group}: group name, {total}: group total. */
			'max'      => __( 'Set to {value} instead of {requested}, because {group} must add up to no more than {total}.', 'formidable-pro' ),
			/* translators: {value}: value the slider was set to, {group}: group name, {total}: group total. */
			'min'      => __( 'Set to {value} instead of {requested}, because {group} must add up to at least {total}.', 'formidable-pro' ),
			'group'    => __( 'these linked sliders', 'formidable-pro' ),
			/* translators: {total}: group total. */
			'adjusted' => __( 'The other linked sliders were adjusted to fit the total of {total}.', 'formidable-pro' ),
		);
	}

	/**
	 * Enqueues slider assets only for a form being rendered.
	 *
	 * @since 7.2
	 *
	 * @param array $params Parameters for the rendered form.
	 *
	 * @return void
	 */
	public static function maybe_enqueue_assets( $params ) {
		$form_id = absint( $params['form_id'] ?? 0 );

		if ( ! $form_id ) {
			return;
		}

		$fields  = FrmField::get_all_types_in_form( $form_id, FrmProSliderFieldHelper::SLIDER_TYPE, '', 'include' );
		$payload = self::build_payload( $fields );

		if ( null !== $payload ) {
			self::enqueue_assets( $payload );
		}
	}

	/**
	 * Enqueue the front-end assets and inline the given payload.
	 *
	 * @since 7.2
	 *
	 * @param array $payload Combined payload.
	 *
	 * @return void
	 */
	private static function enqueue_assets( $payload ) {
		$url = FrmProAppHelper::plugin_url() . '/';
		$ver = FrmProDb::$plug_version;

		wp_enqueue_script( 'frm-slider', $url . 'js/slider.js', array(), $ver, true );
		wp_enqueue_style( 'frm-slider-inputs', $url . 'css/slider.css', array(), $ver );

		if ( wp_style_is( 'formidable', 'done' ) ) {
			wp_print_styles( 'frm-slider-inputs' );
		}

		wp_add_inline_script(
			'frm-slider',
			'window.frmProSliderData = window.frmProSliderData || { groups: [] };'
			. 'window.frmProSliderData.groups = window.frmProSliderData.groups.concat(' . wp_json_encode( $payload['groups'] ) . ');'
			. 'window.frmProSliderData.messages = ' . wp_json_encode( self::get_messages() ) . ';',
			'before'
		);
	}

	/**
	 * Enqueue on Formidable admin pages so the builder canvas shows linked groups.
	 * Called when the existing Pro builder assets are loaded.
	 *
	 * @since 7.2
	 *
	 * @return void
	 */
	public static function maybe_enqueue_admin() {
		if ( ! FrmAppHelper::is_form_builder_page() ) {
			return;
		}

		$form_id = FrmAppHelper::get_param( 'id', 0, 'get', 'absint' );
		$fields  = FrmField::get_all_types_in_form( $form_id, FrmProSliderFieldHelper::SLIDER_TYPE );
		$payload = self::build_payload( $fields );

		if ( null === $payload ) {
			$payload = array(
				'groups' => array(),
			);
		}

		self::enqueue_assets( $payload );
	}
}
