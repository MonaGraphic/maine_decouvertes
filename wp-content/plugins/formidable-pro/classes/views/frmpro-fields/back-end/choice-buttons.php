<?php
/**
 * Radio image options
 *
 * @package FormidablePro
 *
 * @var array $field Field array.
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

$display_format        = FrmField::get_option( $field, 'image_options' );
$text_align            = FrmField::get_option( $field, 'text_align' );
$image_size            = FrmField::get_option( $field, 'image_size' );
$use_images_in_buttons = FrmField::get_option( $field, 'use_images_in_buttons' );
$hide_option_text      = FrmField::get_option( $field, 'hide_image_text' );
$image_align           = FrmField::get_option( $field, 'image_align' );

FrmFieldsHelper::show_radio_display_format( $field );
?>
<div class="frm_grid_container frm_priority_field_choices frm-pro-choice-buttons frm-mt-2xs" data-fid="<?php echo intval( $field['id'] ); ?>">
	<?php
	$classes = 'frm_form_field';

	if ( 'buttons' !== $display_format || 'center' === $text_align || ! $use_images_in_buttons ) {
		$classes .= ' frm_hidden';
	}
	?>
	<p id="frm_image_align_<?php echo intval( $field['id'] ); ?>_container" class="frm6 frm6_followed <?php echo esc_attr( $classes ); ?>">
		<label for="frm_image_align_<?php echo intval( $field['id'] ); ?>">
			<?php esc_html_e( 'Image alignment', 'formidable-pro' ); ?>
		</label>

		<select
			name="field_options[image_align_<?php echo intval( $field['id'] ); ?>]"
			id="frm_image_align_<?php echo intval( $field['id'] ); ?>"
			class="js-frm-pro-image-align"
			data-fid="<?php echo intval( $field['id'] ); ?>"
			data-type="image"
		>
			<option value="left" <?php selected( $image_align, 'left' ); ?>><?php esc_html_e( 'Left', 'formidable' ); ?></option>
			<option value="right" <?php selected( $image_align, 'right' ); ?>><?php esc_html_e( 'Right', 'formidable' ); ?></option>
		</select>
	</p>

	<?php
	$classes = 'frm_form_field';

	if ( 'buttons' !== $display_format ) {
		$classes .= ' frm_hidden';
	}
	?>
	<p id="frm_text_align_<?php echo intval( $field['id'] ); ?>_container" class="<?php echo esc_attr( $classes ); ?>">
		<label for="frm_text_align_<?php echo intval( $field['id'] ); ?>">
			<?php esc_html_e( 'Text alignment', 'formidable-pro' ); ?>
		</label>
		<select
			name="field_options[text_align_<?php echo intval( $field['id'] ); ?>]"
			id="frm_text_align_<?php echo intval( $field['id'] ); ?>"
			class="js-frm-pro-text-align"
			data-fid="<?php echo intval( $field['id'] ); ?>"
		>
			<option value="left" <?php selected( $text_align, 'left' ); ?>><?php esc_html_e( 'Left', 'formidable' ); ?></option>
			<option value="center" <?php selected( $text_align, 'center' ); ?>><?php esc_html_e( 'Center', 'formidable' ); ?></option>
			<option value="right" <?php selected( $text_align, 'right' ); ?>><?php esc_html_e( 'Right', 'formidable' ); ?></option>
		</select>
	</p>
	<p id="frm_use_images_in_buttons_<?php echo intval( $field['id'] ); ?>_container" class="frm-mb-0 <?php echo esc_attr( $classes ); ?>">
		<label for="frm_use_images_in_buttons_<?php echo intval( $field['id'] ); ?>">
			<input
				type="checkbox"
				name="field_options[use_images_in_buttons_<?php echo intval( $field['id'] ); ?>]"
				id="frm_use_images_in_buttons_<?php echo intval( $field['id'] ); ?>"
				value="1"
				class="js-frm-pro-button-images"
				data-fid="<?php echo intval( $field['id'] ); ?>"
				<?php checked( $use_images_in_buttons, 1 ); ?>
			/>
			<?php esc_html_e( 'Use images in buttons', 'formidable-pro' ); ?>
		</label>
	</p>

	<?php
	$classes = 'frm_form_field frm_image_size_container frm_image_size_' . intval( $field['id'] );
	$columns = array(
		'small'  => __( 'Small', 'formidable' ),
		'medium' => __( 'Medium', 'formidable' ),
		'large'  => __( 'Large', 'formidable-pro' ),
		'xlarge' => __( 'Extra Large', 'formidable-pro' ),
	);

	if ( 1 !== intval( $display_format ) ) {
		$classes .= ' frm_hidden';
	}
	?>
	<p id="frm_image_size_<?php echo intval( $field['id'] ); ?>_container" class="<?php echo esc_attr( $classes ); ?>">
		<label for="field_options_image_size_<?php echo intval( $field['id'] ); ?>">
			<?php esc_html_e( 'Image Size', 'formidable-pro' ); ?>
		</label>
		<select name="field_options[image_size_<?php echo intval( $field['id'] ); ?>]" id="field_options_image_size_<?php echo intval( $field['id'] ); ?>" class="frm_field_options_image_size">
			<?php foreach ( $columns as $col => $col_label ) { ?>
				<option value="<?php echo esc_attr( $col ); ?>" <?php selected( $image_size, $col ); ?>>
					<?php echo esc_html( $col_label ); ?>
				</option>
			<?php } ?>
		</select>
	</p>

	<?php
	$classes = 'frm_form_field';

	if ( 1 !== intval( $display_format ) ) {
		$classes .= ' frm_hidden';
	}
	?>
	<p id="frm_hide_option_text_<?php echo intval( $field['id'] ); ?>_container" class="frm-mb-0 <?php echo esc_attr( $classes ); ?>">
		<label for="hide_image_text_<?php echo intval( $field['id'] ); ?>">
			<input
				type="checkbox"
				name="field_options[hide_image_text_<?php echo intval( $field['id'] ); ?>]"
				id="hide_image_text_<?php echo intval( $field['id'] ); ?>"
				value="1" class="frm_hide_image_text"
				<?php checked( $hide_option_text, 1 ); ?>
			/>
			<?php esc_html_e( 'Hide option text', 'formidable-pro' ); ?>
		</label>
	</p>
</div>

<?php include FrmProAppHelper::plugin_path() . '/classes/views/frmpro-fields/back-end/separate-values.php'; ?>
