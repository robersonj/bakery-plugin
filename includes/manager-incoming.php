<?php
/** Incoming order read models and fulfillment changes. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_fulfillment_statuses() {
	return array(
		'new'           => array( 'New', 'box', 'Confirm order' ),
		'confirmed'     => array( 'Confirmed', 'layers', 'Mark in production' ),
		'in_production' => array( 'In production', 'bolt', 'Mark delivered' ),
		'delivered'     => array( 'Delivered', 'truck', '' ),
		'flagged'       => array( 'Flagged', 'help', '' ),
	);
}

function bakery_ordering_manager_fulfillment_status( $value, $fallback ) {
	return is_string( $value ) && isset( bakery_ordering_fulfillment_statuses()[ $value ] ) ? $value : $fallback;
}

function bakery_ordering_manager_incoming_target( $input ) {
	$source = bakery_ordering_customer_input( $input, 'source' );
	$id     = filter_var( bakery_ordering_customer_input( $input, 'order_id' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
	$date   = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $input, 'delivery_date' ) );
	if ( ! $id || ! in_array( $source, array( 'woocommerce', 'standing' ), true ) || ( 'standing' === $source && ! $date ) ) {
		return array();
	}
	return array( 'source' => $source, 'order_id' => $id ) + ( 'standing' === $source ? array( 'delivery_date' => $date ) : array() );
}

function bakery_ordering_manager_item_catalog_id( $item ) {
	$id = absint( $item->get_meta( '_bo_catalog_product_id' ) );
	if ( ! $id ) {
		$product = $item->get_product();
		$id = $product ? absint( $product->get_meta( '_bo_catalog_product_id' ) ) : 0;
		if ( ! $id && $product && $product->get_parent_id() ) {
			$parent = wc_get_product( $product->get_parent_id() );
			$id = $parent ? absint( $parent->get_meta( '_bo_catalog_product_id' ) ) : 0;
		}
	}
	return $id && 'bo_product' === get_post_type( $id ) ? $id : 0;
}

function bakery_ordering_manager_order_contains_wholesale( $order ) {
	if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() || ! isset( wc_get_order_statuses()[ 'wc-' . $order->get_status() ] ) || $order->get_meta( '_bo_standing_order_id' ) ) {
		return false;
	}
	foreach ( $order->get_items() as $item ) {
		$id = bakery_ordering_manager_item_catalog_id( $item );
		if ( $id && bakery_ordering_is_wholesale_product( $id ) ) {
			return true;
		}
	}
	return false;
}

function bakery_ordering_manager_woocommerce_row( $order ) {
	$target   = array( 'source' => 'woocommerce', 'order_id' => $order->get_id() );
	$owner    = $order->get_customer_id();
	$customer = $owner ? bakery_ordering_standing_customer_label( $owner ) : ( $order->get_billing_company() ?: $order->get_formatted_billing_full_name() );
	$created  = $order->get_date_created();
	return array(
		'target'      => $target,
		'number'      => (string) $order->get_order_number(),
		'name'        => 'Order #' . $order->get_order_number(),
		'customer'    => $customer ?: 'Guest',
		'customer_id' => (int) $owner,
		'date'        => bakery_ordering_clean_product_date( $order->get_meta( '_bo_delivery_date' ) ),
		'created'     => $created ? $created->getTimestamp() : 0,
		'fulfillment' => bakery_ordering_manager_fulfillment_status( $order->get_meta( '_bo_fulfillment_status' ), 'new' ),
		'url'         => bakery_ordering_manager_url( 'manager-incoming', $target ),
	);
}

/** Read through WooCommerce in batches for both order storage engines. */
function bakery_ordering_manager_woocommerce() {
	static $rows;
	if ( ! bakery_ordering_can_manage_orders() || ! function_exists( 'wc_get_orders' ) ) {
		return array();
	}
	if ( isset( $rows ) ) {
		return $rows;
	}

	$rows = array();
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
			if ( bakery_ordering_manager_order_contains_wholesale( $order ) ) {
				$rows[] = bakery_ordering_manager_woocommerce_row( $order );
			}
		}
	}
	return $rows;
}

