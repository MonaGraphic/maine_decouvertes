<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmProXMLController {

	/**
	 * True while the saved CSV columns are being looked up.
	 *
	 * @since 7.2
	 *
	 * @var bool
	 */
	private static $resolving_saved_columns = false;

	/**
	 * Saved CSV columns already looked up in this request, keyed by user and form ID.
	 * Each lookup lists every column and runs the export filters, so it should only happen once.
	 *
	 * @since 7.2
	 *
	 * @var array
	 */
	private static $saved_columns = array();

	public static function route( $continue, $action ) {
		if ( $action === 'import_csv' ) {
			self::import_csv();
			$continue = false;
		}
		return $continue;
	}

	/**
	 * @param array $imported
	 */
	public static function importing_xml( $imported, $xml ) {
		if ( ! isset( $xml->view ) && ! isset( $xml->item ) ) {
			return $imported;
		}

		$append               = array(
			'items' => 0,
		);
		$imported['updated']  = array_merge( $imported['updated'], $append );
		$imported['imported'] = array_merge( $imported['imported'], $append );
		unset( $append );

		// Get entries
		if ( isset( $xml->item ) ) {
			$imported = FrmProXMLHelper::import_xml_entries( $xml->item, $imported );
			unset( $xml->item );
		}

		return $imported;
	}

	/**
	 * @return string
	 */
	public static function csv_instructions_1() {
		if ( FrmAppHelper::is_formidable_branding() ) {
			return esc_html__( 'Upload your Formidable XML or CSV file to import forms, entries, and views into this site. Note: If your imported form/entry/view key and creation date match an item on your site, that item will be updated. You cannot undo this action.', 'formidable-pro' );
		}

		return strval(
			sprintf(
				// Translators: 1: Menu name
				esc_html__( 'Upload your %1$s XML or CSV file to import forms, entries, and views into this site. Note: If your imported form/entry/view key and creation date match an item on your site, that item will be updated. You cannot undo this action.', 'formidable-pro' ),
				FrmAppHelper::get_menu_name()
			)
		);
	}

	/**
	 * @return string
	 */
	public static function csv_instructions_2() {
		if ( FrmAppHelper::is_formidable_branding() ) {
			return esc_html__( 'Choose a Formidable XML or any CSV file', 'formidable-pro' );
		}

		return strval(
			sprintf(
				// Translators: 1: Menu name
				__( 'Choose a %1$s XML or any CSV file', 'formidable-pro' ),
				FrmAppHelper::get_menu_name()
			)
		);
	}

	/**
	 * Print the settings for importing CSV and XML files.
	 *
	 * @since 5.4.4
	 *
	 * @param array|object $forms
	 *
	 * @return void
	 */
	public static function print_import_options( $forms ) {
		self::csv_opts( $forms );
		self::import_file_options();
	}

	/**
	 * Print options for CSV and XML import.
	 *
	 * @param array|object $forms
	 *
	 * @return void
	 */
	public static function csv_opts( $forms ) {
		$csv_del = FrmAppHelper::get_param( 'csv_del', ',', 'get', 'sanitize_text_field' );

		if ( is_object( $forms ) ) {
			// do_action resets an array with a single object in it
			$forms = array( $forms );
		}

		include FrmProAppHelper::plugin_path() . '/classes/views/xml/csv_opts.php';
	}

	/**
	 * Print the checkbox for importing files with the import.
	 *
	 * @since 5.4.4
	 *
	 * @return void
	 */
	private static function import_file_options() {
		$csv_files = self::check_request_for_file_import_flag();
		include FrmProAppHelper::plugin_path() . '/classes/views/xml/import_files.php';
	}

	/**
	 * Check if the csv_files input is selected. This is used for determining if files should be imported or not.
	 * As the downloading of files can be slow, this may need to be turned off for large imports to avoid timing out.
	 *
	 * @since 5.4.4
	 *
	 * @return int 1 or 0.
	 */
	private static function check_request_for_file_import_flag() {
		return FrmAppHelper::get_param( 'csv_files', '', 'get', 'absint' ) ? 1 : 0;
	}

	/**
	 * @param array $types
	 */
	public static function xml_export_types( $types ) {
		$types['posts']  = __( 'Views', 'formidable' );
		$types['styles'] = __( 'Styles', 'formidable' );

		return $types;
	}

	/**
	 * @param array $formats
	 *
	 * @return array
	 */
	public static function export_formats( $formats ) {
		$formats['csv']            = array(
			'name'    => 'CSV',
			'support' => 'items',
			'count'   => 'single',
		);
		$formats['xml']['support'] = 'forms|items|posts|styles';

		return $formats;
	}

	/**
	 * @param array $query The query used to select exported entries.
	 * @param array $atts  The form, search and selected-entry export options.
	 *
	 * @return array
	 */
	public static function csv_filter( $query, $atts ) {
		if ( '1' === FrmAppHelper::get_param( 'select_all', '', 'get', 'sanitize_text_field' ) ) {
			$nonce       = FrmAppHelper::get_param( 'select_all_nonce', '', 'get', 'sanitize_text_field' );
			$query['id'] = array( 0 );

			if ( wp_verify_nonce( $nonce, FrmProEntriesController::SELECT_ALL_NONCE ) ) {
				if ( FrmProEntriesController::matches_every_entry_in_form( (int) $atts['form_id'] ) ) {
					// The query is already limited to the form, so listing every id in it adds nothing.
					unset( $query['id'] );
					return $query;
				}

				$params    = FrmForm::get_admin_params( $atts['form_id'] );
				$entry_ids = FrmProEntriesController::get_matching_entry_ids( $params );

				if ( $entry_ids ) {
					$query['id'] = $entry_ids;
				}
			}

			return $query;
		}

		if ( isset( $atts['search'] ) && '' !== $atts['search'] && ! $atts['item_id'] ) {
			return FrmProEntriesHelper::get_search_str( $query, $atts['search'], $atts['form_id'], $atts['fid'] );
		}

		return $query;
	}

	/**
	 * @param array $row
	 * @param array $atts
	 */
	public static function csv_row( $row, $atts ) {
		$row['user_id']    = FrmFieldsHelper::get_user_display_name( $atts['entry']->user_id, 'user_login' );
		$row['updated_by'] = FrmFieldsHelper::get_user_display_name( $atts['entry']->updated_by, 'user_login' );
		self::add_comments_to_csv( $row, $atts );
		return $row;
	}

	/**
	 * @param array $row
	 * @param array $atts
	 */
	private static function add_comments_to_csv( &$row, $atts ) {
		if ( ! $atts['comment_count'] ) {
			// Don't continue if we already know there are no comments
			return;
		}

		$comments = FrmEntryMeta::getAll(
			array(
				'item_id'  => (int) $atts['entry']->id,
				'field_id' => 0,
			),
			' ORDER BY it.created_at ASC'
		);

		$i = 0;

		if ( $comments ) {
			foreach ( $comments as $comment ) {
				$c = $comment->meta_value;
				FrmAppHelper::unserialize_or_decode( $c );

				if ( ! isset( $c['comment'] ) ) {
					continue;
				}

				$row[ 'comment' . $i ] = $c['comment'];

				$row[ 'comment_user_id' . $i ] = FrmFieldsHelper::get_user_display_name( $c['user_id'], 'user_login' );
				unset( $c );

				$row[ 'comment_created_at' . $i ] = FrmAppHelper::get_formatted_time( $comment->created_at, $atts['date_format'], ' ' );
				unset( $comment );
				++$i;
			}
		}

		for ( $i; $i <= $atts['comment_count']; $i++ ) {
			$row[ 'comment' . $i ]            = '';
			$row[ 'comment_user_id' . $i ]    = '';
			$row[ 'comment_created_at' . $i ] = '';
		}
	}

	/**
	 * @param array $atts
	 */
	public static function csv_field_value( $field_value, $atts ) {
		// Post values need to be retrieved differently
		if ( $atts['entry']->post_id && ( $atts['field']->type === 'tag' || ! empty( $atts['field']->field_options['post_field'] ) ) ) {
			$field_value = FrmProEntryMetaHelper::get_post_value(
				$atts['entry']->post_id,
				$atts['field']->field_options['post_field'],
				$atts['field']->field_options['custom_field'],
				array(
					'truncate'    => $atts['field']->field_options['post_field'] === 'post_category',
					'form_id'     => $atts['entry']->form_id,
					'field'       => $atts['field'],
					'type'        => $atts['field']->type,
					'exclude_cat' => $atts['field']->field_options['exclude_cat'] ?? 0,
					'sep'         => $atts['separator'],
				)
			);
		}

		return FrmProFieldsHelper::get_export_val( $field_value, $atts['field'], $atts['entry'] );
	}

	/**
	 * @return bool
	 */
	private static function validate_csv_file_before_upload( $name ) {
		return isset( $_FILES, $_FILES[ $name ] ) &&
			! empty( $_FILES[ $name ]['tmp_name'] ) &&
			! empty( $_FILES[ $name ]['name'] ) &&
			! empty( $_FILES[ $name ]['size'] ) &&
			(int) $_FILES[ $name ]['size'] >= 1 &&
			is_uploaded_file( $_FILES[ $name ]['tmp_name'] );// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	}

	// Map fields from csv
	public static function map_csv_fields() {
		$name = 'frm_import_file';

		if ( ! self::validate_csv_file_before_upload( $name ) ) {
			return;
		}

		if ( empty( $_POST['form_id'] ) ) {
			$errors = array( __( 'All Fields are required', 'formidable-pro' ) );
			FrmXMLController::form( $errors );
			return;
		}

		// upload
		$media_id = ! empty( $_POST[ $name ] ) && is_numeric( $_POST[ $name ] ) ? absint( $_POST[ $name ] ) : FrmProFileField::upload_file( $name );

		if ( $media_id && ! is_wp_error( $media_id ) ) {
			$filename = get_attached_file( $media_id );
		}

		if ( empty( $filename ) ) {
			$errors = array( __( 'That CSV was not uploaded. Are CSV files allowed on your site?', 'formidable-pro' ) );
			FrmXMLController::form( $errors );
			return;
		}

		$headers   = '';
		$example   = '';
		$csv_del   = FrmAppHelper::get_param( 'csv_del', ',', 'get', 'sanitize_text_field' );
		$csv_files = FrmAppHelper::get_param( 'csv_files', ',', 'get', 'absint' );
		$form_id   = FrmAppHelper::get_param( 'form_id', '', 'get', 'absint' );

		if ( 0200 === FrmProFileField::get_chmod( array( 'file' => $filename ) ) ) {
			FrmProFileField::chmod( $filename, 0600 );
		}

		setlocale( LC_ALL, get_locale() );
		$f = fopen( $filename, 'r' );

		if ( $f === false ) {
			$errors = array( __( 'CSV cannot be opened.', 'formidable-pro' ) );
			FrmXMLController::form( $errors );
			return;
		}

		$row       = 0;
		$enclosure = '"';
		$escape    = '\\';

		while ( ( $data = fgetcsv( $f, 100000, $csv_del, $enclosure, $escape ) ) !== false ) {
			++$row;

			if ( $row === 1 ) {
				$headers = $data;
			} elseif ( $row === 2 ) {
				$example = $data;
			} else {
				continue;
			}
		}

		fclose( $f );

		$fields = FrmField::get_all_for_form( $form_id, '', 'include', 'include' );

		/**
		 * Allows modifying fields for CSV import mapping.
		 *
		 * @since 5.4
		 *
		 * @param object[] $fields Array of field objects.
		 * @param array    $args   Contains `form_id`, `context` and `meta`.
		 */
		$fields = apply_filters( 'frm_pro_fields_for_csv_mapping', $fields, compact( 'form_id' ) );

		include FrmProAppHelper::plugin_path() . '/classes/views/xml/map_csv_fields.php';
	}

	public static function import_csv() {
		// Import csv to entries
		$import_count = 250;
		$media_id     = FrmAppHelper::get_param( 'frm_import_file', '', 'get', 'absint' );
		$row          = FrmAppHelper::get_param( 'row', 0, 'get', 'absint' );
		$csv_del      = FrmAppHelper::get_param( 'csv_del', ',', 'get', 'sanitize_text_field' );
		$csv_files    = FrmAppHelper::get_param( 'csv_files', ',', 'get', 'absint' );
		$form_id      = FrmAppHelper::get_param( 'form_id', 0, 'get', 'absint' );

		$opts = get_option( 'frm_import_options' );

		$left = $opts && isset( $opts[ $media_id ] ) ? ( (int) $row - (int) $opts[ $media_id ]['imported'] - 1 ) : $row - 1;

		if ( $row < 300 && ( ! isset( $opts[ $media_id ] ) || $opts[ $media_id ]['imported'] < 300 ) ) {
			// If the total number of rows is less than 250
			$import_count = ceil( $left / 2 );
		}

		if ( $import_count > $left ) {
			$import_count = $left;
		}

		$mapping   = FrmAppHelper::get_param( 'data_array', '', 'get', 'sanitize_text_field' );
		$url_vars  = '&csv_del=' . urlencode( $csv_del ) . "&form_id={$form_id}&frm_import_file={$media_id}&row={$row}&max={$import_count}";
		$url_vars .= '&csv_files=' . $csv_files;

		foreach ( $mapping as $mkey => $map ) {
			$url_vars .= "&data_array[$mkey]=$map";
		}

		include FrmProAppHelper::plugin_path() . '/classes/views/xml/import_csv.php';
	}

	public static function import_csv_entries() {
		check_ajax_referer( 'frm_ajax', 'nonce' );
		FrmAppHelper::permission_check( 'frm_create_entries' );

		$opts = get_option( 'frm_import_options' );

		if ( ! $opts ) {
			$opts = array();
		}

		$vars         = $_POST;
		$file_id      = $vars['frm_import_file'];
		$current_path = get_attached_file( $file_id );
		$start_row    = isset( $opts[ $file_id ] ) ? $opts[ $file_id ]['imported'] : 1;
		$imported     = FrmProXMLHelper::import_csv( $current_path, $vars['form_id'], $vars['data_array'], 0, $start_row + 1, $vars['csv_del'], $vars['max'] );

		$opts[ $file_id ] = array(
			'row'      => $vars['row'],
			'imported' => $imported,
		);
		$remaining        = (int) $vars['row'] - (int) $imported;
		echo esc_html( $remaining );

		// Check if the import is complete
		if ( ! $remaining ) {
			unset( $opts[ $file_id ] );

			// Since we are finished with this csv, delete it
			wp_delete_attachment( $file_id, true );
		}

		update_option( 'frm_import_options', $opts, false );

		wp_die();
	}

	/**
	 * @since 5.0.06
	 *
	 * @param array $headings
	 *
	 * @return array
	 */
	public static function export_csv_headings( $headings ) {
		if ( ! self::exporting_specific_columns_only() ) {
			return $headings;
		}
		return self::sort_csv_headings( $headings );
	}

	/**
	 * @since 5.0.06
	 *
	 * @param array $headings
	 *
	 * @return array
	 */
	private static function sort_csv_headings( $headings ) {
		$sorted_headings = array();

		foreach ( self::get_custom_columns() as $column ) {
			if ( array_key_exists( $column, $headings ) ) {
				$sorted_headings[ $column ] = $headings[ $column ];
			} elseif ( in_array( $column, array( 'comment', 'comment_user_id', 'comment_created_at' ), true ) ) {
				$sorted_headings += self::pull_series_of_headings( $headings, $column );
			} else {
				$sorted_headings += self::pull_series_of_headings( $headings, $column, '[', ']' );
			}
		}

		return $sorted_headings;
	}

	/**
	 * @since 5.0.06
	 *
	 * @param array  $headings
	 * @param string $column
	 * @param string $index_prefix
	 * @param string $index_suffix
	 */
	private static function pull_series_of_headings( $headings, $column, $index_prefix = '', $index_suffix = '' ) {
		$index           = 0;
		$sorted_headings = array();

		while ( 1 ) {
			$key = $column . $index_prefix . $index . $index_suffix;

			if ( ! array_key_exists( $key, $headings ) ) {
				break;
			}

			$sorted_headings[ $key ] = $headings[ $key ];
			++$index;
		}

		return $sorted_headings;
	}

	/**
	 * @since 5.0.06
	 *
	 * @param array $csv_fields
	 *
	 * @return array
	 */
	public static function fields_for_csv_export( $csv_fields ) {
		if ( ! self::exporting_specific_columns_only() ) {
			return $csv_fields;
		}
		$ids = self::get_custom_field_ids();
		return array_filter(
			$csv_fields,
			function ( $field ) use ( $ids ) {
				return in_array( $field->id, $ids, true );
			}
		);
	}

	/**
	 * @since 5.0.06
	 *
	 * @return bool
	 */
	private static function exporting_specific_columns_only() {
		return isset( $_GET['columns'] ) || self::get_saved_columns();
	}

	/**
	 * @since 5.0.06
	 *
	 * @return array
	 */
	private static function get_custom_field_ids() {
		$field_ids = array();

		foreach ( self::get_custom_columns() as $key ) {
			// Combo sub-fields and repeater columns retain the root field ID.
			if ( preg_match( '/^(\d+)(?:_|\[|$)/', $key, $matches ) ) {
				$field_ids[] = $matches[1];
			}
		}

		return $field_ids;
	}

	/**
	 * @since 5.0.06
	 *
	 * @return array
	 */
	private static function get_custom_columns() {
		if ( ! isset( $_GET['columns'] ) ) {
			return self::get_saved_columns();
		}
		return explode( ',', FrmAppHelper::get_param( 'columns', '', 'get', 'sanitize_text_field' ) );
	}

	/**
	 * Gets the current user's saved column selection when the export asks for it.
	 * Long selections are saved before the download instead of being sent in the URL.
	 *
	 * @since 7.2
	 *
	 * @return array
	 */
	private static function get_saved_columns() {
		if ( self::$resolving_saved_columns || ! FrmAppHelper::get_param( 'saved_columns', '', 'get', 'absint' ) ) {
			return array();
		}

		$form_id   = FrmAppHelper::get_param( 'form', 0, 'get', 'absint' );
		$cache_key = get_current_user_id() . '_' . $form_id;

		if ( isset( self::$saved_columns[ $cache_key ] ) ) {
			return self::$saved_columns[ $cache_key ];
		}

		$form = FrmForm::getOne( $form_id );

		if ( ! $form ) {
			return array();
		}

		// Listing the columns runs the export filters again, so they must see every column.
		self::$resolving_saved_columns = true;

		try {
			self::$saved_columns[ $cache_key ] = FrmProCSVExportController::get_saved_columns( $form );
		} finally {
			self::$resolving_saved_columns = false;
		}

		return self::$saved_columns[ $cache_key ];
	}
}
