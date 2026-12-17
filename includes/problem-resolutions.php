<?php
/** Staff review, confirmed resolutions, and WooCommerce refunds. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_issue_actions() {
	return array(
		'review'    => 'Start review',
		'handled'   => 'Mark as handled',
		'credit'    => 'Record credit',
		'refund'    => 'Refund',
		'redeliver' => 'Schedule re-delivery',
		'decline'   => 'Decline',
		'mixed'     => 'Resolved item by item',
		'reconcile' => 'Check WooCommerce refund record',
	);
}

function bakery_ordering_issue_refund_gateway( $order ) {
	if ( ! $order || ! function_exists( 'wc_get_payment_gateway_by_order' ) ) {
		return null;
	}
	$gateway = wc_get_payment_gateway_by_order( $order );
	return $gateway && $gateway->can_refund_order( $order ) ? $gateway : null;
}

function bakery_ordering_issue_resolution_order( $report ) {
	if ( 'woocommerce' !== $report['target']['source'] || ! function_exists( 'wc_get_order' ) ) {
		return null;
	}
	$order = wc_get_order( $report['target']['order_id'] );
	return $order instanceof WC_Order && $report['customer'] === (int) $order->get_customer_id()
		&& 'shop_order' === $order->get_type() && ! $order->get_meta( '_bo_standing_order_id' ) ? $order : null;
}

/** Use the saved WooCommerce charge, including discounts and each tax rate. */
function bakery_ordering_issue_charge_lines( $report, $order ) {
	if ( ! $order && 'standing' === $report['target']['source'] ) {
		$id = (int) $report['target']['order_id'];
		$date = $report['target']['delivery_date'];
		$links = (array) get_post_meta( $id, '_bo_fulfilled_orders', true );
		$order = bakery_ordering_manager_linked_delivery_order( $id, $date, (int) $report['customer'], absint( $links[ $date ] ?? 0 ) );
	}
	return $order ? $order->get_items() : array();
}

function bakery_ordering_issue_charge_parts( $line, $qty ) {
	$ratio = $qty / (float) $line->get_quantity();
	$decimals = wc_get_price_decimals();
	$taxes = array_map( static function ( $tax ) use ( $ratio, $decimals ) {
		return round( (float) $tax * $ratio, $decimals );
	}, $line->get_taxes()['total'] );
	return array( 'qty' => $qty, 'refund_total' => round( (float) $line->get_total() * $ratio, $decimals ), 'refund_tax' => $taxes );
}

/** Allocate only quantities and amounts that match the original WooCommerce lines. */
function bakery_ordering_issue_refund_lines( $order, $items, $amount, $decisions = null ) {
	$original = $order->get_items();
	$lines = array();
	$total = 0;
	foreach ( $items as $key => $item ) {
		$decision = $decisions[ $key ] ?? null;
		if ( $decisions !== null && 'refund' !== ( $decision['type'] ?? '' ) ) {
			continue;
		}
		$id = $item['line_id'];
		$line = $original[ $id ] ?? null;
		$qty = $decision['qty'] ?? bakery_ordering_issue_affected_qty( $item );
		$ordered = $line ? (float) $line->get_quantity() : 0;
		if ( ! $line || $qty <= 0 || $qty > $ordered - abs( (float) $order->get_qty_refunded_for_item( $id ) ) ) {
			return array();
		}
		$parts = bakery_ordering_issue_charge_parts( $line, $qty );
		if ( $parts['refund_total'] > round( (float) $line->get_total() - abs( (float) $order->get_total_refunded_for_item( $id ) ), wc_get_price_decimals() ) ) {
			return array();
		}
		$line_amount = wc_add_number_precision( $parts['refund_total'] + array_sum( $parts['refund_tax'] ) );
		if ( $decision && $line_amount != wc_add_number_precision( (float) $decision['amount'] ) ) {
			return array();
		}
		$lines[ $id ] = $parts;
		$total += $line_amount;
	}
	return $total == wc_add_number_precision( (float) $amount ) ? $lines : array();
}

