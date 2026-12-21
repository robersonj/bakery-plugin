<?php
/** Shared delivery rows for Production, Calendar, and closure review. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_plan_date( $value, $fallback ) {
	return bakery_ordering_clean_product_date( $value ) ?: $fallback;
}

function bakery_ordering_plan_product( $id, $quantity, $name = '', $unit = '', $wc_product_id = 0 ) {
	if ( $id ) {
		$name = $name ?: ( get_the_title( $id ) ?: 'Product #' . $id );
		$unit = $unit ?: ( bakery_ordering_issue_catalog_unit( $id ) ?: 'Each' );
	}
	return array(
		'key'  => ( $id ? 'bakery:' . $id : 'woocommerce:' . $wc_product_id . ':' . $name ) . ':' . strtolower( $unit ),
		'catalog_id' => $id,
		'name' => $name,
		'unit' => $unit,
		'qty'  => (float) $quantity,
	);
}

function bakery_ordering_plan_quantity( $item ) {
	$decimal = rtrim( rtrim( number_format( $item['qty'], 8, '.', '' ), '0' ), '.' );
	$places = strpos( $decimal, '.' );
	$qty = number_format_i18n( (float) $decimal, false === $places ? 0 : strlen( $decimal ) - $places - 1 );
	return trim( $qty . ' ' . bakery_ordering_product_unit_suffix( $item['unit'] ) );
}

function bakery_ordering_plan_standing_items( $quantities ) {
	$items = array();
	foreach ( $quantities as $id => $qty ) {
		if ( $qty > 0 ) {
			$items[] = bakery_ordering_plan_product( $id, $qty );
		}
	}
	return $items;
}

function bakery_ordering_plan_wc_items( $order, $standing = false ) {
	$items = array();
	foreach ( $order->get_items() as $item ) {
		$stored_id  = $standing ? absint( $item->get_meta( '_bo_catalog_product_id' ) ) : 0;
		$catalog_id = $stored_id ?: bakery_ordering_manager_item_catalog_id( $item );
		if ( $catalog_id && $item->get_quantity() > 0 ) {
			$icing = $item->get_meta( '_bo_weekly_icing_quantity' );
			$icing_quantity = '' === $icing ? ( '1' === (string) $item->get_meta( '_bo_weekly_include_icing' ) ? -1 : 0 ) : (int) $icing;
			$items[] = bakery_ordering_plan_product( $catalog_id, $item->get_quantity(), $item->get_name() ) + array( 'icing_quantity' => $icing_quantity );
		}
	}
	return $items;
}

function bakery_ordering_plan_standing_row( $delivery, $owner, $linked ) {
	$id      = (int) $delivery['standing_order']->ID;
	$date    = $delivery['date'];
	$row     = bakery_ordering_manager_standing_row( $delivery, $owner );
	$items   = $linked ? bakery_ordering_plan_wc_items( $linked, true ) : bakery_ordering_plan_standing_items( $delivery['items'] );
	$pending = $delivery['pending'];
	$skipped = $delivery['skipped'];
	$invalid = ! $linked && (bool) $delivery['invalid_products'];
	$closed  = (bool) $delivery['closure'];
	$status  = $row['fulfillment'];
	$flags   = array( $pending ? 'Pending approval' : bakery_ordering_fulfillment_statuses()[ $status ][0] );
	if ( $linked ) {
		$flags[] = 'WooCommerce #' . $linked->get_order_number();
	}
	if ( $skipped ) {
		$flags[] = 'Skipped';
	}
	if ( $closed ) {
		$flags[] = 'Bakery closed';
	}
	if ( $invalid ) {
		$flags[] = 'Needs product review';
	}
	if ( $delivery['adjusted'] ) {
		$flags[] = 'One-off adjustment';
	}
	if ( $delivery['pending_adjustment'] ) {
		$flags[] = 'Pending schedule change';
	}
	$request = in_array( $delivery['closure_action'], array( 'move_request', 'ask' ), true );
	if ( $request ) {
		$flags[] = $delivery['closure_handled'] ? 'Bakery reply recorded' : 'Closure request needs follow-up';
	}
	$expected = ! $pending && ! $skipped;
	return array(
		'key'             => 'standing:' . $id . ':' . $date,
		'customer_key'    => 'customer:' . $owner,
		'customer'        => $row['customer'],
		'label'           => $row['name'],
		'date'            => $date,
		'items'           => $items,
		'flags'           => $flags,
		'url'             => $pending ? bakery_ordering_standing_management_url( 'approvals', array( 'standing_id' => $id ) ) . '#review-' . $id : $row['url'],
		'included'        => $expected && ! $closed && ! $invalid && $items,
		'affected'        => $expected && 'delivered' !== $status && ( $items || $invalid ) && ! $delivery['closure_handled'],
		'closure_request' => $request,
		'closure_target' => $row['target'],
		'calendar_move_target' => ! $pending && ! $skipped && ( $linked ? ( 'bo-fulfillment' === $linked->get_status() && 'ready' === $linked->get_meta( '_bo_fulfillment_state' ) ) : ( empty( $delivery['locked'] ) && empty( $delivery['moved_delivery'] ) ) ) && in_array( $status, array( 'new', 'confirmed', 'flagged' ), true ) ? $row['target'] : array(),
		'customer_closure_request' => $closed ? bakery_ordering_customer_closure_request( $row['target'], $date ) : array(),
		'cutoff'          => $expected && ! $closed && ( $items || $invalid ) ? $delivery['cutoff'] : null,
	);
}

function bakery_ordering_plan_woocommerce_row( $row, $order ) {
	$date = $row['date'];
	$closed = bakery_ordering_is_closed( $date );
	$void = in_array( $order->get_status(), array( 'cancelled', 'failed', 'refunded' ), true );
	$items = bakery_ordering_plan_wc_items( $order );
	$flags = array( bakery_ordering_fulfillment_statuses()[ $row['fulfillment'] ][0] );
	if ( $void ) {
		$flags[] = 'WooCommerce ' . wc_get_order_status_name( $order->get_status() );
	}
	if ( $closed ) {
		$flags[] = 'Bakery closed';
	}
	return array(
		'key'             => 'woocommerce:' . $order->get_id(),
		'customer_key'    => $row['customer_id'] ? 'customer:' . $row['customer_id'] : 'guest:' . $order->get_id(),
		'customer'        => $row['customer'],
		'label'           => $row['name'],
		'date'            => $date,
		'items'           => $items,
		'flags'           => $flags,
		'url'             => $row['url'],
		'included'        => ! $closed && ! $void && $items,
		'affected'        => ! $void && 'delivered' !== $row['fulfillment'] && $items,
		'closure_request' => false,
		'closure_target' => $row['target'],
		'calendar_move_target' => ! $void && in_array( $row['fulfillment'], array( 'new', 'confirmed', 'flagged' ), true ) ? $row['target'] : array(),
		'customer_closure_request' => $closed ? bakery_ordering_customer_closure_request( $row['target'], $date, $order ) : array(),
		'cutoff'          => null,
	);
}

function bakery_ordering_plan_redelivery_row( $report, $date, $scheduled ) {
	$closed = bakery_ordering_is_closed( $date );
	$items  = array();
	foreach ( $scheduled as $item ) {
		$items[] = bakery_ordering_plan_product( $item['catalog_id'], $item['qty'], $item['name'], $item['unit'], $item['product_id'] );
	}
	return array(
		'key'             => 'redelivery:' . $report['id'] . ':' . $date,
		'customer_key'    => $report['customer'] ? 'customer:' . $report['customer'] : 'guest:' . $report['target']['order_id'],
		'customer'        => bakery_ordering_issue_customer_label( $report ),
		'label'           => 'Re-delivery · Report #' . $report['id'],
		'date'            => $date,
		'items'           => $items,
		'flags'           => $closed ? array( 'Re-delivery', 'Bakery closed' ) : array( 'Re-delivery' ),
		'url'             => bakery_ordering_issue_manager_url( array( 'report' => $report['id'] ) ) . '#bo-issue-title',
		'included'        => ! $closed && $items,
		'affected'        => (bool) $items,
		'closure_request' => false,
		'cutoff'          => null,
	);
}

/** Include saved WooCommerce fulfillment lines even when recurrence projections have since changed. */
function bakery_ordering_plan_standing_rows( $orders, $from, $to, $show_pending ) {
	$rows   = array();
	$owners = array();
	foreach ( $orders as $order ) {
		$owner = (int) get_post_meta( $order->ID, '_bo_customer_id', true );
		if ( $owner ) {
			$owners[ $owner ][] = $order;
		}
	}
	foreach ( $owners as $owner => $records ) {
		if ( bakery_ordering_can_access_wholesale( $owner ) ) {
			foreach ( bakery_ordering_project_standing_deliveries( $owner, $from, $to, true ) as $delivery ) {
				$id = (int) $delivery['standing_order']->ID;
				$linked = bakery_ordering_manager_linked_delivery_order( $id, $delivery['date'], $owner, $delivery['woocommerce_id'] );
				$row = bakery_ordering_plan_standing_row( $delivery, $owner, $linked );
				$rows[ $row['key'] ] = $row;
			}
		}
		foreach ( $records as $order ) {
			$id    = (int) $order->ID;
			$links = (array) get_post_meta( $id, '_bo_fulfilled_orders', true );
			foreach ( $links as $date => $wc_id ) {
				$changes = (array) get_post_meta( $id, '_bo_overrides', true );
				if ( ! empty( $changes[ $date ]['manager_canceled'] ) || 'moved' === ( $changes[ $date ]['closure_action'] ?? '' ) ) {
					continue;
				}
				$key = 'standing:' . $id . ':' . $date;
				if ( $date < $from || $date > $to || isset( $rows[ $key ] ) ) {
					continue;
				}
				$linked = bakery_ordering_manager_linked_delivery_order( $id, $date, $owner, $wc_id );
				if ( ! $linked ) {
					continue;
				}
				$override = (array) get_post_meta( $id, '_bo_overrides', true );
				$delivery = array(
					'standing_order' => $order, 'date' => $date, 'closure' => bakery_ordering_get_closure( $date ),
					'pending' => false, 'skipped' => false, 'invalid_products' => array(), 'adjusted' => isset( $override[ $date ]['items'] ),
					'pending_adjustment' => false, 'closure_action' => $override[ $date ]['closure_action'] ?? '',
					'closure_handled' => ! empty( $override[ $date ]['handled_at'] ), 'cutoff' => bakery_ordering_get_cutoff( $date ),
				);
				$rows[ $key ] = bakery_ordering_plan_standing_row( $delivery, $owner, $linked );
			}
			if ( $show_pending && bakery_ordering_can_access_wholesale( $owner ) ) {
				bakery_ordering_plan_pending_dates( $rows, $order, $owner, $from, $to );
			}
		}
	}
	return $rows;
}

