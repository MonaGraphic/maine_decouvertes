<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * @since 3.0
 */
class FrmProFieldRte extends FrmFieldType {

	/**
	 * @var string
	 *
	 * @since 3.0
	 */
	protected $type = 'rte';

	/**
	 * @var bool
	 */
	protected $array_allowed = false;

	protected function include_form_builder_file() {
		return FrmProAppHelper::plugin_path() . '/classes/views/frmpro-fields/back-end/field-' . $this->type . '.php';
	}

	protected function field_settings_for_type() {
		$settings = array(
			'size'           => true,
			'unique'         => true,
			'read_only'      => true,
			'clear_on_focus' => true,
			'invalid'        => true,
		);

		FrmProFieldsHelper::fill_default_field_display( $settings );
		return $settings;
	}

	protected function extra_field_opts() {
		return array(
			'max'              => 7,
			'rich_text_editor' => '',
			'rte_hide_links'   => 0,
			'rte_hide_source'  => 0,
			'rte_media'        => 0,
		);
	}

	/**
	 * Describes the HTML that survives the current submitter's sanitizer.
	 *
	 * @since 7.2
	 *
	 * @param bool $allow_media Whether WordPress media selection is enabled.
	 *
	 * @return array
	 */
	public static function get_tiptap_policy( $allow_media = false ) {
		$tags = array(
			'p',
			'br',
			'strong',
			'b',
			'em',
			'i',
			'u',
			's',
			'del',
			'ins',
			'ul',
			'ol',
			'li',
			'blockquote',
			'pre',
			'code',
			'hr',
			'h1',
			'h2',
			'h3',
			'h4',
			'h5',
			'h6',
			'span',
			'mark',
			'a',
			'div',
		);

		if ( $allow_media ) {
			$tags[] = 'img';
		}

		$policy  = array();
		$samples = array();

		foreach ( $tags as $tag ) {
			$attributes = array(
				'class' => 'frm-editor',
				'id'    => 'frm-editor',
				'title' => 'Editor',
				'style' => 'color: #ff0000; background-color: #ffff00; text-align: center; margin-left: 30px;'
					. ' font-family: Arial; font-size: 18px; line-height: 1.5; font-weight: bold; font-style: italic; text-decoration: underline;',
			);

			if ( 'a' === $tag ) {
				$attributes += array(
					'href'   => 'https://example.com/',
					'target' => '_blank',
					'rel'    => 'noopener noreferrer',
				);
			} elseif ( 'img' === $tag ) {
				$attributes += array(
					'src'    => 'https://example.com/image.jpg',
					'alt'    => 'Image',
					'width'  => '100',
					'height' => '100',
				);
			} elseif ( 'ol' === $tag ) {
				$attributes['start'] = '2';
			} elseif ( 'mark' === $tag ) {
				$attributes['data-color'] = '#ffff00';
			} elseif ( in_array( $tag, array( 'del', 'ins' ), true ) ) {
				$attributes['datetime'] = '2026-01-01';
			}

			$end       = in_array( $tag, array( 'br', 'hr', 'img' ), true ) ? '' : 'text</' . $tag . '>';
			$samples[] = '<' . $tag . FrmAppHelper::array_to_html_params( $attributes ) . '>' . $end;
		}

		$html  = implode( '', $samples );
		$added = self::allow_rich_text_tags();
		FrmAppHelper::sanitize_with_html( $html );
		self::remove_rich_text_tags( $added );
		preg_match_all( '/<([a-z][a-z0-9]*)\b([^>]*)>/', $html, $matches, PREG_SET_ORDER );

		$protocols = wp_allowed_protocols();

		foreach ( $matches as $match ) {
			$kept   = wp_kses_hair( $match[2], $protocols );
			$styles = array();

			if ( isset( $kept['style']['value'] ) ) {
				foreach ( explode( ';', $kept['style']['value'] ) as $declaration ) {
					$parts = explode( ':', $declaration, 2 );

					if ( count( $parts ) > 1 ) {
						$styles[] = trim( $parts[0] );
					}
				}
			}

			$policy[ $match[1] ] = array(
				'attributes' => array_keys( $kept ),
				'styles'     => $styles,
			);
		}

		return $policy;
	}

