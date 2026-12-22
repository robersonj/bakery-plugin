<?php
/** Authenticated customer form submissions for standing orders. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_standing_order_customer_actions() {
	return array( 'request', 'edit', 'pause', 'resume', 'skip_next', 'skip', 'adjust', 'resolve_closure', 'undo_override', 'report_shortage', 'edit_week' );
}

foreach ( bakery_ordering_standing_order_customer_actions() as $bakery_ordering_standing_action ) {
	add_action( 'admin_post_bakery_ordering_standing_order_' . $bakery_ordering_standing_action, 'bakery_ordering_handle_standing_order_customer_action' );
}
unset( $bakery_ordering_standing_action );

function bakery_ordering_handle_standing_order_customer_action() {
	$customer_id = get_current_user_id();
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! $customer_id || ! bakery_ordering_can_access_wholesale( $customer_id ) ) {
		wp_die( esc_html__( 'This action requires an approved wholesale account and a form submission.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}

	$prefix = 'bakery_ordering_standing_order_';
	$action = bakery_ordering_customer_input( $_POST, 'action' );
	$task   = substr( $action, strlen( $prefix ) );
	if ( current_action() !== 'admin_post_' . $action || $action !== $prefix . $task || ! in_array( $task, bakery_ordering_standing_order_customer_actions(), true ) ) {
		wp_die( esc_html__( 'Invalid standing order action.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
	}
	check_admin_referer( $action );

	$result = bakery_ordering_with_standing_customer_lock(
		$customer_id,
		static function () use ( $task, $customer_id ) {
			return bakery_ordering_apply_standing_order_customer_action( $task, $customer_id );
		}
	);

	if ( is_array( $result ) ) {
		$sent   = wp_mail( get_option( 'admin_email' ), $result['subject'], $result['message'] );
		$result = $sent ? $result['notice'] : $result['notice'] . '_mail_failed';
	}

	$return = bakery_ordering_standing_return_args( $_POST );
	$view   = $return['view'];
	unset( $return['view'] );
	$url = bakery_ordering_standing_url( $view, array_merge( $return, array( 'bo_standing_notice' => $result ) ) );
	wp_safe_redirect( $url, 303 );
	exit;
}

/** Serialize customer and manager changes that touch the same records. */
function bakery_ordering_with_standing_customer_lock( $customer_id, $callback ) {
	global $wpdb;
	$lock = 'bakery_ordering_' . md5( DB_NAME . ':' . $wpdb->posts . ':' . $customer_id );
	if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
		return 'busy';
	}
	try {
		return $callback();
	} finally {
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}
}

