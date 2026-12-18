<?php
/**
 * The plugin's Formidable field options, the single place that names them,
 * registers their defaults, and reads them back.
 *
 * Storage
 * -------
 * Every setting is an ordinary Formidable field option living in the field's own
 * field_options column. Registering the keys in add_default_field_opts()
 * (called by FrmProFieldRange::extra_field_opts()) is the whole persistence story:
 *
 *   - FrmForm::update_fields() walks the default option keys and copies
 *     $_POST['field_options'][ $key . '_' . $field_id ] onto the field, falling
 *     back to the default registered here. So an unchecked checkbox, which posts
 *     nothing, correctly resolves to 0.
 *   - Only fields whose settings panel is in the DOM are touched, core gates
 *     the update loop on the frm_fields_submitted[] hidden input, so a lazily
 *     loaded panel cannot clobber a stored value.
 *   - FrmFieldsHelper::fill_default_field_opts() flattens the same keys onto the
 *     $values array in the builder and the $field_array on the front end, so
 *     FrmField::get_option() reads work off whatever shape Formidable hands us.
 *
 * This add-on writes NOTHING itself: there is no AJAX endpoint and no option
 * row. Settings travel with the field through duplication, export and import,
 * and are deleted with it.
 *
 * (Earlier versions kept both features in wp_options, on the belief that
 * Formidable strips unknown field_options keys on save. That is only true of
 * keys nobody registered.)
 *
 * @package FrmProSlider
 *
 * @since 7.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Class FrmProSliderFieldOptions
 *
 * @since 7.2
 */
class FrmProSliderFieldOptions {

	/**
	 * Whether precise number inputs accompany the slider.
	 *
	 * @since 7.2
	 */
	const PRECISE_INPUT = 'frmpro_precise_input';

	/**
	 * The linked group this slider belongs to; empty when it is unlinked.
	 *
	 * A group is not a record of its own: it IS the set of sliders on a form
	 * sharing this id. That is what lets the whole feature live in field options
	 * and travel with the form.
	 *
	 * @since 7.2
	 */
	const GROUP_ID = 'frmpro_group_id';

	/*
	 * The next three are GROUP-level settings, denormalised onto every member:
	 * a group is not a record of its own, so there is nowhere else to put them.
	 *
	 * Two things keep the copies from disagreeing, and both are needed:
	 *
	 *   Writing, admin/slider.js (syncGroupSetting) mirrors an edit on one
	 *       member into every other member's input as you type, so Formidable's
	 *       own form save writes the same value to all of them. Its
	 *       GROUP_SETTINGS table lists these keys; a new group-level setting has
	 *       to be added there too.
	 *
	 *   Reading, FrmProSliderLinkedGroups resolves a group from its FIRST member in
	 *       builder order, so data the builder never touched (an import, or a
	 *       form saved before the mirroring existed) still resolves to one
	 *       defined member instead of whichever database row came back first.
	 */

	/**
	 * Group name. Group-level; stored on every member.
	 *
	 * @since 7.2
	 */
	const GROUP_NAME = 'frmpro_group_name';

	/**
	 * Group total. Group-level; stored on every member.
	 *
	 * @since 7.2
	 */
	const GROUP_TOTAL = 'frmpro_group_total';

	/**
	 * Group redistribution mode. Group-level; stored on every member.
	 *
	 * @since 7.2
	 */
	const GROUP_MODE = 'frmpro_group_mode';

	/**
	 * Allowed redistribution modes.
	 *
	 * @var array
	 *
	 * @since 7.2
	 */
	const MODES = array( 'max', 'min', 'fixed' );

	/**
	 * Register every option key and its default.
	 *
	 * Called by the range field type so only sliders receive these settings.
	 * The defaults are available when rendering and saving the field.
	 *
	 * @since 7.2
	 *
	 * @param array $opts Default field options keyed by option name.
	 *
	 * @return array
	 */
	public static function add_default_field_opts( $opts ) {
		foreach ( self::defaults() as $key => $default ) {
			$opts[ $key ] = $default;
		}

		return $opts;
	}

	/**
	 * Every option key mapped to its default value.
	 *
	 * @since 7.2
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			self::PRECISE_INPUT => 0,
			self::GROUP_ID      => '',
			self::GROUP_NAME    => '',
			self::GROUP_TOTAL   => 100,
			self::GROUP_MODE    => 'max',
		);
	}

	/**
	 * The input name Formidable's save cycle reads an option back from.
	 *
	 * @since 7.2
	 *
	 * @param string $key      Option key.
	 * @param int    $field_id Field ID.
	 *
	 * @return string
	 */
	public static function input_name( $key, $field_id ) {
		return 'field_options[' . $key . '_' . absint( $field_id ) . ']';
	}

	/**
	 * Read an option off a field in any shape Formidable passes.
	 *
	 * @since 7.2
	 *
	 * @param array|object $field Formidable field.
	 * @param string       $key   Option key.
	 *
	 * @return mixed
	 */
	public static function get( $field, $key ) {
		$value = FrmField::get_option( $field, $key );

		if ( '' === $value || null === $value ) {
			return self::defaults()[ $key ] ?? '';
		}

		return $value;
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
		return in_array( $mode, self::MODES, true ) ? $mode : 'max';
	}

	/**
	 * Coerce a group total to a usable positive number.
	 *
	 * A value that is not a number at all falls back to the field's previously
	 * saved total when there is a numeric one, then to the registered default,
	 * never to the floor, so a stray non-numeric value cannot turn the total into 1.
	 *
	 * @since 7.2
	 *
	 * @param mixed $total       Candidate total.
	 * @param mixed $saved_total The total saved on the field before this change, if any.
	 *
	 * @return float
	 */
	public static function sanitize_total( $total, $saved_total = null ) {
		if ( ! is_numeric( $total ) ) {
			return is_numeric( $saved_total ) ? self::sanitize_total( $saved_total ) : (float) self::defaults()[ self::GROUP_TOTAL ];
		}

		// Cast AFTER max(): max() returns the larger argument as-is, so when the
		// floor wins it would hand back the int 1 and break the float contract.
		return (float) max( 1, (float) $total );
	}

	/**
	 * Keep the saved group total when a field save posts a non-numeric one.
	 *
	 * The builder never posts one, but a hand-built request can. Formidable has
	 * already copied the posted value onto $field_options by the time this runs,
	 * so the previous total is read back from the database.
	 *
	 * @since 7.2
	 *
	 * @param array  $field_options Field options about to be saved.
	 * @param object $field         The field being saved.
	 *
	 * @return array
	 */
	public static function keep_saved_total( $field_options, $field ) {
		if ( FrmProSliderFieldHelper::SLIDER_TYPE !== $field->type || ! isset( $field_options[ self::GROUP_TOTAL ] ) || is_numeric( $field_options[ self::GROUP_TOTAL ] ) ) {
			return $field_options;
		}

		$saved_options = FrmDb::get_var( 'frm_fields', array( 'id' => $field->id ), 'field_options' );
		FrmAppHelper::unserialize_or_decode( $saved_options );

		$saved_total                        = is_array( $saved_options ) ? ( $saved_options[ self::GROUP_TOTAL ] ?? null ) : null;
		$field_options[ self::GROUP_TOTAL ] = self::sanitize_total( $field_options[ self::GROUP_TOTAL ], $saved_total );

		return $field_options;
	}
}
