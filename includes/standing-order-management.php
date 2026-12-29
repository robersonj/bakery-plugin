<?php
/** Manager approvals, closure requests and production planning. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_standing_management_tabs() {
	return array( 'orders' => 'Standing orders', 'approvals' => 'Approval queue', 'closure-requests' => 'Closure requests', 'deliveries' => 'Deliveries by date', 'fulfillment' => 'Fulfillment', 'settings' => 'Settings & closures' );
}

function bakery_ordering_standing_management_url( $tab = 'orders', $args = array() ) {
	return add_query_arg( array_merge( array( 'bakery_dashboard' => '1', 'mode' => 'admin', 'view' => 'standing-management', 'tab' => $tab ), $args ), home_url( '/' ) );
}

function bakery_ordering_standing_management_orders() {
	return get_posts(
		array(
			'post_type'      => 'bo_standing_order',
			'post_status'    => array( 'private', 'publish' ),
			'posts_per_page' => -1,
			'orderby'        => 'ID',
			'order'          => 'DESC',
		)
	);
}

function bakery_ordering_standing_needs_review( $order ) {
	$status = get_post_meta( $order->ID, '_bo_status', true );
	return 'pending' === $status || (
		in_array( $status, array( 'active', 'paused' ), true ) && bakery_ordering_standing_pending_revision( $order->ID )
	);
}

function bakery_ordering_standing_management_page() {
	if ( ! bakery_ordering_can_manage_standing_orders() ) {
		wp_die( esc_html__( 'You do not have permission to manage standing orders.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	$tabs  = bakery_ordering_standing_management_tabs();
	$tab   = bakery_ordering_customer_input( $_GET, 'tab' );
	$tab   = isset( $tabs[ $tab ] ) ? $tab : 'orders';
	$orders = bakery_ordering_standing_management_orders();

	$bo_view = 'standing-management';
	$bo_admin = true;
	$bo_customer_mode = false;
	require __DIR__ . '/../templates/standing-order-management.php';
}

function bakery_ordering_standing_customer_label( $customer_id ) {
	$profile = get_user_meta( $customer_id, bakery_ordering_customer_meta_key(), true );
	$user    = get_userdata( $customer_id );
	return ( $profile['business'] ?? '' ) ?: ( $user ? $user->display_name : sprintf( 'Customer #%d', $customer_id ) );
}

function bakery_ordering_standing_manager_nonce( $action, $id, $token ) {
	return $action . '_' . $id . ':' . $token;
}

function bakery_ordering_standing_manager_fields( $task, $order_id, $token ) {
	$action = 'bakery_ordering_standing_manager_' . $task;
	wp_nonce_field( bakery_ordering_standing_manager_nonce( $action, $order_id, $token ), '_wpnonce', false );
	?>
	<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
	<input type="hidden" name="order_id" value="<?php echo esc_attr( $order_id ); ?>">
	<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
	<?php
}

function bakery_ordering_standing_manager_order( $id ) {
	$order = $id ? get_post( $id ) : null;
	return $order && 'bo_standing_order' === $order->post_type && in_array( $order->post_status, array( 'private', 'publish' ), true ) ? $order : null;
}

function bakery_ordering_handle_standing_manager_action() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_manage_standing_orders() ) {
		wp_die( esc_html__( 'You do not have permission to manage standing orders.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}

	$action = bakery_ordering_customer_input( $_POST, 'action' );
	$task   = substr( $action, strlen( 'bakery_ordering_standing_manager_' ) );
	$tabs   = array( 'review' => 'approvals', 'handle_closure' => 'closure-requests', 'edit' => 'orders', 'pause' => 'orders' );
	$id     = filter_var( bakery_ordering_customer_input( $_POST, 'order_id' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
	$token  = bakery_ordering_customer_input( $_POST, 'token' );
	if ( ! $id || ! isset( $tabs[ $task ] ) || current_action() !== 'admin_post_' . $action ) {
		wp_die( esc_html__( 'Invalid standing order action.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
	}
	if ( 'review' === $task && ! bakery_ordering_can_approve_standing_orders() ) {
		wp_die( esc_html__( 'You do not have permission to review standing orders.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( bakery_ordering_standing_manager_nonce( $action, $id, $token ) );

	$order = bakery_ordering_standing_manager_order( $id );
	$owner = $order ? (int) get_post_meta( $id, '_bo_customer_id', true ) : 0;
	$result = 'stale';
	$decision = 'handle_closure' === $task ? bakery_ordering_customer_input( $_POST, 'closure_decision' ) : '';
	if ( $owner && in_array( $decision, array( 'move', 'cancel' ), true ) ) {
		$date = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_POST, 'date' ) );
		$note = sanitize_textarea_field( bakery_ordering_customer_input( $_POST, 'manager_note' ) );
		$result = $date && $token && $note && '1' === bakery_ordering_customer_input( $_POST, 'confirm' )
			? bakery_ordering_manager_resolve_closure( array( 'source' => 'standing', 'order_id' => $id, 'delivery_date' => $date ), $decision, '', $note, true, $token )
			: 'closure_note_required';
	} elseif ( $owner && '' === $decision ) {
		$result = bakery_ordering_with_standing_customer_lock( $owner, static function () use ( $task, $id, $owner, $token ) {
			wp_cache_delete( $id, 'post_meta' );
			$order = bakery_ordering_standing_manager_order( $id );
			if ( ! $order || $owner !== (int) get_post_meta( $id, '_bo_customer_id', true ) ) {
				return 'stale';
			}
			$now = bakery_ordering_now()->setTimezone( wp_timezone() );
			switch ( $task ) {
				case 'review':
					return bakery_ordering_standing_manager_review( $order, $owner, $now, $token );
				case 'handle_closure':
					return bakery_ordering_standing_manager_handle_closure( $id, $now, $token );
				default:
					return bakery_ordering_standing_manager_change( $task, $order, $owner, $now, $token );
			}
		} );
	}
	if ( is_array( $result ) ) {
		$customer = get_userdata( $owner );
		$sent = $customer && is_email( $customer->user_email ) && wp_mail( $customer->user_email, $result['subject'], $result['message'] );
		$types = array( 'approved' => 'standing_approved', 'rejected' => 'standing_rejected', 'edited' => 'standing_edited', 'paused' => 'standing_paused', 'handled' => 'closure_reply' );
		$type = $result['notification_type'] ?? $types[ $result['notice'] ] ?? '';
		if ( $type ) {
			$date = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_POST, 'date' ) );
			$url = $result['notification_url'] ?? ( $date ? bakery_ordering_customer_delivery_url( $id, $date ) : bakery_ordering_standing_url( 'standing-orders' ) );
			$key = $result['notification_key'] ?? implode( ':', array( $type, $id, $token, hash( 'sha256', $result['message'] ) ) );
			bakery_ordering_notify_customer( $owner, $type, $result['subject'], $result['message'], $url, $key, $sent );
		}
		$result = $sent ? $result['notice'] : $result['notice'] . '_mail_failed';
	}
	$args = array( 'bo_result' => $result );
	if ( 'review' === $task && ! in_array( $result, array( 'approved', 'rejected', 'approved_mail_failed', 'rejected_mail_failed' ), true ) ) {
		$args['standing_id'] = $id;
		if ( 'reject' === bakery_ordering_customer_input( $_POST, 'decision' ) ) {
			$args['review_action'] = 'reject';
		}
	}
	if ( 'handle_closure' === $task && 'closure_note_required' === $result ) {
		$args['request'] = $id;
		$args['delivery_date'] = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_POST, 'date' ) );
	}
	if ( 'orders' === $tabs[ $task ] && $owner ) {
		$args['customer'] = $owner;
		$args['standing_id'] = $id;
		if ( 'edit' === $task && in_array( $result, array( 'invalid_schedule', 'save_failed', 'busy' ), true ) ) {
			$args['standing_action'] = 'edit';
		}
	}
	wp_safe_redirect( bakery_ordering_standing_management_url( $tabs[ $task ], $args ), 303 );
	exit;
}
foreach ( array( 'review', 'handle_closure', 'edit', 'pause' ) as $bakery_ordering_manager_task ) {
	add_action( 'admin_post_bakery_ordering_standing_manager_' . $bakery_ordering_manager_task, 'bakery_ordering_handle_standing_manager_action' );
	add_action( 'admin_post_nopriv_bakery_ordering_standing_manager_' . $bakery_ordering_manager_task, 'bakery_ordering_handle_standing_manager_action' );
}
unset( $bakery_ordering_manager_task );

function bakery_ordering_standing_manager_revision( $order, $proposal = array() ) {
	$id = $order->ID;
	return bakery_ordering_standing_review_token( array(
		get_post_meta( $id, '_bo_status', true ),
		bakery_ordering_standing_start_date( $id ),
		get_post_meta( $id, '_bo_end_date', true ),
		bakery_ordering_standing_schedule( $order ),
		get_post_meta( $id, '_bo_schedule_reviews', true ),
		$proposal,
	) );
}

/** The displayed date is the next open occurrence affected by either version. */
function bakery_ordering_standing_next_review_date( $order, $proposal, $now, $is_new ) {
	$id = $order->ID;
	$start = bakery_ordering_standing_start_date( $id );
	if ( ! $start ) {
		return '';
	}
	$end = bakery_ordering_clean_product_date( get_post_meta( $id, '_bo_end_date', true ) );
	$settings = bakery_ordering_get_standing_order_settings();
	$first = max( $start, $now->modify( '+' . absint( $settings['cutoff_days'] ) . ' days' )->format( 'Y-m-d' ) );
	$last = ( new DateTimeImmutable( $first, wp_timezone() ) )->modify( '+1 year' )->format( 'Y-m-d' );
	$overrides = (array) get_post_meta( $id, '_bo_overrides', true );
	$linked = (array) get_post_meta( $id, '_bo_fulfilled_orders', true );
	$proposal_empty = ! array_filter( array_map( 'array_filter', $proposal['items'] ) );
	for ( $day = new DateTimeImmutable( $first, wp_timezone() ); $day->format( 'Y-m-d' ) <= ( $end ? min( $end, $last ) : $last ); $day = $day->modify( '+1 day' ) ) {
		$date = $day->format( 'Y-m-d' );
		if ( $closure = bakery_ordering_get_closure( $date ) ) {
			$day = new DateTimeImmutable( $closure['end'], wp_timezone() );
			continue;
		}
		$cutoff = bakery_ordering_get_cutoff( $date );
		if ( ! $cutoff || $cutoff <= $now || ! empty( $linked[ $date ] )
			|| ! empty( $overrides[ $date ]['skip'] ) || 'skip' === ( $overrides[ $date ]['closure_action'] ?? '' ) ) {
			continue;
		}
		$weekday = strtolower( $day->format( 'l' ) );
		$current = $is_new ? null : bakery_ordering_standing_schedule( $order, $cutoff, null, $date );
		if ( bakery_ordering_standing_items_for_day( $proposal, $weekday )
			|| ( $current && bakery_ordering_standing_items_for_day( $current, $weekday ) )
			|| ( $proposal_empty && in_array( $weekday, $proposal['weekdays'], true ) ) ) {
			return $date;
		}
	}
	return '';
}

