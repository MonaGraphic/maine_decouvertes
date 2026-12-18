<?php
/**
 * A single After Payment row in the Lite payment action.
 *
 * @since 7.1
 *
 * @var int|string            $row_num       The row index, or __ROW__ in the template for new rows.
 * @var array                 $row           The saved status, field id and value for this row.
 * @var array                 $form_fields   The fields that can be updated.
 * @var array<string, string> $statuses      The payment statuses that can update a field.
 * @var string                $field_name    The input name for the change_field setting.
 * @var string                $id_prefix     The prefix for the HTML ids in this action.
 * @var string                $add_button_id The id of the Add button shown when there are no rows.
 * @var string                $rows_id       The id of the rows container.
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

$row_id      = $id_prefix . '_row_' . $row_num;
$input_name  = $field_name . '[' . $row_num . ']';
$saved_state = $row['status'] ?? '';
$saved_field = $row['id'] ?? '';
?>
<div id="<?php echo esc_attr( $row_id ); ?>" class="frm_pro_after_pay_row frm_grid_container" data-row="<?php echo esc_attr( $row_num ); ?>">
	<div class="frm4 frm_form_field frm-pb-0">
		<select name="<?php echo esc_attr( $input_name . '[status]' ); ?>" aria-label="<?php esc_attr_e( 'Payment Status', 'formidable-pro' ); ?>">
			<?php foreach ( $statuses as $status_key => $status_label ) { ?>
				<option value="<?php echo esc_attr( $status_key ); ?>" <?php selected( $saved_state, $status_key ); ?>><?php echo esc_html( $status_label ); ?></option>
			<?php } ?>
		</select>
	</div>
	<div class="frm4 frm_form_field frm-pb-0">
		<select name="<?php echo esc_attr( $input_name . '[id]' ); ?>" aria-label="<?php esc_attr_e( 'Field', 'formidable-pro' ); ?>">
			<option value=""><?php esc_html_e( '&mdash; Select Field &mdash;', 'formidable-pro' ); ?></option>
			<?php foreach ( $form_fields as $field ) { ?>
				<option value="<?php echo esc_attr( $field->id ); ?>" <?php selected( (string) $saved_field, (string) $field->id ); ?>><?php echo esc_html( FrmAppHelper::truncate( $field->name, 40 ) ); ?></option>
			<?php } ?>
		</select>
	</div>
	<div class="frm3 frm_form_field frm-pb-0">
		<input type="text" name="<?php echo esc_attr( $input_name . '[value]' ); ?>" value="<?php echo esc_attr( $row['value'] ?? '' ); ?>" aria-label="<?php esc_attr_e( 'Value', 'formidable-pro' ); ?>" />
	</div>
	<div class="frm1 frm_form_field frm-h-stack-sm frm-pb-0 frm-m-0">
		<a href="javascript:void(0)" class="frm_remove_tag" data-removeid="<?php echo esc_attr( $row_id ); ?>" data-showlast="#<?php echo esc_attr( $add_button_id ); ?>" data-hidelast="#<?php echo esc_attr( $rows_id ); ?>" aria-label="<?php esc_attr_e( 'Remove', 'formidable' ); ?>">
			<?php FrmAppHelper::icon_by_class( 'frmfont frm_minus1_icon frm_svg15' ); ?>
		</a>
		<a href="#" class="frm_add_tag frm_pro_add_after_pay_row" data-rows="<?php echo esc_attr( $rows_id ); ?>" aria-label="<?php esc_attr_e( 'Add', 'formidable' ); ?>">
			<?php FrmAppHelper::icon_by_class( 'frmfont frm_plus1_icon frm_svg15' ); ?>
		</a>
	</div>
</div>
