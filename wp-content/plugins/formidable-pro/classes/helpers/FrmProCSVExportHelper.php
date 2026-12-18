<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Provides selectable columns for the entries CSV export picker.
 *
 * @since 7.2
 */
class FrmProCSVExportHelper {

	/**
	 * Includes field columns and groups for repeated values and comments.
	 *
	 * @since 7.2
	 *
	 * @param object $form The form being exported.
	 *
	 * @return array
	 */
	public static function get_column_options( $form ) {
		$columns = array();
		$fields  = FrmXMLController::get_fields_for_csv_export( $form->id, $form );

		foreach ( $fields as $field ) {
			$columns += self::field_headings( $field );
		}

		$columns += array(
			'comment'            => __( 'Comment', 'formidable' ),
			'comment_user_id'    => __( 'Comment User', 'formidable' ),
			'comment_created_at' => __( 'Comment Date', 'formidable' ),
			'created_at'         => __( 'Timestamp', 'formidable' ),
			'updated_at'         => __( 'Last Updated', 'formidable' ),
			'user_id'            => __( 'Created By', 'formidable' ),
			'updated_by'         => __( 'Updated By', 'formidable' ),
			'is_draft'           => __( 'Entry Status', 'formidable' ),
			'ip'                 => __( 'IP', 'formidable' ),
			'id'                 => __( 'ID', 'formidable' ),
			'item_key'           => __( 'Key', 'formidable' ),
		);

		if ( $form->parent_form_id > 0 ) {
			$columns['parent_id'] = __( 'Parent ID', 'formidable' );
		}

		$columns = apply_filters( 'frm_export_csv_headings', $columns );

		// Add-ons like payments append columns here, so they can be picked too.
		return apply_filters(
			'frm_csv_columns',
			$columns,
			$form->id,
			array(
				'context' => 'default',
				'meta'    => array(),
				'fields'  => $fields,
			)
		);
	}

	/**
	 * Uses the same field headings and filters as the CSV writer.
	 *
	 * @since 7.2
	 *
	 * @param object $field The field being exported.
	 *
	 * @return array
	 */
	private static function field_headings( $field ) {
		$field_type = FrmFieldFactory::get_field_factory( $field );

		if ( $field_type instanceof FrmFieldCombo ) {
			return $field_type->get_export_headings();
		}

		$headings        = array();
		$separate_values = array( 'user_id', 'file', 'data', 'date' );

		if ( ! empty( $field->field_options['separate_value'] ) && ! in_array( $field->type, $separate_values, true ) ) {
			$headings[ $field->id . '_label' ] = strip_tags( $field->name . ' ' . __( '(label)', 'formidable' ) );
			$headings[ $field->id ]            = strip_tags( $field->name . ' ' . __( '(value)', 'formidable' ) );
		} else {
			$headings[ $field->id ] = strip_tags( $field->name );
		}

		return apply_filters(
			'frm_csv_field_columns',
			$headings,
			array(
				'field'   => $field,
				'context' => 'default',
				'meta'    => array(),
			)
		);
	}
}
