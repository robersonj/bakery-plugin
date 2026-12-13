<?php
/** Billing preferences and corrections for individual fulfilled deliveries. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_standing_default_billing() {
	return array( 'frequency' => 'weekly', 'day' => '' );
}

function bakery_ordering_standing_billing_input( $input ) {
	$frequency = bakery_ordering_customer_input( $input, 'billing_frequency' );
	$day       = bakery_ordering_customer_input( $input, 'billing_day' );
	if ( 'daily' === $frequency ) {
		return array( 'frequency' => 'daily', 'day' => '' );
	}
	if ( 'weekly' === $frequency && isset( bakery_ordering_weekdays()[ $day ] ) ) {
		return array( 'frequency' => 'weekly', 'day' => $day );
	}
	return null;
}

/** Use the locked WooCommerce lines as the original quantities and prices. */
function bakery_ordering_standing_billable_lines( $standing_id, $date, $customer_id ) {
	$links = (array) get_post_meta( $standing_id, '_bo_fulfilled_orders', true );
	$id    = absint( $links[ $date ] ?? 0 );
	$order = $id && function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : false;
	if ( ! $order || $customer_id !== (int) $order->get_customer_id()
		|| $standing_id !== (int) $order->get_meta( '_bo_standing_order_id' )
		|| $date !== $order->get_meta( '_bo_delivery_date' )
		|| 'ready' !== $order->get_meta( '_bo_fulfillment_state' ) ) {
		return array();
	}

	$records = (array) get_post_meta( $standing_id, '_bo_shortages', true );
	$lines   = array();
	foreach ( $order->get_items() as $item ) {
		$product_id = (int) $item->get_meta( '_bo_catalog_product_id' );
		$ordered    = (int) $item->get_quantity();
		if ( ! $product_id || $ordered < 1 ) {
			continue;
		}
		$record   = $records[ $date ][ $product_id ] ?? array();
		$quantity = $record['approved_quantity'] ?? $ordered;
		$lines[ $product_id ] = array(
			'name' => $item->get_name(),
			'ordered' => $ordered,
			'quantity' => $quantity,
			'total' => wc_format_decimal( (float) $item->get_total() * $quantity / $ordered, wc_get_price_decimals() ),
			'report' => $record['report'] ?? null,
		);
	}
	return $lines;
}

function bakery_ordering_report_standing_shortage( $standing_id, $customer_id, $today ) {
	$date = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_POST, 'date' ) );
	$id   = absint( bakery_ordering_customer_input( $_POST, 'product_id' ) );
	$qty  = filter_var( bakery_ordering_customer_input( $_POST, 'received_quantity' ), FILTER_VALIDATE_INT );
	$line = bakery_ordering_standing_billable_lines( $standing_id, $date, $customer_id )[ $id ] ?? null;
	if ( ! $date || $date > $today || ! $line || false === $qty || $qty < 0 || $qty >= $line['quantity'] ) {
		return 'invalid_shortage';
	}
	$records = (array) get_post_meta( $standing_id, '_bo_shortages', true );
	if ( $line['report'] ) {
		return 'shortage_reported';
	}
	$records[ $date ][ $id ]['report'] = array( 'quantity' => $qty, 'at' => bakery_ordering_now()->format( DATE_ATOM ) );
	$result = bakery_ordering_write_standing_order_change( $standing_id, '_bo_shortages', $records, 'report_shortage', $customer_id, bakery_ordering_now(), array( 'date' => $date, 'product' => $id ) );
	return $result ? array(
		'notice' => 'shortage_reported',
		'subject' => 'Standing order shortage reported',
		'message' => sprintf( 'Standing order #%d, delivery %s: %s, quantity received %d.', $standing_id, $date, $line['name'], $qty ),
	) : 'save_failed';
}

/** Future manager screens can record a direct correction or approve a report through this function. */
function bakery_ordering_correct_standing_delivery( $standing_id, $date, $product_id, $quantity, $expected_report = null ) {
	if ( ! bakery_ordering_can_manage_standing_orders() ) {
		return 'forbidden';
	}
	$owner = (int) get_post_meta( $standing_id, '_bo_customer_id', true );
	if ( ! $owner || 'bo_standing_order' !== get_post_type( $standing_id ) ) {
		return 'order_unavailable';
	}
	return bakery_ordering_with_standing_customer_lock( $owner, static function () use ( $standing_id, $date, $product_id, $quantity, $owner, $expected_report ) {
		$now  = bakery_ordering_now();
		$line = bakery_ordering_standing_billable_lines( $standing_id, $date, $owner )[ $product_id ] ?? null;
		if ( ! $line || $date > $now->format( 'Y-m-d' ) || ! is_int( $quantity ) || $quantity < 0 || $quantity > $line['ordered'] ) {
			return 'invalid_shortage';
		}
		if ( null !== $expected_report && ( $expected_report !== $line['report'] || $quantity !== $expected_report['quantity'] ) ) {
			return 'stale';
		}
		$records = (array) get_post_meta( $standing_id, '_bo_shortages', true );
		$records[ $date ][ $product_id ]['approved_quantity'] = $quantity;
		unset( $records[ $date ][ $product_id ]['report'] );
		$saved = bakery_ordering_write_standing_order_change( $standing_id, '_bo_shortages', $records, 'correct_delivery', get_current_user_id(), $now, array( 'date' => $date, 'product' => $product_id, 'before' => $line['quantity'], 'quantity' => $quantity ) );
		return $saved ? 'corrected' : 'save_failed';
	} );
}