function bakery_ordering_standing_manager_review( $order, $customer_id, $now, $token ) {
	$id       = $order->ID;
	$status   = get_post_meta( $id, '_bo_status', true );
	$is_new   = 'pending' === $status;
	$current  = bakery_ordering_standing_schedule( $order );
	$proposal = $is_new ? $current : bakery_ordering_standing_pending_revision( $id );
	$decision = bakery_ordering_customer_input( $_POST, 'decision' );
	if ( ! in_array( $decision, array( 'approve', 'reject' ), true ) || ! $proposal || ! in_array( $status, array( 'pending', 'active', 'paused' ), true )
		|| ! hash_equals( bakery_ordering_standing_manager_revision( $order, $proposal ), $token ) ) {
		return 'stale';
	}

	$approved = 'approve' === $decision;
	$notice   = $approved ? 'approved' : 'rejected';
	$actor    = get_current_user_id();
	$note     = sanitize_textarea_field( bakery_ordering_customer_input( $_POST, 'manager_note' ) );
	$date     = '';
	if ( $approved ) {
		if ( ! bakery_ordering_can_access_wholesale( $customer_id ) ) {
			return 'customer_unapproved';
		}
		$validated = bakery_ordering_validate_standing_schedule( $proposal['weekdays'] ?? array(), $proposal['items'] ?? array(), $proposal['order_type'] ?? $current['order_type'] );
		if ( is_wp_error( $validated ) ) {
			return 'invalid_schedule';
		}
		$date = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_POST, 'effective_date' ) );
		$start = bakery_ordering_standing_start_date( $id );
		$end = bakery_ordering_clean_product_date( get_post_meta( $id, '_bo_end_date', true ) );
		if ( ! $date || ! $start || $date < max( $start, $now->format( 'Y-m-d' ) ) || ( $end && $date > $end ) || bakery_ordering_get_cutoff( $date ) <= $now ) {
			return 'invalid_effective_date';
		}
	} elseif ( '' === $note ) {
		return 'rejection_note_required';
	}

	if ( $is_new ) {
		$activation = $now->format( DATE_ATOM );
		if ( $approved ) {
			update_post_meta( $id, '_bo_activated_at', $activation );
			update_post_meta( $id, '_bo_approved_start_date', $date );
			if ( $activation !== get_post_meta( $id, '_bo_activated_at', true ) || $date !== get_post_meta( $id, '_bo_approved_start_date', true ) ) {
				return 'save_failed';
			}
		}
		$saved = bakery_ordering_write_standing_order_change(
			$id, '_bo_status', $approved ? 'active' : 'rejected', $notice, $actor, $now, array( 'note' => $note, 'effective_date' => $date )
		);
		if ( ! $saved ) {
			if ( $approved ) {
				delete_post_meta( $id, '_bo_activated_at', $activation );
				delete_post_meta( $id, '_bo_approved_start_date', $date );
			}
			return 'save_failed';
		}
	} else {
		$reviews = (array) ( get_post_meta( $id, '_bo_schedule_reviews', true ) ?: array() );
		$reviews[] = array(
			'token'          => bakery_ordering_standing_review_token( $proposal ),
			'decision'       => $notice,
			'by'             => $actor,
			'at'             => $now->format( DATE_ATOM ),
			'note'           => $note,
			'effective_date' => $date,
			'schedule'       => $approved ? array_merge( array( 'name' => $proposal['name'], 'billing' => $proposal['billing'] ?? $current['billing'] ), $validated ) : array(),
		);
		if ( ! update_post_meta( $id, '_bo_schedule_reviews', wp_slash( $reviews ) ) ) {
			return 'save_failed';
		}
		delete_post_meta( $id, '_bo_pending_changes' );
	}

	$kind = $is_new ? 'Standing order request' : 'Standing order change';
	return bakery_ordering_standing_manager_message(
		$notice, $kind . ' ' . $notice,
		sprintf( '%s #%d (%s) was %s.', $kind, $id, $proposal['name'], $notice )
		. ( $date ? "

Starts " . bakery_ordering_standing_date_label( $date, 'l, F j, Y' ) . '.' : '' ), $note
	);
}

