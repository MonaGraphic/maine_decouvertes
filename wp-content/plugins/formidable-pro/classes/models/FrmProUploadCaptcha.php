<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Provides independent, single-use CAPTCHA verification for uploads.
 *
 * @since 7.2
 */
class FrmProUploadCaptcha extends FrmFieldCaptcha {

	/**
	 * The posted name of the single-use grant that lets the next file be uploaded after a verified one.
	 *
	 * @since 7.2
	 *
	 * @var string
	 */
	const GRANT_FIELD = 'frm_upload_captcha_grant';

	/**
	 * The grant issued for the upload being handled.
	 *
	 * @since 7.2
	 *
	 * @var array
	 */
	private static $issued_grant = array();

	/**
	 * Whether the upload being handled sent a grant that was used, changed or expired.
	 *
	 * @since 7.2
	 *
	 * @var bool
	 */
	private static $grant_rejected = false;

	/**
	 * The upload fields that already show the notice about missing CAPTCHA keys on this page.
	 *
	 * @since 7.2
	 *
	 * @var array<int, bool>
	 */
	private static $notified_fields = array();

	/**
	 * @since 7.2
	 *
	 * @param int $form_id The form containing the upload.
	 *
	 * @return bool
	 */
	public static function is_enabled( $form_id ) {
		$form = FrmForm::getOne( $form_id );
		return $form && ! empty( $form->options['upload_captcha'] );
	}

	/**
	 * Whether uploads to a field in this form must be verified.
	 * A repeater follows its parent form. An embedded form follows its own setting,
	 * since an upload request only identifies the field. Nothing is verified while the
	 * CAPTCHA provider is not set up.
	 *
	 * @since 7.2
	 *
	 * @param int $form_id The form the upload field belongs to.
	 *
	 * @return bool
	 */
	public static function is_enabled_for_field_form( $form_id ) {
		if ( self::user_is_exempt() ) {
			return false;
		}

		$form_id = self::get_setting_form_id( $form_id );
		return $form_id && self::is_enabled( $form_id ) && self::is_configured();
	}

	/**
	 * Users who can already add and edit entries in the admin are not asked to verify uploads,
	 * the same as a CAPTCHA field, which is not checked in the admin.
	 *
	 * @since 7.2
	 *
	 * @return bool
	 */
	private static function user_is_exempt() {
		return current_user_can( 'frm_edit_entries' );
	}

	/**
	 * Get the form that holds the upload CAPTCHA setting for a field's form.
	 *
	 * @since 7.2
	 *
	 * @param int $form_id The form the upload field belongs to.
	 *
	 * @return int Zero when the form does not exist.
	 */
	private static function get_setting_form_id( $form_id ) {
		$form = FrmForm::getOne( $form_id );

		if ( ! $form ) {
			return 0;
		}

		return (int) ( $form->parent_form_id ? $form->parent_form_id : $form->id );
	}

	/**
	 * Count the files sent with the current request.
	 *
	 * @since 7.2
	 *
	 * @return int
	 */
	private static function count_files_in_request() {
		$count = 0;

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		foreach ( $_FILES as $file ) {
			if ( ! isset( $file['name'] ) ) {
				continue;
			}

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			$names = (array) $file['name'];
			array_walk_recursive(
				$names,
				function ( $name ) use ( &$count ) {
					if ( '' !== $name ) {
						++$count;
					}
				}
			);
		}

		return $count;
	}

	/**
	 * Enqueues the same provider API used by CAPTCHA fields.
	 *
	 * @since 7.2
	 *
	 * @param array $field The upload field being rendered.
	 *
	 * @return array
	 */
	public static function get_client_options( $field ) {
		wp_enqueue_style( 'frm-upload-captcha', FrmProAppHelper::plugin_url() . '/css/upload-captcha.css', array(), FrmProDb::$plug_version );
		$captcha = new self( $field );
		$captcha->load_field_scripts( array() );
		$settings  = FrmCaptchaFactory::get_settings_object();
		$provider  = $settings->frm_settings->active_captcha;
		$is_altcha = 'altcha' === $provider;

		$options = array(
			// Uploads to every field that shares this setting can use the same grant.
			'form'     => self::get_setting_form_id( $field['form_id'] ),
			'provider' => $provider,
			// An empty site key makes the client fail fast when Lite cannot verify ALTCHA.
			'sitekey'  => $is_altcha && ! self::altcha_is_available() ? '' : $settings->get_pubkey(),
			'type'     => $settings->frm_settings->re_type,
			'label'    => __( 'Verify CAPTCHA to upload your file.', 'formidable-pro' ),
			'cancel'   => __( 'Cancel upload', 'formidable-pro' ),
			'error'    => __( 'Unable to verify CAPTCHA. Please try uploading the file again.', 'formidable-pro' ),
		);

		if ( $is_altcha && self::altcha_is_available() ) {
			$options['attributes'] = $settings->add_front_end_element_attributes( array(), $field );

			if ( self::altcha_has_scopes() ) {
				// A proof for an upload challenge cannot be used for an entry, and the other way around.
				$options['attributes']['data-challenge'] = FrmAltchaHelper::challenge_url( FrmAltchaChallengeHelper::SCOPE_UPLOAD );
			}
		}

		return $options;
	}

