<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmProUploadSession {

	const INPUT_NAME = 'frm_upload_session';

	/**
	 * Whether the session table exists, checked once per request.
	 *
	 * @since 7.2
	 *
	 * @var bool|null
	 */
	private static $table_exists;

	/**
	 * @since 7.2
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'frm_upload_sessions';
	}

	/**
	 * Install the upload session table during the Pro database upgrade.
	 *
	 * @since 7.2
	 *
	 * @return bool Whether the table is available.
	 */
	public static function install() {
		global $wpdb;

		self::$table_exists = null;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table = self::table_name();
		dbDelta(
			$wpdb->prepare(
				'CREATE TABLE %i (
					session_key char(64) NOT NULL,
					last_activity bigint(20) unsigned NOT NULL,
					PRIMARY KEY  (session_key),
					KEY last_activity (last_activity)
				)',
				$table
			) . ' ' . $wpdb->get_charset_collate() . ';'
		);

		return false !== $wpdb->query( $wpdb->prepare( 'SELECT session_key, last_activity FROM %i LIMIT 0', $table ) );
	}

	/**
	 * @since 7.2
	 *
	 * @return int Idle period in seconds.
	 */
	public static function idle_period() {
		return self::get_period( 'frm_delete_temp_files_period', '-3 hours' );
	}

	/**
	 * @since 7.2
	 *
	 * @return int Maximum attachment age in seconds.
	 */
	public static function max_age() {
		return self::get_period( 'frm_delete_temp_files_max_age', '-1 day' );
	}

	/**
	 * @since 7.2
	 *
	 * @param string $filter Filter for the relative date expression.
	 * @param string $default Default relative date expression.
	 *
	 * @return int
	 */
	private static function get_period( $filter, $default ) {
		$now    = time();
		$cutoff = strtotime( apply_filters( $filter, $default ), $now );

		if ( false === $cutoff || $cutoff >= $now ) {
			$cutoff = strtotime( $default, $now );
		}

		return $now - (int) $cutoff;
	}

	/**
	 * Return the browser-generated capability for this form instance.
	 *
	 * @since 7.2
	 *
	 * @return string
	 */
	private static function get_request_token() {
		$token = FrmAppHelper::get_post_param( self::INPUT_NAME, '', 'sanitize_text_field' );
		return is_string( $token ) && preg_match( '/\A[a-f0-9]{32}\z/', $token ) ? $token : '';
	}

	/**
	 * Read the current activity timestamp directly so cron sees concurrent refreshes.
	 *
	 * @since 7.2
	 *
	 * @param string $session Hashed upload session capability.
	 *
	 * @return int Timestamp, or zero when the session does not exist.
	 */
	private static function last_activity( $session ) {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT last_activity FROM %i WHERE session_key = %s', self::table_name(), $session )
		);
	}

	/**
	 * Associate new temporary attachments with the form instance that uploaded them.
	 *
	 * @since 7.2
	 *
	 * @param array<int> $media_ids IDs of newly uploaded attachments.
	 *
	 * @return void
	 */
	public static function record_upload( $media_ids ) {
		$token = self::get_request_token();

		if ( '' === $token ) {
			return;
		}

		global $wpdb;
		$session = hash( 'sha256', $token );
		$saved   = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (session_key, last_activity) VALUES (%s, %d)
				ON DUPLICATE KEY UPDATE last_activity = GREATEST(last_activity, VALUES(last_activity))',
				self::table_name(),
				$session,
				time()
			)
		);

		if ( false === $saved ) {
			return;
		}

		foreach ( $media_ids as $media_id ) {
			update_post_meta( $media_id, '_frm_temporary_session', $session );
		}
	}

	/**
	 * Refresh an existing session. The token is the capability, so this also works
	 * for logged-out visitors on cached pages without accepting arbitrary file IDs.
	 *
	 * @since 7.2
	 *
	 * @return bool Whether the request had an existing upload session.
	 */
	public static function refresh() {
		$token = self::get_request_token();

		if ( '' === $token ) {
			return false;
		}

		global $wpdb;
		$session = hash( 'sha256', $token );
		$updated = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET last_activity = GREATEST(last_activity, %d) WHERE session_key = %s',
				self::table_name(),
				time(),
				$session
			)
		);

		// An update within the same second can match a session without changing the row.
		return false !== $updated && ( 0 < $updated || 0 < self::last_activity( $session ) );
	}

	/**
	 * @since 7.2
	 *
	 * @return bool Whether the request belongs to an existing upload session.
	 */
	public static function has_session() {
		$token = self::get_request_token();
		return '' !== $token && 0 < self::last_activity( hash( 'sha256', $token ) );
	}

	/**
	 * @since 7.2
	 *
	 * @param array $values Submitted entry values.
	 *
	 * @return array
	 */
	public static function refresh_on_entry_validation( $values ) {
		self::refresh();
		return $values;
	}

	/**
	 * Release the session when the top-level entry has been submitted successfully.
	 *
	 * @since 7.2
	 *
	 * @param int $entry_id Saved entry ID.
	 * @param int $form_id Saved entry's form ID.
	 *
	 * @return void
	 */
	public static function close_after_submit( $entry_id, $form_id ) {
		$token = self::get_request_token();

		if ( '' === $token || (int) $form_id !== FrmAppHelper::get_post_param( 'form_id', 0, 'absint' ) ) {
			return;
		}

		$entry = FrmEntry::getOne( $entry_id );

		if ( ! $entry || $entry->is_draft ) {
			return;
		}

		global $wpdb;
		$wpdb->delete( self::table_name(), array( 'session_key' => hash( 'sha256', $token ) ), array( '%s' ) );
	}

	/**
	 * @since 7.2
	 *
	 * @return void
	 */
	public static function ajax_refresh() {
		wp_send_json_success( self::refresh() );
	}

	/**
	 * Carry the token and activity status through form page changes.
	 *
	 * @since 7.2
	 *
	 * @param stdClass $form Form being rendered.
	 *
	 * @return void
	 */
	public static function render_input( $form ) {
		$token  = '';
		$active = 0;

		if ( (int) $form->id === FrmAppHelper::get_post_param( 'form_id', 0, 'absint' ) ) {
			$token = self::get_request_token();

			if ( '' !== $token ) {
				$active = self::last_activity( hash( 'sha256', $token ) );
			}
		}

		global $frm_vars;
		$has_upload = false;

		foreach ( (array) ( $frm_vars['dropzone_loaded'] ?? array() ) as $field ) {
			if ( (int) $field['parentFormID'] === (int) $form->id ) {
				$has_upload = true;
				break;
			}
		}

		if ( ! $has_upload && ! $active ) {
			return;
		}

		$interval = min( HOUR_IN_SECONDS, max( 1, intdiv( self::idle_period(), 2 ) ) );
		$attrs    = array(
			'type'                     => 'hidden',
			'name'                     => self::INPUT_NAME,
			'value'                    => $active ? $token : '',
			'data-frm-upload-interval' => $interval,
			'data-frm-upload-activity' => $active ? 'resumed' : '0',
		);

		echo '<input';
		FrmAppHelper::array_to_html_params( $attrs, true );
		echo ' />';
	}

	/**
	 * Whether the upload session table exists. Its install can fail, for example
	 * when the database user cannot create tables.
	 *
	 * @since 7.2
	 *
	 * @return bool
	 */
	private static function table_exists() {
		global $wpdb;

		if ( null === self::$table_exists ) {
			$table = self::table_name();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checked once per request.
			self::$table_exists = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		}

		return self::$table_exists;
	}

	/**
	 * Query eligible files before applying the batch limit so recently active
	 * sessions cannot block cleanup for other forms.
	 *
	 * @since 7.2
	 *
	 * @param int $idle_cutoff Activity cutoff as a Unix timestamp.
	 * @param int $age_cutoff Hard age cutoff as a Unix timestamp.
	 *
	 * @return array<int>
	 */
	public static function expired_file_ids( $idle_cutoff, $age_cutoff ) {
		global $wpdb;

		if ( ! self::table_exists() ) {
			// Without the session table there is no activity to check, so fall back to upload time
			// as before version 87. Joining a missing table would fail and stop all cleanup.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Expiry must use current data.
			return $wpdb->get_col(
				$wpdb->prepare(
					'SELECT DISTINCT file.ID FROM %i AS file
					INNER JOIN %i AS temporary ON temporary.post_id = file.ID AND temporary.meta_key = %s
					WHERE file.post_type = %s AND file.post_status = %s AND file.post_parent = 0
					AND file.post_date_gmt < %s
					ORDER BY file.ID ASC LIMIT 50',
					$wpdb->posts,
					$wpdb->postmeta,
					'_frm_temporary',
					'attachment',
					'inherit',
					gmdate( 'Y-m-d H:i:s', $idle_cutoff )
				)
			);
		}

		// Session keys are hex hashes. BINARY keeps the join working when postmeta uses another collation than the session table.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Expiry must use current activity.
		return $wpdb->get_col(
			$wpdb->prepare(
				'SELECT DISTINCT file.ID FROM %i AS file
				INNER JOIN %i AS temporary ON temporary.post_id = file.ID AND temporary.meta_key = %s
				LEFT JOIN %i AS session_meta ON session_meta.post_id = file.ID AND session_meta.meta_key = %s
				LEFT JOIN %i AS activity ON BINARY activity.session_key = BINARY session_meta.meta_value
				WHERE file.post_type = %s AND file.post_status = %s AND file.post_parent = 0
				AND (file.post_date_gmt < %s OR (file.post_date_gmt < %s AND
					(activity.session_key IS NULL OR activity.last_activity < %d)))
				ORDER BY file.ID ASC LIMIT 50',
				$wpdb->posts,
				$wpdb->postmeta,
				'_frm_temporary',
				$wpdb->postmeta,
				'_frm_temporary_session',
				self::table_name(),
				'attachment',
				'inherit',
				gmdate( 'Y-m-d H:i:s', $age_cutoff ),
				gmdate( 'Y-m-d H:i:s', $idle_cutoff ),
				$idle_cutoff
			)
		);
	}

	/**
	 * Recheck eligibility in case the file was saved or the browser refreshed the session during cleanup.
	 *
	 * @since 7.2
	 *
	 * @param int $file_id Attachment ID.
	 * @param int $idle_cutoff Activity cutoff as a Unix timestamp.
	 * @param int $age_cutoff Hard age cutoff as a Unix timestamp.
	 *
	 * @return bool
	 */
	public static function is_expired( $file_id, $idle_cutoff, $age_cutoff ) {
		if ( ! FrmProFileField::file_is_temporary( $file_id ) ) {
			return false;
		}

		$uploaded = (int) get_post_time( 'U', true, $file_id );

		if ( $uploaded < $age_cutoff ) {
			return true;
		}

		$session = get_post_meta( $file_id, '_frm_temporary_session', true );

		return $uploaded < $idle_cutoff && ( ! $session || self::last_activity( $session ) < $idle_cutoff );
	}

	/**
	 * Prune stale upload sessions in bounded batches.
	 *
	 * @since 7.2
	 *
	 * @param int $age_cutoff Hard age cutoff as a Unix timestamp.
	 *
	 * @return void
	 */
	public static function delete_expired_sessions( $age_cutoff ) {
		global $wpdb;

		if ( ! self::table_exists() ) {
			return;
		}

		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE last_activity < %d ORDER BY last_activity ASC LIMIT 100',
				self::table_name(),
				$age_cutoff
			)
		);
	}
}
