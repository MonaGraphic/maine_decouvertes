<?php
/**
 * Date field typing setting.
 *
 * @since 7.1
 *
 * @var array $field The date field settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

if ( FrmProAppHelper::use_jquery_datepicker() ) {
	return;
}

$is_range     = ! empty( $field['range_field'] ) || ! empty( $field['is_range_end_field'] );
$typing_attrs = array(
	'type'  => 'checkbox',
	'name'  => 'field_options[allow_typing_' . $field['id'] . ']',
	'id'    => 'frm_allow_typing_' . $field['id'],
	'value' => '1',
);

if ( $is_range ) {
	$typing_attrs['disabled'] = 'disabled';
} elseif ( ! isset( $field['allow_typing'] ) || $field['allow_typing'] ) {
	$typing_attrs['checked'] = 'checked';
}
?>
<p class="frm_form_field">
	<input type="hidden" name="field_options[allow_typing_submitted_<?php echo absint( $field['id'] ); ?>]" value="1" />
	<label for="frm_allow_typing_<?php echo absint( $field['id'] ); ?>">
		<input<?php FrmAppHelper::array_to_html_params( $typing_attrs, true ); ?> />
		<?php esc_html_e( 'Allow typing', 'formidable-pro' ); ?>
		<?php FrmAppHelper::tooltip_icon( __( 'Allow dates to be entered manually. Unavailable when date ranges are enabled.', 'formidable-pro' ) ); ?>
	</label>
</p>