	/**
	 * Whether the active provider can verify an upload.
	 *
	 * @since 7.2
	 *
	 * @return bool
	 */
	public static function is_configured() {
		$settings = FrmCaptchaFactory::get_settings_object();

		if ( 'altcha' === $settings->frm_settings->active_captcha ) {
			return self::altcha_is_available() && $settings->has_pubkey();
		}

		return $settings->has_pubkey() && $settings->secret;
	}

	/**
	 * Tell users who can change settings that uploads to a field are not verified, because the
	 * form requires CAPTCHA for uploads but the CAPTCHA provider is not set up. Uploads are allowed
	 * then, like a CAPTCHA field, which is not checked without keys. Visitors see nothing.
	 *
	 * The notice is shown once per field on a page, so repeater rows and a form shown twice do
	 * not repeat it.
	 *
	 * @since 7.2
	 *
	 * @param array $field The upload field being rendered.
	 *
	 * @return void
	 */
	public static function maybe_show_not_configured_notice( $field ) {
		$field_id = (int) $field['id'];

		if ( FrmAppHelper::is_admin() || isset( self::$notified_fields[ $field_id ] ) || ! current_user_can( 'frm_change_settings' ) ) {
			return;
		}

		$form_id = self::get_setting_form_id( $field['form_id'] );

		if ( ! $form_id || ! self::is_enabled( $form_id ) || self::is_configured() ) {
			return;
		}

		self::$notified_fields[ $field_id ] = true;

		if ( 'altcha' === FrmAppHelper::get_settings()->active_captcha ) {
			/* translators: %1$s: Opening anchor tag, %2$s: Closing anchor tag */
			$message = __( 'CAPTCHA is not checked for file uploads on this form, because the selected CAPTCHA provider is not supported by your version of Formidable Forms. Update Formidable Forms or choose another provider in %1$sGlobal Spam Settings%2$s.', 'formidable-pro' ); // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
		} else {
			/* translators: %1$s: Opening anchor tag, %2$s: Closing anchor tag */
			$message = __( 'CAPTCHA is not checked for file uploads on this form, because the CAPTCHA keys are missing. Add your keys in %1$sGlobal Spam Settings%2$s.', 'formidable-pro' ); // phpcs:ignore SlevomatCodingStandard.Files.LineLength.LineTooLong
		}
		?>
		<div class="frm_description frm-upload-captcha-notice" role="note">
			<?php
			printf(
				esc_html( $message ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=formidable-settings&t=captcha_settings' ) ) . '">',
				'</a>'
			);
			echo ' ';
			esc_html_e( 'Only users who can change Formidable settings see this message.', 'formidable-pro' );
			?>
		</div>
		<?php
	}

	/**
	 * Whether the installed Lite version can issue and spend ALTCHA proofs.
	 *
	 * @since 7.2
	 *
	 * @return bool
	 */
	private static function altcha_is_available() {
		return class_exists( 'FrmAltchaChallengeHelper' ) && class_exists( 'FrmAltchaReplayHelper' );
	}

	/**
	 * Whether the installed Lite version issues ALTCHA challenges for uploads that cannot be used for entries.
	 *
	 * @since 7.2
	 *
	 * @return bool
	 */
	private static function altcha_has_scopes() {
		return defined( 'FrmAltchaChallengeHelper::SCOPE_UPLOAD' );
	}

	/**
	 * Validates uploads independently of field visibility and CAPTCHA nonces.
	 *
	 * @since 7.2
	 *
	 * @param object $field  The upload field from the database.
	 * @param array  $errors Upload errors, passed by reference.
	 *
	 * @return bool
	 */
	public static function validate_upload( $field, &$errors ) {
		// Reset first, so an upload that is not verified never reports the grant of an earlier one.
		self::$issued_grant   = array();
		self::$grant_rejected = false;
		$form_id              = self::get_setting_form_id( $field->form_id );

		if ( ! $form_id ) {
			return false;
		}

		// Like a CAPTCHA field, which is not checked without provider keys, do not block uploads
		// with a verification that could never succeed.
		if ( self::user_is_exempt() || ! self::is_enabled( $form_id ) || ! self::is_configured() ) {
			return true;
		}

		$error = __( 'Unable to verify CAPTCHA. Please try uploading the file again.', 'formidable-pro' );

		if ( self::count_files_in_request() > 1 ) {
			// A token or grant verifies a single file. Do not spend it on a request that carries several.
			$errors[ 'field' . $field->temp_id ] = $error;
			return false;
		}

		$grant = FrmAppHelper::get_param( self::GRANT_FIELD, '', 'post', 'sanitize_text_field' );

		if ( '' !== $grant ) {
			// A verified upload lets the next file through without another challenge. The grant
			// can only be used once, and the one issued in its place expires at the same time and
			// counts one more file, so a single verification covers a limited number of files.
			$claimed = self::claim_grant( $grant, $form_id );

			if ( $claimed ) {
				self::issue_grant( $form_id, $claimed['expires'], $claimed['files'] + 1 );
				return true;
			}

			self::$grant_rejected = true;
		}

		$settings = FrmCaptchaFactory::get_settings_object();
		$token    = FrmAppHelper::get_param( 'frm_upload_captcha', '', 'post', 'sanitize_text_field' );
		$valid    = false;
		$expires  = time() + (int) apply_filters( 'frm_upload_captcha_lifetime', 2 * MINUTE_IN_SECONDS, $form_id );

		if ( $token && 'altcha' === $settings->frm_settings->active_captcha ) {
			$valid = self::validate_altcha( $token, $expires );
		} elseif ( $token && $settings->secret && $settings->has_pubkey() ) {
			$response = wp_remote_post(
				$settings->endpoint,
				array(
					'body' => array(
						'secret'   => $settings->secret,
						'response' => $token,
						'remoteip' => FrmAppHelper::get_ip_address(),
					),
				)
			);

			if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
				$result = json_decode( wp_remote_retrieve_body( $response ), true );
				$valid  = is_array( $result ) && isset( $result['success'] ) && true === $result['success'];

				if ( $valid && 'recaptcha' === $settings->frm_settings->active_captcha && 'v3' === $settings->frm_settings->re_type ) {
					$valid = isset( $result['score'], $result['action'] ) && is_numeric( $result['score'] )
						&& (float) $result['score'] >= (float) $settings->frm_settings->re_threshold
						&& 'frm_upload' === $result['action'];
				}
			}
		}

		if ( ! $valid ) {
			$errors[ 'field' . $field->temp_id ] = $error;
			return false;
		}

		self::issue_grant( $form_id, $expires, 1 );

		return true;
	}

