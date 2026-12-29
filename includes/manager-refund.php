<?php
/** Direct manager refund processing using the existing issue resolution machinery. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_manager_refund_reasons() {
	return array(
		'missing' => 'Missing',
		'wrong'   => 'Wrong item',
		'damaged' => 'Damaged',
		'other'   => 'Other',
	);
}

function bakery_ordering_manager_refund_normalize_reason( $reason ) {
	if ( '' === $reason ) {
		return 'refund';
	}
	return isset( bakery_ordering_manager_refund_reasons()[ $reason ] ) ? $reason : null;
}

function bakery_ordering_manager_refund_heading( $order_name ) {
	if ( 0 === stripos( $order_name, 'Order ' ) ) {
		return 'Refund order ' . substr( $order_name, 6 );
	}
	return 'Refund ' . $order_name;
}

function bakery_ordering_manager_refund_money( $amount, $currency = '' ) {
	$value = (float) $amount;
	if ( function_exists( 'wc_price' ) ) {
		$args = $currency ? array( 'currency' => $currency ) : array();
		return trim( html_entity_decode( wp_strip_all_tags( wc_price( $value, $args ) ), ENT_QUOTES, 'UTF-8' ) );
	}
	$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
	return '$' . number_format( $value, $decimals );
}

function bakery_ordering_manager_refund_qty( $qty ) {
	$formatted = rtrim( rtrim( number_format( (float) $qty, 8, '.', '' ), '0' ), '.' );
	return '' === $formatted || '-0' === $formatted ? '0' : $formatted;
}

function bakery_ordering_manager_refund_matches( $context, $validated, $expected_total, $expected_method ) {
	if ( ! preg_match( '/\A\d{1,9}(?:\.\d+)?\z/', $expected_total ) ) {
		return false;
	}
	return $expected_method === $context['method']
		&& number_format( (float) $expected_total, 8, '.', '' ) === number_format( (float) $validated['total'], 8, '.', '' );
}

function bakery_ordering_manager_refund_confirmation_text( $is_manual, $amount, $customer, $count ) {
	$count = (float) $count;
	$items = bakery_ordering_manager_refund_qty( $count ) . ( 1.0 === $count ? ' item' : ' items' );
	if ( $is_manual ) {
		return array(
			'title' => sprintf( 'Record a %s refund for %s?', $amount, $customer ),
			'body'  => sprintf( "%s from this order will be recorded as refunded. You'll need to return the money yourself.", $items ),
		);
	}
	return array(
		'title' => sprintf( 'Refund %s to %s?', $amount, $customer ),
		'body'  => sprintf( "%s from this order will be refunded to %s's original payment method.", $items, $customer ),
	);
}

function bakery_ordering_manager_refund_line_amount( $line_total, $line_taxes, $ordered_qty, $refund_qty, $decimals = 2 ) {
	if ( (float) $ordered_qty <= 0 || (float) $refund_qty <= 0 ) {
		return array( 'qty' => 0.0, 'refund_total' => 0.0, 'refund_tax' => array(), 'amount' => 0.0 );
	}
	$ratio        = (float) $refund_qty / (float) $ordered_qty;
	$refund_total = round( (float) $line_total * $ratio, $decimals );
	$refund_tax   = array();
	foreach ( (array) $line_taxes as $rate_id => $tax ) {
		$refund_tax[ $rate_id ] = round( (float) $tax * $ratio, $decimals );
	}
	$amount = round( $refund_total + array_sum( $refund_tax ), $decimals );
	return array(
		'qty'          => (float) $refund_qty,
		'refund_total' => $refund_total,
		'refund_tax'   => $refund_tax,
		'amount'       => $amount,
	);
}

function bakery_ordering_manager_refund_validate_quantities( $lines, $submitted, $max_order_remaining = null, $decimals = 2 ) {
	if ( ! is_array( $submitted ) || array_diff_key( $submitted, $lines ) ) {
		return 'invalid_items';
	}
	$selected = array();
	$total    = 0.0;
	foreach ( $lines as $key => $line ) {
		if ( array_key_exists( $key, $submitted ) && ! is_scalar( $submitted[ $key ] ) ) {
			return 'invalid_items';
		}
		$raw = isset( $submitted[ $key ] ) ? trim( (string) $submitted[ $key ] ) : '0';
		if ( '' === $raw ) {
			$raw = '0';
		}
		if ( ! preg_match( '/\A\d+(?:\.\d+)?\z/', $raw ) ) {
			return 'invalid_items';
		}
		$qty = (float) $raw;
		if ( 0.0 === $qty ) {
			continue;
		}
		if ( $qty < 0 || ! empty( $line['zero_value'] ) || $qty > (float) $line['remaining_qty'] + 1e-9 ) {
			return 'invalid_items';
		}
		$calc = bakery_ordering_manager_refund_line_amount(
			$line['line_total'],
			$line['line_taxes'],
			$line['ordered_qty'],
			$qty,
			$decimals
		);
		if ( $calc['amount'] <= 0 ) {
			return 'invalid_amount';
		}
		$selected[ $key ] = array(
			'qty'          => $qty,
			'amount'       => number_format( $calc['amount'], $decimals, '.', '' ),
			'amount_float' => $calc['amount'],
			'name'         => $line['name'],
		);
		$total += $calc['amount'];
	}
	if ( ! $selected || $total <= 0 ) {
		return 'no_items';
	}
	$total = round( $total, $decimals );
	if ( null !== $max_order_remaining && $total > round( (float) $max_order_remaining, $decimals ) + 1e-9 ) {
		return 'invalid_amount';
	}
	return array(
		'items'       => $selected,
		'total'       => number_format( $total, $decimals, '.', '' ),
		'total_float' => $total,
	);
}

function bakery_ordering_manager_refund_standing_refunded_qty( $target ) {
	$refunded = array();
	$ids      = get_posts( array(
		'post_type'      => 'bo_issue_report',
		'post_status'    => 'private',
		'fields'         => 'ids',
		'posts_per_page' => -1,
		'meta_key'       => '_bo_issue_source',
		'meta_value'     => bakery_ordering_issue_source_key( $target ),
	) );
	foreach ( $ids as $id ) {
		$record = bakery_ordering_issue_record( $id );
		if ( ! $record || empty( $record['line_resolutions'] ) ) {
			continue;
		}
		foreach ( $record['line_resolutions'] as $key => $line ) {
			if ( 'refund' === ( $line['type'] ?? '' ) && ! empty( $line['qty'] ) ) {
				$refunded[ $key ] = ( $refunded[ $key ] ?? 0.0 ) + (float) $line['qty'];
			}
		}
	}
	return $refunded;
}

function bakery_ordering_manager_refund_context( $target ) {
	if ( ! bakery_ordering_can_manage_orders() || ! bakery_ordering_can_issue_refunds() ) {
		return array(
			'status'  => 'forbidden',
			'message' => 'An administrator must issue refunds.',
		);
	}
	if ( ! $target ) {
		return array(
			'status'  => 'unavailable',
			'message' => 'This order or delivery is unavailable for refunding.',
		);
	}
	$source = bakery_ordering_issue_source( $target, true );
	if ( ! $source ) {
		return array(
			'status'  => 'unavailable',
			'message' => 'This order or delivery is unavailable for refunding.',
		);
	}

	$customer_label = $source['customer']
		? bakery_ordering_standing_customer_label( $source['customer'] )
		: ( $source['row']['customer'] ?? 'Guest' );
	$heading        = bakery_ordering_manager_refund_heading( $source['row']['name'] );
	$base           = array(
		'target'         => $target,
		'source'         => $source,
		'order'          => $source['order'],
		'heading'        => $heading,
		'order_name'     => $source['row']['name'],
		'customer_label' => $customer_label,
	);

	$open = bakery_ordering_issue_open_for( $target );
	if ( $open ) {
		return $base + array(
			'status'  => 'open_report',
			'report'  => $open,
			'message' => 'There is already an open report for this order. Open it to review or issue a refund.',
		);
	}

	$is_standing = 'standing' === $target['source'];
	$order       = $source['order'];
	if ( ! $is_standing ) {
		if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() || $order->get_meta( '_bo_standing_order_id' ) ) {
			return $base + array(
				'status'  => 'unavailable',
				'message' => 'This order is unavailable for refunding.',
			);
		}
		$order_status = $order->get_status();
		if ( 'refunded' === $order_status ) {
			return $base + array(
				'status'  => 'fully_refunded',
				'message' => 'This order has already been fully refunded.',
			);
		}
		if ( in_array( $order_status, array( 'cancelled', 'failed', 'trash', 'auto-draft' ), true ) ) {
			return $base + array(
				'status'  => 'unavailable',
				'message' => "This order can't be refunded.",
			);
		}
		if ( ! $order->is_paid() ) {
			if ( in_array( $order_status, array( 'pending', 'on-hold', 'checkout-draft' ), true ) ) {
				return $base + array(
					'status'  => 'unpaid',
					'message' => "This order hasn't been paid yet.",
				);
			}
			return $base + array(
				'status'  => 'unavailable',
				'message' => "This order can't be refunded.",
			);
		}
		$order_remaining = (float) $order->get_remaining_refund_amount();
		if ( $order_remaining <= 0 ) {
			return $base + array(
				'status'  => 'fully_refunded',
				'message' => 'This order has already been fully refunded.',
			);
		}
	} else {
		$order_remaining = null;
	}

	$charge_lines = $order ? $order->get_items() : array();
	if ( ! $charge_lines ) {
		return $base + array(
			'status'  => 'unavailable',
			'message' => $is_standing
				? 'This standing delivery has no linked charge available to refund.'
				: 'This order has no refundable items.',
		);
	}

	return bakery_ordering_manager_refund_build_lines( $base, $charge_lines, $order_remaining );
}

function bakery_ordering_manager_refund_build_lines( $base, $charge_lines, $order_remaining ) {
	$target      = $base['target'];
	$source      = $base['source'];
	$order       = $base['order'];
	$is_standing = 'standing' === $target['source'];

	$decimals          = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
	$currency          = $order->get_currency();
	$standing_refunded = $is_standing ? bakery_ordering_manager_refund_standing_refunded_qty( $target ) : array();
	$lines             = array();
	$lines_available   = 0.0;
	$has_refundable    = false;

	foreach ( $source['items'] as $key => $item ) {
		$line_id = (int) ( $item['line_id'] ?? 0 );
		$wc_line = $charge_lines[ $line_id ] ?? null;
		if ( ! $wc_line || (float) $wc_line->get_quantity() <= 0 ) {
			continue;
		}
		$ordered_qty  = (float) $wc_line->get_quantity();
		$wc_refunded  = abs( (float) $order->get_qty_refunded_for_item( $line_id ) );
		$already_qty  = $is_standing ? max( $wc_refunded, (float) ( $standing_refunded[ $key ] ?? 0.0 ) ) : $wc_refunded;
		$remaining    = max( 0.0, $ordered_qty - $already_qty );
		$line_total   = (float) $wc_line->get_total();
		$line_taxes   = array_map( 'floatval', (array) ( $wc_line->get_taxes()['total'] ?? array() ) );
		$full_calc    = bakery_ordering_manager_refund_line_amount( $line_total, $line_taxes, $ordered_qty, $ordered_qty, $decimals );
		$unit_price   = $ordered_qty > 0 ? $full_calc['amount'] / $ordered_qty : 0.0;
		$rem_calc     = $remaining > 0
			? bakery_ordering_manager_refund_line_amount( $line_total, $line_taxes, $ordered_qty, $remaining, $decimals )
			: array( 'amount' => 0.0 );
		$zero_value = $remaining > 0 && ( $full_calc['amount'] <= 0 || $rem_calc['amount'] <= 0 );
		if ( $zero_value ) {
			$remaining = 0.0;
		}
		$lines_available += max( 0.0, $rem_calc['amount'] );
		if ( $remaining > 0 ) {
			$has_refundable = true;
		}
		$is_whole = abs( $ordered_qty - round( $ordered_qty ) ) < 1e-9 && abs( $remaining - round( $remaining ) ) < 1e-9;
		$charge   = array(
			'qty'      => $ordered_qty,
			'parts'    => array_merge( array( $line_total ), array_values( $line_taxes ) ),
			'decimals' => $decimals,
		);
		if ( $is_whole && $remaining > 0 && $remaining <= 500 ) {
			$charge['amounts'] = array( 0 );
			for ( $q = 1; $q <= (int) round( $remaining ); $q++ ) {
				$charge['amounts'][] = bakery_ordering_manager_refund_line_amount( $line_total, $line_taxes, $ordered_qty, $q, $decimals )['amount'];
			}
		}
		$lines[ $key ] = array(
			'key'              => $key,
			'line_id'          => $line_id,
			'name'             => $item['name'],
			'unit'             => $item['unit'] ?? '',
			'ordered_qty'      => $ordered_qty,
			'already_refunded' => $already_qty,
			'remaining_qty'    => $remaining,
			'zero_value'       => $zero_value,
			'step'             => $is_whole ? '1' : 'any',
			'line_total'       => $line_total,
			'line_taxes'       => $line_taxes,
			'unit_price'       => $unit_price,
			'unit_price_label' => bakery_ordering_manager_refund_money( $unit_price, $currency ),
			'charge'           => $charge,
		);
	}

	$available_amount = null !== $order_remaining
		? min( round( $order_remaining, $decimals ), round( $lines_available, $decimals ) )
		: round( $lines_available, $decimals );

	if ( ! $has_refundable || $available_amount <= 0 ) {
		if ( in_array( true, array_column( $lines, 'zero_value' ), true ) ) {
			return $base + array(
				'status'  => 'unavailable',
				'message' => 'This order has no remaining items with a refundable value.',
			);
		}
		return $base + array(
			'status'  => 'fully_refunded',
			'message' => 'All items on this order have already been refunded.',
		);
	}

	if ( $is_standing ) {
		$method       = 'record';
		$method_label = 'Record refund (standing delivery)';
		$is_manual    = true;
	} else {
		$gateway = bakery_ordering_issue_refund_gateway( $order );
		if ( $gateway ) {
			$gateway_title = $gateway->get_title() ?: $gateway->get_method_title() ?: 'payment gateway';
			$method        = 'gateway';
			$method_label  = sprintf( 'Refund to original payment method (%s)', $gateway_title );
			$is_manual     = false;
		} else {
			$method       = 'manual';
			$method_label = 'Record manual refund';
			$is_manual    = true;
		}
	}

	return $base + array(
		'status'              => 'ready',
		'is_standing'         => $is_standing,
		'currency'            => $currency,
		'decimals'            => $decimals,
		'lines'               => $lines,
		'order_remaining'     => $order_remaining,
		'available_amount'    => $available_amount,
		'available_label'     => bakery_ordering_manager_refund_money( $available_amount, $currency ),
		'method'              => $method,
		'method_label'        => $method_label,
		'is_manual'           => $is_manual,
		'manual_warning'      => "This only records the refund. You'll need to return the money to the customer yourself.",
	);
}

function bakery_ordering_manager_refund_nonce_action( $target ) {
	return 'bakery_ordering_manager_refund:' . bakery_ordering_issue_source_key( $target );
}

function bakery_ordering_manager_refund_issue_token( $target ) {
	$token = wp_generate_uuid4();
	set_transient(
		'bakery_ordering_mref_' . $token,
		array(
			'manager'    => get_current_user_id(),
			'source_key' => bakery_ordering_issue_source_key( $target ),
		),
		30 * MINUTE_IN_SECONDS
	);
	return $token;
}

function bakery_ordering_manager_refund_consume_token( $token, $target ) {
	if ( ! preg_match( '/\A[a-f0-9-]{36}\z/', $token ) ) {
		return false;
	}
	$key   = 'bakery_ordering_mref_' . $token;
	$entry = get_transient( $key );
	delete_transient( $key );
	return is_array( $entry )
		&& (int) ( $entry['manager'] ?? 0 ) === get_current_user_id()
		&& ( $entry['source_key'] ?? '' ) === bakery_ordering_issue_source_key( $target );
}

function bakery_ordering_manager_refund_save_confirm( $target, $payload ) {
	$token = wp_generate_uuid4();
	$saved = set_transient(
		'bakery_ordering_mrefc_' . $token,
		$payload + array(
			'manager'    => get_current_user_id(),
			'source_key' => bakery_ordering_issue_source_key( $target ),
		),
		10 * MINUTE_IN_SECONDS
	);
	return $saved ? $token : '';
}

function bakery_ordering_manager_refund_get_confirm( $token, $target ) {
	if ( ! preg_match( '/\A[a-f0-9-]{36}\z/', $token ) ) {
		return null;
	}
	$entry = get_transient( 'bakery_ordering_mrefc_' . $token );
	return is_array( $entry )
		&& (int) ( $entry['manager'] ?? 0 ) === get_current_user_id()
		&& ( $entry['source_key'] ?? '' ) === bakery_ordering_issue_source_key( $target )
		? $entry
		: null;
}

function bakery_ordering_manager_refund_consume_confirm( $token, $target ) {
	$entry = bakery_ordering_manager_refund_get_confirm( $token, $target );
	if ( $entry ) {
		delete_transient( 'bakery_ordering_mrefc_' . $token );
	}
	return $entry;
}

function bakery_ordering_manager_refund_history_note( $report ) {
	$resolution = $report['resolution'] ?? array();
	$amount     = bakery_ordering_manager_refund_money( $resolution['amount'] ?? 0, $resolution['currency'] ?? '' );
	$verb       = 'gateway' === ( $resolution['refund_method'] ?? '' ) ? 'Refund issued' : 'Manual refund recorded';
	$parts      = array();
	foreach ( $report['line_resolutions'] ?? array() as $key => $line ) {
		if ( 'refund' === ( $line['type'] ?? '' ) ) {
			$name    = $report['items'][ $key ]['name'] ?? 'Item';
			$parts[] = $name . ' × ' . bakery_ordering_manager_refund_qty( $line['qty'] );
		}
	}
	$note = sprintf( '%s: %s (%s)', $verb, $amount, implode( ', ', $parts ) );
	if ( ! empty( $resolution['customer_note'] ) ) {
		$note .= PHP_EOL . "Customer note: " . $resolution['customer_note'];
	}
	return $note . sprintf( ' · Report #%d', (int) $report['id'] );
}

function bakery_ordering_manager_refund_notice_for_order( $target, $report_id, $result_code ) {
	if ( ! in_array( $result_code, array( 'refund_ok', 'refund_mail_failed' ), true ) || ! $report_id ) {
		return '';
	}
	$report = bakery_ordering_issue_record( $report_id );
	if ( ! $report || bakery_ordering_issue_source_key( $report['target'] ) !== bakery_ordering_issue_source_key( $target ) ) {
		return '';
	}
	$resolution = $report['resolution'] ?? array();
	if ( empty( $resolution['amount'] ) ) {
		return '';
	}
	$amount   = bakery_ordering_manager_refund_money( $resolution['amount'], $resolution['currency'] ?? '' );
	$customer = bakery_ordering_issue_customer_label( $report );
	$message  = 'gateway' === ( $resolution['refund_method'] ?? '' )
		? sprintf( '%s refunded to %s.', $amount, $customer )
		: sprintf( '%s refund recorded for %s.', $amount, $customer );
	if ( 'refund_mail_failed' === $result_code ) {
		$message .= ' Customer notification email could not be sent.';
	}
	return $message;
}

function bakery_ordering_manager_refund_error_messages() {
	return array(
		'no_items'            => 'Choose at least one item to refund.',
		'invalid_items'       => 'Enter valid refund quantities within the remaining refundable amount.',
		'invalid_reason'      => 'Choose a valid refund reason.',
		'invalid_amount'      => 'The refund total exceeds the remaining refundable amount.',
		'gateway_unavailable' => 'The original payment method is no longer available for automatic refunds. Try again to record a manual refund.',
		'stale'               => 'This refund changed, expired, or was already submitted. Review the order and try again.',
		'busy'                => 'Another update is in progress for this order. Try again.',
		'save_failed'         => 'The refund could not be saved. Check the order before trying again.',
		'forbidden'           => 'An administrator must issue refunds.',
	);
}

function bakery_ordering_manager_refund_notify( $report ) {
	$user      = get_userdata( $report['customer'] );
	$order     = $user ? null : bakery_ordering_issue_resolution_order( $report );
	$email     = $user ? $user->user_email : ( $order ? $order->get_billing_email() : '' );
	$result    = $report['resolution'];
	$amount    = bakery_ordering_manager_refund_money( $result['amount'] ?? 0, $result['currency'] ?? '' );
	$order_name = $report['order_name'];
	if ( 0 === stripos( $order_name, 'Order #' ) ) {
		$order_name = 'Order #' . substr( $order_name, 7 );
	}
	$verb    = 'gateway' === ( $result['refund_method'] ?? '' ) ? 'refunded' : 'recorded a refund of';
	$items   = array();
	foreach ( $report['line_resolutions'] ?? array() as $key => $line ) {
		if ( 'refund' === ( $line['type'] ?? '' ) ) {
			$items[] = ( $report['items'][ $key ]['name'] ?? 'Item' ) . ' × ' . bakery_ordering_manager_refund_qty( $line['qty'] )
				. ' — ' . bakery_ordering_manager_refund_money( $line['amount'] ?? 0, $result['currency'] ?? '' );
		}
	}
	$message = sprintf( 'Hos Bakery has %s %s for %s.', $verb, $amount, $order_name );
	if ( $items ) {
		$message .= PHP_EOL . PHP_EOL . 'Items:' . PHP_EOL . implode( PHP_EOL, $items );
	}
	if ( ! empty( $result['customer_note'] ) ) {
		$message .= PHP_EOL . PHP_EOL . $result['customer_note'];
	}
	$title = 'Refund for ' . $order_name;
	$sent  = is_email( $email ) && wp_mail( $email, $title, $message );
	bakery_ordering_notify_customer( $report['customer'], 'problem_resolution', $title, $message, bakery_ordering_issue_customer_url( 'report-problem', array( 'report' => $report['id'] ) ), 'problem:' . $report['id'] . ':' . hash( 'sha256', serialize( $result ) ), $sent );
	return $sent;
}

/** Delete only a newly created report that nobody has changed. Caller must hold the order lock. */
function bakery_ordering_manager_refund_cleanup( $report_id, $revision, $result ) {
	wp_cache_delete( $report_id, 'post_meta' );
	$latest = bakery_ordering_issue_record( $report_id );
	if ( $latest && 'new' === $latest['status'] && empty( $latest['refund_attempt'] )
		&& '' !== $revision && 'refund_pending' !== $result
		&& hash_equals( $revision, bakery_ordering_standing_review_token( $latest ) ) ) {
		wp_delete_post( $report_id, true );
		return array( 'status' => 'error', 'error' => is_string( $result ) ? $result : 'save_failed' );
	}
	if ( $latest ) {
		return array(
			'status'    => 'reconcile',
			'report_id' => (int) $report_id,
			'error'     => ! empty( $latest['refund_attempt'] ) || 'refund_pending' === $result ? 'refund_pending' : 'stale',
		);
	}
	return array( 'status' => 'error', 'error' => 'save_failed' );
}