function bakery_ordering_standing_order_schedule_input( $type, $existing_billing = null ) {
	$name  = sanitize_text_field( bakery_ordering_customer_input( $_POST, 'name' ) );
	$days  = isset( $_POST['weekdays'] ) && is_array( $_POST['weekdays'] ) ? wp_unslash( $_POST['weekdays'] ) : array();
	if ( 'weekly' === $type ) {
		$days = array( bakery_ordering_customer_input( $_POST, 'weekly_day' ) );
	}
	$items = isset( $_POST['items'] ) && is_array( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : array();
	// Day checkboxes are authoritative when JavaScript is unavailable.
	$selected = array_fill_keys( bakery_ordering_clean_weekdays( $days ), true );
	foreach ( $items as &$quantities ) {
		if ( is_array( $quantities ) ) {
			$quantities = array_intersect_key( $quantities, $selected );
		}
	}
	unset( $quantities );
	$data  = bakery_ordering_validate_standing_schedule( $days, $items, $type );
	if ( '' === $name || is_wp_error( $data ) ) {
		return null;
	}

	$billing = bakery_ordering_standing_billing_input( $_POST );
	if ( ! $billing && bakery_ordering_standing_default_billing() === $existing_billing
		&& 'weekly' === bakery_ordering_customer_input( $_POST, 'billing_frequency' ) && '' === bakery_ordering_customer_input( $_POST, 'billing_day' ) ) {
		$billing = $existing_billing;
	}
	return $billing ? array_merge( array( 'name' => $name, 'billing' => $billing ), $data ) : null;
}

/** Record ordinary events up to 50 entries and keep the pause/resume timeline. */
function bakery_ordering_standing_order_history( $previous, $operation, $actor, $now, $details = array() ) {
	$events   = is_array( $previous ) ? $previous : array();
	$events[] = array_merge( array( 'action' => $operation, 'by' => $actor, 'at' => $now->format( DATE_ATOM ) ), $details );
	$ordinary = 0;
	foreach ( array_reverse( $events, true ) as $index => $event ) {
		if ( ! in_array( $event['action'] ?? '', array( 'pause', 'resume' ), true ) && ++$ordinary > 50 ) {
			unset( $events[ $index ] );
		}
	}
	return array_values( $events );
}

/** Store a change and its history together under the customer mutation lock. */
function bakery_ordering_write_standing_order_change( $order_id, $key, $value, $operation, $actor, $now, $details = array() ) {
	$old = get_post_meta( $order_id, '_bo_history', true );
	$new = bakery_ordering_standing_order_history( $old, $operation, $actor, $now, $details );
	if ( get_post_meta( $order_id, $key, true ) === $value ) {
		return true;
	}
	if ( ! update_post_meta( $order_id, '_bo_history', wp_slash( $new ) ) ) {
		return false;
	}
	if ( update_post_meta( $order_id, $key, wp_slash( $value ) ) ) {
		return true;
	}
	update_post_meta( $order_id, '_bo_history', wp_slash( $old ) );
	return false;
}

function bakery_ordering_apply_standing_order_customer_action( $task, $customer_id ) {
	$now   = bakery_ordering_now()->setTimezone( wp_timezone() );
	$today = $now->format( 'Y-m-d' );
	if ( 'request' === $task ) {
		$data  = bakery_ordering_standing_order_schedule_input( bakery_ordering_customer_input( $_POST, 'order_type' ) );
		$start = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_POST, 'start_date' ) );
		if ( ! $data || '' === $start || $start < $today ) {
			return 'invalid_schedule';
		}

		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => 'bo_standing_order',
					'post_status' => 'private',
					'post_title'  => $data['name'],
					'post_author' => $customer_id,
					'meta_input'  => array(
						'_bo_status'      => 'pending',
						'_bo_customer_id' => $customer_id,
						'_bo_weekdays'    => $data['weekdays'],
						'_bo_order_type'  => $data['order_type'],
						'_bo_items'       => $data['items'],
					'_bo_billing'     => $data['billing'],
						'_bo_start_date'  => $start,
						'_bo_history'     => bakery_ordering_standing_order_history( array(), 'request', $customer_id, $now ),
					),
				)
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return 'save_failed';
		}
		if ( 'pending' !== get_post_meta( $id, '_bo_status', true )
			|| (string) $customer_id !== get_post_meta( $id, '_bo_customer_id', true )
			|| $data['order_type'] !== get_post_meta( $id, '_bo_order_type', true )
			|| $data['weekdays'] !== get_post_meta( $id, '_bo_weekdays', true )
			|| $data['billing'] !== get_post_meta( $id, '_bo_billing', true )
			|| $data['items'] !== get_post_meta( $id, '_bo_items', true )
			|| $start !== get_post_meta( $id, '_bo_start_date', true )
			|| ! get_post_meta( $id, '_bo_history', true ) ) {
			wp_delete_post( $id, true );
			return 'save_failed';
		}

		return array(
			'notice'  => 'requested',
			'subject' => 'New standing order awaiting approval',
			'message' => sprintf( "Standing order #%d (%s) was submitted by customer #%d for approval.\n\n%s", $id, $data['name'], $customer_id, bakery_ordering_standing_management_url( 'approvals' ) ),
		);
	}

	$order_id = filter_var( bakery_ordering_customer_input( $_POST, 'order_id' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
	$order    = $order_id ? get_post( $order_id ) : null;
	if ( ! $order || 'bo_standing_order' !== $order->post_type || ! in_array( $order->post_status, array( 'private', 'publish' ), true ) || (string) $customer_id !== get_post_meta( $order_id, '_bo_customer_id', true ) ) {
		return 'order_unavailable';
	}

	if ( 'report_shortage' === $task ) {
		return bakery_ordering_report_standing_shortage( $order_id, $customer_id, $today );
	}

	$status = get_post_meta( $order_id, '_bo_status', true );
	if ( 'edit' === $task ) {
		if ( ! in_array( $status, array( 'active', 'paused' ), true ) ) {
			return 'order_unavailable';
		}
		$data = bakery_ordering_standing_order_schedule_input( bakery_ordering_standing_schedule( $order )['order_type'] );
		if ( ! $data ) {
			return 'invalid_schedule';
		}
		$data['request_id']   = wp_generate_uuid4();
		$data['submitted_at'] = $now->format( DATE_ATOM );
		$data['submitted_by'] = $customer_id;
		return bakery_ordering_write_standing_order_change( $order_id, '_bo_pending_changes', $data, $task, $customer_id, $now ) ? 'submitted_for_approval' : 'save_failed';
	}

	if ( 'pause' === $task || 'resume' === $task ) {
		$before = 'pause' === $task ? 'active' : 'paused';
		$after  = 'pause' === $task ? 'paused' : 'active';
		if ( $after === $status ) {
			return $after;
		}
		if ( $before !== $status ) {
			return 'order_unavailable';
		}
		return bakery_ordering_write_standing_order_change( $order_id, '_bo_status', $after, $task, $customer_id, $now, array( 'before' => $before ) ) ? $after : 'save_failed';
	}

	if ( 'active' !== $status ) {
		return 'order_unavailable';
	}
	if ( 'edit_week' === $task ) {
		return bakery_ordering_apply_standing_week_edit( $order, $customer_id, $now, $today );
	}
	return bakery_ordering_apply_standing_delivery_action( $task, $order_id, $customer_id, $now, $today );
}

function bakery_ordering_apply_standing_delivery_action( $task, $order_id, $customer_id, $now, $today ) {
	$expected = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_POST, 'date' ) );
	if ( '' === $expected || $expected < $today ) {
		return 'delivery_unavailable';
	}

	$from = $expected;
	$to   = $expected;
	if ( 'skip_next' === $task ) {
		$from  = $today;
		$weeks = (int) bakery_ordering_get_standing_order_settings()['visible_weeks'];
		$to    = $now->modify( '+' . $weeks . ' weeks' )->format( 'Y-m-d' );
	}

	$delivery = null;
	foreach ( bakery_ordering_get_deliveries( $customer_id, $from, $to ) as $row ) {
		if ( $order_id !== $row['standing_order']->ID || ( 'skip_next' === $task && ( $row['locked'] || $row['skipped'] || $row['closure'] ) ) ) {
			continue;
		}
		$delivery = $row;
		break;
	}
	if ( ! $delivery || $delivery['date'] !== $expected || ! empty( $delivery['moved_delivery'] ) ) {
		return 'delivery_unavailable';
	}
	if ( $delivery['locked'] || bakery_ordering_is_locked( $delivery['date'] ) ) {
		return 'delivery_locked';
	}

	$date      = $delivery['date'];
	$overrides = get_post_meta( $order_id, '_bo_overrides', true );
	$overrides = is_array( $overrides ) ? $overrides : array();
	if ( ! empty( $overrides[ $date ]['customer_closure_request'] ) || ! empty( $overrides[ $date ]['manager_canceled'] ) || 'moved' === ( $overrides[ $date ]['closure_action'] ?? '' ) ) {
		return 'delivery_unavailable';
	}
	$notice    = 'override_removed';
	$notify    = false;
	$details   = array( 'date' => $date );

	if ( 'undo_override' === $task ) {
		if ( ! isset( $overrides[ $date ] ) ) {
			return $notice;
		}
		unset( $overrides[ $date ] );
	} else {
		$entry = array(
			'updated_at' => $now->format( DATE_ATOM ),
			'updated_by' => $customer_id,
		);
		if ( 'resolve_closure' === $task ) {
			$resolution = bakery_ordering_customer_input( $_POST, 'closure_action' );
			$note       = sanitize_textarea_field( bakery_ordering_customer_input( $_POST, 'note' ) );
			if ( ! $delivery['closure'] || ! in_array( $resolution, array( 'skip', 'move_request', 'ask' ), true ) || ( 'ask' === $resolution && '' === $note ) ) {
				return 'invalid_resolution';
			}
			$entry['closure_action'] = $resolution;
			$entry['note'] = $note;
			if ( 'move_request' === $resolution ) {
				$previous = ( new DateTimeImmutable( $date, wp_timezone() ) )->modify( '-1 day' );
				while ( $closure = bakery_ordering_get_closure( $previous->format( 'Y-m-d' ) ) ) {
					$previous = ( new DateTimeImmutable( $closure['start'], wp_timezone() ) )->modify( '-1 day' );
				}
				$entry['requested_date'] = $previous->format( 'Y-m-d' );
			}
			$details['closure_action'] = $resolution;
			$notice = 'closure_resolved';
			$notify = true;
		} elseif ( 'adjust' === $task ) {
			$items = bakery_ordering_standing_delivery_adjustment( $order_id, $date );
			if ( $delivery['closure'] || null === $items ) {
				return 'invalid_adjustment';
			}
			$entry['items'] = $items;
			$notice = 'delivery_adjusted';
		} elseif ( 'skip' === $task || 'skip_next' === $task ) {
			if ( $delivery['closure'] ) {
				return 'invalid_resolution';
			}
			$entry['skip'] = true;
			$notice = 'delivery_skipped';
		} else {
			return 'delivery_unavailable';
		}
		$current = $overrides[ $date ] ?? array();
		$audit   = array( 'updated_at' => true, 'updated_by' => true, 'handled_at' => true, 'handled_by' => true, 'manager_note' => true );
		if ( is_array( $current ) && array_diff_key( $current, $audit ) === array_diff_key( $entry, $audit ) ) {
			return $notice;
		}
		if ( isset( $entry['items'] ) ) {
			$entry['edited_by_customer'] = true;
			$entry['customer_edited_at'] = $now->format( DATE_ATOM );
		}
		$overrides[ $date ] = $entry;
	}

	if ( bakery_ordering_is_locked( $date ) ) {
		return 'delivery_locked';
	}
	if ( ! bakery_ordering_write_standing_order_change( $order_id, '_bo_overrides', $overrides, $task, $customer_id, $now, $details ) ) {
		return 'save_failed';
	}
	if ( ! $notify ) {
		return $notice;
	}

	return array(
		'notice'  => $notice,
		'subject' => 'Standing order closure response',
		'message' => sprintf(
			"Customer #%d recorded %s for standing order #%d on %s.%s\n\n%s\n\n%s",
			$customer_id, $resolution, $order_id, $date,
			isset( $entry['requested_date'] ) ? ' Requested date: ' . $entry['requested_date'] . '.' : '',
			$note,
			bakery_ordering_standing_management_url( 'closure-requests' )
		),
	);
}

