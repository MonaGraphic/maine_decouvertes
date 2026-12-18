<?php
/**
 * Linked Slider Groups, derived from the field options, never stored as a
 * record of their own.
 *
 * A group IS the set of single-value sliders on one form sharing the same
 * frmpro_group_id. There is no group table and no option row: each member field
 * carries the group id plus the group's name/total/mode as registered field
 * options (see FrmProSliderFieldOptions), so Formidable's own form save persists
 * everything and a group survives form duplication, export and import.
 *
 * The name/total/mode are therefore DENORMALISED across the members. The
 * builder keeps them in step by mirroring an edit onto every member's inputs
 * before the form is submitted; on read, the group is resolved from its FIRST
 * member in builder order (field_order), so a stale copy left on a later member
 * can never change what the group means.
 *
 * @package FrmProSlider
 *
 * @since 7.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Class FrmProSliderLinkedGroups
 *
 * @since 7.2
 */
class FrmProSliderLinkedGroups {

	/**
	 * Allowed redistribution modes.
	 *
	 * @var array
	 *
	 * @since 7.2
	 */
	const MODES = FrmProSliderFieldOptions::MODES;

	/**
	 * The group id stored on a field, or '' when it is unlinked.
	 *
	 * @since 7.2
	 *
	 * @param array|object $field Formidable field.
	 *
	 * @return string
	 */
	public static function get_field_group_id( $field ) {
		return sanitize_key( (string) FrmProSliderFieldOptions::get( $field, FrmProSliderFieldOptions::GROUP_ID ) );
	}

	/**
	 * Every group on a form, keyed by group id.
	 *
	 * Only single-value sliders can be members: a double-handle range slider
	 * stores a low/high pair, so it has no single number to hold a share of the
	 * total.
	 *
	 * @since 7.2
	 *
	 * @param int $form_id Form ID.
	 *
	 * @return array<string,array>
	 */
	public static function get_groups_on_form( $form_id ) {
		$groups = array();

		foreach ( FrmProSliderFieldHelper::get_slider_fields( $form_id, 0, true ) as $field ) {
			$group_id = self::get_field_group_id( $field );

			if ( '' === $group_id ) {
				continue;
			}

			if ( ! isset( $groups[ $group_id ] ) ) {
				$groups[ $group_id ] = array(
					'id'        => $group_id,
					'name'      => (string) FrmProSliderFieldOptions::get( $field, FrmProSliderFieldOptions::GROUP_NAME ),
					'total'     => FrmProSliderFieldOptions::sanitize_total( FrmProSliderFieldOptions::get( $field, FrmProSliderFieldOptions::GROUP_TOTAL ) ),
					'mode'      => FrmProSliderFieldOptions::sanitize_mode( FrmProSliderFieldOptions::get( $field, FrmProSliderFieldOptions::GROUP_MODE ) ),
					'field_ids' => array(),
				);
			}

			$groups[ $group_id ]['field_ids'][] = absint( FrmProSliderFieldHelper::get_field_prop( $field, 'id', 0 ) );
		}

		return $groups;
	}

	/**
	 * The group a field belongs to, or null when it is unlinked.
	 *
	 * @since 7.2
	 *
	 * @param array|object $field Formidable field.
	 *
	 * @return array|null
	 */
	public static function get_field_group( $field ) {
		$group_id = self::get_field_group_id( $field );

		if ( '' === $group_id ) {
			return null;
		}

		$form_id = absint( FrmProSliderFieldHelper::get_field_prop( $field, 'form_id', 0 ) );
		$groups  = self::get_groups_on_form( $form_id );

		return $groups[ $group_id ] ?? null;
	}

