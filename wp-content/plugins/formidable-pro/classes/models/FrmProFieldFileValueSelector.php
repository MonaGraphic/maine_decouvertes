<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * The value input of a field condition on a File Upload field. The comparison, "has a file"
 * or "has no file", says it all, so the value is always empty.
 *
 * @since 7.1
 */
class FrmProFieldFileValueSelector extends FrmProFieldValueSelector {

	/**
	 * Display the field value selector
	 *
	 * @since 7.1
	 *
	 * @return void
	 */
	public function display() {
		if ( 'form_actions' === $this->source ) {
			// Form action conditions keep the text input they had before.
			parent::display();
			return;
		}

		echo '<input type="hidden" name="' . esc_attr( $this->html_name ) . '" value="" />';
	}
}
