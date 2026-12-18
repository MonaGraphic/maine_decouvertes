<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * @since 2.02.13
 */
class FrmProConditionalLogicController {

	/**
	 * Get the comparisons offered when a condition checks a File Upload field. They are saved
	 * as "!=" and "==" with an empty value, so they read as "is not empty" and "is empty".
	 *
	 * @since 7.1
	 *
	 * @return array<string, string> Labels keyed by the saved operator.
	 */
	public static function get_file_operator_options() {
		return array(
			'!=' => __( 'has a file', 'formidable-pro' ),
			'==' => __( 'has no file', 'formidable-pro' ),
		);
	}

	/**
	 * Check a File Upload condition, like "has a file".
	 *
	 * @since 7.1
	 *
	 * @param bool   $has_file    True when the File Upload field has at least one file.
	 * @param string $operator    The comparison operator. "!=" is "has a file" and "==" is "has no file".
	 * @param mixed  $logic_value The value from the condition's "hide_opt" setting. Empty for a File Upload condition.
	 *
	 * @return bool|null Whether the condition is met, or null when it is not a File Upload condition.
	 */
	public static function file_condition_is_met( $has_file, $operator, $logic_value ) {
		if ( ! is_string( $logic_value ) || '' !== trim( $logic_value ) || ! in_array( $operator, array( '==', '!=' ), true ) ) {
			return null;
		}

		return '!=' === $operator ? $has_file : ! $has_file;
	}

	/**
	 * Check if a File Upload field value includes at least one file id.
	 *
	 * @since 7.1
	 *
	 * @param mixed $value A file id, a list of file ids, or an empty value.
	 *
	 * @return bool
	 */
	public static function file_value_has_file( $value ) {
		if ( is_string( $value ) ) {
			FrmAppHelper::unserialize_or_decode( $value );
		}

		return array() !== array_filter( (array) $value );
	}

	/**
	 * Get comparison operators offered by conditional logic add-ons.
	 *
	 * @since 7.1
	 *
	 * @param array  $options Native operator labels.
	 * @param string $type    Field or action conditions.
	 *
	 * @return array
	 */
	public static function get_operator_options( $options, $type ) {
		/**
		 * Filters the comparison operators offered in a condition row.
		 *
		 * @since 7.1
		 *
		 * @param array<string, string> $options Operator labels keyed by the saved operator, like "==".
		 * @param string                $type    "field" for field and submit button logic, "action" for form action logic.
		 */
		$filtered = apply_filters( 'frm_conditional_logic_operator_options', $options, $type );

		return is_array( $filtered ) ? $filtered : $options;
	}

	/**
	 * Check if a given field should be present in another field's logic options
	 *
	 * @since 2.02.13
	 *
	 * @param array  $current_field The current field being displayed for editing
	 * @param object $logic_field   The logic field
	 * @param bool   $prefiltered   Pass bool to avoid some filter type checks that have already been applied.
	 *
	 * @return bool
	 */
	public static function is_field_present_in_logic_options( $current_field, $logic_field, $prefiltered = false ) {
		$present = true;

		if ( $logic_field->id == $current_field['id'] ) {
			$present = false;
		} else {
			if ( ! $prefiltered ) {
				if ( FrmField::is_no_save_field( $logic_field->type ) ) {
					$present = false;
				} elseif ( 'credit_card' === $logic_field->type ) {
					$present = false;
				} elseif ( FrmProField::is_list_field( $logic_field ) ) {
					$present = false;
				}
			}

			if ( $present && 'range' === $logic_field->type && FrmField::get_option( $logic_field, 'is_range_slider' ) ) {
				$present = false;
			}

			if ( $present ) {
				$parent_form_id = $current_field['parent_form_id'] ?? '0';

				if ( $logic_field->form_id != $current_field['form_id'] && $logic_field->form_id != $parent_form_id ) {
					$present = false;
				} else {
					$in_section_id = $logic_field->field_options['in_section'] ?? '0';

					if ( $in_section_id == $current_field['id'] ) {
						$present = false;
					}
				}
			}
		}

		/**
		 * Allows excluding fields in the conditional logic options.
		 *
		 * @since 5.0
		 *
		 * @param bool  $present Is `true` if field is present in the conditional logic options.
		 * @param array $args    The arguments. Contains `$current_field` and `$logic_field`.
		 */
		return (bool) apply_filters( 'frm_is_field_present_in_logic_options', $present, compact( 'current_field', 'logic_field' ) );
	}