function bakery_ordering_standing_manager_message( $notice, $subject, $message, $note = '' ) {
	return array(
		'notice'  => $notice,
		'subject' => $subject,
		'message' => $message . ( $note ? "

Bakery note:
" . $note : '' ) . "

" . bakery_ordering_standing_url( 'standing-orders' ),
	);
}

function bakery_ordering_standing_manager_change( $task, $order, $owner, $now, $token ) {
	$id = $order->ID;
	$status = get_post_meta( $id, '_bo_status', true );
	if ( ! in_array( $status, array( 'active', 'paused' ), true ) || ! hash_equals( bakery_ordering_standing_manager_revision( $order ), $token ) ) {
		return 'stale';
	}
	if ( ! bakery_ordering_can_access_wholesale( $owner ) ) {
		return 'customer_unapproved';
	}

	$actor = wp_get_current_user();
	$audit = sprintf( 'Changed by %1$s for %2$s', $actor->display_name, bakery_ordering_standing_customer_label( $owner ) );
	$current = bakery_ordering_standing_schedule( $order, null, null, $now->format( 'Y-m-d' ) );
	$note = sanitize_textarea_field( bakery_ordering_customer_input( $_POST, 'manager_note' ) );
	if ( 'pause' === $task ) {
		if ( 'active' !== $status ) {
			return 'stale';
		}
		$saved = bakery_ordering_write_standing_order_change(
			$id, '_bo_status', 'paused', 'pause', $actor->ID, $now, array( 'before' => $status, 'message' => $audit, 'note' => $note )
		);
		return $saved ? bakery_ordering_standing_manager_message( 'paused', 'Bakery paused your standing order', sprintf( 'The bakery paused your standing order #%d (%s). Deliveries already past cutoff keep their previous schedule.', $id, $current['name'] ), $note ) : 'save_failed';
	}

	if ( '1' !== bakery_ordering_customer_input( $_POST, 'schedule_complete' ) ) {
		return 'invalid_schedule';
	}
	$schedule = bakery_ordering_standing_order_schedule_input( $current['order_type'], $current['billing'] );
	if ( ! $schedule ) {
		return 'invalid_schedule';
	}
	// Compare without depending on the historic order of array keys.
	if ( $schedule == $current ) {
		return 'no_changes';
	}
	$reviews = (array) ( get_post_meta( $id, '_bo_schedule_reviews', true ) ?: array() );
	$reviews[] = array(
		'decision'       => 'approved',
		'origin'         => 'manager_edit',
		'at'             => $now->format( DATE_ATOM ),
		'effective_date' => $now->format( 'Y-m-d' ),
		'by'             => $actor->ID,
		'message'        => $audit,
		'note'           => $note,
		'schedule'       => $schedule,
	);
	if ( ! update_post_meta( $id, '_bo_schedule_reviews', wp_slash( $reviews ) ) ) {
		return 'save_failed';
	}
	return bakery_ordering_standing_manager_message( 'edited', 'Bakery updated your standing order', sprintf( 'The bakery updated standing order #%d (%s). The update applies to deliveries whose cutoff is still open. Later approved changes keep their start dates.', $id, $schedule['name'] ), $note );
}

function bakery_ordering_standing_manager_handle_closure( $order_id, $now, $token ) {
	$date      = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_POST, 'date' ) );
	$overrides = (array) get_post_meta( $order_id, '_bo_overrides', true );
	$request   = $overrides[ $date ] ?? array();
	if ( ! $date || ! empty( $request['handled_at'] ) || ! in_array( $request['closure_action'] ?? '', array( 'move_request', 'ask' ), true )
		|| ! hash_equals( bakery_ordering_standing_review_token( array( $date, $request ) ), $token ) ) {
		return 'stale';
	}
	if ( 'move_request' === $request['closure_action'] ) {
		return 'stale';
	}
	$note = sanitize_textarea_field( bakery_ordering_customer_input( $_POST, 'manager_note' ) );
	if ( '' === $note ) {
		return 'closure_note_required';
	}
	$actor = get_current_user_id();
	$overrides[ $date ]['handled_at'] = $now->format( DATE_ATOM );
	$overrides[ $date ]['handled_by'] = $actor;
	$overrides[ $date ]['manager_note'] = $note;
	$saved = bakery_ordering_write_standing_order_change(
		$order_id, '_bo_overrides', $overrides, 'closure_handled', $actor, $now, array( 'date' => $date, 'note' => $note )
	);
	return $saved ? bakery_ordering_standing_manager_message(
		'handled', 'Bakery reply to your closure request',
		sprintf( 'The bakery replied to your closure request for standing order #%d on %s.', $order_id, bakery_ordering_standing_date_label( $date, 'l, F j, Y' ) ), $note
	) : 'save_failed';
}