function bakery_ordering_issue_amount( $input ) {
	$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
	if ( ! preg_match( '/\A\d{1,9}(?:\.\d+)?\z/', $input ) || (float) $input <= 0
		|| ( false !== strpos( $input, '.' ) && strlen( substr( strrchr( $input, '.' ), 1 ) ) > $decimals ) ) {
		return '';
	}
	return number_format( (float) $input, $decimals, '.', '' );
}

function bakery_ordering_issue_line_decisions( $report, $input, $decision ) {
	$rows = $input['lines'] ?? null;
	if ( ! is_array( $rows ) || ! $report['items'] || array_diff_key( $rows, $report['items'] ) ) {
		return 'invalid_lines';
	}
	$order = bakery_ordering_issue_resolution_order( $report );
	$currency = $order ? $order->get_currency() : ( function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '' );
	$today = bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' );
	$totals = array( 'refund' => 0, 'credit' => 0 );
	$types = array();

	foreach ( $report['items'] as $key => $item ) {
		$row = $rows[ $key ] ?? null;
		$type = is_array( $row ) ? bakery_ordering_customer_input( $row, 'type' ) : '';
		if ( isset( $report['line_resolutions'][ $key ] ) ) {
			if ( '' !== $type ) {
				return 'invalid_lines';
			}
			continue;
		}
		if ( '' === $type ) {
			continue;
		}
		if ( ! in_array( $type, array( 'refund', 'redeliver', 'decline', 'handled' ), true ) ) {
			return 'invalid_lines';
		}
		$line = array( 'type' => $type, 'qty' => bakery_ordering_issue_affected_qty( $item ) );
		$types[ $type ] = true;
		if ( 'refund' === $type && ! bakery_ordering_can_issue_refunds() ) {
			return 'forbidden';
		}
		if ( in_array( $type, array( 'refund', 'redeliver' ), true ) ) {
			$qty = bakery_ordering_customer_input( $row, 'qty' );
			if ( ! preg_match( '/\A\d+(?:\.\d+)?\z/', $qty ) || (float) $qty <= 0 || (float) $qty > $line['qty'] ) {
				return 'invalid_lines';
			}
			$line['qty'] = (float) $qty;
		}
		if ( isset( $totals[ $type ] ) ) {
			$entered_amount = bakery_ordering_customer_input( $row, 'credit' === $type ? 'credit_amount' : 'amount' );
			if ( 'refund' === $type && '' === $entered_amount ) {
				$charge = bakery_ordering_issue_charge_lines( $report, $order )[ $item['line_id'] ] ?? null;
				if ( $charge && $charge->get_quantity() > 0 && $line['qty'] <= $charge->get_quantity() ) {
					$parts = bakery_ordering_issue_charge_parts( $charge, $line['qty'] );
					$entered_amount = number_format( $parts['refund_total'] + array_sum( $parts['refund_tax'] ), wc_get_price_decimals(), '.', '' );
				}
			}
			$amount = bakery_ordering_issue_amount( $entered_amount );
			if ( '' === $amount ) {
				return 'invalid_amount';
			}
			$line += array( 'amount' => $amount, 'currency' => $currency );
			$totals[ $type ] += (float) $amount;
		}
		if ( 'redeliver' === $type ) {
			$date = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $row, 'redelivery_date' ) );
			if ( ! $date || $date < $today ) {
				return 'invalid_redelivery';
			}
			$line['redelivery_date'] = $date;
		}
		if ( 'decline' === $type ) {
			if ( '' === $decision['customer_note'] ) {
				return 'note_required';
			}
			$line['note'] = $decision['customer_note'];
		}
		$decision['lines'][ $key ] = $line;
	}
	if ( ! $types ) {
		return 'invalid_lines';
	}
	$decision['type'] = count( $types ) === 1 ? array_key_first( $types ) : 'mixed';
	$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
	$decision['currency'] = $currency;
	if ( $totals['credit'] ) {
		$decision['credit_total'] = number_format( $totals['credit'], $decimals, '.', '' );
	}
	if ( $totals['refund'] ) {
		$decision['amount'] = number_format( $totals['refund'], $decimals, '.', '' );
		$method = 'standing' === $report['target']['source'] ? 'record' : bakery_ordering_customer_input( $input, 'refund_method' );
		if ( 'standing' !== $report['target']['source'] && ( ! $order || ! in_array( $method, array( 'gateway', 'manual' ), true ) || (float) $decision['amount'] > (float) $order->get_remaining_refund_amount() ) ) {
			return 'invalid_amount';
		}
		if ( 'gateway' === $method && ! bakery_ordering_issue_refund_gateway( $order ) ) {
			return 'gateway_unavailable';
		}
		$decision['refund_method'] = $method;
	}
	return $decision;
}

