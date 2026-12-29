<?php
/** Wholesale problem reports and their source documents. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_register_issue_reports() {
	register_post_type( 'bo_issue_report', array(
		'label'              => 'Bakery problem reports',
		'public'             => false,
		'publicly_queryable' => false,
		'show_ui'            => false,
		'show_in_rest'       => false,
		'query_var'          => false,
		'rewrite'            => false,
		'supports'           => false,
		'map_meta_cap'       => false,
		'capabilities'       => array(
			'edit_posts' => 'do_not_allow',
			'read_post'  => 'do_not_allow',
			'edit_post'  => 'do_not_allow',
			'delete_post' => 'do_not_allow',
		),
	) );
}
add_action( 'init', 'bakery_ordering_register_issue_reports' );

function bakery_ordering_issue_statuses() {
	return array( 'new' => 'New', 'in_review' => 'In review', 'handled' => 'Handled', 'declined' => 'Declined' );
}

function bakery_ordering_issue_problems() {
	return array( 'missing' => 'Missing', 'wrong' => 'Wrong item', 'damaged' => 'Damaged' );
}

function bakery_ordering_issue_outcomes() {
	return array( 'none' => 'No preference', 'refund' => 'Refund', 'credit' => 'Credit', 're-deliver' => 'Re-deliver' );
}

function bakery_ordering_issue_record( $id ) {
	$post = $id ? get_post( $id ) : null;
	if ( ! $post || 'bo_issue_report' !== $post->post_type || 'private' !== $post->post_status ) {
		return null;
	}
	$data = get_post_meta( $id, '_bo_issue', true );
	return is_array( $data ) && isset( $data['status'], $data['target'], $data['customer'] )
		? $data + array( 'id' => (int) $id )
		: null;
}

function bakery_ordering_issue_source_key( $target ) {
	return implode( ':', array( $target['source'], $target['order_id'], $target['delivery_date'] ?? '' ) );
}

/** Keep serialized report updates atomic and use the exact source key to find duplicate submissions. */
function bakery_ordering_issue_open_for( $target ) {
	$ids = get_posts( array(
		'post_type'      => 'bo_issue_report',
		'post_status'    => 'private',
		'fields'         => 'ids',
		'posts_per_page' => -1,
		'meta_key'       => '_bo_issue_source',
		'meta_value'     => bakery_ordering_issue_source_key( $target ),
	) );
	foreach ( $ids as $id ) {
		$record = bakery_ordering_issue_record( $id );
		if ( $record && in_array( $record['status'], array( 'new', 'in_review' ), true ) ) {
			return $record;
		}
	}
	return null;
}

function bakery_ordering_issue_reports() {
	if ( ! bakery_ordering_can_manage_orders() ) {
		return array();
	}
	$posts = get_posts( array( 'post_type' => 'bo_issue_report', 'post_status' => 'private', 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'DESC' ) );
	return array_filter( array_map( static function ( $post ) {
		return bakery_ordering_issue_record( $post->ID );
	}, $posts ) );
}

function bakery_ordering_issue_attention_count() {
	return count( array_filter( bakery_ordering_issue_reports(), static function ( $report ) {
		return in_array( $report['status'], array( 'new', 'in_review' ), true );
	} ) );
}

function bakery_ordering_issue_customer_url( $view, $args = array() ) {
	return bakery_ordering_dashboard_redirect_url( array( 'mode' => 'customer', 'view' => $view ) + $args );
}

function bakery_ordering_issue_manager_url( $args = array() ) {
	return bakery_ordering_manager_url( 'manager-problems', $args );
}

