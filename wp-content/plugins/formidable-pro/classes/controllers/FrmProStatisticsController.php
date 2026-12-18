<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class FrmProStatisticsController {

	/**
	 * This is set in pre_stats_shortcode.
	 * It's the array of shortcode data.
	 * $m[3] is checked in order to determine if the legacy format is being used.
	 *
	 * @since 6.9.1
	 *
	 * @var array|null
	 */
	private static $m;

	/**
	 * This is triggered before stats_shortcode is.
	 * This is used to get access to $m, which is not passed when stats_shortcode is called.
	 * We need to know the value of $m[3] in order to know if the legacy filtering is being used.
	 *
	 * @since 6.9.1
	 *
	 * @param false|string $output
	 * @param string       $tag
	 * @param array|string $attr
	 * @param array        $m
	 *
	 * @return false|string
	 */
	public static function pre_stats_shortcode( $output, $tag, $attr, $m ) {
		if ( 'frm-stats' === $tag ) {
			self::$m = $m;
		}
		return $output;
	}

	/**
	 * Returns stats requested through the [frm-stats] shortcode
	 *
	 * @param array $atts
	 *
	 * @return float|int|string
	 */
	public static function stats_shortcode( $atts ) {
		self::prepare_shortcode_atts( $atts );

		if ( empty( $atts['id'] ) ) {
			return __( 'You must include a valid field id or key in your stats shortcode.', 'formidable-pro' );
		}

		return self::get_field_stats( $atts['id'], $atts );
	}

	/**
	 * @since 6.8.4
	 *
	 * @param array $atts
	 *
	 * @return void
	 */
	private static function prepare_shortcode_atts( &$atts ) {
		self::convert_old_atts_to_new_atts( $atts );
		self::combine_defaults_and_user_defined_attributes( $atts );
		self::format_atts( $atts );
	}

	/**
	 * Get the entry IDs for a field, operator, and value combination.
	 *
	 * @param array $args
	 *
	 * @return array
	 */
	public static function get_field_matches( $args ) {
		$filter_args = self::get_filter_args( $args );

		if ( ! $filter_args['field'] ) {
			return $filter_args['entry_ids'];
		}

		if ( $filter_args['after_where'] && ! $filter_args['entry_ids'] ) {
			return array();
		}

		return self::get_entry_ids_for_field_filter( $filter_args );
	}

	/**
	 * Flatten multi-dimensional arrays for stats and graphs.
	 *
	 * @since 2.02.06
	 *
	 * @param object $field
	 * @param bool   $save_other_key
	 * @param array  $field_values
	 *
	 * @return void
	 */
	public static function flatten_multi_dimensional_arrays_for_stats( $field, $save_other_key, &$field_values ) {
		$cleaned_values = array();

		foreach ( $field_values as $i ) {
			FrmAppHelper::unserialize_or_decode( $i );

			if ( ! is_array( $i ) ) {
				$cleaned_values[] = $i;
				continue;
			}

			if ( $field->type === 'address' || $field->type === 'credit_card' ) {
				$cleaned_values[] = implode( ' ', $i );
			} else {
				foreach ( $i as $i_key => $item_value ) {
					$cleaned_values[] = $save_other_key && str_contains( $i_key, 'other' ) ? $i_key : $item_value;
				}
			}
		}

		$field_values = $cleaned_values;
	}

	/**
	 * Remove and convert deprecated attributes
	 *
	 * @since 2.02.06
	 *
	 * @param array $atts
	 */
	private static function convert_old_atts_to_new_atts( &$atts ) {
		if ( isset( $atts['entry_id'] ) ) {
			$atts['entry'] = $atts['entry_id'];
			unset( $atts['entry_id'] );
		}

		if ( isset( $atts['round'] ) ) {
			$atts['decimal'] = $atts['round'];
			unset( $atts['round'] );
		}

		if ( ! isset( $atts['value'] ) ) {
			return;
		}

		if ( isset( $atts['id'] ) ) {
			$field_id          = $atts['id'];
			$atts[ $field_id ] = $atts['value'];
		}
		unset( $atts['value'] );
	}

	/**
	 * Combine the default attributes with the user-defined attributes
	 *
	 * @since 2.02.06
	 *
	 * @param array $atts
	 */
	private static function combine_defaults_and_user_defined_attributes( &$atts ) {
		$combined_atts = array();

		foreach ( self::get_stats_defaults() as $k => $value ) {
			if ( isset( $atts[ $k ] ) ) {
				$combined_atts[ $k ] = $atts[ $k ];
				unset( $atts[ $k ] );
			} elseif ( $value !== false ) {
				$combined_atts[ $k ] = $value;
			}
		}

		$combined_atts['filters'] = $atts;
		$atts                     = $combined_atts;
	}

	/**
	 * Get the default attributes for stats
	 *
	 * @since 2.02.06
	 *
	 * @return array
	 */
	private static function get_stats_defaults() {
		return array(
			'id'            => false, // The ID of the field to show stats for
			'type'          => 'total', // Total, count, average, median, deviation, star, minimum, maximum, unique
			'user_id'       => false, // Limit the stat to a specific user id or "current"
			'limit'         => false, // Limit the number of entries used in this calculation
			'drafts'        => 0, // Don't include drafts by default
			'entry'         => false,
			'thousands_sep' => false,
			'decimal'       => 2, // How many decimals to include
			'dec_point'     => false,
			// Any other field ID in the form => the value it should be equal to
		);
	}

	/**
	 * Format the attributes for stats.
	 *
	 * @since 2.02.06
	 *
	 * @param array $atts
	 *
	 * @return void
	 */
	private static function format_atts( &$atts ) {
		if ( empty( $atts['id'] ) ) {
			return;
		}

		$atts['id'] = self::maybe_convert_field_key_to_id( $atts['id'] );

		if ( isset( $atts['user_id'] ) ) {
			$atts['user_id'] = FrmAppHelper::get_user_id_param( $atts['user_id'] );
		}

		if ( isset( $atts['entry'] ) ) {
			$atts['entry_ids'] = self::maybe_convert_entry_keys_to_ids( $atts['entry'] );
		}
	}

	/**
	 * Convert entry keys to IDs
	 *
	 * @since 2.02.06
	 *
	 * @param string $entry_keys
	 *
	 * @return array
	 */
	private static function maybe_convert_entry_keys_to_ids( $entry_keys ) {
		$entry_keys = explode( ',', $entry_keys );
		$entry_ids  = array();

		foreach ( $entry_keys as $key ) {
			$entry_id = self::maybe_convert_entry_key_to_id( $key );

			if ( $entry_id ) {
				$entry_ids[] = $entry_id;
			}
		}

		return $entry_ids;
	}

	/**
	 * Returns an entry id unchanged or converts an entry key to an entry id.
	 *
	 * @param string $key
	 *
	 * @return int -- entry id
	 */
	private static function maybe_convert_entry_key_to_id( $key ) {
		return is_numeric( $key ) ? $key : FrmEntry::get_id_by_key( $key );
	}

	/**
	 * Convert a field key to an ID
	 *
	 * @since 2.02.06
	 *
	 * @param string $key
	 *
	 * @return int|string
	 */
	private static function maybe_convert_field_key_to_id( $key ) {
		return is_numeric( $key ) ? $key : FrmField::get_id_by_key( $key );
	}

	/**
	 * Get field statistic.
	 *
	 * @since 2.02.06
	 *
	 * @param int   $id
	 * @param array $atts
	 *
	 * @return float|int|string
	 */
	private static function get_field_stats( $id, $atts ) {
		$field = FrmField::getOne( $id );

		if ( ! $field ) {
			return 0;
		}

		$meta_values = self::get_meta_values_for_single_field( $field, $atts );
		$statistic   = $meta_values ? self::get_stats_from_meta_values( $atts, $meta_values ) : 0;

		if ( 'star' === $atts['type'] ) {
			return self::get_stars( $field, $statistic );
		}

		return $statistic;
	}

	/**
	 * Get the meta values for a single stats field.
	 *
	 * @since 2.02.06
	 *
	 * @param object $field
	 * @param array  $atts
	 *
	 * @return array
	 */
	private static function get_meta_values_for_single_field( $field, $atts ) {
		$atts['form_id']    = $field->form_id;
		$atts['form_posts'] = self::get_form_posts_for_statistics( $atts );

		self::check_field_filters( $atts );

		// If there are field filters and entry IDs is empty, stop now.
		if ( ! empty( $atts['filters'] ) && empty( $atts['entry_ids'] ) ) {
			return array();
		}

		$meta_args    = self::package_filtering_arguments_for_query( $atts );
		$field_values = FrmProEntryMeta::get_all_metas_for_field( $field, $meta_args );

		if ( 'count' !== $atts['type'] ) {
			self::translate_dynamic_field_entry_ids_to_meta_values( $field, $field_values );
		}

		if (
			! in_array( $atts['type'], array( 'count', 'unique' ), true ) &&
			FrmProCurrencyHelper::is_currency_format( FrmField::get_option( $field, 'format' ) )
		) {
			FrmProCurrencyHelper::normalize_formatted_number_collection( $field, $field_values );
		}

		self::format_field_values( $field, $atts, $field_values );

		return $field_values;
	}

	/**
	 * Translate dynamic field entry IDs to meta values.
	 *
	 * @since 6.19
	 *
	 * @param object $field
	 * @param array  $field_values
	 *
	 * @return void
	 */
	private static function translate_dynamic_field_entry_ids_to_meta_values( $field, &$field_values ) {
		if ( $field->type !== 'data' ) {
			return;
		}

		$new_field_values = array();

		foreach ( $field_values as $entry_id ) {
			$new_field_values[] = FrmProFieldsHelper::get_data_value( $entry_id, $field );
		}

		$field_values = $new_field_values;
	}

	/**
	 * Get the stars for a given statistic
	 *
	 * @since 2.02.06
	 *
	 * @param object $field
	 * @param int    $value
	 *
	 * @return string
	 */
	private static function get_stars( $field, $value ) {
		$atts = array( 'html' => true );

		// Force star field type to get stats
		$field->type = 'star';

		return FrmFieldsHelper::get_unfiltered_display_value( compact( 'value', 'field', 'atts' ) );
	}

	/**
	 * Calculate a count, total, etc from a field's meta values
	 *
	 * @since 2.02.06
	 *
	 * @param array $atts
	 * @param array $meta_values
	 *
	 * @return float|string
	 */
	private static function get_stats_from_meta_values( $atts, $meta_values ) {
		$count = count( $meta_values );

		// Some types do not require a total.
		// Avoid calling array_sum for some types as some types include non-numeric values.
		// Like dates. "maximum" will get the highest date value, but a date cannot be used in array_sum.
		if ( in_array( $atts['type'], array( 'count', 'minimum', 'maximum', 'unique', 'median' ), true ) ) {
			$total = 0;
		} else {
			// Non-numeric values count as 0. PHP 8.3+ warns when array_sum gets them.
			$total = array_sum( array_filter( $meta_values, 'is_numeric' ) );
		}

		switch ( $atts['type'] ) {
			case 'average':
			case 'mean':
			case 'star':
				$stat = $total / $count;
				break;
			case 'median':
				$stat = self::calculate_median( $meta_values );
				break;
			case 'deviation':
				$mean = $total / $count;
				$stat = 0.0;

				foreach ( $meta_values as $i ) {
					$stat += ( floatval( $i ) - $mean ) ** 2;
				}

				if ( $count > 1 ) {
					$stat /= $count - 1;
					$stat  = sqrt( $stat );
				} else {
					$stat = 0;
				}
				break;
			case 'minimum':
				$stat = min( $meta_values );
				break;
			case 'maximum':
				$stat = max( $meta_values );
				break;
			case 'count':
				$stat = $count;
				break;
			case 'unique':
				$stat = array_unique( $meta_values );
				$stat = count( $stat );
				break;
			case 'total':
			default:
				$stat = $total;
		}

		$atts['meta_values'] = $meta_values;

		/**
		 * Allows changing stat value from meta values.
		 *
		 * @since 5.0
		 *
		 * @param float $stat Stat value.
		 * @param array $atts Processed shortcode attributes. `meta_values` is added.
		 */
		$stat = apply_filters( 'frm_pro_stat_from_meta_values', $stat, $atts );

		return self::get_formatted_statistic( $atts, $stat );
	}

	/**
	 * Calculate the median from an array of values
	 *
	 * @since 2.03.08
	 *
	 * @param array $meta_values
	 *
	 * @return float
	 */
	public static function calculate_median( $meta_values ) {
		$count = count( $meta_values );
		usort(
			$meta_values,
			function ( $a, $b ) {
				if ( ! is_numeric( $a ) ) {
					$a = 0;
				}

				if ( ! is_numeric( $b ) ) {
					$b = 0;
				}

				return strnatcmp( $b, $a );
			}
		);

		$middle_index = (int) floor( $count / 2 );

		if ( $count % 2 > 0 ) {
			// Odd number of values
			return (float) $meta_values[ $middle_index ];
		}
		// Even number of values, calculate avg of 2 medians
		$low_middle  = $meta_values[ $middle_index - 1 ];
		$high_middle = $meta_values[ $middle_index ];

		return ( (float) $low_middle + (float) $high_middle ) / 2;
	}

	/**
	 * Get the formatted statistic value
	 *
	 * @since 2.02.06
	 *
	 * @param array $atts
	 * @param float|int|string $stat
	 *
	 * @return float|string
	 */
	private static function get_formatted_statistic( $atts, $stat ) {
		if ( isset( $atts['thousands_sep'] ) || isset( $atts['dec_point'] ) ) {
			$dec_point     = wp_kses_post( (string) ( $atts['dec_point'] ?? '.' ) );
			$thousands_sep = wp_kses_post( (string) ( $atts['thousands_sep'] ?? ',' ) );
			$statistic     = number_format( $stat, $atts['decimal'], $dec_point, $thousands_sep );
		} elseif ( is_numeric( $stat ) ) {
			$statistic = round( $stat, $atts['decimal'] );
		} else {
			$statistic = $stat;
		}

		return $statistic;
	}

	/**
	 * Get form posts
	 *
	 * @since 2.02.06
	 *
	 * @param array $atts
	 *
	 * @return mixed
	 */
	private static function get_form_posts_for_statistics( $atts ) {
		$where_post = array(
			'form_id'   => $atts['form_id'],
			'post_id >' => 1,
		);

		if ( $atts['drafts'] === 'both' ) {
			$where_post['is_draft'] = array( '0', '1' );
		} elseif ( 'all' !== $atts['drafts'] ) {
			$where_post['is_draft'] = $atts['drafts'];
		}

		if ( isset( $atts['user_id'] ) ) {
			$where_post['user_id'] = $atts['user_id'];
		}

		return FrmDb::get_results( 'frm_items', $where_post, 'id,post_id' );
	}

	/**
	 * Package the filtering arguments for a field meta query
	 *
	 * @since 2.02.06
	 *
	 * @param array $atts
	 *
	 * @return array
	 */
	private static function package_filtering_arguments_for_query( $atts ) {
		$pass_args = array(
			'entry_ids'               => 'entry_ids',
			'user_id'                 => 'user_id',
			'created_at_greater_than' => 'start_date',
			'created_at_less_than'    => 'end_date',
			'drafts'                  => 'is_draft',
			'form_id'                 => 'form_id',
			'limit'                   => 'limit',
		);

		$meta_args = array();

		foreach ( $pass_args as $atts_key => $arg_key ) {
			if ( isset( $atts[ $atts_key ] ) ) {
				$meta_args[ $arg_key ] = $atts[ $atts_key ];
			}
		}

		$meta_args['order_by'] = 'e.created_at DESC';

		return $meta_args;
	}

	/**
	 * Check field filters in the stats shortcode
	 *
	 * @since 2.02.06
	 * TODO: update this so old filters are converted to new filters
	 *
	 * @param array $atts
	 *
	 * @return void
	 */
	private static function check_field_filters( &$atts ) {
		if ( empty( $atts['filters'] ) ) {
			return;
		}

		if ( isset( $atts['entry_ids'] ) ) {
			$after_where = true;
		} else {
			$atts['entry_ids'] = array();
			$after_where       = false;
		}

		foreach ( $atts['filters'] as $orig_f => $val ) {
			// Undo esc_attr()'s &, <, > encoding (not quotes - a decoded leading quote can misfire the reassembly check below).
			$val = wp_specialchars_decode( $val );

			// If first character is a quote, but the last character is not a quote
			if ( ( str_starts_with( $val, '"' ) && ! str_ends_with( $val, '"' ) ) || ( str_starts_with( $val, "'" ) && ! str_ends_with( $val, "'" ) ) ) {
				// Parse atts back together if they were broken at spaces
				$next_val = array(
					'char' => substr( $val, 0, 1 ),
					'val'  => $val,
				);
				continue;
				// If we don't have a previous value that needs to be parsed back together
			}

			if ( ! isset( $next_val ) ) {
				$temp = FrmAppHelper::replace_quotes( $val );

				foreach ( array( '"', "'" ) as $q ) {
					// Check if <" or >" exists in string and string does not end with ".
					if ( substr( $temp, -1 ) !== $q && ( strpos( $temp, '<' . $q ) || strpos( $temp, '>' . $q ) ) ) {
						$next_val = array(
							'char' => $q,
							'val'  => $val,
						);
						$cont     = true;
					}
					unset( $q );
				}
				unset( $temp );

				if ( isset( $cont ) ) {
					unset( $cont );
					continue;
				}
			}

			// If we have a previous value saved that needs to be parsed back together (due to WordPress pullling it apart)
			if ( isset( $next_val ) ) {
				if ( substr( FrmAppHelper::replace_quotes( $val ), -1 ) !== $next_val['char'] ) {
					$next_val['val'] .= ' ' . $val;
					continue;
				}

				$val = $next_val['val'] . ' ' . $val;
				unset( $next_val );
			}

			$pass_args = array(
				'orig_f'      => $orig_f,
				'val'         => $val,
				'entry_ids'   => $atts['entry_ids'],
				'form_id'     => $atts['form_id'],
				'form_posts'  => $atts['form_posts'],
				'after_where' => $after_where,
				'drafts'      => $atts['drafts'],
			);

			$atts['entry_ids'] = self::get_field_matches( $pass_args );
			$after_where       = true;

			if ( ! $atts['entry_ids'] ) {
				return;
			}
		}
	}

	/**
	 * Package the arguments needed for a field filter
	 *
	 * @since 2.02.05
	 *
	 * @param array $args
	 *
	 * @return array
	 */
	private static function get_filter_args( $args ) {
		$filter_args = array(
			'field'       => '',
			'operator'    => '=',
			'value'       => $args['val'],
			'form_id'     => $args['form_id'],
			'entry_ids'   => $args['entry_ids'],
			'after_where' => $args['after_where'],
			'drafts'      => $args['drafts'],
			'form_posts'  => $args['form_posts'],
		);

		$f = $args['orig_f'];

		if ( str_contains( $f, '_not_equal' ) ) {
			self::get_not_equal_filter_args( $f, $filter_args );
		} elseif ( str_contains( $f, '_less_than_or_equal_to' ) ) {
			self::get_less_than_or_equal_to_filter_args( $f, $filter_args );
		} elseif ( str_contains( $f, '_less_than' ) ) {
			self::get_less_than_filter_args( $f, $filter_args );
		} elseif ( str_contains( $f, '_greater_than_or_equal_to' ) ) {
			self::get_greater_than_or_equal_to_filter_args( $f, $filter_args );
		} elseif ( str_contains( $f, '_greater_than' ) ) {
			self::get_greater_than_filter_args( $f, $filter_args );
		} elseif ( str_contains( $f, '_contains' ) ) {
			self::get_contains_filter_args( $f, $filter_args );
		} elseif ( str_contains( $f, '_does_not_contain' ) ) {
			self::get_does_not_contain_filter_args( $f, $filter_args );
		} elseif ( is_numeric( $f ) && $f <= 10 && self::using_legacy_format( $f ) ) {
			// If using <, >, <=, >=, !=. $f will count up for certain atts
			self::get_filter_args_for_deprecated_field_filters( $filter_args );
		} else {
			// $f is field ID, key, updated_at, or created_at
			self::get_equal_to_filter_args( $f, $filter_args );
		}

		self::convert_filter_field_key_to_id( $filter_args );

		self::prepare_filter_value( $filter_args );

		self::maybe_filter_by_parent_form_field( $filter_args );

		return $filter_args;
	}

	/**
	 * Allow a stat or graph for a field in a repeating section or embedded form to be filtered by a field in the parent form.
	 * The filter has to run against the parent form, so the entry IDs it matches get mapped back to child entry IDs afterward.
	 *
	 * @since 6.36
	 *
	 * @param array $filter_args
	 *
	 * @return void
	 */
	private static function maybe_filter_by_parent_form_field( &$filter_args ) {
		if ( ! is_numeric( $filter_args['field'] ) || ! is_numeric( $filter_args['form_id'] ) ) {
			// A graph for fields in several forms passes an array of form IDs. There is no single parent to map to.
			return;
		}

		$where_field = FrmField::getOne( $filter_args['field'] );

		if ( ! $where_field || (int) $where_field->form_id === (int) $filter_args['form_id'] ) {
			return;
		}

		$child_form = FrmForm::getOne( $filter_args['form_id'] );

		if ( ! $child_form || (int) $child_form->parent_form_id !== (int) $where_field->form_id ) {
			// The filter field is in an unrelated form, so there is nothing to map.
			return;
		}

		$filter_args['child_form_id']   = (int) $filter_args['form_id'];
		$filter_args['child_entry_ids'] = $filter_args['entry_ids'];
		$filter_args['form_id']         = (int) $where_field->form_id;
		// Child entries never have posts attached, so the posts collected for the child form do not apply to the parent.
		$filter_args['form_posts'] = array();
		$filter_args['entry_ids']  = self::get_parent_entry_ids_for_filter( $filter_args );
	}

	/**
	 * Convert the child entry IDs a filter started with into the parent entry IDs it needs to compare against.
	 *
	 * @since 6.36
	 *
	 * @param array $filter_args
	 *
	 * @return array
	 */
	private static function get_parent_entry_ids_for_filter( $filter_args ) {
		if ( ! $filter_args['child_entry_ids'] ) {
			return array();
		}

		if ( $filter_args['after_where'] ) {
			// An earlier filter narrowed the child entries, so only their parents are still eligible.
			return FrmDb::get_col( 'frm_items', array( 'id' => $filter_args['child_entry_ids'] ), 'parent_item_id' );
		}

		// Every entry in the child form was included, so include every entry in the parent form.
		$parent_args = array(
			'entry_ids'   => array(),
			'after_where' => false,
			'form_id'     => $filter_args['form_id'],
			'drafts'      => $filter_args['drafts'],
		);
		self::maybe_get_all_entry_ids_for_form( $parent_args );

		return $parent_args['entry_ids'];
	}

	/**
	 * Map the parent entry IDs matched by a parent form filter back to the child entry IDs the stat is calculated from.
	 *
	 * @since 6.36
	 *
	 * @param array $entry_ids
	 * @param array $filter_args
	 *
	 * @return array
	 */
	private static function maybe_convert_parent_entry_ids_to_child_entry_ids( $entry_ids, $filter_args ) {
		if ( empty( $filter_args['child_form_id'] ) ) {
			return $entry_ids;
		}

		if ( ! $entry_ids ) {
			return array();
		}

		$child_entry_ids = FrmDb::get_col(
			'frm_items',
			array(
				'form_id'        => $filter_args['child_form_id'],
				'parent_item_id' => $entry_ids,
			)
		);

		if ( $filter_args['after_where'] && $filter_args['child_entry_ids'] ) {
			// Keep the child entries an earlier filter already excluded out of the results.
			$child_entry_ids = array_values( array_intersect( $child_entry_ids, $filter_args['child_entry_ids'] ) );
		}

		return $child_entry_ids;
	}

	/**
	 * Check if the legacy format is being used.
	 * This looks like [frm-stats id=1 type=count "2024-01-01"&lt;created_at&lt;"2024-12-31"].
	 * If we can detect a new filter like 1="Value" then return false.
	 *
	 * @since 6.9.1
	 *
	 * @param int|string $field_id
	 *
	 * @return bool
	 */
	private static function using_legacy_format( $field_id ) {
		if ( ! self::$m || empty( self::$m[3] ) ) {
			// If self::$m is not set, the pre_do_shortcode_tag filter was never hit.
			// This shouldn't happen unless self::stats_shortcode is called directly.
			return true;
		}

		if ( ! $field_id ) {
			// If the field ID is 0, it's legacy.
			return true;
		}

		return ! str_contains( self::$m[3], $field_id . '=' );
	}

	/**
	 * Get the filter arguments for a not_equal filter
	 *
	 * @since 2.02.05
	 *
	 * @param string $f
	 * @param array $filter_args
	 */
	private static function get_not_equal_filter_args( $f, &$filter_args ) {
		$filter_args['field']    = str_replace( '_not_equal', '', $f );
		$filter_args['operator'] = '!=';
		self::maybe_get_all_entry_ids_for_form( $filter_args );
	}

	/**
	 * Get the filter arguments for a less_than_or_equal_to filter
	 *
	 * @since 2.02.11
	 *
	 * @param string $f
	 * @param array $filter_args
	 */
	private static function get_less_than_or_equal_to_filter_args( $f, &$filter_args ) {
		$filter_args['field']    = str_replace( '_less_than_or_equal_to', '', $f );
		$filter_args['operator'] = '<=';
	}

	/**
	 * Get the filter arguments for a less_than filter
	 *
	 * @since 2.02.05
	 *
	 * @param string $f
	 * @param array $filter_args
	 */
	private static function get_less_than_filter_args( $f, &$filter_args ) {
		$filter_args['field']    = str_replace( '_less_than', '', $f );
		$filter_args['operator'] = '<';
	}

	/**
	 * Get the filter arguments for a greater_than_or_equal_to filter
	 *
	 * @since 2.02.11
	 *
	 * @param string $f
	 * @param array $filter_args
	 */
	private static function get_greater_than_or_equal_to_filter_args( $f, &$filter_args ) {
		$filter_args['field']    = str_replace( '_greater_than_or_equal_to', '', $f );
		$filter_args['operator'] = '>=';
	}

	/**
	 * Get the filter arguments for a greater_than filter
	 *
	 * @since 2.02.05
	 *
	 * @param string $f
	 * @param array $filter_args
	 */
	private static function get_greater_than_filter_args( $f, &$filter_args ) {
		$filter_args['field']    = str_replace( '_greater_than', '', $f );
		$filter_args['operator'] = '>';
	}

	/**
	 * Get the filter arguments for a like filter
	 *
	 * @since 2.02.05
	 *
	 * @param string $f
	 * @param array $filter_args
	 */
	private static function get_contains_filter_args( $f, &$filter_args ) {
		$filter_args['field']       = str_replace( '_contains', '', $f );
		$filter_args['operator']    = 'LIKE';
		$filter_args['is_contains'] = true;
	}

	/**
	 * Get the filter arguments for a like filter
	 *
	 * @since 2.02.13
	 *
	 * @param string $f
	 * @param array $filter_args
	 */
	private static function get_does_not_contain_filter_args( $f, &$filter_args ) {
		$filter_args['field']    = str_replace( '_does_not_contain', '', $f );
		$filter_args['operator'] = 'NOT LIKE';
		self::maybe_get_all_entry_ids_for_form( $filter_args );
	}

	/**
	 * Get the filter arguments for an x=value filter
	 *
	 * @since 2.02.05
	 *
	 * @param string $f
	 * @param array $filter_args
	 */
	private static function get_equal_to_filter_args( $f, &$filter_args ) {
		$filter_args['field'] = self::maybe_convert_field_name( $f );

		if ( $filter_args['value'] === '' ) {
			self::maybe_get_all_entry_ids_for_form( $filter_args );
		}
	}

	/**
	 * Convert param name to a field name usable in a SQL query
	 *
	 * @param string $field_name
	 *
	 * @return string -- converted field name
	 */
	private static function maybe_convert_field_name( $field_name ) {
		return 'parent_id' === $field_name ? 'parent_item_id' : $field_name;
	}

	/**
	 * Convert a filter field key to an ID
	 *
	 * @since 2.02.05
	 *
	 * @param array $filter_args
	 */
	private static function convert_filter_field_key_to_id( &$filter_args ) {
		if ( ! is_numeric( $filter_args['field'] ) && ! in_array( $filter_args['field'], array( 'created_at', 'updated_at', 'parent_item_id' ), true ) ) {
			$filter_args['field'] = FrmField::get_id_by_key( $filter_args['field'] );
		}
	}

	/**
	 * Prepare a filter value
	 *
	 * @since 2.02.05
	 *
	 * @param array $filter_args
	 */
	private static function prepare_filter_value( &$filter_args ) {
		$filter_args['value'] = FrmAppHelper::replace_quotes( $filter_args['value'] );

		if ( in_array( $filter_args['field'], array( 'created_at', 'updated_at' ), true ) ) {
			$filter_args['value'] = str_replace( array( '"', "'" ), '', $filter_args['value'] );
			$filter_args['value'] = gmdate( 'Y-m-d H:i:s', strtotime( $filter_args['value'] ) );
			$filter_args['value'] = get_gmt_from_date( $filter_args['value'] );

			return;
		}

		$filter_args['value'] = trim( trim( $filter_args['value'], "'" ), '"' );

		// Decode esc_attr()'s quote encoding only after the trim() above -
		// doing it earlier could make the trim() strip a quote character
		// that's part of the real value, not a leftover wrapping delimiter.
		$filter_args['value'] = wp_specialchars_decode( $filter_args['value'], ENT_QUOTES );
	}

	/**
	 * Get the filter arguments for deprecated stats parameters
	 *
	 * @since 2.02.05
	 *
	 * @param array $filter_args
	 */
	private static function get_filter_args_for_deprecated_field_filters( &$filter_args ) {
		$lpos     = strpos( $filter_args['value'], '<' );
		$gpos     = strpos( $filter_args['value'], '>' );
		$not_pos  = strpos( $filter_args['value'], '!=' );
		$dash_pos = strpos( $filter_args['value'], '-' );

		if ( $not_pos !== false || $filter_args['value'] === '' ) {
			self::maybe_get_all_entry_ids_for_form( $filter_args );
		}

		if ( $not_pos !== false ) {
			// Not equal
			$filter_args['operator'] = '!=';

			$str = explode( $filter_args['operator'], $filter_args['value'] );

			$filter_args['field'] = $str[0];
			$filter_args['value'] = $str[1];
		} elseif ( $lpos !== false || $gpos !== false ) {
			// Greater than or less than
			$filter_args['operator'] = ( $gpos !== false && $lpos !== false && $lpos > $gpos ) || $lpos === false ? '>' : '<';
			$str                     = explode( $filter_args['operator'], $filter_args['value'] );

			if ( count( $str ) === 2 ) {
				$filter_args['field'] = $str[0];
				$filter_args['value'] = $str[1];
			} elseif ( count( $str ) === 3 ) {
				// 3 parts assumes a structure like '-1 month'<255<'1 month'
				$pass_args           = $filter_args;
				$pass_args['orig_f'] = 0;
				$pass_args['val']    = str_replace( $str[0] . $filter_args['operator'], '', $filter_args['value'] );

				$filter_args['entry_ids']   = self::get_field_matches( $pass_args );
				$filter_args['after_where'] = true;
				$filter_args['field']       = $str[1];
				$filter_args['value']       = $str[0];
				$filter_args['operator']    = $filter_args['operator'] === '<' ? '>' : '<';
			}

			if ( str_starts_with( $filter_args['value'], '=' ) ) {
				$filter_args['operator'] .= '=';
				$filter_args['value']     = substr( $filter_args['value'], 1 );
			}
		} elseif ( $dash_pos !== false && str_contains( $filter_args['value'], '=' ) ) {
			// Field key contains dash
			// If field key contains a dash, then it won't be put in as $f automatically (WordPress quirk maybe?)

			$str                  = explode( '=', $filter_args['value'] );
			$filter_args['field'] = $str[0];
			$filter_args['value'] = $str[1];
		}
	}

	/**
	 * Get all the entry IDs for a form if entry IDs is empty and after_where is false
	 *
	 * @since 2.02.05
	 *
	 * @param array $args
	 */
	private static function maybe_get_all_entry_ids_for_form( &$args ) {
		if ( ! empty( $args['entry_ids'] ) || $args['after_where'] != 0 ) {
			return;
		}

		$query = array( 'form_id' => $args['form_id'] );

		if ( $args['drafts'] === 'both' ) {
			$query['is_draft'] = array( '0', '1' );
		} elseif ( 'all' !== $args['drafts'] ) {
			$query['is_draft'] = $args['drafts'];
		}

		$args['entry_ids'] = FrmDb::get_col( 'frm_items', $query );
	}

	/**
	 * Get the entry IDs for a field/column filter.
	 *
	 * @since 2.02.05
	 *
	 * @param array $filter_args
	 *
	 * @return array
	 */
	private static function get_entry_ids_for_field_filter( $filter_args ) {
		if ( in_array( $filter_args['field'], array( 'created_at', 'updated_at', 'parent_item_id' ), true ) ) {
			if ( 'parent_item_id' === $filter_args['field'] ) {
				$filter_args['value'] = self::maybe_convert_entry_key_to_id( $filter_args['value'] );
			}

			$where = array(
				'form_id' => $filter_args['form_id'],
				$filter_args['field'] . FrmDb::append_where_is( $filter_args['operator'] ) => $filter_args['value'],
			);

			if ( $filter_args['entry_ids'] ) {
				$where['id'] = $filter_args['entry_ids'];
			}

			return FrmDb::get_col( 'frm_items', $where );
		}

		$where_atts = apply_filters(
			'frm_stats_where',
			array(
				'where_is'  => $filter_args['operator'],
				'where_val' => $filter_args['value'],
			),
			$filter_args
		);
		$pass_args  = array(
			'where_opt'   => $filter_args['field'],
			'where_is'    => $where_atts['where_is'],
			'where_val'   => $where_atts['where_val'],
			'form_id'     => $filter_args['form_id'],
			'form_posts'  => $filter_args['form_posts'],
			'after_where' => $filter_args['after_where'],
			'drafts'      => $filter_args['drafts'],
			'is_contains' => ! empty( $filter_args['is_contains'] ),
		);

		$entry_ids = FrmProAppHelper::filter_where( $filter_args['entry_ids'], $pass_args );

		return self::maybe_convert_parent_entry_ids_to_child_entry_ids( $entry_ids, $filter_args );
	}

	/**
	 * Format the retrieved meta values for a field
	 *
	 * @since 2.02.06
	 *
	 * @param object $field
	 * @param array $atts
	 * @param array $field_values
	 */
	private static function format_field_values( $field, $atts, &$field_values ) {
		if ( ! $field_values ) {
			return;
		}

		// Flatten multi-dimensional array
		if ( $atts['type'] !== 'count' && FrmField::is_field_with_multiple_values( $field ) ) {
			self::flatten_multi_dimensional_arrays_for_stats( $field, false, $field_values );
		}

		$field_values = wp_unslash( $field_values );
	}

	/**
	 * Check if meta values for a field include non-numeric data.
	 *
	 * @since 6.8.4
	 *
	 * @param object $field
	 * @param array  $args
	 *
	 * @return bool
	 */
	public static function has_non_numeric_values( $field, $args ) {
		self::prepare_shortcode_atts( $args );
		$meta_values = self::get_meta_values_for_single_field( $field, $args );

		foreach ( $meta_values as $meta_value ) {
			if ( ! is_numeric( $meta_value ) ) {
				return true;
			}
		}

		return false;
	}
}