function bakery_ordering_issue_resolution_input( $report, $input ) {
	$type = bakery_ordering_customer_input( $input, 'decision' );
	if ( ( 'lines' !== $type && ! isset( bakery_ordering_issue_actions()[ $type ] ) ) || ! in_array( $report['status'], array( 'new', 'in_review' ), true ) ) {
		return 'stale';
	}
	if ( in_array( $type, array( 'mixed', 'credit' ), true ) ) {
		return 'invalid_lines';
	}
	if ( in_array( $type, array( 'refund', 'reconcile' ), true ) && ! bakery_ordering_can_issue_refunds() ) {
		return 'forbidden';
	}
	if ( ! empty( $report['refund_attempt'] ) && 'reconcile' !== $type ) {
		return 'refund_pending';
	}
	if ( 'reconcile' === $type && empty( $report['refund_attempt'] ) ) {
		return 'stale';
	}
	if ( 'review' === $type && 'new' !== $report['status'] ) {
		return 'stale';
	}

	$decision = array(
		'type'          => $type,
		'customer_note' => sanitize_textarea_field( bakery_ordering_customer_input( $input, 'customer_note' ) ),
		'internal_note' => sanitize_textarea_field( bakery_ordering_customer_input( $input, 'internal_note' ) ),
	);
	if ( 'lines' === $type ) {
		return bakery_ordering_issue_line_decisions( $report, $input, $decision );
	}
	if ( $report['items'] && ! in_array( $type, array( 'review', 'reconcile' ), true ) ) {
		return 'invalid_lines';
	}
	if ( 'decline' === $type && '' === $decision['customer_note'] ) {
		return 'note_required';
	}
	if ( in_array( $type, array( 'refund', 'credit' ), true ) ) {
		$amount = bakery_ordering_issue_amount( bakery_ordering_customer_input( $input, 'amount' ) );
		if ( ! $amount ) {
			return 'invalid_amount';
		}
		$order = bakery_ordering_issue_resolution_order( $report );
		$decision['amount']   = $amount;
		$decision['currency'] = $order ? $order->get_currency() : ( function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '' );
	}
	if ( 'refund' === $type ) {
		$method = bakery_ordering_customer_input( $input, 'refund_method' );
		if ( 'standing' === $report['target']['source'] ) {
			$method = 'record';
		} elseif ( ! $order || ! in_array( $method, array( 'gateway', 'manual' ), true ) || (float) $amount > (float) $order->get_remaining_refund_amount() ) {
			return 'invalid_amount';
		} elseif ( 'gateway' === $method && ! bakery_ordering_issue_refund_gateway( $order ) ) {
			return 'gateway_unavailable';
		}
		$decision['refund_method'] = $method;
	}
	if ( 'redeliver' === $type ) {
		$day = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $input, 'redelivery_date' ) );
		if ( ! $day || $day < bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' ) ) {
			return 'invalid_redelivery';
		}
		$quantities = is_array( $input['redelivery_qty'] ?? null ) ? $input['redelivery_qty'] : array();
		$items = array();
		foreach ( $report['items'] as $key => $item ) {
			$value = bakery_ordering_customer_input( $quantities, $key );
			if ( '' === $value ) {
				continue;
			}
			if ( ! preg_match( '/\A\d+(?:\.\d+)?\z/', $value ) || (float) $value > $item['ordered_qty'] ) {
				return 'invalid_redelivery';
			}
			if ( (float) $value > 0 ) {
				$items[ $key ] = array( 'qty' => (float) $value, 'name' => $item['name'], 'product_id' => $item['product_id'], 'catalog_id' => $item['catalog_id'] ?? 0, 'unit' => $item['unit'] ?? '' );
			}
		}
		if ( ! $items ) {
			return 'invalid_redelivery';
		}
		$decision['redelivery_date']  = $day;
		$decision['redelivery_items'] = $items;
	}
	return $decision;
}