function bakery_ordering_manager_standing_row( $delivery, $owner ) {
	$id     = $delivery['standing_order']->ID;
	$date   = $delivery['date'];
	$status = (array) get_post_meta( $id, '_bo_delivery_status', true );
	$target = array( 'source' => 'standing', 'order_id' => $id, 'delivery_date' => $date );
	return array(
		'target'      => $target,
		'number'      => (string) $id,
		'name'        => $delivery['standing_order']->post_title,
		'customer'    => bakery_ordering_standing_customer_label( $owner ),
		'customer_id' => $owner,
		'date'        => $date,
		'created'     => 0,
		'fulfillment' => bakery_ordering_manager_fulfillment_status( $status[ $date ] ?? '', 'confirmed' ),
		'status'      => $delivery['closure'] ? 'Bakery closed · ' . $delivery['closure']['label'] : '',
		'url'         => bakery_ordering_manager_url( 'manager-incoming', $target ),
	);
}

function bakery_ordering_manager_incoming_rows( $filters, $snapshot ) {
	$rows = bakery_ordering_manager_woocommerce();
	$from = $filters['from'];
	$to   = $filters['to'];
	if ( $from && $to && $to < $from ) {
		return array();
	}

	if ( 'new' !== $filters['fulfillment'] ) {
		$weeks = absint( bakery_ordering_get_standing_order_settings()['visible_weeks'] );
		$start = $from ?: $snapshot['today'];
		$end   = $to ?: max( $snapshot['last'], $start );
		if ( ! $from && $to && $to < $start ) {
			$start = ( new DateTimeImmutable( $to, wp_timezone() ) )->modify( '-' . $weeks . ' weeks' )->format( 'Y-m-d' );
		}
		if ( ! $to && $start > $snapshot['last'] ) {
			$end = ( new DateTimeImmutable( $start, wp_timezone() ) )->modify( '+' . $weeks . ' weeks' )->format( 'Y-m-d' );
		}
		$owners = array();
		foreach ( bakery_ordering_standing_management_orders() as $order ) {
			$owner = (int) get_post_meta( $order->ID, '_bo_customer_id', true );
			if ( $owner && ( ! $filters['customer'] || $owner === $filters['customer'] ) ) {
				$owners[ $owner ] = true;
			}
		}
		foreach ( array_keys( $owners ) as $owner ) {
			foreach ( bakery_ordering_get_deliveries( $owner, $start, $end ) as $delivery ) {
				if ( ! $delivery['pending'] && ! $delivery['skipped'] ) {
					$rows[] = bakery_ordering_manager_standing_row( $delivery, $owner );
				}
			}
		}
	}

	$rows = array_filter( $rows, static function ( $row ) use ( $filters, $from, $to ) {
		if ( ( $filters['customer'] && $row['customer_id'] !== $filters['customer'] )
			|| ( $filters['fulfillment'] && $row['fulfillment'] !== $filters['fulfillment'] )
			|| ( ( $from || $to ) && ( ! $row['date'] || ( $from && $row['date'] < $from ) || ( $to && $row['date'] > $to ) ) ) ) {
			return false;
		}
		$search = $filters['q'];
		$number = ltrim( $search, '# ' );
		return '' === $search || false !== stripos( $row['customer'], $search ) || ( '' !== $number && false !== stripos( $row['number'], $number ) );
	} );
	$today = $snapshot['today'];
	usort( $rows, static function ( $a, $b ) use ( $today ) {
		$a_upcoming = $a['date'] >= $today;
		$b_upcoming = $b['date'] >= $today;
		return ( $b_upcoming <=> $a_upcoming )
			?: ( $a_upcoming ? strcmp( $a['date'], $b['date'] ) : strcmp( $b['date'], $a['date'] ) )
			?: ( $b['created'] <=> $a['created'] )
			?: ( $b['target']['order_id'] <=> $a['target']['order_id'] );
	} );
	return $rows;
}

