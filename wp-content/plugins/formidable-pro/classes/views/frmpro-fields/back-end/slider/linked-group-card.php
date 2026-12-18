<?php
/**
 * Linked Slider Group card.
 *
 * The inputs use Formidable's own field_options[<option>_<field_id>] naming, so
 * FrmForm::update_fields() saves them with the rest of the field when the form
 * is saved. The keys and defaults are registered in
 * FrmProSliderFieldOptions::add_default_field_opts().
 *
 * Membership is one select on THIS field: "not linked", any group already on the
 * form, or a brand-new group (whose id PHP generated below). Picking an option
 * is the whole operation, there is no AJAX, and nothing is written until the
 * form is saved.
 *
 * The name/total/mode describe the GROUP, but there is no group table to hold
 * them, they are ordinary field options, stored once per member. Two things
 * keep that from turning into disagreeing copies: admin/slider.js mirrors an
 * edit onto every other member of the same group, so the form save writes the
 * same value everywhere; and on read the group resolves from its first member in
 * builder order, which is a defined member rather than whichever row the
 * database returned first (see FrmProSliderLinkedGroups::get_frontend_payload).
 *
 * Variables in scope (from FrmProSliderLinkedSlidersController::render_section):
 *
 * @var int    $field_id         Field ID.
 * @var int    $form_id          Form ID.
 * @var string $current_group_id Group id stored on this field, or ''.
 * @var array  $groups_on_form   Groups already on this form, keyed by id.
 * @var string $new_group_id     A fresh id for the "create new group" option.
 * @var string $group_name       Current group name.
 * @var float  $group_total      Current group total.
 * @var string $group_mode       Current redistribution mode.
 * @var array  $mode_options     Mode value => label map.
 * @var array  $candidates        Field ID => ( name, group_id, group_name ) for
 *             every other single-value slider on the form.
 * @var string $frmpro_this_name  Name of this slider.
 *
 * @package FrmProSlider
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

$frmpro_is_linked   = '' !== $current_group_id;
$frmpro_group_sel   = 'frmpro-group-' . $field_id;
$frmpro_settings_id = 'frmpro-group-settings-' . $field_id;
$frmpro_name_id     = 'frmpro-name-' . $field_id;
$frmpro_total_id    = 'frmpro-total-' . $field_id;
$frmpro_mode_id     = 'frmpro-mode-' . $field_id;
$frmpro_members_id  = 'frmpro-members-' . $field_id;

$frmpro_member_count = 1;

if ( $frmpro_is_linked ) {
	foreach ( $candidates as $frmpro_member ) {
		if ( $frmpro_member['group_id'] === $current_group_id ) {
			++$frmpro_member_count;
		}
	}
}

// With no other slider on the form there is nothing to link to, so the card
// shows its empty state instead of the controls. admin/slider.js flips this as
// sliders are added and removed in the builder.
$frmpro_has_others = ! empty( $candidates );

$frmpro_select_atts = array(
	'id'                 => $frmpro_group_sel,
	'name'               => FrmProSliderFieldOptions::input_name( FrmProSliderFieldOptions::GROUP_ID, $field_id ),
	'class'              => 'frm_long_input frmpro-input-group-id' . ( $frmpro_has_others ? '' : ' frm_hidden' ),
	// Only the settings block is toggled; the JS reads the select's value, so a
	// data-frmshow (which is bound to checkboxes) is not usable here.
	'data-frmpro-toggle' => '#' . $frmpro_settings_id,
);

// The handler only fires on change, so the initial state is rendered with the
// same class it toggles.
$frmpro_settings_atts = array(
	'id'    => $frmpro_settings_id,
	'class' => 'frmpro-group-settings' . ( $frmpro_is_linked && $frmpro_has_others ? '' : ' frm_hidden' ),
);

$frmpro_card_atts = array(
	'class'                => 'frmpro-group-card frm-mt-md',
	'data-field-id'        => $field_id,
	'data-form-id'         => $form_id,
	// Filled with a plain %s, so admin/slider.js can swap in the name even when a translation writes %1$s.
	/* translators: %s: name of the group the slider is in now. */
	'data-frmpro-in-group' => sprintf( __( 'in %s', 'formidable-pro' ), '%s' ),
	'data-frmpro-no-name'  => __( 'another group', 'formidable-pro' ),
);

