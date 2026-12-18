<?php
/**
 * Choice buttons display format controller.
 *
 * @package FormidablePro
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Radio/Checkbox buttons routing.
 *
 * @since 7.1
 */
class FrmProChoiceButtonsController {

	/**
	 * Registers choice button support independently of Surveys.
	 *
	 * @since 7.1
	 *
	 * @return void
	 */
	public static function load_hooks() {
		add_action( 'init', 'FrmProChoiceButtonsController::remove_surveys_hooks', 1 );
		add_filter( 'frm_get_field_type_class', 'FrmProChoiceButtonsController::field_type_class', 20, 2 );
		add_filter( 'frm_choice_field_option_label', 'FrmProChoiceButtonsController::choice_field_option_label', 20, 2 );
		add_filter( 'frm_setup_new_fields_vars', 'FrmProChoiceButtonsController::sort_other_option_last', 100 );
		add_filter( 'frm_setup_edit_fields_vars', 'FrmProChoiceButtonsController::sort_other_option_last', 100 );
		add_filter( 'frm_setup_edit_field_vars', 'FrmProChoiceButtonsController::sort_other_option_last', 100 );

		foreach ( array( 'radio', 'checkbox' ) as $type ) {
			add_filter( "frm_clean_{$type}_field_options_before_update", 'FrmProChoiceButtonsController::sort_other_option_last' );
			add_filter( "frm_{$type}_display_format_options", 'FrmProChoiceButtonsController::display_format_options', 20 );
			add_filter( "frm_{$type}_display_format_args", 'FrmProChoiceButtonsController::display_format_args', 20, 2 );
		}

		add_filter( 'frm_should_hide_bulk_edit', 'FrmProChoiceButtonsController::hide_bulk_edit', 20, 3 );
	}

	/**
	 * Keeps Other choices last without changing option keys or saved values.
	 *
	 * @since 7.1
	 *
	 * @param array $field Field settings and choices.
	 *
	 * @return array
	 */
	public static function sort_other_option_last( $field ) {
		if ( ! in_array( FrmField::get_field_type( $field ), array( 'radio', 'checkbox' ), true ) || 'buttons' !== FrmField::get_option( $field, 'image_options' ) ) {
			return $field;
		}

		if ( ! is_array( $field['options'] ?? null ) ) {
			return $field;
		}

		$other_options = array();

		foreach ( $field['options'] as $key => $option ) {
			if ( FrmFieldsHelper::is_other_opt( $key ) ) {
				$other_options[ $key ] = $option;
				unset( $field['options'][ $key ] );
			}
		}

		$field['options'] += $other_options;
		return $field;
	}

	/**
	 * Disables duplicate rendering callbacks in older Surveys releases.
	 *
	 * @since 7.1
	 *
	 * @return void
	 */
	public static function remove_surveys_hooks() {
		$callbacks = array(
			'frm_pro_field_should_show_images' => 'field_should_show_images',
			'frm_pro_field_should_show_label'  => 'field_should_show_label',
			'frm_choice_field_option_label'    => 'choice_field_option_label',
			'frm_field_div_classes'            => 'add_field_classes',
			'frm_build_field_class'            => 'add_field_classes',
		);

		foreach ( $callbacks as $hook => $method ) {
			remove_filter( $hook, array( 'FrmSurveys\controllers\RadioController', $method ) );
		}
	}

	/**
	 * Keeps older Surveys from replacing Pro choice fields.
	 *
	 * @since 7.1
	 *
	 * @param string $class Field class name.
	 * @param string $type Field type.
	 *
	 * @return string
	 */
	public static function field_type_class( $class, $type ) {
		if ( in_array( $type, array( 'radio', 'checkbox' ), true ) && str_starts_with( ltrim( $class, '\\' ), 'FrmSurveys\\models\\fields\\' ) ) {
			return 'FrmProField' . ucfirst( $type );
		}
		return $class;
	}

	/**
	 * Enables the existing buttons setting.
	 *
	 * @since 7.1
	 *
	 * @param array $options Display formats.
	 *
	 * @return array
	 */
	public static function display_format_options( $options ) {
		unset( $options['buttons']['addon'] );
		return $options;
	}

