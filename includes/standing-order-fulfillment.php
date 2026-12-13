<?php
/** Create one unpaid WooCommerce production order for each locked occurrence. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_register_fulfillment_status() {
	register_post_status(
		'wc-bo-fulfillment',
		array(
			'label'                     => 'Standing fulfillment',
			'public'                    => false,
			'exclude_from_search'       => true,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			'label_count'               => _n_noop( 'Standing fulfillment <span class="count">(%s)</span>', 'Standing fulfillment <span class="count">(%s)</span>', 'bakery-ordering' ),
		)
	);
}
add_action( 'init', 'bakery_ordering_register_fulfillment_status' );
add_filter(
	'wc_order_statuses',
	static function ( $statuses ) {
		$statuses['wc-bo-fulfillment'] = 'Standing fulfillment';
		return $statuses;
	}
);

function bakery_ordering_schedule_fulfillment() {
	if ( function_exists( 'wc_get_order' ) && ! wp_next_scheduled( 'bakery_ordering_fulfill_standing_orders' ) ) {
		wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', 'bakery_ordering_fulfill_standing_orders' );
	}
}
add_action( 'init', 'bakery_ordering_schedule_fulfillment', 30 );
add_action( 'bakery_ordering_fulfill_standing_orders', 'bakery_ordering_run_fulfillment' );

function bakery_ordering_handle_run_fulfillment() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_manage_standing_orders() ) {
		wp_die( esc_html__( 'You do not have permission to run fulfillment.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'bakery_ordering_run_fulfillment' );
	$result = bakery_ordering_run_fulfillment();
	wp_safe_redirect( bakery_ordering_standing_management_url( 'fulfillment', array( 'bo_result' => $result ) ), 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_run_fulfillment', 'bakery_ordering_handle_run_fulfillment' );

/** Find the last delivery that could lock today, including a shifted holiday cutoff. */
function bakery_ordering_fulfillment_through( $today, $settings ) {
	$last_cutoff_day = $today;
	if ( $settings['shift_cutoff'] ) {
		$next = $today->modify( '+1 day' );
		while ( $closure = bakery_ordering_get_closure( $next->format( 'Y-m-d' ) ) ) {
			$last_cutoff_day = new DateTimeImmutable( $closure['end'], wp_timezone() );
			$next            = $last_cutoff_day->modify( '+1 day' );
		}
	}
	return $last_cutoff_day->modify( '+' . (int) $settings['cutoff_days'] . ' days' )->format( 'Y-m-d' );
}

function bakery_ordering_can_fulfill_delivery( $row ) {
	return $row['locked'] && ! $row['pending'] && ! $row['closure'] && ! $row['skipped']
		&& ( ! empty( $row['items'] ) || ! empty( $row['invalid_products'] ) );
}

