<?php
/**
 * Server-side validation for Linked Slider Groups.
 *
 * The redistribution in slider.js is a CONVENIENCE, not a constraint:
 * it keeps the handles honest while someone drags them. Nothing about it reaches
 * the server, so on its own a group total is a suggestion, the posted values
 * are whatever the request says they are. Three ordinary routes get past it:
 *
 *   - The group is split across pages of a multi-page form. initGroup() bails
 *     when a member input is not on the page, so the script never runs for that
 *     group and every page submits unconstrained.
 *   - Conditional logic, or any markup change, leaves a member off the page.
 *   - The request is made directly, or the values are edited in the browser.
 *
 * So the total is enforced here as well, on Formidable's own entry validation,
 * where the group is read from the FIELDS rather than from anything posted.
 *
 * @package FrmProSlider
 *
 * @since 7.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Class FrmProSliderValidationController
 *
 * @since 7.2
 */
class FrmProSliderValidationController {

	/**
	 * Slack allowed when comparing sums, so a total of 100 is not failed by
	 * floating-point noise from a step like 0.1. Matches the tolerance the
	 * front-end script normalises with.
	 *
	 * @since 7.2
	 */
	const TOLERANCE = 0.01;

	/**
	 * Add an error for every linked group on the form whose submitted sliders
	 * break its total. Called by the existing form submission validation.
	 *
	 * @since 7.2
	 *
	 * @param array $errors Errors so far, keyed by 'field<id>'.
	 * @param array $values Submitted entry, including item_meta.
	 *
	 * @return array
	 */
	public static function validate_entry( $errors, $values ) {
		$form_id = isset( $values['form_id'] ) ? absint( $values['form_id'] ) : 0;
		$meta    = isset( $values['item_meta'] ) && is_array( $values['item_meta'] ) ? $values['item_meta'] : array();

		if ( ! $form_id || ! $meta ) {
			return $errors;
		}

		// Match per-field validation: going back a page or saving a draft skips it.
		if ( FrmProFormsHelper::going_to_prev( $form_id ) || FrmProFormsHelper::saving_draft() ) {
			return $errors;
		}

		$fields = array();

		foreach ( FrmProSliderFieldHelper::get_slider_fields( $form_id, 0, true ) as $field ) {
			$fields[ (int) $field->id ] = $field;
		}

		foreach ( FrmProSliderLinkedGroups::get_groups_on_form( $form_id ) as $group ) {
			self::validate_group( $group, $meta, $errors, $fields );
		}

		self::validate_repeater_rows( $form_id, $meta, $errors );

		return $errors;
	}

	/**
	 * Check the linked groups inside each Repeater's rows and each embedded form.
	 *
	 * A Repeater's or embedded form's sliders belong to its own child form and
	 * arrive as item_meta[section][row][field], so the form-level pass never sees
	 * them. An embedded form posts a single row. Every row is its own copy of the
	 * group, so each is judged on its own.
	 *
	 * @since 7.2
	 *
	 * @param int   $form_id Parent form ID.
	 * @param array $meta    Submitted item_meta.
	 * @param array $errors  Errors, by reference.
	 *
	 * @return void
	 */
	private static function validate_repeater_rows( $form_id, array $meta, array &$errors ) {
		$sections = array_merge(
			FrmField::get_all_types_in_form( $form_id, 'divider' ),
			FrmField::get_all_types_in_form( $form_id, 'form' )
		);

		foreach ( $sections as $section ) {
			$child_id         = (int) FrmField::get_option( $section, 'form_select' );
			$is_plain_section = 'divider' === $section->type && ! FrmField::get_option( $section, 'repeat' );

			if ( $is_plain_section || ! $child_id || empty( $meta[ $section->id ] ) || ! is_array( $meta[ $section->id ] ) ) {
				continue;
			}

			$groups = FrmProSliderLinkedGroups::get_groups_on_form( $child_id );

			if ( ! $groups ) {
				continue;
			}

			$fields = array();

			foreach ( FrmProSliderFieldHelper::get_slider_fields( $child_id, 0, true ) as $field ) {
				$fields[ (int) $field->id ] = $field;
			}

			foreach ( $meta[ $section->id ] as $row_id => $row ) {
				if ( ! is_array( $row ) || 'row_ids' === $row_id ) {
					continue;
				}

				$row_errors = array();

				foreach ( $groups as $group ) {
					self::validate_group( $group, $row, $row_errors, $fields );
				}

				// Formidable keys a Repeater or embedded field's error by field, section and row.
				foreach ( $row_errors as $key => $message ) {
					$errors[ $key . '-' . $section->id . '-' . $row_id ] = $message;
				}
			}
		}
	}

