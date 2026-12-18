<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

if ( ! $form || ! current_user_can( 'frm_view_entries' ) ) {
	return;
}
?>
<dialog id="frm-csv-export" class="frm-modal frm_common_modal frm-dialog" aria-labelledby="frm-csv-export-title" aria-describedby="frm-csv-export-description">
	<div class="metabox-holder">
		<div class="postbox">
			<div class="frm_modal_top">
				<div class="frm-modal-title">
					<h2 id="frm-csv-export-title"><?php esc_html_e( 'Download CSV', 'formidable-pro' ); ?></h2>
				</div>
				<div>
					<button type="button" class="dismiss frm_no_style_button" title="<?php esc_attr_e( 'Close', 'formidable' ); ?>" aria-label="<?php esc_attr_e( 'Close', 'formidable' ); ?>">
						<?php FrmAppHelper::icon_by_class( 'frmfont frm_close_icon', array( 'aria-hidden' => 'true' ) ); ?>
					</button>
				</div>
			</div>
			<div class="frm_modal_content">
				<div class="inside">
					<p id="frm-csv-export-description" class="frm-text-grey-500 frm-mt-0 frm-mb-sm"><?php esc_html_e( 'Choose and order the columns. Drag a column to move it.', 'formidable-pro' ); ?></p>
					<?php
					FrmAppHelper::show_search_box(
						array(
							'input_id'    => 'frm-csv-columns',
							'placeholder' => __( 'Search columns', 'formidable-pro' ),
							'tosearch'    => 'frm-csv-column',
							'text'        => __( 'Search columns', 'formidable-pro' ),
							// Keep the entries search term out of the column search.
							'value'       => '',
							'class'       => 'frm-csv-search',
						)
					);
					?>
					<div class="frm-csv-toolbar">
						<div class="frm-csv-toggle-wrap">
							<label class="frm-csv-toggle-all">
								<input type="checkbox" class="js-frm-csv-all" />
								<span><?php esc_html_e( 'All columns', 'formidable-pro' ); ?></span>
							</label>
							<span class="frm-csv-count" aria-live="polite" aria-atomic="true"></span>
						</div>
						<button type="button" class="frm-button-tertiary frm-button-sm frm_no_style_button js-frm-csv-reset"><?php esc_html_e( 'Reset', 'formidable' ); ?></button>
					</div>
					<ul class="frm-csv-columns" aria-label="<?php esc_attr_e( 'Columns', 'formidable' ); ?>"></ul>
					<p class="frm-csv-empty" hidden><?php esc_html_e( 'No columns match your search.', 'formidable-pro' ); ?></p>
					<div class="frm-csv-status screen-reader-text" role="status" aria-live="polite"></div>
				</div>
			</div>
			<div class="frm_modal_footer">
				<button type="button" class="button frm-button-secondary dismiss"><?php esc_html_e( 'Cancel', 'formidable' ); ?></button>
				<button type="button" class="button frm-button-primary frm-with-icon js-frm-csv-download">
					<?php FrmAppHelper::icon_by_class( 'frmfont frm_file_download_icon', array( 'aria-hidden' => 'true' ) ); ?>
					<span><?php esc_html_e( 'Download', 'formidable-pro' ); ?></span>
				</button>
			</div>
		</div>
	</div>
</dialog>