function bakery_ordering_issue_amount_label( $decision ) {
	return trim( $decision['amount'] . ' ' . ( $decision['currency'] ?? '' ) );
}

function bakery_ordering_issue_refund_message( $decision ) {
	return array(
		'gateway' => 'Refund processed through the payment gateway.',
		'manual'  => 'Recorded as manual refund in WooCommerce. Funds must be returned separately.',
		'record'  => 'Refund recorded for this standing delivery. Funds must be returned separately.',
	)[ $decision['refund_method'] ?? '' ] ?? '';
}

function bakery_ordering_issue_finish( $report, $decision ) {
	$decision['resolved_by'] = get_current_user_id();
	$decision['resolved_at'] = bakery_ordering_now()->setTimezone( wp_timezone() )->format( DATE_ATOM );
	$report['status'] = 'decline' === $decision['type'] ? 'declined' : 'handled';
	if ( isset( $decision['lines'] ) ) {
		foreach ( $decision['lines'] as &$line ) {
			$line['resolved_by'] = $decision['resolved_by'];
			$line['resolved_at'] = $decision['resolved_at'];
			if ( 'refund' === $line['type'] ) {
				$line['refund_method'] = $decision['refund_method'];
				if ( isset( $decision['refund_id'] ) ) {
					$line['refund_id'] = $decision['refund_id'];
				}
			}
		}
		unset( $line );
		$report['line_resolutions'] = ( $report['line_resolutions'] ?? array() ) + $decision['lines'];
		unset( $decision['lines'] );
		$types = array_unique( array_column( $report['line_resolutions'], 'type' ) );
		$complete = count( $report['line_resolutions'] ) === count( $report['items'] );
		$report['status'] = $complete ? ( array( 'decline' ) === array_values( $types ) ? 'declined' : 'handled' ) : 'in_review';
		$decision['type'] = count( $types ) === 1 ? reset( $types ) : 'mixed';
		// Keep the summary current across visits. Individual refund IDs remain on each line.
		$refunds = array_filter( $report['line_resolutions'], static function ( $line ) {
			return 'refund' === $line['type'];
		} );
		if ( $refunds ) {
			$decision['amount'] = number_format( array_sum( array_column( $refunds, 'amount' ) ), function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2, '.', '' );
			$last_refund = end( $refunds );
			$decision['refund_method'] = $last_refund['refund_method'];
			$decision['currency'] = $last_refund['currency'] ?? '';
		}
	}
	if ( ! empty( $decision['amount_only'] ) ) {
		$report = bakery_ordering_issue_add_history( $report, 'refund_amount_only' );
	}
	$report['resolution'] = $decision;
	unset( $report['refund_attempt'] );
	return bakery_ordering_issue_update( bakery_ordering_issue_add_history( $report, $decision['type'] ) )
		? array( 'result' => $report['status'], 'report' => $report )
		: 'save_failed';
}

function bakery_ordering_issue_display_status( $report ) {
	return 'in_review' === $report['status'] && ! empty( $report['line_resolutions'] )
		? 'Partially handled'
		: bakery_ordering_issue_statuses()[ $report['status'] ];
}

