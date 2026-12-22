<?php
/** Weekly Order Sheet records and manager-gated fulfillment. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', 'bakery_ordering_register_weekly_orders' );
function bakery_ordering_register_weekly_orders() {
	register_post_type( 'bo_weekly_order', array( 'label' => 'Weekly Order Sheets', 'public' => false, 'rewrite' => false, 'query_var' => false ) );
}

add_action( 'wp_after_insert_post', 'bakery_ordering_record_weekly_product_creation', 10, 4 );
function bakery_ordering_record_weekly_product_creation( $id, $product, $update, $before ) {
	if ( 'bo_product' === $product->post_type && in_array( $product->post_status, array( 'publish', 'draft' ), true )
		&& ( ! $update || ( $before && 'auto-draft' === $before->post_status ) ) ) {
		$now = bakery_ordering_now()->setTimezone( wp_timezone() );
		add_post_meta( $id, '_bo_weekly_added_at', $now->format( 'Y-m-d H:i:s' ), true );
	}
}

function bakery_ordering_record_weekly_product_reactivation( $id ) {
	$now = bakery_ordering_now()->setTimezone( wp_timezone() );
	update_post_meta( $id, '_bo_weekly_reactivated_at', $now->format( 'Y-m-d H:i:s' ) );
}

function bakery_ordering_weekly_settings() {
	return wp_parse_args( get_option( 'bakery_ordering_weekly_order_settings', array() ), array(
		'enabled' => true,
		'cutoff_weekday' => 'wednesday',
		'cutoff_time' => '14:00',
		'delivery_weekday' => 'monday',
		'late_fee_type' => 'flat',
		'late_fee_amount' => '',
		'late_fee_deadline_weekday' => '',
		'late_fee_deadline_time' => '',
		'new_product_days' => 30,
		'holiday_rule' => 'shift_next_open',
	) );
}

add_action( 'admin_post_bakery_ordering_weekly_settings', 'bakery_ordering_save_weekly_settings' );
function bakery_ordering_save_weekly_settings() {
	if ( ! bakery_ordering_can_manage_orders() || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		wp_die( 'Permission denied.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'bakery_ordering_weekly_settings' );
	$data = array();
	foreach ( bakery_ordering_weekly_settings() as $key => $value ) {
		$data[ $key ] = bakery_ordering_customer_input( $_POST, $key );
	}
	$days = bakery_ordering_weekdays();
	$time = '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D';
	$valid_deadline = ( '' === $data['late_fee_deadline_weekday'] && '' === $data['late_fee_deadline_time'] )
		|| ( isset( $days[ $data['late_fee_deadline_weekday'] ] ) && preg_match( $time, $data['late_fee_deadline_time'] ) );
	$valid = isset( $days[ $data['cutoff_weekday'] ], $days[ $data['delivery_weekday'] ] ) && preg_match( $time, $data['cutoff_time'] )
		&& $valid_deadline && in_array( $data['late_fee_type'], array( 'flat', 'percent' ), true )
		&& ( '' === $data['late_fee_amount'] || ( preg_match( '/^[0-9]+(?:\.[0-9]+)?$/D', $data['late_fee_amount'] ) && is_finite( (float) $data['late_fee_amount'] ) ) )
		&& false !== filter_var( $data['new_product_days'], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
	if ( $valid ) {
		$data['enabled'] = '1' === $data['enabled'];
		$data['new_product_days'] = (int) $data['new_product_days'];
		$data['holiday_rule'] = 'shift_next_open';
		update_option( 'bakery_ordering_weekly_order_settings', $data );
	}
	wp_safe_redirect( bakery_ordering_standing_management_url( 'settings', array( 'weekly_settings' => $valid ? 'saved' : 'invalid' ) ) );
	exit;
}

function bakery_ordering_weekly_cycles( $now = null, $settings = null ) {
	$settings = $settings ?? bakery_ordering_weekly_settings();
	$now = ( $now ?? bakery_ordering_now() )->setTimezone( wp_timezone() );
	$day = $now->setTime( 0, 0 );
	if ( strtolower( $day->format( 'l' ) ) !== $settings['delivery_weekday'] ) {
		$day = $day->modify( 'next ' . $settings['delivery_weekday'] );
	}
	$monday = $day->modify( 'monday this week' );
	$prior = $monday->modify( '-1 week' );
	$cutoff = $prior->modify( $settings['cutoff_weekday'] . ' this week ' . $settings['cutoff_time'] );
	$deadline = null;
	if ( $settings['late_fee_deadline_weekday'] && $settings['late_fee_deadline_time'] ) {
		$deadline = $prior->modify( $settings['late_fee_deadline_weekday'] . ' this week ' . $settings['late_fee_deadline_time'] );
		if ( $deadline <= $cutoff ) {
			$deadline = $deadline->modify( '+1 week' );
		}
	}
	return array(
		'd1' => $day, 'd2' => $day->modify( '+1 week' ), 'week_key' => $monday->format( 'Y-m-d' ),
		'cutoff' => $cutoff, 'deadline' => $deadline,
		'late_fee_available' => '' !== $settings['late_fee_amount'] && ( ! $deadline || $now < $deadline ),
	);
}

function bakery_ordering_weekly_open_date( $target ) {
	$availability = bakery_ordering_global_availability();
	if ( 7 === count( $availability['closed_weekdays'] ) ) {
		return '';
	}
	// Bound the search so an indefinitely closed schedule cannot hang a submission.
	for ( $i = 0; $i < 366; ++$i, $target = $target->modify( '+1 day' ) ) {
		$date = $target->format( 'Y-m-d' );
		if ( ! bakery_ordering_is_closed( $date ) && ! isset( $availability['blocked_dates'][ $date ] )
			&& ! in_array( strtolower( $target->format( 'l' ) ), $availability['closed_weekdays'], true ) ) {
			return $date;
		}
	}
	return '';
}

/** Return the reason a row is excluded, or an empty string for an eligible product. */
/** Cinnamon roll lines can include a no-charge icing request. */
function bakery_ordering_weekly_product_offers_icing( $product ) {
	return (bool) preg_match( '/\bcinnamon[\s-]+rolls?\b/i', get_the_title( $product ) );
}