$frmpro_empty_atts = array(
	'class' => 'frm-block frm-text-xs frm-text-grey-500 js-frmpro-group-empty' . ( $frmpro_has_others ? ' frm_hidden' : '' ),
);
?>
<div<?php FrmAppHelper::array_to_html_params( $frmpro_card_atts, true ); ?>>
	<p class="frm_form_field frm-mb-xs">
		<label class="frm_primary_label frm-h-stack-xs" for="<?php echo esc_attr( $frmpro_group_sel ); ?>">
			<span><?php esc_html_e( 'Linked group', 'formidable-pro' ); ?></span>
			<?php
			FrmAppHelper::tooltip_icon(
				__( 'Link two or more sliders to share a total. Moving one slider adjusts the others to follow the group\'s total rule: maximum, minimum, or fixed.', 'formidable-pro' ),
				array(
					'class'    => 'frm-flex',
					'tabindex' => '0',
				)
			);
			?>
		</label>
		<span<?php FrmAppHelper::array_to_html_params( $frmpro_empty_atts, true ); ?>><?php esc_html_e( 'Add another slider to this form to create a linked group.', 'formidable-pro' ); ?></span>
		<select<?php FrmAppHelper::array_to_html_params( $frmpro_select_atts, true ); ?>>
			<option value=""><?php esc_html_e( 'None', 'formidable' ); ?></option>
			<?php
			foreach ( $groups_on_form as $frmpro_gid => $frmpro_group ) :
				/*
				 * Each group's settings ride on its own option, so choosing a group
				 * can fill the fields below without asking the server. There is no
				 * AJAX anywhere in this plugin, and a second source of truth for
				 * group data would be one more thing to keep in step.
				 */
				$frmpro_option_atts = array(
					'value'             => $frmpro_gid,
					'data-frmpro-name'  => $frmpro_group['name'],
					'data-frmpro-total' => $frmpro_group['total'],
					'data-frmpro-mode'  => $frmpro_group['mode'],
				);

				if ( $current_group_id === $frmpro_gid ) {
					$frmpro_option_atts['selected'] = 'selected';
				}
				?>
				<option<?php FrmAppHelper::array_to_html_params( $frmpro_option_atts, true ); ?>>
					<?php
					printf(
						/* translators: 1: group name, 2: number of sliders in the group. */
						esc_html__( '%1$s (%2$d sliders)', 'formidable-pro' ),
						esc_html( '' !== $frmpro_group['name'] ? $frmpro_group['name'] : __( 'Untitled group', 'formidable-pro' ) ),
						count( FrmProSliderLinkedGroups::member_ids( $frmpro_group ) )
					);
					?>
				</option>
			<?php endforeach; ?>
			<?php
			// A new group starts from the registered defaults, so picking this
			// clears whatever the previously selected group had in the fields.
			$frmpro_defaults = FrmProSliderFieldOptions::defaults();

			$frmpro_new_atts = array(
				'value'             => $new_group_id,
				'data-frmpro-name'  => '',
				'data-frmpro-total' => $frmpro_defaults[ FrmProSliderFieldOptions::GROUP_TOTAL ],
				'data-frmpro-mode'  => $frmpro_defaults[ FrmProSliderFieldOptions::GROUP_MODE ],
			);
			?>
			<option<?php FrmAppHelper::array_to_html_params( $frmpro_new_atts, true ); ?>><?php esc_html_e( 'Create a new group', 'formidable-pro' ); ?></option>
		</select>
	</p>

	<div<?php FrmAppHelper::array_to_html_params( $frmpro_settings_atts, true ); ?>>
		<?php
		/*
		 * The next three inputs, name, total, Total rule, are ONE value per
		 * group, not per slider, even though every member of the group renders
		 * its own copy of them. There is no group table to store them in, so each
		 * member carries the value in its own field_options.
		 *
		 * Editing any member's copy therefore edits the group: admin/slider.js
		 * (syncGroupSetting) mirrors the change into every other member's copy of
		 * the same input as you type, so the form save writes the same value to
		 * all of them. Adding another group-level setting here means adding it to
		 * that script's GROUP_SETTINGS table too, or the copies will drift.
		 *
		 * Do not "simplify" this to a single member owning the value. Every member
		 * must hold it, because a member can be unlinked or deleted at any time
		 * and the group has to survive losing any one of them.
		 */
		?>
		<p class="frm_form_field frm-mb-xs">
			<label class="frm_primary_label" for="<?php echo esc_attr( $frmpro_name_id ); ?>"><?php esc_html_e( 'Group name', 'formidable-pro' ); ?></label>
			<input type="text" id="<?php echo esc_attr( $frmpro_name_id ); ?>" name="<?php echo esc_attr( FrmProSliderFieldOptions::input_name( FrmProSliderFieldOptions::GROUP_NAME, $field_id ) ); ?>" class="frm_long_input frmpro-input-name" value="<?php echo esc_attr( $group_name ); ?>" placeholder="<?php esc_attr_e( 'Asset Mix', 'formidable-pro' ); ?>" />
		</p>

		<p class="frm_form_field frm-mb-xs">
			<label class="frm_primary_label" for="<?php echo esc_attr( $frmpro_total_id ); ?>"><?php esc_html_e( 'Group total', 'formidable-pro' ); ?></label>
			<input type="text" id="<?php echo esc_attr( $frmpro_total_id ); ?>" name="<?php echo esc_attr( FrmProSliderFieldOptions::input_name( FrmProSliderFieldOptions::GROUP_TOTAL, $field_id ) ); ?>" inputmode="decimal" class="frm_long_input frmpro-input-total" value="<?php echo esc_attr( $group_total ); ?>" aria-describedby="<?php echo esc_attr( 'frmpro-total-error-' . $field_id ); ?>" />
		</p>

		<p id="<?php echo esc_attr( 'frmpro-total-error-' . $field_id ); ?>" class="frm_error_style frm_hidden js-frmpro-total-error" role="alert">
			<?php esc_html_e( 'The group total must be a number of 1 or more, so the previous total was kept.', 'formidable-pro' ); ?>
		</p>

		<p class="frm_form_field frm-mb-xs">
			<label class="frm_primary_label" for="<?php echo esc_attr( $frmpro_mode_id ); ?>"><?php esc_html_e( 'Total rule', 'formidable-pro' ); ?></label>
			<select id="<?php echo esc_attr( $frmpro_mode_id ); ?>" name="<?php echo esc_attr( FrmProSliderFieldOptions::input_name( FrmProSliderFieldOptions::GROUP_MODE, $field_id ) ); ?>" class="frm_long_input frmpro-input-mode">
				<?php foreach ( $mode_options as $frmpro_val => $frmpro_label ) : ?>
					<option value="<?php echo esc_attr( $frmpro_val ); ?>"<?php selected( $group_mode, $frmpro_val ); ?>><?php echo esc_html( $frmpro_label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>

		<p class="frm_error_style frm_hidden js-frmpro-group-warning" role="alert">
			<?php esc_html_e( 'These slider limits cannot satisfy the group total. Adjust the minimums, maximums, steps, or group total.', 'formidable-pro' ); ?>
		</p>

		<?php
		/*
		 * Membership, edited from here as well as from each slider's own panel.
		 * Ticking a slider puts it in this group and unticking takes it out; admin/slider.js
		 * does that by setting the other slider's own Linked group select, so the
		 * save is still Formidable's ordinary field_options cycle. Which boxes are
		 * ticked is read from those selects, the rendered attribute is only the
		 * state at page load.
		 *
		 * The rows are rendered here for the sliders on the form at page load.
		 * admin/slider.js adds, removes, reorders and renames them as sliders are
		 * changed in the builder, cloning the <template> below for a new one.
		 */
		$frmpro_member_view = FrmProAppHelper::plugin_path() . '/classes/views/frmpro-fields/back-end/slider/linked-group-member.php';
		?>
		<div class="frm_form_field frmpro-members" role="group" aria-labelledby="<?php echo esc_attr( $frmpro_members_id ); ?>">
			<span class="frm_primary_label frm-h-stack-xs" id="<?php echo esc_attr( $frmpro_members_id ); ?>">
				<span><?php esc_html_e( 'Sliders in this group', 'formidable-pro' ); ?></span>
				<span class="frm-meta-tag frm-grey-tag frm-text-xs frmpro-member-count"><?php echo esc_html( $frmpro_member_count ); ?></span>
			</span>
			<span class="frm-flex-col frm-gap-xs frm-mt-xs js-frmpro-member-list">
				<label class="frm-h-stack-xs frm-mb-0">
					<input type="checkbox" checked="checked" disabled="disabled" />
					<span class="js-frmpro-this-name"><?php echo esc_html( $frmpro_this_name ); ?></span>
					<span class="frm-text-xs frm-text-grey-500"><?php esc_html_e( '(this field)', 'formidable-pro' ); ?></span>
				</label>
				<?php
				foreach ( $candidates as $frmpro_member_id => $frmpro_candidate ) {
					$frmpro_member_name    = $frmpro_candidate['name'];
					$frmpro_member_group   = $frmpro_candidate['group_id'];
					$frmpro_member_checked = $frmpro_is_linked && $current_group_id === $frmpro_member_group;
					$frmpro_member_note    = '';

					if ( '' !== $frmpro_member_group && $current_group_id !== $frmpro_member_group ) {
						$frmpro_member_note = sprintf(
							/* translators: %s: name of the group the slider is in now. */
							__( 'in %s', 'formidable-pro' ),
							'' !== $frmpro_candidate['group_name'] ? $frmpro_candidate['group_name'] : __( 'another group', 'formidable-pro' )
						);
					}

					include $frmpro_member_view;
				}
				?>
			</span>
			<template class="js-frmpro-member-template">
				<?php
				$frmpro_member_id      = '';
				$frmpro_member_name    = '';
				$frmpro_member_group   = '';
				$frmpro_member_checked = false;
				$frmpro_member_note    = '';

				include $frmpro_member_view;
				?>
			</template>
			<span class="frm-block frm-text-xs frm-text-grey-500 frm-mt-xs"><?php esc_html_e( 'Group settings apply to all linked sliders.', 'formidable-pro' ); ?></span>
		</div>
	</div>
</div>