/** Journal the attempt before contacting a gateway. An uncertain result blocks further payments. */
function bakery_ordering_issue_apply_refund( $report, $decision, $reconcile ) {
	if ( ! bakery_ordering_can_issue_refunds() ) {
		return 'forbidden';
	}
	$order = bakery_ordering_issue_resolution_order( $report );
	if ( ! $order || ! function_exists( 'wc_create_refund' ) ) {
		return 'source_unavailable';
	}
	$prefix  = sprintf( 'Bakery problem report #%d. ', $report['id'] );
	if ( $reconcile ) {
		$decision = $report['refund_attempt']['decision'];
		$prefix = $report['refund_attempt']['prefix'] ?? $prefix;
		foreach ( $order->get_refunds() as $refund ) {
			if ( 0 === strpos( $refund->get_reason(), $prefix ) && (float) $decision['amount'] === (float) $refund->get_amount()
				&& ( 'gateway' !== $decision['refund_method'] || $refund->get_refunded_payment() ) ) {
				$decision['refund_id'] = $refund->get_id();
				return bakery_ordering_issue_finish( $report, $decision );
			}
		}
		return 'refund_pending';
	}
	if ( (float) $decision['amount'] <= 0 || (float) $decision['amount'] > (float) $order->get_remaining_refund_amount() ) {
		return 'invalid_amount';
	}
	$gateway = 'gateway' === $decision['refund_method'];
	if ( $gateway && ! bakery_ordering_issue_refund_gateway( $order ) ) {
		return 'gateway_unavailable';
	}
	$prefix .= 'Batch ' . wp_generate_uuid4() . '. ';
	$lines = bakery_ordering_issue_refund_lines( $order, $report['items'], $decision['amount'], $decision['lines'] ?? null );
	$decision['amount_only'] = ! $lines;
	$report['status'] = 'in_review';
	$report['refund_attempt'] = array( 'decision' => $decision, 'prefix' => $prefix );
	$report = bakery_ordering_issue_add_history( $report, 'refund_started' );
	if ( ! bakery_ordering_issue_update( $report ) ) {
		return 'save_failed';
	}
	try {
		$refund = wc_create_refund( array(
			'order_id'       => $order->get_id(),
			'amount'         => $decision['amount'],
			'reason'         => $prefix . ( $decision['customer_note'] ?: 'Wholesale order problem.' ),
			'line_items'     => $lines,
			'refund_payment' => $gateway,
			'restock_items'  => false,
			'date_created'   => bakery_ordering_now()->getTimestamp(),
		) );
	} catch ( Throwable $error ) {
		$refund = new WP_Error( 'refund_error', $error->getMessage() );
	}
	if ( ! $refund instanceof WC_Order_Refund ) {
		$report['refund_attempt']['error'] = is_wp_error( $refund ) ? sanitize_text_field( $refund->get_error_message() ) : 'WooCommerce returned no refund record.';
		bakery_ordering_issue_update( bakery_ordering_issue_add_history( $report, 'refund_error' ) );
		return 'refund_pending';
	}
	$decision['refund_id'] = $refund->get_id();
	return bakery_ordering_issue_finish( $report, $decision );
}

function bakery_ordering_issue_apply_resolution( $id, $entry ) {
	if ( ! bakery_ordering_can_manage_orders() ) {
		return 'forbidden';
	}
	$report = bakery_ordering_issue_record( $id );
	if ( ! $report ) {
		return 'stale';
	}
	return bakery_ordering_with_standing_customer_lock( 'issue-source-' . bakery_ordering_issue_source_key( $report['target'] ), static function () use ( $id, $entry ) {
		wp_cache_delete( $id, 'post_meta' );
		$report = bakery_ordering_issue_record( $id );
		if ( ! $report || ! hash_equals( $entry['revision'], bakery_ordering_standing_review_token( $report ) ) ) {
			return 'stale';
		}
		$decision = $entry['decision'];
		if ( 'credit' === $decision['type'] || in_array( 'credit', array_column( $decision['lines'] ?? array(), 'type' ), true ) ) {
			return 'invalid_lines';
		}
		if ( 'review' === $decision['type'] ) {
			$report['status'] = 'in_review';
			return bakery_ordering_issue_update( bakery_ordering_issue_add_history( $report, 'review' ) ) ? 'in_review' : 'save_failed';
		}
		foreach ( $decision['lines'] ?? array( $decision ) as $line ) {
			if ( 'redeliver' === $line['type'] && $line['redelivery_date'] < bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' ) ) {
				return 'invalid_redelivery';
			}
		}
		if ( 'reconcile' === $decision['type'] || ( isset( $decision['refund_method'] ) && 'record' !== $decision['refund_method'] ) ) {
			return bakery_ordering_issue_apply_refund( $report, $decision, 'reconcile' === $decision['type'] );
		}
		if ( isset( $decision['refund_method'] ) && ! bakery_ordering_can_issue_refunds() ) {
			return 'forbidden';
		}
		return bakery_ordering_issue_finish( $report, $decision );
	} );
}