/** Resolve the order first, then use immutable WooCommerce lines where they exist. */
function bakery_ordering_issue_source( $target, $manager = false, $check_window = true ) {
	$viewer = get_current_user_id();
	if ( ! $target || ( $manager ? ! bakery_ordering_can_manage_orders() : ! $viewer || ! bakery_ordering_can_access_wholesale( $viewer ) ) ) {
		return null;
	}

	$id = $target['order_id'];
	$order = null;
	$projection = null;
	$date = $target['delivery_date'] ?? '';
	if ( 'woocommerce' === $target['source'] ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
		if ( ! $order instanceof WC_Order || ( ! $manager && $viewer !== (int) $order->get_customer_id() )
			|| ! bakery_ordering_manager_order_contains_wholesale( $order ) ) {
			return null;
		}
		$owner = (int) $order->get_customer_id();
		$row   = bakery_ordering_manager_woocommerce_row( $order );
		$date  = $row['date'] ?: ( $row['created'] ? wp_date( 'Y-m-d', $row['created'] ) : '' );
	} else {
		$post = get_post( $id );
		if ( ! $post || 'bo_standing_order' !== $post->post_type || ! in_array( $post->post_status, array( 'private', 'publish' ), true ) ) {
			return null;
		}
		$owner = (int) get_post_meta( $id, '_bo_customer_id', true );
		if ( ! $date || ! $owner || ( ! $manager && $viewer !== $owner ) ) {
			return null;
		}
		$links = (array) get_post_meta( $id, '_bo_fulfilled_orders', true );
		$order = bakery_ordering_manager_linked_delivery_order( $id, $date, $owner, absint( $links[ $date ] ?? 0 ) );
		foreach ( bakery_ordering_get_deliveries( $owner, $date, $date ) as $delivery ) {
			if ( $id === (int) $delivery['standing_order']->ID && ! $delivery['pending'] && ! $delivery['skipped'] && ( $manager || ! $delivery['closure'] ) ) {
				$projection = $delivery;
				break;
			}
		}
		if ( ! $order && ! $projection ) {
			return null;
		}
		$row = array( 'name' => $projection ? $projection['standing_order']->post_title : $post->post_title, 'date' => $date );
	}
	if ( ! $owner && ( ! $manager || ! $order || ! is_email( $order->get_billing_email() ) ) ) {
		return null;
	}

	$today  = bakery_ordering_now()->setTimezone( wp_timezone() )->setTime( 0, 0 );
	$window = absint( bakery_ordering_get_standing_order_settings()['issue_report_days'] );
	if ( ! $manager && ( ! $date || $date > $today->format( 'Y-m-d' ) || ( $check_window && $window && $date < $today->modify( '-' . $window . ' days' )->format( 'Y-m-d' ) ) ) ) {
		return null;
	}

	$items = array();
	if ( $order ) {
		foreach ( $order->get_items() as $item_id => $item ) {
			$quantity = $item->get_quantity();
			if ( ! is_numeric( $quantity ) || (float) $quantity <= 0 ) {
				continue;
			}
			$catalog_id = bakery_ordering_manager_item_catalog_id( $item );
			$items[ $item_id ] = array(
				'product_id'  => $catalog_id ?: $item->get_product_id(),
				'catalog_id'  => $catalog_id,
				'unit'        => $catalog_id ? bakery_ordering_issue_catalog_unit( $catalog_id ) : '',
				'name'        => $item->get_name(),
				'ordered_qty' => (float) $quantity,
				'line_id'     => (int) $item_id,
			);
		}
	} else {
		foreach ( $projection['items'] as $product_id => $quantity ) {
			$items[ $product_id ] = array( 'product_id' => (int) $product_id, 'catalog_id' => (int) $product_id, 'unit' => bakery_ordering_issue_catalog_unit( $product_id ), 'name' => get_the_title( $product_id ), 'ordered_qty' => (float) $quantity, 'line_id' => 0 );
		}
	}
	return $items ? array( 'customer' => $owner, 'row' => $row, 'items' => $items, 'order' => $order ) : null;
}

function bakery_ordering_issue_catalog_unit( $id ) {
	return get_post_meta( $id, '_bo_pack_label', true ) ?: get_post_meta( $id, '_bo_unit', true );
}

function bakery_ordering_issue_customer_label( $report ) {
	return $report['customer'] ? bakery_ordering_standing_customer_label( $report['customer'] ) : ( $report['guest_name'] ?? 'Guest' );
}

