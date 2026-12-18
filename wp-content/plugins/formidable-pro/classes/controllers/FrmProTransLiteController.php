<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * @since 6.8
 */
class FrmProTransLiteController {

	/**
	 * Check if Lite renders the address settings for its payment gateways without help from Pro.
	 *
	 * Lite added native address support for Stripe Lite, Square and PayPal in 6.34, and adds
	 * FrmTransLiteAppHelper::pro_renders_address_setting() once it can tell Pro's address callbacks
	 * apart from Pro's other payment settings callbacks. When that method exists, Pro skips its
	 * address callbacks and Lite renders the settings. Once Pro requires a Lite version that includes
	 * that method, this check, the callbacks it guards, and their views can be removed.
	 *
	 * @since 7.2
	 *
	 * @return bool
	 */
	public static function lite_handles_address_settings() {
		return is_callable( 'FrmTransLiteAppHelper::pro_renders_address_setting' );
	}

	/**
	 * Include embedded form ids in field options for Name / Address customer information settings.
	 *
	 * @since 6.8
	 *
	 * @param int|int[] $form_id
	 *
	 * @return array
	 */
	public static function trans_action_get_field_options_form_id( $form_id ) {
		if ( is_array( $form_id ) ) {
			return $form_id;
		}

		$form_ids   = FrmProFormsHelper::get_embedded_form_ids( $form_id );
		$form_ids[] = absint( $form_id );
		return $form_ids;
	}

	/**
	 * Hide the visibility setting for gateway fields.
	 *
	 * @since 6.22.1
	 *
	 * @param array $options
	 *
	 * @return array
	 */
	public static function display_field_options( $options ) {
		if ( 'gateway' === ( $options['field_data']->type ?? '' ) ) {
			unset( $options['visibility'] );
		}
		return $options;
	}

	/**
	 * Allow more than one Stripe, Square or PayPal action on a form.
	 *
	 * Lite caps these gateways at a single action per form because it has no way to keep two of
	 * them from running on the same submission. Pro adds conditional logic to form actions, so
	 * the site owner can decide which action runs, and the cap is no longer needed.
	 *
	 * Hooked to the 'frm_payment_action_options', 'frm_stripe_action_options',
	 * 'frm_square_action_options' and 'frm_paypal_action_options' filters.
	 *
	 * @since 6.35
	 *
	 * @param array $options Action options for the Stripe, Square or PayPal action control.
	 *
	 * @return array
	 */
	public static function allow_multiple_gateway_actions( $options ) {
		$options['limit'] = 99;
		return $options;
	}

	/**
	 * Add the After Payment setting to the Lite payment action defaults.
	 *
	 * The Stripe add-on and the PayPal add-on save the same 'change_field' setting
	 * in their own payment actions, so settings carry over when either is installed.
	 *
	 * @since 7.1
	 *
	 * @param array $defaults The payment action defaults.
	 *
	 * @return array
	 */
	public static function add_after_payment_defaults( $defaults ) {
		if ( ! isset( $defaults['change_field'] ) ) {
			$defaults['change_field'] = array();
		}
		return $defaults;
	}

	/**
	 * Switch the field ids in the After Payment setting when a form is duplicated or imported.
	 *
	 * 'value' is switched too because it may hold field shortcodes like [25].
	 *
	 * @since 7.1
	 *
	 * @param array $switch The action settings that hold field ids, keyed by setting name.
	 *
	 * @return array
	 */
	public static function add_after_payment_switch_fields( $switch ) {
		if ( ! isset( $switch['change_field'] ) ) {
			$switch['change_field'] = array( array( 'id', 'value' ) );
		}
		return $switch;
	}