function bakery_ordering_issue_customer_resolution( $result ) {
	switch ( $result['type'] ) {
		case 'handled':
			return 'Marked handled.';
		case 'decline':
			return 'The bakery declined your request.';
		case 'credit':
			return 'The bakery recorded a credit of ' . bakery_ordering_issue_amount_label( $result ) . '.';
		case 'redeliver':
			return 'The bakery scheduled a re-delivery ' . ( isset( $result['qty'] ) ? 'of ' . $result['qty'] . ' ' : '' ) . 'for ' . bakery_ordering_standing_date_label( $result['redelivery_date'], 'l, F j, Y' ) . '.';
		case 'refund':
			$message = 'gateway' === ( $result['refund_method'] ?? '' ) ? 'The refund was processed through the original payment method.' : 'The bakery recorded a manual refund. The bakery will handle the payment separately.';
			return $message . "\nAmount: " . bakery_ordering_issue_amount_label( $result );
		default:
			return 'The bakery has finished reviewing your report.';
	}
}

function bakery_ordering_issue_outcome_lines( $report ) {
	$results = array();
	foreach ( $report['line_resolutions'] ?? array() as $key => $line ) {
		$results[] = $report['items'][ $key ]['name'] . ' — ' . bakery_ordering_issue_customer_resolution( $line );
	}
	return $results ?: array( bakery_ordering_issue_customer_resolution( $report['resolution'] ) );
}

function bakery_ordering_issue_history_summary( $report ) {
	$resolution = $report['resolution'] ?? array();
	if ( ! $resolution ) {
		return '';
	}
	$date = '';
	if ( ! empty( $resolution['resolved_at'] ) ) {
		$timestamp = strtotime( $resolution['resolved_at'] );
		if ( $timestamp ) {
			$date = wp_date( 'm.d.y', $timestamp, wp_timezone() );
		}
	}
	if ( ! $date ) {
		foreach ( array_reverse( $report['history'] ?? array() ) as $event ) {
			if ( in_array( $event['action'] ?? '', array( 'refund', 'mixed', 'redeliver', 'handled', 'decline', 'credit' ), true ) && ! empty( $event['at'] ) ) {
				$timestamp = strtotime( $event['at'] );
				$date = $timestamp ? wp_date( 'm.d.y', $timestamp, wp_timezone() ) : '';
				break;
			}
		}
	}
	$parts = array();
	$refund_items = array();
	foreach ( $report['line_resolutions'] ?? array() as $key => $line ) {
		$name = $report['items'][ $key ]['name'] ?? 'Item';
		if ( 'refund' === $line['type'] ) {
			$refund_items[] = $name . ' (' . $line['qty'] . ')';
		} elseif ( 'redeliver' === $line['type'] ) {
			$parts[] = 'Re-delivery scheduled for ' . $name . ' (' . $line['qty'] . ')';
		} else {
			$parts[] = $name . ' · ' . ( 'decline' === $line['type'] ? 'Declined' : 'Handled' );
		}
	}
	if ( 'refund' === ( $resolution['type'] ?? '' ) && ! $refund_items ) {
		foreach ( $report['items'] ?? array() as $item ) {
			$refund_items[] = $item['name'] . ' (' . bakery_ordering_issue_affected_qty( $item ) . ')';
		}
	}
	if ( $refund_items && isset( $resolution['amount'] ) ) {
		$verb = 'gateway' === ( $resolution['refund_method'] ?? '' ) ? 'Issued refund' : 'Recorded refund';
		$parts[] = $verb . ' for ' . bakery_ordering_issue_amount_label( $resolution ) . ' · ' . implode( ', ', $refund_items );
	}
	if ( ! $parts ) {
		$parts[] = str_replace( "\n", ' · ', bakery_ordering_issue_customer_resolution( $resolution ) );
	}
	return ( $date ? $date . ' · ' : '' ) . implode( '; ', $parts );
}

