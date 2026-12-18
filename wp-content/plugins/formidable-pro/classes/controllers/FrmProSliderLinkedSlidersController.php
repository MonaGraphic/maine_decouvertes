<?php
/**
 * Linked Sliders feature: renders the group card in the builder.
 *
 * Nothing here saves. A group is not a record, it is the set of sliders on a
 * form sharing a frmpro_group_id, and every input in the card is named for
 * Formidable's own field_options save cycle (see FrmProSliderFieldOptions), so the form
 * save persists it. That is why this controller has no AJAX endpoints and no
 * nonce.
 *
 * Membership lives in each slider's own "Linked group" select: not linked, an
 * existing group on the form, or a new group. The card's member checkboxes are a
 * second way to set those selects (see setMembership() in admin/slider.js), so
 * there is still one stored value per slider.
 *
 * @package FrmProSlider
 *
 * @since 7.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Class FrmProSliderLinkedSlidersController
 *
 * @since 7.2
 */
class FrmProSliderLinkedSlidersController {

	/**
	 * Render the linked-group card for a slider field.
	 *
	 * @since 7.2
	 *
	 * @param array|object $field    Formidable field.
	 * @param int          $field_id Field ID.
	 * @param int          $form_id  Form ID.
	 *
	 * @return void
	 */
	public static function render_section( $field, $field_id, $form_id ) {
		/*
		 * The card is rendered even when there is nothing to link to yet. Sliders
		 * are added and removed in the builder without reloading the other panels,
		 * so admin/slider.js swaps the card between its empty state and its
		 * controls, and keeps the member list in step with the sliders on the canvas.
		 */
		$slider_fields = FrmProSliderFieldHelper::get_slider_fields( $form_id, $field_id, true );

		$current_group_id = FrmProSliderLinkedGroups::get_field_group_id( $field );
		$group            = FrmProSliderLinkedGroups::get_field_group( $field );
		$groups_on_form   = FrmProSliderLinkedGroups::get_groups_on_form( $form_id );

		// A fresh id for the "create new group" option. Choosing it is what
		// creates the group, no AJAX, no client-side id generation.
		$new_group_id = FrmProSliderLinkedGroups::generate_group_id();

		$group_name  = $group ? $group['name'] : '';
		$group_total = $group ? $group['total'] : 100;
		$group_mode  = $group ? $group['mode'] : 'max';

		$mode_options = array(
			'max'   => __( 'Maximum', 'formidable-pro' ),
			'min'   => __( 'Minimum', 'formidable-pro' ),
			'fixed' => __( 'Fixed', 'formidable-pro' ),
		);

		/*
		 * Every other single-value slider on the form, each with the group it is in
		 * now, so the card can offer to add it to this group or take it out.
		 */
		$candidates       = array();
		$frmpro_this_name = (string) FrmProSliderFieldHelper::get_field_prop( $field, 'name', '' );

		foreach ( $slider_fields as $slider_field ) {
			$candidate_group = FrmProSliderLinkedGroups::get_field_group_id( $slider_field );

			$candidates[ (int) $slider_field->id ] = array(
				'name'       => (string) $slider_field->name,
				'group_id'   => $candidate_group,
				'group_name' => isset( $groups_on_form[ $candidate_group ] ) ? $groups_on_form[ $candidate_group ]['name'] : '',
			);
		}

		include FrmProAppHelper::plugin_path() . '/classes/views/frmpro-fields/back-end/slider/linked-group-card.php';
	}
}