/** Legacy checkbox selections have no known quantity. */
function bakery_ordering_weekly_icing_quantities( $order_id ) {
	if ( metadata_exists( 'post', $order_id, '_bo_icing_quantities' ) ) {
		return (array) get_post_meta( $order_id, '_bo_icing_quantities', true );
	}
	return array_fill_keys( (array) get_post_meta( $order_id, '_bo_icing_products', true ), -1 );
}

function bakery_ordering_weekly_icing_quantity_label( $quantity ) {
	return $quantity > 0 ? 'Icing: ' . number_format_i18n( $quantity ) : 'Icing requested (quantity unspecified)';
}

function bakery_ordering_weekly_product_exclusion( $id, $date ) {
	if ( 'bo_product' !== get_post_type( $id ) || ! bakery_ordering_is_wholesale_product( $id ) ) {
		return 'not_wholesale';
	}
	if ( has_term( array( 'donuts', 'donut', 'wholesale-donuts' ), 'bo_product_category', $id ) ) {
		return 'standing_order_only';
	}
	$status = get_post_status( $id );
	$start = get_post_meta( $id, '_bo_product_start_date', true );
	$end = get_post_meta( $id, '_bo_product_end_date', true );
	if ( ( $start && $start > $date ) || ( $end && $end < $date ) ) {
		return 'outside_season';
	}
	if ( 'publish' !== $status && ! ( 'draft' === $status && $start && 'scheduled' === get_post_meta( $id, '_bo_inactive_reason', true ) ) ) {
		return 'inactive';
	}
	$weekday = strtolower( ( new DateTimeImmutable( $date, wp_timezone() ) )->format( 'l' ) );
	if ( metadata_exists( 'post', $id, '_bo_available_weekdays' )
		&& ! in_array( $weekday, bakery_ordering_clean_weekdays( get_post_meta( $id, '_bo_available_weekdays', true ) ), true ) ) {
		return 'unavailable_weekday';
	}
	return '';
}

/** Published weekly records are accepted only when created by calendar duplication. */
function bakery_ordering_weekly_record_status_valid( $id ) {
	if ( 'bo_weekly_order' !== get_post_type( $id ) ) {
		return false;
	}
	$status = get_post_status( $id );
	return 'private' === $status || ( 'publish' === $status && '' !== get_post_meta( $id, '_bo_duplicated_from', true ) );
}

function bakery_ordering_weekly_query( $meta, $args = array() ) {
	$ids = get_posts( $args + array(
		'post_type' => 'bo_weekly_order', 'post_status' => array( 'private', 'publish' ), 'fields' => 'ids',
		'numberposts' => -1, 'meta_query' => $meta,
	) );
	return array_values( array_filter( $ids, 'bakery_ordering_weekly_record_status_valid' ) );
}