function bakery_ordering_issue_send_resolution( $report ) {
	$user   = get_userdata( $report['customer'] );
	$order  = $user ? null : bakery_ordering_issue_resolution_order( $report );
	$email  = $user ? $user->user_email : ( $order ? $order->get_billing_email() : '' );
	$result = $report['resolution'];
	$description = implode( "\n\n", bakery_ordering_issue_outcome_lines( $report ) );
	$message = sprintf( "Update on your bakery problem report #%d (%s).\n\n%s", $report['id'], $report['order_name'], $description );
	if ( $result['customer_note'] ) {
		$message .= "\n\n" . $result['customer_note'];
	}
	$title = sprintf( 'Bakery report #%d update', $report['id'] );
	$sent = is_email( $email ) && wp_mail( $email, $title, $message );
	bakery_ordering_notify_customer( $report['customer'], 'problem_resolution', $title, $message, bakery_ordering_issue_customer_url( 'report-problem', array( 'report' => $report['id'] ) ), 'problem:' . $report['id'] . ':' . hash( 'sha256', serialize( $result ) ), $sent );
	return $sent;
}

function bakery_ordering_issue_confirmation( $id, $token ) {
	if ( ! preg_match( '/\A[a-f0-9-]{36}\z/', $token ) ) {
		return null;
	}
	$entry = get_transient( 'bakery_ordering_issue_' . $token );
	return is_array( $entry ) && $entry['report'] === $id && $entry['manager'] === get_current_user_id() ? $entry : null;
}

function bakery_ordering_handle_issue_resolution() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_manage_orders() ) {
		wp_die( esc_html__( 'You do not have permission to manage problem reports.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	$id = absint( bakery_ordering_customer_input( $_POST, 'report' ) );
	$report = bakery_ordering_issue_record( $id );
	$token = bakery_ordering_customer_input( $_POST, 'confirmation' );
	check_admin_referer( 'bakery_ordering_issue_resolution_' . $id . ':' . $token );
	$args = array( 'report' => $id );
	$result = 'stale';
	if ( $report && '' === $token ) {
		$input = bakery_ordering_issue_resolution_input( $report, $_POST );
		$result = $input;
		if ( is_array( $input ) ) {
			$token = wp_generate_uuid4();
			$entry = array( 'report' => $id, 'manager' => get_current_user_id(), 'revision' => bakery_ordering_standing_review_token( $report ), 'decision' => $input );
			if ( 'review' === $input['type'] ) {
				$result = bakery_ordering_issue_apply_resolution( $id, $entry );
			} elseif ( set_transient( 'bakery_ordering_issue_' . $token, $entry, 10 * MINUTE_IN_SECONDS ) ) {
				$args['confirmation'] = $token;
				$result = '';
			} else {
				$result = 'save_failed';
			}
		}
	} elseif ( $report ) {
		$entry  = bakery_ordering_issue_confirmation( $id, $token );
		$result = $entry ? bakery_ordering_issue_apply_resolution( $id, $entry ) : 'stale';
		if ( $entry ) {
			delete_transient( 'bakery_ordering_issue_' . $token );
		}
		if ( is_array( $result ) ) {
			$result = bakery_ordering_issue_send_resolution( $result['report'] ) ? $result['result'] : $result['result'] . '_mail_failed';
		}
	}
	if ( in_array( $result, array( 'handled', 'handled_mail_failed', 'declined', 'declined_mail_failed' ), true ) ) {
		$args['issue_status'] = 0 === strpos( $result, 'declined' ) ? 'declined' : 'handled';
	}
	wp_safe_redirect( bakery_ordering_issue_manager_url( $args + ( $result ? array( 'issue_result' => $result ) : array() ) ) . '#bo-issue-title', 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_issue_resolution', 'bakery_ordering_handle_issue_resolution' );
add_action( 'admin_post_nopriv_bakery_ordering_issue_resolution', 'bakery_ordering_handle_issue_resolution' );
