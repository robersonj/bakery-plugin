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

/** Allocate original lines only when the confirmed amount exactly matches usable full line totals. */
function bakery_ordering_issue_refund_lines( $order, $items, $amount ) {
	$original = $order->get_items();
	$lines    = array();
	$total    = 0;
	foreach ( $items as $item ) {
		$id   = $item['line_id'];
		$line = $original[ $id ] ?? null;
		if ( ! $line || $item['ordered_qty'] !== (float) $line->get_quantity() || 0.0 !== $item['received_qty']
			|| $order->get_qty_refunded_for_item( $id ) || (float) $order->get_total_refunded_for_item( $id ) ) {
			return array();
		}
		$taxes = $line->get_taxes()['total'];
		$lines[ $id ] = array( 'qty' => $line->get_quantity(), 'refund_total' => $line->get_total(), 'refund_tax' => $taxes );
		$total += wc_add_number_precision( (float) $line->get_total() + array_sum( $taxes ) );
	}
	return $total === wc_add_number_precision( (float) $amount ) ? $lines : array();
}

function bakery_ordering_issue_amount( $input ) {
	$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
	if ( ! preg_match( '/\A\d{1,9}(?:\.\d+)?\z/', $input ) || (float) $input <= 0
		|| ( false !== strpos( $input, '.' ) && strlen( substr( strrchr( $input, '.' ), 1 ) ) > $decimals ) ) {
		return '';
	}
	return number_format( (float) $input, $decimals, '.', '' );
}

function bakery_ordering_issue_resolution_input( $report, $input ) {
	$type = bakery_ordering_customer_input( $input, 'decision' );
	if ( ! isset( bakery_ordering_issue_actions()[ $type ] ) || ! in_array( $report['status'], array( 'new', 'in_review' ), true ) ) {
		return 'stale';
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
	$report['resolution'] = $decision;
	unset( $report['refund_attempt'] );
	return bakery_ordering_issue_update( bakery_ordering_issue_add_history( $report, $decision['type'] ) )
		? array( 'result' => $report['status'], 'report' => $report )
		: 'save_failed';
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
	$report['status'] = 'in_review';
	$report['refund_attempt'] = array( 'decision' => $decision );
	$report = bakery_ordering_issue_add_history( $report, 'refund_started' );
	if ( ! bakery_ordering_issue_update( $report ) ) {
		return 'save_failed';
	}
	try {
		$refund = wc_create_refund( array(
			'order_id'       => $order->get_id(),
			'amount'         => $decision['amount'],
			'reason'         => $prefix . ( $decision['customer_note'] ?: 'Wholesale order problem.' ),
			'line_items'     => bakery_ordering_issue_refund_lines( $order, $report['items'], $decision['amount'] ),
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
		if ( 'review' === $decision['type'] ) {
			$report['status'] = 'in_review';
			return bakery_ordering_issue_update( bakery_ordering_issue_add_history( $report, 'review' ) ) ? 'in_review' : 'save_failed';
		}
		if ( 'redeliver' === $decision['type'] && $decision['redelivery_date'] < bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' ) ) {
			return 'invalid_redelivery';
		}
		if ( 'reconcile' === $decision['type'] || ( 'refund' === $decision['type'] && 'record' !== $decision['refund_method'] ) ) {
			return bakery_ordering_issue_apply_refund( $report, $decision, 'reconcile' === $decision['type'] );
		}
		if ( 'refund' === $decision['type'] && ! bakery_ordering_can_issue_refunds() ) {
			return 'forbidden';
		}
		return bakery_ordering_issue_finish( $report, $decision );
	} );
}

function bakery_ordering_issue_customer_resolution( $result ) {
	switch ( $result['type'] ) {
		case 'decline':
			return 'The bakery declined your request.';
		case 'credit':
			return 'The bakery recorded a credit of ' . bakery_ordering_issue_amount_label( $result ) . '.';
		case 'redeliver':
			return 'The bakery scheduled a re-delivery for ' . bakery_ordering_standing_date_label( $result['redelivery_date'], 'l, F j, Y' ) . '.';
		case 'refund':
			$message = 'gateway' === $result['refund_method'] ? 'The refund was processed through the original payment method.' : 'The bakery recorded a manual refund. The bakery will handle the payment separately.';
			return $message . "\nAmount: " . bakery_ordering_issue_amount_label( $result );
		default:
			return 'The bakery has finished reviewing your report.';
	}
}

function bakery_ordering_issue_send_resolution( $report ) {
	$user   = get_userdata( $report['customer'] );
	$order  = $user ? null : bakery_ordering_issue_resolution_order( $report );
	$email  = $user ? $user->user_email : ( $order ? $order->get_billing_email() : '' );
	$result = $report['resolution'];
	$description = bakery_ordering_issue_customer_resolution( $result );
	$message = sprintf( "Update on your bakery problem report #%d (%s).\n\n%s", $report['id'], $report['order_name'], $description );
	if ( $result['customer_note'] ) {
		$message .= "\n\n" . $result['customer_note'];
	}
	return is_email( $email ) && wp_mail( $email, sprintf( 'Bakery report #%d update', $report['id'] ), $message );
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
	wp_safe_redirect( bakery_ordering_issue_manager_url( $args + ( $result ? array( 'issue_result' => $result ) : array() ) ) . '#bo-issue-title', 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_issue_resolution', 'bakery_ordering_handle_issue_resolution' );
add_action( 'admin_post_nopriv_bakery_ordering_issue_resolution', 'bakery_ordering_handle_issue_resolution' );
