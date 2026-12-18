<?php
/**
 * One row of a Linked Slider Group card's member list.
 *
 * Rendered once per other slider on the form, and once more inside the card's
 * <template> with empty values, which admin/slider.js clones for a slider that
 * is added in the builder after the page loaded.
 *
 * Variables in scope:
 *
 * @var int|string $frmpro_member_id      Field ID of the other slider, or '' in the template.
 * @var string     $frmpro_member_name    Name of the other slider.
 * @var string     $frmpro_member_group   Group the other slider is in now, or ''.
 * @var bool       $frmpro_member_checked Whether it is in this card's group.
 * @var string     $frmpro_member_note    Which other group it is in, or '' when none.
 *
 * @package FrmProSlider
 *
 * @since 7.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

$frmpro_toggle_atts = array(
	'type'                    => 'checkbox',
	'class'                   => 'frmpro-member-toggle',
	'data-frmpro-field-id'    => $frmpro_member_id,
	'data-frmpro-saved-group' => $frmpro_member_group,
);

if ( $frmpro_member_checked ) {
	$frmpro_toggle_atts['checked'] = 'checked';
}

$frmpro_note_atts = array(
	'class' => 'frm-text-xs frm-text-grey-500 frmpro-member-elsewhere' . ( '' === $frmpro_member_note ? ' frm_hidden' : '' ),
);
?>
<label class="frm-h-stack-xs frm-mb-0">
	<input<?php FrmAppHelper::array_to_html_params( $frmpro_toggle_atts, true ); ?> />
	<span class="frmpro-member-name"><?php echo esc_html( $frmpro_member_name ); ?></span>
	<span<?php FrmAppHelper::array_to_html_params( $frmpro_note_atts, true ); ?>><?php echo esc_html( $frmpro_member_note ); ?></span>
</label>
