<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}
?>
<p class="frm_grid_container">
	<label for="frm_date_format" class="frm4 frm_form_field">
		<?php esc_html_e( 'Date Format', 'formidable' ); ?>
		<?php FrmAppHelper::tooltip_icon( __( 'Change the format of the date used in the date field.', 'formidable-pro' ) ); ?>
	</label>
	<?php $formats = array_keys( FrmProAppHelper::display_to_datepicker_format() ); ?>
	<select id="frm_date_format" name="frm_date_format" class="frm8 frm_form_field">
		<?php foreach ( $formats as $f ) { ?>
			<option value="<?php echo esc_attr( $f ); ?>" <?php selected( $frmpro_settings->date_format, $f ); ?>>
				<?php echo esc_html( $f . ' &nbsp; &nbsp; ' . gmdate( $f ) ); ?>
			</option>
		<?php } ?>
	</select>
</p>

<p class="frm_grid_container">
	<label for="frm_datepicker_library" class="frm4 frm_form_field">
		<?php esc_html_e( 'Date Picker Library', 'formidable-pro' ); ?>
	</label>
	<span class="frm8 frm_grid_container">
		<select id="frm_datepicker_library" name="frm_datepicker_library" class="frm_form_field frm-12">
			<?php
				foreach ( $datepicker_libraries as $key => $name ) {
				FrmProHtmlHelper::echo_dropdown_option( $name, $frmpro_settings->datepicker_library === $key, array( 'value' => $key ) );
				}
			?>
		</select>
		<span id="frm_datepicker_jquery_range_support_note" class="frm_note_style frm-12 <?php echo $frmpro_settings->datepicker_library === 'jquery' ? '' : 'frm_hidden'; ?>">
			<?php esc_html_e( 'Switching to jQuery disables date range selection', 'formidable-pro' ); ?>
		</span>
	</span>
</p>

<?php
$rte_classic_forced = FrmProFieldRte::is_classic_editor_forced();
$rte_select_attrs   = array(
	'id'    => 'frm_rich_text_editor',
	'name'  => 'frm_rich_text_editor',
	'class' => 'frm_form_field frm-12',
);

if ( $rte_classic_forced ) {
	// A disabled select is not submitted, so the saved choice is kept for when the customization is removed.
	$rte_select_attrs['disabled']         = 'disabled';
	$rte_select_attrs['aria-describedby'] = 'frm_rich_text_editor_forced_note';
}
?>
<p class="frm_grid_container">
	<label for="frm_rich_text_editor" class="frm4 frm_form_field">
		<?php esc_html_e( 'Rich Text Editor', 'formidable-pro' ); ?>
		<?php FrmAppHelper::tooltip_icon( __( 'The editor used by Rich Text fields set to Default. Choose Classic to switch them all back to the WordPress editor.', 'formidable-pro' ) ); ?>
	</label>
	<span class="frm8 frm_grid_container">
		<select <?php FrmAppHelper::array_to_html_params( $rte_select_attrs, true ); ?>>
			<?php
			foreach ( $rich_text_editors as $key => $name ) {
				FrmProHtmlHelper::echo_dropdown_option( $name, FrmProFieldRte::get_default_editor() === $key, array( 'value' => $key ) );
			}
			?>
		</select>
		<?php if ( $rte_classic_forced ) { ?>
			<span id="frm_rich_text_editor_forced_note" class="frm_note_style frm-12">
				<?php esc_html_e( 'Custom code on this site uses the frm_rte_options filter, so Rich Text fields set to Default use the Classic editor. Use the frm_rte_editor filter to choose the Modern editor.', 'formidable-pro' ); ?>
			</span>
		<?php } ?>
	</span>
</p>
