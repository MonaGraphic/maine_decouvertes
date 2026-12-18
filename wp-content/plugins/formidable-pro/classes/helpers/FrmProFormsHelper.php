<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmProFormsHelper {

	/**
	 * @param array $values
	 */
	public static function setup_new_vars( $values ) {
		foreach ( self::get_default_opts() as $var => $default ) {
			$values[ $var ] = FrmAppHelper::get_param( $var, $default, 'post', 'sanitize_text_field' );
		}

		return $values;
	}

	/**
	 * @param array $values
	 */
	public static function setup_edit_vars( $values ) {
		$record      = FrmForm::getOne( $values['id'] );
		$use_request = self::can_use_posted_form_settings();

		foreach ( array(
			'logged_in' => $record->logged_in,
			'editable'  => $record->editable,
		) as $var => $default ) {
			$values[ $var ] = $use_request ? FrmAppHelper::get_param( $var, $default, 'get', 'sanitize_text_field' ) : $default;
		}

		foreach ( self::get_default_opts() as $opt => $default ) {
			if ( ! isset( $values[ $opt ] ) ) {
				$values[ $opt ] = $use_request && $_POST && isset( $_POST['options'][ $opt ] ) ? sanitize_text_field( $_POST['options'][ $opt ] ) : $default;
			}

			unset( $opt, $default );
		}

		return $values;
	}

	/**
	 * Whether form settings may be read from the current request instead of the saved form.
	 *
	 * The form settings page shows the submitted settings again when they are not saved. Everywhere
	 * else, including any front end page, only the saved settings are used so a visitor cannot change
	 * a setting like the submit button label.
	 *
	 * @since 7.1
	 *
	 * @return bool
	 */
	public static function can_use_posted_form_settings() {
		return FrmAppHelper::is_admin() && FrmAppHelper::current_user_can( 'frm_edit_forms' );
	}

	/**
	 * @param array $frm_vars
	 *
	 * @return void
	 */
	public static function load_chosen_js( $frm_vars ) {
		if ( empty( $frm_vars['chosen_loaded'] ) ) {
			return;
		}

		$original_js = 'allow_single_deselect:true';
		$chosen_js   = apply_filters( 'frm_chosen_js', $original_js );

		if ( $original_js !== $chosen_js ) {
			?>__frmChosen=<?php echo json_encode( $chosen_js ); ?>;<?php
		}
	}

	/**
	 * Load the conditional field IDs for JavaScript
	 *
	 * @since 2.01.0
	 *
	 * @param array $frm_vars
	 */
	public static function load_hide_conditional_fields_js( $frm_vars ) {
		if ( self::is_initial_load_for_at_least_one_form( $frm_vars ) ) {
			// Check the logic on all dependent fields
			if ( ! empty( $frm_vars['dep_logic_fields'] ) ) {
				// TODO: when this is missing and only Dynamic fields on page, problems happen.

				echo 'var frmHide=' . json_encode( $frm_vars['dep_logic_fields'] ) . ';';
				echo 'if(typeof __frmHideOrShowFields == "undefined"){__frmHideOrShowFields=frmHide;}';
				echo 'else{__frmHideOrShowFields=__frmHideOrShowFields.concat(frmHide);}';
			}
		} else {
			// Save time and just hide the fields that are in frm_hide_fields
			echo '__frmHideFields=true;';
		}

		// Check dependent Dynamic fields
		if ( ! empty( $frm_vars['dep_dynamic_fields'] ) ) {
			echo '__frmDepDynamicFields=' . json_encode( $frm_vars['dep_dynamic_fields'] ) . ';';
		}
	}

	/**
	 * Check if at least one form is loading for the first time
	 *
	 * @since 2.01.0
	 *
	 * @param array $frm_vars
	 *
	 * @return bool
	 */
	private static function is_initial_load_for_at_least_one_form( $frm_vars ) {
		if ( ! isset( $_POST['form_id'] ) || ! $frm_vars['forms_loaded'] ) {
			return true;
		}

		foreach ( $frm_vars['forms_loaded'] as $form ) {
			if ( ! is_object( $form ) ) {
				continue;
			}

			$form_details_present = isset( $frm_vars['prev_page'][ $form->id ] ) || self::going_to_prev( $form->id ) || self::saving_draft();

			if ( ! $form_details_present ) {
				return true;
			}
		}

		return isset( $frm_vars['rules'] ) && self::rules_array_includes_embedded_or_repeating_fields( $frm_vars['rules'] );
	}

	/**
	 * Check rules for any conditional embedded or repeating fields.
	 * If any exist, we want to include the __frmHideOrShowFields variable.
	 *
	 * @param array $rules
	 *
	 * @return bool
	 */
	private static function rules_array_includes_embedded_or_repeating_fields( $rules ) {
		foreach ( $rules as $rule ) {
			if ( ! empty( $rule['inEmbedForm'] ) || ! empty( $rule['isRepeating'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array $frm_vars
	 */
	public static function load_dropzone_js( $frm_vars ) {
		if ( empty( $frm_vars['dropzone_loaded'] ) || ! is_array( $frm_vars['dropzone_loaded'] ) ) {
			return;
		}

		$load_dropzone = apply_filters( 'frm_load_dropzone', true );

		if ( ! $load_dropzone ) {
			return;
		}

		$js = array_values( $frm_vars['dropzone_loaded'] );
		echo '__frmDropzone=' . json_encode( $js ) . ';';
	}

	/**
	 * @param array $frm_vars
	 *
	 * @return void
	 */
	public static function load_datepicker_js( $frm_vars ) {
		if ( empty( $frm_vars['datepicker_loaded'] ) || ! is_array( $frm_vars['datepicker_loaded'] ) ) {
			return;
		}

		$frmpro_settings = FrmProAppHelper::get_settings();
		$datepicker      = array_key_first( $frm_vars['datepicker_loaded'] );
		$loaded_langs    = array();
		$datepicker_js   = array();

		foreach ( $frm_vars['datepicker_loaded'] as $date_field_id => $options ) {
			if ( ! $date_field_id ) {
				continue;
			}

			if ( str_starts_with( $date_field_id, '^' ) ) {
				// This is a repeating field
				$trigger_id = 'input[id^="' . str_replace( '^', '', esc_attr( $date_field_id ) ) . '"]';
			} else {
				$trigger_id = '#' . esc_attr( $date_field_id );
			}

			$custom_options = self::get_custom_date_js( $date_field_id, $options );

			$date_options = array(
				'triggerID'           => $trigger_id,
				'locale'              => $options['locale'],
				'options'             => array(
					'dateFormat'    => $frmpro_settings->cal_date_format,
					'fpDateFormat'  => $frmpro_settings->date_format,
					'allowInput'    => ! isset( $options['allow_typing'] ) || (bool) $options['allow_typing'],
					'changeMonth'   => 'true',
					'changeYear'    => 'true',
					'yearRange'     => $options['start_year'] . ':' . $options['end_year'],
					'defaultDate'   => ! empty( $options['default_date'] ) ? $options['default_date'] : '',
					'beforeShowDay' => null,
					'datesDisabled' => ! empty( $options['field_id'] ) ? wp_cache_get( $options['field_id'], 'frm_used_dates' ) : null, // the cache is always set in self::get_custom_date_js() -> frm_date_field_js_config action hook -> FrmFieldsController::date_field_js()
				),
				'datepickerJsOptions' => array(),
				'customOptions'       => $custom_options,
			);

			self::maybe_set_first_day_option( $date_options );

			$date_options = apply_filters(
				'frm_date_field_options',
				$date_options,
				array(
					'field_id' => $date_field_id,
					'options'  => $options,
				)
			);

			$date_options['datepickerJsOptions'] = wp_json_encode( $date_options['datepickerJsOptions'] );

			// TO DO: remove legacy_datepicker_compatibility_handler and assign $date_options to $datepicker_js directly when switching to Flatpickr only
			if ( ! self::legacy_datepicker_compatibility_handler( $custom_options, $date_options, $trigger_id, $options, $frmpro_settings ) ) {
				$datepicker_js[] = $date_options;
			}

			if ( empty( $options['locale'] ) || in_array( $options['locale'], $loaded_langs, true ) ) {
				continue;
			}

			if ( ! $loaded_langs ) {
				// This was enqueued late, so make sure it gets printed
				add_action( 'wp_footer', 'print_footer_scripts', 21 );
				add_action( 'admin_print_footer_scripts', 'print_footer_scripts', 99 );
			}

			$loaded_langs[] = $options['locale'];
			self::init_datepicker_locale( $options['locale'] );
		}

		if ( $datepicker_js ) {
			echo 'var frmDates=' . json_encode( $datepicker_js ) . ';';
			echo 'if(typeof __frmDatepicker == "undefined"){__frmDatepicker=frmDates;}';
			echo 'else{__frmDatepicker=jQuery.extend(__frmDatepicker,frmDates);}';
		}

		FrmProTimeFieldsController::load_timepicker_js( $datepicker );
	}

	/**
	 * @since 6.19
	 *
	 * @param string $locale
	 *
	 * @return void
	 */
	private static function init_datepicker_locale( $locale ) {
		if ( FrmProAppHelper::use_jquery_datepicker() ) {
			wp_enqueue_script( 'jquery-ui-i18n-' . $locale, FrmProAppHelper::plugin_url() . '/js/jquery-ui-i18n/datepicker-' . $locale . '.min.js', array( 'jquery-ui-core', 'jquery-ui-datepicker' ), '1.13.2' );
			return;
		}

		$dependencies   = array();
		$dependencies[] = FrmAppHelper::js_suffix() && FrmProAppController::has_combo_js_file() ? 'formidable' : 'flatpickr';

		FrmProDatepickerAssetsHelper::enqueue_flatpickr_locale( $locale, $dependencies, FrmProDb::$plug_version );
	}

	/**
	 * TO DO: remove this function when jQuery Datepicker is not supported anymore.
	 *
	 * @since 6.19
	 *
	 * @param string $custom_options
	 * @param array $date_options
	 * @param string $trigger_id
	 * @param array $options
	 * @param object $frmpro_settings
	 *
	 * @return bool
	 */
	private static function legacy_datepicker_compatibility_handler( $custom_options, $date_options, $trigger_id, $options, $frmpro_settings ) {
		if ( ! FrmProAppHelper::use_jquery_datepicker() || ! $custom_options ) {
			return false;
		}

		$custom_options .= ',beforeShow:frmProForm.addFormidableClassToDatepicker';
		$custom_options .= ',onClose:frmProForm.removeFormidableClassFromDatepicker';

		$change_month = self::adjust_value_for_js_boolean( $date_options['options'], 'changeMonth' );
		$change_year  = self::adjust_value_for_js_boolean( $date_options['options'], 'changeYear' );
		?>
jQuery(document).ready(function($){
$('<?php echo $trigger_id; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>').addClass('frm_custom_date');
$(document).on('focusin','<?php echo $trigger_id; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>', function(){
$.datepicker.setDefaults($.datepicker.regional['']);
$(this).datepicker($.extend($.datepicker.regional['<?php echo esc_js( $options['locale'] ); ?>'],{dateFormat:'<?php echo esc_js( $frmpro_settings->cal_date_format ); ?>',changeMonth:<?php echo esc_html( $change_month ); ?>,changeYear:<?php echo esc_html( $change_year ); ?>,yearRange:'<?php echo esc_js( $date_options['options']['yearRange'] ); ?>',defaultDate:'<?php echo esc_js( $date_options['options']['defaultDate'] ); ?>'<?php
echo $custom_options; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
?>}));
});
});
<?php
		return true;
	}

	/**
	 * If no locale is set, use the WordPress "Week starts on" option for the "firstDay" value.
	 * If a locale is set, rely on the firstDay setting specified in the localization file instead.
	 *
	 * @since 6.8.3
	 *
	 * @param array $date_options
	 *
	 * @return void
	 */
	private static function maybe_set_first_day_option( &$date_options ) {
		if ( ! $date_options['locale'] ) {
			$date_options['options']['firstDay'] = absint( get_option( 'start_of_week' ) );
		}
	}

	/**
	 * @param array  $options
	 * @param string $key
	 * @param string $default
	 *
	 * @return string
	 */
	private static function adjust_value_for_js_boolean( $options, $key, $default = 'true' ) {
		if ( ! isset( $options[ $key ] ) ) {
			return $default;
		}

		$value = $options[ $key ];

		if ( ! $value || 'false' === $value ) {
			return 'false';
		}

		return 'true';
	}

	/**
	 * @param int|string $date_field_id
	 * @param array      $options
	 *
	 * @return string
	 */
	private static function get_custom_date_js( $date_field_id, $options ) {
		ob_start();
		do_action( 'frm_date_field_js_config', $date_field_id, $options );
		// TO DO: deprecate this when Flatpickr is the only datepicker option
		do_action( 'frm_date_field_js', $date_field_id, $options );

		return ob_get_clean();
	}

	/**
	 * @param int $form_id
	 *
	 * @return array
	 */
	public static function get_repeater_form_ids( $form_id ) {
		return array_reduce(
			FrmField::get_all_types_in_form( $form_id, 'divider' ),
			function ( $total, $divider ) {
				if ( is_array( $total ) && FrmField::is_repeating_field( $divider ) && ! empty( $divider->field_options['form_select'] ) ) {
					$total[] = $divider->field_options['form_select'];
				}

				return $total;
			},
			array()
		);
	}

	/**
	 * @since 6.6 Moved to this file from FrmProEntriesHelper
	 * @since 6.34 Skips embed fields that have no form selected.
	 *
	 * @param int $form_id
	 *
	 * @return array
	 */
	public static function get_embedded_form_ids( $form_id ) {
		return array_reduce(
			FrmField::get_all_types_in_form( $form_id, 'form' ),
			function ( $total, $embed ) {
				if ( ! empty( $embed->field_options['form_select'] ) ) {
					$total[] = $embed->field_options['form_select'];
				}

				return $total;
			},
			array()
		);
	}

	/**
	 * @param array $frm_vars
	 *
	 * @return void
	 */
	public static function load_calc_js( $frm_vars ) {
		if ( empty( $frm_vars['calc_fields'] ) ) {
			return;
		}

		$calc_rules = array(
			'fields'         => array(),
			'calc'           => array(),
			'fieldKeys'      => array(),
			'fieldsWithCalc' => array(),
		);

		$triggers      = array();
		$options       = array();
		$source_fields = array();

		foreach ( $frm_vars['calc_fields'] as $result => $field ) {
			$calc_rules['fieldsWithCalc'][ $field['field_id'] ] = $result;
			$calc = $field['calc'];
			FrmProFieldsHelper::replace_non_standard_formidable_shortcodes( array( 'field' => $field['field_id'] ), $calc );

			preg_match_all( "/\[(.?)\b(.*?)(?:(\/))?\]/s", $calc, $matches, PREG_PATTERN_ORDER );

			$field_keys  = array();
			$calc_fields = array();

			foreach ( $matches[0] as $match_key => $val ) {
				$val  = trim( trim( $val, '[' ), ']' );
				$show = str_contains( $val, ' show=' );

				if ( $show ) {
					$show = self::get_calc_show_value( $val );

					if ( ! is_string( $show ) ) {
						$show = false; // Fallback to value if the show value did not match a previous check.
						$val  = preg_replace( '/ show=("|\'){0,1}value("|\'){0,1}/', '', $val, 1 ); // treat show="value" as if no attribute was set.
					}
				}

				if ( ! isset( $source_fields[ $val ] ) ) {
					$source_fields[ $val ] = FrmField::getOne( $val );
				}

				$calc_fields[ $val ] = $source_fields[ $val ];

				if ( ! $calc_fields[ $val ] ) {
					unset( $calc_fields[ $val ] );
					continue;
				}

				$field_id                = $calc_fields[ $val ]->id;
				$field_keys[ $field_id ] = self::get_field_call_for_calc( $calc_fields[ $val ], $field['parent_form_id'] );

				if ( ! isset( $calc_rules['fieldKeys'][ $field_id ] ) ) {
					$calc_rules['fieldKeys'][ $field_id ] = $field_keys[ $field_id ];
				}

				if ( 'label' === $show && is_array( $calc_fields[ $val ]->options ) && is_array( reset( $calc_fields[ $val ]->options ) ) ) {
					$calc                                = str_replace( $matches[0][ $match_key ], '[' . $calc_fields[ $val ]->id . ' show=' . $show . ']', $calc );
					$options[ $calc_fields[ $val ]->id ] = array_column( $calc_fields[ $val ]->options, 'label', 'value' );
				} elseif ( in_array( $show, self::get_calc_sub_field_show_values(), true ) ) {
					$calc = str_replace( $matches[0][ $match_key ], '[' . $calc_fields[ $val ]->id . ' show=' . $show . ']', $calc );
				} else {
					$calc = str_replace( $matches[0][ $match_key ], '[' . $calc_fields[ $val ]->id . ']', $calc );
					$show = false;
				}

				// Prevent invalid decrement error for -- in calcs
				if ( $field['calc_type'] !== 'text' ) {
					$calc = str_replace( '-[', '- [', $calc );
				}
			}

			if ( str_contains( $calc, '[' ) ) {
				// Check for WP shortcodes if there are any left
				$calc = do_shortcode( $calc );
			}

			$triggers[]                              = reset( $field_keys );
			$calc_rules['calc'][ $result ]           = self::get_calc_rule_for_field(
				array(
					'field'    => $field,
					'calc'     => $calc,
					'field_id' => $field['field_id'],
					'form_id'  => $field['parent_form_id'],
				)
			);
			$calc_rules['calc'][ $result ]['fields'] = array();

			unset( $field );

			foreach ( $calc_fields as $calc_field ) {
				$calc_rules['calc'][ $result ]['fields'][] = $calc_field->id;

				if ( isset( $calc_rules['fields'][ $calc_field->id ] ) ) {
					$calc_rules['fields'][ $calc_field->id ]['total'][] = $result;
				} else {
					$calc_rules['fields'][ $calc_field->id ] = array(
						'total' => array( $result ),
						'type'  => $calc_field->type === 'lookup' || $calc_field->type === 'product' ? $calc_field->field_options['data_type'] : $calc_field->type,
						'key'   => $field_keys[ $calc_field->id ],
					);
				}

				if ( $calc_field->type === 'date' ) {
					if ( ! isset( $frmpro_settings ) ) {
						$frmpro_settings = FrmProAppHelper::get_settings();
					}

					$calc_rules['date'] = $frmpro_settings->cal_date_format;
				}
				unset( $calc_field );
			}
		}

		// Trigger calculations on page load
		if ( $triggers ) {
			$triggers               = array_filter( array_unique( $triggers ) );
			$calc_rules['triggers'] = array_values( $triggers );
		}

		if ( $options ) {
			$calc_rules['options'] = $options;
		}

		echo 'var frmcalcs=' . json_encode( $calc_rules ) . ";\n";
		self::echo_calc_rules_merge_js();
	}

	/**
	 * Prints the JavaScript that merges one form's calculation rules into the global __FRMCALC object.
	 *
	 * The script itself is js/calc-rules-merge.js, printed inline rather than enqueued because it
	 * has to run immediately after the `frmcalcs` variable that precedes it, once per form. It
	 * lives in a .js file so that it reads as JavaScript instead of as a PHP string.
	 *
	 * How it merges, and why each rule is what it is:
	 *
	 * Every form that loads after the first has to merge instead of overwrite. A plain deep
	 * jQuery.extend is wrong here because it merges arrays by index, so a second form's shorter
	 * triggers list replaces entries from the first form and those calculations stop running on
	 * page load. Reference lists are concatenated instead, objects are merged deeply so per field
	 * currency settings from each form survive, and scalars such as the date format are copied as
	 * is. A scalar must never reach jQuery.extend: the date format is a string, and deep merging a
	 * string enumerates its character indices and hands consumers an object.
	 *
	 * Nested lists need the same treatment as the top level one, but only the ones that hold
	 * references. fields[ id ].total holds the calculations a field feeds, and a repeating
	 * section's child form is a separate form, so a field referenced by a calculation in the
	 * parent and by one in the child appears in both lists. Merging those by index dropped the
	 * parent's entry, and that calculation then stopped updating when the field changed.
	 *
	 * Only triggers and total are concatenated, because concatenating every list would corrupt
	 * options. That one maps an option value to its label, and PHP encodes it as a list rather
	 * than an object whenever the field's separate values happen to be 0, 1, 2 in order. The
	 * consumer looks a label up by value, so deduplicating it would drop repeated labels, shift
	 * every later index down, and return the wrong label. Its content is per field and identical
	 * in every payload that carries it, so the incoming copy replaces the existing one.
	 *
	 * @since 6.35
	 *
	 * @return void
	 */
	private static function echo_calc_rules_merge_js() {
		readfile( FrmProAppHelper::plugin_path() . '/js/calc-rules-merge.js' );
	}

	/**
	 * @param string $val
	 *
	 * @return false|string
	 */
	private static function get_calc_show_value( &$val ) {
		$before               = $val;
		$show_values_to_check = array_merge( array( 'label' ), self::get_calc_sub_field_show_values() );

		foreach ( $show_values_to_check as $show ) {
			$val = self::replace_show_shortcode( $val, $show );

			if ( $val !== $before ) {
				return $show;
			}
		}

		return false;
	}

	/**
	 * @param string $val
	 * @param string $show
	 */
	private static function replace_show_shortcode( $val, $show ) {
		return preg_replace( '/ show=("|\'){0,1}' . $show . '("|\'){0,1}/', '', $val, 1 );
	}

	/**
	 * @param array $atts
	 *
	 * @return array
	 */
	public static function get_calc_rule_for_field( $atts ) {
		$field = $atts['field'];

		$rule = array(
			'calc'          => $atts['calc'] ?? $field['calc'],
			'calc_dec'      => $field['calc_dec'],
			'calc_type'     => $field['calc_type'],
			'form_id'       => $atts['form_id'],
			'field_id'      => $atts['field_id'] ?? $field['id'],
			'in_section'    => $field['in_section'] ?? '0',
			'in_embed_form' => $field['in_embed_form'] ?? '0',
		);

		$rule['inSection']   = $rule['in_section'];
		$rule['inEmbedForm'] = $rule['in_embed_form'];

		if ( isset( $atts['parent_form_id'] ) ) {
			$rule['parent_form_id'] = $atts['parent_form_id'];
		}

		self::add_is_currency_calc_rule_for_field( $rule, $field );

		return $rule;
	}

	/**
	 * Adds `is_currency` rule for field if applicable.
	 *
	 * @since 5.2.06
	 *
	 * @param array $rule Calculation rule.
	 * @param array $field Field array.
	 */
	private static function add_is_currency_calc_rule_for_field( &$rule, $field ) {
		$format = $field['format'] ?? '';

		if ( empty( $field['is_currency'] ) && ! FrmProCurrencyHelper::is_currency_format( $format ) ) {
			return;
		}

		// If field is invisible and converted to <input type="hidden">, treat it as a number field instead of price.
		if ( ! FrmProFieldsHelper::is_field_visible_to_user( $field ) ) {
			return;
		}

		$rule['is_currency'] = true;

		if ( ! empty( $field['custom_currency'] ) || FrmProCurrencyHelper::is_currency_format( $format ) ) {
			$rule['custom_currency'] = self::prepare_custom_currency( $field );
		}
	}

	/**
	 * @since 5.0.16
	 *
	 * @param array $field
	 *
	 * @return array
	 */
	public static function prepare_custom_currency( $field ) {
		if ( is_array( $field['custom_currency'] ) ) {
			return $field['custom_currency'];
		}
		return FrmProCurrencyHelper::get_custom_currency( $field );
	}

	/**
	 * Get the field call for a calc field
	 *
	 * @since 2.01.0
	 *
	 * @param object $calc_field
	 * @param int $parent_form_id
	 *
	 * @return string Field call.
	 */
	private static function get_field_call_for_calc( $calc_field, $parent_form_id ) {
		$html_field_id = '="field_' . $calc_field->field_key;

		// If field is inside of repeating section/embedded form or it is a radio, scale, or checkbox field
		$in_child_form = $parent_form_id != $calc_field->form_id;

		if ( self::has_variable_html_id( $calc_field ) || $in_child_form ) {
			$html_field_id = '^' . $html_field_id . '-';
		} elseif ( $calc_field->type === 'select' ) {
			$is_multiselect = FrmField::get_option( $calc_field, 'multiple' );

			if ( $is_multiselect ) {
				$html_field_id = '^' . $html_field_id;
			}
		} elseif ( $calc_field->type === 'time' && ! FrmField::is_option_true( $calc_field, 'single_time' ) ) {
			$html_field_id = '^' . $html_field_id . '_';
		} elseif ( self::get_combo_sub_fields( $calc_field->type ) ) {
			$html_field_id = self::build_field_call_for_combo_field( $calc_field->field_key, self::get_combo_sub_fields( $calc_field->type ) );
		}

		return '[id' . $html_field_id . '"]';
	}

	/**
	 * We need to trigger all subfields.
	 * Hidden fields use - while visible fields use _ so check for both.
	 *
	 * @since 6.7
	 *
	 * @param string $field_key
	 *
	 * @return string
	 */
	private static function build_field_call_for_combo_field( $field_key, $sub_fields ) {
		$field_calls = array();

		foreach ( array( '-', '_' ) as $separator ) {
			foreach ( $sub_fields as $sub_field ) {
				$field_calls[] = '[id^="field_' . $field_key . $separator . '"][name$="[' . $sub_field . ']"]';
			}
		}

		$field_call = implode( ',', $field_calls );
		$field_call = substr( $field_call, 3 );

		return substr( $field_call, 0, -2 );
	}

	/**
	 * Gets the sub field names of each multi-part field type, keyed by field type.
	 *
	 * @since 6.35
	 *
	 * @param string $field_type The field type to get the sub fields of.
	 *
	 * @return array Sub field names, empty for a field type that has none.
	 */
	private static function get_combo_sub_fields( $field_type ) {
		$sub_fields = array(
			'name'    => array( 'first', 'middle', 'last' ),
			'address' => array( 'line1', 'line2', 'city', 'state', 'zip', 'country' ),
		);

		return $sub_fields[ $field_type ] ?? array();
	}

	/**
	 * Gets every sub field name that a text calculation can resolve a show= option for,
	 * like [25 show=city] for an Address field.
	 *
	 * @since 6.35
	 *
	 * @return array
	 */
	private static function get_calc_sub_field_show_values() {
		$show_values = array();

		foreach ( array( 'name', 'address' ) as $field_type ) {
			$show_values = array_merge( $show_values, self::get_combo_sub_fields( $field_type ) );
		}

		return $show_values;
	}

	/**
	 * @since 5.0.10
	 *
	 * @param array $frm_vars
	 *
	 * @return void
	 */
	public static function load_rte_js( $frm_vars ) {
		if ( empty( $frm_vars['rte_reqmessages'] ) ) {
			return;
		}
		echo 'var rteReqmessages = ' . json_encode( $frm_vars['rte_reqmessages'] ) . ";\n";
		echo 'if(typeof __FRMRTEREQMESSAGES == "undefined"){__FRMRTEREQMESSAGES=rteReqmessages;}';
		echo 'else{__FRMRTEREQMESSAGES=jQuery.extend(true,{},__FRMRTEREQMESSAGES,rteReqmessages);}';
	}

	/**
	 * Check if a field has a variable HTML ID
	 *
	 * @since 2.03.07
	 *
	 * @param stdClass $field
	 *
	 * @return bool
	 */
	private static function has_variable_html_id( $field ) {
		if ( in_array( $field->type, array( 'product', 'lookup' ), true ) && self::field_has_fixed_html_id( $field ) ) {
			$has_variable_html_id = false;
		} else {
			$is_radio_check       = in_array( $field->type, self::radio_similar_field_types(), true );
			$is_other_radio       = in_array( $field->type, array( 'lookup', 'product' ), true ) && in_array( $field->field_options['data_type'], array( 'radio', 'checkbox' ), true );
			$has_variable_html_id = $is_radio_check || $is_other_radio;
		}

		/**
		 * Allows modifying a field has variable HTML id or not.
		 *
		 * @since 5.0.02
		 *
		 * @param array $has_variable_html_id Has variable HTML id or not.
		 * @param array $args                 Arguments. Contains `field`.
		 */
		return apply_filters( 'frm_pro_field_has_variable_html_id', $has_variable_html_id, compact( 'field' ) );
	}

	/**
	 * Returns true if a field should have a fixed html id.
	 * Fixes 3431
	 *
	 * @since 6.8
	 *
	 * @param object $field
	 *
	 * @return bool
	 */
	private static function field_has_fixed_html_id( $field ) {
		global $frm_vars;

		$on_current_page = FrmProFieldsHelper::field_on_current_page( $field );

		if ( $on_current_page ) {
			return false;
		}

		FrmEntriesHelper::get_posted_value( $field, $value, array() );

		return ! is_array( $value ) || ( $field->field_options['data_type'] !== 'checkbox' && ! empty( $frm_vars['prev_page'][ $field->form_id ] ) );
	}

	/**
	 * Gets field types that are similar to radio field.
	 *
	 * @since 5.4
	 *
	 * @return array
	 */
	public static function radio_similar_field_types() {
		/**
		 * Allows modifying radio similar field types.
		 *
		 * @since 5.4
		 *
		 * @param array $field_types Field types.
		 */
		return apply_filters( 'frm_pro_radio_similar_field_types', array( 'radio', 'scale', 'star', 'checkbox' ) );
	}

	/**
	 * @since 4.04
	 *
	 * @param array $frm_vars
	 *
	 * @return void
	 */
	public static function load_currency_js( $frm_vars ) {
		if ( empty( $frm_vars['currency'] ) ) {
			return;
		}

		echo 'var frmcurrency=' . json_encode( $frm_vars['currency'] ) . ";\n";
		echo 'if(typeof __FRMCURR == "undefined"){__FRMCURR=frmcurrency;}';
		echo 'else{__FRMCURR=jQuery.extend(true,{},__FRMCURR,frmcurrency);}';
	}

	public static function load_input_mask_js() {
		global $frm_input_masks;

		if ( ! $frm_input_masks ) {
			return;
		}

		$masks = array();

		foreach ( (array) $frm_input_masks as $f_key => $mask ) {
			if ( ! $mask ) {
				continue;
			}

			if ( $mask !== true ) {
				// This isn't used in the plugin, but is here for those using the mask filter
				$masks[] = array(
					'trigger' => is_numeric( $f_key ) ? 'input[name="item_meta[' . $f_key . ']"]' : '#field_' . $f_key,
					'mask'    => $mask,
				);
			}
			unset( $f_key, $mask );
		}

		if ( $masks ) {
			echo '__frmMasks=' . json_encode( $masks ) . ';';
		}
	}

	/**
	 * @return array
	 */
	public static function get_default_opts() {
		$frmpro_settings = FrmProAppHelper::get_settings();

		$settings = array(
			'edit_value'                  => $frmpro_settings->update_value,
			'edit_msg'                    => $frmpro_settings->edit_msg,
			'edit_action'                 => 'message',
			'edit_url'                    => '',
			'edit_page_id'                => 0,
			'logged_in'                   => 0,
			'logged_in_role'              => '',
			'editable'                    => 0,
			'save_draft'                  => 0,
			'edit_draft_role'             => '',
			'draft_msg'                   => __( 'Your draft has been saved.', 'formidable-pro' ),
			'editable_role'               => '',
			'open_editable_role'          => '-1',
			'copy'                        => 0,
			'single_entry'                => 0,
			'single_entry_type'           => 'user',
			'single_entry_limit'          => 1,
			// "forever", or a time period unit like "day" that is combined with the interval count.
			'single_entry_interval'       => 'forever',
			'single_entry_interval_count' => 1,
			'unique_email_id'             => 0,
			'success_page_id'             => '',
			'success_url'                 => '',
			'ajax_submit'                 => 0,
			'cookie_expiration'           => 720,
			'draft_label'                 => __( 'Save Draft', 'formidable-pro' ),
			'transition'                  => '',
			'submit_align'                => '',
			'submit_conditions'           => array(
				'show_hide'       => 'show',
				'any_all'         => 'all',
				'hide_field'      => array(),
				'hide_opt'        => array(),
				'hide_field_cond' => array(),
			),
			'open_status'                 => '',
			'closed_msg'                  => '<p>' . esc_html__( 'This form is currently closed for submissions.', 'formidable-pro' ) . '</p>',
			'open_date'                   => current_time( 'Y-m-d H:i' ),
			'close_date'                  => '',
			'max_entries'                 => '',
			'protect_files'               => 0,
			'upload_captcha'              => 0,
			'noindex_files'               => 0,
			'rootline'                    => '',
			'pagination_position'         => '',
			'rootline_titles_on'          => 0,
			'rootline_titles'             => array(),
			'rootline_lines_off'          => 0,
			'rootline_numbers_off'        => 0,
			'auto_delete_entries'         => 0,
			'auto_delete_days'            => FrmProAutoDeleteEntriesController::DEFAULT_DAYS,
		);

		/**
		 * @since 5.0.15
		 */
		return apply_filters( 'frm_pro_default_form_settings', $settings );
	}

	/**
	 * @param array $post_categories
	 */
	public static function get_taxonomy_count( $taxonomy, $post_categories, $tax_count = 0 ) {
		if ( isset( $post_categories[ $taxonomy . $tax_count ] ) ) {
			++$tax_count;
			$tax_count = self::get_taxonomy_count( $taxonomy, $post_categories, $tax_count );
		}
		return $tax_count;
	}

	/**
	 * @since 2.0.8
	 *
	 * @param array $errors
	 * @param array $values
	 */
	public static function can_submit_form_now( $errors, $values ) {
		global $frm_vars;

		$errors           = FrmProSliderValidationController::validate_entry( $errors, $values );
		$form             = FrmForm::getOne( $values['form_id'] );
		$params           = isset( $frm_vars['form_params'] ) && is_array( $frm_vars['form_params'] ) && isset( $frm_vars['form_params'][ $values['form_id'] ] ) ? $frm_vars['form_params'][ $values['form_id'] ] : FrmForm::get_params( $values['form_id'] );
		$values['action'] = $params['action'];

		if ( self::visitor_already_submitted( $form, $errors ) || self::check_if_form_is_closed_and_cannot_be_submitted( $form, $errors ) ) {
			self::stop_form_submit();
			return $errors;
		}

		if ( $params['action'] !== 'create' ) {
			if ( self::has_another_page( $values['form_id'] ) ) {
				self::stop_submit_if_more_pages( $values, $errors );
			}

			return $errors;
		}

		if ( self::has_another_page( $values['form_id'] ) ) {
			self::stop_submit_if_more_pages( $values, $errors );
		} elseif ( self::user_allowed_one_editable_entry( $form, $errors ) ) {
			self::stop_form_submit();
		}

		return $errors;
	}

	/**
	 * @since 3.04
	 *
	 * @param object $form
	 * @param array $errors
	 *
	 * @return bool and $errors by reference
	 */
	public static function visitor_already_submitted( $form, &$errors ) {
		$has_error = false;

		if ( empty( $form->options['single_entry'] ) || self::user_can_submit_form( $form ) ) {
			return $has_error;
		}

		$errors['single_entry'] = FrmProFormEntryLimitHelper::get_single_entry_limit_message( $form->options );

		return true;
	}

	/**
	 * @since 3.04
	 *
	 * @param object $form
	 * @param array $errors
	 *
	 * @return bool and $errors by reference
	 */
	private static function user_allowed_one_editable_entry( $form, &$errors ) {
		$has_error          = false;
		$user_ID            = get_current_user_id();
		$user_limited_entry = $user_ID && FrmProFormEntryLimitHelper::limits_to_one_editable_user_entry( $form ) && ! FrmAppHelper::is_admin();

		if ( ! $user_limited_entry ) {
			return $has_error;
		}

		$entry_id = FrmDb::get_var(
			'frm_items',
			array(
				'user_id'  => $user_ID,
				'form_id'  => $form->id,
				'is_draft' => FrmEntriesHelper::SUBMITTED_ENTRY_STATUS,
			)
		);

		if ( ! $entry_id ) {
			return $has_error;
		}

		$frmpro_settings        = FrmProAppHelper::get_settings();
		$errors['single_entry'] = $frmpro_settings->already_submitted;

		return true;
	}

	/**
	 * Check if a form is closed and cannot be submitted.
	 * Some users are allowed to submit closed forms from the back end when editing entries.
	 *
	 * @since 3.04
	 *
	 * @param object $form
	 * @param array  $errors passed by reference, updated if the form cannot be submitted.
	 *
	 * @return bool true if the form is closed and cannot be submitted.
	 */
	private static function check_if_form_is_closed_and_cannot_be_submitted( $form, &$errors ) {
		if ( ! self::logged_in_user_can_submit_closed_form() && ! FrmProForm::is_open( $form ) ) {
			$errors['open_status'] = do_shortcode( $form->options['closed_msg'] );
			return true;
		}

		return false;
	}

	/**
	 * Check if the logged in user is editing an entry from the back end.
	 *
	 * @return bool
	 */
	private static function logged_in_user_can_submit_closed_form() {
		$can_submit = false;
		$id         = FrmAppHelper::get_param( 'id', '', 'post', 'absint' );
		$action     = FrmAppHelper::get_param( 'frm_action', '', 'post', 'sanitize_key' );

		if ( ! $id || 'update' !== $action ) {
			return $can_submit;
		}

		if ( current_user_can( 'frm_edit_entries' ) ) {
			$can_submit = true;
		} else {
			$entry = FrmEntry::getOne( $id );

			if ( $entry && ! empty( $entry->is_draft ) && ! FrmProEntry::is_spam( $entry ) ) {
				$can_submit = true;
			}
		}

		return $can_submit;
	}

	/**
	 * @since 2.0.8
	 *
	 * @param array $values
	 * @param array $errors
	 *
	 * @return void
	 */
	public static function stop_submit_if_more_pages( $values, &$errors ) {
		if ( self::going_to_prev( $values['form_id'] ) ) {
			$errors = array();
			self::stop_form_submit();
		} elseif ( $values['action'] === 'create' ) {
			self::stop_form_submit();
		}
	}

	/**
	 * @since 2.0.8
	 */
	public static function stop_form_submit() {
		add_filter( 'frm_continue_to_create', '__return_false' );
	}

	/**
	 * @since 2.0.8
	 *
	 * @param stdClass $form
	 *
	 * @return bool
	 */
	public static function user_can_submit_form( $form ) {
		if ( $form->logged_in && ! is_user_logged_in() ) {
			return false;
		}

		$admin_entry = FrmAppHelper::is_admin();

		if ( $admin_entry && current_user_can( 'frm_create_entries' ) ) {
			return true;
		}

		if ( ( self::check_single_entry_type( $form->options, 'user' ) || ! empty( $form->options['save_draft'] ) ) && self::logged_in_user_has_already_submitted_form( $form ) ) {
			return false;
		}

		if ( ! $admin_entry ) {
			if ( self::check_single_entry_type( $form->options, 'ip' ) && self::ip_single_entry_limit_reached( $form ) ) {
				return false;
			}

			if ( self::check_single_entry_type( $form->options, 'cookie' ) && self::cookie_single_entry_limit_reached( $form ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @since 6.8.3
	 *
	 * @param stdClass $form
	 *
	 * @return bool
	 */
	private static function logged_in_user_has_already_submitted_form( $form ) {
		$user_ID = get_current_user_id();

		if ( ! $user_ID ) {
			return false;
		}

		global $frm_vars;
		$params = isset( $frm_vars['form_params'] ) && is_array( $frm_vars['form_params'] ) && isset( $frm_vars['form_params'][ $form->id ] ) ? $frm_vars['form_params'][ $form->id ] : FrmForm::get_params( $form->id );
		$action = $params['action'];

		if ( self::check_single_entry_type( $form->options, 'user' ) && ! FrmProFormEntryLimitHelper::is_default_single_entry_limit( $form->options ) ) {
			// Editing an existing entry does not add to the count, so only block new entries.
			return in_array( $action, array( 'new', 'create' ), true ) && FrmProFormEntryLimitHelper::single_entry_limit_reached( $form, array( 'user_id' => $user_ID ) );
		}

		$is_draft = ! self::check_single_entry_type( $form->options, 'user' );
		$meta     = FrmProEntriesHelper::check_for_user_entry( $user_ID, $form, $is_draft );

		if ( 'create' !== $action && ! $is_draft && $meta && ( $form->editable || FrmDb::get_var( 'frm_items', array( 'id' => reset( $meta ) ), 'is_draft' ) ) ) {
			$meta = false;
		}

		return (bool) $meta;
	}

	/**
	 * @since 7.0
	 *
	 * @param stdClass $form
	 *
	 * @return bool
	 */
	private static function ip_single_entry_limit_reached( $form ) {
		if ( FrmProFormEntryLimitHelper::is_default_single_entry_limit( $form->options ) ) {
			return self::entry_for_ip_already_exists( $form->id );
		}

		return FrmProFormEntryLimitHelper::single_entry_limit_reached( $form, array( 'ip' => FrmAppHelper::get_ip_address() ) );
	}

	/**
	 * @since 7.0
	 *
	 * @param stdClass $form
	 *
	 * @return bool
	 */
	private static function cookie_single_entry_limit_reached( $form ) {
		if ( FrmProFormEntryLimitHelper::is_default_single_entry_limit( $form->options ) ) {
			return isset( $_COOKIE[ FrmProFormEntryLimitHelper::get_single_entry_cookie_name( $form->id ) ] );
		}

		return count( FrmProFormEntryLimitHelper::get_single_entry_cookie_records( $form ) ) >= FrmProFormEntryLimitHelper::get_single_entry_limit( $form->options );
	}

	/**
	 * @since 6.8.3
	 *
	 * @param int|string $form_id
	 *
	 * @return bool
	 */
	private static function entry_for_ip_already_exists( $form_id ) {
		$prev_entry = FrmEntry::getAll(
			array(
				'it.form_id' => $form_id,
				'it.ip'      => FrmAppHelper::get_ip_address(),
			),
			'',
			1
		);
		return (bool) $prev_entry;
	}

	/**
	 * @since 2.3
	 *
	 * @param int|string $form_id
	 */
	public static function get_the_page_number( $form_id ) {
		$page_num = 1;

		if ( self::going_to_prev( $form_id ) ) {
			self::prev_page_num( $form_id, $page_num );
		} elseif ( self::going_to_next( $form_id ) ) {
			self::next_page_num( $form_id, $page_num );
		}

		return $page_num;
	}

	/**
	 * @since 2.3
	 *
	 * @param int|string $form_id
	 * @param int        $page_num
	 *
	 * @return void
	 */
	private static function next_page_num( $form_id, &$page_num ) {
		$next_page = FrmAppHelper::get_post_param( 'frm_page_order_' . $form_id, 0, 'absint' );

		if ( ! $next_page ) {
			return;
		}

		$page_breaks = FrmField::get_all_types_in_form( $form_id, 'break' );

		foreach ( $page_breaks as $page_break ) {
			++$page_num;

			if ( $page_break->field_order >= $next_page ) {
				break;
			}
		}
	}

	/**
	 * @since 2.3
	 *
	 * @param int|string $form_id
	 * @param int        $page_num
	 *
	 * @return void
	 */
	private static function prev_page_num( $form_id, &$page_num ) {
		$next_page = FrmAppHelper::get_post_param( 'frm_next_page', 0, 'absint' );

		if ( ! $next_page ) {
			return;
		}

		$page_breaks = FrmField::get_all_types_in_form( $form_id, 'break' );
		$page_num    = count( $page_breaks );
		$page_breaks = array_reverse( $page_breaks );

		foreach ( $page_breaks as $page_break ) {
			if ( $page_break->field_order <= $next_page ) {
				break;
			}
			--$page_num;
		}
	}

	/**
	 * @since 2.0.8
	 *
	 * @param int|string $form_id
	 */
	public static function has_another_page( $form_id ) {
		if ( ! self::saving_draft() ) {
			return self::going_to_prev( $form_id ) ? true : self::going_to_next( $form_id );
		}

		return false;
	}

	/**
	 * @param int|string $form_id
	 *
	 * @return bool
	 */
	public static function going_to_prev( $form_id ) {
		$next_page = FrmAppHelper::get_post_param( 'frm_next_page', 0, 'absint' );

		if ( $next_page ) {
			$prev_page = FrmAppHelper::get_post_param( 'frm_page_order_' . $form_id, 0, 'absint' );

			if ( ! $prev_page || ( $next_page < $prev_page ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @since 2.0.8
	 *
	 * @param int|string $form_id
	 *
	 * @return bool
	 */
	public static function going_to_next( $form_id ) {
		$next_page  = FrmAppHelper::get_post_param( 'frm_page_order_' . $form_id, 0, 'absint' );
		$more_pages = false;

		if ( ! $next_page ) {
			return $more_pages;
		}

		$more_pages                 = true;
		$page_breaks                = FrmField::get_all_types_in_form( $form_id, 'break' );
		$previous_page              = new stdClass();
		$previous_page->field_order = 0;

		foreach ( $page_breaks as $page_break ) {
			if ( $page_break->field_order >= $next_page ) {
				$current_page = apply_filters( 'frm_get_current_page', $previous_page, $page_breaks, false );

				if ( ! is_object( $current_page ) && $current_page == -1 ) {
					unset( $_POST[ 'frm_page_order_' . $form_id ] );
					$more_pages = false;
				}
				break;
			}

			$previous_page = $page_break;
		}

		return $more_pages;
	}

	public static function get_prev_button( $form, $class = '' ) {
		$html = '[if back_button]<input type="submit" value="[back_label]" name="frm_prev_page" formnovalidate="formnovalidate" class="frm_prev_page ' . esc_attr( $class ) . '" [back_hook] />[/if back_button]';
		return self::get_draft_button( $form, $class, $html, 'back_button' );
	}

	/**
	 * Check if this entry is currently being saved as a draft
	 *
	 * @return bool
	 */
	public static function saving_draft() {
		$saving_draft = FrmAppHelper::get_post_param( 'frm_saving_draft', '', 'sanitize_title' );

		/**
		 * Apply filter to saving draft param condition in order to modify is_user_logged_in() check.
		 *
		 * @since 6.8
		 *
		 * @param bool $allowed_condition Bool true when condition met.
		 *
		 * @return bool
		 */
		$allowed_condition = (bool) apply_filters( 'frm_saving_draft', is_user_logged_in() );

		return FrmProEntry::is_draft_status( $saving_draft ) && $allowed_condition;
	}

	/**
	 * @param string       $message
	 * @param stdClass     $form
	 * @param false|object $record
	 *
	 * @return void
	 */
	public static function save_draft_msg( &$message, $form, $record = false ) {
		if ( ! self::saving_draft() ) {
			return;
		}

		$message = $form->options['draft_msg'] ?? __( 'Your draft has been saved.', 'formidable-pro' );
	}

	/**
	 * @param object $form
	 * @param string $class
	 * @param string $html
	 * @param string $button_type
	 *
	 * @return string
	 */
	public static function get_draft_button( $form, $class = '', $html = '', $button_type = 'save_draft' ) {
		if ( ! $html ) {
			$html = '[if save_draft]<input type="submit" value="[draft_label]" name="frm_save_draft" formnovalidate="formnovalidate" class="frm_save_draft ' . esc_attr( $class ) . '" [draft_hook] />[/if save_draft]';
		}

		$html = FrmProFormsController::replace_shortcodes( $html, $form );

		if ( str_contains( $html, '[if ' . $button_type . ']' ) ) {
			return preg_replace( '/(\[if\s+' . $button_type . '\])(.*?)(\[\/if\s+' . $button_type . '\])/mis', '', $html );
		}

		return $html;
	}

	/**
	 * Check if we're on the final page of a given form
	 *
	 * @since 2.03.07
	 *
	 * @param int|string $form_id
	 *
	 * @return bool
	 */
	public static function is_final_page( $form_id ) {
		global $frm_vars;
		return ! isset( $frm_vars['next_page'][ $form_id ] );
	}

	/**
	 * @since 6.34 Function moved from FrmProEntriesHelper to here.
	 *
	 * @param int $form_id
	 *
	 * @return array
	 */
	public static function get_searchable_form_ids( $form_id ) {
		return array_merge(
			array( $form_id ),
			self::get_embedded_form_ids( $form_id ),
			self::get_repeater_form_ids( $form_id )
		);
	}

	/**
	 * Add a class to the form's Submit button
	 *
	 * @since 2.03.07
	 *
	 * @param array $classes
	 * @param stdClass $form
	 *
	 * @return array
	 */
	public static function add_submit_button_class( $classes, $form ) {
		if ( self::is_final_page( $form->id ) ) {
			$classes[] = 'frm_final_submit';
		}

		return $classes;
	}

	public static function get_draft_link( $form ) {
		return self::get_draft_button( $form, '', FrmFormsHelper::get_draft_link() );
	}

	/**
	 * Gets HTML of start over button.
	 *
	 * @since 5.3.1
	 *
	 * @param object $form Form object.
	 *
	 * @return string
	 */
	public static function get_start_over_html( $form ) {
		return self::get_draft_button( $form, '', FrmFormsHelper::get_start_over_shortcode(), 'start_over' );
	}

	/**
	 * @param array $field
	 *
	 * @return bool
	 */
	public static function is_show_data_field( $field ) {
		return $field['type'] === 'data' && ( $field['data_type'] == '' || $field['data_type'] === 'data' );
	}

	/**
	 * @param string     $type
	 * @param int|string $form_id
	 * @param bool       $single
	 */
	public static function has_field( $type, $form_id, $single = true ) {
		if ( ! $single ) {
			return FrmField::get_all_types_in_form( $form_id, $type );
		}

		$included = FrmDb::get_var(
			'frm_fields',
			array(
				'form_id' => $form_id,
				'type'    => $type,
			)
		);

		return $included ? FrmField::getOne( $included ) : $included;
	}

	/**
	 * @since 2.0
	 *
	 * @param int|string $form_id
	 * @param bool       $single
	 *
	 * @return array Repeatable section fields.
	 */
	public static function has_repeat_field( $form_id, $single = true ) {
		$fields = self::has_field( 'divider', $form_id, $single );

		if ( ! $fields ) {
			return $fields;
		}

		$repeat_fields = array();

		foreach ( $fields as $field ) {
			if ( FrmField::is_repeating_field( $field ) ) {
				$repeat_fields[] = $field;
			}
		}

		return $repeat_fields;
	}

	/**
	 * @since 2.0.8
	 *
	 * @param array $atts - includes form_id, setting_name, and expected_setting
	 *
	 * @return bool
	 */
	public static function has_form_setting( $atts ) {
		$form = FrmForm::getOne( $atts['form_id'] );
		return isset( $form->options[ $atts['setting_name'] ] ) && $form->options[ $atts['setting_name'] ] == $atts['expected_setting'];
	}

	/**
	 * @param string $form
	 *
	 * @return string
	 */
	public static function post_type( $form ) {
		$form_id = is_numeric( $form ) ? $form : (array) $form['id'];

		$action = FrmFormAction::get_action_for_form( $form_id, 'wppost' );
		$action = reset( $action );

		return ! $action || ! isset( $action->post_content['post_type'] ) ? 'post' : $action->post_content['post_type'];
	}

	/**
	 * Require Ajax submission when a form is edited inline
	 *
	 * @since 2.03.02
	 *
	 * @param object $form
	 *
	 * @return object
	 */
	public static function prepare_inline_edit_form( $form ) {
		global $frm_vars;

		if ( ! empty( $frm_vars['inplace_edit'] ) ) {
			$form->options['ajax_submit'] = '1';
		}

		return $form;
	}

	/**
	 * @param int $form_id
	 */
	public static function maybe_init_antispam( $form_id ) {
		FrmAntiSpam::maybe_init( $form_id );
	}

	/**
	 * @param int $form_id
	 */
	public static function maybe_echo_antispam_token( $form_id ) {
		FrmAntiSpam::maybe_echo_token( $form_id );
	}

	/**
	 * Gets form option.
	 *
	 * @since 6.9
	 *
	 * @param int|object|string $form    Form ID, key or object.
	 * @param string            $option  Option name.
	 * @param mixed             $default Default value.
	 *
	 * @return mixed
	 */
	public static function get_form_option( $form, $option, $default = '' ) {
		FrmForm::maybe_get_form( $form );
		return FrmForm::get_option( compact( 'form', 'option', 'default' ) );
	}

	/**
	 * Check to see if a specific single entry type setting is checked.
	 *
	 * @since 6.8.3
	 *
	 * @param array  $options The form options column value deserialized as an associative array.
	 * @param string $type
	 *
	 * @return bool
	 */
	public static function check_single_entry_type( $options, $type ) {
		if ( empty( $options['single_entry'] ) ) {
			return false;
		}

		if ( ! isset( $options['single_entry_type'] ) ) {
			return false;
		}

		if ( is_string( $options['single_entry_type'] ) ) {
			// Legacy format is string. Now the dropdown is multi-select and uses an array.
			return $type === $options['single_entry_type'];
		}

		return in_array( $type, $options['single_entry_type'], true );
	}

	/**
	 * Prints hidden input.
	 *
	 * @since 6.9.1
	 *
	 * @param string $name  Input name.
	 * @param string $value Input value.
	 */
	private static function print_hidden_input( $name, $value ) {
		printf(
			'<input type="hidden" name="%1$s" value="%2$s" />',
			esc_attr( $name ),
			esc_attr( $value )
		);
	}

	/**
	 * Converts array to hidden inputs and prints them.
	 *
	 * @since 6.9.1
	 *
	 * @param array  $data      Array data.
	 * @param string $base_name Base name.
	 */
	public static function array_to_hidden_inputs( $data, $base_name ) {
		foreach ( $data as $key => $value ) {
			$name = $base_name . '[' . $key . ']';

			if ( is_array( $value ) ) {
				self::array_to_hidden_inputs( $value, $name );
			} else {
				self::print_hidden_input( $name, $value );
			}
		}
	}

	/**
	 * @since 6.28
	 *
	 * @param array $fields
	 *
	 * @return bool
	 */
	public static function should_show_disable_on_choice_limit_setting( $fields ) {
		foreach ( $fields as $field ) {
			if ( in_array( $field['type'], array( 'checkbox', 'radio', 'select' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Returns the form name or the no title text if the form name is empty.
	 *
	 * @since 6.32
	 *
	 * @param array|stdClass $form   The form data.
	 * @param int            $length The form name length to truncate to.
	 *
	 * @return string
	 */
	public static function get_form_name( $form, $length = 0 ) {
		if ( is_callable( 'FrmFormsHelper::get_form_name' ) ) {
			return FrmFormsHelper::get_form_name( $form, $length );
		}

		// Note: The logic here could be deleted once the lite version has been around long enough after release.
		$form_name = is_object( $form ) ? $form->name : $form['name'];

		if ( '' === $form_name || null === $form_name ) {
			return FrmFormsHelper::get_no_title_text();
		}

		if ( ! $length ) {
			return $form_name;
		}

		return FrmAppHelper::truncate( $form_name, $length );
	}

	/**
	 * Check if Lite has been updated to support AJAX Submit (v6.2+).
	 *
	 * @since 6.2
	 * @deprecated 6.20
	 *
	 * @return bool
	 */
	public static function lite_supports_ajax_submit() {
		_deprecated_function( __METHOD__, '6.20' );
		return true;
	}

	/**
	 * Checks if the form is rendered inside a block editor or page builder preview.
	 *
	 * @since 6.29
	 *
	 * @return bool
	 */
	public static function is_block_or_page_builder_preview() {
		return is_callable( 'FrmFormsHelper::is_block_or_page_builder_preview' ) && FrmFormsHelper::is_block_or_page_builder_preview();
	}
}