	/**
	 * Gets how many files one CAPTCHA verification can upload, including the verified file.
	 *
	 * @since 7.2
	 *
	 * @param int $form_id The form that holds the upload CAPTCHA setting.
	 *
	 * @return int
	 */
	public static function get_files_per_verification( $form_id ) {
		/**
		 * Filters how many files one CAPTCHA verification can upload before another is needed.
		 * Use 1 to verify every file.
		 *
		 * @since 7.2
		 *
		 * @param int $files   The number of files, including the verified file. Default 10.
		 * @param int $form_id The form that holds the upload CAPTCHA setting.
		 */
		return max( 1, (int) apply_filters( 'frm_upload_captcha_files_per_verification', 10, $form_id ) );
	}

	/**
	 * Whether the upload being handled sent a grant that was already used, changed or expired.
	 *
	 * The browser then verifies the file with a new CAPTCHA, for example when two files were
	 * sent with the same grant at the same time.
	 *
	 * @since 7.2
	 *
	 * @return bool
	 */
	public static function grant_was_rejected() {
		return self::$grant_rejected;
	}

	/**
	 * Issue a grant for the next file, when used grants can be remembered.
	 *
	 * @since 7.2
	 *
	 * @param int $form_id The form that holds the upload CAPTCHA setting.
	 * @param int $expires When the grant expires, as a Unix timestamp.
	 * @param int $files   How many files the verification has uploaded, including this one.
	 *
	 * @return void
	 */
	private static function issue_grant( $form_id, $expires, $files ) {
		// Without storage for used grants, a grant could be replayed. Every file is verified instead.
		if ( ! class_exists( 'FrmAltchaReplayHelper' ) ) {
			return;
		}

		// After the last file a verification covers, the next file needs a new CAPTCHA.
		if ( $files >= self::get_files_per_verification( $form_id ) ) {
			return;
		}

		self::$issued_grant = array(
			'token' => self::create_grant( $form_id, $expires, $files ),
			'ttl'   => max( 0, $expires - time() ),
		);
	}

