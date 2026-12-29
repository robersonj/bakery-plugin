<?php
/** Read-only manager Order History. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_manager_history_url( $args = array() ) {
	return bakery_ordering_manager_url( 'manager-history', $args );
}

function bakery_ordering_manager_history_types() {
	return array(
		'one-off'  => 'One-off order',
		'standing' => 'Standing',
		'weekly'   => 'Weekly order',
	);
}

function bakery_ordering_manager_history_statuses() {
	return array(
		'delivered'     => 'Delivered',
		'not_delivered' => 'Not marked delivered',
		'canceled'      => 'Canceled',
		'refunded'      => 'Refunded',
	);
}

function bakery_ordering_manager_history_sorts() {
	return array(
		'newest'   => 'Newest first',
		'oldest'   => 'Oldest first',
		'customer' => 'Customer name',
		'total'    => 'Highest total',
	);
}

function bakery_ordering_manager_history_sort( $value ) {
	return is_string( $value ) && isset( bakery_ordering_manager_history_sorts()[ $value ] ) ? $value : 'newest';
}

function bakery_ordering_manager_history_void_statuses() {
	return array( 'cancelled', 'canceled', 'failed', 'trash' );
}

/** Status shown for a past delivery, using the saved fulfillment status and any linked WooCommerce order. */
function bakery_ordering_manager_history_status( $fulfillment, $order, $canceled = false ) {
	if ( $order instanceof WC_Order ) {
		$status = $order->get_status();
		if ( 'refunded' === $status ) {
			return 'refunded';
		}
		if ( in_array( $status, bakery_ordering_manager_history_void_statuses(), true ) ) {
			return 'canceled';
		}
	}
	if ( $canceled ) {
		return 'canceled';
	}
	return 'delivered' === $fulfillment ? 'delivered' : 'not_delivered';
}

function bakery_ordering_manager_history_money( $order ) {
	if ( ! $order instanceof WC_Order ) {
		return array( null, 0.0 );
	}
	$refunded = (float) $order->get_total_refunded();
	return array( (float) $order->get_total(), $refunded );
}

function bakery_ordering_manager_history_item_count( $items ) {
	return is_array( $items ) ? count( array_filter( $items ) ) : 0;
}

/** All WooCommerce shop orders, read in batches. */
function bakery_ordering_manager_history_wc_orders() {
	$orders = array();
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return $orders;
	}
	for ( $page = 1, $last = 1; $page <= $last; ++$page ) {
		$result = wc_get_orders( array(
			'type'     => 'shop_order',
			'limit'    => 100,
			'page'     => $page,
			'paginate' => true,
			'orderby'  => 'ID',
			'order'    => 'DESC',
		) );
		$last = $result->max_num_pages;
		foreach ( $result->orders as $order ) {
			$orders[ $order->get_id() ] = $order;
		}
	}
	return $orders;
}

function bakery_ordering_manager_history_wc_date( $order ) {
	$date = bakery_ordering_clean_product_date( $order->get_meta( '_bo_delivery_date' ) );
	if ( $date ) {
		return $date;
	}
	$created = $order->get_date_created();
	return $created ? $created->date( 'Y-m-d' ) : '';
}