function bakery_ordering_standing_management_closures( $orders ) {
	$rows = array();
	foreach ( $orders as $order ) {
		foreach ( (array) get_post_meta( $order->ID, '_bo_overrides', true ) as $date => $request ) {
			if ( ! in_array( $request['closure_action'] ?? '', array( 'move_request', 'ask' ), true ) || '' === bakery_ordering_clean_product_date( $date ) ) {
				continue;
			}
			$rows[] = array( 'order' => $order, 'date' => $date, 'request' => $request );
		}
	}
	usort( $rows, static function ( $a, $b ) {
		return ( ! empty( $a['request']['handled_at'] ) <=> ! empty( $b['request']['handled_at'] ) ) ?: strcmp( $a['date'], $b['date'] );
	} );
	return $rows;
}

function bakery_ordering_standing_manager_history( $orders ) {
	$labels = array(
		'request'         => 'Standing order requested',
		'edit'            => 'Schedule change submitted',
		'approved'        => 'Standing order approved',
		'manager_edit'    => 'Schedule edited by the bakery',
		'edit_week'       => 'This week’s quantities changed',
		'rejected'        => 'Standing order rejected',
		'pause'           => 'Standing order paused',
		'resume'          => 'Standing order resumed',
		'skip'            => 'Delivery skipped',
		'skip_next'       => 'Delivery skipped',
		'adjust'          => 'Delivery quantities changed',
		'undo_override'   => 'Delivery change undone',
		'resolve_closure' => 'Customer responded to a closure',
		'closure_handled' => 'Closure request handled',
		'closure_canceled_by_manager' => 'Delivery canceled by bakery for closure',
		'closure_moved_by_manager' => 'Delivery moved by bakery',
		'calendar_moved_by_manager' => 'Delivery moved by bakery',
		'closure_notice_sent' => 'Closure notice sent',
		'report_shortage' => 'Delivery shortage reported',
		'correct_delivery' => 'Delivery shortage reviewed',
		'fulfillment_confirmed' => 'Delivery confirmed',
		'fulfillment_in_production' => 'Delivery marked in production',
		'fulfillment_delivered' => 'Delivery marked delivered',
		'fulfillment_flagged' => 'Delivery flagged',
	);
	$activity = array();
	foreach ( $orders as $order ) {
		$events = (array) get_post_meta( $order->ID, '_bo_history', true );
		foreach ( (array) get_post_meta( $order->ID, '_bo_schedule_reviews', true ) as $review ) {
			if ( isset( $review['decision'], $review['at'] ) ) {
				$events[] = array( 'action' => $review['origin'] ?? $review['decision'] ) + $review;
			}
		}
		foreach ( $events as $event ) {
			$date  = DateTimeImmutable::createFromFormat( DATE_ATOM, $event['at'] ?? '' );
			$label = $labels[ $event['action'] ?? '' ] ?? '';
			if ( $date && $label ) {
				$activity[] = array(
					'name' => $order->post_title,
					'label' => $label . ( ! empty( $event['effective_date'] ) ? ' · Starts ' . bakery_ordering_standing_date_label( $event['effective_date'], 'M j, Y' ) : '' ),
					'at' => $date->getTimestamp(),
					'message' => $event['message'] ?? '',
					'note' => $event['note'] ?? '',
				);
			}
		}
	}
	usort( $activity, static function ( $a, $b ) {
		return $b['at'] <=> $a['at'];
	} );
	return $activity;
}

