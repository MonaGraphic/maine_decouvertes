<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Derived form relationships. Field options remain the source of truth.
 *
 * @since 7.1
 */
class FrmProFormRelation {

	/**
	 * Forms included in Lite's pending bulk deletion, keyed by the requested form ID.
	 *
	 * @var array
	 */
	private static $deleted_form_ids = array();

	/**
	 * After this many requests in a row where GET_LOCK returned NULL without a database error, the
	 * database is treated as not supporting named locks. Reads stay on the source and rebuilds are
	 * not scheduled again until a day after the last failure.
	 *
	 * @since 7.1
	 *
	 * @var int
	 */
	const MAX_LOCK_FAILURES = 3;

	/**
	 * Stores array( 'count' => int, 'time' => int ), the failures in a row and when the last one happened.
	 *
	 * @since 7.1
	 *
	 * @var string
	 */
	const LOCK_FAILURES_OPTION = 'frmpro_form_relations_lock_failures';

	/**
	 * @since 7.1
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'frm_form_relations';
	}

	/**
	 * Create and backfill the index in bounded batches before enabling reads.
	 *
	 * @since 7.1
	 *
	 * @return void
	 */
	public static function install() {
		if ( ! defined( 'FrmField::WRITE_HOOKS_VERSION' ) ) {
			delete_option( 'frmpro_form_relations_ready' );
			return;
		}

		global $wpdb;
		$source_table = $wpdb->prefix . 'frm_fields';

		if ( $source_table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $source_table ) ) ) ) {
			self::invalidate();
			return;
		}

		self::run_locked( array( self::class, 'rebuild' ) );
	}

	/**
	 * Build the index when a Lite upgrade first adds the write hooks. Pro upgrades rebuild it in FrmProDb::upgrade().
	 *
	 * @since 7.1
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( ! get_option( 'frmpro_form_relations_ready' ) ) {
			self::install();
		}
	}

	/**
	 * @since 7.1
	 *
	 * @return void
	 */
	private static function rebuild() {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		delete_option( 'frmpro_form_relations_ready' );
		delete_option( 'frmpro_form_relations_dirty' );
		$table = self::table_name();
		dbDelta(
			'CREATE TABLE ' . $table . ' (
				field_id bigint(20) unsigned NOT NULL,
				parent_form_id bigint(20) unsigned NOT NULL,
				child_form_id bigint(20) unsigned NOT NULL,
				type varchar(7) NOT NULL,
				PRIMARY KEY  (field_id),
				KEY parent_child (parent_form_id,child_form_id,type,field_id),
				KEY child_parent (child_form_id,parent_form_id,type),
				KEY parent_type_child (parent_form_id,type,child_form_id,field_id),
				KEY child_type_parent (child_form_id,type,parent_form_id)
			) ' . $wpdb->get_charset_collate() . ';'
		);

		// A writer that timed out on the lock marks the index dirty, so read the source again instead of discarding the rebuild.
		// Each attempt empties the table first, so rows for fields deleted or retyped during an earlier pass cannot survive.
		// A pass that outlasts the writer lock timeout on every attempt ends dirty, and invalidate() schedules one later rebuild.
		$attempts = 0;
		do {
			delete_option( 'frmpro_form_relations_dirty' );

			if ( false === $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) ) || ! self::backfill() ) {
				self::invalidate();
				return;
			}

			++$attempts;
		} while ( get_option( 'frmpro_form_relations_dirty' ) && $attempts < 3 );

		if ( get_option( 'frmpro_form_relations_dirty' ) ) {
			self::invalidate();
			return;
		}

		update_option( 'frmpro_form_relations_ready', 1, false );
		wp_clear_scheduled_hook( 'frm_rebuild_form_relations' );
	}

	/**
	 * Backfill source rows with a cursor so large form collections use bounded memory.
	 *
	 * @since 7.1
	 *
	 * @return bool
	 */
	private static function backfill() {
		global $wpdb;

		$cursor = 0;
		do {
			$fields = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, form_id, type, field_options FROM %i WHERE id > %d AND type IN (%s, %s) ORDER BY id LIMIT 500',
					$wpdb->prefix . 'frm_fields',
					$cursor,
					'form',
					'divider'
				)
			);

			if ( $wpdb->last_error ) {
				return false;
			}

			foreach ( $fields as $field ) {
				if ( ! self::store_field( $field ) ) {
					return false;
				}

				$cursor = (int) $field->id;
			}

			$has_more = 500 === count( $fields );
		} while ( $has_more );

		return true;
	}

	/**
	 * Read the saved field directly so cached or partial update values cannot leak into the index.
	 *
	 * @since 7.1
	 *
	 * @param int $field_id Saved field ID.
	 *
	 * @return void
	 */
	public static function sync_field( $field_id ) {
		if ( ! defined( 'FrmField::WRITE_HOOKS_VERSION' ) ) {
			self::invalidate();
			return;
		}

		global $wpdb;

		// An unready index with no rebuild running will be rebuilt anyway, so skip the eligibility query.
		if ( ! get_option( 'frmpro_form_relations_ready' ) && null === $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s)', self::lock_name() ) ) ) {
			self::invalidate();
			return;
		}

		// Ordinary fields need no index writes, unless they used to define a relation.
		$needs_sync = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE id = %d AND (type IN (%s, %s) OR EXISTS (SELECT 1 FROM %i WHERE field_id = %d))',
				$wpdb->prefix . 'frm_fields',
				$field_id,
				'form',
				'divider',
				self::table_name(),
				$field_id
			)
		);

		if ( $wpdb->last_error ) {
			self::invalidate();
			return;
		}

		if ( $needs_sync ) {
			// Read the source again under the lock in case another writer changed it.
			// A running rebuild gets the lock timeout to finish before this save marks the index dirty.
			self::run_locked( array( self::class, 'sync_saved_field' ), $field_id );
		}
	}

	/**
	 * @since 7.1
	 *
	 * @param int $field_id Saved record ID.
	 *
	 * @return void
	 */
	private static function sync_saved_field( $field_id ) {
		if ( ! defined( 'FrmField::WRITE_HOOKS_VERSION' ) || ! get_option( 'frmpro_form_relations_ready' ) ) {
			self::invalidate();
			return;
		}

		global $wpdb;
		$field = $wpdb->get_row( $wpdb->prepare( 'SELECT id, form_id, type, field_options FROM %i WHERE id = %d', $wpdb->prefix . 'frm_fields', $field_id ) );

		if ( $wpdb->last_error ) {
			self::invalidate();
			return;
		}

		if ( ! $field ) {
			self::delete_saved_field( $field_id );
			return;
		}

		if ( ! self::store_field( $field ) ) {
			self::invalidate();
		}
	}

	/**
	 * @since 7.1
	 *
	 * @param object $field Saved field including its options.
	 *
	 * @return bool
	 */
	private static function store_field( $field ) {
		global $wpdb;

		$options = $field->field_options;
		FrmAppHelper::unserialize_or_decode( $options );
		$child_id = is_array( $options ) ? ( $options['form_select'] ?? 0 ) : 0;
		$is_form  = 'form' === $field->type || ( 'divider' === $field->type && ! empty( $options['repeat'] ) );

		if ( ! $is_form || ! is_scalar( $child_id ) || ! preg_match( '/^[0-9]+$/D', (string) $child_id ) || (int) $child_id < 1 ) {
			return false !== $wpdb->delete( self::table_name(), array( 'field_id' => $field->id ), array( '%d' ) );
		}

		return false !== $wpdb->replace(
			self::table_name(),
			array(
				'field_id'       => $field->id,
				'parent_form_id' => $field->form_id,
				'child_form_id'  => $child_id,
				'type'           => $field->type,
			),
			array( '%d', '%d', '%d', '%s' )
		);
	}

	/**
	 * @since 7.1
	 *
	 * @param int $field_id Deleted field ID.
	 *
	 * @return void
	 */
	public static function delete_field( $field_id ) {
		if ( self::may_have_rows( array( 'field_id' => array( $field_id ) ) ) ) {
			self::run_locked( array( self::class, 'delete_saved_field' ), $field_id );
		}
	}

	/**
	 * @since 7.1
	 *
	 * @param int $field_id Saved record ID.
	 *
	 * @return void
	 */
	private static function delete_saved_field( $field_id ) {
		global $wpdb;

		if ( get_option( 'frmpro_form_relations_ready' ) && false === $wpdb->delete( self::table_name(), array( 'field_id' => $field_id ), array( '%d' ) ) ) {
			self::invalidate();
		}
	}

	/**
	 * Capture repeater children before Lite deletes their form and field rows in bulk.
	 *
	 * @since 7.1
	 *
	 * @param int $form_id Form being deleted.
	 *
	 * @return void
	 */
	public static function prepare_delete_form( $form_id ) {
		if ( ! get_option( 'frmpro_form_relations_ready' ) ) {
			return;
		}

		global $wpdb;
		$children = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE parent_form_id = %d', $wpdb->prefix . 'frm_forms', $form_id ) );

		if ( $wpdb->last_error ) {
			self::invalidate();
			return;
		}

		self::$deleted_form_ids[ $form_id ] = array_merge( array( $form_id ), $children );
	}

	/**
	 * Remove rows for forms and repeater children deleted by Lite's bulk form deletion.
	 *
	 * @since 7.1
	 *
	 * @param int $form_id Deleted form ID.
	 *
	 * @return void
	 */
	public static function delete_form( $form_id ) {
		$form_ids = self::$deleted_form_ids[ $form_id ] ?? array( $form_id );
		$columns  = array(
			'parent_form_id' => $form_ids,
			'child_form_id'  => $form_ids,
		);

		if ( ! self::may_have_rows( $columns ) ) {
			unset( self::$deleted_form_ids[ $form_id ] );
			return;
		}

		self::run_locked( array( self::class, 'delete_saved_form' ), $form_id );
	}

	/**
	 * Check whether a deletion needs the lock. Rows are only removable when they already exist
	 * or a writer holding the lock could still store them. A writer that takes the lock later
	 * reads the source after the deletion, so it cannot store a stale row.
	 *
	 * @since 7.1
	 *
	 * @param array $columns Index column names mapped to the deleted IDs.
	 *
	 * @return bool
	 */
	private static function may_have_rows( $columns ) {
		global $wpdb;

		$conditions = array( 'IS_USED_LOCK(%s) IS NOT NULL' );
		$values     = array( self::lock_name() );

		// Without a ready index, only a rebuild in progress could store rows for deleted records.
		if ( get_option( 'frmpro_form_relations_ready' ) ) {
			foreach ( $columns as $column => $ids ) {
				$ids          = array_map( 'absint', $ids );
				$conditions[] = 'EXISTS (SELECT 1 FROM %i WHERE %i IN (' . FrmDb::prepare_array_values( $ids, '%d' ) . '))';
				$values       = array_merge( $values, array( self::table_name(), $column ), $ids );
			}
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Only placeholders are concatenated.
		$result = $wpdb->get_var( $wpdb->prepare( 'SELECT ' . implode( ' OR ', $conditions ), $values ) );

		if ( $wpdb->last_error ) {
			self::invalidate();
			return false;
		}

		return '1' === (string) $result;
	}

	/**
	 * @since 7.1
	 *
	 * @param int $form_id Saved record ID.
	 *
	 * @return void
	 */
	private static function delete_saved_form( $form_id ) {
		global $wpdb;

		if ( ! defined( 'FrmField::WRITE_HOOKS_VERSION' ) || ! get_option( 'frmpro_form_relations_ready' ) ) {
			return;
		}

		$form_ids = self::$deleted_form_ids[ $form_id ] ?? array( $form_id );
		unset( self::$deleted_form_ids[ $form_id ] );

		foreach ( $form_ids as $deleted_id ) {
			foreach ( array( 'parent_form_id', 'child_form_id' ) as $column ) {
				if ( false === $wpdb->delete( self::table_name(), array( $column => $deleted_id ), array( '%d' ) ) ) {
					self::invalidate();
					return;
				}
			}
		}
	}

	/**
	 * @since 7.1
	 *
	 * @param array|int $child_ids Child form IDs.
	 * @param string    $type      Empty for both, 'form' for embeds, or 'divider' for repeaters.
	 *
	 * @return array|false Distinct parent IDs, or false when the source query is required.
	 */
	public static function get_parent_form_ids( $child_ids, $type = '' ) {
		return self::get_related_ids( $child_ids, 'child_form_id', 'parent_form_id', $type );
	}

	/**
	 * @since 7.1
	 *
	 * @param array|int $parent_ids Parent form IDs.
	 * @param string    $type       Empty for both, 'form' for embeds, or 'divider' for repeaters.
	 *
	 * @return array|false Distinct child IDs, or false when the source query is required.
	 */
	public static function get_child_form_ids( $parent_ids, $type = '' ) {
		return self::get_related_ids( $parent_ids, 'parent_form_id', 'child_form_id', $type );
	}

	/**
	 * Find relationship fields in parent forms, including during import remapping.
	 *
	 * @since 7.1
	 *
	 * @param array|int $parent_ids Parent form IDs.
	 *
	 * @return array|false Field IDs, or false when the source query is required.
	 */
	public static function get_form_field_ids( $parent_ids ) {
		return self::get_related_ids( $parent_ids, 'parent_form_id', 'field_id', '' );
	}

	/**
	 * @since 7.1
	 *
	 * @param array|int $ids    Source form IDs.
	 * @param string    $source Source column.
	 * @param string    $target Result column.
	 * @param string    $type   Relation type, or empty for both types.
	 *
	 * @return array|false
	 */
	private static function get_related_ids( $ids, $source, $target, $type ) {
		global $wpdb;

		if ( ! defined( 'FrmField::WRITE_HOOKS_VERSION' ) || ! get_option( 'frmpro_form_relations_ready' ) ) {
			return false;
		}

		$ids    = array_unique( array_filter( array_map( 'absint', (array) $ids ) ) );
		$result = array();

		foreach ( array_chunk( $ids, 500 ) as $batch ) {
			$where = array( $source => $batch );

			if ( '' !== $type ) {
				$where['type'] = $type;
			}

			// A cached read issues no query, so clear an error left by an unrelated query before checking it.
			$wpdb->last_error = '';
			$matches          = FrmDb::get_col( 'frm_form_relations', $where, 'DISTINCT ' . $target );

			if ( $wpdb->last_error ) {
				self::invalidate();
				return false;
			}

			$result = array_merge( $result, array_map( 'intval', $matches ) );
		}

		return array_values( array_unique( $result ) );
	}

	/**
	 * Find the fields defining a particular relationship using the parent covering index.
	 *
	 * @since 7.1
	 *
	 * @param int    $parent_id Parent form ID.
	 * @param int    $child_id  Child form ID.
	 * @param string $type      'form' for embeds or 'divider' for repeaters.
	 *
	 * @return array|false Field IDs, or false when the source query is required.
	 */
	public static function get_field_ids( $parent_id, $child_id, $type ) {
		global $wpdb;

		if ( ! defined( 'FrmField::WRITE_HOOKS_VERSION' ) || ! get_option( 'frmpro_form_relations_ready' ) ) {
			return false;
		}

		$wpdb->last_error = '';
		$ids              = FrmDb::get_col(
			'frm_form_relations',
			array(
				'parent_form_id' => absint( $parent_id ),
				'child_form_id'  => absint( $child_id ),
				'type'           => $type,
			),
			'field_id'
		);

		if ( $wpdb->last_error ) {
			self::invalidate();
			return false;
		}

		return array_map( 'intval', $ids );
	}

	/**
	 * Serialize index writes and rebuilds. A timed out writer leaves reads on the source.
	 *
	 * @since 7.1
	 *
	 * @param callable $callback Private write callback.
	 * @param int      $id       Saved record ID.
	 *
	 * @return void
	 */
	private static function run_locked( callable $callback, $id = 0 ) {
		global $wpdb;
		$lock     = self::lock_name();
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) );

		if ( '1' !== (string) $acquired ) {
			// A timeout returns 0. NULL without a query error means named locks are not supported.
			// A NULL from a failed query, like a lost connection, is not counted since a retry can work.
			if ( null === $acquired && '' === (string) $wpdb->last_error ) {
				update_option(
					self::LOCK_FAILURES_OPTION,
					array(
						'count' => self::get_lock_failures()['count'] + 1,
						'time'  => time(),
					),
					false
				);
			}

			self::invalidate();
			return;
		}

		if ( get_option( self::LOCK_FAILURES_OPTION ) ) {
			delete_option( self::LOCK_FAILURES_OPTION );
		}

		try {
			call_user_func( $callback, $id );
		} finally {
			FrmDb::cache_delete_group( 'frm_form_relation' );
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * @since 7.1
	 *
	 * @return string
	 */
	private static function lock_name() {
		return 'frm_relations_' . md5( self::table_name() );
	}

	/**
	 * Disable indexed reads after a failed write and retry the backfill later.
	 *
	 * @since 7.1
	 *
	 * @return void
	 */
	private static function invalidate() {
		delete_option( 'frmpro_form_relations_ready' );
		update_option( 'frmpro_form_relations_dirty', 1, false );

		if ( self::lock_is_unsupported() ) {
			// Retrying soon cannot succeed, so stop scheduling rebuilds for now. A write after a day, activation, or an upgrade tries again.
			wp_clear_scheduled_hook( 'frm_rebuild_form_relations' );
			return;
		}

		if ( ! wp_next_scheduled( 'frm_rebuild_form_relations' ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'frm_rebuild_form_relations' );
		}
	}

	/**
	 * @since 7.1
	 *
	 * @return bool
	 */
	private static function lock_is_unsupported() {
		$failures = self::get_lock_failures();
		return $failures['count'] >= self::MAX_LOCK_FAILURES && $failures['time'] > time() - DAY_IN_SECONDS;
	}

	/**
	 * @since 7.1
	 *
	 * @return array{count: int, time: int}
	 */
	private static function get_lock_failures() {
		$failures = get_option( self::LOCK_FAILURES_OPTION );

		if ( ! is_array( $failures ) ) {
			$failures = array();
		}

		return array(
			'count' => isset( $failures['count'] ) ? (int) $failures['count'] : 0,
			'time'  => isset( $failures['time'] ) ? (int) $failures['time'] : 0,
		);
	}

	/**
	 * Mark the index stale while Pro is inactive, since forms can change without the write
	 * hooks keeping it current. Reads use the source until the index is rebuilt.
	 *
	 * @since 7.1
	 *
	 * @return void
	 */
	public static function deactivate() {
		delete_option( 'frmpro_form_relations_ready' );
		delete_option( self::LOCK_FAILURES_OPTION );
		wp_clear_scheduled_hook( 'frm_rebuild_form_relations' );
	}

	/**
	 * @since 7.1
	 *
	 * @return void
	 */
	public static function uninstall() {
		global $wpdb;
		delete_option( 'frmpro_form_relations_ready' );
		delete_option( 'frmpro_form_relations_dirty' );
		delete_option( self::LOCK_FAILURES_OPTION );
		wp_clear_scheduled_hook( 'frm_rebuild_form_relations' );
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table_name() ) );
	}
}