function bakery_ordering_run_fulfillment() {
	if ( ! function_exists( 'wc_get_order_id_by_order_key' ) ) {
		return 'woocommerce_unavailable';
	}

	return bakery_ordering_with_standing_customer_lock(
		'fulfillment',
		static function () {
			$now      = bakery_ordering_now()->setTimezone( wp_timezone() );
			$today    = $now->setTime( 0, 0 );
			$date     = $today->format( 'Y-m-d' );
			$through  = bakery_ordering_fulfillment_through( $today, bakery_ordering_get_standing_order_settings() );
			$state    = get_option( 'bakery_ordering_fulfillment_state', array() );
			$cursor   = bakery_ordering_clean_product_date( $state['cursor'] ?? '' ) ?: $date;
			$failures = $state['failures'] ?? array();
			if ( empty( $state['cursor'] ) ) {
				$state['cursor'] = $cursor;
				if ( ! update_option( 'bakery_ordering_fulfillment_state', $state, false ) ) {
					return 'save_failed';
				}
			}
			$ranges   = array( array( $date, $through ) );
			$next     = $date;
			if ( $cursor < $date ) {
				$until = ( new DateTimeImmutable( $cursor, wp_timezone() ) )->modify( '+30 days' );
				$last  = min( $until, $today->modify( '-1 day' ) );
				$ranges[] = array( $cursor, $last->format( 'Y-m-d' ) );
				$next     = $last->modify( '+1 day' )->format( 'Y-m-d' );
			}

			$customers = array();
			foreach ( bakery_ordering_standing_management_orders() as $order ) {
				$customer_id = absint( get_post_meta( $order->ID, '_bo_customer_id', true ) );
				if ( $customer_id && ! isset( $customers[ $customer_id ] ) ) {
					$customers[ $customer_id ] = bakery_ordering_can_access_wholesale( $customer_id );
				}
			}

			$work = $failures;
			foreach ( array_keys( array_filter( $customers ) ) as $customer_id ) {
				foreach ( $ranges as list( $from, $to ) ) {
					foreach ( bakery_ordering_project_standing_deliveries( $customer_id, $from, $to ) as $row ) {
						if ( bakery_ordering_can_fulfill_delivery( $row ) && ! $row['woocommerce_id'] ) {
							$key = $row['standing_order']->ID . ':' . $row['date'];
							$work[ $key ] = array( 'order_id' => $row['standing_order']->ID, 'customer_id' => $customer_id, 'date' => $row['date'] );
						}
					}
				}
			}

			$created = 0;
			foreach ( $work as $key => $job ) {
				$result = bakery_ordering_with_standing_customer_lock(
					$job['customer_id'],
					static function () use ( $job ) {
						wp_cache_delete( $job['order_id'], 'post_meta' );
						if ( ! bakery_ordering_can_access_wholesale( $job['customer_id'] ) ) {
							return false;
						}
						foreach ( bakery_ordering_project_standing_deliveries( $job['customer_id'], $job['date'], $job['date'] ) as $row ) {
							if ( $job['order_id'] === $row['standing_order']->ID && bakery_ordering_can_fulfill_delivery( $row ) ) {
								return $row['woocommerce_id'] ? false : bakery_ordering_create_fulfillment_order( $row, $job['customer_id'] );
							}
						}
						return false;
					}
				);

				if ( 'busy' === $result || is_wp_error( $result ) ) {
					$job['message']   = is_wp_error( $result ) ? $result->get_error_message() : 'Another standing-order change is in progress.';
					$failures[ $key ] = $job;
				} else {
					unset( $failures[ $key ] );
					$created += (int) ( 'created' === $result );
				}
				// Checkpoint failures before moving past historical dates.
				if ( isset( $failures[ $key ] ) || isset( $state['failures'][ $key ] ) ) {
					$state['failures'] = $failures;
					$state['cursor']   = $cursor;
					update_option( 'bakery_ordering_fulfillment_state', $state, false );
				}
			}
			update_option(
				'bakery_ordering_fulfillment_state',
				array( 'cursor' => $next, 'failures' => $failures, 'last_run' => $now->format( DATE_ATOM ), 'created' => $created ),
				false
			);
			return $failures ? 'fulfillment_needs_review' : 'fulfillment_finished';
		}
	);
}

/** Build items in catalog selling units and apply the customer's stored group price if set. */
function bakery_ordering_fulfillment_lines( $row, $customer_id ) {
	if ( $row['invalid_products'] ) {
		return new WP_Error( 'bakery_ordering_invalid_fulfillment_items', 'One or more scheduled products no longer meet the catalog rules.' );
	}
	$lines = array();
	foreach ( $row['items'] as $id => $quantity ) {
		$linked = absint( get_post_meta( $id, '_bo_woocommerce_product_id', true ) );
		$wc_product = $linked ? wc_get_product( $linked ) : false;
		if ( ! $wc_product || 'private' !== $wc_product->get_status() || $id !== absint( $wc_product->get_meta( '_bo_catalog_product_id' ) ) ) {
			return new WP_Error( 'bakery_ordering_missing_fulfillment_product', sprintf( 'Product #%d needs an active wholesale WooCommerce link.', $id ) );
		}
		$price = bakery_ordering_standing_unit_price( $id, $customer_id );
		if ( null === $price || ! is_finite( $price * $quantity ) ) {
			return new WP_Error( 'bakery_ordering_missing_fulfillment_price', sprintf( 'Product #%d needs a valid catalog price.', $id ) );
		}
		$lines[] = array( 'product' => $wc_product, 'catalog_id' => $id, 'quantity' => $quantity, 'total' => wc_format_decimal( (float) $price * $quantity, wc_get_price_decimals() ) );
	}
	return $lines;
}

/** WooCommerce order keys are limited to 22 characters. */
function bakery_ordering_fulfillment_order_key( $standing_id, $date ) {
	$digest = hash_hmac( 'sha256', get_current_blog_id() . ':' . $standing_id . ':' . $date, wp_salt( 'auth' ), true );
	return 'bo_' . substr( strtr( base64_encode( $digest ), '+/', '-_' ), 0, 19 );
}