	/**
	 * Build the front-end payload from the given slider fields: groups with two
	 * or more members, reduced to what the redistribution script needs.
	 *
	 * A one-member group is inert rather than invalid, it is what a group looks
	 * like between creating it and adding the second slider, so it is skipped
	 * rather than reported.
	 *
	 * Groups are keyed by FORM AND group id, never by the group id alone. The
	 * caller passes every slider field on the SITE, and a group id is not unique
	 * across forms: Formidable's Duplicate Form copies field_options verbatim, so
	 * a duplicated form's sliders carry the id the original generated (the same
	 * goes for export/import). Keying on the id alone merged those two forms into
	 * one group, which then listed member fields that are not on the same page —
	 * and initGroup() in slider.js bails when a member input is missing,
	 * so BOTH forms silently lost their redistribution. Scoping by form is what
	 * makes duplication safe, and costs nothing: form_id is already on the field.
	 *
	 * The name/total/mode are stored on every member, so the group's settings are
	 * taken from its FIRST member in builder order, which is why the fields are
	 * sorted first. Without that sort the winner came from FrmField::getAll()'s
	 * row order, and that call passes no $order_by, so MySQL was free to return
	 * the members in any order: the front end could apply a different member's
	 * total than the builder showed, with no way to tell which. The builder path
	 * (FrmField::get_all_types_in_form) has always been field_order-ordered, so
	 * sorting here is what makes the two paths agree.
	 *
	 * @since 7.2
	 *
	 * @param array $fields Single-value slider field objects.
	 *
	 * @return array<int,array>
	 */
	public static function get_frontend_payload( $fields ) {
		$groups = array();

		foreach ( self::sort_by_builder_order( $fields ) as $field ) {
			$group_id = self::get_field_group_id( $field );

			if ( '' === $group_id ) {
				continue;
			}

			$form_id = absint( FrmProSliderFieldHelper::get_field_prop( $field, 'form_id', 0 ) );

			// Composite key only, the emitted 'id' stays the plain group id,
			// which is what the field itself stores.
			$key = $form_id . ':' . $group_id;

			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'id'        => $group_id,
					'form_id'   => $form_id,
					'name'      => (string) FrmProSliderFieldOptions::get( $field, FrmProSliderFieldOptions::GROUP_NAME ),
					'total'     => FrmProSliderFieldOptions::sanitize_total( FrmProSliderFieldOptions::get( $field, FrmProSliderFieldOptions::GROUP_TOTAL ) ),
					'mode'      => FrmProSliderFieldOptions::sanitize_mode( FrmProSliderFieldOptions::get( $field, FrmProSliderFieldOptions::GROUP_MODE ) ),
					'field_ids' => array(),
				);
			}

			$groups[ $key ]['field_ids'][] = absint( FrmProSliderFieldHelper::get_field_prop( $field, 'id', 0 ) );
		}

		$payload = array();

		foreach ( $groups as $group ) {
			if ( count( $group['field_ids'] ) < 2 ) {
				continue;
			}

			$payload[] = $group;
		}

		return $payload;
	}

	/**
	 * Sort slider fields the way the builder lists them: by field_order, then by
	 * id as a tie-break so the result is total rather than merely consistent.
	 *
	 * Sorting a copy, the caller's array is left alone, because it is the whole
	 * form's field list in FrmProSliderFrontendController and reordering it there would
	 * be a side effect no caller asked for.
	 *
	 * @since 7.2
	 *
	 * @param array $fields Field objects or arrays.
	 *
	 * @return array
	 */
	private static function sort_by_builder_order( $fields ) {
		$sorted = array_values( $fields );

		usort(
			$sorted,
			function ( $a, $b ) {
				$order_a = (int) FrmProSliderFieldHelper::get_field_prop( $a, 'field_order', 0 );
				$order_b = (int) FrmProSliderFieldHelper::get_field_prop( $b, 'field_order', 0 );

				if ( $order_a !== $order_b ) {
					return $order_a <=> $order_b;
				}

				return absint( FrmProSliderFieldHelper::get_field_prop( $a, 'id', 0 ) ) <=> absint( FrmProSliderFieldHelper::get_field_prop( $b, 'id', 0 ) );
			}
		);

		return $sorted;
	}

	/**
	 * Normalise a group's field_ids to a clean array of positive integers.
	 *
	 * @since 7.2
	 *
	 * @param array $group Group data.
	 *
	 * @return array<int>
	 */
	public static function member_ids( array $group ) {
		$ids = isset( $group['field_ids'] ) ? (array) $group['field_ids'] : array();
		return array_values( array_unique( array_map( 'absint', $ids ) ) );
	}

	/**
	 * Coerce a mode string to an allowed value.
	 *
	 * @since 7.2
	 *
	 * @param string $mode Candidate mode.
	 *
	 * @return string One of self::MODES; defaults to 'max'.
	 */
	public static function sanitize_mode( $mode ) {
		return FrmProSliderFieldOptions::sanitize_mode( $mode );
	}

	/**
	 * A group id for a newly created group.
	 *
	 * Generated in PHP rather than JS so the format has one definition. It is
	 * only ever written by Formidable's form save, via the builder's hidden
	 * input.
	 *
	 * @since 7.2
	 *
	 * @return string
	 */
	public static function generate_group_id() {
		return 'lg_' . substr( md5( uniqid( '', true ) ), 0, 12 );
	}
}