	/**
	 * Adds the formatting tags offered by the modern toolbar to the submission sanitizer.
	 * Pro also adds them when a form is displayed, but a submission without AJAX is
	 * sanitized before that.
	 *
	 * @since 7.2
	 *
	 * @return bool True if the tags were added by this call.
	 */
	private static function allow_rich_text_tags() {
		$callback = 'FrmProEntriesController::allow_rich_text_field_tags';

		if ( false !== has_filter( 'frm_allowed_form_input_html', $callback ) ) {
			return false;
		}

		add_filter( 'frm_allowed_form_input_html', $callback, 9 );
		return true;
	}

	/**
	 * Removes the formatting tags added by allow_rich_text_tags().
	 *
	 * @since 7.2
	 *
	 * @param bool $added Whether allow_rich_text_tags() added the tags.
	 *
	 * @return void
	 */
	private static function remove_rich_text_tags( $added ) {
		if ( $added ) {
			remove_filter( 'frm_allowed_form_input_html', 'FrmProEntriesController::allow_rich_text_field_tags', 9 );
		}
	}

	/**
	 * Keeps the formatting the modern toolbar offers when the value is saved.
	 *
	 * @since 7.2
	 *
	 * @param array|string $value Submitted value.
	 *
	 * @return void
	 */
	public function sanitize_value( &$value ) {
		$added = $this->field && self::use_tiptap( (array) $this->field ) && self::allow_rich_text_tags();
		parent::sanitize_value( $value );
		self::remove_rich_text_tags( $added );
	}

	/**
	 * Gets readable text for rich text word and character limits.
	 *
	 * @since 7.2
	 *
	 * @param string $html Submitted HTML.
	 *
	 * @return string
	 */
	public static function get_plain_text( $html ) {
		// Browsers submit textarea line breaks as \r\n, but count them as one character.
		$text = str_replace( array( "\r\n", "\r" ), "\n", $html );
		$text = preg_replace( '/<br\b[^>]*>|<\/(?:p|div|li|h[1-6]|blockquote|pre)>/i', "\n", $text );
		// Preserve user-entered spaces while WordPress removes the HTML tags.
		$text = substr( wp_strip_all_tags( 'x' . $text . 'x' ), 1, -1 );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( "\xc2\xa0", ' ', $text );
		return rtrim( preg_replace( '/\n+/', "\n", $text ), "\n" );
	}

	/**
	 * Applies existing content limit settings to readable text, including API submissions.
	 *
	 * @since 7.2
	 *
	 * @param array $args Field validation arguments.
	 *
	 * @return array
	 */
	public function validate( $args ) {
		// The WordPress editor has no counter, so it keeps accepting any length as before.
		$limit    = $this->field && self::use_tiptap( (array) $this->field ) ? (int) FrmField::get_option( $this->field, 'max_limit' ) : 0;
		$required = ! empty( $this->field->required ) && ! FrmField::is_read_only( $this->field );

		if ( ! is_string( $args['value'] ) || ( ! $required && $limit <= 0 ) ) {
			return array();
		}

		$text = self::get_plain_text( $args['value'] );

		if ( $required && '' === trim( $text ) && ! self::has_visible_element( $args['value'] ) ) {
			return array( 'field' . $args['id'] => FrmFieldsHelper::get_error_msg( $this->field, 'blank' ) );
		}

		if ( $limit <= 0 ) {
			return array();
		}

		if ( 'word' === FrmField::get_option( $this->field, 'max_limit_type' ) ) {
			$words  = preg_split( '/\s+/u', trim( $text ), -1, PREG_SPLIT_NO_EMPTY );
			$length = is_array( $words ) ? count( $words ) : 0;
		} else {
			$length = FrmAppHelper::mb_function( array( 'mb_strlen', 'strlen' ), array( $text ) );
		}

		if ( $length <= $limit ) {
			return array();
		}

		return array( 'field' . $args['id'] => self::get_limit_message( $this->field ) );
	}