/** Must run under the customer's mutation lock. The order and permanent link commit together. */
function bakery_ordering_create_fulfillment_order( $row, $customer_id ) {
	global $wpdb;
	$standing_id = $row['standing_order']->ID;
	$date        = $row['date'];
	$fulfilled   = get_post_meta( $standing_id, '_bo_fulfilled_orders', true );
	$fulfilled   = is_array( $fulfilled ) ? $fulfilled : array();
	if ( isset( $fulfilled[ $date ] ) ) {
		return false;
	}

	$lines = bakery_ordering_fulfillment_lines( $row, $customer_id );
	if ( is_wp_error( $lines ) ) {
		return $lines;
	}

	// The deterministic WooCommerce key also detects an existing order if its local link needs repair.
	$key      = bakery_ordering_fulfillment_order_key( $standing_id, $date );
	$existing = (int) wc_get_order_id_by_order_key( $key );
	if ( $existing ) {
		$order = wc_get_order( $existing );
		if ( ! $order || $standing_id !== absint( $order->get_meta( '_bo_standing_order_id' ) ) || $date !== $order->get_meta( '_bo_delivery_date' ) || 'ready' !== $order->get_meta( '_bo_fulfillment_state' ) ) {
			return new WP_Error( 'bakery_ordering_fulfillment_recovery', 'The existing WooCommerce record needs review before fulfillment can continue.' );
		}
		$fulfilled[ $date ] = $existing;
		return update_post_meta( $standing_id, '_bo_fulfilled_orders', $fulfilled ) ? false : new WP_Error( 'bakery_ordering_fulfillment_link', 'The existing WooCommerce order could not be linked.' );
	}

	if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
		return new WP_Error( 'bakery_ordering_fulfillment_transaction', 'The database could not start a fulfillment transaction.' );
	}
	$order = null;
	try {
		$order = new WC_Order();
		$order->set_created_via( 'bakery-ordering-standing' );
		$order->set_customer_id( $customer_id );
		$order->set_status( 'bo-fulfillment' );
		$order->set_order_key( $key );
		$order->set_currency( get_woocommerce_currency() );
		$order->update_meta_data( '_bo_standing_order_id', $standing_id );
		$order->update_meta_data( '_bo_delivery_date', $date );
		$order->update_meta_data( '_bo_fulfillment_state', 'ready' );

		$total = 0.0;
		foreach ( $lines as $line ) {
			$item = new WC_Order_Item_Product();
			$item->set_product( $line['product'] );
			$item->set_quantity( $line['quantity'] );
			$item->set_subtotal( $line['total'] );
			$item->set_total( $line['total'] );
			$item->add_meta_data( '_bo_catalog_product_id', $line['catalog_id'], true );
			$order->add_item( $item );
			$total += (float) $line['total'];
		}
		$order->set_total( wc_format_decimal( $total, wc_get_price_decimals() ) );
		$id = (int) $order->save();
		if ( ! $id || ( method_exists( $order, 'get_last_save_error' ) && $order->get_last_save_error() ) || (int) wc_get_order_id_by_order_key( $key ) !== $id ) {
			throw new RuntimeException( 'WooCommerce did not save the production order.' );
		}
		$saved = wc_get_order( $id );
		if ( ! $saved || $saved->get_status() !== 'bo-fulfillment' || count( $saved->get_items() ) !== count( $lines ) || 'ready' !== $saved->get_meta( '_bo_fulfillment_state' ) ) {
			throw new RuntimeException( 'WooCommerce did not persist all order items.' );
		}

		$fulfilled[ $date ] = $id;
		if ( ! update_post_meta( $standing_id, '_bo_fulfilled_orders', $fulfilled ) || false === $wpdb->query( 'COMMIT' ) ) {
			throw new RuntimeException( 'The WooCommerce order link did not commit.' );
		}
		return 'created';
	} catch ( Throwable $error ) {
		$wpdb->query( 'ROLLBACK' );
		wp_cache_delete( $standing_id, 'post_meta' );
		if ( $order && $order->get_id() ) {
			clean_post_cache( $order->get_id() );
			WC_Cache_Helper::invalidate_cache_group( 'orders' );
		}
		wc_get_logger()->warning( $error->getMessage(), array( 'source' => 'bakery-ordering-fulfillment' ) );
		return new WP_Error( 'bakery_ordering_fulfillment_failed', 'WooCommerce could not save this delivery. The next run will retry it.' );
	}
}