	/**
	 * Preserves the saved display format and uses Pro builder controls.
	 *
	 * The Pro class replaces Lite's frm_toggle_image_options, so Lite's toggleImageOptions
	 * does not run. js/src/builder/choiceButtons.js fires frm_image_options_toggled instead.
	 *
	 * @since 7.1
	 *
	 * @param array $args Toggle arguments.
	 * @param array $method_args Field and display options.
	 *
	 * @return array
	 */
	public static function display_format_args( $args, $method_args ) {
		$field               = $method_args['field'];
		$args['selected']    = FrmField::get_option( $field, 'image_options' );
		$args['input_attrs'] = array(
			'name'     => 'field_options[image_options_' . absint( $field['id'] ) . ']',
			'class'    => 'js-frm-pro-display-format',
			'data-fid' => absint( $field['id'] ),
		);
		return $args;
	}

	/**
	 * Renders the display controls for radio and checkbox fields.
	 *
	 * @since 7.1
	 *
	 * @param array $field Field settings.
	 *
	 * @return void
	 */
	public static function show_display_options( $field ) {
		include FrmProAppHelper::plugin_path() . '/classes/views/frmpro-fields/back-end/choice-buttons.php';
	}

	/**
	 * Shows bulk editing for buttons without images.
	 *
	 * @since 7.1
	 *
	 * @param bool $hide Current visibility.
	 * @param string $format Display format.
	 * @param array $args Field settings.
	 *
	 * @return bool
	 */
	public static function hide_bulk_edit( $hide, $format, $args ) {
		if ( ! in_array( FrmField::get_field_type( $args['field'] ), array( 'radio', 'checkbox' ), true ) ) {
			return $hide;
		}
		return 'buttons' === $format ? (bool) FrmField::get_option( $args['field'], 'use_images_in_buttons' ) : $hide;
	}

	/**
	 * Includes button rules in the generated form stylesheet.
	 *
	 * @since 7.1
	 *
	 * @return void
	 */
	public static function include_css() {
		readfile( FrmProAppHelper::plugin_path() . '/css/choice-buttons.css' );
	}

	/**
	 * Loads the same rules in the builder.
	 *
	 * @since 7.1
	 *
	 * @return void
	 */
	public static function enqueue_builder_css() {
		if ( FrmAppHelper::is_form_builder_page() ) {
			wp_enqueue_style( 'frm-pro-choice-buttons', FrmProAppHelper::plugin_url() . '/css/choice-buttons.css', array(), FrmProDb::$plug_version );
		}
	}

	/**
	 * Checks if image is enabled in the field.
	 *
	 * @param array $field Field data.
	 *
	 * @return bool
	 */
	public static function is_image_enabled( $field ) {
		$field = (array) $field;

		if ( ! isset( $field['type'] ) || ( 'radio' !== $field['type'] && 'checkbox' !== $field['type'] ) ) {
			return false;
		}

		$display_format        = FrmField::get_option( $field, 'image_options' );
		$use_images_in_buttons = FrmField::get_option( $field, 'use_images_in_buttons' );
		return 1 === intval( $display_format ) || 'buttons' === $display_format && $use_images_in_buttons;
	}

	/**
	 * Sets the default image visibility for choice fields.
	 *
	 * @param bool  $show Set to `true` to show.
	 * @param array $args The arguments.
	 *
	 * @return bool
	 */
	public static function field_should_show_images( $show, $args ) {
		$field = (array) $args['field'];

		if ( ! in_array( $field['type'], array( 'radio', 'checkbox' ), true ) ) {
			return $show;
		}

		return self::is_image_enabled( $field );
	}

	/**
	 * Sets the default label visibility for choice fields.
	 *
	 * @param bool  $show Set to `true` to show.
	 * @param array $args The arguments.
	 *
	 * @return bool
	 */
	public static function field_should_show_label( $show, $args ) {
		$field = (array) $args['field'];

		if ( ! in_array( $field['type'], array( 'radio', 'checkbox' ), true ) ) {
			return $show;
		}

		if ( 'buttons' === FrmField::get_option( $field, 'image_options' ) ) {
			// Always show label in buttons format.
			return true;
		}

		return $show;
	}