	/**
	 * Show the After Payment setting in the Lite payment action used for Stripe, Square and PayPal.
	 *
	 * The Stripe add-on payment action fires this hook too, but it shows its own After Payment
	 * setting, so nothing is added while the add-on is active.
	 *
	 * @since 7.1
	 *
	 * @param array $args {
	 *
	 *     @type object        $form_action         The payment action, with its settings array in post_content.
	 *     @type FrmFormAction $action_control      The payment action control.
	 *     @type array         $field_dropdown_atts Includes the form fields to choose from.
	 * }
	 *
	 * @return void
	 */
	public static function render_after_payment_settings( $args ) {
		if ( self::payments_add_on_handles_after_payment() ) {
			return;
		}

		$form_action    = $args['form_action'];
		$action_control = $args['action_control'];
		$change_fields  = $form_action->post_content['change_field'] ?? array();
		$change_fields  = is_array( $change_fields ) ? $change_fields : array();
		$form_fields    = self::get_after_payment_field_options( $args['field_dropdown_atts']['form_fields'] ?? array() );
		$statuses       = self::get_after_payment_statuses();
		$field_name     = $action_control->get_field_name( 'change_field' );
		$id_prefix      = 'frm_pro_after_pay_' . $action_control->number;

		require FrmProAppHelper::plugin_path() . '/classes/views/frmpro-form-actions/_after_payment_settings.php';
	}

	/**
	 * Update entry fields when a payment from a Lite Stripe, Square or PayPal action changes status.
	 *
	 * Hooked to the 'frm_payment_status_{status}' actions that Lite fires after a payment status changes.
	 *
	 * @since 7.1
	 *
	 * @param array $atts {
	 *
	 *     @type string      $trigger  The payment status, like 'complete' or 'future-cancel'.
	 *     @type int|string  $entry_id The entry the payment belongs to.
	 *     @type object|null $payment  The payment row.
	 * }
	 *
	 * @return void
	 */
	public static function change_fields_after_payment( $atts ) {
		if ( empty( $atts['payment'] ) || self::payments_add_on_handles_payment( $atts['payment'] ) || empty( $atts['payment']->action_id ) || empty( $atts['entry_id'] ) ) {
			return;
		}

		$action = FrmTransLiteAction::get_single_action_type( $atts['payment']->action_id, 'payment' );

		if ( ! is_object( $action ) || empty( $action->post_content['change_field'] ) || ! is_array( $action->post_content['change_field'] ) ) {
			return;
		}

		$entry = FrmEntry::getOne( $atts['entry_id'] );

		if ( ! $entry ) {
			return;
		}

		$form = FrmForm::getOne( $entry->form_id );

		foreach ( $action->post_content['change_field'] as $change_field ) {
			if ( empty( $change_field['id'] ) || ! isset( $change_field['status'] ) || $change_field['status'] !== $atts['trigger'] ) {
				continue;
			}

			$value = FrmTransLiteAppHelper::process_shortcodes(
				array(
					'value' => (string) ( $change_field['value'] ?? '' ),
					'form'  => $form,
					'entry' => $entry,
				)
			);

			FrmProEntryMeta::update_single_field(
				array(
					'entry_id' => $entry->id,
					'field_id' => $change_field['id'],
					'value'    => $value,
				)
			);
		}
	}

	/**
	 * Get the payment statuses that can update a field, keyed by the status the payment hook uses.
	 *
	 * @since 7.1
	 *
	 * @return array<string, string>
	 */
	public static function get_after_payment_statuses() {
		return array(
			'complete'      => __( 'Completed', 'formidable' ),
			'failed'        => __( 'Failed', 'formidable' ),
			'refunded'      => __( 'Refunded', 'formidable' ),
			'future-cancel' => __( 'Canceled', 'formidable' ),
			'canceled'      => __( 'Canceled and Expired', 'formidable-pro' ),
		);
	}

	/**
	 * Remove the fields that cannot hold a value from the After Payment field dropdown.
	 *
	 * @since 7.1
	 *
	 * @param array $form_fields The fields from the form and its embedded forms.
	 *
	 * @return array
	 */
	private static function get_after_payment_field_options( $form_fields ) {
		return array_filter(
			(array) $form_fields,
			function ( $field ) {
				return is_object( $field ) && 'submit' !== $field->type;
			}
		);
	}

	/**
	 * The Stripe add-on registers its own payment action, which updates fields after a
	 * payment itself. Leave After Payment to the add-on while it is active.
	 *
	 * @since 7.1
	 *
	 * @return bool
	 */
	private static function payments_add_on_handles_after_payment() {
		return class_exists( 'FrmTransActionsController' );
	}

