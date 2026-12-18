<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

$selected_editor = $field['rich_text_editor'] ?? '';
$editor_names    = array(
	'tiptap'    => __( 'Modern', 'formidable' ),
	'wordpress' => __( 'Classic', 'formidable' ),
);
/* translators: %s: The editor name selected in Global Settings. */
$default_editor_label = sprintf( __( 'Default (%s)', 'formidable-pro' ), $editor_names[ FrmProFieldRte::get_default_editor() ] );
?>
<p class="frm_form_field">
	<label class="frm-h-stack-xs" for="rich_text_editor_<?php echo esc_attr( $field['id'] ); ?>">
		<span><?php esc_html_e( 'Editor', 'formidable-pro' ); ?></span>
		<?php
		FrmAppHelper::tooltip_icon(
			__( 'Default uses the Rich Text Editor option in Global Settings. Classic is the WordPress editor.', 'formidable-pro' ),
			array(
				'data-placement' => 'left',
				'class'          => 'frm-flex',
			)
		);
		?>
	</label>
	<select id="rich_text_editor_<?php echo esc_attr( $field['id'] ); ?>" name="field_options[rich_text_editor_<?php echo esc_attr( $field['id'] ); ?>]">
		<option value="" <?php selected( $selected_editor, '' ); ?>><?php echo esc_html( $default_editor_label ); ?></option>
		<?php foreach ( $editor_names as $editor => $editor_name ) { ?>
			<option value="<?php echo esc_attr( $editor ); ?>" <?php selected( $selected_editor, $editor ); ?>><?php echo esc_html( $editor_name ); ?></option>
		<?php } ?>
	</select>
</p>

<?php
$toolbar_options  = array(
	'rte_hide_links'  => __( 'Hide link button', 'formidable-pro' ),
	'rte_hide_source' => __( 'Hide HTML button', 'formidable-pro' ),
	'rte_media'       => __( 'Allow media uploads', 'formidable-pro' ),
);
$toolbar_tooltips = array(
	'rte_media' => __( 'Lets users who can upload files add images from the Media Library. Applies to the Modern editor.', 'formidable-pro' ),
);

foreach ( $toolbar_options as $option => $label ) {
	$input_id = 'frm_' . $option . '_' . $field['id'];
	?>
	<p class="frm_form_field">
		<label class="frm-h-stack-xs" for="<?php echo esc_attr( $input_id ); ?>">
			<input type="checkbox" id="<?php echo esc_attr( $input_id ); ?>" name="field_options[<?php echo esc_attr( $option . '_' . $field['id'] ); ?>]" value="1" <?php checked( $field[ $option ] ?? 0, 1 ); ?> />
			<span><?php echo esc_html( $label ); ?></span>
			<?php
			FrmAppHelper::tooltip_icon(
				$toolbar_tooltips[ $option ] ?? __( 'Applies to the Modern editor.', 'formidable-pro' ),
				array(
					'data-placement' => 'left',
					'class'          => 'frm-flex',
				)
			);
			?>
		</label>
	</p>
	<?php
}
