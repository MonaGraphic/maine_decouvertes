<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}
?>
<?php if ( $has_file_field ) : ?>
	<p class="frm_form_field">
		<label for="protect_files" class="frm-inline-select">
			<input type="checkbox" name="options[protect_files]" id="protect_files" value="1" <?php checked( $values['protect_files'], 1 ); ?> onchange="document.getElementById('noindex_files').disabled=!this.checked;document.querySelector('label[for=\'noindex_files\']').classList.toggle('frm_noallow',!this.checked);" />
			<?php
			esc_html_e( 'Protect all files uploaded in this form', 'formidable-pro' );

			if ( 'Windows NT' === FrmProAppHelper::get_server_os() ) :
				?>
				<span class="howto">
				<?php
				if ( stripos( FrmAppHelper::get_server_value( 'SERVER_SOFTWARE' ), 'apache' ) !== false ) {
					esc_html_e( '( *Locking files is not supported on Windows servers currently. )', 'formidable-pro' );
				} elseif ( stripos( FrmAppHelper::get_server_value( 'SERVER_SOFTWARE' ), 'nginx' ) !== false ) {
					esc_html_e( '( *Files will still be directly accessible on Windows. )', 'formidable-pro' );
				}
				?>
				</span>
			<?php endif; ?>
		</label>
	</p>

	<p class="frm4 frm_form_field hide_protect_files frm_indent_opt <?php echo esc_attr( $values['protect_files'] ? '' : 'frm_hidden' ); ?>">
		<label for="protect_files_role">
			<?php esc_html_e( 'Role required to access file', 'formidable-pro' ); ?>
		</label>
	</p>
	<p class="frm8 frm_form_field hide_protect_files <?php echo esc_attr( $values['protect_files'] ? '' : 'frm_hidden' ); ?>">
		<select name="options[protect_files_role][]" id="protect_files_role" multiple="multiple" class="frm_multiselect">
			<?php $roles = $values['protect_files_role'] ?? array( '' ); ?>
			<option <?php FrmProAppHelper::selected( $roles, '' ); ?> value=""><?php esc_html_e( 'Everyone', 'formidable' ); ?></option>
			<?php FrmAppHelper::roles_options( $roles ); ?>
		</select>
	</p>

	<p class="frm_form_field">
		<label for="noindex_files" class="<?php echo esc_attr( $values['protect_files'] ? '' : 'frm_noallow' ); ?>">
			<input type="checkbox" name="options[noindex_files]" id="noindex_files" value="1" <?php checked( $values['protect_files'] ? $values['noindex_files'] : 0, 1 ); ?> <?php disabled( $values['protect_files'], 0 ); ?> />
			<?php esc_html_e( 'Prevent search engines from indexing uploads', 'formidable-pro' ); ?>
			<?php FrmAppHelper::tooltip_icon( __( 'This feature requires that file protection is turned on.', 'formidable-pro' ), array( 'data-container' => 'body' ) ); ?>
		</label>
	</p>
	<?php
	$upload_captcha_configured = FrmProUploadCaptcha::is_configured();
	$upload_captcha_enabled    = ! empty( $values['upload_captcha'] );
	?>
	<p class="frm_form_field">
		<label for="upload_captcha">
			<input type="hidden" name="options[upload_captcha]" value="0" />
			<input type="checkbox" name="options[upload_captcha]" id="upload_captcha" value="1" <?php checked( $upload_captcha_enabled ); ?> <?php disabled( $upload_captcha_configured || $upload_captcha_enabled, false ); ?><?php echo $upload_captcha_configured ? '' : ' aria-describedby="frm-upload-captcha-warning"'; ?> />
			<?php esc_html_e( 'Require CAPTCHA for file uploads', 'formidable-pro' ); ?>
			<?php
			/* translators: %d: The number of files one CAPTCHA verification can upload */
			$upload_captcha_tooltip = __( 'Uses the CAPTCHA provider configured in Global Settings. A verification lets the visitor upload up to %d files until it expires, even when this form has no CAPTCHA field. Embedded forms use their own setting.', 'formidable-pro' );
			FrmAppHelper::tooltip_icon( sprintf( $upload_captcha_tooltip, FrmProUploadCaptcha::get_files_per_verification( (int) ( $values['id'] ?? 0 ) ) ), array( 'data-container' => 'body' ) );
			?>
		</label>
	</p>
	<?php if ( ! $upload_captcha_configured ) : ?>
		<div class="frm_warning_style frm_force_visible_warning" id="frm-upload-captcha-warning">
			<span>
				<?php
				if ( 'altcha' === FrmAppHelper::get_settings()->active_captcha ) {
					/* translators: %1$s: Opening anchor tag, %2$s: Closing anchor tag */
					$upload_captcha_warning = __( 'The selected CAPTCHA provider is not supported by your version of Formidable Forms. Update Formidable Forms or choose another provider in %1$sGlobal Spam Settings%2$s.', 'formidable-pro' );
				} else {
					/* translators: %1$s: Opening anchor tag, %2$s: Closing anchor tag */
					$upload_captcha_warning = __( 'To enable Captcha, first set up a Captcha service in %1$sGlobal Spam Settings%2$s.', 'formidable' );
				}

				printf(
					esc_html( $upload_captcha_warning ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=formidable-settings&t=captcha_settings' ) ) . '">',
					'</a>'
				);

				if ( $upload_captcha_enabled ) {
					echo ' ';
					esc_html_e( 'Uploads are not verified until then.', 'formidable-pro' );
				}
				?>
			</span>
		</div>
	<?php
	endif;
else :
	?>
	<input type="hidden" value="0" name="options[upload_captcha]" />
	<input type="hidden" value="0" name="options[protect_files]" />
	<input type="hidden" value="0" name="options[noindex_files]" />
<?php endif; ?>
