<?php
/**
 * Payment Status settings for a Virtual field in the form builder.
 *
 * The rows are not saved with the field. They are synced with the After Payment
 * rows in the form's payment actions, which update the field when a payment changes.
 *
 * @since 7.1
 *
 * @var array                 $field           The virtual field.
 * @var array                 $payment_actions The form's payment actions, keyed by action id.
 * @var string                $selected_action The selected payment action id, or 'all'.
 * @var array                 $rows            The status and value rows for this field.
 * @var array<string, string> $statuses        The payment statuses that can update a field.
 * @var string                $settings_url    The link to the form actions settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

$field_id      = absint( $field['id'] );
$input_name    = 'frm_pro_payment_status[' . $field_id . ']';
$id_prefix     = 'frm_pro_pay_status_' . $field_id;
$add_button_id = $id_prefix . '_add';
$rows_id       = $id_prefix . '_rows';
$add_attrs     = array(
	'id'    => $add_button_id,
	'class' => 'frm-mt-xs',
);
$rows_attrs    = array(
	'id'    => $rows_id,
	'class' => 'frm_pro_after_pay_rows frm_add_remove',
);

if ( $rows ) {
	$add_attrs['class'] .= ' frm_hidden';
} else {
	$rows_attrs['class'] .= ' frm_hidden';
}
?>
<h3 class="frm-collapsed" aria-expanded="false" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Collapsible Payment Status Settings', 'formidable-pro' ); ?>" aria-controls="collapsible-section">
	<?php esc_html_e( 'Payment Status', 'formidable-pro' ); ?>
	<?php FrmAppHelper::icon_by_class( 'frmfont frm_arrowdown8_icon', array( 'aria-hidden' => 'true' ) ); ?>
</h3>

<div class="frm_grid_container frm-collapse-me" role="group">
	<?php if ( $payment_actions ) { ?>
		<input type="hidden" name="<?php echo esc_attr( $input_name . '[present]' ); ?>" value="1" />
		<p class="howto frm-m-0">
			<?php esc_html_e( 'Change this field when the status of a payment changes. These rows also show in the After Payment settings of the payment action.', 'formidable-pro' ); ?>
		</p>

		<?php if ( count( $payment_actions ) > 1 ) { ?>
			<p>
				<label for="<?php echo esc_attr( $id_prefix . '_action' ); ?>"><?php esc_html_e( 'Payment Action', 'formidable-pro' ); ?></label>
				<select id="<?php echo esc_attr( $id_prefix . '_action' ); ?>" name="<?php echo esc_attr( $input_name . '[action]' ); ?>">
					<option value="all" <?php selected( $selected_action, 'all' ); ?>><?php esc_html_e( 'All payment actions', 'formidable-pro' ); ?></option>
					<?php foreach ( $payment_actions as $action_id => $action_title ) { ?>
						<option value="<?php echo esc_attr( $action_id ); ?>" <?php selected( $selected_action, (string) $action_id ); ?>><?php echo esc_html( $action_title ); ?></option>
					<?php } ?>
				</select>
			</p>
		<?php } else { ?>
			<input type="hidden" name="<?php echo esc_attr( $input_name . '[action]' ); ?>" value="all" />
		<?php } ?>

		<div <?php FrmAppHelper::array_to_html_params( $add_attrs, true ); ?>>
			<a href="#" class="frm_pro_add_after_pay_row button frm-button-secondary frm-with-plus" data-rows="<?php echo esc_attr( $rows_id ); ?>">
				<?php FrmAppHelper::icon_by_class( 'frmfont frm_plus_icon frm_svg15' ); ?>
				<span><?php echo esc_html_x( 'Add', 'form action', 'formidable' ); ?></span>
			</a>
		</div>

		<div <?php FrmAppHelper::array_to_html_params( $rows_attrs, true ); ?>>
			<p class="frm_grid_container frm-m-0">
				<label class="frm5 frm_form_field frm-mb-0"><?php esc_html_e( 'Payment Status', 'formidable-pro' ); ?></label>
				<label class="frm5 frm_form_field frm-mb-0"><?php esc_html_e( 'Value', 'formidable-pro' ); ?></label>
			</p>
			<div class="frm_pro_after_pay_body">
				<?php
				foreach ( $rows as $row_num => $row ) {
					include __DIR__ . '/virtual-payment-status-row.php';
				}
				?>
			</div>
			<template class="frm_pro_after_pay_template">
				<?php
				$row_num = '__ROW__';
				$row     = array();
				include __DIR__ . '/virtual-payment-status-row.php';
				?>
			</template>
		</div>
	<?php } else { ?>
		<p class="howto">
			<?php esc_html_e( 'Add a Collect a Payment action to this form to change this field when the status of a payment changes.', 'formidable-pro' ); ?>
			<a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Form actions', 'formidable-pro' ); ?></a>
		</p>
	<?php }//end if ?>
</div>