function bakery_ordering_weekly_for_cycle( $customer, $week ) {
	return (int) ( bakery_ordering_weekly_query( array(
		array( 'key' => '_bo_customer_id', 'value' => $customer ),
		array( 'key' => '_bo_week_key', 'value' => $week ),
	), array( 'numberposts' => 1, 'post_status' => 'private' ) )[0] ?? 0 );
}

function bakery_ordering_weekly_preload( $customer, $date, $week = '' ) {
	$filters = array(
		array( 'key' => '_bo_customer_id', 'value' => $customer ),
		array( 'key' => '_bo_status', 'value' => 'cancelled', 'compare' => '!=' ),
	);
	if ( $week ) {
		$filters[] = array( 'key' => '_bo_week_key', 'value' => $week, 'compare' => '<', 'type' => 'DATE' );
	}
	$source = bakery_ordering_weekly_query( $filters, array( 'numberposts' => 1, 'meta_key' => '_bo_submitted_at', 'orderby' => array( 'meta_value' => 'DESC', 'ID' => 'DESC' ) ) )[0] ?? 0;
	$items = $source ? (array) get_post_meta( $source, '_bo_items', true ) : array();
	$hidden = $source ? array_filter( (array) get_post_meta( $source, '_bo_hidden_products', true ) ) : array();
	$removed = array();
	foreach ( $items as $id => $qty ) {
		$reason = bakery_ordering_weekly_product_exclusion( $id, $date );
		if ( $reason ) {
			$removed[ $id ] = $reason;
			unset( $items[ $id ] );
		}
	}
	$new = array();
	$eligible = array();
	$now = bakery_ordering_now()->setTimezone( wp_timezone() );
	$week_start = $now->modify( 'monday this week' )->setTime( 0, 0 );
	$window_start = $now->modify( '-' . bakery_ordering_weekly_settings()['new_product_days'] . ' days' );
	$since = max( $week_start, $window_start )->format( 'Y-m-d H:i:s' );
	$today = $now->format( 'Y-m-d H:i:s' );
	foreach ( get_posts( array( 'post_type' => 'bo_product', 'post_status' => array( 'publish', 'draft' ), 'numberposts' => -1 ) ) as $product ) {
		$id = $product->ID;
		if ( bakery_ordering_weekly_product_exclusion( $id, $date ) ) {
			continue;
		}
		$eligible[] = $id;
		if ( in_array( $id, $hidden, true ) ) {
			continue;
		}
		$added = get_post_meta( $id, '_bo_weekly_added_at', true );
		$reactivated = get_post_meta( $id, '_bo_weekly_reactivated_at', true );
		if ( ( $added >= $since && $added <= $today )
			|| ( $reactivated >= $since && $reactivated <= $today ) ) {
			$new[] = $id;
			$items[ $id ] = $items[ $id ] ?? 0;
		} elseif ( ! $source ) {
			$items[ $id ] = 0;
		}
	}
	return array( 'items' => $items, 'new_products' => $new, 'eligible_products' => $eligible, 'hidden_products' => $hidden, 'source_weekly_order_id' => $source, 'removed_items' => $removed );
}

/** Perform a locked write, rolling back the record and any WooCommerce write together. */
function bakery_ordering_weekly_transaction( $id, $callback ) {
	global $wpdb;
	if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
		return false;
	}
	try {
		$result = $callback();
		if ( ! $result || false === $wpdb->query( 'COMMIT' ) ) {
			throw new RuntimeException( 'Weekly order write failed.' );
		}
		return $result;
	} catch ( Throwable $error ) {
		$wpdb->query( 'ROLLBACK' );
		clean_post_cache( $id );
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			WC_Cache_Helper::invalidate_cache_group( 'orders' );
		}
		return false;
	}
}

function bakery_ordering_weekly_save( $id, $data ) {
	foreach ( $data as $key => $value ) {
		$meta = '_bo_' . $key;
		if ( false === update_post_meta( $id, $meta, wp_slash( $value ) )
			&& ( ! metadata_exists( 'post', $id, $meta ) || get_post_meta( $id, $meta, true ) !== ( is_scalar( $value ) ? (string) $value : $value ) ) ) {
			throw new RuntimeException( 'Unable to save weekly order metadata.' );
		}
	}
	return $id;
}

