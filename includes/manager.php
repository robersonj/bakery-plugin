<?php
/** Read-only manager home and attention queues. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_can_manage_orders() {
	return current_user_can( 'manage_options' );
}

function bakery_ordering_can_approve_standing_orders() {
	return current_user_can( 'manage_options' );
}

function bakery_ordering_can_issue_refunds() {
	return current_user_can( 'manage_options' );
}

function bakery_ordering_manager_views() {
	return array( 'manager-today', 'manager-incoming', 'manager-problems', 'manager-conflicts', 'manager-calendar', 'manager-messages', 'manager-history' );
}

function bakery_ordering_manager_url( $view, $args = array() ) {
	return bakery_ordering_dashboard_redirect_url( array( 'mode' => 'admin', 'view' => $view ) + $args );
}

function bakery_ordering_manager_snapshot() {
	static $snapshot;
	if ( ! bakery_ordering_can_manage_orders() ) {
		return array();
	}
	if ( isset( $snapshot ) ) {
		return $snapshot;
	}

	$now      = bakery_ordering_now()->setTimezone( wp_timezone() );
	$today    = $now->format( 'Y-m-d' );
	$tomorrow = $now->modify( '+1 day' )->format( 'Y-m-d' );
	$settings = bakery_ordering_get_standing_order_settings();
	$last     = $now->modify( '+' . absint( $settings['visible_weeks'] ) . ' weeks' )->format( 'Y-m-d' );
	$orders   = bakery_ordering_standing_management_orders();
	$wc       = bakery_ordering_manager_woocommerce();
	$new      = array();
	foreach ( $wc as $row ) {
		if ( 'new' === $row['fulfillment'] ) {
			$new[] = $row;
		}
	}
	$snapshot = array(
		'today'      => $today,
		'tomorrow'   => $tomorrow,
		'last'       => $last,
		'new'        => $new,
		'weekly_pending' => bakery_ordering_weekly_pending(),
		'deliveries' => array(),
		'conflicts'  => array(),
		'approvals'  => count( array_filter( $orders, 'bakery_ordering_standing_needs_review' ) ),
		'problems'   => bakery_ordering_issue_attention_count(),
	);

	foreach ( bakery_ordering_manager_plan_rows( $today, $last, false ) as $planned ) {
		$date = $planned['date'];
		$row = array( 'name' => $planned['label'], 'customer' => $planned['customer'], 'date' => $date, 'url' => $planned['url'] );
		if ( $date <= $tomorrow && $planned['included'] ) {
			$snapshot['deliveries'][ $date ][] = $planned;
		}
		$closure = bakery_ordering_get_closure( $date );
		if ( $closure && $planned['affected'] && ! $planned['closure_request'] ) {
			$request = $planned['customer_closure_request'] ?? array();
			$status = 'Bakery closed · ' . $closure['label'];
			if ( $request ) {
				$status = 'move' === $request['decision']
					? sprintf( 'Customer requested delivery on %s · Awaiting approval', bakery_ordering_standing_date_label( $request['new_date'], 'D, M j' ) )
					: 'Customer requested cancellation · Awaiting confirmation';
				$status .= ' · ' . $closure['label'];
			}
			$snapshot['conflicts'][ $planned['key'] ] = $row + array(
				'status' => $status,
				'customer_requested' => (bool) $request,
				'customer_request' => $request,
				'target' => $planned['closure_target'] ?? array(),
				'closure' => $closure,
			);
		}
	}
	foreach ( bakery_ordering_standing_management_closures( $orders ) as $request ) {
		if ( ! empty( $request['request']['handled_at'] ) ) {
			continue;
		}
		$id = (int) $request['order']->ID;
		$date = $request['date'];
		$owner = (int) get_post_meta( $id, '_bo_customer_id', true );
		$snapshot['conflicts'][ 'standing:' . $id . ':' . $date ] = array(
			'name'     => bakery_ordering_standing_schedule( $request['order'] )['name'],
			'customer' => bakery_ordering_standing_customer_label( $owner ),
			'date'     => $date,
			'status'   => 'move_request' === $request['request']['closure_action'] ? 'Move requested · Waiting for follow-up' : 'Message to the bakery · Waiting for follow-up',
			'url'      => bakery_ordering_standing_management_url( 'closure-requests', array( 'request' => $id, 'delivery_date' => $date ) ) . '#closure-' . $id . '-' . $date,
		);
	}

	usort( $snapshot['conflicts'], static function ( $a, $b ) {
		return ( ! empty( $b['customer_requested'] ) <=> ! empty( $a['customer_requested'] ) ) ?: strcmp( $a['date'], $b['date'] );
	} );
	return $snapshot;
}

function bakery_ordering_attention_counts() {
	$snapshot = bakery_ordering_manager_snapshot();
	return $snapshot ? array(
		'new'       => count( $snapshot['new'] ) + count( $snapshot['weekly_pending'] ),
		'approvals' => $snapshot['approvals'],
		'problems'  => $snapshot['problems'],
		'conflicts' => count( $snapshot['conflicts'] ),
		'messages'  => bakery_ordering_messages_unread_total_for_manager(),
	) : array();
}

function bakery_ordering_manager_activity( $orders, $wc ) {
	$activity = array_merge( bakery_ordering_standing_manager_history( $orders ), bakery_ordering_saved_manager_events() );
	$seen = array();
	foreach ( $activity as $event ) {
		if ( ! empty( $event['source_key'] ) ) {
			$seen[ $event['source_key'] ] = true;
		}
	}
	foreach ( $wc as $row ) {
		if ( $row['created'] ) {
			$activity[] = array( 'at' => $row['created'], 'label' => $row['customer'] . ' placed', 'name' => $row['name'], 'url' => $row['url'] );
		}
	}
	foreach ( bakery_ordering_issue_reports() as $report ) {
		$labels = array( 'review' => 'Problem report put in review for', 'refund' => 'Refund recorded for', 'mixed' => 'Problem report resolved for', 'redeliver' => 'Re-delivery scheduled for', 'handled' => 'Problem report handled for', 'decline' => 'Problem report declined for', 'credit' => 'Credit recorded for', 'refund_amount_only' => 'Refund amount recorded for' );
		foreach ( $report['history'] ?? array() as $event ) {
			$at = strtotime( $event['at'] ?? '' );
			$label = 'submitted' === ( $event['action'] ?? '' )
				? bakery_ordering_issue_customer_label( $report ) . ( $report['manager_filed'] ? ' · Bakery opened a report for' : ' reported a problem with' )
				: ( $labels[ $event['action'] ?? '' ] ?? '' );
			if ( $at && $label ) {
				$activity[] = array( 'at' => $at, 'label' => $label, 'name' => $report['order_name'], 'url' => bakery_ordering_issue_manager_url( array( 'report' => $report['id'] ) ) );
			}
		}
	}
	foreach ( get_users( array( 'fields' => 'ID', 'meta_key' => bakery_ordering_customer_meta_key() ) ) as $customer ) {
		$profile = get_user_meta( $customer, bakery_ordering_customer_meta_key(), true );
		// Older broadcasts and catalog changes were saved only in customer feeds.
		foreach ( (array) get_user_meta( $customer, '_bo_notifications', true ) as $update ) {
			if ( ! is_array( $update ) || empty( $update['source_key'] ) || isset( $seen[ $update['source_key'] ] ) ) {
				continue;
			}
			$labels = array( 'product_arrival' => 'Wholesale product became available', 'product_removed' => 'Wholesale product removed', 'manager_broadcast' => 'Manager message sent to all customers' );
			$label = $labels[ $update['type'] ?? '' ] ?? '';
			$at = strtotime( $update['created_at'] ?? '' );
			if ( $label && $at ) {
				$seen[ $update['source_key'] ] = true;
				$activity[] = array( 'at' => $at, 'label' => $label, 'name' => 'manager_broadcast' === $update['type'] ? wp_trim_words( $update['message'], 16 ) : $update['title'], 'url' => $update['url'] ?? '' );
			}
		}
		foreach ( $profile['history'] ?? array() as $event ) {
			if ( empty( $event['time'] ) ) {
				continue;
			}
			$before = $event['before']['status'] ?? '';
			$after = $event['after']['status'] ?? '';
			$label = $before !== $after ? 'Wholesale account ' . $after . ' for' : 'Customer profile updated for';
			$activity[] = array( 'at' => (int) $event['time'], 'label' => $label, 'name' => bakery_ordering_standing_customer_label( $customer ), 'url' => bakery_ordering_manager_url( 'customers', array( 'customer' => $customer ) ) );
		}
	}
	usort( $activity, static function ( $a, $b ) { return $b['at'] <=> $a['at']; } );
	return array_slice( $activity, 0, 8 );
}

function bakery_ordering_manager_waiting_label( $at, $now ) {
	return $at && $at < $now ? 'Waiting ' . human_time_diff( $at, $now ) : 'Received today';
}