	/**
	 * Adds custom CSS classes to field element.
	 *
	 * @param string $classes CSS classes.
	 * @param array  $field   Field data.
	 *
	 * @return string
	 */
	public static function add_field_classes( $classes, $field ) {
		$field = (array) $field;

		if ( ! in_array( $field['type'], array( 'radio', 'checkbox' ), true ) ) {
			return $classes;
		}

		if ( 'buttons' !== FrmField::get_option( $field, 'image_options' ) ) {
			return $classes;
		}

		$classes .= ' frm_display_format_buttons';

		$text_align            = FrmField::get_option( $field, 'text_align' );
		$use_images_in_buttons = FrmField::get_option( $field, 'use_images_in_buttons' );

		$classes .= ' frm_text_align_' . $text_align;

		if ( $use_images_in_buttons && 'center' !== $text_align ) {
			$image_align = FrmField::get_option( $field, 'image_align' );
			$classes    .= ' frm_image_align_' . $image_align;
		}

		return $classes;
	}

	/**
	 * Changes the HTML of option label.
	 *
	 * @param string $label Label HTML.
	 * @param array  $args  The arguments. Contains `field`.
	 *
	 * @return string
	 */
	public static function choice_field_option_label( $label, $args ) {
		$field = $args['field'];

		if ( ! in_array( FrmField::get_field_type( $field ), array( 'radio', 'checkbox' ), true ) ) {
			return $label;
		}

		$display_format        = FrmField::get_option( $field, 'image_options' );
		$use_images_in_buttons = FrmField::get_option( $field, 'use_images_in_buttons' );

		if ( 'buttons' !== $display_format || $use_images_in_buttons ) {
			return $label;
		}

		$remaining_choices_text = self::get_remaining_choices_text( $field, $args['field_val'] ?? '' );

		if ( ! $remaining_choices_text ) {
			return '<div class="frm_label_button_container">' . $label . '</div>';
		}
		// Add a wrapper div to change styling of the label.
		return sprintf(
			'<div class="frm_label_button_container">%1$s %2$s</div>',
			$label,
			$remaining_choices_text
		);
	}

	/**
	 * Returns the remaining choices text for a button choice.
	 *
	 * Uses the counts Pro already cached while checking choice limits, so
	 * shortcode limits and the entry being edited are handled the same way
	 * as other choice fields, without another query per choice.
	 *
	 * @since 7.1
	 *
	 * @param array|object $field     Field data.
	 * @param string       $field_val Option value.
	 *
	 * @return string
	 */
	public static function get_remaining_choices_text( $field, $field_val ) {
		$field = (array) $field;

		if ( empty( $field['options'] ) || ! is_array( $field['options'] ) || FrmAppHelper::is_form_builder_page() ) {
			return '';
		}

		if ( ! FrmField::get_option( $field, 'set_choices_limit' ) || ! FrmProFieldsHelper::should_show_remaining_choices( $field ) ) {
			return '';
		}

		$opt_key = self::get_option_key( $field, (string) $field_val );

		if ( null === $opt_key ) {
			return '';
		}

		// Fills the cached counts when the field template has not done it yet.
		FrmProFieldsController::choices_limit_reached_statuses( $field );

		$choice_entry_data = FrmProFieldsHelper::get_choice_entry_data( $field['id'], $opt_key );

		if ( ! $choice_entry_data ) {
			return '';
		}

		$choices_left = $choice_entry_data['limit'] - $choice_entry_data['count'];
		return FrmAppHelper::kses( FrmProFieldsHelper::get_remaining_qty_message( $choices_left, $field ), 'all' );
	}

	/**
	 * Finds the option key for a submitted choice value.
	 *
	 * @since 7.1
	 *
	 * @param array  $field     Field data.
	 * @param string $field_val Option value.
	 *
	 * @return int|string|null
	 */
	private static function get_option_key( $field, $field_val ) {
		foreach ( $field['options'] as $opt_key => $opt ) {
			if ( (string) FrmFieldsHelper::get_value_from_array( $opt, $opt_key, $field ) === $field_val ) {
				return $opt_key;
			}
		}
		return null;
	}
}