	/**
	 * Checks whether HTML without text still contains visible content after sanitization.
	 *
	 * @since 7.2
	 *
	 * @param string $html Submitted HTML.
	 *
	 * @return bool
	 */
	private static function has_visible_element( $html ) {
		FrmAppHelper::sanitize_with_html( $html );
		$markup = new WP_HTML_Tag_Processor( $html );

		while ( $markup->next_tag() ) {
			if ( 'HR' === $markup->get_tag() ) {
				return true;
			}

			if ( ! in_array( $markup->get_tag(), array( 'IMG', 'VIDEO', 'AUDIO', 'IFRAME', 'SOURCE' ), true ) ) {
				continue;
			}

			$source = $markup->get_attribute( 'src' );

			if ( is_string( $source ) && '' !== trim( $source ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Gets the validation message shared by the browser and server.
	 *
	 * @since 7.2
	 *
	 * @param array|object $field Rich text field settings.
	 *
	 * @return string
	 */
	public static function get_limit_message( $field ) {
		$invalid = FrmField::get_option( $field, 'invalid' );

		// Front-end field arrays carry the default invalid message, so only a customized one replaces the limit message.
		if ( is_string( $invalid ) && '' !== $invalid && FrmFieldsHelper::default_invalid_msg( $field ) !== $invalid ) {
			return FrmFieldsHelper::get_error_msg( $field, 'invalid' );
		}

		$unit = 'word' === FrmField::get_option( $field, 'max_limit_type' ) ? __( 'words', 'formidable-pro' ) : __( 'characters', 'formidable-pro' );
		/* translators: %1$d: Maximum length, %2$s: Words or characters. */
		return sprintf( __( 'Please enter no more than %1$d %2$s.', 'formidable-pro' ), (int) FrmField::get_option( $field, 'max_limit' ), $unit );
	}

	/**
	 * Displays the front-end editor selection.
	 *
	 * @since 7.2
	 *
	 * @param array $args Includes 'field', 'display', and 'values'.
	 *
	 * @return void
	 */
	public function show_primary_options( $args ) {
		$field = $args['field'];
		include FrmProAppHelper::plugin_path() . '/classes/views/frmpro-fields/back-end/rte-editor.php';

		parent::show_primary_options( $args );
	}

	/**
	 * Gets the editor used by fields that follow the global setting.
	 * Existing TinyMCE customizations keep the WordPress editor.
	 *
	 * @since 7.2
	 *
	 * @return string Either tiptap or wordpress.
	 */
	public static function get_default_editor() {
		if ( 'wordpress' === FrmProAppHelper::get_settings()->rich_text_editor || self::is_classic_editor_forced() ) {
			return 'wordpress';
		}

		return 'tiptap';
	}

	/**
	 * Checks whether a TinyMCE customization keeps the WordPress editor regardless of the global setting.
	 *
	 * @since 7.2
	 *
	 * @return bool
	 */
	public static function is_classic_editor_forced() {
		global $wp_filter;

		if ( empty( $wp_filter['frm_rte_options'] ) ) {
			return false;
		}

		// The visual styler adds its own callback, which must not change the editor it previews.
		$own_callback = array( 'FrmProStylesPreviewHelper', 'clear_tinymce_init_callback' );

		foreach ( $wp_filter['frm_rte_options']->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( $own_callback !== $callback['function'] ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Keeps existing TinyMCE customizations on the WordPress editor by default.
	 *
	 * @since 7.2
	 *
	 * @param array $field Rich text field settings.
	 *
	 * @return bool
	 */
	public static function use_tiptap( $field ) {
		$editor = $field['rich_text_editor'] ?? $field['field_options']['rich_text_editor'] ?? '';

		if ( '' === $editor ) {
			$editor = self::get_default_editor();
		}

		/**
		 * Selects the front-end rich text editor.
		 *
		 * @since 7.2
		 *
		 * @param string $editor Editor name, either tiptap or wordpress.
		 * @param array  $field  Rich text field settings.
		 */
		return 'tiptap' === apply_filters( 'frm_rte_editor', $editor, $field );
	}

	/**
	 * Loads the locally bundled editor only for forms using it.
	 *
	 * @since 7.2
	 *
	 * @return void
	 */
	public static function enqueue_tiptap() {
		$url = FrmProAppHelper::plugin_url();

		if ( ! wp_script_is( 'formidable_dom', 'registered' ) ) {
			wp_register_script( 'formidable_dom', FrmAppHelper::plugin_url() . '/js/admin/dom.js', array( 'jquery', 'wp-i18n' ), FrmAppHelper::plugin_version(), true );
		}

		wp_enqueue_script( 'frm-tiptap', $url . '/js/frm-tiptap.js', array( 'wp-i18n', 'formidable_dom', 'quicktags', 'wp-autop' ), FrmProDb::$plug_version, true );
		wp_set_script_translations( 'frm-tiptap', 'formidable-pro', FrmProAppHelper::plugin_path() . '/languages' );
		wp_enqueue_style( 'frm-tiptap', $url . '/css/frm-tiptap.css', array(), FrmProDb::$plug_version );
	}

	/**
	 * @param array|string $value
	 * @param array        $atts
	 *
	 * @return array|string
	 */
	protected function prepare_display_value( $value, $atts ) {
		if ( is_string( $value ) ) {
			$value = $this->maybe_process_gallery_shortcode( $value );
		}
		FrmFieldsHelper::run_wpautop( $atts, $value );
		return $value;
	}

	/**
	 * When media_buttons is turned on process the shortcode (see https://formidableforms.com/knowledgebase/frm_rte_options/#kb-add-media-button-to-tinymce-editor).
	 *
	 * @param string $value
	 *
	 * @return string
	 */
	private function maybe_process_gallery_shortcode( $value ) {
		if ( ! $this->should_process_gallery_shortcode( $value ) ) {
			return $value;
		}

		$pattern = get_shortcode_regex( array( 'gallery' ) );
		return preg_replace_callback(
			"/$pattern/",
			function ( $match ) {
				$attr = shortcode_parse_atts( $match[3] );
				return gallery_shortcode( $attr );
			},
			$value
		);
	}

	/**
	 * Only process gallery shortcodes if one can be detected, and if media_buttons are enabled for field.
	 *
	 * @param string $value
	 *
	 * @return bool True if the value should be processed.
	 */
	private function should_process_gallery_shortcode( $value ) {
		return str_contains( $value, '[gallery' ) && $this->media_buttons_are_turned_on_for_field();
	}

	/**
	 * @return bool True if the media_buttons feature has been turned on via the frm_rte_options filter.
	 */
	private function media_buttons_are_turned_on_for_field() {
		// include every default to safely hook into frm_rte_options, but we only need to check how $options['media_buttons'] comes back.
		$default_options = array(
			'textarea_name' => $this->field->name,
			'editor_class'  => $this->field->default_value !== '' ? 'frm_has_default' : '',
			'dfw'           => FrmAppHelper::is_admin(),
			'media_buttons' => false,
			'textarea_rows' => ! empty( $this->field->max ) ? $this->field->max : '',
			'tinymce'       => array(
				'init_instance_callback' => 'frmProForm.changeRte',
			),
		);
		$options         = apply_filters( 'frm_rte_options', $default_options, (array) $this->field );
		return ! empty( $options['media_buttons'] );
	}

	/**
	 * Hides text editing tab and toolbar from tinymce editor.
	 *
	 * @param array $e_args
	 */
	public static function turnoff_tinymce_controls( &$e_args ) {
		$e_args['tinymce']['readonly'] = 1;
		$e_args['tinymce']['toolbar']  = false;
		$e_args['tinymce']['resize']   = false;
		$e_args['quicktags']           = false;
	}

	/**
	 * Encodes both double and single quotes in content.
	 *
	 * @since 6.16
	 *
	 * @param string $content
	 *
	 * @return string
	 */
	public static function encode_all_quote_types( $content ) {
		$content = htmlspecialchars_decode( $content, ENT_NOQUOTES );
		return htmlspecialchars( $content, ENT_QUOTES, get_option( 'blog_charset' ), false );
	}

	protected function include_front_form_file() {
		return FrmProAppHelper::plugin_path() . '/classes/views/frmpro-fields/front-end/rte.php';
	}

	/**
	 * Enqueues missing media gallery scripts, that happens when 'wp_editor()' is called in post edit page.
	 * Related issue: #4392
	 * Otherwise the featured image pop up is broken when previewing a rich text field in the Gutenberg editor.
	 *
	 * @since 6.5
	 *
	 * @return void
	 */
	public static function enqueue_missing_media_gallery_scripts() {
		global $pagenow;

		if ( 'post.php' !== $pagenow ) {
			return;
		}

		if ( wp_script_is( 'media-audiovideo', 'enqueued' ) && wp_style_is( 'media-views', 'enqueued' ) ) {
			return;
		}

		global $frm_vars;

		if ( empty( $frm_vars['forms_loaded'] ) ) {
			return;
		}

		$forms_loaded = array_filter( $frm_vars['forms_loaded'], 'is_object' );

		$forms_loaded = array_unique( wp_list_pluck( $forms_loaded, 'id' ) );
		$rte_fields   = FrmDb::get_var(
			'frm_fields',
			array(
				'form_id' => $forms_loaded,
				'type'    => 'rte',
			),
			'id'
		);

		if ( ! $rte_fields ) {
			return;
		}

		wp_enqueue_style( 'media-views' );
		wp_enqueue_script( 'media-audiovideo' );
	}

	/**
	 * If submitting with Ajax or on preview page and tinymce is not loaded yet, load it now
	 *
	 * @param array $args
	 *
	 * @return void
	 */
	protected function load_field_scripts( $args ) {
		if ( FrmAppHelper::is_admin() ) {
			return;
		}

		if ( self::use_tiptap( (array) $this->field ) ) {
			self::enqueue_tiptap();
			return;
		}

		global $frm_vars;
		$load_scripts = ( FrmAppHelper::doing_ajax() || FrmAppHelper::is_preview_page() ) && empty( $frm_vars['tinymce_loaded'] );

		if ( ! $load_scripts ) {
			return;
		}

		add_action( 'wp_print_footer_scripts', '_WP_Editors::editor_js', 50 );
		add_action( 'wp_print_footer_scripts', '_WP_Editors::enqueue_scripts', 1 );
		$frm_vars['tinymce_loaded'] = true;
	}

	/**
	 * Load default editor scripts when ajax form includes an RTE field.
	 *
	 * @since 4.06.02
	 */
	public function load_default_rte_script() {
		if ( ! FrmAppHelper::is_admin() && $this->field && self::use_tiptap( (array) $this->field ) ) {
			self::enqueue_tiptap();

			if ( current_user_can( 'upload_files' ) && FrmField::get_option( $this->field, 'rte_media' ) ) {
				wp_enqueue_media();
			}

			return;
		}

		global $frm_vars;

		if ( ! empty( $frm_vars['tinymce_loaded'] ) ) {
			// It's already been loaded on the page.
			return;
		}

		wp_enqueue_editor();

		if ( ! FrmAppHelper::is_preview_page() ) {
			return;
		}

		// Call the right hooks instead of admin hooks.
		add_action( 'wp_print_footer_scripts', '_WP_Editors::force_uncompressed_tinymce', 1 );
		add_action( 'wp_print_footer_scripts', '_WP_Editors::print_default_editor_scripts', 45 );
	}

	/**
	 * Overriding the default behavior for rich text field as the trigger for it is added in the frontend.
	 *
	 * @param array $field
	 *
	 * @return void
	 */
	public function display_smart_values_modal_trigger_icon( $field ) {}

	/**
	 * Allows adding extra html attributes to field default value setting field.
	 *
	 * @since 5.5.7
	 *
	 * @param array $field
	 *
	 * @return void
	 */
	public function echo_field_default_setting_attributes( $field ) {
		$params = array(
			'data-modal-trigger-title' => __( 'Toggle Options', 'formidable' ),
			'data-html-id'             => 'frm_default_value_' . absint( $field['id'] ),
			'data-changeme'            => 'field_' . esc_attr( $field['field_key'] ),
		);
		FrmAppHelper::array_to_html_params( $params, true );
	}

	/**
	 * @since 5.5.7
	 *
	 * @param array  $field
	 * @param string $default_name
	 * @param mixed  $default_value
	 *
	 * @return void
	 */
	public function show_default_value_field( $field, $default_name, $default_value ) {
		$media_buttons_action = remove_action( 'media_buttons', 'FrmFormsController::insert_form_button' );

		$e_args = array(
			'textarea_name' => $default_name,
			'textarea_rows' => 7,
		);
		wp_editor( $field['default_value'], 'frm_default_value_' . absint( $field['id'] ), $e_args );

		if ( $media_buttons_action ) {
			add_action( 'media_buttons', 'FrmFormsController::insert_form_button' );
		}
	}

	/**
	 * Print WordPress media templates so editing in place does not trigger a "Uncaught Error: Template not found: #tmpl-media-selection" error when the media button is clicked.
	 *
	 * @since 6.1
	 *
	 * @param array $e_args TinyMce editor options.
	 *
	 * @return void
	 */
	public static function maybe_print_media_templates( $e_args ) {
		global $frm_vars;

		if ( empty( $frm_vars['inplace_edit'] ) ) {
			return;
		}

		$action = self::class . '::print_media_templates';

		if ( ! empty( $e_args['media_buttons'] ) && ! has_action( 'wp_enqueue_editor', $action ) ) {
			add_action( 'wp_enqueue_editor', $action );
		}
	}

	/**
	 * @since 6.1
	 *
	 * @return void
	 */
	public static function print_media_templates() {
		wp_print_media_templates();
	}

	/**
	 * We should hide the link button for RTE fields when the user does not have permission to submit
	 * links.
	 *
	 * @since 6.23
	 *
	 * @return bool
	 */
	public static function should_hide_link_button() {
		$html = '<a href="https://example.com/">link</a>';
		FrmAppHelper::sanitize_with_html( $html );

		return ! str_contains( $html, 'href="https://example.com/"' );
	}
}