	/**
	 * Check one group's submitted values and add an error when they break it.
	 *
	 * @since 7.2
	 *
	 * @param array $group  Group data from FrmProSliderLinkedGroups.
	 * @param array $meta   Submitted item_meta, keyed by field id.
	 * @param array $errors Errors, by reference.
	 * @param array $fields Slider fields keyed by ID.
	 *
	 * @return void
	 */
	private static function validate_group( array $group, array $meta, array &$errors, array $fields ) {
		$members = FrmProSliderLinkedGroups::member_ids( $group );

		// A one-member group is inert, the same state a group is in between
		// being created and the second slider joining it.
		if ( count( $members ) < 2 ) {
			return;
		}

		$submitted = self::submitted_values( $members, $meta, $errors, $fields );

		if ( ! $submitted['present'] ) {
			return;
		}

		$mode = FrmProSliderLinkedGroups::sanitize_mode( $group['mode'] );

		/*
		 * A partial group can only be judged for 'max', and that is not a
		 * shortcut, it is the one mode that is monotone. Adding the missing
		 * members' values can only push the sum UP, so a partial sum already over
		 * the total is over it for certain. 'min' and 'fixed' both ask whether the
		 * sum REACHES the total, which the missing members could still do, so
		 * judging those from part of the group would reject valid entries.
		 *
		 * This is why the multi-page case is closed for 'max' on every page, and
		 * for all three modes on the final submit, where Formidable validates the
		 * whole form and every page's values are in item_meta.
		 */
		if ( $submitted['missing'] && 'max' !== $mode ) {
			return;
		}

		$total = FrmProSliderFieldOptions::sanitize_total( $group['total'] );

		if ( ! self::violates( $submitted['sum'], $total, $mode ) ) {
			return;
		}

		/*
		 * Keyed to the first submitted member. Formidable renders every error in
		 * a summary block at the top of the form as well as beside its field (see
		 * FrmFormsHelper::show_errors), so the message is visible even when that
		 * member is on another page, and one error per group reads better than
		 * the same sentence repeated beside every slider in it.
		 */
		$key = 'field' . $submitted['present'][0];

		// Never overwrite the field's own error: "this is required" is more useful
		// to someone than a group total they cannot fix yet.
		if ( isset( $errors[ $key ] ) ) {
			return;
		}

		$errors[ $key ] = self::message( $group, $mode, $total, $submitted['sum'] );
	}

	/**
	 * Sum the group's submitted values, and report whether any member had none.
	 *
	 * An empty string counts as MISSING rather than as zero. A slider always
	 * posts a number when it is on the page, so an empty value means the field
	 * was not rendered, conditionally hidden, or on a page that has not been
	 * reached. Treating it as zero would fail a valid 'fixed' group whose hidden
	 * member has not had its say.
	 *
	 * A conditionally hidden slider is skipped even when it DID post a number,
	 * which it does: Formidable's own script resets a hidden range input to its
	 * default or to the midpoint rather than clearing it. Counting a value the
	 * person cannot see or change would reject an entry with no way to fix it.
	 *
	 * @since 7.2
	 *
	 * @param array $members Member field ids.
	 * @param array $meta    Submitted item_meta.
	 * @param array $errors  Errors, by reference.
	 * @param array $fields  Slider fields keyed by ID.
	 *
	 * @return array{sum:float,present:array<int>,missing:bool}
	 */
	private static function submitted_values( array $members, array $meta, array &$errors, array $fields ) {
		$sum     = 0.0;
		$present = array();
		$missing = false;

		foreach ( $members as $field_id ) {
			$field = $fields[ $field_id ] ?? null;

			if ( ! $field || ! array_key_exists( $field_id, $meta ) || self::is_conditionally_hidden( $field ) ) {
				$missing = true;
				continue;
			}

			$value = $meta[ $field_id ];

			if ( is_string( $value ) && '' === trim( $value ) ) {
				$missing = true;
				continue;
			}

			$min = FrmField::get_option( $field, 'minnum' );
			$max = FrmField::get_option( $field, 'maxnum' );
			$min = is_numeric( $min ) ? (float) $min : FrmProFieldRange::DEFAULT_MIN;
			$max = is_numeric( $max ) ? (float) $max : FrmProFieldRange::DEFAULT_MAX;

			if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) || (float) $value < $min || (float) $value > $max ) {
				$key = 'field' . $field_id;

				if ( ! isset( $errors[ $key ] ) ) {
					$errors[ $key ] = __( 'Please enter a number within the slider range.', 'formidable-pro' );
				}

				$missing = true;
				continue;
			}