/** Keep an unconfirmed weekly order editable while its delivery is still upcoming. */
function bakery_ordering_weekly_customer_can_edit( $id, $customer, $now ) {
	return $id && 'bo_weekly_order' === get_post_type( $id ) && bakery_ordering_weekly_record_status_valid( $id )
		&& $customer === (int) get_post_meta( $id, '_bo_customer_id', true )
		&& in_array( get_post_meta( $id, '_bo_status', true ), array( 'submitted', 'pending_late_approval' ), true )
		&& ! get_post_meta( $id, '_bo_woocommerce_order_id', true )
		&& bakery_ordering_clean_product_date( get_post_meta( $id, '_bo_delivery_date', true ) ) > $now->format( 'Y-m-d' );
}

add_action( 'admin_post_bakery_ordering_weekly_submit', 'bakery_ordering_weekly_submit' );
function bakery_ordering_weekly_submit() {
	$customer = get_current_user_id();
	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || ! bakery_ordering_can_access_wholesale( $customer ) ) {
		wp_die( 'Permission denied.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'bakery_ordering_weekly_submit' );
	$edit_id = absint( bakery_ordering_customer_input( $_POST, 'edit_order' ) );
	$result = bakery_ordering_with_standing_customer_lock( $customer, static function () use ( $customer, $edit_id ) {
		$settings = bakery_ordering_weekly_settings();
		if ( ! $settings['enabled'] || ! bakery_ordering_can_access_wholesale( $customer ) ) {
			return 'unavailable';
		}
		$now = bakery_ordering_now()->setTimezone( wp_timezone() );
		$cycle = bakery_ordering_weekly_cycles( $now, $settings );
		if ( $cycle['week_key'] !== bakery_ordering_customer_input( $_POST, 'week_key' ) ) {
			return 'stale';
		}
		if ( $edit_id ) {
			if ( ! bakery_ordering_weekly_customer_can_edit( $edit_id, $customer, $now ) ) {
				return 'edit_closed';
			}
			if ( ! hash_equals( bakery_ordering_weekly_revision( $edit_id ), bakery_ordering_customer_input( $_POST, 'edit_revision' ) ) ) {
				return 'edit_stale';
			}
			$id = $edit_id;
			$date = get_post_meta( $id, '_bo_delivery_date', true );
			$week = get_post_meta( $id, '_bo_week_key', true );
			if ( $date !== bakery_ordering_customer_input( $_POST, 'delivery_date' ) || ! is_array( $_POST['items'] ?? null ) ) {
				return 'edit_stale';
			}
		} else {
			$late = $now >= $cycle['cutoff'];
			$choice = $late ? bakery_ordering_customer_input( $_POST, 'late_choice' ) : '';
			$pushed = 'next_monday' === $choice;
			$fee = 'late_fee' === $choice && $cycle['late_fee_available'];
			if ( $late && ! $pushed && ! $fee ) {
				return 'late_choice_required';
			}
			$target = $pushed ? $cycle['d2'] : $cycle['d1'];
			$week = $target->modify( 'monday this week' )->format( 'Y-m-d' );
			$date = bakery_ordering_weekly_open_date( $target );
			if ( ! $date || ! is_array( $_POST['items'] ?? null ) ) {
				return 'invalid';
			}
			$shown_date = bakery_ordering_customer_input( $_POST, 'delivery_date' );
			$shown_fee = bakery_ordering_customer_input( $_POST, 'fee_terms' );
			if ( ( $shown_date && $shown_date !== $date ) || ( $fee && $shown_fee && $shown_fee !== $settings['late_fee_type'] . ':' . $settings['late_fee_amount'] ) ) {
				return 'stale';
			}
			$id = bakery_ordering_weekly_for_cycle( $customer, $week );
			if ( $id ) {
				return 'cycle_exists';
			}
		}
		$preload = bakery_ordering_weekly_preload( $customer, $date, $week );
		$items = array();
		foreach ( wp_unslash( $_POST['items'] ) as $product => $qty ) {
			if ( ! is_int( $product ) || $product < 1 || ! is_string( $qty ) || ! preg_match( '/^(0|[1-9][0-9]*)$/D', $qty )
				|| false === filter_var( $qty, FILTER_VALIDATE_INT ) ) {
				return 'invalid_items';
			}
			$qty = (int) $qty;
			$reason = bakery_ordering_weekly_product_exclusion( $product, $date );
			if ( $reason ) {
				if ( $qty ) {
					return 'invalid_items';
				}
				$preload['removed_items'][ $product ] = $reason;
				continue;
			}
			if ( $qty % max( 1, absint( get_post_meta( $product, '_bo_pack_quantity', true ) ) ) ) {
				return 'invalid_items';
			}
			$items[ $product ] = $qty;
		}
		if ( ! array_filter( $items ) ) {
			return 'empty';
		}
		$hidden = $id ? array_filter( (array) get_post_meta( $id, '_bo_hidden_products', true ) ) : $preload['hidden_products'];
		$requested_hidden = isset( $_POST['hidden_products'] ) && is_array( $_POST['hidden_products'] ) ? wp_unslash( $_POST['hidden_products'] ) : array();
		foreach ( $requested_hidden as $product ) {
			if ( is_string( $product ) && ctype_digit( $product ) && in_array( (int) $product, $preload['eligible_products'], true ) ) {
				$hidden[] = (int) $product;
			}
		}
		$hidden = array_values( array_unique( array_diff( $hidden, array_keys( $items ) ) ) );
		$icing = array();
		$requested_icing = isset( $_POST['icing'] ) && is_array( $_POST['icing'] ) ? wp_unslash( $_POST['icing'] ) : array();
		foreach ( $requested_icing as $product => $raw_quantity ) {
			if ( empty( $items[ $product ] ) || ! bakery_ordering_weekly_product_offers_icing( $product ) ) {
				continue;
			}
			$quantity = is_string( $raw_quantity ) ? filter_var( $raw_quantity, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) ) : false;
			if ( false === $quantity ) {
				return 'invalid_items';
			}
			if ( $quantity > 0 ) {
				$icing[ $product ] = $quantity;
			}
		}
		if ( $edit_id ) {
			$data = array(
				'items' => $items,
				'icing_quantities' => $icing,
				'hidden_products' => $hidden,
				'removed_items' => $preload['removed_items'] + (array) get_post_meta( $id, '_bo_removed_items', true ),
				'edited_by_customer' => '1',
				'customer_edited_at' => $now->format( DATE_ATOM ),
				'history' => bakery_ordering_standing_order_history( get_post_meta( $id, '_bo_history', true ), 'customer_edited', $customer, $now, array( 'delivery_date' => $date ) ),
			);
			return bakery_ordering_weekly_transaction( $id, static function () use ( $id, $data ) {
				return bakery_ordering_weekly_save( $id, $data );
			} ) ? 'edited' : 'save_failed';
		}
		$data = array(
			'customer_id' => $customer, 'week_key' => $week, 'delivery_date' => $date, 'items' => $items, 'icing_quantities' => $icing,
			'status' => $fee ? 'pending_late_approval' : 'submitted', 'pushed_from' => $pushed ? $cycle['week_key'] : '',
			'late' => (int) $late, 'late_choice' => $choice, 'late_fee_amount' => $fee ? $settings['late_fee_amount'] : '0',
			'late_fee_type' => $fee ? $settings['late_fee_type'] : '', 'late_fee_accepted_at' => $fee ? $now->format( DATE_ATOM ) : '',
			'submitted_at' => $now->format( DATE_ATOM ), 'confirmed_at' => '', 'confirmed_by' => 0,
			'manager_note' => '', 'woocommerce_order_id' => 0, 'fulfillment_status' => 'new',
			'source_weekly_order_id' => $preload['source_weekly_order_id'],
			'hidden_products' => $hidden,
			'removed_items' => $preload['removed_items'] + (array) ( $id ? get_post_meta( $id, '_bo_removed_items', true ) : array() ),
			'history' => bakery_ordering_standing_order_history( $id ? get_post_meta( $id, '_bo_history', true ) : array(), 'submitted', $customer, $now, array( 'target' => $target->format( 'Y-m-d' ), 'delivery_date' => $date, 'holiday_shifted' => $date !== $target->format( 'Y-m-d' ) ) ),
		);
		return bakery_ordering_weekly_transaction( $id, static function () use ( $id, $data ) {
			$id = $id ?: wp_insert_post( array( 'post_type' => 'bo_weekly_order', 'post_status' => 'private', 'post_title' => 'Weekly Order Sheet' ) );
			return $id ? bakery_ordering_weekly_save( $id, $data ) : false;
		} ) ? ( $pushed ? 'saved_next' : 'saved' ) : 'save_failed';
	} );
	$args = array( 'bo_weekly_notice' => $result );
	if ( 'saved_next' === $result || ( $edit_id && 'next' === bakery_ordering_customer_input( $_POST, 'return_cycle' ) ) ) {
		$args['cycle'] = 'next';
	}
	if ( $edit_id && in_array( $result, array( 'empty', 'invalid_items', 'save_failed', 'busy' ), true ) ) {
		$args['edit_order'] = $edit_id;
	}
	wp_safe_redirect( bakery_ordering_standing_url( 'weekly-order', $args ), 303 );
	exit;
}