	/**
	 * The payments add-on updates fields after a payment for the gateways it processes.
	 * Square and PayPal payments are still processed by Lite, which fires the payment
	 * status hook without updating any field, so Pro updates the fields only for them.
	 *
	 * @since 7.1
	 *
	 * @param object $payment The payment row.
	 *
	 * @return bool
	 */
	private static function payments_add_on_handles_payment( $payment ) {
		return self::payments_add_on_handles_after_payment() && ! in_array( $payment->paysys ?? '', array( 'square', 'paypal' ), true );
	}

	/**
	 * Show the Payment Status settings in the form builder for a Virtual field.
	 *
	 * The rows are read from the After Payment setting of the form's payment actions,
	 * so the field and the actions always show the same thing.
	 *
	 * @since 7.1
	 *
	 * @param array $args {
	 *
	 *     @type array $field   The field being edited.
	 *     @type array $display The settings shown for this field type.
	 *     @type array $values  The form values.
	 * }
	 *
	 * @return void
	 */
	public static function render_virtual_field_payment_settings( $args ) {
		$field = $args['field'] ?? array();

		if ( 'virtual' !== ( $field['type'] ?? '' ) || empty( $field['id'] ) ) {
			return;
		}

		$form = FrmForm::getOne( $field['form_id'] );

		if ( ! $form || ! empty( $form->parent_form_id ) ) {
			// Payment actions belong to the top level form, so fields in a repeater are not supported.
			return;
		}

		$payment_actions = array();
		$rows_by_action  = array();

		foreach ( self::get_payment_actions( $form->id ) as $action ) {
			$payment_actions[ $action->ID ] = $action->post_title . ' (#' . $action->ID . ')';
			$rows_by_action[ $action->ID ]  = self::get_payment_status_rows_for_field( $action, $field['id'] );
		}

		$actions_with_rows = array_filter( $rows_by_action );
		$selected_action   = 'all';
		$rows              = $actions_with_rows ? reset( $actions_with_rows ) : array();

		if ( $actions_with_rows && ! self::all_actions_have_the_same_rows( $rows_by_action ) ) {
			$selected_action = (string) key( $actions_with_rows );
		}

		$statuses     = self::get_after_payment_statuses();
		$settings_url = admin_url( 'admin.php?page=formidable&frm_action=settings&id=' . absint( $form->id ) . '&t=email_settings' );

		include FrmProAppHelper::plugin_path() . '/classes/views/frmpro-fields/back-end/virtual-payment-status.php';
	}

	/**
	 * Save the Payment Status rows from the Virtual field settings into the form's payment actions.
	 *
	 * The rows for a field replace the After Payment rows that target that field in the
	 * selected payment action. Rows in other payment actions are preserved. Fields whose
	 * settings were not loaded in the builder are not posted, so their rows are left alone.
	 *
	 * @since 7.1
	 *
	 * @param int|string $form_id The form being updated.
	 *
	 * @return void
	 */
	public static function sync_virtual_field_payment_settings( $form_id ) {
		// The form update has already checked the nonce and the user's permission.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( empty( $_POST['frm_pro_payment_status'] ) || ! is_array( $_POST['frm_pro_payment_status'] ) ) {
			return;
		}

		$actions = self::get_payment_actions( $form_id );

		if ( ! $actions ) {
			return;
		}

		$change_fields = array();

		foreach ( $actions as $action ) {
			$saved                        = $action->post_content['change_field'] ?? array();
			$change_fields[ $action->ID ] = is_array( $saved ) ? array_values( $saved ) : array();
		}