/** A proposed addition of a delivery day has no current projected row. */
function bakery_ordering_plan_pending_dates( &$rows, $order, $owner, $from, $to ) {
	$id = (int) $order->ID;
	$proposal = bakery_ordering_standing_pending_revision( $id );
	$start = bakery_ordering_standing_start_date( $id );
	if ( ! $proposal || ! $start || 'active' !== get_post_meta( $id, '_bo_status', true ) ) {
		return;
	}
	$end = bakery_ordering_clean_product_date( get_post_meta( $id, '_bo_end_date', true ) );
	$first = max( $start, $from, bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' ) );
	$last  = $end ? min( $end, $to ) : $to;
	$now   = bakery_ordering_now();
	for ( $day = new DateTimeImmutable( $first, wp_timezone() ); $day->format( 'Y-m-d' ) <= $last; $day = $day->modify( '+1 day' ) ) {
		$date    = $day->format( 'Y-m-d' );
		$key     = 'standing:' . $id . ':' . $date;
		$cutoff  = bakery_ordering_get_cutoff( $date );
		$items   = bakery_ordering_standing_items_for_day( $proposal, strtolower( $day->format( 'l' ) ) );
		if ( isset( $rows[ $key ] ) || ! $items || ! $cutoff || $cutoff <= $now ) {
			continue;
		}
		$rows[ $key ] = array(
			'key' => $key, 'customer_key' => 'customer:' . $owner, 'customer' => bakery_ordering_standing_customer_label( $owner ),
			'label' => $proposal['name'], 'date' => $date, 'items' => bakery_ordering_plan_standing_items( $items ),
			'flags' => array( 'Proposed delivery · Pending approval' ),
			'url' => bakery_ordering_standing_management_url( 'approvals', array( 'standing_id' => $id ) ) . '#review-' . $id,
			'included' => false, 'affected' => false, 'closure_request' => false, 'cutoff' => null,
		);
	}
}

function bakery_ordering_manager_plan_rows( $from, $to, $include_pending = true ) {
	if ( ! bakery_ordering_can_manage_orders() || ! bakery_ordering_clean_product_date( $from ) || ! bakery_ordering_clean_product_date( $to ) || $from > $to ) {
		return array();
	}
	$rows = bakery_ordering_plan_standing_rows( bakery_ordering_standing_management_orders(), $from, $to, $include_pending );
	foreach ( bakery_ordering_manager_woocommerce() as $row ) {
		if ( $row['date'] >= $from && $row['date'] <= $to ) {
			$order = wc_get_order( $row['target']['order_id'] );
			if ( $order ) {
				$delivery = bakery_ordering_plan_woocommerce_row( $row, $order );
				$rows[ $delivery['key'] ] = $delivery;
			}
		}
	}
	$statuses = $include_pending ? array( 'confirmed', 'submitted', 'pending_late_approval' ) : array( 'confirmed' );
	$weekly = bakery_ordering_weekly_query( array(
		array( 'key' => '_bo_status', 'value' => $statuses, 'compare' => 'IN' ),
		array( 'key' => '_bo_delivery_date', 'value' => array( $from, $to ), 'compare' => 'BETWEEN', 'type' => 'DATE' ),
	) );
	foreach ( $weekly as $id ) {
		$customer = (int) get_post_meta( $id, '_bo_customer_id', true );
		$status = get_post_meta( $id, '_bo_status', true );
		$confirmed = 'confirmed' === $status;
		$order_id = (int) get_post_meta( $id, '_bo_woocommerce_order_id', true );
		$order = $confirmed && $order_id && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
		$key = 'weekly:' . $id;
		$can_move = $confirmed
			? ( $order && 'bo-fulfillment' === $order->get_status() && 'ready' === $order->get_meta( '_bo_fulfillment_state' ) )
			: ! $order_id && in_array( $status, array( 'submitted', 'pending_late_approval' ), true );
		$items = $order ? bakery_ordering_plan_wc_items( $order, true ) : bakery_ordering_plan_standing_items( (array) get_post_meta( $id, '_bo_items', true ) );
		if ( ! $order ) {
			$icing = bakery_ordering_weekly_icing_quantities( $id );
			foreach ( $items as &$item ) {
				$item['icing_quantity'] = (int) ( $icing[ $item['catalog_id'] ] ?? 0 );
			}
			unset( $item );
		}
		$rows[ $key ] = array(
			'key' => $key, 'customer_key' => 'customer:' . $customer,
			'customer' => bakery_ordering_standing_customer_label( $customer ),
			'label' => 'Weekly Order', 'date' => get_post_meta( $id, '_bo_delivery_date', true ),
			'items' => $items,
			'flags' => array( $confirmed ? 'Confirmed' : ( 'pending_late_approval' === $status ? 'Late Request' : 'Awaiting confirmation' ) ),
			'url' => $order ? $order->get_edit_order_url() : bakery_ordering_manager_url( 'manager-incoming' ) . '#weekly-' . $id,
			'calendar_move_target' => $can_move ? array( 'source' => 'weekly', 'order_id' => $id, 'delivery_date' => get_post_meta( $id, '_bo_delivery_date', true ) ) : array(),
			'included' => $confirmed, 'affected' => false, 'closure_request' => false, 'cutoff' => null,
			'awaiting_confirmation' => ! $confirmed,
		);
	}
	foreach ( bakery_ordering_issue_reports() as $report ) {
		if ( ! in_array( $report['status'], array( 'handled', 'in_review' ), true ) ) {
			continue;
		}
		$dates = array();
		foreach ( $report['line_resolutions'] ?? array() as $key => $line ) {
			if ( 'redeliver' === $line['type'] && isset( $report['items'][ $key ] ) ) {
				$dates[ $line['redelivery_date'] ][] = array( 'qty' => $line['qty'] ) + $report['items'][ $key ];
			}
		}
		if ( empty( $report['line_resolutions'] ) && ! empty( $report['resolution']['redelivery_date'] ) ) {
			$dates[ $report['resolution']['redelivery_date'] ] = $report['resolution']['redelivery_items'];
		}
		foreach ( $dates as $date => $scheduled ) {
			if ( $date >= $from && $date <= $to ) {
				$delivery = bakery_ordering_plan_redelivery_row( $report, $date, $scheduled );
				$rows[ $delivery['key'] ] = $delivery;
			}
		}
	}
	return $rows;
}

function bakery_ordering_manager_plan_groups( $rows ) {
	$groups = array();
	foreach ( $rows as $row ) {
		$key = $row['customer_key'];
		if ( ! isset( $groups[ $key ] ) ) {
			$groups[ $key ] = array( 'name' => $row['customer'], 'rows' => array() );
		}
		$groups[ $key ]['rows'][] = $row;
	}
	uasort( $groups, static function ( $a, $b ) {
		return strnatcasecmp( $a['name'], $b['name'] );
	} );
	return $groups;
}

/** Add icing to production counts without changing pastry or delivery totals. */
function bakery_ordering_plan_production_items( $items ) {
	$icing = 0;
	foreach ( $items as $item ) {
		$icing += max( 0, (int) ( $item['icing_quantity'] ?? 0 ) );
	}
	if ( $icing > 0 ) {
		$items[] = array( 'key' => 'bakery:weekly-icing', 'catalog_id' => 0, 'name' => 'Icing', 'unit' => '', 'qty' => $icing );
	}
	return $items;
}

function bakery_ordering_manager_plan_totals( $rows ) {
	$totals = array();
	foreach ( $rows as $row ) {
		if ( ! $row['included'] ) {
			continue;
		}
		foreach ( bakery_ordering_plan_production_items( $row['items'] ) as $item ) {
			$key = $item['key'];
			if ( ! isset( $totals[ $key ] ) ) {
				$totals[ $key ] = $item;
			} else {
				$totals[ $key ]['qty'] += $item['qty'];
			}
		}
	}
	uasort( $totals, static function ( $a, $b ) {
		return strnatcasecmp( $a['name'], $b['name'] );
	} );
	return $totals;
}

function bakery_ordering_production_sheet( $input ) {
	$sheet = bakery_ordering_customer_input( $input, 'sheet' );
	return in_array( $sheet, array( 'production', 'deliveries', 'packing' ), true ) ? $sheet : '';
}

function bakery_ordering_plan_summary( $rows ) {
	$customers = array();
	$dozens = 0;
	$deliveries = 0;
	foreach ( $rows as $row ) {
		if ( ! $row['included'] ) {
			continue;
		}
		++$deliveries;
		$customers[ $row['customer_key'] ] = true;
		foreach ( $row['items'] as $item ) {
			$dozens += bakery_ordering_calendar_dozen_quantity( $item );
		}
	}
	return array( 'customers' => count( $customers ), 'deliveries' => $deliveries, 'dozens' => round( $dozens, 2 ) );
}