function bakery_ordering_issue_parse_items( $source, $input ) {
	if ( array_diff_key( $input, $source['items'] ) ) {
		return null;
	}
	$items = array();
	foreach ( $source['items'] as $key => $item ) {
		$line = $input[ $key ] ?? array();
		if ( ! is_array( $line ) ) {
			return null;
		}
		$problem = bakery_ordering_customer_input( $line, 'problem' );
		if ( '' === $problem ) {
			continue;
		}
		$quantity = bakery_ordering_customer_input( $line, 'received' );
		if ( ! isset( bakery_ordering_issue_problems()[ $problem ] ) || ! preg_match( '/\A\d+(?:\.\d+)?\z/', $quantity ) || (float) $quantity > $item['ordered_qty'] ) {
			return null;
		}
		$affected = 'missing' === $problem ? $item['ordered_qty'] - (float) $quantity : (float) $quantity;
		if ( $affected <= 0 ) {
			return null;
		}
		$items[ $key ] = $item + array( 'problem' => $problem, 'received_qty' => $item['ordered_qty'] - $affected, 'affected_qty' => $affected );
	}
	return $items;
}

function bakery_ordering_issue_affected_qty( $item ) {
	$ordered = (float) $item['ordered_qty'];
	return min( $ordered, max( 0, (float) ( $item['affected_qty'] ?? (
		'wrong' === $item['problem'] && $ordered === (float) $item['received_qty'] ? $ordered : $ordered - (float) $item['received_qty']
	) ) ) );
}

function bakery_ordering_issue_problem_summary( $item ) {
	$affected = bakery_ordering_issue_affected_qty( $item );
	$correct = $item['ordered_qty'] - $affected;
	switch ( $item['problem'] ) {
		case 'wrong':
			if ( ! isset( $item['affected_qty'] ) && $affected === (float) $item['received_qty'] && $correct == 0 ) {
				return 'Received wrong item';
			}
			return sprintf( '%s correct (%s wrong item)', $correct, $affected );
		case 'damaged':
			return sprintf( '%s damaged', $affected );
		case 'other':
			return sprintf( '%s affected (Other)', $affected );
		case 'refund':
			return sprintf( '%s refunded', $affected );
		default:
			return sprintf( 'Received %s · %s missing', $correct, $affected );
	}
}

function bakery_ordering_issue_add_history( $report, $action ) {
	$report['history'][] = array(
		'action' => $action,
		'by'     => get_current_user_id(),
		'at'     => bakery_ordering_now()->setTimezone( wp_timezone() )->format( DATE_ATOM ),
	);
	return $report;
}

function bakery_ordering_issue_update( $report ) {
	$id = $report['id'];
	unset( $report['id'] );
	return update_post_meta( $id, '_bo_issue', wp_slash( $report ) );
}

function bakery_ordering_issue_create( $target, $manager, $input, $file ) {
	$source = bakery_ordering_issue_source( $target, $manager );
	if ( ! $source ) {
		return 'source_unavailable';
	}
	return bakery_ordering_with_standing_customer_lock( 'issue-source-' . bakery_ordering_issue_source_key( $target ), static function () use ( $target, $manager, $input, $file ) {
		$open = bakery_ordering_issue_open_for( $target );
		if ( $open ) {
			return array( 'id' => $open['id'], 'result' => 'already_open' );
		}
		$source = bakery_ordering_issue_source( $target, $manager );
		if ( ! $source ) {
			return 'source_unavailable';
		}
		$items   = bakery_ordering_issue_parse_items( $source, is_array( $input['items'] ?? null ) ? $input['items'] : array() );
		$note    = sanitize_textarea_field( bakery_ordering_customer_input( $input, 'note' ) );
		$outcome = bakery_ordering_customer_input( $input, 'outcome' );
		if ( null === $items || ( ! $items && ! $manager ) || ( ! $items && '' === $note ) || ! isset( bakery_ordering_issue_outcomes()[ $outcome ] ) ) {
			return 'invalid_items';
		}
		$photo = bakery_ordering_issue_store_photo( $file );
		if ( is_wp_error( $photo ) ) {
			return $photo->get_error_code();
		}
		if ( ! $photo && ! $manager && bakery_ordering_get_standing_order_settings()['issue_photo_required'] ) {
			return 'photo_required';
		}
		$owner = $source['customer'];
		$data  = bakery_ordering_issue_add_history( array(
			'customer'       => $owner,
			'guest_name'     => $owner ? '' : $source['row']['customer'],
			'target'         => $target,
			'order_name'     => $source['row']['name'],
			'delivery_date'  => $source['row']['date'],
			'items'          => $items,
			'note'           => $note,
			'photo'          => $photo,
			'outcome'        => $outcome,
			'status'         => 'new',
			'manager_filed'  => $manager,
			'created_at'     => bakery_ordering_now()->getTimestamp(),
			'history'        => array(),
		), 'submitted' );
		$id = wp_insert_post( array(
			'post_type'   => 'bo_issue_report',
			'post_status' => 'private',
			'post_title'  => 'Bakery problem report',
			'post_author' => $owner ?: get_current_user_id(),
		), true );
		if ( is_wp_error( $id ) || ! $id
			|| ! add_post_meta( $id, '_bo_issue_source', bakery_ordering_issue_source_key( $target ), true )
			|| ! add_post_meta( $id, '_bo_issue', wp_slash( $data ), true ) ) {
			if ( $id && ! is_wp_error( $id ) ) {
				wp_delete_post( $id, true );
			}
			bakery_ordering_issue_delete_photo( $photo );
			return 'save_failed';
		}
		return array( 'id' => (int) $id, 'result' => 'submitted' );
	} );
}