			$sum      += (float) $value;
			$present[] = $field_id;
		}

		return compact( 'sum', 'present', 'missing' );
	}

	/**
	 * Whether conditional logic hides this field for the current submission.
	 *
	 * Delegated to Formidable Pro, which re-evaluates the field's own rules
	 * against the posted values, and also reports a field inside a hidden
	 * section, inside a hidden embedded form, or on a skipped page. Reproducing
	 * any of that here would be a second, worse implementation of it.
	 *
	 * @since 7.2
	 *
	 * @param object $field Slider field.
	 *
	 * @return bool
	 */
	private static function is_conditionally_hidden( $field ) {
		if ( ! is_callable( array( 'FrmProEntryMeta', 'is_field_conditionally_hidden' ) ) ) {
			return false;
		}

		return (bool) FrmProEntryMeta::is_field_conditionally_hidden( $field );
	}

	/**
	 * Whether a sum breaks the group's rule.
	 *
	 * @since 7.2
	 *
	 * @param float  $sum   Submitted sum.
	 * @param float  $total Group total.
	 * @param string $mode  One of FrmProSliderFieldOptions::MODES.
	 *
	 * @return bool
	 */
	private static function violates( $sum, $total, $mode ) {
		if ( 'fixed' === $mode ) {
			return abs( $sum - $total ) > self::TOLERANCE;
		}

		if ( 'min' === $mode ) {
			return $sum < $total - self::TOLERANCE;
		}

		return $sum > $total + self::TOLERANCE;
	}

	/**
	 * The message shown for a group that breaks its total.
	 *
	 * @since 7.2
	 *
	 * @param array  $group Group data.
	 * @param string $mode  Redistribution mode.
	 * @param float  $total Group total.
	 * @param float  $sum   Submitted sum.
	 *
	 * @return string
	 */
	private static function message( array $group, $mode, $total, $sum ) {
		$name = isset( $group['name'] ) ? trim( (string) $group['name'] ) : '';

		if ( '' === $name ) {
			$name = __( 'these linked sliders', 'formidable-pro' );
		}

		$args = array( $name, self::format_number( $total ), self::format_number( $sum ) );

		if ( 'fixed' === $mode ) {
			/* translators: 1: group name, 2: required total, 3: submitted total. */
			return esc_html( vsprintf( __( 'The sliders in %1$s must add up to exactly %2$s. They currently add up to %3$s.', 'formidable-pro' ), $args ) );
		}

		if ( 'min' === $mode ) {
			/* translators: 1: group name, 2: required total, 3: submitted total. */
			return esc_html( vsprintf( __( 'The sliders in %1$s must add up to at least %2$s. They currently add up to %3$s.', 'formidable-pro' ), $args ) );
		}

		/* translators: 1: group name, 2: allowed total, 3: submitted total. */
		return esc_html( vsprintf( __( 'The sliders in %1$s must add up to no more than %2$s. They currently add up to %3$s.', 'formidable-pro' ), $args ) );
	}

	/**
	 * Format a total for display: no decimals when it has none, so a group of 100
	 * does not read as "100.00".
	 *
	 * @since 7.2
	 *
	 * @param float $number Number to format.
	 *
	 * @return string
	 */
	private static function format_number( $number ) {
		$rounded = round( (float) $number, 2 );
		return (string) ( $rounded === (float) (int) $rounded ? (int) $rounded : $rounded );
	}
}