/** Recorded standing deliveries, with their linked WooCommerce orders. */
function bakery_ordering_manager_history_standing_rows( $wc_orders, &$claimed ) {
	$rows = array();
	foreach ( bakery_ordering_standing_management_orders() as $standing ) {
		$id    = (int) $standing->ID;
		$owner = (int) get_post_meta( $id, '_bo_customer_id', true );
		$links = (array) get_post_meta( $id, '_bo_fulfilled_orders', true );
		$saved = (array) get_post_meta( $id, '_bo_delivery_status', true );
		$over  = (array) get_post_meta( $id, '_bo_overrides', true );
		$dates = array();
		foreach ( array_keys( $links ) as $date ) {
			$dates[ (string) $date ] = true;
		}
		foreach ( array_keys( $saved ) as $date ) {
			$dates[ (string) $date ] = true;
		}
		foreach ( $over as $date => $override ) {
			if ( is_array( $override ) && ( ! empty( $override['manager_canceled'] ) || ! empty( $override['skip'] ) || 'skip' === ( $override['closure_action'] ?? '' ) ) ) {
				$dates[ (string) $date ] = true;
			}
		}
		foreach ( array_keys( $dates ) as $date ) {
			$date = bakery_ordering_clean_product_date( $date );
			if ( ! $date ) {
				continue;
			}
			$linked_id = absint( $links[ $date ] ?? 0 );
			$order     = $linked_id && isset( $wc_orders[ $linked_id ] ) ? $wc_orders[ $linked_id ] : ( $linked_id && function_exists( 'wc_get_order' ) ? wc_get_order( $linked_id ) : null );
			if ( $order instanceof WC_Order && ( $id !== (int) $order->get_meta( '_bo_standing_order_id' ) || $date !== $order->get_meta( '_bo_delivery_date' ) ) ) {
				$order = null;
			}
			if ( $order instanceof WC_Order ) {
				$claimed[ $order->get_id() ] = true;
			}
			$override  = isset( $over[ $date ] ) && is_array( $over[ $date ] ) ? $over[ $date ] : array();
			$canceled  = ! empty( $override['manager_canceled'] ) || ! empty( $override['skip'] ) || 'skip' === ( $override['closure_action'] ?? '' );
			$fulfillment = bakery_ordering_manager_fulfillment_status( $saved[ $date ] ?? '', $order instanceof WC_Order ? bakery_ordering_manager_fulfillment_status( $order->get_meta( '_bo_fulfillment_status' ), 'confirmed' ) : 'confirmed' );
			list( $total, $refunded ) = bakery_ordering_manager_history_money( $order instanceof WC_Order ? $order : null );
			$target = array( 'source' => 'standing', 'order_id' => $id, 'delivery_date' => $date );
			$rows[] = array(
				'type'           => 'standing',
				'target'         => $target,
				'number'         => (string) $id,
				'name'           => $standing->post_title,
				'customer'       => $owner ? bakery_ordering_standing_customer_label( $owner ) : 'Unknown customer',
				'customer_id'    => $owner,
				'date'           => $date,
				'items'          => $order instanceof WC_Order ? count( $order->get_items() ) : 0,
				'total'          => $total,
				'refunded'       => $refunded,
				'status'         => bakery_ordering_manager_history_status( $fulfillment, $order instanceof WC_Order ? $order : null, $canceled ),
				'fulfillment'    => $fulfillment,
				'detail'         => true,
				'linked_order'   => $order instanceof WC_Order ? $order : null,
				'override_items' => isset( $override['items'] ) && is_array( $override['items'] ) ? $override['items'] : array(),
			);
		}
	}
	return $rows;
}

/**
 * Build history rows from actual records: one-off WooCommerce orders, recorded standing deliveries,
 * and weekly orders. Linked WooCommerce orders are shown once, on their standing or weekly row.
 */
function bakery_ordering_manager_history_rows( $today ) {
	$rows      = array();
	$wc_orders = bakery_ordering_manager_history_wc_orders();
	$claimed   = array();

	$rows = bakery_ordering_manager_history_standing_rows( $wc_orders, $claimed );

	$weekly_ids = get_posts( array(
		'post_type'      => 'bo_weekly_order',
		'post_status'    => array( 'private', 'publish' ),
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'orderby'        => 'ID',
		'order'          => 'DESC',
	) );
	foreach ( $weekly_ids as $weekly_id ) {
		$weekly_id = (int) $weekly_id;
		if ( function_exists( 'bakery_ordering_weekly_record_status_valid' ) && ! bakery_ordering_weekly_record_status_valid( $weekly_id ) ) {
			continue;
		}
		$status = get_post_meta( $weekly_id, '_bo_status', true );
		$linked_id = absint( get_post_meta( $weekly_id, '_bo_woocommerce_order_id', true ) );
		if ( ! in_array( $status, array( 'confirmed', 'cancelled', 'canceled' ), true ) && ! $linked_id ) {
			continue;
		}
		$date = bakery_ordering_clean_product_date( get_post_meta( $weekly_id, '_bo_delivery_date', true ) );
		if ( ! $date ) {
			continue;
		}
		$order = $linked_id && isset( $wc_orders[ $linked_id ] ) ? $wc_orders[ $linked_id ] : ( $linked_id && function_exists( 'wc_get_order' ) ? wc_get_order( $linked_id ) : null );
		if ( $order instanceof WC_Order && $weekly_id !== (int) $order->get_meta( '_bo_weekly_order_id' ) ) {
			$order = null;
		}
		if ( $order instanceof WC_Order ) {
			$claimed[ $order->get_id() ] = true;
		}
		$owner = (int) get_post_meta( $weekly_id, '_bo_customer_id', true );
		$fulfillment = $order instanceof WC_Order ? bakery_ordering_manager_fulfillment_status( $order->get_meta( '_bo_fulfillment_status' ), 'confirmed' ) : 'confirmed';
		list( $total, $refunded ) = bakery_ordering_manager_history_money( $order instanceof WC_Order ? $order : null );
		$items = (array) get_post_meta( $weekly_id, '_bo_items', true );
		$rows[] = array(
			'type'          => 'weekly',
			'target'        => array( 'source' => 'weekly', 'order_id' => $weekly_id ),
			'number'        => (string) $weekly_id,
			'name'          => 'Weekly order #' . $weekly_id,
			'customer'      => $owner ? bakery_ordering_standing_customer_label( $owner ) : 'Unknown customer',
			'customer_id'   => $owner,
			'date'          => $date,
			'items'         => $order instanceof WC_Order ? count( $order->get_items() ) : bakery_ordering_manager_history_item_count( $items ),
			'total'         => $total,
			'refunded'      => $refunded,
			'status'        => bakery_ordering_manager_history_status( $fulfillment, $order instanceof WC_Order ? $order : null, in_array( $status, array( 'cancelled', 'canceled' ), true ) ),
			'fulfillment'   => $fulfillment,
			'detail'        => false,
			'weekly_items'  => $items,
			'linked_order'  => $order instanceof WC_Order ? $order : null,
		);
	}

	foreach ( $wc_orders as $order ) {
		if ( isset( $claimed[ $order->get_id() ] ) || ! bakery_ordering_manager_order_contains_wholesale( $order ) ) {
			continue;
		}
		$row = bakery_ordering_manager_woocommerce_row( $order );
		$date = $row['date'] ?: bakery_ordering_manager_history_wc_date( $order );
		list( $total, $refunded ) = bakery_ordering_manager_history_money( $order );
		$rows[] = array(
			'type'        => 'one-off',
			'target'      => $row['target'],
			'number'      => $row['number'],
			'name'        => $row['name'],
			'customer'    => $row['customer'],
			'customer_id' => $row['customer_id'],
			'date'        => $date,
			'items'       => count( $order->get_items() ),
			'total'       => $total,
			'refunded'    => $refunded,
			'status'      => bakery_ordering_manager_history_status( $row['fulfillment'], $order ),
			'fulfillment' => $row['fulfillment'],
			'detail'      => true,
		);
	}

	return array_values( array_filter( $rows, static function ( $row ) use ( $today ) {
		return ( $row['date'] && $row['date'] < $today )
			|| 'delivered' === $row['fulfillment']
			|| in_array( $row['status'], array( 'canceled', 'refunded' ), true );
	} ) );
}

