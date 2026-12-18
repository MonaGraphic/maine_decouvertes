<?php
/**
 * After Payment settings for the Lite payment action (Stripe, Square and PayPal).
 *
 * Uses the same 'change_field' setting and markup as the Stripe add-on payment action.
 *
 * @since 7.1
 *
 * @var array<int|string, array> $change_fields The saved After Payment rows.
 * @var array                    $form_fields   The fields that can be updated.
 * @var array<string, string>    $statuses      The payment statuses that can update a field.
 * @var string                   $field_name    The input name for the change_field setting.
 * @var string                   $id_prefix     The prefix for the HTML ids in this action.
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

$add_button_id = $id_prefix . '_add';
$rows_id       = $id_prefix . '_rows';
$add_attrs     = array(
	'id'    => $add_button_id,
	'class' => 'frm-mb-sm',
);
$rows_attrs    = array(
	'id'    => $rows_id,
	'class' => 'frm_pro_after_pay_rows frm_add_remove frm_name_value frm-mb-sm',
);

if ( $change_fields ) {
	$add_attrs['class'] .= ' frm_hidden';
} else {
	$rows_attrs['class'] .= ' frm_hidden';
}
?>
<h3 class="frm-h-stack-xs frm-mt-xs frm-mb-md">
	<span><?php esc_html_e( 'After Payment', 'formidable-pro' ); ?></span>
	<?php FrmAppHelper::tooltip_icon( __( 'Change a field value when the status of a payment changes.', 'formidable-pro' ), array( 'class' => 'frm-flex' ) ); ?>
</h3>

<div <?php FrmAppHelper::array_to_html_params( $add_attrs, true ); ?>>
	<a href="#" class="frm_pro_add_after_pay_row button frm-button-secondary frm-with-plus" data-rows="<?php echo esc_attr( $rows_id ); ?>">
		<?php FrmAppHelper::icon_by_class( 'frmfont frm_plus_icon frm_svg15' ); ?>
		<span><?php echo esc_html_x( 'Add', 'form action', 'formidable' ); ?></span>
	</a>
</div>

<div <?php FrmAppHelper::array_to_html_params( $rows_attrs, true ); ?>>
	<p class="frm_grid_container frm-m-0">
		<label class="frm4 frm_form_field frm-mb-0">
			<?php esc_html_e( 'Payment Status', 'formidable-pro' ); ?>
		</label>
		<label class="frm4 frm_form_field frm-mb-0">
			<?php esc_html_e( 'Field', 'formidable-pro' ); ?>
		</label>
		<label class="frm3 frm_form_field frm-mb-0">
			<?php esc_html_e( 'Value', 'formidable-pro' ); ?>
		</label>
	</p>
	<div class="frm_pro_after_pay_body">
		<?php
		foreach ( $change_fields as $row_num => $row ) {
			include __DIR__ . '/_after_payment_row.php';
		}
		?>
	</div>
	<template class="frm_pro_after_pay_template">
		<?php
		$row_num = '__ROW__';
		$row     = array();
		include __DIR__ . '/_after_payment_row.php';
		?>
	</template>
</div>