		$original = $change_fields;
		$statuses = array_keys( self::get_after_payment_statuses() );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitized below.
		foreach ( wp_unslash( $_POST['frm_pro_payment_status'] ) as $field_id => $settings ) {
			$field_id = absint( $field_id );

			if ( ! is_array( $settings ) || empty( $settings['present'] ) || ! self::is_top_level_virtual_field( $field_id, $form_id ) ) {
				continue;
			}

			$target = sanitize_text_field( $settings['action'] ?? 'all' );
			$rows   = self::sanitize_payment_status_rows( $settings, $field_id, $statuses );

			foreach ( $change_fields as $action_id => $action_rows ) {
				if ( 'all' !== $target && (string) $action_id !== $target ) {
					continue;
				}

				$action_rows = array_values(
					array_filter(
						$action_rows,
						function ( $row ) use ( $field_id ) {
							return ! is_array( $row ) || (int) ( $row['id'] ?? 0 ) !== $field_id;
						}
					)
				);

				$change_fields[ $action_id ] = array_merge( $action_rows, $rows );
			}
		}

		$action_control = FrmFormActionsController::get_form_actions( 'payment' );

		foreach ( $actions as $action ) {
			if ( $change_fields[ $action->ID ] === $original[ $action->ID ] ) {
				continue;
			}

			$action->post_content['change_field'] = $change_fields[ $action->ID ];
			$action_control->save_settings( $action );
		}
	}

	/**
	 * @since 7.1
	 *
	 * @param int|string $form_id The top level form.
	 *
	 * The actions are WP_Post objects, but they are typed as stdClass here because
	 * FrmFormAction unserializes the settings into post_content, where WP_Post declares a string.
	 *
	 * @return array<int, stdClass> The payment actions, with their settings array in post_content.
	 */
	private static function get_payment_actions( $form_id ) {
		$actions = FrmFormAction::get_action_for_form( $form_id, 'payment' );
		return is_array( $actions ) ? $actions : array();
	}

	/**
	 * @since 7.1
	 *
	 * @param object     $action   The payment action, with its settings array in post_content.
	 * @param int|string $field_id The field to get the After Payment rows for.
	 *
	 * @return array<int, array{status: string, value: string}>
	 */
	private static function get_payment_status_rows_for_field( $action, $field_id ) {
		$rows = array();

		foreach ( (array) ( $action->post_content['change_field'] ?? array() ) as $row ) {
			if ( is_array( $row ) && (int) ( $row['id'] ?? 0 ) === (int) $field_id ) {
				$rows[] = array(
					'status' => (string) ( $row['status'] ?? '' ),
					'value'  => (string) ( $row['value'] ?? '' ),
				);
			}
		}

		return $rows;
	}

	/**
	 * @since 7.1
	 *
	 * @param array<int|string, array> $rows_by_action The rows for one field, keyed by payment action id.
	 *
	 * @return bool
	 */
	private static function all_actions_have_the_same_rows( $rows_by_action ) {
		$first = reset( $rows_by_action );

		foreach ( $rows_by_action as $rows ) {
			if ( $rows !== $first ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @since 7.1
	 *
	 * @param int        $field_id The posted field id.
	 * @param int|string $form_id  The form being updated.
	 *
	 * @return bool
	 */
	private static function is_top_level_virtual_field( $field_id, $form_id ) {
		$field = $field_id ? FrmField::getOne( $field_id ) : null;
		return $field && 'virtual' === $field->type && (int) $field->form_id === (int) $form_id;
	}

	/**
	 * @since 7.1
	 *
	 * The builder posts its settings as JSON, which only keeps names up to four levels deep,
	 * so the statuses and values are posted as two lists that share the row number.
	 *
	 * @param array    $settings The posted settings for one field, with 'status' and 'value' lists.
	 * @param int      $field_id The field the rows update.
	 * @param string[] $statuses The allowed payment statuses.
	 *
	 * @return array<int, array{status: string, id: int, value: string}>
	 */
	private static function sanitize_payment_status_rows( $settings, $field_id, $statuses ) {
		$sanitized = array();
		$values    = (array) ( $settings['value'] ?? array() );

		foreach ( (array) ( $settings['status'] ?? array() ) as $row_num => $status ) {
			$status = sanitize_text_field( (string) $status );

			if ( ! in_array( $status, $statuses, true ) ) {
				continue;
			}

			$sanitized[] = array(
				'status' => $status,
				'id'     => $field_id,
				'value'  => sanitize_text_field( (string) ( $values[ $row_num ] ?? '' ) ),
			);
		}

		return $sanitized;
	}
}