	/**
	 * Gets the grant issued by the last verified upload, to send back to the browser.
	 *
	 * @since 7.2
	 *
	 * @return array Empty when the upload was not verified.
	 */
	public static function get_issued_grant() {
		return self::$issued_grant;
	}

	/**
	 * Creates a signed grant for later uploads to a form.
	 *
	 * @since 7.2
	 *
	 * @param int $form_id The form that holds the upload CAPTCHA setting.
	 * @param int $expires When the grant expires, as a Unix timestamp.
	 * @param int $files   How many files the verification has uploaded.
	 *
	 * @return string
	 */
	private static function create_grant( $form_id, $expires, $files ) {
		$data = (int) $form_id . '.' . (int) $expires . '.' . (int) $files . '.' . wp_generate_password( 16, false );
		return $data . '.' . self::sign_grant( $data );
	}

	/**
	 * @since 7.2
	 *
	 * @param string $data The grant without its signature.
	 *
	 * @return string
	 */
	private static function sign_grant( $data ) {
		$signature = hash_hmac( 'sha256', 'frm_upload_captcha|' . $data, wp_salt( 'nonce' ) );

		// PHP 7 returns false for an unknown algorithm.
		return false === $signature ? '' : $signature;
	}

	/**
	 * Use an unchanged grant for this form that has not expired. Each grant can be used once.
	 *
	 * Used grants are remembered in the same table as used ALTCHA solutions, which works for
	 * every CAPTCHA provider. Its primary key means two uploads sent with the same grant at the
	 * same time cannot both be verified.
	 *
	 * @since 7.2
	 *
	 * @param string $grant   The posted grant.
	 * @param int    $form_id The form that holds the upload CAPTCHA setting.
	 *
	 * @return array When the grant expires and how many files it has uploaded, or empty when it cannot be used.
	 */
	private static function claim_grant( $grant, $form_id ) {
		$parts = explode( '.', $grant );

		if ( 5 !== count( $parts ) || ! class_exists( 'FrmAltchaReplayHelper' ) ) {
			return array();
		}

		$signature = array_pop( $parts );
		$data      = implode( '.', $parts );
		$expires   = (int) $parts[1];

		if ( ! hash_equals( self::sign_grant( $data ), $signature ) || (int) $parts[0] !== (int) $form_id || $expires < time() ) {
			return array();
		}

		if ( ! FrmAltchaReplayHelper::claim( hash( 'sha256', 'frm_upload_captcha_grant|' . $data ), $expires ) ) {
			return array();
		}

		return array(
			'expires' => $expires,
			'files'   => (int) $parts[2],
		);
	}

	/**
	 * Spend an ALTCHA solution for uploads, without spending it for the form.
	 *
	 * When Lite issues upload challenges, only a proof for one verifies, and it is spent. Older
	 * Lite versions give the upload widget and a CAPTCHA field the same challenges, so a proof
	 * cannot tell which one it came from. It is then marked as used for uploads only, so a form's
	 * own proof sent here can still be used when the entry is submitted. A proof the form already
	 * spent is rejected.
	 *
	 * @since 7.2
	 *
	 * @param string $token   The upload's proof of work.
	 * @param int    $expires When the upload grant expires, passed by reference. Shortened to the proof's expiry when it is sooner.
	 *
	 * @return bool
	 */
	private static function validate_altcha( $token, &$expires ) {
		if ( ! self::altcha_is_available() ) {
			return false;
		}

		if ( self::altcha_has_scopes() ) {
			$result = FrmAltchaChallengeHelper::verify( $token, FrmAltchaChallengeHelper::SCOPE_UPLOAD );

			if ( ! $result['verified'] ) {
				return false;
			}

			$expires = min( $expires, $result['expires'] );

			return FrmAltchaReplayHelper::claim( $result['id'], $result['expires'] );
		}

		$result = FrmAltchaChallengeHelper::verify( $token );

		if ( ! $result['verified'] || FrmAltchaReplayHelper::is_used( $result['id'] ) ) {
			return false;
		}

		$expires = min( $expires, $result['expires'] );

		return FrmAltchaReplayHelper::claim( hash( 'sha256', 'frm_upload_captcha|' . $result['id'] ), $result['expires'] );
	}
}