function bakery_ordering_manager_refund_prepare( $target, $submitted_qty, $problem_key, $customer_note, $expected_total, $expected_method ) {
	$prepared = bakery_ordering_with_standing_customer_lock(
		'issue-source-' . bakery_ordering_issue_source_key( $target ),
		static function () use ( $target, $submitted_qty, $problem_key, $customer_note, $expected_total, $expected_method ) {
			$context = bakery_ordering_manager_refund_context( $target );
			if ( 'open_report' === $context['status'] ) {
				return array( 'status' => 'open_report', 'report_id' => $context['report']['id'] );
			}
			if ( 'ready' !== $context['status'] ) {
				return array( 'status' => 'error', 'error' => 'forbidden' === $context['status'] ? 'forbidden' : 'stale' );
			}
			$validated = bakery_ordering_manager_refund_validate_quantities(
				$context['lines'],
				$submitted_qty,
				$context['order_remaining'],
				$context['decimals']
			);
			if ( ! is_array( $validated ) ) {
				return array( 'status' => 'error', 'error' => $validated );
			}
			if ( ! bakery_ordering_manager_refund_matches( $context, $validated, $expected_total, $expected_method ) ) {
				// The manager must review a changed total before any refund is processed.
				if ( $expected_method === $context['method'] && preg_match( '/\A\d{1,9}(?:\.\d+)?\z/', $expected_total ) ) {
					return array( 'status' => 'total_updated', 'validated' => $validated, 'method' => $context['method'] );
				}
				return array( 'status' => 'error', 'error' => 'stale' );
			}

			$source         = $context['source'];
			$report_items   = array();
			$decision_lines = array();
			foreach ( $validated['items'] as $key => $sel ) {
				$src_item               = $source['items'][ $key ];
				$report_items[ $key ]   = array_merge( $src_item, array(
					'problem'      => $problem_key,
					'reason'       => $problem_key,
					'received_qty' => max( 0.0, (float) $src_item['ordered_qty'] - $sel['qty'] ),
					'affected_qty' => $sel['qty'],
				) );
				$decision_lines[ $key ] = array(
					'type'   => 'refund',
					'qty'    => bakery_ordering_manager_refund_qty( $sel['qty'] ),
					'amount' => $sel['amount'],
				);
			}

			$owner = (int) $source['customer'];
			$data  = bakery_ordering_issue_add_history(
				array(
					'customer'      => $owner,
					'guest_name'    => $owner ? '' : ( $source['row']['customer'] ?? 'Guest' ),
					'target'        => $target,
					'order_name'    => $source['row']['name'],
					'delivery_date' => $source['row']['date'],
					'items'         => $report_items,
					'note'          => $customer_note,
					'photo'         => '',
					'outcome'       => 'refund',
					'status'        => 'new',
					'manager_filed' => true,
					'created_at'    => bakery_ordering_now()->getTimestamp(),
					'history'       => array(),
				),
				'submitted'
			);

			$report_id = wp_insert_post(
				array(
					'post_type'   => 'bo_issue_report',
					'post_status' => 'private',
					'post_title'  => 'Bakery problem report',
					'post_author' => $owner ?: get_current_user_id(),
				),
				true
			);
			if ( is_wp_error( $report_id ) || ! $report_id
				|| ! add_post_meta( $report_id, '_bo_issue_source', bakery_ordering_issue_source_key( $target ), true )
				|| ! add_post_meta( $report_id, '_bo_issue', wp_slash( $data ), true ) ) {
				if ( $report_id && ! is_wp_error( $report_id ) ) {
					wp_delete_post( $report_id, true );
				}
				return array( 'status' => 'error', 'error' => 'save_failed' );
			}

			$report   = bakery_ordering_issue_record( $report_id );
			$decision = $report ? bakery_ordering_issue_resolution_input(
				$report,
				array(
					'decision'      => 'lines',
					'lines'         => $decision_lines,
					'refund_method' => $context['method'],
					'customer_note' => wp_slash( $customer_note ),
					'internal_note' => '',
				)
			) : 'save_failed';

			if ( ! is_array( $decision ) ) {
				return bakery_ordering_manager_refund_cleanup( $report_id, $report ? bakery_ordering_standing_review_token( $report ) : '', $decision );
			}

			return array(
				'status'    => 'prepared',
				'report_id' => (int) $report_id,
				'entry'     => array(
					'report'   => (int) $report_id,
					'manager'  => get_current_user_id(),
					'revision' => bakery_ordering_standing_review_token( $report ),
					'decision' => $decision,
				),
				'order'     => $context['order'],
			);
		}
	);

	return $prepared;
}

