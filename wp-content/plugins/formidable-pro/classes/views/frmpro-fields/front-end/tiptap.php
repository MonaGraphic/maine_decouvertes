<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

FrmProFieldRte::enqueue_tiptap();
$editor_options = apply_filters(
	'frm_rte_options',
	array(
		'textarea_name' => $field_name,
		'textarea_rows' => $field['max'] ? $field['max'] : 7,
		// Entry editing in the admin area kept Add Media on in the WordPress editor.
		'media_buttons' => ! empty( $field['rte_media'] ) || FrmAppHelper::is_admin(),
		'quicktags'     => empty( $field['rte_hide_source'] ),
		'editor_class'  => $field['default_value'] !== '' ? 'frm_has_default' : '',
		'tinymce'       => array( 'init_instance_callback' => 'frmProForm.changeRte' ),
	),
	$field
);

$formatting_policy = FrmProFieldRte::get_tiptap_policy( true );
$allow_link        = empty( $field['rte_hide_links'] ) && in_array( 'href', $formatting_policy['a']['attributes'] ?? array(), true );
$allow_image       = in_array( 'src', $formatting_policy['img']['attributes'] ?? array(), true );
$allow_media       = ! $rte_is_readonly && empty( $editor_options['tinymce']['readonly'] )
	&& ! empty( $editor_options['media_buttons'] ) && current_user_can( 'upload_files' ) && ( $allow_image || $allow_link );

if ( $allow_media ) {
	wp_enqueue_media();

	global $frm_vars;

	// Editing in place returns the form without a footer, where the media templates are normally printed.
	if ( ! empty( $frm_vars['inplace_edit'] ) && ! has_action( 'wp_print_footer_scripts', 'FrmProFieldRte::print_media_templates' ) ) {
		add_action( 'wp_print_footer_scripts', 'FrmProFieldRte::print_media_templates' );
	}
}

$editor_attributes = array(
	'class'                  => 'frm-rich-text',
	'data-frm-tiptap'        => true,
	'data-formatting-policy' => wp_json_encode( $formatting_policy ),
	'data-links'             => $allow_link ? '1' : '0',
	'data-media'             => $allow_media ? '1' : '0',
	'data-source'            => empty( $field['rte_hide_source'] ) && ! empty( $editor_options['quicktags'] ) ? '1' : '0',
	'data-max-limit'         => max( 0, (int) ( $field['max_limit'] ?? 0 ) ),
	'data-max-limit-type'    => $field['max_limit_type'] ?? 'char',
	'data-limit-message'     => FrmProFieldRte::get_limit_message( $field ),
);

if ( ! empty( $field['size'] ) ) {
	$editor_width               = $field['size'] . ( is_numeric( $field['size'] ) ? 'px' : '' );
	$editor_attributes['style'] = safecss_filter_attr( 'width:' . $editor_width );
}

$textarea_attributes = array(
	'id'            => $html_id,
	'name'          => $editor_options['textarea_name'],
	'rows'          => $editor_options['textarea_rows'],
	'class'         => trim( 'frm-rich-text-input ' . ( $editor_options['editor_class'] ?? '' ) ),
	'data-frmval'   => $field['default_value'],
	'placeholder'   => $field['placeholder'] ?? '',
	'aria-label'    => wp_strip_all_tags( $field['name'] ),
	'aria-required' => FrmField::is_required( $field ) ? 'true' : 'false',
);

if ( method_exists( $this, 'set_aria_invalid_error' ) ) {
	// The editor copies this to its editable region so server-side errors are announced.
	$this->set_aria_invalid_error( $textarea_attributes, $args );
}

if ( $rte_is_readonly || ! empty( $editor_options['tinymce']['readonly'] ) ) {
	$textarea_attributes['readonly'] = 'readonly';
}

if ( FrmField::is_required( $field ) && ! isset( $textarea_attributes['readonly'] ) ) {
	$textarea_attributes['data-reqmsg'] = FrmFieldsHelper::get_error_msg( $field, 'blank' );
}
?>
<div <?php FrmAppHelper::array_to_html_params( $editor_attributes, true ); ?>>
	<?php // Field values arrive with encoded double quotes, as the WordPress editor branches expect. ?>
	<textarea <?php FrmAppHelper::array_to_html_params( $textarea_attributes, true ); ?>><?php echo esc_textarea( str_replace( '&quot;', '"', $field['value'] ) ); ?></textarea>
</div>
