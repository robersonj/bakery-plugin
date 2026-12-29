<?php
/** Wholesale catalog cart to WooCommerce checkout. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function bakery_ordering_wholesale_checkout_blocked_for_admin() {
	global $bakery_ordering_customer_view;
	return current_user_can( 'manage_options' ) || ! empty( $bakery_ordering_customer_view );
}

function bakery_ordering_wholesale_checkout_delivery_date() {
	$now = bakery_ordering_now()->setTimezone( wp_timezone() );
	$cycle = bakery_ordering_weekly_cycles( $now );
	$target = ( $now >= $cycle['cutoff'] ) ? $cycle['d2'] : $cycle['d1'];
	return bakery_ordering_weekly_open_date( $target );
}

function bakery_ordering_wholesale_checkout_lines( $raw, $customer_id, $delivery_date ) {
	$lines = array();
	$errors = array();
	if ( ! is_array( $raw ) || empty( $raw ) || count( $raw ) > 200 ) {
		return array(
			'lines'  => $lines,
			'errors' => array( 'Your cart is empty or could not be read.' ),
		);
	}

	$merged = array();
	foreach ( $raw as $entry ) {
		if ( ! is_array( $entry ) || ! array_key_exists( 'id', $entry ) || ! array_key_exists( 'quantity', $entry ) ) {
			$errors[] = 'An item in your cart could not be read.';
			continue;
		}

		$id = absint( $entry['id'] );
		$qty = filter_var( $entry['quantity'], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		if ( 0 === $id || false === $qty ) {
			$errors[] = 'An item in your cart has an invalid quantity.';
			continue;
		}

		$merged[ $id ] = ( $merged[ $id ] ?? 0 ) + $qty;
	}

	foreach ( $merged as $id => $qty ) {
		$name = get_the_title( $id );
		if ( 'bo_product' !== get_post_type( $id ) ) {
			$errors[] = 'An item in your cart is no longer available.';
			continue;
		}
		if ( ! bakery_ordering_is_wholesale_product( $id ) ) {
			$errors[] = $name . ' is not a wholesale product.';
			continue;
		}
		if ( 'publish' !== get_post_status( $id ) ) {
			$errors[] = $name . ' is no longer available.';
			continue;
		}

		$start = get_post_meta( $id, '_bo_product_start_date', true );
		if ( '' !== $start && $start > $delivery_date ) {
			$errors[] = $name . ' is not available for this delivery date.';
			continue;
		}
		$end = get_post_meta( $id, '_bo_product_end_date', true );
		if ( '' !== $end && $end < $delivery_date ) {
			$errors[] = $name . ' is not available for this delivery date.';
			continue;
		}

		$excluded = bakery_ordering_weekly_product_exclusion( $id, $delivery_date );
		if ( 'standing_order_only' === $excluded ) {
			$errors[] = $name . ' can only be ordered with a standing order.';
			continue;
		}
		if ( '' !== $excluded ) {
			$errors[] = $name . ' is not available for this delivery date.';
			continue;
		}

		$step = max( 1, absint( get_post_meta( $id, '_bo_pack_quantity', true ) ) );
		if ( 0 !== $qty % $step ) {
			$errors[] = $name . ' must be ordered in multiples of ' . $step . '.';
			continue;
		}

		$wc_id = absint( get_post_meta( $id, '_bo_woocommerce_product_id', true ) );
		$wc = $wc_id && function_exists( 'wc_get_product' ) ? wc_get_product( $wc_id ) : false;
		if ( ! $wc || 'private' !== $wc->get_status() || $id !== absint( $wc->get_meta( '_bo_catalog_product_id' ) ) ) {
			$errors[] = $name . ' is not ready for checkout.';
			continue;
		}

		$price = bakery_ordering_standing_unit_price( $id, $customer_id );
		if ( null === $price ) {
			$errors[] = $name . ' has no price.';
			continue;
		}

		$lines[] = array(
			'catalog_id' => (int) $id,
			'wc_id'      => $wc_id,
			'quantity'   => (int) $qty,
			'price'      => (float) $price,
		);
	}

	return array(
		'lines'  => $lines,
		'errors' => $errors,
	);
}

function bakery_ordering_wholesale_checkout_return_url( $code = '' ) {
	$url = isset( $_POST['return_url'] ) && is_string( $_POST['return_url'] ) ? wp_validate_redirect( wp_unslash( $_POST['return_url'] ), '' ) : '';
	if ( '' !== $url ) {
		$url = remove_query_arg( 'bo_checkout_error', $url );
	}
	if ( '' === $url ) {
		$url = bakery_ordering_dashboard_redirect_url( array( 'mode' => 'customer', 'view' => 'products' ) );
	}
	if ( '' !== $code ) {
		$url = add_query_arg( 'bo_checkout_error', $code, $url );
	}
	return $url;
}

function bakery_ordering_handle_wholesale_checkout() {
	$redirect = static function ( $code = '' ) {
		if ( function_exists( 'WC' ) ) {
			$wc = WC();
			if ( $wc && ! $wc->session && method_exists( $wc, 'initialize_session' ) ) {
				$wc->initialize_session();
			}
			if ( $wc && ! $wc->customer && method_exists( $wc, 'initialize_customer' ) ) {
				$wc->initialize_customer();
			}
			if ( $wc && ! $wc->cart && function_exists( 'wc_load_cart' ) ) {
				wc_load_cart();
			}
			if ( $wc && $wc->cart ) {
				$wc->cart->set_session();
			}
			if ( $wc && $wc->session ) {
				$wc->session->save_data();
			}
		}
		wp_safe_redirect( bakery_ordering_wholesale_checkout_return_url( $code ), 303 );
		exit;
	};

	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		$redirect();
	}
	check_admin_referer( 'bakery_ordering_wholesale_checkout' );
	if ( bakery_ordering_wholesale_checkout_blocked_for_admin() ) {
		$redirect( 'preview' );
	}
	$customer_id = get_current_user_id();
	if ( ! bakery_ordering_can_access_wholesale( $customer_id ) ) {
		$redirect( 'access' );
	}
	if ( ! function_exists( 'WC' ) ) {
		$redirect( 'unavailable' );
	}
	if ( ! WC()->cart && function_exists( 'wc_load_cart' ) ) {
		wc_load_cart();
	}
	if ( ! WC()->cart ) {
		$redirect( 'unavailable' );
	}
	if ( ! WC()->session && method_exists( WC(), 'initialize_session' ) ) {
		WC()->initialize_session();
	}
	if ( ! WC()->customer && method_exists( WC(), 'initialize_customer' ) ) {
		WC()->initialize_customer();
	}

	$json = bakery_ordering_customer_input( $_POST, 'items' );
	$raw = json_decode( $json, true );
	$date = bakery_ordering_wholesale_checkout_delivery_date();
	if ( '' === $date ) {
		$redirect( 'nodate' );
	}
	$result = bakery_ordering_wholesale_checkout_lines( $raw, $customer_id, $date );
	if ( ! empty( $result['errors'] ) ) {
		set_transient( 'bakery_ordering_wc_errors_' . $customer_id, $result['errors'], 5 * MINUTE_IN_SECONDS );
		$redirect( 'items' );
	}
	if ( bakery_ordering_cart_type_flags()['retail'] ) {
		$redirect( 'retail' );
	}

	foreach ( WC()->cart->get_cart() as $key => $item ) {
		if ( ! empty( $item['bakery_ordering_wholesale'] ) || bakery_ordering_is_linked_wholesale_wc_product( $item['product_id'] ) ) {
			WC()->cart->remove_cart_item( $key );
		}
	}
	$added = 0;
	foreach ( $result['lines'] as $line ) {
		$key = WC()->cart->add_to_cart( $line['wc_id'], $line['quantity'], 0, array(), array( 'bakery_ordering_wholesale' => 1, 'bakery_ordering_catalog_id' => $line['catalog_id'] ) );
		if ( $key ) {
			$added++;
		}
	}
	if ( $added !== count( $result['lines'] ) ) {
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			if ( ! empty( $item['bakery_ordering_wholesale'] ) || bakery_ordering_is_linked_wholesale_wc_product( $item['product_id'] ) ) {
				WC()->cart->remove_cart_item( $key );
			}
		}
		$redirect( 'add' );
	}

	WC()->session->set( 'bakery_ordering_wholesale_checkout', array(
		'customer_id'  => $customer_id,
		'delivery_date' => $date,
		'started'       => time(),
	) );
	WC()->cart->calculate_totals();
	WC()->cart->set_session();
	WC()->session->save_data();
	wp_safe_redirect( wc_get_checkout_url(), 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_wholesale_checkout', 'bakery_ordering_handle_wholesale_checkout' );

function bakery_ordering_wholesale_checkout_active() {
	if ( ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->session ) {
		return false;
	}
	if ( WC()->cart->is_empty() ) {
		return false;
	}
	$flags = bakery_ordering_cart_type_flags();
	if ( $flags['retail'] || ! $flags['wholesale'] ) {
		return false;
	}
	$customer_id = get_current_user_id();
	if ( ! bakery_ordering_can_access_wholesale( $customer_id ) ) {
		return false;
	}
	$state = WC()->session->get( 'bakery_ordering_wholesale_checkout' );
	if ( ! is_array( $state ) || (int) ( $state['customer_id'] ?? 0 ) !== $customer_id ) {
		return false;
	}
	return true;
}

function bakery_ordering_wholesale_checkout_cart_item_from_session( $cart_item, $values, $key ) {
	if ( isset( $values['bakery_ordering_wholesale'] ) ) {
		$cart_item['bakery_ordering_wholesale'] = $values['bakery_ordering_wholesale'];
	}
	if ( isset( $values['bakery_ordering_catalog_id'] ) ) {
		$cart_item['bakery_ordering_catalog_id'] = absint( $values['bakery_ordering_catalog_id'] );
	}
	return $cart_item;
}
add_filter( 'woocommerce_get_cart_item_from_session', 'bakery_ordering_wholesale_checkout_cart_item_from_session', 10, 3 );

function bakery_ordering_wholesale_checkout_prices( $cart ) {
	static $running = false;
	if ( $running ) {
		return;
	}
	if ( ! bakery_ordering_wholesale_checkout_active() ) {
		return;
	}
	$running = true;
	foreach ( $cart->get_cart() as $item ) {
		if ( empty( $item['bakery_ordering_wholesale'] ) || empty( $item['bakery_ordering_catalog_id'] ) || empty( $item['data'] ) ) {
			continue;
		}
		$price = bakery_ordering_standing_unit_price( absint( $item['bakery_ordering_catalog_id'] ), get_current_user_id() );
		if ( null !== $price ) {
			$item['data']->set_price( $price );
		}
	}
	$running = false;
}
add_action( 'woocommerce_before_calculate_totals', 'bakery_ordering_wholesale_checkout_prices', 20, 1 );

function bakery_ordering_wholesale_checkout_tax() {
	if ( ! function_exists( 'WC' ) || ! WC()->customer || ! WC()->session ) {
		return;
	}
	$flag = 'bakery_ordering_wholesale_tax_applied';
	if ( bakery_ordering_wholesale_checkout_active() ) {
		$profile = get_user_meta( get_current_user_id(), bakery_ordering_customer_meta_key(), true );
		if ( is_array( $profile ) && 'exempt' === ( $profile['tax'] ?? '' ) ) {
			WC()->customer->set_is_vat_exempt( true );
			WC()->session->set( $flag, 'yes' );
			return;
		}
	}
	if ( 'yes' === WC()->session->get( $flag ) ) {
		WC()->customer->set_is_vat_exempt( false );
		WC()->session->set( $flag, null );
	}
}
add_action( 'woocommerce_before_calculate_totals', 'bakery_ordering_wholesale_checkout_tax', 15 );
add_action( 'wp_loaded', 'bakery_ordering_wholesale_checkout_tax', 30 );

function bakery_ordering_wholesale_checkout_no_shipping( $needs ) {
	return bakery_ordering_wholesale_checkout_active() ? false : $needs;
}
add_filter( 'woocommerce_cart_needs_shipping', 'bakery_ordering_wholesale_checkout_no_shipping' );
add_filter( 'woocommerce_cart_needs_shipping_address', 'bakery_ordering_wholesale_checkout_no_shipping' );

function bakery_ordering_wholesale_checkout_current_lines() {
	$raw = array();
	foreach ( WC()->cart->get_cart() as $item ) {
		if ( ! empty( $item['bakery_ordering_wholesale'] ) ) {
			$raw[] = array(
				'id'       => absint( $item['bakery_ordering_catalog_id'] ),
				'quantity' => (int) $item['quantity'],
			);
		}
	}
	$state = WC()->session->get( 'bakery_ordering_wholesale_checkout' );
	$date = is_array( $state ) ? (string) ( $state['delivery_date'] ?? '' ) : '';
	if ( $date !== bakery_ordering_wholesale_checkout_delivery_date() ) {
		return array(
			'lines'  => array(),
			'errors' => array( 'The delivery date has changed. Go back to the Product Catalog and press Checkout again.' ),
		);
	}
	return bakery_ordering_wholesale_checkout_lines( $raw, get_current_user_id(), $date );
}

function bakery_ordering_wholesale_checkout_session_marked() {
	return function_exists( 'WC' )
		&& WC()->session
		&& WC()->cart
		&& is_array( WC()->session->get( 'bakery_ordering_wholesale_checkout' ) )
		&& bakery_ordering_cart_type_flags()['wholesale'];
}

function bakery_ordering_wholesale_checkout_check_cart() {
	if ( ! bakery_ordering_wholesale_checkout_session_marked() ) {
		return;
	}
	if ( ! bakery_ordering_can_access_wholesale( get_current_user_id() ) ) {
		wc_add_notice( 'Your account does not have active wholesale ordering access.', 'error' );
		return;
	}
	$result = bakery_ordering_wholesale_checkout_current_lines();
	foreach ( $result['errors'] as $error ) {
		wc_add_notice( $error, 'error' );
	}
}
add_action( 'woocommerce_check_cart_items', 'bakery_ordering_wholesale_checkout_check_cart', 20 );

function bakery_ordering_wholesale_checkout_store_api_errors( $errors, $cart ) {
	if ( ! bakery_ordering_wholesale_checkout_session_marked() ) {
		return;
	}
	if ( ! bakery_ordering_can_access_wholesale( get_current_user_id() ) ) {
		$errors->add( 'bakery_ordering_wholesale_access', 'Your account does not have active wholesale ordering access.' );
		return;
	}
	$result = bakery_ordering_wholesale_checkout_current_lines();
	foreach ( $result['errors'] as $i => $error ) {
		$errors->add( 'bakery_ordering_wholesale_item_' . $i, $error );
	}
}
add_action( 'woocommerce_store_api_cart_errors', 'bakery_ordering_wholesale_checkout_store_api_errors', 10, 2 );

function bakery_ordering_wholesale_checkout_save_order( $order ) {
	if ( ! $order instanceof WC_Order ) {
		return;
	}
	if ( ! bakery_ordering_wholesale_checkout_active() ) {
		return;
	}
	$state = WC()->session->get( 'bakery_ordering_wholesale_checkout' );
	$profile = get_user_meta( get_current_user_id(), bakery_ordering_customer_meta_key(), true );
	if ( ! is_array( $profile ) ) {
		$profile = array();
	}
	$order->set_created_via( 'bakery-ordering-wholesale' );
	$order->update_meta_data( '_bo_delivery_date', (string) $state['delivery_date'] );
	$order->update_meta_data( '_bo_wholesale_checkout', 'yes' );
	$order->update_meta_data( '_bo_wholesale_price_group', absint( $profile['group'] ?? 0 ) );
	$order->update_meta_data( '_bo_wholesale_tax', 'exempt' === ( $profile['tax'] ?? '' ) ? 'exempt' : 'taxable' );
	foreach ( $order->get_items() as $order_item ) {
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			if ( absint( $cart_item['product_id'] ) === $order_item->get_product_id() && ! empty( $cart_item['bakery_ordering_wholesale'] ) ) {
				$catalog_id = absint( $cart_item['bakery_ordering_catalog_id'] );
				$order_item->update_meta_data( '_bo_catalog_product_id', $catalog_id );
				$order_item->update_meta_data( '_bo_wholesale_unit_price', wc_format_decimal( bakery_ordering_standing_unit_price( $catalog_id, get_current_user_id() ) ) );
				break;
			}
		}
	}
}
add_action( 'woocommerce_checkout_create_order', 'bakery_ordering_wholesale_checkout_save_order', 20, 1 );
add_action( 'woocommerce_store_api_checkout_update_order_from_request', 'bakery_ordering_wholesale_checkout_save_order', 20, 1 );

function bakery_ordering_wholesale_checkout_clear_key() {
	return 'bakery_ordering_clear_cart_' . get_current_blog_id();
}

function bakery_ordering_wholesale_checkout_mark_placed( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( ! $order instanceof WC_Order || 'yes' !== $order->get_meta( '_bo_wholesale_checkout' ) || $order->get_customer_id() !== get_current_user_id() || ! $order->has_status( array( 'processing', 'completed', 'on-hold' ) ) ) {
		return;
	}
	if ( $order->get_meta( '_bo_cart_clear_recorded' ) ) {
		return;
	}
	$order->update_meta_data( '_bo_cart_clear_recorded', 'yes' );
	$order->save();
	update_user_meta( get_current_user_id(), bakery_ordering_wholesale_checkout_clear_key(), $order->get_id() );
	if ( WC()->session ) {
		WC()->session->set( 'bakery_ordering_wholesale_checkout', null );
	}
}
add_action( 'woocommerce_thankyou', 'bakery_ordering_wholesale_checkout_mark_placed', 1 );

function bakery_ordering_wholesale_checkout_item_date( $data, $cart_item ) {
	if ( empty( $cart_item['bakery_ordering_wholesale'] ) || ! function_exists( 'WC' ) || ! WC()->session ) {
		return $data;
	}
	$state = WC()->session->get( 'bakery_ordering_wholesale_checkout' );
	if ( ! is_array( $state ) ) {
		return $data;
	}
	$date = (string) ( $state['delivery_date'] ?? '' );
	if ( '' === $date ) {
		return $data;
	}
	$data[] = array(
		'key'   => __( 'Delivery date', 'bakery-ordering' ),
		'value' => bakery_ordering_format_short_calendar_date( $date ),
	);
	return $data;
}
add_filter( 'woocommerce_get_item_data', 'bakery_ordering_wholesale_checkout_item_date', 10, 2 );

function bakery_ordering_wholesale_checkout_thankyou( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( ! $order || 'yes' !== $order->get_meta( '_bo_wholesale_checkout' ) ) {
		return;
	}
	$date = bakery_ordering_clean_product_date( $order->get_meta( '_bo_delivery_date' ) );
	if ( empty( $date ) ) {
		return;
	}
	echo '<p class="bo-wholesale-delivery-date">' . esc_html( sprintf( __( 'Delivery date: %s', 'bakery-ordering' ), bakery_ordering_format_short_calendar_date( $date ) ) ) . '</p>';
}
add_action( 'woocommerce_thankyou', 'bakery_ordering_wholesale_checkout_thankyou', 5 );