/** Items for an expandable history row, taken from the saved order or delivery. */
function bakery_ordering_manager_history_expand_items( $row ) {
	$order = $row['linked_order'] ?? null;
	$items = $order instanceof WC_Order ? bakery_ordering_plan_wc_items( $order, true ) : array();
	if ( $items ) {
		return $items;
	}
	if ( 'weekly' === $row['type'] ) {
		return bakery_ordering_plan_standing_items( (array) ( $row['weekly_items'] ?? array() ) );
	}
	if ( 'standing' === $row['type'] && ! empty( $row['override_items'] ) ) {
		return bakery_ordering_plan_standing_items( (array) $row['override_items'] );
	}
	return array();
}

function bakery_ordering_manager_history_filtered( $rows, $filters ) {
	return array_values( array_filter( $rows, static function ( $row ) use ( $filters ) {
		if ( ( $filters['customer'] && $row['customer_id'] !== $filters['customer'] )
			|| ( $filters['type'] && $row['type'] !== $filters['type'] )
			|| ( $filters['status'] && $row['status'] !== $filters['status'] )
			|| ( $filters['from'] && ( ! $row['date'] || $row['date'] < $filters['from'] ) )
			|| ( $filters['to'] && ( ! $row['date'] || $row['date'] > $filters['to'] ) ) ) {
			return false;
		}
		$search = $filters['q'];
		$number = ltrim( $search, '# ' );
		return '' === $search || false !== stripos( $row['customer'] . ' ' . $row['name'], $search ) || ( '' !== $number && false !== stripos( $row['number'], $number ) );
	} ) );
}

function bakery_ordering_manager_history_sorted( $rows, $sort ) {
	$sort = bakery_ordering_manager_history_sort( $sort );
	usort(
		$rows,
		static function ( $a, $b ) use ( $sort ) {
			$by_customer = strnatcasecmp( (string) $a['customer'], (string) $b['customer'] );
			$by_id       = ( $b['target']['order_id'] ?? 0 ) <=> ( $a['target']['order_id'] ?? 0 );
			if ( 'customer' === $sort ) {
				return $by_customer ?: ( strcmp( $b['date'], $a['date'] ) ?: $by_id );
			}
			if ( 'oldest' === $sort ) {
				return strcmp( $a['date'] ?: '9999-12-31', $b['date'] ?: '9999-12-31' ) ?: ( $by_customer ?: $by_id );
			}
			if ( 'total' === $sort ) {
				$a_total = null === $a['total'] ? -1 : $a['total'];
				$b_total = null === $b['total'] ? -1 : $b['total'];
				return ( $b_total <=> $a_total ) ?: ( strcmp( $b['date'], $a['date'] ) ?: $by_id );
			}
			return strcmp( $b['date'], $a['date'] ) ?: ( $by_customer ?: $by_id );
		}
	);
	return $rows;
}