function bakery_ordering_manager_refund_execute( $target, $submitted_qty, $problem_key, $customer_note, $expected_total, $expected_method ) {
	$prepared = bakery_ordering_manager_refund_prepare( $target, $submitted_qty, $problem_key, $customer_note, $expected_total, $expected_method );

	if ( 'busy' === $prepared ) {
		return array( 'status' => 'error', 'error' => 'busy' );
	}
	if ( ! is_array( $prepared ) || 'prepared' !== ( $prepared['status'] ?? '' ) ) {
		return is_array( $prepared ) ? $prepared : array( 'status' => 'error', 'error' => 'save_failed' );
	}

	$report_id = $prepared['report_id'];
	$result    = bakery_ordering_issue_apply_resolution( $report_id, $prepared['entry'] );

	if ( is_array( $result ) && ! empty( $result['report'] ) ) {
		$updated   = $result['report'];
		$mail_sent = bakery_ordering_manager_refund_notify( $updated );
		$note_text = bakery_ordering_manager_refund_history_note( $updated );

		if ( 'standing' === $target['source'] ) {
			$history = bakery_ordering_standing_order_history(
				get_post_meta( $target['order_id'], '_bo_history', true ),
				'refund_recorded',
				get_current_user_id(),
				bakery_ordering_now(),
				array(
					'date' => $target['delivery_date'] ?? '',
					'note' => $note_text,
				)
			);
			update_post_meta( $target['order_id'], '_bo_history', wp_slash( $history ) );
		} elseif ( $prepared['order'] instanceof WC_Order ) {
			$prepared['order']->add_order_note( $note_text, false, true );
		}

		return array(
			'status'    => 'success',
			'report_id' => $report_id,
			'mail_sent' => $mail_sent,
		);
	}

	$cleanup = bakery_ordering_with_standing_customer_lock(
		'issue-source-' . bakery_ordering_issue_source_key( $target ),
		static function () use ( $report_id, $prepared, $result ) {
			return bakery_ordering_manager_refund_cleanup( $report_id, $prepared['entry']['revision'], $result );
		}
	);
	if ( 'busy' === $cleanup ) {
		return array( 'status' => 'reconcile', 'report_id' => $report_id, 'error' => 'stale' );
	}
	return $cleanup;
}

