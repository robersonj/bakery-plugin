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
	$overrides = (array) get_post_meta( $id, '_bo_overrides', true );
	$override = $overrides[ $date ] ?? array();
	$row     = bakery_ordering_manager_standing_row( $delivery, $owner );
	$items   = $linked ? bakery_ordering_plan_wc_items( $linked, true ) : bakery_ordering_plan_standing_items( $delivery['items'] );
	$pending = $delivery['pending'];
	$skipped = $delivery['skipped'];
	// Linked snapshots can reset the projected skipped flag. Respect the date override too.
	$canceled = $skipped || ! empty( $delivery['manager_canceled'] ) || ! empty( $override['manager_canceled'] )
		|| ! empty( $override['skip'] ) || ! empty( $override['skipped'] )
		|| in_array( $override['closure_action'] ?? '', array( 'cancel', 'canceled', 'skip', 'skipped', 'moved' ), true )
		|| ( $linked && in_array( $linked->get_status(), array( 'cancelled', 'canceled', 'trash' ), true ) );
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
		'delivery_canceled' => $canceled,
		'flags'           => $flags,
		'url'             => $pending ? bakery_ordering_standing_management_url( 'approvals', array( 'standing_id' => $id ) ) . '#review-' . $id : $row['url'],
		'included'        => $expected && ! $closed && ! $invalid && $items,
		'affected'        => $expected && 'delivered' !== $status && ( $items || $invalid ) && ! $delivery['closure_handled'],
		'closure_resolved' => $skipped || ! empty( $override['skip'] ) || ! empty( $override['manager_canceled'] )
			|| ! empty( $override['handled_at'] ) || ! empty( $override['closure_handled'] )
			|| ! empty( $delivery['manager_canceled'] ) || ! empty( $delivery['closure_handled'] )
			|| 'skip' === ( $override['closure_action'] ?? '' ) || 'moved' === ( $override['closure_action'] ?? '' )
			|| 'moved' === ( $delivery['closure_action'] ?? '' ) || 'delivered' === $status,
		'closure_request' => $request,
		'closure_target' => $row['target'],
		'calendar_move_target' => ! $pending && ! $skipped && ( $linked ? ( 'bo-fulfillment' === $linked->get_status() && 'ready' === $linked->get_meta( '_bo_fulfillment_state' ) ) : empty( $delivery['locked'] ) ) && in_array( $status, array( 'new', 'confirmed', 'flagged' ), true ) ? $row['target'] : array(),
		'customer_closure_request' => $closed ? bakery_ordering_customer_closure_request( $row['target'], $date ) : array(),
		'cutoff'          => $expected && ! $closed && ( $items || $invalid ) ? $delivery['cutoff'] : null,
	);
}

function bakery_ordering_plan_woocommerce_row( $row, $order ) {
	$date = $row['date'];
	$closed = bakery_ordering_is_closed( $date );
	$void = in_array( $order->get_status(), array( 'cancelled', 'canceled', 'trash', 'failed', 'refunded' ), true );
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
		'delivery_canceled' => $void,
		'order_fulfillment' => $void ? '' : $row['fulfillment'],
		'flags'           => $flags,
		'url'             => $row['url'],
		'included'        => ! $closed && ! $void && $items,
		'affected'        => ! $void && 'delivered' !== $row['fulfillment'] && $items,
		'closure_resolved' => $void || 'delivered' === $row['fulfillment'],
		'closure_request' => false,
		'closure_target' => $row['target'],
		'calendar_move_target' => ! $void && in_array( $row['fulfillment'], array( 'new', 'confirmed', 'flagged' ), true ) ? $row['target'] : array(),
		'customer_closure_request' => $closed ? bakery_ordering_customer_closure_request( $row['target'], $date, $order ) : array(),
		'cutoff'          => null,
	);
}