/** Replace quantities for one delivery using only products on its recurring schedule. */
function bakery_ordering_standing_delivery_adjustment( $order_id, $date ) {
	$items   = isset( $_POST['items'] ) && is_array( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : array();
	$weekday = strtolower( ( new DateTimeImmutable( $date, wp_timezone() ) )->format( 'l' ) );
	$matrix  = bakery_ordering_standing_schedule( get_post( $order_id ), bakery_ordering_get_cutoff( $date ), null, $date )['items'];
	if ( ! $items || ! is_array( $matrix ) ) {
		return null;
	}

	$adjusted = array();
	foreach ( $items as $product_id => $quantity ) {
		if ( ! is_int( $product_id ) || empty( $matrix[ $product_id ][ $weekday ] ) ) {
			return null;
		}
		$quantity = bakery_ordering_validate_standing_quantity( $product_id, $weekday, $quantity );
		if ( false === $quantity ) {
			return null;
		}
		$adjusted[ $product_id ] = $quantity;
	}
	return $adjusted;
}

/** Apply only changed quantities to existing editable deliveries in the current week. */
function bakery_ordering_apply_standing_week_edit( $order, $customer_id, $now, $today ) {
	$current = bakery_ordering_standing_schedule( $order );
	$items = isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : array();
	if ( ! is_array( $items ) ) {
		return 'invalid_adjustment';
	}
	$selected = 'weekly' === $current['order_type']
		? array( bakery_ordering_customer_input( $_POST, 'weekly_day' ) )
		: bakery_ordering_clean_weekdays( isset( $_POST['weekdays'] ) ? wp_unslash( $_POST['weekdays'] ) : array() );
	$editable_days = array_intersect( $current['weekdays'], $selected );
	foreach ( $items as &$quantities ) {
		if ( is_array( $quantities ) ) {
			$quantities = array_intersect_key( $quantities, array_fill_keys( $editable_days, true ) );
		}
	}
	unset( $quantities );
	$proposal = bakery_ordering_validate_standing_schedule( $current['weekdays'], $items, $current['order_type'] );
	if ( is_wp_error( $proposal ) ) {
		return 'invalid_adjustment';
	}

	$start = $now->modify( '-' . (int) $now->format( 'w' ) . ' days' )->format( 'Y-m-d' );
	$end = $now->modify( '+' . ( 6 - (int) $now->format( 'w' ) ) . ' days' )->format( 'Y-m-d' );
	$overrides = (array) ( get_post_meta( $order->ID, '_bo_overrides', true ) ?: array() );
	$dates = array();
	$missed_cutoff = false;
	foreach ( bakery_ordering_get_deliveries( $customer_id, $start, $end ) as $row ) {
		if ( $order->ID !== $row['standing_order']->ID ) {
			continue;
		}
		if ( ! empty( $row['moved_delivery'] ) ) {
			continue;
		}
		$date = $row['date'];
		$day = strtolower( ( new DateTimeImmutable( $date, wp_timezone() ) )->format( 'l' ) );
		if ( ! in_array( $day, $editable_days, true ) ) {
			continue;
		}
		$before = $row['standing_items'];
		$after = bakery_ordering_standing_items_for_day( $proposal, $day );
		$editor_baseline = bakery_ordering_standing_items_for_day( $current, $day );
		if ( $before !== $editor_baseline ) {
			if ( $after !== $editor_baseline ) {
				return 'dated_schedule_adjustment';
			}
			continue;
		}
		$effective = $row['items'];
		foreach ( array_keys( $before + $after ) as $id ) {
			if ( ( $before[ $id ] ?? 0 ) !== ( $after[ $id ] ?? 0 ) ) {
				$effective[ $id ] = $after[ $id ] ?? 0;
			}
		}
		if ( array_filter( $effective ) === $row['items'] ) {
			continue;
		}
		if ( $date < $today || $row['locked'] || $row['closure'] || $row['skipped'] || $row['invalid_products'] ) {
			$missed_cutoff = true;
			continue;
		}
		$overrides[ $date ] = array(
			'items' => array_filter( $effective ), 'updated_at' => $now->format( DATE_ATOM ), 'updated_by' => $customer_id,
			'edited_by_customer' => true, 'customer_edited_at' => $now->format( DATE_ATOM ),
		);
		$dates[] = $date;
	}
	if ( $missed_cutoff ) {
		return 'week_cutoff_passed';
	}
	if ( ! $dates ) {
		return 'week_no_changes';
	}
	foreach ( $dates as $date ) {
		if ( bakery_ordering_is_locked( $date ) ) {
			return 'delivery_locked';
		}
	}
	return bakery_ordering_write_standing_order_change( $order->ID, '_bo_overrides', $overrides, 'edit_week', $customer_id, $now, array( 'dates' => $dates ) )
		? 'week_adjusted' : 'save_failed';
}