function bakery_ordering_handle_manager_refund() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_manage_orders() || ! bakery_ordering_can_issue_refunds() ) {
		wp_die( esc_html__( 'You do not have permission to issue refunds.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	$target = bakery_ordering_manager_incoming_target( $_POST );
	if ( ! $target ) {
		wp_die( esc_html__( 'Invalid order or delivery.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
	}
	check_admin_referer( bakery_ordering_manager_refund_nonce_action( $target ) );

	$refund_url    = bakery_ordering_issue_manager_url( $target + array( 'create' => '1' ) );
	$confirmed     = '1' === bakery_ordering_customer_input( $_POST, 'confirmed' );
	$confirm_token = bakery_ordering_customer_input( $_POST, 'confirm_token' );
	$expected_total  = bakery_ordering_customer_input( $_POST, 'expected_total' );
	$expected_method = bakery_ordering_customer_input( $_POST, 'expected_method' );

	if ( $confirmed && '' !== $confirm_token ) {
		$saved = bakery_ordering_manager_refund_consume_confirm( $confirm_token, $target );
		if ( ! $saved ) {
			wp_safe_redirect( add_query_arg( 'refund_error', 'stale', $refund_url ), 303 );
			exit;
		}
		$submitted_qty = $saved['qty'];
		$problem_key   = $saved['problem_key'];
		$customer_note = $saved['customer_note'];
		if ( ! isset( $saved['expected_total'], $saved['expected_method'] )
			|| $expected_total !== $saved['expected_total'] || $expected_method !== $saved['expected_method'] ) {
			wp_safe_redirect( add_query_arg( 'refund_error', 'stale', $refund_url ), 303 );
			exit;
		}
	} else {
		$token = bakery_ordering_customer_input( $_POST, 'refund_token' );
		if ( ! bakery_ordering_manager_refund_consume_token( $token, $target ) ) {
			wp_safe_redirect( add_query_arg( 'refund_error', 'stale', $refund_url ), 303 );
			exit;
		}
		$reason      = bakery_ordering_customer_input( $_POST, 'reason' );
		$problem_key = bakery_ordering_manager_refund_normalize_reason( $reason );
		if ( null === $problem_key ) {
			wp_safe_redirect( add_query_arg( 'refund_error', 'invalid_reason', $refund_url ), 303 );
			exit;
		}
		$submitted_qty = isset( $_POST['qty'] ) && is_array( $_POST['qty'] ) ? wp_unslash( $_POST['qty'] ) : array();
		$customer_note = sanitize_textarea_field( bakery_ordering_customer_input( $_POST, 'customer_note' ) );

		if ( ! $confirmed ) {
			$context = bakery_ordering_manager_refund_context( $target );
			if ( 'open_report' === $context['status'] ) {
				wp_safe_redirect( bakery_ordering_issue_manager_url( array( 'report' => $context['report']['id'], 'issue_result' => 'already_open' ) ) . '#bo-issue-title', 303 );
				exit;
			}
			if ( 'ready' !== $context['status'] ) {
				wp_safe_redirect( $refund_url, 303 );
				exit;
			}
			$validated = bakery_ordering_manager_refund_validate_quantities(
				$context['lines'],
				$submitted_qty,
				$context['order_remaining'],
				$context['decimals']
			);
			if ( ! is_array( $validated ) ) {
				wp_safe_redirect( add_query_arg( 'refund_error', $validated, $refund_url ), 303 );
				exit;
			}
			// Without JavaScript, the initial form has no calculated total. The confirmation page shows it before any refund.
			if ( $expected_method !== $context['method']
				|| ( '' !== $expected_total && ! bakery_ordering_manager_refund_matches( $context, $validated, $expected_total, $expected_method ) ) ) {
				wp_safe_redirect( add_query_arg( 'refund_error', 'stale', $refund_url ), 303 );
				exit;
			}
			$next_token = bakery_ordering_manager_refund_save_confirm(
				$target,
				array(
					'qty'             => $submitted_qty,
					'problem_key'     => $problem_key,
					'reason'          => $reason,
					'expected_total'  => $validated['total'],
					'expected_method' => $context['method'],
					'customer_note'   => $customer_note,
					'validated'       => $validated,
				)
			);
			if ( '' === $next_token ) {
				wp_safe_redirect( add_query_arg( 'refund_error', 'save_failed', $refund_url ), 303 );
				exit;
			}
			wp_safe_redirect( add_query_arg( 'confirm_token', $next_token, $refund_url ), 303 );
			exit;
		}
	}

	$outcome = bakery_ordering_manager_refund_execute( $target, $submitted_qty, $problem_key, $customer_note, $expected_total, $expected_method );
	if ( 'total_updated' === $outcome['status'] ) {
		$next_token = bakery_ordering_manager_refund_save_confirm(
			$target,
			array(
				'qty'             => $submitted_qty,
				'problem_key'     => $problem_key,
				'customer_note'   => $customer_note,
				'expected_total'  => $outcome['validated']['total'],
				'expected_method' => $outcome['method'],
				'validated'       => $outcome['validated'],
				'total_updated'   => true,
			)
		);
		wp_safe_redirect( add_query_arg( '' !== $next_token ? 'confirm_token' : 'refund_error', '' !== $next_token ? $next_token : 'save_failed', $refund_url ), 303 );
		exit;
	}
	if ( 'success' === $outcome['status'] ) {
		$order_url = bakery_ordering_manager_url(
			'manager-incoming',
			$target + array(
				'bo_result'     => $outcome['mail_sent'] ? 'refund_ok' : 'refund_mail_failed',
				'refund_report' => $outcome['report_id'],
			)
		);
		wp_safe_redirect( $order_url, 303 );
		exit;
	}
	if ( 'open_report' === $outcome['status'] ) {
		wp_safe_redirect( bakery_ordering_issue_manager_url( array( 'report' => $outcome['report_id'], 'issue_result' => 'already_open' ) ) . '#bo-issue-title', 303 );
		exit;
	}
	if ( 'reconcile' === $outcome['status'] ) {
		wp_safe_redirect( bakery_ordering_issue_manager_url( array( 'report' => $outcome['report_id'], 'issue_result' => $outcome['error'] ?? 'refund_pending' ) ) . '#bo-issue-title', 303 );
		exit;
	}
	wp_safe_redirect( add_query_arg( 'refund_error', $outcome['error'] ?? 'save_failed', $refund_url ), 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_manager_refund', 'bakery_ordering_handle_manager_refund' );
add_action( 'admin_post_nopriv_bakery_ordering_manager_refund', 'bakery_ordering_handle_manager_refund' );