/** Verify immutable WooCommerce links before using them for older deliveries. */
function bakery_ordering_manager_linked_delivery_order( $id, $date, $owner, $linked_id ) {
	$order = $linked_id && function_exists( 'wc_get_order' ) ? wc_get_order( $linked_id ) : null;
	return $order instanceof WC_Order && 'shop_order' === $order->get_type()
		&& $id === (int) $order->get_meta( '_bo_standing_order_id' ) && $date === $order->get_meta( '_bo_delivery_date' )
		&& $owner === (int) $order->get_customer_id() ? $order : null;
}

/** Re-resolve every submitted target against the current WooCommerce or standing record. */
function bakery_ordering_manager_incoming_record( $target ) {
	if ( ! bakery_ordering_can_manage_orders() || ! $target ) {
		return array();
	}
	$id = $target['order_id'];
	if ( 'woocommerce' === $target['source'] ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : false;
		return $order && bakery_ordering_manager_order_contains_wholesale( $order )
			? array( 'row' => bakery_ordering_manager_woocommerce_row( $order ), 'order' => $order )
			: array();
	}
	$post = get_post( $id );
	if ( ! $post || 'bo_standing_order' !== $post->post_type || ! in_array( $post->post_status, array( 'private', 'publish' ), true ) ) {
		return array();
	}
	$owner = (int) get_post_meta( $id, '_bo_customer_id', true );
	$date  = $target['delivery_date'];
	foreach ( bakery_ordering_get_deliveries( $owner, $date, $date ) as $delivery ) {
		if ( (int) $delivery['standing_order']->ID === $id && ! $delivery['pending'] && ! $delivery['skipped'] ) {
			$linked = bakery_ordering_manager_linked_delivery_order( $id, $date, $owner, $delivery['woocommerce_id'] );
			return array( 'row' => bakery_ordering_manager_standing_row( $delivery, $owner ), 'delivery' => $delivery, 'order' => $linked );
		}
	}
	$links = (array) get_post_meta( $id, '_bo_fulfilled_orders', true );
	$linked = $owner ? bakery_ordering_manager_linked_delivery_order( $id, $date, $owner, absint( $links[ $date ] ?? 0 ) ) : null;
	if ( ! $linked ) {
		return array();
	}
	$delivery = array( 'standing_order' => $post, 'date' => $date, 'closure' => bakery_ordering_get_closure( $date ), 'invalid_products' => array() );
	return array( 'row' => bakery_ordering_manager_standing_row( $delivery, $owner ), 'delivery' => $delivery, 'order' => $linked );
}

function bakery_ordering_manager_fulfillment_next( $status ) {
	return array(
		'new'           => 'confirmed',
		'confirmed'     => 'in_production',
		'in_production' => 'delivered',
		'flagged'       => 'confirmed',
	)[ $status ] ?? '';
}

function bakery_ordering_manager_fulfillment_nonce( $target, $before, $after ) {
	return implode( ':', array( 'bakery_ordering_fulfillment', $target['source'], $target['order_id'], $target['delivery_date'] ?? '', $before, $after ) );
}

/** Keep the WooCommerce fulfillment metadata and the private audit note together. */
function bakery_ordering_manager_save_wc_fulfillment( $order, $after, $message ) {
	global $wpdb;
	if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
		return false;
	}
	try {
		$order->update_meta_data( '_bo_fulfillment_status', $after );
		$order->save_meta_data();
		$order->read_meta_data( true );
		if ( $after !== $order->get_meta( '_bo_fulfillment_status' )
			|| ! $order->add_order_note( $message, false, true )
			|| false === $wpdb->query( 'COMMIT' ) ) {
			throw new RuntimeException( 'Could not save the fulfillment status and note.' );
		}
		return true;
	} catch ( Throwable $error ) {
		$wpdb->query( 'ROLLBACK' );
		clean_post_cache( $order->get_id() );
		WC_Cache_Helper::invalidate_cache_group( 'orders' );
		return false;
	}
}