/** A conflict belongs to this occurrence only while its delivery date is closed. */
function bakery_ordering_plan_closure_conflict( $row, $day_closure ) {
	return (bool) $day_closure
		&& empty( $row['closure_resolved'] )
		&& ( ! empty( $row['affected'] ) || ! empty( $row['customer_closure_request'] ) );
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
					'pending' => false, 'skipped' => ! empty( $override[ $date ]['skip'] ),
					'manager_canceled' => ! empty( $override[ $date ]['manager_canceled'] ),
					'invalid_products' => array(), 'adjusted' => isset( $override[ $date ]['items'] ),
					'pending_adjustment' => false, 'closure_action' => $override[ $date ]['closure_action'] ?? '',
					'closure_handled' => ! empty( $override[ $date ]['handled_at'] ) || ! empty( $override[ $date ]['closure_handled'] ),
					'cutoff' => bakery_ordering_get_cutoff( $date ),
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
			'delivery_canceled' => $order && in_array( $order->get_status(), array( 'cancelled', 'canceled', 'trash', 'failed', 'refunded' ), true ),
			'flags' => array( $confirmed ? 'Confirmed' : ( 'pending_late_approval' === $status ? 'Late Request' : 'Awaiting confirmation' ) ),
			'url' => $order ? $order->get_edit_order_url() : bakery_ordering_manager_url( 'manager-incoming', array( 'bo_weekly' => (int) $id ) ) . '#weekly-' . $id,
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
	$today = bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' );
	$day_closures = array();
	foreach ( $rows as &$row ) {
		$parts = explode( ':', (string) $row['key'] );
		$record_id = absint( $parts[1] ?? 0 );
		$order_label = '';
		if ( $record_id && in_array( $parts[0], array( 'standing', 'weekly', 'woocommerce' ), true ) ) {
			$linked_ids = array();
			if ( 'standing' === $parts[0] ) {
				$links = (array) get_post_meta( $record_id, '_bo_fulfilled_orders', true );
				$linked_ids[] = $links[ $row['date'] ] ?? 0;
			} elseif ( 'weekly' === $parts[0] ) {
				$linked_ids[] = get_post_meta( $record_id, '_bo_woocommerce_order_id', true );
				$linked_ids[] = get_post_meta( $record_id, '_bo_wc_order_id', true );
			} else {
				$linked_ids[] = $record_id;
			}
			if ( function_exists( 'wc_get_order' ) ) {
				foreach ( array_unique( array_map( 'absint', $linked_ids ) ) as $linked_id ) {
					$linked_order = $linked_id ? wc_get_order( $linked_id ) : false;
					if ( $linked_order && is_a( $linked_order, 'WC_Order' ) ) {
						$order_label = 'WooCommerce #' . $linked_order->get_order_number();
						break;
					}
				}
			}
			$order_label = $order_label ?: 'Order #' . $record_id;
		}
		$row['calendar_order_label'] = $order_label;
		$edited = false;
		if ( $record_id && 'standing' === $parts[0] ) {
			$overrides = (array) get_post_meta( $record_id, '_bo_overrides', true );
			$edited = ! empty( $overrides[ $row['date'] ]['edited_by_customer'] );
			if ( ! $edited ) {
				foreach ( $overrides as $override ) {
					if ( 'moved' === ( $override['closure_action'] ?? '' ) && $row['date'] === ( $override['moved_to'] ?? '' ) ) {
						$edited = ! empty( $override['edited_by_customer'] );
						break;
					}
				}
			}
		} elseif ( $record_id && 'weekly' === $parts[0] ) {
			$edited = (bool) get_post_meta( $record_id, '_bo_edited_by_customer', true );
		} elseif ( $record_id && 'woocommerce' === $parts[0] && function_exists( 'wc_get_order' ) ) {
			$wc_order = wc_get_order( $record_id );
			$edited = $wc_order && (bool) $wc_order->get_meta( '_bo_edited_by_customer' );
		}
		$row['edited_by_customer'] = $edited;
		if ( $edited && ! in_array( 'Customer edited', $row['flags'], true ) ) {
			$row['flags'][] = 'Customer edited';
		}
		$key = $row['customer_key'] ?? '';
		$row['customer_id'] = preg_match( '/^customer:(\d+)$/', $key, $match ) ? (int) $match[1] : 0;
		$row['message_url'] = $row['customer_id'] ? bakery_ordering_manager_url( 'manager-messages', array( 'customer' => $row['customer_id'] ) ) : '';
		$row['calendar_source'] = 0 === strpos( $row['key'], 'weekly:' ) ? 'weekly' : ( 0 === strpos( $row['key'], 'standing:' ) ? 'standing' : 'order' );
		$pending = ! empty( $row['awaiting_confirmation'] ) || ! empty( $row['closure_request'] ) || ! empty( $row['pending_adjustment'] );
		foreach ( $row['flags'] as $flag ) {
			$pending = $pending || false !== stripos( $flag, 'pending' ) || false !== stripos( $flag, 'awaiting' ) || false !== stripos( $flag, 'late request' );
		}
		$date = $row['date'];
		if ( ! array_key_exists( $date, $day_closures ) ) {
			$day_closures[ $date ] = bakery_ordering_get_closure( $date );
		}
		$conflict = bakery_ordering_plan_closure_conflict( $row, $day_closures[ $date ] );
		$order_status_labels = array( 'new' => 'Awaiting confirmation', 'flagged' => 'Flagged' );
		$order_fulfillment   = $row['order_fulfillment'] ?? '';
		if ( isset( $order_status_labels[ $order_fulfillment ] ) ) {
			$pending = true;
		}
		$row['calendar_status'] = $date < $today ? 'past' : ( $conflict ? 'closure_conflict' : ( $pending ? 'needs_attention' : 'confirmed' ) );
		if ( 'needs_attention' === $row['calendar_status'] && isset( $order_status_labels[ $order_fulfillment ] ) ) {
			$row['status_label'] = $order_status_labels[ $order_fulfillment ];
		}
		$row['is_unconfirmed'] = 'needs_attention' === $row['calendar_status'] && ( 'new' === $order_fulfillment || ! empty( $row['awaiting_confirmation'] ) || in_array( $row['flags'][0] ?? '', array( 'Pending approval', 'Proposed delivery · Pending approval' ), true ) );
		$quantity = 0;
		$unit = null;
		foreach ( $row['items'] as $item ) {
			$quantity += $item['qty'];
			$item_unit = strtolower( trim( $item['unit'] ) );
			$item_unit = in_array( $item_unit, array( 'dozen', 'doz', 'dz' ), true ) ? 'dz' : 'items';
			$unit = null === $unit ? $item_unit : ( $unit === $item_unit ? $unit : 'items' );
		}
		$row['qty_summary'] = number_format_i18n( $quantity, floor( $quantity ) === (float) $quantity ? 0 : 2 ) . ' ' . ( $unit ?: 'items' );
	}
	unset( $row );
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