function bakery_ordering_weekly_pending() {
	$ids = bakery_ordering_weekly_query( array(
		array( 'key' => '_bo_status', 'value' => array( 'submitted', 'pending_late_approval' ), 'compare' => 'IN' ),
	) );
	usort( $ids, static function ( $a, $b ) {
		return ( 'pending_late_approval' === get_post_meta( $b, '_bo_status', true ) )
			<=> ( 'pending_late_approval' === get_post_meta( $a, '_bo_status', true ) );
	} );
	return $ids;
}

foreach ( array( 'confirm', 'move_next_monday', 'decline' ) as $bakery_ordering_weekly_task ) {
	add_action( 'admin_post_bakery_ordering_weekly_manager_' . $bakery_ordering_weekly_task, 'bakery_ordering_weekly_manager_action' );
}
unset( $bakery_ordering_weekly_task );

function bakery_ordering_weekly_manager_action() {
	$background = '1' === bakery_ordering_customer_input( $_POST, 'background' );
	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || ! bakery_ordering_can_manage_orders() ) {
		if ( $background ) {
			wp_send_json_error( array( 'message' => 'Manager access is required.' ), 403 );
		}
		wp_die( 'Permission denied.', '', array( 'response' => 403 ) );
	}
	$action = substr( current_action(), strlen( 'admin_post_bakery_ordering_weekly_manager_' ) );
	$id = absint( bakery_ordering_customer_input( $_POST, 'weekly_id' ) );
	$expected = bakery_ordering_customer_input( $_POST, 'expected_status' );
	$revision = bakery_ordering_customer_input( $_POST, 'revision' );
	$nonce_action = 'bakery_ordering_weekly_manager_' . $action . '_' . $id . '_' . $expected . '_' . $revision;
	if ( $background && ! wp_verify_nonce( bakery_ordering_customer_input( $_POST, '_wpnonce' ), $nonce_action ) ) {
		wp_send_json_error( array( 'message' => 'The approval session expired.' ), 403 );
	}
	check_admin_referer( $nonce_action );
	$customer = (int) get_post_meta( $id, '_bo_customer_id', true );
	$result = 'stale';
	if ( $customer && 'bo_weekly_order' === get_post_type( $id ) ) {
		$result = bakery_ordering_with_standing_customer_lock( $customer, static function () use ( $id, $action, $customer, $expected, $revision ) {
			$status = get_post_meta( $id, '_bo_status', true );
			if ( ! bakery_ordering_weekly_record_status_valid( $id ) || $expected !== $status || ! in_array( $status, array( 'submitted', 'pending_late_approval' ), true )
				|| ! hash_equals( bakery_ordering_weekly_revision( $id ), $revision )
				|| get_post_meta( $id, '_bo_woocommerce_order_id', true ) > 0 ) {
				return 'stale';
			}
			$now = bakery_ordering_now()->setTimezone( wp_timezone() );
			$date = get_post_meta( $id, '_bo_delivery_date', true );
			$week = get_post_meta( $id, '_bo_week_key', true );
			$actor = get_current_user_id();
			$data = array( 'history' => bakery_ordering_standing_order_history( get_post_meta( $id, '_bo_history', true ), $action, $actor, $now, array( 'week_key' => $week, 'delivery_date' => $date ) ) );
			if ( 'confirm' === $action ) {
				if ( ! bakery_ordering_can_access_wholesale( $customer ) || ! class_exists( 'WC_Order' ) ) {
					return 'unavailable';
				}
				if ( $date !== bakery_ordering_weekly_open_date( new DateTimeImmutable( $date, wp_timezone() ) ) ) {
					return 'delivery_closed';
				}
				return bakery_ordering_weekly_transaction( $id, static function () use ( $id, $customer, $date, $status, $data, $now, $actor ) {
					$order_id = bakery_ordering_weekly_create_wc_order( $id, $customer, $date, 'pending_late_approval' === $status );
					return bakery_ordering_weekly_save( $id, $data + array(
						'status' => 'confirmed', 'confirmed_at' => $now->format( DATE_ATOM ), 'confirmed_by' => $actor,
						'woocommerce_order_id' => $order_id, 'fulfillment_status' => 'confirmed',
					) );
				} ) ? 'confirmed' : 'save_failed';
			}
			$note = sanitize_textarea_field( bakery_ordering_customer_input( $_POST, 'manager_note' ) );
			if ( 'move_next_monday' === $action ) {
				$next = ( new DateTimeImmutable( $week, wp_timezone() ) )->modify( '+1 week' );
				$next_week = $next->format( 'Y-m-d' );
				if ( bakery_ordering_weekly_for_cycle( $customer, $next_week ) ) {
					return 'cycle_exists';
				}
				$target = $next->modify( bakery_ordering_weekly_settings()['delivery_weekday'] . ' this week' );
				$date = bakery_ordering_weekly_open_date( $target );
				if ( ! $date || $date < $now->format( 'Y-m-d' ) ) {
					return 'unavailable';
				}
				$data += array(
					'status' => 'submitted', 'week_key' => $next_week, 'delivery_date' => $date,
					'pushed_from' => $week, 'late' => 1, 'late_choice' => 'next_monday',
					'late_fee_amount' => '0', 'late_fee_type' => '', 'late_fee_accepted_at' => '',
				);
				$event = &$data['history'][ count( $data['history'] ) - 1 ];
				$event['target'] = $target->format( 'Y-m-d' );
				$event['moved_to'] = $date;
				$event['holiday_shifted'] = $date !== $event['target'];
				unset( $event );
				$title = 'Weekly order moved';
				$message = 'Your weekly order was moved to ' . bakery_ordering_format_calendar_date( $date ) . ' with no late fee.';
			} else {
				$data += array( 'status' => 'declined', 'manager_note' => $note );
				$title = 'Weekly order declined';
				$message = 'The bakery declined your weekly order for ' . bakery_ordering_format_calendar_date( $date ) . '.' . ( $note ? ' ' . $note : '' );
			}
			if ( ! bakery_ordering_weekly_transaction( $id, static function () use ( $id, $data ) {
				return bakery_ordering_weekly_save( $id, $data );
			} ) ) {
				return 'save_failed';
			}
			bakery_ordering_notify_customer( $customer, 'weekly_order', $title, $message, bakery_ordering_dashboard_redirect_url( array( 'mode' => 'customer' ) ), 'weekly:' . $id . ':' . $action . ':' . $week, null, $actor );
			return 'updated';
		} );
	}
	if ( $background ) {
		if ( 'updated' === $result || 'confirmed' === $result ) {
			wp_send_json_success( array( 'result' => $result ) );
		}
		wp_send_json_error( array( 'result' => $result ), 409 );
	}
	$view = 'manager-today' === bakery_ordering_customer_input( $_POST, 'return_view' ) ? 'manager-today' : 'manager-incoming';
	wp_safe_redirect( bakery_ordering_manager_url( $view, array( 'weekly_result' => $result ) ) );
	exit;
}

