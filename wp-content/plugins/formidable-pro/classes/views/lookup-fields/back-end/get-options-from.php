<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}
?>
<p class="frm6 frm_form_field">
	<?php if ( isset( $opt_label ) ) { ?>
		<label>
			<?php echo esc_html( $opt_label ); ?>
		</label>
	<?php } ?>

	<?php
	if ( class_exists( 'FrmBuilderSelectHelper' ) ) {
		$form_options = array( '' => __( 'Select Form', 'formidable' ) );

		foreach ( $lookup_args['form_list'] as $form_opts ) {
			$form_options[ $form_opts->id ] = FrmProFormsHelper::get_form_name( $form_opts, 30 );
		}
		FrmBuilderSelectHelper::render(
			array(
				'class'          => 'frm_get_values_form',
				'id'             => 'get_values_form_' . $field['id'],
				'name'           => 'field_options[get_values_form_' . $field['id'] . ']',
				'data-fieldtype' => $field['type'],
			),
			$form_options,
			$field['get_values_form'] ?? ''
		);
	} else {
		?>
	<select class="frm_get_values_form" id="get_values_form_<?php echo absint( $field['id'] ); ?>" name="field_options[get_values_form_<?php echo esc_attr( $field['id'] ); ?>]" data-fieldtype="<?php echo esc_attr( $field['type'] ); ?>">
		<option value=""><?php esc_html_e( 'Select Form', 'formidable' ); ?></option>
		<?php
		foreach ( $lookup_args['form_list'] as $form_opts ) {
			FrmProHtmlHelper::echo_dropdown_option(
				FrmProFormsHelper::get_form_name( $form_opts, 30 ),
				(string) $form_opts->id === (string) ( $field['get_values_form'] ?? '' ),
				array(
					'value' => $form_opts->id,
				)
			);
		}
		?>
	</select>
		<?php
	}
	?>
</p>

<p class="frm6 frm_form_field">
	<label for="get_values_field_<?php echo absint( $field['id'] ); ?>" class="frm_invisible">
		<?php esc_html_e( 'Select a Field', 'formidable' ); ?>
	</label>
	<select id="get_values_field_<?php echo absint( $field['id'] ); ?>" name="field_options[get_values_field_<?php echo esc_attr( $field['id'] ); ?>]" data-changeme="setup-message-<?php echo esc_attr( $field['id'] ); ?>">
		<?php
		FrmProLookupFieldsController::show_options_for_get_values_field( $lookup_args['form_fields'], $field );
		?>
	</select>
</p>
