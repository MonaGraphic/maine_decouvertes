<?php
// Backwards compatibility "@since 6.31".

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}
?>
<div id="<?php echo esc_attr( $id ); ?>" class="frm_logic_row frm_logic_row_<?php echo esc_attr( $key ); ?> frm_grid_container">
	<p class="frm3 frm_form_field">
		<select
			name="<?php echo esc_attr( $names['hide_field'] ); ?>"
			<?php if ( ! empty( $onchange ) ) { ?>
				onchange="<?php echo $onchange; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"
			<?php } ?>
		>
			<option value=""><?php esc_html_e( '&mdash; Select &mdash;' ); ?></option>
			<?php
			foreach ( $form_fields as $ff ) {
				if ( is_array( $ff ) ) {
					$ff = (object) $ff;
				}

				if ( $ff->type === 'range' && FrmField::get_option( $ff, 'is_range_slider' ) ) {
					continue;
				}

				if ( in_array( $ff->type, $exclude_fields, true ) || FrmProField::is_list_field( $ff ) ) {
					continue;
				}

				// Address has no sensible whole-field meaning here ("any part matches" is confusing
				// when city/state/zip aren't interchangeable), so only its sub fields are offered.
				// Name keeps its pre-existing whole-field option (it flattens to a full name, see
				// FrmProFormActionsController::narrow_observed_value_to_sub_field()).
				if ( 'address' !== $ff->type ) {
					$selected = isset( $condition['hide_field'] ) && (string) $ff->id === (string) $condition['hide_field'];
					?>
					<option value="<?php echo esc_attr( $ff->id ); ?>"<?php selected( $selected ); ?>><?php echo esc_html( FrmProConditionalLogicController::get_logic_field_name( $ff ) ); ?></option>
					<?php
				}

				$ff_type_obj = FrmFieldFactory::get_field_object( $ff );

				if ( ! method_exists( $ff_type_obj, 'get_sub_fields' ) ) {
					unset( $ff );
					continue;
				}

				// Let a combo field's individual sub fields (e.g. Address's State, Name's Last) be selected as the trigger.
				foreach ( $ff_type_obj->get_sub_fields() as $sub_key => $sub_field ) {
					$sub_field_value = $ff->id . '_' . $sub_key;
					$selected        = isset( $condition['hide_field'] ) && $sub_field_value === (string) $condition['hide_field'];
					?>
					<option value="<?php echo esc_attr( $sub_field_value ); ?>"<?php selected( $selected ); ?>><?php echo esc_html( FrmProConditionalLogicController::get_logic_field_name( $ff ) . ' (' . $sub_field['label'] . ')' ); ?></option>
					<?php
				}

				unset( $ff );
			}
			?>
		</select>
	</p>
	<p class="frm2 frm_form_field">
		<select name="<?php echo esc_attr( $names['hide_field_cond'] ); ?>">
			<option value="==" <?php selected( $condition['hide_field_cond'], '==' ); ?>>
				<?php esc_html_e( 'equals', 'formidable-pro' ); ?>
			</option>
			<option value="!=" <?php selected( $condition['hide_field_cond'], '!=' ); ?>>
				<?php esc_html_e( 'does not equal', 'formidable-pro' ); ?> &nbsp;
			</option>
			<option value=">" <?php selected( $condition['hide_field_cond'], '>' ); ?>>
				<?php esc_html_e( 'is greater than', 'formidable-pro' ); ?>
			</option>
			<option value=">=" <?php selected( $condition['hide_field_cond'], '>=' ); ?>>
				<?php esc_html_e( 'is greater than or equal to', 'formidable-pro' ); ?>
			</option>
			<option value="<" <?php selected( $condition['hide_field_cond'], '<' ); ?>>
				<?php esc_html_e( 'is less than', 'formidable-pro' ); ?>
			</option>
			<option value="<=" <?php selected( $condition['hide_field_cond'], '<=' ); ?>>
				<?php esc_html_e( 'is less than or equal to', 'formidable-pro' ); ?>
			</option>
			<option value="LIKE" <?php selected( $condition['hide_field_cond'], 'LIKE' ); ?>>
				<?php esc_html_e( 'contains', 'formidable-pro' ); ?>
			</option>
			<option value="not LIKE" <?php selected( $condition['hide_field_cond'], 'not LIKE' ); ?>>
				<?php esc_html_e( 'does not contain', 'formidable-pro' ); ?>
			</option>
			<option value="LIKE%" <?php selected( $condition['hide_field_cond'], 'LIKE%' ); ?>>
				<?php esc_html_e( 'starts with', 'formidable-pro' ); ?>
			</option>
			<option value="%LIKE" <?php selected( $condition['hide_field_cond'], '%LIKE' ); ?>>
				<?php esc_html_e( 'ends with', 'formidable-pro' ); ?>
			</option>
		</select>
	</p>
	<p class="frm6 frm_form_field">
		<span id="frm_show_selected_values_<?php echo esc_attr( $key . '_' . $meta_name ); ?>"><?php
			$selector_field_id = $condition['hide_field'] && is_numeric( $condition['hide_field'] ) ? (int) $condition['hide_field'] : 0;
			$selector_args     = array(
				'html_name' => $names['hide_opt'],
				'value'     => $condition['hide_opt'] ?? '',
				'source'    => 'form_actions',
			);

			FrmProFieldsHelper::show_field_value_selector( $condition['hide_field_cond'], $selector_field_id, $selector_args );
		?></span>
	</p>
	<?php do_action( 'frm_after_form_action_logic_row', $names, $condition, $id ); ?>
	<p class="frm1 frm_form_field">
		<a href="javascript:void(0)" class="frm_remove_tag" data-removeid="<?php echo esc_attr( $id ); ?>" <?php echo ! empty( $showlast ) ? 'data-showlast="' . esc_attr( $showlast ) . '"' : ''; ?> <?php echo ! empty( $hidelast ) ? 'data-hidelast="' . esc_attr( $hidelast ) . '"' : ''; ?>><?php FrmAppHelper::icon_by_class( 'frmfont frm_minus1_icon' ); ?></a>
		<a href="javascript:void(0)" class="frm_add_tag frm_add_<?php echo esc_attr( $type ); ?>_logic" data-emailkey="<?php echo esc_attr( $key ); ?>"><?php FrmAppHelper::icon_by_class( 'frmfont frm_plus1_icon' ); ?></a>
	</p>
</div>