function bakery_ordering_weekly_revision( $id ) {
	return bakery_ordering_standing_review_token( get_post_meta( $id, '_bo_history', true ) );
}

function bakery_ordering_weekly_late_fee( $id, $subtotal ) {
	$amount = (float) get_post_meta( $id, '_bo_late_fee_amount', true );
	return 'percent' === get_post_meta( $id, '_bo_late_fee_type', true ) ? $subtotal * ( $amount / 100 ) : $amount;
}

function bakery_ordering_weekly_estimated_total( $id, $items, $customer, $with_fee ) {
	if ( ! function_exists( 'wc_format_decimal' ) || ! $items ) {
		return null;
	}
	$decimals = wc_get_price_decimals();
	$subtotal = 0.0;
	foreach ( $items as $item ) {
		$price = bakery_ordering_standing_unit_price( $item['catalog_id'], $customer );
		if ( null === $price || ! is_finite( $price * $item['qty'] ) ) {
			return null;
		}
		$subtotal += (float) wc_format_decimal( $price * $item['qty'], $decimals );
	}
	$fee = $with_fee ? bakery_ordering_weekly_late_fee( $id, $subtotal ) : 0;
	return is_finite( $subtotal + $fee ) ? $subtotal + (float) wc_format_decimal( $fee, $decimals ) : null;
}

