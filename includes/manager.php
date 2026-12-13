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
	return array( 'manager-today', 'manager-incoming', 'manager-problems', 'manager-conflicts', 'manager-calendar' );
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
			$snapshot['conflicts'][ $planned['key'] ] = $row + array( 'status' => 'Bakery closed · ' . $closure['label'] );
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
		return strcmp( $a['date'], $b['date'] );
	} );
	return $snapshot;
}

function bakery_ordering_attention_counts() {
	$snapshot = bakery_ordering_manager_snapshot();
	return $snapshot ? array(
		'new'       => count( $snapshot['new'] ),
		'approvals' => $snapshot['approvals'],
		'problems'  => $snapshot['problems'],
		'conflicts' => count( $snapshot['conflicts'] ),
	) : array();
}

function bakery_ordering_manager_activity( $orders, $wc ) {
	$activity = bakery_ordering_standing_manager_history( $orders );
	foreach ( $wc as $row ) {
		if ( $row['created'] ) {
			$activity[] = array( 'at' => $row['created'], 'label' => $row['customer'] . ' placed', 'name' => $row['name'], 'url' => $row['url'] );
		}
	}
	foreach ( bakery_ordering_issue_reports() as $report ) {
		if ( ! empty( $report['created_at'] ) ) {
			$activity[] = array( 'at' => $report['created_at'], 'label' => bakery_ordering_issue_customer_label( $report ) . ( $report['manager_filed'] ? ' · Bakery opened a report for' : ' reported a problem with' ), 'name' => $report['order_name'], 'url' => bakery_ordering_issue_manager_url( array( 'report' => $report['id'] ) ) );
		}
	}
	usort( $activity, static function ( $a, $b ) { return $b['at'] <=> $a['at']; } );
	return array_slice( $activity, 0, 8 );
}

function bakery_ordering_manager_waiting_label( $at, $now ) {
	return $at && $at < $now ? 'Waiting ' . human_time_diff( $at, $now ) : 'Received today';
}
