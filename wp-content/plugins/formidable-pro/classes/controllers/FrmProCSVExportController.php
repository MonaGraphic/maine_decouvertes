<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Manages the entries CSV column picker and each user's saved preferences.
 *
 * @since 7.2
 */
class FrmProCSVExportController {

	/**
	 * Loads styles only on the entries page.
	 *
	 * @since 7.2
	 *
	 * @return void
	 */
	public static function enqueue_assets() {
		if ( 'formidable-entries' !== FrmAppHelper::get_param( 'page' ) ) {
			return;
		}
		wp_enqueue_style( 'frm-csv-export', FrmProAppHelper::plugin_url() . '/css/admin/csv-export.css', array(), FrmProDb::$plug_version );
		wp_enqueue_script(
			'formidable_pro_csv_export',
			FrmProAppHelper::plugin_url() . '/js/admin/csv-export.js',
			array( 'formidable_admin', 'wp-dom-ready', 'wp-i18n' ),
			FrmProDb::$plug_version,
			true
		);
		wp_set_script_translations( 'formidable_pro_csv_export', 'formidable-pro', FrmProAppHelper::plugin_path() . '/languages' );
	}

	/**
	 * Renders the picker after the entries table form has closed.
	 *
	 * @since 7.2
	 *
	 * @return void
	 */
	public static function render_dialog() {
		if ( 'formidable-entries' !== FrmAppHelper::get_param( 'page' ) || ! current_user_can( 'frm_view_entries' ) ) {
			return;
		}

		$form = FrmForm::getOne( FrmAppHelper::get_param( 'form', 0, 'get', 'absint' ) );

		if ( ! $form ) {
			return;
		}

		require FrmProAppHelper::plugin_path() . '/classes/views/frmpro-entries/csv-export.php';
	}

	/**
	 * Returns the available columns and the current user's selection.
	 *
	 * @since 7.2
	 *
	 * @return void
	 */
	public static function options() {
		$form    = self::get_form();
		$columns = FrmProCSVExportHelper::get_column_options( $form );
		$options = array();

		foreach ( $columns as $value => $label ) {
			$options[] = array(
				'value' => (string) $value,
				'label' => $label,
			);
		}

		$saved = self::get_saved_columns( $form, $columns );
		wp_send_json_success(
			array(
				'columns'  => $options,
				'selected' => $saved ? $saved : array_map( 'strval', array_keys( $columns ) ),
			)
		);
	}

	/**
	 * Gets the current user's saved columns for a form in export order.
	 *
	 * Columns that did not exist when the selection was saved, like a field added later,
	 * are included at the end so a saved selection never hides new data.
	 *
	 * @since 7.2
	 *
	 * @param object     $form      The form being exported.
	 * @param array|null $available Available keys and labels. These are looked up when not provided.
	 *
	 * @return array The column keys to export, or an empty array when nothing usable is saved.
	 */
	public static function get_saved_columns( $form, $available = null ) {
		$saved = get_user_meta( get_current_user_id(), 'frm_csv_columns_' . $form->id, true );

		if ( ! is_array( $saved ) || ! isset( $saved['columns'], $saved['excluded'] ) || ! is_array( $saved['columns'] ) || ! is_array( $saved['excluded'] ) ) {
			return array();
		}

		if ( null === $available ) {
			$available = FrmProCSVExportHelper::get_column_options( $form );
		}

		$columns = self::validate_columns( $saved['columns'], $available );

		if ( ! $columns ) {
			return array();
		}

		$known = array_flip( array_map( 'strval', array_merge( $saved['columns'], $saved['excluded'] ) ) );

		foreach ( array_keys( $available ) as $column ) {
			if ( ! isset( $known[ (string) $column ] ) ) {
				$columns[] = (string) $column;
			}
		}

		return $columns;
	}

	/**
	 * Saves a selection for the current user and form.
	 *
	 * @since 7.2
	 *
	 * @return void
	 */
	public static function save_preferences() {
		$form      = self::get_form();
		$available = FrmProCSVExportHelper::get_column_options( $form );
		$columns   = FrmAppHelper::get_post_param( 'columns', '', 'sanitize_text_field' );

		if ( is_string( $columns ) ) {
			// One comma-separated value, like the export URL, so max_input_vars can't cut a long selection short.
			$columns = explode( ',', $columns );
		}

		$columns = self::validate_columns( $columns, $available );

		if ( ! $columns ) {
			wp_send_json_error( __( 'Select at least one column to export.', 'formidable-pro' ), 400 );
		}

		// Excluded columns are stored too, so columns added to the form later are exported.
		$excluded = array_values( array_diff( array_map( 'strval', array_keys( $available ) ), $columns ) );
		update_user_meta(
			get_current_user_id(),
			'frm_csv_columns_' . $form->id,
			array(
				'columns'  => $columns,
				'excluded' => $excluded,
			)
		);
		wp_send_json_success();
	}

	/**
	 * Checks the request before accessing column preferences.
	 *
	 * @since 7.2
	 *
	 * @return object
	 */
	private static function get_form() {
		FrmAppHelper::permission_check( 'frm_view_entries' );
		check_ajax_referer( 'frm_ajax', 'nonce' );
		$form = FrmForm::getOne( FrmAppHelper::get_post_param( 'form', 0, 'absint' ) );

		if ( ! $form ) {
			wp_send_json_error( __( 'Form not found.', 'formidable' ), 404 );
		}

		return $form;
	}

	/**
	 * Keeps valid, unique columns in the user's chosen order.
	 *
	 * @since 7.2
	 *
	 * @param mixed $columns Requested column keys.
	 * @param array $available Available keys and labels.
	 *
	 * @return array
	 */
	private static function validate_columns( $columns, $available ) {
		if ( ! is_array( $columns ) ) {
			return array();
		}

		$valid = array();

		foreach ( $columns as $column ) {
			if ( ! is_scalar( $column ) || ! array_key_exists( (string) $column, $available ) ) {
				continue;
			}

			$valid[ (string) $column ] = (string) $column;
		}

		return array_values( $valid );
	}
}
