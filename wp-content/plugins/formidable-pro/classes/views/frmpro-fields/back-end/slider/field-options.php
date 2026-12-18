<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}
?>
<tr>
	<td colspan="2">
		<div class="frmpro-panel" data-field-id="<?php echo esc_attr( $field_id ); ?>" data-form-id="<?php echo esc_attr( $form_id ); ?>">
			<?php
			$precise_attributes = array(
				'type'  => 'checkbox',
				'name'  => FrmProSliderFieldOptions::input_name( FrmProSliderFieldOptions::PRECISE_INPUT, $field_id ),
				'value' => '1',
			);

			if ( FrmProSliderFieldOptions::get( $field, FrmProSliderFieldOptions::PRECISE_INPUT ) ) {
				$precise_attributes['checked'] = 'checked';
			}
			?>
			<p class="frm_form_field">
				<label class="frm_primary_label frm-mb-0"><input<?php FrmAppHelper::array_to_html_params( $precise_attributes, true ); ?> /> <?php esc_html_e( 'Allow precise input', 'formidable-pro' ); ?></label>
			</p>
			<?php
			// Linked Slider groups only apply to single-value sliders. A double-handle
			// range slider stores a low/high pair, so there is no single value to keep
			// summing to a group total, hide the section for those.
			if ( ! FrmProSliderFieldHelper::is_range_slider( $field ) ) {
				FrmProSliderLinkedSlidersController::render_section( $field, $field_id, $form_id );
			}
			?>
		</div>
	</td>
</tr>