function bakery_ordering_handle_issue_create() {
	$manager = '1' === bakery_ordering_customer_input( $_POST, 'manager' );
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ( $manager ? ! bakery_ordering_can_manage_orders() : ! bakery_ordering_can_access_wholesale( get_current_user_id() ) ) ) {
		wp_die( esc_html__( 'You do not have permission to send a problem report.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	$target = bakery_ordering_manager_incoming_target( $_POST );
	if ( ! $target ) {
		wp_die( esc_html__( 'Invalid order or delivery.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
	}
	check_admin_referer( 'bakery_ordering_create_issue:' . (int) $manager . ':' . bakery_ordering_issue_source_key( $target ) );
	$result = bakery_ordering_issue_create( $target, $manager, $_POST, $_FILES['photo'] ?? array() );
	if ( is_array( $result ) ) {
		$id = $result['id'];
		$notice = $result['result'];
		if ( 'submitted' === $notice ) {
			$sent = wp_mail( get_option( 'admin_email' ), sprintf( 'Bakery problem report #%d', $id ), "A wholesale problem report is ready for review.\n\n" . bakery_ordering_issue_manager_url( array( 'report' => $id ) ) );
			$notice = $sent ? $notice : 'submitted_mail_failed';
		}
		$args = array( 'report' => $id, 'issue_result' => $notice );
	} else {
		$args = $target + array( 'issue_result' => $result ) + ( $manager ? array( 'create' => '1' ) : array() );
	}
	$url = $manager ? bakery_ordering_issue_manager_url( $args ) : bakery_ordering_issue_customer_url( 'report-problem', $args );
	wp_safe_redirect( $manager && isset( $args['report'] ) ? $url . '#bo-issue-title' : $url, 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_create_issue', 'bakery_ordering_handle_issue_create' );
add_action( 'admin_post_nopriv_bakery_ordering_create_issue', 'bakery_ordering_handle_issue_create' );

function bakery_ordering_issue_notices() {
	return array(
		'submitted'             => 'Your problem report was saved. The bakery has been notified.',
		'submitted_mail_failed' => 'Your problem report was saved. WordPress could not send the notification email.',
		'already_open'          => 'There is already an open report for this order or delivery.',
		'source_unavailable'    => 'This order or delivery is unavailable for reporting.',
		'invalid_items'         => 'Enter the correct quantity received for missing items, or the affected quantity for wrong or damaged items.',
		'invalid_photo'         => 'Choose one JPG, PNG, or WebP image no larger than 5 MB.',
		'photo_required'        => 'Please attach a photo.',
		'photo_storage'         => 'The bakery’s private upload storage is unavailable. Contact the bakery for help.',
		'save_failed'           => 'The update could not be saved. Open the report to check its latest status before trying again.',
		'busy'                  => 'Another update is in progress. Try again.',
		'stale'                 => 'This report changed or the confirmation expired. Review the latest details.',
		'forbidden'             => 'You do not have permission to perform this action.',
		'in_review'             => 'Report marked in review.',
		'handled'               => 'Report handled and the customer was notified.',
		'declined'              => 'Report declined and the customer was notified.',
		'handled_mail_failed'   => 'Report handled. WordPress could not send the customer email.',
		'declined_mail_failed'  => 'Report declined. WordPress could not send the customer email.',
		'note_required'         => 'Enter a note for the customer before declining.',
		'invalid_lines'         => 'Choose an action for every item and enter a quantity within the affected amount.',
		'invalid_amount'        => 'Enter a positive amount. For a WooCommerce refund, the amount must be within the remaining refundable balance.',
		'gateway_unavailable'   => 'This payment gateway cannot refund this order automatically. Choose a manual refund to record it in WooCommerce.',
		'refund_pending'        => 'The refund outcome requires review. Check WooCommerce and the payment provider before returning any funds.',
		'invalid_redelivery'    => 'Enter today or a future date and quantities within the original order.',
	);
}

function bakery_ordering_issue_render_notice() {
	$key = bakery_ordering_customer_input( $_GET, 'issue_result' );
	$notices = bakery_ordering_issue_notices();
	if ( ! isset( $notices[ $key ] ) ) {
		return;
	}
	$ok = in_array( $key, array( 'submitted', 'already_open', 'in_review', 'handled', 'declined' ), true );
	?>
	<p class="bo-manager-notice<?php echo $ok ? '' : ' bo-manager-error'; ?>" role="<?php echo $ok ? 'status' : 'alert'; ?>"><?php echo esc_html( $notices[ $key ] ); ?></p>
	<?php
}

/** History shared by the customer workspace and the manager’s customer profile. */
function bakery_ordering_issue_history_rows( $owner, $start, $today, $manager ) {
	if ( $manager ? ! bakery_ordering_can_manage_orders() : ( $owner !== get_current_user_id() || ! bakery_ordering_can_access_wholesale( $owner ) ) ) {
		return array();
	}
	$rows = array();
	if ( function_exists( 'wc_get_orders' ) ) {
		for ( $page = 1, $last = 1; $page <= $last; ++$page ) {
			$result = wc_get_orders( array( 'type' => 'shop_order', 'customer_id' => $owner, 'limit' => 100, 'page' => $page, 'paginate' => true ) );
			$last = $result->max_num_pages;
			foreach ( $result->orders as $order ) {
				if ( ! bakery_ordering_manager_order_contains_wholesale( $order ) ) {
					continue;
				}
				$row  = bakery_ordering_manager_woocommerce_row( $order );
				$date = $row['date'] ?: ( $row['created'] ? wp_date( 'Y-m-d', $row['created'] ) : '' );
				if ( $date >= $start && $date <= $today ) {
					$row['history_date'] = $date;
					$rows[] = $row;
				}
			}
		}
	}
	$seen = array();
	foreach ( bakery_ordering_get_deliveries( $owner, $start, $today ) as $delivery ) {
		if ( ! $delivery['pending'] && ! $delivery['skipped'] && ( ! $delivery['closure'] || $delivery['woocommerce_id'] ) ) {
			$row = bakery_ordering_manager_standing_row( $delivery, $owner );
			$row['history_date'] = $row['date'];
			$rows[] = $row;
			$seen[ bakery_ordering_issue_source_key( $row['target'] ) ] = true;
		}
	}
	// Linked orders preserve delivery history even when current projections no longer show the date.
	$standing = get_posts( array(
		'post_type' => 'bo_standing_order', 'post_status' => array( 'private', 'publish' ), 'posts_per_page' => -1,
		'meta_key' => '_bo_customer_id', 'meta_value' => $owner,
	) );
	foreach ( $standing as $post ) {
		foreach ( (array) get_post_meta( $post->ID, '_bo_fulfilled_orders', true ) as $date => $order_id ) {
			$target = array( 'source' => 'standing', 'order_id' => (int) $post->ID, 'delivery_date' => $date );
			if ( $date < $start || $date > $today || isset( $seen[ bakery_ordering_issue_source_key( $target ) ] ) ) {
				continue;
			}
			$source = bakery_ordering_issue_source( $target, $manager, false );
			if ( $source && $source['order'] && (int) $order_id === $source['order']->get_id() ) {
				$row = bakery_ordering_manager_standing_row( array( 'date' => $date, 'standing_order' => $post, 'closure' => null ), $owner );
				$row['history_date'] = $date;
				$rows[] = $row;
			}
		}
	}
	usort( $rows, static function ( $a, $b ) {
		return strcmp( $b['history_date'], $a['history_date'] ) ?: ( $b['target']['order_id'] <=> $a['target']['order_id'] );
	} );
	return $rows;
}

function bakery_ordering_issue_my_account_link( $id ) {
	if ( ! function_exists( 'wc_get_order' ) ) {
		return;
	}
	$order = wc_get_order( $id );
	if ( ! $order || ! get_current_user_id() || get_current_user_id() !== (int) $order->get_customer_id() ) {
		return;
	}
	$standing = absint( $order->get_meta( '_bo_standing_order_id' ) );
	$target = $standing
		? array( 'source' => 'standing', 'order_id' => $standing, 'delivery_date' => bakery_ordering_clean_product_date( $order->get_meta( '_bo_delivery_date' ) ) )
		: array( 'source' => 'woocommerce', 'order_id' => (int) $id );
	if ( bakery_ordering_issue_source( $target ) ) {
		?>
		<p><a class="button" href="<?php echo esc_url( bakery_ordering_issue_customer_url( 'report-problem', $target ) ); ?>">Report a problem</a></p>
		<?php
	}
}
add_action( 'woocommerce_view_order', 'bakery_ordering_issue_my_account_link', 20 );

/** Sort choices for the manager Problems & Refunds list. */
function bakery_ordering_problems_list_sorts() {
	return array(
		'oldest'   => 'Oldest first',
		'newest'   => 'Newest first',
		'customer' => 'Customer name',
	);
}

function bakery_ordering_problems_list_default_sort( $filter ) {
	return in_array( $filter, array( 'open', 'new', 'in_review' ), true ) ? 'oldest' : 'newest';
}

function bakery_ordering_problems_list_sort( $value, $filter ) {
	return is_string( $value ) && isset( bakery_ordering_problems_list_sorts()[ $value ] ) ? $value : bakery_ordering_problems_list_default_sort( $filter );
}

/** Short description of the reported items, using only data stored on the report. */
function bakery_ordering_problems_list_issue( $report ) {
	$items = (array) ( $report['items'] ?? array() );
	$labels = bakery_ordering_issue_problems() + array( 'other' => 'Other', 'refund' => 'Refund' );
	$reasons = array();
	foreach ( $items as $item ) {
		$problem = $item['problem'] ?? '';
		$label = $labels[ $problem ] ?? 'Other';
		if ( ! in_array( $label, $reasons, true ) ) {
			$reasons[] = $label;
		}
	}
	if ( $items ) {
		return implode( ', ', $reasons ) . ' · ' . sprintf( _n( '%s item', '%s items', count( $items ), 'bakery-ordering' ), number_format_i18n( count( $items ) ) );
	}
	$note = trim( preg_replace( '/\s+/', ' ', (string) ( $report['note'] ?? '' ) ) );
	return '' !== $note ? $note : 'No item details';
}

/** Sort reports. Customer and date ties fall back to the report ID. */
function bakery_ordering_problems_list_sorted( $reports, $sort ) {
	$rows = array();
	foreach ( $reports as $report ) {
		$rows[] = array(
			'report'   => $report,
			'customer' => (string) bakery_ordering_issue_customer_label( $report ),
			'time'     => (int) ( $report['created_at'] ?? 0 ),
			'id'       => (int) $report['id'],
		);
	}
	usort(
		$rows,
		static function ( $a, $b ) use ( $sort ) {
			if ( 'customer' === $sort ) {
				return strnatcasecmp( $a['customer'], $b['customer'] ) ?: ( $b['time'] <=> $a['time'] ) ?: ( $b['id'] <=> $a['id'] );
			}
			if ( 'oldest' === $sort ) {
				return ( $a['time'] <=> $b['time'] ) ?: ( $a['id'] <=> $b['id'] );
			}
			return ( $b['time'] <=> $a['time'] ) ?: ( $b['id'] <=> $a['id'] );
		}
	);
	return array_column( $rows, 'report' );
}