	/**
	 * Callbacks on `frm_is_field_present_in_logic_options` that are known to only exclude
	 * by the candidate field's own type, or by a same-container relationship (a section or
	 * a Likert row) that the browser already excludes on its own — see
	 * should_defer_logic_options(). Identified as `Class::method`, matching how each is
	 * registered (a string for Pro's own callback, a `array( 'Class', 'method' )` pair for
	 * Surveys' callbacks — normalized by callback_identifier()).
	 *
	 * @since 7.0
	 */
	const KNOWN_SAFE_LOGIC_OPTION_FILTER_CALLBACKS = array(
		'FrmProVirtualFieldController::exclude_virtual_from_logic',
		'FrmSurveys\controllers\LikertController::exclude_from_logic_options',
		'FrmSurveys\controllers\RankingController::exclude_from_logic_options',
	);

	/**
	 * Whether a condition row can defer rendering its full trigger-field option list to
	 * the browser instead of the server rendering it for every row. The eligible list is
	 * the same for every row in the form (minus the row's own field and its section or
	 * Likert-row mates, which the browser can exclude on its own), so it only needs to be
	 * built once.
	 *
	 * Disabled whenever a site adds anything other than the known-safe callbacks above to
	 * the `frm_is_field_present_in_logic_options` filter, since an arbitrary custom
	 * exclusion can't be replicated in the browser.
	 *
	 * @since 7.0
	 *
	 * @return bool
	 */
	public static function should_defer_logic_options() {
		global $wp_filter;

		if ( empty( $wp_filter['frm_is_field_present_in_logic_options'] ) ) {
			return true;
		}

		foreach ( $wp_filter['frm_is_field_present_in_logic_options']->callbacks as $callbacks_at_priority ) {
			foreach ( $callbacks_at_priority as $registered_callback ) {
				$identifier = self::callback_identifier( $registered_callback['function'] );

				if ( ! in_array( $identifier, self::KNOWN_SAFE_LOGIC_OPTION_FILTER_CALLBACKS, true ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Normalize a registered callback to a `Class::method` string for comparison against
	 * KNOWN_SAFE_LOGIC_OPTION_FILTER_CALLBACKS. Returns an empty string for a callback
	 * shape that can't be identified this way (a closure, for example), which correctly
	 * never matches the allowlist.
	 *
	 * @since 7.0
	 *
	 * @param callable $callback
	 *
	 * @return string
	 */
	private static function callback_identifier( $callback ) {
		if ( is_string( $callback ) ) {
			return $callback;
		}

		if ( is_array( $callback ) && 2 === count( $callback ) ) {
			$class_or_object = $callback[0];
			$class_name      = is_object( $class_or_object ) ? get_class( $class_or_object ) : $class_or_object;

			return $class_name . '::' . $callback[1];
		}

		return '';
	}

	/**
	 * Localize the eligible conditional-logic trigger fields for this form once per page
	 * load, so the JS builder can hydrate each condition row's dropdown on first use
	 * instead of the server rendering the full field list for every row.
	 *
	 * @since 7.0
	 *
	 * @param array $form_array Processed form array. Includes 'id' and 'fields' (raw field objects).
	 *
	 * @return void
	 */
	public static function maybe_localize_fields_for_js( $form_array ) {
		if ( ! self::should_defer_logic_options() || empty( $form_array['fields'] ) ) {
			return;
		}

		// Localize regardless of whether the form already has conditional logic configured.
		// A form with none yet is exactly the case where "Add Condition" is clicked for the
		// first time this page load, and that first click still needs this list to hydrate
		// its dropdown from.
		$fields    = FrmProConditionalLogicOptionData::get_all_fields_for_form( $form_array['id'] );
		$js_fields = array();

		foreach ( $fields as $field ) {
			$js_fields[] = array(
				'id'         => (int) $field->id,
				'name'       => $field->name,
				'inSection'  => (int) ( $field->field_options['in_section'] ?? 0 ),
				'likertId'   => (int) ( $field->field_options['likert_id'] ?? 0 ),
				'wholeField' => self::offers_whole_field_logic_option( $field ),
				'subFields'  => self::get_logic_sub_fields_for_js( $field ),
			);
		}

		wp_add_inline_script(
			'formidable_admin',
			'window.frmConditionalLogicFields = ' . wp_json_encode( $js_fields ) . ';',
			'after'
		);
	}

	/**
	 * Marks a field's builder container with its conditional-logic trigger-option
	 * eligibility and grouping context, so the browser can add a freshly inserted field
	 * straight into `window.frmConditionalLogicFields` (see logicRow.js) without
	 * duplicating the PHP eligibility rules in JS. Fired for every field render, including
	 * a brand new field added via drag-and-drop or the "+" button.
	 *
	 * @since 7.0
	 *
	 * @param array $attributes Extra container attributes, keyed by attribute name.
	 * @param array $field      The field being rendered.
	 *
	 * @return array
	 */
	public static function add_logic_field_data_attributes( $attributes, $field ) {
		if ( ! self::should_defer_logic_options() ) {
			return $attributes;
		}

		$form_id        = $field['parent_form_id'] ?? $field['form_id'];
		$eligible_field = FrmProConditionalLogicOptionData::get_field( $form_id, $field['id'] );

		if ( ! $eligible_field ) {
			return $attributes;
		}

		$attributes['data-frm-logic-field']       = '1';
		$attributes['data-frm-logic-in-section']  = (int) ( $eligible_field->field_options['in_section'] ?? 0 );
		$attributes['data-frm-logic-likert-id']   = (int) ( $eligible_field->field_options['likert_id'] ?? 0 );
		$attributes['data-frm-logic-whole-field'] = self::offers_whole_field_logic_option( $eligible_field ) ? '1' : '0';
		$attributes['data-frm-logic-sub-fields']  = wp_json_encode( self::get_logic_sub_fields_for_js( $eligible_field ) );

		return $attributes;
	}

	/**
	 * Whether a trigger field is offered as a whole-field conditional logic option.
	 * Address has no sensible whole-field meaning ("any part matches" is confusing when
	 * city, state and zip aren't interchangeable), so only its sub fields are offered.
	 * Name keeps its whole-field option, since it flattens to a full name (see
	 * FrmProFieldsHelper::get_observed_logic_value()).
	 *
	 * @since 7.0
	 *
	 * @param stdClass $logic_field The candidate trigger field.
	 *
	 * @return bool
	 */
	public static function offers_whole_field_logic_option( $logic_field ) {
		return 'address' !== $logic_field->type;
	}

	/**
	 * The name to show for a trigger field in a condition row. A field without a label
	 * still needs visible text, or it can't be told apart or shown as selected.
	 *
	 * @since 7.2
	 *
	 * @param stdClass $logic_field The trigger field.
	 *
	 * @return string
	 */
	public static function get_logic_field_name( $logic_field ) {
		if ( '' !== trim( (string) $logic_field->name ) ) {
			return $logic_field->name;
		}

		return __( '(no label)', 'formidable' ) . ' ID ' . $logic_field->id;
	}

	/**
	 * Get the sub fields of a combo field (e.g. Address's State, Name's Last) that can each be
	 * selected as a conditional logic trigger, stored as "{field_id}_{sub_field_key}".
	 *
	 * Not every combo-like field object extends FrmFieldCombo (formidable-pro's
	 * FrmProFieldAddress predates that refactor), so this checks for the method directly
	 * rather than FrmField::is_combo_field(), which drives unrelated behavior elsewhere
	 * (like CSV export column headings).
	 *
	 * @since 7.0
	 *
	 * @param stdClass $logic_field The candidate trigger field.
	 *
	 * @return array<string, string> Sub field labels, keyed by sub field key.
	 */
	public static function get_logic_sub_fields( $logic_field ) {
		$field_obj = FrmFieldFactory::get_field_object( $logic_field );

		if ( ! method_exists( $field_obj, 'get_sub_fields' ) ) {
			return array();
		}

		return wp_list_pluck( $field_obj->get_sub_fields(), 'label' );
	}

	/**
	 * Sub fields in the list shape the browser-side logic option hydration expects (see
	 * getLogicFieldOptions() in logicRow.js).
	 *
	 * @since 7.0
	 *
	 * @param stdClass $logic_field The candidate trigger field.
	 *
	 * @return array<int, array{key: string, label: string}>
	 */
	private static function get_logic_sub_fields_for_js( $logic_field ) {
		$sub_fields = array();

		foreach ( self::get_logic_sub_fields( $logic_field ) as $key => $label ) {
			$sub_fields[] = array(
				'key'   => (string) $key,
				'label' => $label,
			);
		}

		return $sub_fields;
	}

	/**
	 * Whether the installed Lite checks the `frm_should_add_logic_row_in_lite` JS filter
	 * before binding its own "Add Condition" click handler (see admin.js), instead of
	 * binding it unconditionally. An older Lite binds unconditionally, so Pro's own click
	 * handler (see initLogicRowEventListeners() in logicRow.js) must not also bind, or a
	 * single click would add two rows.
	 *
	 * Detected via `FrmAddonsHelper::is_built_in()`, a method that doesn't exist before the
	 * Lite release this filter shipped in, rather than a version number comparison.
	 *
	 * @since 7.0
	 *
	 * @return bool
	 */
	public static function lite_supports_add_logic_row_filter() {
		return is_callable( 'FrmAddonsHelper::is_built_in' );
	}

	/**
	 * Get show/hide options for field conditional logic.
	 *
	 * @since 6.24
	 *
	 * @param array $field The field array.
	 *
	 * @return array
	 */
	public static function get_show_hide_options( $field ) {
		if ( 'submit' === $field['type'] ) {
			return array(
				'show'    => __( 'Show this button', 'formidable-pro' ),
				'hide'    => __( 'Hide this button', 'formidable-pro' ),
				'enable'  => __( 'Enable this button', 'formidable-pro' ),
				'disable' => __( 'Disable this button', 'formidable-pro' ),
			);
		}

		$options = array(
			'show' => $field['type'] === 'break' ? __( 'Do not skip next page', 'formidable-pro' ) : __( 'Show', 'formidable-pro' ),
			'hide' => $field['type'] === 'break' ? __( 'Skip next page', 'formidable-pro' ) : __( 'Hide', 'formidable-pro' ),
		);

		/**
		 * Filters the available effects for field conditional logic.
		 *
		 * This does not run for the submit button, which has its own fixed effects.
		 * An effect Pro does not know leaves the field visible when its conditions are checked.
		 *
		 * @since 7.1
		 *
		 * @param array<string, string> $options Effect labels keyed by the saved action, like "show".
		 * @param array                 $field   The field being edited.
		 */
		$filtered = apply_filters( 'frm_conditional_logic_effect_options', $options, $field );

		return is_array( $filtered ) ? $filtered : $options;
	}

	/**
	 * Split a stored conditional logic field reference into its base field id and, when it targets
	 * a specific sub field of a combo field (e.g. Address's State, Name's Last), the sub field key.
	 *
	 * Sub field references are stored as "{field_id}_{sub_field_key}", the same convention already
	 * used for combo fields in CSV import/export (see FrmProCSVImportHelper::check_combo_field_export_col()).
	 *
	 * @since 7.0
	 *
	 * @param int|string $logic_field_id
	 *
	 * @return array 0 is the base field id, 1 is the sub field key or false when there isn't one.
	 */
	public static function get_logic_field_id_and_sub_key( $logic_field_id ) {
		if ( is_numeric( $logic_field_id ) ) {
			return array( $logic_field_id, false );
		}

		$parts = explode( '_', (string) $logic_field_id, 2 );

		if ( 2 !== count( $parts ) || ! is_numeric( $parts[0] ) || '' === $parts[1] ) {
			return array( $logic_field_id, false );
		}

		return array( $parts[0], $parts[1] );
	}

	/**
	 * Echo the extra options that add-ons offer in a condition row's field dropdown, besides the form's fields.
	 *
	 * @since 7.1
	 *
	 * @param array  $args     {
	 *
	 *     @type string $type  "field" for field and submit button logic, "action" for form action logic.
	 *     @type array  $field The field the logic belongs to, for field logic.
	 * }
	 *
	 * @param string $selected The saved value of the condition row's field dropdown.
	 *
	 * @return bool True when the saved value is one of the extra options.
	 */
	public static function echo_extra_logic_field_options( $args, $selected ) {
		/**
		 * Filters the extra options in a condition row's field dropdown, so a condition can check
		 * something other than a field.
		 *
		 * @since 7.1
		 *
		 * @param array<string, array<string, string>> $option_groups Option labels keyed by value, in groups keyed by group label.
		 * @param array                                $args          The type of logic, and the field for field logic.
		 */
		$option_groups = apply_filters( 'frm_conditional_logic_source_options', array(), $args );

		if ( ! is_array( $option_groups ) ) {
			return false;
		}

		$found = false;

		foreach ( $option_groups as $group_label => $options ) {
			echo '<optgroup label="' . esc_attr( $group_label ) . '">';

			foreach ( (array) $options as $value => $label ) {
				$is_selected = (string) $value === (string) $selected;
				$found       = $found || $is_selected;

				FrmProHtmlHelper::echo_dropdown_option( $label, $is_selected, array( 'value' => $value ) );
			}

			echo '</optgroup>';
		}

		return $found;
	}

	/**
	 * Let an add-on echo the value input of a condition that does not check a field.
	 *
	 * @since 7.1
	 *
	 * @param string $comparison    The selected comparison, like "==". Empty when the browser does not send the comparison.
	 * @param array  $selector_args The value selector arguments, with "logic_field" set to the saved value of the field dropdown.
	 *
	 * @return bool True when the value input was echoed.
	 */
	public static function echo_custom_value_selector( $comparison, $selector_args ) {
		/**
		 * Allows the value input of a condition row to be echoed another way, for example when the
		 * condition checks something other than a field.
		 *
		 * Echo the input and return true to skip the default value input.
		 *
		 * @since 7.1
		 *
		 * @param bool   $echoed        False until the input has been echoed.
		 * @param string $comparison    The selected comparison, like "==". Empty when the browser does not send the comparison.
		 * @param array  $selector_args The value selector arguments, with "logic_field" and "html_name".
		 */
		return true === apply_filters( 'frm_pre_conditional_logic_value_selector', false, $comparison, $selector_args );
	}

	/**
	 * Get the outcome of a condition that can be checked once, before any field values are known.
	 *
	 * @since 7.1
	 *
	 * @param array $args {
	 *
	 *     @type array      $field    The field as a flat array, with the logic settings like "hide_field" at the top level.
	 *                                It has the same shape when preparing browser rules and during submission validation.
	 *     @type int|string $field_id The ID of the field the logic belongs to.
	 *     @type int|string $key      The key of the condition in the field's "hide_field" option.
	 * }
	 *
	 * @return bool|null Whether the condition is met, or null when it checks a field value.
	 */
	public static function get_static_outcome( $args ) {
		/**
		 * Filters the outcome of a condition that can be checked once, before any field values are
		 * known, for example a condition on the logged in user.
		 *
		 * Return true or false to use that outcome everywhere the condition is checked, including in
		 * the browser. Return null to check the condition against a field value as usual.
		 *
		 * @since 7.1
		 *
		 * @param bool|null $outcome Null until the condition is checked.
		 * @param array     $args    {
		 *
		 *     @type array      $field    The field as a flat array, with the logic settings at the top level.
		 *     @type int|string $field_id The ID of the field the logic belongs to.
		 *     @type int|string $key      The key of the condition in the field's "hide_field" option.
		 * }
		 */
		$outcome = apply_filters( 'frm_conditional_logic_static_outcome', null, $args );

		return is_bool( $outcome ) ? $outcome : null;
	}

	/**
	 * Let an add-on simplify a field's conditional logic before its rules are sent to the browser,
	 * for example by dropping conditions that can no longer change the outcome.
	 *
	 * Only the rules sent to the browser change. The saved logic does not.
	 *
	 * @since 7.1
	 *
	 * @param array $field The field, with its logic settings.
	 *
	 * @return array
	 */
	public static function prepare_logic_for_rules( $field ) {
		/**
		 * Filters a field's conditional logic before its rules are sent to the browser.
		 *
		 * A returned value that is not an array, or that has no "hide_field" conditions left, is
		 * ignored and the field's own logic is used. To decide the outcome of a condition without
		 * a field, use frm_conditional_logic_static_outcome instead of removing it.
		 *
		 * @since 7.1
		 *
		 * @param array $field The field, with "hide_field", "hide_field_cond", "hide_opt" and the extra logic settings.
		 */
		$filtered = apply_filters( 'frm_conditional_logic_before_rules', $field );

		return is_array( $filtered ) && ! empty( $filtered['hide_field'] ) ? $filtered : $field;
	}

	/**
	 * Let form action conditions be checked another way, for example when they are split into groups.
	 *
	 * @since 7.1
	 *
	 * @param array    $conditions The form action conditions.
	 * @param stdClass $entry      The entry being checked.
	 * @param WP_Post  $action     The form action.
	 *
	 * @return bool|null True to stop the action, false to run it, or null to check the conditions as usual.
	 */
	public static function get_filtered_action_conditions_stop( $conditions, $entry, $action ) {
		/**
		 * Allows form action conditions to be checked another way, for example when they are split into groups.
		 *
		 * Return true to stop the action, false to run it, or null to check the conditions as usual.
		 *
		 * @since 7.1
		 *
		 * @param bool|null $stop       Null until the conditions are checked.
		 * @param array     $conditions The form action conditions.
		 * @param stdClass  $entry      The entry being checked.
		 * @param WP_Post   $action     The form action.
		 */
		$stop = apply_filters( 'frm_action_conditions_stop', null, $conditions, $entry, $action );

		return is_bool( $stop ) ? $stop : null;
	}

	/**
	 * Check a single form action condition against the entry.
	 *
	 * @since 7.1
	 *
	 * @param array      $condition The condition, with "hide_field", "hide_field_cond" and "hide_opt".
	 * @param stdClass   $entry     The entry being checked.
	 * @param WP_Post    $action    The form action.
	 * @param int|string $key       The key of the condition in the action's "conditions" setting.
	 *
	 * @return bool True when the entry meets the condition.
	 */
	public static function action_condition_is_met( $condition, $entry, $action, $key ) {
		$logic_value = $condition['hide_opt'] ?? '';
		FrmProFormActionsController::prepare_logic_value( $logic_value, $entry );

		$operator       = $condition['hide_field_cond'] ?? '==';
		$observed_value = FrmProFormActionsController::get_value_from_entry( $entry, $condition['hide_field'] ?? '' );

		/**
		 * Filters whether a form action condition is met, for example to support another comparison operator.
		 *
		 * @since 7.1
		 *
		 * @param bool       $met       The outcome of Pro's comparison.
		 * @param array      $condition The condition, with "hide_field", "hide_field_cond" and "hide_opt" as saved.
		 * @param array      $args      {
		 *
		 *     @type stdClass   $entry          The entry being checked.
		 *     @type WP_Post    $action         The form action.
		 *     @type int|string $key            The key of the condition in the action's "conditions" setting.
		 *     @type mixed      $observed_value The entry value the condition checks, from FrmProFormActionsController::get_value_from_entry().
		 *     @type mixed      $logic_value    The value to compare against, after FrmProFormActionsController::prepare_logic_value() processed
		 *                                      shortcodes, "current_user" and the frm_action_logic_value filter.
		 *     @type string     $operator       The comparison operator, like "==".
		 * }
		 */
		$met = apply_filters(
			'frm_action_condition_met',
			FrmFieldsHelper::value_meets_condition( $observed_value, $operator, $logic_value ),
			$condition,
			array(
				'entry'          => $entry,
				'action'         => $action,
				'key'            => $key,
				'observed_value' => $observed_value,
				'logic_value'    => $logic_value,
				'operator'       => $operator,
			)
		);

		return (bool) $met;
	}

	/**
	 * Echo the "Any" / "All" choice and the condition rows of a set of conditional logic.
	 *
	 * Pro only reads "keys", "settings", "name_format" and "render_row". The other arguments are
	 * for add-ons that echo the rows themselves through frm_pre_conditional_logic_rows, like an
	 * "Add Condition" link inside each group of conditions.
	 *
	 * @since 7.1
	 *
	 * @param array $args {
	 *
	 *     @type string   $type          "field" for field and submit button logic, "action" for form action logic. For add-ons.
	 *     @type array    $keys          The keys of the saved conditions, in order.
	 *     @type array    $settings      The saved logic settings, with "any_all".
	 *     @type string   $name_format   A sprintf() format for setting input names. %s is replaced with the setting name, like "any_all".
	 *     @type callable $render_row    Echoes a single condition row. It receives the condition key.
	 *     @type array    $add_row_attrs HTML attributes for an extra link that adds a condition row. For add-ons.
	 * }
	 *
	 * @return void
	 */
	public static function echo_logic_rows( $args ) {
		/**
		 * Allows the condition rows to be echoed another way, for example split into groups.
		 *
		 * Echo the rows and return true to skip the default "Any" / "All" choice and rows.
		 *
		 * @since 7.1
		 *
		 * @param bool  $echoed False until the rows have been echoed.
		 * @param array $args   The arguments passed to echo_logic_rows().
		 */
		if ( true === apply_filters( 'frm_pre_conditional_logic_rows', false, $args ) ) {
			return;
		}

		FrmProHtmlHelper::echo_radio_group(
			sprintf( $args['name_format'], 'any_all' ),
			array(
				'any' => __( 'Any', 'formidable-pro' ),
				'all' => __( 'All', 'formidable' ),
			),
			! empty( $args['settings']['any_all'] ) ? $args['settings']['any_all'] : 'any',
			true,
			array(
				'role'       => 'radiogroup',
				'aria-label' => __( 'Match any or all conditions', 'formidable-pro' ),
			)
		);

		foreach ( $args['keys'] as $key ) {
			call_user_func( $args['render_row'], $key );
		}
	}

	/**
	 * Point a stored conditional logic field reference at a new field id, keeping the sub field key.
	 *
	 * @since 7.0
	 *
	 * @param int|string $logic_field_id A field id, or "{field_id}_{sub_field_key}".
	 * @param array      $id_map         Map of original field ids to their new ids.
	 *
	 * @return int|string The reference with the new field id, or the original when the field is not in the map.
	 */
	public static function switch_logic_field_id( $logic_field_id, $id_map ) {
		list( $base_field_id, $sub_field_key ) = self::get_logic_field_id_and_sub_key( $logic_field_id );

		if ( empty( $id_map[ $base_field_id ] ) ) {
			return $logic_field_id;
		}

		return false === $sub_field_key ? $id_map[ $base_field_id ] : $id_map[ $base_field_id ] . '_' . $sub_field_key;
	}

	/**
	 * Remap an action's sub field reference during duplication or import.
	 *
	 * @since 7.0
	 *
	 * @param int|string $logic_field_id An action setting that may reference a field part.
	 *
	 * @return int|string
	 */
	public static function switch_action_logic_field_id( $logic_field_id ) {
		global $frm_duplicate_ids;

		list( , $sub_field_key ) = self::get_logic_field_id_and_sub_key( $logic_field_id );

		if ( false === $sub_field_key ) {
			// Lite already switches whole field ids before applying this filter.
			return $logic_field_id;
		}

		return self::switch_logic_field_id( $logic_field_id, (array) $frm_duplicate_ids );
	}
}