/** Called only by the manager confirmation action under its customer lock and transaction. */
function bakery_ordering_weekly_create_wc_order( $id, $customer, $date, $with_fee ) {
	$key = bakery_ordering_fulfillment_order_key( $id, 'weekly' );
	$existing = (int) wc_get_order_id_by_order_key( $key );
	if ( $existing ) {
		$order = wc_get_order( $existing );
		if ( $order && $id === (int) $order->get_meta( '_bo_weekly_order_id' ) && $customer === $order->get_customer_id()
			&& $date === $order->get_meta( '_bo_delivery_date' ) && 'ready' === $order->get_meta( '_bo_fulfillment_state' ) ) {
			return $existing;
		}
		throw new RuntimeException( 'Existing WooCommerce order needs review.' );
	}
	$order = new WC_Order();
	$order->set_created_via( 'bakery-ordering-weekly' );
	$order->set_customer_id( $customer );
	$order->set_status( 'bo-fulfillment' );
	$order->set_order_key( $key );
	$order->set_currency( get_woocommerce_currency() );
	$order->add_meta_data( '_bo_weekly_order_id', $id, true );
	$order->add_meta_data( '_bo_delivery_date', $date, true );
	$order->add_meta_data( '_bo_fulfillment_state', 'ready', true );

	$total = 0.0;
	$lines = 0;
	$icing = bakery_ordering_weekly_icing_quantities( $id );
	foreach ( (array) get_post_meta( $id, '_bo_items', true ) as $product => $quantity ) {
		if ( ! $quantity ) {
			continue;
		}
		$linked = absint( get_post_meta( $product, '_bo_woocommerce_product_id', true ) );
		$wc_product = $linked ? wc_get_product( $linked ) : false;
		$price = bakery_ordering_standing_unit_price( $product, $customer );
		if ( bakery_ordering_weekly_product_exclusion( $product, $date )
			|| $quantity % max( 1, absint( get_post_meta( $product, '_bo_pack_quantity', true ) ) )
			|| ! $wc_product || (int) $product !== (int) $wc_product->get_meta( '_bo_catalog_product_id' )
			|| null === $price || ! is_finite( $price * $quantity ) ) {
			throw new RuntimeException( 'Weekly items need catalog review.' );
		}
		$amount = wc_format_decimal( $price * $quantity, wc_get_price_decimals() );
		$item = new WC_Order_Item_Product();
		$item->set_product( $wc_product );
		$item->set_quantity( $quantity );
		$item->set_subtotal( $amount );
		$item->set_total( $amount );
		$item->add_meta_data( '_bo_catalog_product_id', $product, true );
		if ( isset( $icing[ $product ] ) ) {
			$icing_quantity = (int) $icing[ $product ];
			$item->add_meta_data( 'Icing', $icing_quantity > 0 ? number_format_i18n( $icing_quantity ) . ' · No charge' : 'Requested · Quantity unspecified', true );
			$item->add_meta_data( '_bo_weekly_icing_quantity', $icing_quantity, true );
		}
		$order->add_item( $item );
		$total += (float) $amount;
		++$lines;
	}
	if ( $with_fee ) {
		$amount = bakery_ordering_weekly_late_fee( $id, $total );
		if ( ! is_finite( $amount ) ) {
			throw new RuntimeException( 'Invalid weekly late fee.' );
		}
		$amount = wc_format_decimal( $amount, wc_get_price_decimals() );
		$fee = new WC_Order_Item_Fee();
		$fee->set_name( 'Late order fee' );
		$fee->set_amount( $amount );
		$fee->set_total( $amount );
		$fee->set_tax_status( 'none' );
		$fee->add_meta_data( '_bo_late_fee', 1, true );
		$order->add_item( $fee );
		$total += (float) $amount;
	}
	$order->set_total( wc_format_decimal( $total, wc_get_price_decimals() ) );
	$order_id = (int) $order->save();
	$saved = $order_id && $order_id === (int) wc_get_order_id_by_order_key( $key ) ? wc_get_order( $order_id ) : false;
	if ( ! $saved || 'bo-fulfillment' !== $saved->get_status() || $lines !== count( $saved->get_items() )
		|| (int) $with_fee !== count( $saved->get_items( 'fee' ) ) || $id !== (int) $saved->get_meta( '_bo_weekly_order_id' ) ) {
		throw new RuntimeException( 'WooCommerce did not save the weekly order.' );
	}
	return $order_id;
}