/** Sort choices for the All standing orders list. */
function bakery_ordering_standing_list_sorts() {
	return array(
		'review'      => 'Needs approval first',
		'customer'    => 'Customer name',
		'starts_asc'  => 'Start date (soonest)',
		'starts_desc' => 'Start date (latest)',
	);
}

function bakery_ordering_standing_list_sort( $value ) {
	return is_string( $value ) && isset( bakery_ordering_standing_list_sorts()[ $value ] ) ? $value : 'review';
}

/** Sort standing orders. The default puts orders needing approval first, then customers A to Z. */
function bakery_ordering_standing_list_sorted( $orders, $sort ) {
	$sort = bakery_ordering_standing_list_sort( $sort );
	$rows = array();
	foreach ( $orders as $order ) {
		$id    = (int) $order->ID;
		$owner = (int) get_post_meta( $id, '_bo_customer_id', true );
		$rows[] = array(
			'order'    => $order,
			'review'   => bakery_ordering_standing_needs_review( $order ) ? 0 : 1,
			'customer' => bakery_ordering_standing_customer_label( $owner ),
			'name'     => bakery_ordering_standing_schedule( $order )['name'],
			'start'    => bakery_ordering_standing_start_date( $id ) ?: '9999-12-31',
			'id'       => $id,
		);
	}
	usort(
		$rows,
		static function ( $a, $b ) use ( $sort ) {
			$by_customer = strnatcasecmp( $a['customer'], $b['customer'] ) ?: strnatcasecmp( $a['name'], $b['name'] );
			$by_id       = $a['id'] <=> $b['id'];
			if ( 'starts_asc' === $sort || 'starts_desc' === $sort ) {
				if ( 'starts_desc' === $sort && ( '9999-12-31' === $a['start'] || '9999-12-31' === $b['start'] ) && $a['start'] !== $b['start'] ) {
					return '9999-12-31' === $a['start'] ? 1 : -1;
				}
				$by_start = strcmp( $a['start'], $b['start'] );
				if ( 'starts_desc' === $sort ) {
					$by_start = -$by_start;
				}
				return $by_start ?: ( $by_customer ?: $by_id );
			}
			if ( 'review' === $sort && $a['review'] !== $b['review'] ) {
				return $a['review'] <=> $b['review'];
			}
			return $by_customer ?: $by_id;
		}
	);
	return array_column( $rows, 'order' );
}