function bakery_ordering_manager_apply_fulfillment( $target, $before, $after, $reason ) {
	if ( ! bakery_ordering_can_manage_orders() || ! $target ) {
		return 'unavailable';
	}
	$id       = $target['order_id'];
	$standing = 'standing' === $target['source'];
	$owner    = $standing ? (int) get_post_meta( $id, '_bo_customer_id', true ) : 0;
	$lock     = $standing ? $owner : 'manager-order-' . $id;
	return bakery_ordering_with_standing_customer_lock( $lock, static function () use ( $id, $standing, $target, $before, $after, $reason, $owner ) {
		if ( $standing ) {
			wp_cache_delete( $id, 'post_meta' );
			if ( ! $owner || $owner !== (int) get_post_meta( $id, '_bo_customer_id', true ) ) {
				return 'unavailable';
			}
		}
		$record = bakery_ordering_manager_incoming_record( $target );
		if ( ! $record ) {
			return 'unavailable';
		}
		$current = $record['row']['fulfillment'];
		if ( ! $standing ) {
			$record['order']->read_meta_data( true );
			$current = bakery_ordering_manager_fulfillment_status( $record['order']->get_meta( '_bo_fulfillment_status' ), 'new' );
		}
		if ( $before !== $current ) {
			return 'stale';
		}
		$valid = 'flagged' === $after
			? 'flagged' !== $before && '' !== $reason
			: '' !== $after && $after === bakery_ordering_manager_fulfillment_next( $before );
		if ( ! $valid ) {
			return 'invalid';
		}

		$statuses = bakery_ordering_fulfillment_statuses();
		if ( ! $standing ) {
			$message = sprintf( 'Bakery fulfillment changed from %1$s to %2$s.', $statuses[ $before ][0], $statuses[ $after ][0] );
			$saved   = bakery_ordering_manager_save_wc_fulfillment( $record['order'], $after, $message . ( $reason ? "\nReason: " . $reason : '' ) );
		} else {
			$date = $target['delivery_date'];
			$by_date = get_post_meta( $id, '_bo_delivery_status', true );
			$by_date = is_array( $by_date ) ? $by_date : array();
			$by_date[ $date ] = $after;
			$saved = bakery_ordering_write_standing_order_change(
				$id,
				'_bo_delivery_status',
				$by_date,
				'fulfillment_' . $after,
				get_current_user_id(),
				bakery_ordering_now()->setTimezone( wp_timezone() ),
				array( 'date' => $date, 'before' => $before, 'reason' => $reason )
			);
		}
		return $saved ? $after : 'save_failed';
	} );
}

function bakery_ordering_handle_manager_fulfillment() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_manage_orders() ) {
		wp_die( esc_html__( 'You do not have permission to update bakery orders.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	$target = bakery_ordering_manager_incoming_target( $_POST );
	$before = bakery_ordering_manager_fulfillment_status( bakery_ordering_customer_input( $_POST, 'before' ), '' );
	$after  = bakery_ordering_manager_fulfillment_status( bakery_ordering_customer_input( $_POST, 'after' ), '' );
	if ( ! $target || ! $before || ! $after ) {
		wp_die( esc_html__( 'Invalid fulfillment action.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
	}
	check_admin_referer( bakery_ordering_manager_fulfillment_nonce( $target, $before, $after ) );
	$reason = 'flagged' === $after ? sanitize_textarea_field( bakery_ordering_customer_input( $_POST, 'reason' ) ) : '';
	$result = bakery_ordering_manager_apply_fulfillment( $target, $before, $after, $reason );
	wp_safe_redirect( bakery_ordering_manager_url( 'manager-incoming', $target + array( 'bo_result' => $result ) ), 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_manager_fulfillment', 'bakery_ordering_handle_manager_fulfillment' );
add_action( 'admin_post_nopriv_bakery_ordering_manager_fulfillment', 'bakery_ordering_handle_manager_fulfillment' );

function bakery_ordering_manager_fulfillment_fields( $target, $before, $after ) {
	wp_nonce_field( bakery_ordering_manager_fulfillment_nonce( $target, $before, $after ), '_wpnonce', false );
	$fields = $target + array( 'action' => 'bakery_ordering_manager_fulfillment', 'before' => $before, 'after' => $after );
	foreach ( $fields as $key => $value ) {
		?>
		<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
		<?php
	}
}
