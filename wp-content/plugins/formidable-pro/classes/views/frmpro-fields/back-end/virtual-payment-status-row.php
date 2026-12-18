<?php
/**
 * A single Payment Status row in the Virtual field settings.
 *
 * @since 7.1
 *
 * @var int|string            $row_num       The row index, or __ROW__ in the template for new rows.
 * @var array                 $row           The saved status and value for this row.
 * @var array<string, string> $statuses      The payment statuses that can update a field.
 * @var string                $input_name    The input name for this field's payment status settings.
 * @var string                $id_prefix     The prefix for the HTML ids in this field.
 * @var string                $add_button_id The id of the Add button shown when there are no rows.
 * @var string                $rows_id       The id of the rows container.
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

$row_id      = $id_prefix . '_row_' . $row_num;
$saved_state = $row['status'] ?? '';
?>
<div id="<?php echo esc_attr( $row_id ); ?>" class="frm_pro_after_pay_row frm_grid_container" data-row="<?php echo esc_attr( $row_num ); ?>">
	<div class="frm5 frm_form_field frm-pb-0">
		<select name="<?php echo esc_attr( $input_name . '[status][' . $row_num . ']' ); ?>" aria-label="<?php esc_attr_e( 'Payment Status', 'formidable-pro' ); ?>">
			<?php foreach ( $statuses as $status_key => $status_label ) { ?>
				<option value="<?php echo esc_attr( $status_key ); ?>" <?php selected( $saved_state, $status_key ); ?>><?php echo esc_html( $status_label ); ?></option>
			<?php } ?>
		</select>
	</div>
	<div class="frm5 frm_form_field frm-pb-0">
		<input type="text" name="<?php echo esc_attr( $input_name . '[value][' . $row_num . ']' ); ?>" value="<?php echo esc_attr( $row['value'] ?? '' ); ?>" aria-label="<?php esc_attr_e( 'Value', 'formidable-pro' ); ?>" />
	</div>
	<div class="frm2 frm_form_field frm-h-stack-sm frm-pb-0 frm-m-0">
		<a href="javascript:void(0)" class="frm_remove_tag" data-removeid="<?php echo esc_attr( $row_id ); ?>" data-showlast="#<?php echo esc_attr( $add_button_id ); ?>" data-hidelast="#<?php echo esc_attr( $rows_id ); ?>" aria-label="<?php esc_attr_e( 'Remove', 'formidable' ); ?>">
			<?php FrmAppHelper::icon_by_class( 'frmfont frm_minus1_icon frm_svg15' ); ?>
		</a>
		<a href="#" class="frm_add_tag frm_pro_add_after_pay_row" data-rows="<?php echo esc_attr( $rows_id ); ?>" aria-label="<?php esc_attr_e( 'Add', 'formidable' ); ?>">
			<?php FrmAppHelper::icon_by_class( 'frmfont frm_plus1_icon frm_svg15' ); ?>
		</a>
	</div>
</div>
