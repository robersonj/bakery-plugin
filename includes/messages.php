<?php
/** Private customer–bakery conversations. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_register_messages() {
	foreach ( array( 'bo_message_thread' => 'Message threads', 'bo_message' => 'Messages' ) as $type => $label ) {
		register_post_type( $type, array(
			'label' => $label, 'public' => false, 'publicly_queryable' => false,
			'show_ui' => false, 'show_in_rest' => false, 'rewrite' => false, 'query_var' => false,
			'supports' => false, 'capabilities' => array( 'create_posts' => 'do_not_allow' ),
		) );
	}
	$alloptions = wp_load_alloptions();
	if ( isset( $alloptions['bakery_ordering_messages_last_id'] ) || isset( $alloptions['bakery_ordering_messages_revision'] ) ) {
		global $wpdb;
		$changed = $wpdb->query(
			"UPDATE {$wpdb->options} SET autoload='no' WHERE option_name IN ('bakery_ordering_messages_last_id','bakery_ordering_messages_revision') AND autoload<>'no'"
		);
		if ( $changed ) {
			wp_cache_delete( 'alloptions', 'options' );
		}
	}
}
add_action( 'init', 'bakery_ordering_register_messages' );

function bakery_ordering_messages_name( $id ) {
	$profile = get_user_meta( $id, bakery_ordering_customer_meta_key(), true );
	$user = get_userdata( $id );
	return sanitize_text_field( ( $profile['business'] ?? '' ) ?: ( $user ? $user->display_name : 'Customer' ) );
}

function bakery_ordering_messages_thread_id( $customer ) {
	$ids = get_posts( array(
		'post_type' => 'bo_message_thread', 'post_status' => 'private', 'posts_per_page' => 1,
		'fields' => 'ids', 'meta_key' => '_bo_customer_id', 'meta_value' => $customer,
	) );
	return $ids ? (int) $ids[0] : 0;
}

function bakery_ordering_messages_unread_for_customer( $user_id ) {
	$id = bakery_ordering_messages_thread_id( $user_id );
	return $id ? (int) get_post_meta( $id, '_bo_unread_customer', true ) : 0;
}

function bakery_ordering_messages_unread_total_for_manager() {
	static $total;
	if ( ! bakery_ordering_can_manage_orders() ) {
		return 0;
	}
	if ( null === $total ) {
		global $wpdb;
		$total = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE(SUM(CAST(m.meta_value AS UNSIGNED)),0) FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE p.post_type=%s AND p.post_status=%s AND m.meta_key=%s",
			'bo_message_thread', 'private', '_bo_unread_manager'
		) );
	}
	return $total;
}

function bakery_ordering_messages_threads( $page = 1 ) {
	$query = new WP_Query( array(
		'post_type' => 'bo_message_thread', 'post_status' => 'private', 'posts_per_page' => 25,
		'paged' => max( 1, $page ), 'meta_key' => '_bo_last_message_at',
		'orderby' => array( 'meta_value' => 'DESC', 'ID' => 'DESC' ), 'no_found_rows' => false,
	) );
	return array( 'ids' => wp_list_pluck( $query->posts, 'ID' ), 'pages' => (int) $query->max_num_pages );
}

function bakery_ordering_messages_customer_for_thread( $thread ) {
	$post = get_post( $thread );
	return $post && 'bo_message_thread' === $post->post_type && 'private' === $post->post_status
		? (int) get_post_meta( $thread, '_bo_customer_id', true ) : 0;
}

/** Customer identity is always derived from the current session. */
function bakery_ordering_messages_access( $thread = 0, $customer = 0, $side = '' ) {
	if ( bakery_ordering_can_manage_orders() && 'customer' !== $side ) {
		$id = $thread ? bakery_ordering_messages_customer_for_thread( $thread ) : $customer;
		return $id && bakery_ordering_can_access_wholesale( $id ) ? array( $id, 'manager' ) : false;
	}
	$id = get_current_user_id();
	if ( ! $id || ! bakery_ordering_can_access_wholesale( $id ) ) {
		return false;
	}
	if ( $thread && bakery_ordering_messages_customer_for_thread( $thread ) !== $id ) {
		return false;
	}
	return array( $id, 'customer' );
}

/** Format an actual event timestamp in the bakery's timezone. */
function bakery_ordering_messages_time_label( $timestamp ) {
	$today = bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' );
	$format = wp_date( 'Y-m-d', $timestamp ) === $today ? get_option( 'time_format' ) : 'M j, ' . get_option( 'time_format' );
	return wp_date( $format, $timestamp, wp_timezone() );
}

function bakery_ordering_messages_receipt_label( $id ) {
	$read = (int) get_post_meta( $id, '_bo_message_read_at_utc', true );
	if ( $read ) {
		return '✓✓ Read ' . bakery_ordering_messages_time_label( $read );
	}
	$parent = wp_get_post_parent_id( $id );
	$reader = 'customer' === get_post_meta( $id, '_bo_sender_role', true ) ? 'manager' : 'customer';
	if ( $id <= (int) get_post_meta( $parent, '_bo_' . $reader . '_last_read_id', true ) ) {
		return '✓✓ Read';
	}
	return '✓ Sent ' . bakery_ordering_messages_time_label( strtotime( get_post_meta( $id, '_bo_message_at', true ) ) );
}

function bakery_ordering_messages_customer_avatar( $customer ) {
	$profile = get_user_meta( $customer, bakery_ordering_customer_meta_key(), true );
	$attachment = absint( $profile['logo_id'] ?? get_user_meta( $customer, 'avatar_id', true ) );
	$url = $attachment ? wp_get_attachment_image_url( $attachment, 'thumbnail' ) : '';
	return array(
		'avatar' => $url ? esc_url_raw( $url ) : '',
		'tag' => sanitize_text_field( $profile['short_tag'] ?? '' ),
	);
}

/** Validate a reference against the customer who owns the conversation. */
function bakery_ordering_messages_order_ref( $source, $id, $date, $customer ) {
	$source = sanitize_key( $source );
	$id = absint( $id );
	$raw_date = $date;
	$date = bakery_ordering_clean_product_date( $date );
	$customer = absint( $customer );
	$valid = false;
	if ( $id && $customer && ( '' === $raw_date || $date ) && in_array( $source, array( 'weekly', 'standing', 'woocommerce' ), true ) ) {
		if ( 'woocommerce' === $source ) {
			$order = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : false;
			$valid = $order && is_callable( array( $order, 'get_customer_id' ) ) &&
				( $customer === (int) $order->get_customer_id() || $customer === (int) $order->get_meta( '_bo_customer_id' ) );
		} else {
			$post = get_post( $id );
			$valid = $post && ( 'weekly' === $source ? 'bo_weekly_order' === $post->post_type && 'private' === $post->post_status : 'bo_standing_order' === $post->post_type && $date ) &&
				$customer === (int) get_post_meta( $id, '_bo_customer_id', true );
		}
	}
	return $valid ? array( 'source' => $source, 'id' => $id, 'date' => $date ) : new WP_Error( 'invalid_order_ref', 'Invalid order reference.' );
}

function bakery_ordering_messages_requested_order_ref( $customer ) {
	$source = bakery_ordering_customer_input( $_POST, 'order_ref_source' );
	$id = bakery_ordering_customer_input( $_POST, 'order_ref_id' );
	$date = bakery_ordering_customer_input( $_POST, 'order_ref_date' );
	return '' === $source && '' === $id && '' === $date ? null : bakery_ordering_messages_order_ref( $source, $id, $date, $customer );
}

/** Resolve current order information for the conversation's viewer. */
function bakery_ordering_messages_order_card( $message_id, $viewer_role ) {
	$ref = get_post_meta( $message_id, '_bo_order_ref', true );
	if ( ! is_array( $ref ) || ! $ref ) {
		return null;
	}
	$unavailable = array( 'unavailable' => true, 'label' => 'Order no longer available' );
	$message = get_post( $message_id );
	$customer = $message ? bakery_ordering_messages_customer_for_thread( $message->post_parent ) : 0;
	$checked = bakery_ordering_messages_order_ref( $ref['source'] ?? '', $ref['id'] ?? 0, $ref['date'] ?? '', $customer );
	if ( is_wp_error( $checked ) ) {
		return $unavailable;
	}
	$source = $checked['source'];
	$id = $checked['id'];
	$date = $checked['date'];
	$manager = 'manager' === $viewer_role;
	$customer_name = $customer ? bakery_ordering_standing_customer_label( $customer ) : 'Customer';
	$order_number = (string) $id;
	$linked_ids = array();
	if ( 'weekly' === $source ) {
		$linked_ids = array( get_post_meta( $id, '_bo_woocommerce_order_id', true ), get_post_meta( $id, '_bo_wc_order_id', true ) );
	} elseif ( 'standing' === $source ) {
		$links = (array) get_post_meta( $id, '_bo_fulfilled_orders', true );
		$linked_ids[] = $links[ $date ] ?? 0;
	}
	if ( function_exists( 'wc_get_order' ) ) {
		foreach ( $linked_ids as $linked_id ) {
			$linked_order = $linked_id ? wc_get_order( absint( $linked_id ) ) : false;
			if ( $linked_order && is_a( $linked_order, 'WC_Order' ) ) {
				$order_number = (string) $linked_order->get_order_number();
				break;
			}
		}
	}
	$plan_row = null;
	if ( $date && function_exists( 'bakery_ordering_manager_plan_rows' ) ) {
		static $days = array();
		if ( ! isset( $days[ $date ] ) ) {
			$days[ $date ] = bakery_ordering_manager_plan_rows( $date, $date );
		}
		foreach ( $days[ $date ] as $row ) {
			$key = explode( ':', (string) ( $row['key'] ?? '' ) );
			$target = $row['calendar_move_target'] ?? array();
			$row_source = $target['source'] ?? $row['calendar_source'] ?? '';
			$row_id = (int) ( $target['order_id'] ?? $key[1] ?? 0 );
			if ( $row_id === $id && ( $row_source === $source || ( 'woocommerce' === $source && 'order' === $row_source ) ) ) {
				$plan_row = $row;
				break;
			}
		}
	}
	$items = array();
	$status = '';
	$url = '';
	if ( 'woocommerce' === $source ) {
		$order = wc_get_order( $id );
		$order_number = (string) $order->get_order_number();
		$label = 'Order #' . $order->get_order_number();
		$type = 'Order';
		$status = $order->get_status();
		$date = $date ?: bakery_ordering_clean_product_date( $order->get_meta( '_bo_delivery_date' ) );
		foreach ( $order->get_items() as $item ) {
			$items[] = array( 'name' => $item->get_name(), 'qty' => $item->get_quantity() );
		}
		$url = $manager ? $order->get_edit_order_url() : $order->get_view_order_url();
	} else {
		$status = (string) get_post_meta( $id, '_bo_status', true );
		if ( '' === $status ) {
			$status = (string) get_post_meta( $id, '_bo_order_status', true );
		}
		$date = $date ?: bakery_ordering_clean_product_date( get_post_meta( $id, '_bo_delivery_date', true ) );
		$items = (array) get_post_meta( $id, '_bo_items', true );
		if ( 'weekly' === $source ) {
			$label = 'Weekly Order';
			$type = 'Weekly';
			$linked = (int) ( get_post_meta( $id, '_bo_woocommerce_order_id', true ) ?: get_post_meta( $id, '_bo_wc_order_id', true ) );
			$linked_order = $linked && function_exists( 'wc_get_order' ) ? wc_get_order( $linked ) : false;
			if ( $manager ) {
				if ( $linked_order ) {
					$url = $linked_order->get_edit_order_url();
				} elseif ( in_array( $status, array( 'pending', 'pending_approval', 'awaiting_approval', 'pending_late_approval' ), true ) ) {
					$url = bakery_ordering_manager_url( 'manager-incoming', array( 'bo_weekly' => (int) $id ) ) . '#weekly-' . $id;
				} elseif ( $date && function_exists( 'bakery_ordering_manager_calendar_url' ) ) {
					$url = bakery_ordering_manager_calendar_url( $date );
				} else {
					$url = bakery_ordering_manager_url( 'manager-incoming' );
				}
			} else {
				$url = bakery_ordering_standing_url( 'weekly-order' );
			}
		} else {
			$label = get_the_title( $id ) ?: 'Standing Order #' . $id;
			$type = 'Standing';
			$url = $manager
				? ( ( ! empty( $plan_row['awaiting_confirmation'] ) || in_array( $status, array( 'pending', 'pending_approval', 'awaiting_approval' ), true ) )
					? bakery_ordering_standing_management_url( 'approvals', array( 'standing_id' => $id ) ) . '#review-' . $id
					: bakery_ordering_manager_url( 'manager-incoming', array( 'source' => 'standing', 'order_id' => $id, 'delivery_date' => $date ) ) )
				: bakery_ordering_customer_delivery_url( $id, $date );
		}
	}
	if ( $manager && $date && bakery_ordering_clean_product_date( $date ) ) {
		$pending_review = ! $plan_row && in_array( $source, array( 'weekly', 'standing' ), true )
			&& in_array( $status, array( 'pending', 'submitted', 'pending_approval', 'awaiting_approval', 'pending_late_approval' ), true );
		if ( $pending_review ) {
			$url = 'weekly' === $source
				? bakery_ordering_manager_url( 'manager-incoming', array( 'bo_weekly' => (int) $id ) ) . '#weekly-' . $id
				: bakery_ordering_standing_management_url( 'approvals', array( 'standing_id' => $id ) ) . '#review-' . $id;
		} elseif ( function_exists( 'bakery_ordering_manager_calendar_url' ) ) {
			$url = bakery_ordering_manager_calendar_url( $date );
		}
	}
	if ( $plan_row ) {
		$items = $plan_row['items'] ?? $items;
		$plan_status = $plan_row['calendar_status'] ?? '';
		$flags = implode( ' ', $plan_row['flags'] ?? array() );
		if ( 'closure_conflict' === $plan_status && bakery_ordering_get_closure( $date ) ) {
			$status = 'closure_conflict';
		} elseif ( false !== stripos( $flags, 'late' ) ) {
			$status = 'late_request';
		} elseif ( 'needs_attention' === $plan_status ) {
			$status = ( ! empty( $plan_row['awaiting_confirmation'] ) || 'new' === ( $plan_row['order_fulfillment'] ?? '' ) ) ? 'pending' : 'flagged';
		} elseif ( 'confirmed' === $plan_status && ! in_array( $status, array( 'closure_conflict', 'cancelled', 'canceled', 'failed', 'problem' ), true ) ) {
			$status = 'confirmed';
		}
	}
	$conflict = $date && 'closure_conflict' === ( $plan_row['calendar_status'] ?? '' )
		&& bakery_ordering_get_closure( $date ) && empty( $plan_row['closure_resolved'] );
	if ( ! $plan_row && 'standing' === $source && $date && bakery_ordering_get_closure( $date )
		&& $date >= bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' ) ) {
		foreach ( bakery_ordering_get_deliveries( $customer, $date, $date ) as $delivery ) {
			if ( $id === (int) $delivery['standing_order']->ID && $date === $delivery['date'] && ! empty( $delivery['conflict'] ) ) {
				$conflict = true;
				break;
			}
		}
	}
	$status_key = sanitize_key( str_replace( ' ', '_', strtolower( $status ) ) );
	if ( 'closure_conflict' === $status_key && ! $conflict ) {
		$status_key = 'standing' === $source ? 'active' : 'confirmed';
	}
	$labels = array( 'confirmed' => 'Confirmed', 'completed' => 'Confirmed', 'processing' => 'Confirmed', 'flagged' => 'Flagged', 'pending' => 'Pending', 'submitted' => 'Pending', 'pending_approval' => 'Pending', 'awaiting_approval' => 'Pending', 'pending_late_approval' => 'Late Request', 'late' => 'Late Request', 'late_request' => 'Late Request', 'closure_conflict' => 'Closure Conflict', 'cancelled' => 'Cancelled', 'canceled' => 'Cancelled', 'failed' => 'Failed', 'on-hold' => 'Flagged' );
	$status_label = $conflict ? 'Closure Conflict' : ( $labels[ $status_key ] ?? ( $status_key ? ucwords( str_replace( array( '_', '-' ), ' ', $status_key ) ) : 'Confirmed' ) );
	$tone = $conflict || in_array( $status_key, array( 'closure_conflict', 'failed', 'cancelled', 'canceled', 'problem' ), true ) ? 'danger'
		: ( in_array( $status_label, array( 'Flagged', 'Pending', 'Late Request' ), true ) ? 'warning' : 'ok' );
	$edited_by_customer = ! empty( $plan_row['edited_by_customer'] ) ||
		( 'woocommerce' === $source ? (bool) $order->get_meta( '_bo_edited_by_customer' ) : (bool) get_post_meta( $id, '_bo_edited_by_customer', true ) );
	if ( ! $edited_by_customer && 'standing' === $source && $date ) {
		$overrides = (array) get_post_meta( $id, '_bo_overrides', true );
		$edited_by_customer = ! empty( $overrides[ $date ]['edited_by_customer'] );
		if ( ! $edited_by_customer ) {
			foreach ( $overrides as $override ) {
				if ( 'moved' === ( $override['closure_action'] ?? '' ) && $date === ( $override['moved_to'] ?? '' ) && ! empty( $override['edited_by_customer'] ) ) {
					$edited_by_customer = true;
					break;
				}
			}
		}
	}
	if ( $edited_by_customer && 'danger' !== $tone ) {
		$tone = 'warning';
		$status_label = 'Customer Edited';
	}
	$parts = array();
	$total = 0;
	$unit = '';
	foreach ( $items as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$name = sanitize_text_field( $item['name'] ?? '' );
		$qty = (float) ( $item['qty'] ?? $item['quantity'] ?? 0 );
		if ( ! $unit && ! empty( $item['unit'] ) ) {
			$unit = sanitize_text_field( $item['unit'] );
		}
		if ( $name ) {
			$parts[] = $name . ' ×' . $qty;
			$total += $qty;
		}
	}
	$count = count( $parts );
	$quantity_decimal = rtrim( rtrim( number_format( $total, 8, '.', '' ), '0' ), '.' );
	$decimal_point = strpos( $quantity_decimal, '.' );
	$quantity_label = number_format_i18n( $total, false === $decimal_point ? 0 : strlen( $quantity_decimal ) - $decimal_point - 1 );
	return array(
		'label' => $label, 'type_label' => $type,
		'customer_name' => $customer_name, 'order_number' => $order_number, 'order_number_display' => '#' . $order_number,
		'date_label' => $date ? bakery_ordering_standing_date_label( $date, 'D, M j' ) : '',
		'status_label' => $status_label, 'status_tone' => $tone, 'tone' => $tone, 'edited_by_customer' => $edited_by_customer,
		'item_count' => $count, 'quantity_total' => $total,
		'summary' => sprintf( _n( '%d item', '%d items', $count, 'bakery-ordering' ), $count ) . ' - ' . $quantity_label . ' qty',
		'items_preview' => implode( ', ', array_slice( $parts, 0, 2 ) ) . ( $count > 2 ? ' +' . ( $count - 2 ) . ' more' : '' ),
		'url' => $url,
	);
}

/** Resolve a quote from the same conversation without retaining deleted content. */
/** Use plain Unicode whenever both the connection and the destination can store it. */
function bakery_ordering_messages_encode_legacy_text( $text, $table, $column ) {
	global $wpdb;
	if ( ! preg_match( '/[^\x00-\x7F]/', $text ) ) {
		return null;
	}
	if ( 'utf8mb4' === $wpdb->charset && 'utf8mb4' === $wpdb->get_col_charset( $table, $column ) ) {
		return null;
	}
	// ASCII JSON preserves complete emoji sequences and literal entity text through WordPress filters.
	return wp_json_encode( $text, JSON_HEX_TAG | JSON_HEX_AMP );
}

function bakery_ordering_messages_body( $post ) {
	$edit = bakery_ordering_messages_edit_payload( $post->ID );
	if ( $edit ) {
		return $edit['body'];
	}
	if ( get_post_meta( $post->ID, '_bo_message_body_json', true ) ) {
		$decoded = json_decode( $post->post_content, true );
		return is_string( $decoded ) ? $decoded : '';
	}
	return $post->post_content;
}

function bakery_ordering_messages_edit_payload( $id ) {
	$edit = get_post_meta( $id, '_bo_message_edit', true );
	if ( ! is_array( $edit ) ) {
		return null;
	}
	$body = base64_decode( $edit['body'], true );
	return array(
		'version' => (int) $edit['version'],
		'body' => $body,
		'excerpt' => wp_html_excerpt( $body, 120, '…' ),
	);
}

function bakery_ordering_messages_quote( $id, $thread ) {
	$post = $id ? get_post( $id ) : null;
	if ( ! $post || 'bo_message' !== $post->post_type || 'private' !== $post->post_status || (int) $post->post_parent !== (int) $thread ) {
		return null;
	}
	$deleted = get_post_meta( $id, '_bo_message_deleted', true );
	$edit = $deleted ? null : bakery_ordering_messages_edit_payload( $id );
	return array(
		'id' => (int) $id,
		'name' => get_post_meta( $id, '_bo_sender_name', true ),
		'excerpt' => $deleted ? 'Message deleted' : ( $edit['excerpt'] ?? ( wp_html_excerpt( bakery_ordering_messages_body( $post ), 120, '…' ) ?: ( get_post_meta( $id, '_bo_order_ref', true ) ? 'Order reference' : 'Attachment' ) ) ),
		'edit_version' => $edit['version'] ?? 0,
	);
}

/** Group reactions for display without exposing the accounts behind them. */
function bakery_ordering_messages_reactions( $id ) {
	$reactions = array();
	foreach ( (array) get_post_meta( $id, '_bo_message_reactions', true ) as $user => $hex ) {
		if ( ! is_string( $hex ) || ! preg_match( '/\A(?:[0-9a-f]{2})+\z/', $hex ) ) {
			continue;
		}
		if ( ! isset( $reactions[ $hex ] ) ) {
			$reactions[ $hex ] = array( 'emoji' => hex2bin( $hex ), 'count' => 0, 'mine' => false );
		}
		++$reactions[ $hex ]['count'];
		if ( (int) $user === get_current_user_id() ) {
			$reactions[ $hex ]['mine'] = true;
		}
	}
	return array_values( $reactions );
}

function bakery_ordering_messages_valid_reaction( $emoji ) {
	return strlen( $emoji ) <= 64 && 1 === preg_match(
		'/\A(?:\p{Extended_Pictographic}\x{FE0F}?[\x{1F3FB}-\x{1F3FF}]?(?:\x{200D}\p{Extended_Pictographic}\x{FE0F}?[\x{1F3FB}-\x{1F3FF}]?)*|[\x{1F1E6}-\x{1F1FF}]{2}|[0-9#*]\x{FE0F}?\x{20E3})\z/u',
		$emoji
	);
}

function bakery_ordering_messages_payload( $id, $viewer_role = '' ) {
	if ( ! $viewer_role ) {
		$viewer_role = bakery_ordering_can_manage_orders() ? 'manager' : 'customer';
	}
	$post = get_post( $id );
	$deleted = (bool) get_post_meta( $id, '_bo_message_deleted', true );
	$edit = $deleted ? null : bakery_ordering_messages_edit_payload( $id );
	$sender_role = get_post_meta( $id, '_bo_sender_role', true );
	$sender_id = (int) get_post_meta( $id, '_bo_sender_id', true );
	$avatar = ! $deleted && 'customer' === $sender_role ? bakery_ordering_messages_customer_avatar( $sender_id ) : array();
	$name = get_post_meta( $id, '_bo_sender_name', true );
	preg_match_all( '/(?:^|[^\p{L}\p{N}])([\p{L}\p{N}])/u', $name, $initials );
	return array(
		'deleted' => $deleted,
		'hidden_for_me' => in_array( get_current_user_id(), array_map( 'intval', get_post_meta( $id, '_bo_message_hidden_by', false ) ), true ),
		'sender_id' => $sender_id,
		'sender_avatar' => $avatar['avatar'] ?? '',
		'sender_initials' => 'manager' === $sender_role ? '❧' : implode( '', array_slice( $initials[1] ?? array(), 0, 2 ) ),
		'reply' => $deleted ? null : bakery_ordering_messages_quote( (int) get_post_meta( $id, '_bo_reply_to', true ), $post->post_parent ),
		'receipt' => bakery_ordering_messages_receipt_label( $id ),
		'reactions' => $deleted ? array() : bakery_ordering_messages_reactions( $id ),
		'attachments' => $deleted ? array() : bakery_ordering_message_attachment_payload( $id ),
		'order_card' => $deleted ? null : bakery_ordering_messages_order_card( $id, $viewer_role ),
		'id' => (int) $id, 'role' => $sender_role,
		'name' => $name, 'body' => $deleted ? '' : ( $edit['body'] ?? bakery_ordering_messages_body( $post ) ),
		'edit_version' => $edit['version'] ?? 0,
		'at' => get_post_meta( $id, '_bo_message_at', true ),
		'display_at' => wp_date( 'M j, Y g:i a', strtotime( get_post_meta( $id, '_bo_message_at', true ) ), wp_timezone() ),
	);
}

function bakery_ordering_messages_header( $thread ) {
	$id = bakery_ordering_messages_customer_for_thread( $thread );
	$preview = get_post_meta( $thread, '_bo_last_message_preview', true );
	if ( is_array( $preview ) ) {
		$preview = json_decode( $preview['json'] ?? 'null', true );
	}
	$last_id = (int) get_post_meta( $thread, '_bo_last_message_id', true );
	if ( $last_id && ! get_post_meta( $last_id, '_bo_message_deleted', true ) ) {
		$edit = bakery_ordering_messages_edit_payload( $last_id );
		if ( $edit ) {
			$preview = wp_html_excerpt( $edit['body'], 100, '…' );
		}
	}
	return array(
		'id' => (int) $thread, 'customer_id' => $id, 'name' => bakery_ordering_messages_name( $id ),
		'preview' => is_string( $preview ) ? $preview : '',
		'at' => get_post_meta( $thread, '_bo_last_message_at', true ),
		'unread' => (int) get_post_meta( $thread, '_bo_unread_manager', true ),
		'url' => bakery_ordering_manager_url( 'manager-messages', array( 'thread' => $thread ) ),
	) + bakery_ordering_messages_customer_avatar( $id );
}

/** Serialize creation and mutations for each customer. */
function bakery_ordering_messages_save( $customer, $role, $body, $client, $uploads = array(), $reply_to = 0, $order_ref = null ) {
	if ( $order_ref ) {
		$order_ref = bakery_ordering_messages_order_ref( $order_ref['source'] ?? '', $order_ref['id'] ?? 0, $order_ref['date'] ?? '', $customer );
		if ( is_wp_error( $order_ref ) ) {
			return $order_ref;
		}
	}
	if ( false === preg_match_all( '/./us', $body ) || preg_match_all( '/./us', $body ) > 2000 || ! wp_is_uuid( $client, 4 ) ) {
		return new WP_Error( 'invalid', 'Enter a message of up to 2,000 characters.' );
	}
	$body = sanitize_textarea_field( $body );
	if ( '' === trim( $body ) && empty( $uploads['name'] ) && ! $order_ref ) {
		return new WP_Error( 'invalid', 'Enter a message.' );
	}
	// Serialize ID allocation as well as publication so polling cannot miss a late commit.
	$result = bakery_ordering_with_standing_customer_lock( 'message-write-global', static function () use ( $customer, $role, $body, $client, $uploads, $reply_to, $order_ref ) {
		return bakery_ordering_with_standing_customer_lock( 'message-thread-' . $customer, static function () use ( $customer, $role, $body, $client, $uploads, $reply_to, $order_ref ) {
			$thread = bakery_ordering_messages_thread_id( $customer );
			if ( $thread ) {
				$existing = get_posts( array(
					'post_type' => 'bo_message', 'post_status' => 'private', 'post_parent' => $thread,
					'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => '_bo_client_id', 'meta_value' => $client,
				) );
				if ( $existing ) {
					return array( 'thread' => (int) $thread, 'message' => bakery_ordering_messages_payload( $existing[0], $role ) );
				}
			}
			if ( $reply_to && ! bakery_ordering_messages_quote( $reply_to, $thread ) ) {
				return new WP_Error( 'invalid_reply', 'The message you are replying to is unavailable.' );
			}
			$attachments = bakery_ordering_message_store_attachments( $uploads );
			if ( is_wp_error( $attachments ) ) {
				return $attachments;
			}
			if ( '' === trim( $body ) && ! $attachments && ! $order_ref ) {
				return new WP_Error( 'invalid', 'Enter a message or attach a file.' );
			}
			if ( ! $thread ) {
				$thread = wp_insert_post( array(
					'post_type' => 'bo_message_thread', 'post_status' => 'private', 'post_author' => $customer,
					'post_title' => bakery_ordering_messages_name( $customer ), 'meta_input' => array( '_bo_customer_id' => $customer ),
				), true );
				if ( is_wp_error( $thread ) || ! $thread ) {
					bakery_ordering_message_remove_attachments( $attachments );
					return new WP_Error( 'save', 'Could not start conversation.' );
				}
			}
			$now = bakery_ordering_now()->setTimezone( wp_timezone() )->format( DATE_ATOM );
			$sender = get_current_user_id();
			$name = 'customer' === $role ? bakery_ordering_messages_name( $customer ) : 'Hos Bakery';
			global $wpdb;
			$encoded_body = bakery_ordering_messages_encode_legacy_text( $body, $wpdb->posts, 'post_content' );
			$meta = array(
				'_bo_sender_role' => $role, '_bo_sender_id' => $sender,
				'_bo_sender_name' => $name, '_bo_client_id' => $client, '_bo_message_at' => $now, '_bo_message_attachments' => $attachments, '_bo_reply_to' => $reply_to,
			);
			if ( $order_ref ) {
				$meta['_bo_order_ref'] = $order_ref;
			}
			if ( null !== $encoded_body ) {
				$meta['_bo_message_body_json'] = true;
			}
			$id = wp_insert_post( wp_slash( array(
				'post_type' => 'bo_message', 'post_status' => 'private', 'post_parent' => $thread,
				'post_author' => $sender, 'post_title' => 'Message', 'post_content' => $encoded_body ?? $body,
				'meta_input' => $meta,
			) ), true );
			if ( is_wp_error( $id ) || ! $id ) {
				bakery_ordering_message_remove_attachments( $attachments );
				return new WP_Error( 'save', 'Could not send message.' );
			}
			update_post_meta( $thread, '_bo_last_message_at', $now );
			update_post_meta( $thread, '_bo_last_message_id', $id );
			$preview = '' === trim( $body ) ? ( $order_ref ? 'Order reference' : 'Attachment' ) : wp_html_excerpt( $body, 100, '…' );
			$encoded_preview = bakery_ordering_messages_encode_legacy_text( $preview, $wpdb->postmeta, 'meta_value' );
			update_post_meta( $thread, '_bo_last_message_preview', wp_slash( null === $encoded_preview ? $preview : array( 'json' => $encoded_preview ) ) );
			$key = 'customer' === $role ? '_bo_unread_manager' : '_bo_unread_customer';
			update_post_meta( $thread, $key, (int) get_post_meta( $thread, $key, true ) + 1 );
			delete_transient( bakery_ordering_message_typing_key( $thread, $sender ) );
			bakery_ordering_messages_set_last_id( $id );
			return array( 'thread' => (int) $thread, 'message' => bakery_ordering_messages_payload( $id, $role ) );
		} );
	} );
	return 'busy' === $result ? new WP_Error( 'busy', 'Conversation is busy. Try again.' ) : $result;
}

/** Ensure counter options exist with autoload='no' and stay out of alloptions/notoptions caches. */
function bakery_ordering_messages_prepare_counter_option( $key ) {
	global $wpdb;
	$added = add_option( $key, 0, '', false );
	$fixed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET autoload='no' WHERE option_name=%s AND autoload<>'no'", $key ) );
	$alloptions = wp_cache_get( 'alloptions', 'options' );
	if ( ( ! $added && $fixed ) || ( is_array( $alloptions ) && array_key_exists( $key, $alloptions ) ) ) {
		wp_cache_delete( 'alloptions', 'options' );
	}
}

function bakery_ordering_messages_invalidate_counter_cache( $key ) {
	wp_cache_delete( $key, 'options' );
	wp_cache_delete( 'notoptions', 'options' );
}

/** Keep the global high-water mark monotonic across different customer locks. */
function bakery_ordering_messages_set_last_id( $id ) {
	global $wpdb;
	$key = 'bakery_ordering_messages_last_id';
	$id = max( 0, (int) $id );
	bakery_ordering_messages_prepare_counter_option( $key );
	$wpdb->query( $wpdb->prepare(
		"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %d, 'no') ON DUPLICATE KEY UPDATE option_value=GREATEST(CAST(option_value AS UNSIGNED), %d), autoload='no'",
		$key, $id, $id
	) );
	bakery_ordering_messages_invalidate_counter_cache( $key );
	bakery_ordering_messages_bump_revision();
}

/** A revision also changes on reads, allowing idle polls to skip count queries. */
function bakery_ordering_messages_bump_revision() {
	global $wpdb;
	$key = 'bakery_ordering_messages_revision';
	bakery_ordering_messages_prepare_counter_option( $key );
	$wpdb->query( $wpdb->prepare(
		"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, 1, 'no') ON DUPLICATE KEY UPDATE option_value=CAST(option_value AS UNSIGNED)+1, autoload='no'",
		$key
	) );
	bakery_ordering_messages_invalidate_counter_cache( $key );
}

function bakery_ordering_messages_mark_read( $customer, $role, $last ) {
	$result = bakery_ordering_with_standing_customer_lock( 'message-thread-' . $customer, static function () use ( $customer, $role, $last ) {
		$thread = bakery_ordering_messages_thread_id( $customer );
		if ( ! $thread ) {
			return true;
		}
		$read_key = '_bo_' . $role . '_last_read_id';
		$previous_read = (int) get_post_meta( $thread, $read_key, true );
		$last = max( $previous_read, min( $last, (int) get_post_meta( $thread, '_bo_last_message_id', true ) ) );
		$other = 'customer' === $role ? 'manager' : 'customer';
		// Count incoming messages after the read cursor, including messages arriving during a read.
		global $wpdb;
		if ( $last > $previous_read ) {
			$read_ids = $wpdb->get_col( $wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON p.ID=m.post_id WHERE p.post_parent=%d AND p.post_type=%s AND p.post_status=%s AND p.ID>%d AND p.ID<=%d AND m.meta_key=%s AND m.meta_value=%s",
				$thread, 'bo_message', 'private', $previous_read, $last, '_bo_sender_role', $other
			) );
			$now = bakery_ordering_now()->getTimestamp();
			foreach ( $read_ids as $read_id ) {
				add_post_meta( $read_id, '_bo_message_read_at_utc', $now, true );
			}
		}
		$count = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON p.ID=m.post_id WHERE p.post_parent=%d AND p.post_type=%s AND p.post_status=%s AND p.ID>%d AND m.meta_key=%s AND m.meta_value=%s AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} d WHERE d.post_id=p.ID AND d.meta_key='_bo_message_deleted')",
			$thread, 'bo_message', 'private', $last, '_bo_sender_role', $other
		) );
		$previous = (int) get_post_meta( $thread, '_bo_unread_' . $role, true );
		update_post_meta( $thread, $read_key, $last );
		update_post_meta( $thread, '_bo_unread_' . $role, $count );
		if ( $previous !== $count || $previous_read !== $last ) {
			bakery_ordering_messages_bump_revision();
		}
		return true;
	} );
	return 'busy' !== $result;
}

function bakery_ordering_messages_history( $thread, $before = 0, $viewer_role = '' ) {
	global $wpdb;
	if ( ! $thread ) {
		return array( 'messages' => array(), 'has_more' => false, 'before_id' => 0 );
	}
	$ids = $wpdb->get_col( $wpdb->prepare(
		"SELECT ID FROM {$wpdb->posts} WHERE post_parent=%d AND post_type=%s AND post_status=%s AND (%d=0 OR ID<%d) ORDER BY ID DESC LIMIT 51",
		$thread, 'bo_message', 'private', $before, $before
	) );
	$more = count( $ids ) > 50;
	$ids = array_reverse( array_slice( $ids, 0, 50 ) );
	return array( 'messages' => array_map( static function ( $id ) use ( $viewer_role ) { return bakery_ordering_messages_payload( $id, $viewer_role ); }, $ids ), 'has_more' => $more, 'before_id' => $ids ? (int) $ids[0] : 0 );
}

function bakery_ordering_messages_ajax_guard() {
	nocache_headers();
	check_ajax_referer( 'bakery_ordering_messages', 'nonce' );
	if ( ! is_user_logged_in() || ( ! bakery_ordering_can_manage_orders() && ! bakery_ordering_can_access_wholesale( get_current_user_id() ) ) ) {
		wp_send_json_error( array( 'message' => 'Access denied.' ), 403 );
	}
}

function bakery_ordering_messages_request_access() {
	$side = sanitize_key( bakery_ordering_customer_input( $_POST, 'message_side' ) );
	$manager = bakery_ordering_can_manage_orders() && 'customer' !== $side;
	$thread = absint( bakery_ordering_customer_input( $_POST, 'thread_id' ) );
	$customer = $manager ? absint( bakery_ordering_customer_input( $_POST, 'customer_id' ) ) : 0;
	$access = bakery_ordering_messages_access( $thread, $customer, $side );
	if ( ! $access ) {
		wp_send_json_error( array( 'message' => 'Conversation unavailable.' ), 403 );
	}
	return array( $access[0], $access[1], $thread ?: bakery_ordering_messages_thread_id( $access[0] ) );
}

function bakery_ordering_messages_ajax_thread() {
	bakery_ordering_messages_ajax_guard();
	list( $customer, $role, $thread ) = bakery_ordering_messages_request_access();
	$data = bakery_ordering_messages_history( $thread, absint( bakery_ordering_customer_input( $_POST, 'before_id' ) ), $role );
	$data['thread'] = $thread;
	$data['customer_id'] = $customer;
	$data['name'] = bakery_ordering_messages_name( $customer );
	$data['profile_url'] = bakery_ordering_can_manage_orders() ? add_query_arg( array( 'customer' => $customer ), bakery_ordering_dashboard_redirect_url( array( 'view' => 'customers' ) ) ) : '';
	wp_send_json_success( $data );
}

function bakery_ordering_messages_ajax_send() {
	bakery_ordering_messages_ajax_guard();
	list( $customer, $role ) = bakery_ordering_messages_request_access();
	$order_ref = bakery_ordering_messages_requested_order_ref( $customer );
	$result = is_wp_error( $order_ref ) ? $order_ref : bakery_ordering_messages_save( $customer, $role, bakery_ordering_customer_input( $_POST, 'body' ), bakery_ordering_customer_input( $_POST, 'client_id' ), $_FILES['attachments'] ?? array(), absint( bakery_ordering_customer_input( $_POST, 'reply_to' ) ), $order_ref );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
	}
	wp_send_json_success( $result );
}

function bakery_ordering_message_typing_key( $thread, $user ) {
	return 'bakery_ordering_typing_' . $thread . '_' . $user;
}

function bakery_ordering_message_typing_index( $thread ) {
	return 'bakery_ordering_typing_managers_' . $thread;
}

function bakery_ordering_message_typing_ajax() {
	bakery_ordering_messages_ajax_guard();
	$thread = filter_var( bakery_ordering_customer_input( $_POST, 'thread_id' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
	$active = bakery_ordering_customer_input( $_POST, 'typing' );
	if ( ! $thread || ! in_array( $active, array( '0', '1' ), true ) ) {
		wp_send_json_error( array( 'message' => 'Invalid typing status.' ), 400 );
	}
	$side = sanitize_key( bakery_ordering_customer_input( $_POST, 'message_side' ) );
	$access = bakery_ordering_messages_access( $thread, 0, $side );
	if ( ! $access ) {
		wp_send_json_error( array( 'message' => 'Conversation unavailable.' ), 403 );
	}

	$user = get_current_user_id();
	$key = bakery_ordering_message_typing_key( $thread, $user );
	if ( '1' === $active ) {
		$seen = (int) get_post_meta( $thread, '_bo_last_message_id', true );
	}
	if ( '0' === $active ) {
		delete_transient( $key );
	} elseif ( 'manager' === $access[1] ) {
		// Keep an expiring list so customers can find active staff without a user query.
		$result = bakery_ordering_with_standing_customer_lock( 'message-typing-' . $thread, static function () use ( $thread, $user, $key, $seen ) {
			$now = time();
			$index = bakery_ordering_message_typing_index( $thread );
			$managers = array_filter( (array) get_transient( $index ), static function ( $until ) use ( $now ) {
				return $until > $now;
			} );
			$managers[ $user ] = $now + 8;
			set_transient( $key, array( 'role' => 'manager', 'until' => $now + 8, 'after_id' => $seen ), 8 );
			set_transient( $index, $managers, 8 );
		} );
		if ( 'busy' === $result ) {
			wp_send_json_error( array( 'message' => 'Conversation is busy.' ), 503 );
		}
	} else {
		set_transient( $key, array( 'role' => 'customer', 'until' => time() + 8, 'after_id' => $seen ), 8 );
	}
	wp_send_json_success();
}
add_action( 'wp_ajax_bakery_ordering_message_typing', 'bakery_ordering_message_typing_ajax' );

/** Return only active thread IDs and presentation data, with an empty map for inactive threads. */
function bakery_ordering_messages_poll_typing( $manager ) {
	$full = absint( bakery_ordering_customer_input( $_POST, 'typing_full' ) );
	$popup = absint( bakery_ordering_customer_input( $_POST, 'typing_popup' ) );
	$visible = array_filter( array_unique( array( $full, $popup ) ) );
	if ( ! $visible ) {
		return array();
	}
	$rail = $manager && $popup ? explode( ',', bakery_ordering_customer_input( $_POST, 'typing_rail' ), 26 ) : array();
	$ids = array_filter( array_unique( array_merge( $visible, array_map( 'absint', array_slice( $rail, 0, 25 ) ) ) ) );
	$owners = array();
	if ( $manager ) {
		// Load recent rail threads together. Only active entries need a wholesale access check.
		$posts = get_posts( array(
			'post_type' => 'bo_message_thread', 'post_status' => 'private',
			'post__in' => $ids, 'posts_per_page' => count( $ids ),
			'update_post_term_cache' => false,
		) );
		$options = array();
		foreach ( $posts as $post ) {
			$owner = (int) get_post_meta( $post->ID, '_bo_customer_id', true );
			if ( $owner ) {
				$owners[ $post->ID ] = $owner;
				$key = bakery_ordering_message_typing_key( $post->ID, $owner );
				$options[] = '_transient_' . $key;
				$options[] = '_transient_timeout_' . $key;
			}
		}
		if ( $options && ! wp_using_ext_object_cache() && function_exists( 'wp_prime_option_caches' ) ) {
			wp_prime_option_caches( $options );
		}
	}
	$viewer = get_current_user_id();
	$now = time();
	$typing = array();
	foreach ( $ids as $thread ) {
		$role = $manager ? 'customer' : 'manager';
		if ( $manager ) {
			$senders = array( $owners[ $thread ] ?? 0 );
		} else {
			if ( ! bakery_ordering_messages_access( $thread, 0, 'customer' ) ) {
				continue;
			}
			$senders = array_keys( (array) get_transient( bakery_ordering_message_typing_index( $thread ) ) );
		}
		$until = $now;
		$after_id = 0;
		foreach ( $senders as $sender ) {
			if ( ! $sender || $sender === $viewer ) {
				continue;
			}
			$state = get_transient( bakery_ordering_message_typing_key( $thread, $sender ) );
			if ( ( $state['role'] ?? '' ) === $role && $state['until'] > $now ) {
				$until = max( $until, $state['until'] );
				$after_id = max( $after_id, $state['after_id'] ?? 0 );
			}
		}
		if ( $until > $now && ( ! $manager || bakery_ordering_can_access_wholesale( $owners[ $thread ] ) ) ) {
			$typing[ $thread ] = array( 'seconds' => $until - $now, 'after_id' => $after_id );
			if ( $manager && in_array( $thread, $visible, true ) ) {
				$typing[ $thread ]['name'] = bakery_ordering_messages_name( $owners[ $thread ] );
				$typing[ $thread ]['avatar'] = bakery_ordering_messages_customer_avatar( $owners[ $thread ] )['avatar'];
			}
		}
	}
	return $typing;
}

function bakery_ordering_messages_ajax_react() {
	bakery_ordering_messages_ajax_guard();
	list( $customer, $role, $thread ) = bakery_ordering_messages_request_access();
	$id = absint( bakery_ordering_customer_input( $_POST, 'message_id' ) );
	$emoji = isset( $_POST['emoji'] ) && is_string( $_POST['emoji'] ) ? wp_unslash( $_POST['emoji'] ) : null;
	if ( null === $emoji || ( '' !== $emoji && ! bakery_ordering_messages_valid_reaction( $emoji ) ) ) {
		wp_send_json_error( array( 'message' => 'Choose a valid emoji.' ), 400 );
	}
	$result = bakery_ordering_with_standing_customer_lock( 'message-thread-' . $customer, static function () use ( $id, $thread, $emoji, $role ) {
		$user = get_current_user_id();
		if ( ! $thread || ! bakery_ordering_messages_quote( $id, $thread ) || get_post_meta( $id, '_bo_message_deleted', true )
			|| in_array( $user, array_map( 'intval', get_post_meta( $id, '_bo_message_hidden_by', false ) ), true ) ) {
			return new WP_Error( 'unavailable', 'This message is unavailable.', 403 );
		}
		if ( $role === get_post_meta( $id, '_bo_sender_role', true ) ) {
			return new WP_Error( 'own_message', 'You can only react to received messages.', 403 );
		}
		$stored = get_post_meta( $id, '_bo_message_reactions', true );
		$reactions = is_array( $stored ) ? $stored : array();
		$hex = bin2hex( $emoji );
		if ( ( $reactions[ $user ] ?? '' ) !== $hex ) {
			if ( '' === $emoji ) {
				unset( $reactions[ $user ] );
			} else {
				$reactions[ $user ] = $hex;
			}
			// Hex keeps reaction metadata ASCII on legacy database connections.
			$saved = $reactions ? update_post_meta( $id, '_bo_message_reactions', $reactions ) : delete_post_meta( $id, '_bo_message_reactions' );
			if ( ! $saved ) {
				return new WP_Error( 'save', 'Could not save your reaction. Try again.', 500 );
			}
			bakery_ordering_messages_bump_revision();
		}
		return bakery_ordering_messages_reactions( $id );
	} );
	if ( 'busy' === $result ) {
		wp_send_json_error( array( 'message' => 'Conversation is busy. Try again.' ), 409 );
	}
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ), $result->get_error_data() );
	}
	wp_send_json_success( $result );
}

function bakery_ordering_messages_ajax_delete() {
	bakery_ordering_messages_ajax_guard();
	list( $customer, $role, $thread ) = bakery_ordering_messages_request_access();
	$id = absint( bakery_ordering_customer_input( $_POST, 'message_id' ) );
	$result = bakery_ordering_with_standing_customer_lock( 'message-thread-' . $customer, static function () use ( $id, $role, $thread ) {
		if ( ! $thread || ! bakery_ordering_messages_quote( $id, $thread ) ) {
			return false;
		}
		$user = get_current_user_id();
		$sent_by_me = $role === get_post_meta( $id, '_bo_sender_role', true ) && $user === (int) get_post_meta( $id, '_bo_sender_id', true );
		if ( ! $sent_by_me ) {
			$hidden = array_map( 'intval', get_post_meta( $id, '_bo_message_hidden_by', false ) );
			if ( ! in_array( $user, $hidden, true ) ) {
				if ( ! add_post_meta( $id, '_bo_message_hidden_by', $user ) ) {
					return false;
				}
				bakery_ordering_messages_bump_revision();
			}
			return 'hidden';
		}
		if ( get_post_meta( $id, '_bo_message_deleted', true ) ) {
			bakery_ordering_message_purge_attachments( $id );
			return true;
		}
		if ( ! add_post_meta( $id, '_bo_message_deleted', 1, true ) ) {
			return false;
		}
		bakery_ordering_message_purge_attachments( $id );
		$reader = 'customer' === $role ? 'manager' : 'customer';
		if ( $id > (int) get_post_meta( $thread, '_bo_' . $reader . '_last_read_id', true ) ) {
			$key = '_bo_unread_' . $reader;
			update_post_meta( $thread, $key, max( 0, (int) get_post_meta( $thread, $key, true ) - 1 ) );
		}
		if ( $id === (int) get_post_meta( $thread, '_bo_last_message_id', true ) ) {
			update_post_meta( $thread, '_bo_last_message_preview', 'Message deleted' );
		}
		bakery_ordering_messages_bump_revision();
		return true;
	} );
	if ( true !== $result && 'hidden' !== $result ) {
		wp_send_json_error( array( 'message' => 'Could not delete this message. Try again.' ), 'busy' === $result ? 409 : 403 );
	}
	wp_send_json_success( array( 'id' => $id, 'hidden_for_me' => 'hidden' === $result ) );
}

function bakery_ordering_messages_ajax_edit() {
	bakery_ordering_messages_ajax_guard();
	list( $customer, $role, $thread ) = bakery_ordering_messages_request_access();
	$id = absint( bakery_ordering_customer_input( $_POST, 'message_id' ) );
	$version = filter_var( bakery_ordering_customer_input( $_POST, 'version' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
	$text = bakery_ordering_customer_input( $_POST, 'body' );
	$length = preg_match_all( '/./us', $text );
	$body = sanitize_textarea_field( $text );
	if ( false === $version || false === $length || $length > 2000 || '' === trim( $body ) ) {
		wp_send_json_error( array( 'message' => 'Enter a message of up to 2,000 characters.' ), 400 );
	}

	$result = bakery_ordering_with_standing_customer_lock( 'message-thread-' . $customer, static function () use ( $id, $thread, $role, $body, $version ) {
		$post = $id ? get_post( $id ) : null;
		$user = get_current_user_id();
		if ( ! $thread || ! $post || 'bo_message' !== $post->post_type || 'private' !== $post->post_status
			|| (int) $post->post_parent !== (int) $thread || $role !== get_post_meta( $id, '_bo_sender_role', true )
			|| $user !== (int) get_post_meta( $id, '_bo_sender_id', true ) || get_post_meta( $id, '_bo_message_deleted', true )
			|| in_array( $user, array_map( 'intval', get_post_meta( $id, '_bo_message_hidden_by', false ) ), true ) ) {
			return new WP_Error( 'unavailable', 'This message is unavailable for editing.', 403 );
		}
		$edit = bakery_ordering_messages_edit_payload( $id );
		$current = $edit['body'] ?? bakery_ordering_messages_body( $post );
		if ( '' === $current ) {
			return new WP_Error( 'unavailable', 'This message has no text to edit.', 403 );
		}
		if ( $body === $current ) {
			return $edit;
		}
		$current_version = $edit['version'] ?? 0;
		if ( $version !== $current_version ) {
			return new WP_Error( 'changed', 'This message changed in another window. Copy your draft, then reopen Edit.', 409 );
		}
		// Store the body and version together. Base64 preserves Unicode on legacy database connections.
		if ( ! update_post_meta( $id, '_bo_message_edit', array( 'version' => $current_version + 1, 'body' => base64_encode( $body ) ) ) ) {
			return new WP_Error( 'save', 'Could not save your edit. Try again.', 500 );
		}
		bakery_ordering_messages_bump_revision();
		return bakery_ordering_messages_edit_payload( $id );
	} );
	if ( 'busy' === $result ) {
		wp_send_json_error( array( 'message' => 'Conversation is busy. Try again.' ), 409 );
	}
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ), $result->get_error_data() );
	}
	wp_send_json_success( $result );
}

function bakery_ordering_messages_ajax_mark_read() {
	bakery_ordering_messages_ajax_guard();
	list( $customer, $role ) = bakery_ordering_messages_request_access();
	if ( ! bakery_ordering_messages_mark_read( $customer, $role, absint( bakery_ordering_customer_input( $_POST, 'last_read_id' ) ) ) ) {
		wp_send_json_error( array( 'message' => 'Conversation is busy.' ), 409 );
	}
	$thread = bakery_ordering_messages_thread_id( $customer );
	wp_send_json_success( array(
		'unread' => 'manager' === $role ? bakery_ordering_messages_unread_total_for_manager() : bakery_ordering_messages_unread_for_customer( $customer ),
		'thread' => $thread, 'thread_unread' => $thread ? (int) get_post_meta( $thread, '_bo_unread_' . $role, true ) : 0,
	) );
}

function bakery_ordering_messages_ajax_customers() {
	bakery_ordering_messages_ajax_guard();
	if ( ! bakery_ordering_can_manage_orders() ) {
		wp_send_json_error( array( 'message' => 'Access denied.' ), 403 );
	}
	$customers = array();
	foreach ( get_users( array( 'capability' => 'bakery_ordering_access_wholesale', 'orderby' => 'display_name', 'fields' => 'ID' ) ) as $id ) {
		if ( bakery_ordering_can_access_wholesale( $id ) ) {
			$customers[] = array(
				'customer_id' => (int) $id, 'name' => bakery_ordering_messages_name( $id ),
				'id' => bakery_ordering_messages_thread_id( $id ),
			) + bakery_ordering_messages_customer_avatar( $id );
		}
	}
	wp_send_json_success( $customers );
}

function bakery_ordering_messages_ajax_poll() {
	bakery_ordering_messages_ajax_guard();
	$since = absint( bakery_ordering_customer_input( $_POST, 'since_id' ) );
	$revision = (int) get_option( 'bakery_ordering_messages_revision', 0 );
	$known_revision = bakery_ordering_customer_input( $_POST, 'revision' );
	$manager = bakery_ordering_can_manage_orders() && 'customer' !== sanitize_key( bakery_ordering_customer_input( $_POST, 'message_side' ) );
	$typing = bakery_ordering_messages_poll_typing( $manager );
	if ( '' !== $known_revision && (string) $revision === $known_revision ) {
		wp_send_json_success( array( 'changed' => false, 'last_id' => $since, 'revision' => $revision, 'typing' => $typing ) );
	}
	$last = (int) get_option( 'bakery_ordering_messages_last_id', 0 );
	$unread = $manager ? bakery_ordering_messages_unread_total_for_manager() : bakery_ordering_messages_unread_for_customer( get_current_user_id() );
	$receipts = array();
	$deleted = array();
	$hidden = array();
	$reactions = array();
	$edits = array();
	foreach ( array( 'receipt_thread', 'receipt_popup' ) as $field ) {
		$receipt_thread = $manager ? absint( bakery_ordering_customer_input( $_POST, $field ) ) : bakery_ordering_messages_thread_id( get_current_user_id() );
		if ( $receipt_thread && bakery_ordering_messages_access( $receipt_thread, 0, $manager ? 'manager' : 'customer' ) ) {
			if ( ! isset( $deleted[ $receipt_thread ] ) ) {
				$deleted[ $receipt_thread ] = array_map( 'intval', get_posts( array(
					'post_type' => 'bo_message', 'post_status' => 'private', 'post_parent' => $receipt_thread,
					'fields' => 'ids', 'posts_per_page' => -1, 'meta_key' => '_bo_message_deleted',
				) ) );
			}
			if ( ! isset( $hidden[ $receipt_thread ] ) ) {
				$hidden[ $receipt_thread ] = array_map( 'intval', get_posts( array(
					'post_type' => 'bo_message', 'post_status' => 'private', 'post_parent' => $receipt_thread,
					'fields' => 'ids', 'posts_per_page' => -1, 'meta_key' => '_bo_message_hidden_by', 'meta_value' => get_current_user_id(),
				) ) );
			}
			if ( ! isset( $reactions[ $receipt_thread ] ) ) {
				$reactions[ $receipt_thread ] = array();
				$reacted = get_posts( array(
					'post_type' => 'bo_message', 'post_status' => 'private', 'post_parent' => $receipt_thread,
					'fields' => 'ids', 'posts_per_page' => -1, 'meta_key' => '_bo_message_reactions',
				) );
				update_meta_cache( 'post', $reacted );
				foreach ( array_diff( $reacted, $deleted[ $receipt_thread ], $hidden[ $receipt_thread ] ) as $id ) {
					$reactions[ $receipt_thread ][ $id ] = bakery_ordering_messages_reactions( $id );
				}
			}

			if ( ! isset( $edits[ $receipt_thread ] ) && $receipt_thread === absint( bakery_ordering_customer_input( $_POST, $field ) ) ) {
				$edits[ $receipt_thread ] = array();
				$edited = get_posts( array(
					'post_type' => 'bo_message', 'post_status' => 'private', 'post_parent' => $receipt_thread,
					'fields' => 'ids', 'posts_per_page' => -1, 'meta_key' => '_bo_message_edit',
				) );
				$edited = array_diff( $edited, $deleted[ $receipt_thread ], $hidden[ $receipt_thread ] );
				update_meta_cache( 'post', $edited );
				foreach ( $edited as $id ) {
					$edits[ $receipt_thread ][ $id ] = bakery_ordering_messages_edit_payload( $id );
				}
			}

			$reader = $manager ? 'customer' : 'manager';
			$receipts[ $receipt_thread ] = (int) get_post_meta( $receipt_thread, '_bo_' . $reader . '_last_read_id', true );
		}
	}
	$threads = array();
	if ( $manager ) {
		foreach ( bakery_ordering_messages_threads()['ids'] as $id ) {
			if ( bakery_ordering_can_access_wholesale( bakery_ordering_messages_customer_for_thread( $id ) ) ) {
				$threads[] = bakery_ordering_messages_header( $id );
			}
		}
	}

	if ( $since >= $last ) {
		wp_send_json_success( array( 'changed' => false, 'last_id' => $last, 'unread' => $unread, 'receipts' => $receipts, 'deleted' => $deleted, 'hidden' => $hidden, 'reactions' => $reactions, 'edits' => $edits, 'threads' => $threads, 'revision' => $revision, 'typing' => $typing ) );
	}
	global $wpdb;
	$args = array( 'bo_message', 'private', $since, '_bo_sender_role', $manager ? 'customer' : 'manager' );
	$sql = "SELECT p.ID,p.post_parent FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id=p.ID WHERE p.post_type=%s AND p.post_status=%s AND p.ID>%d AND m.meta_key=%s AND m.meta_value=%s AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} d WHERE d.post_id=p.ID AND d.meta_key='_bo_message_deleted')";
	if ( ! $manager ) {
		$sql .= ' AND p.post_parent=%d';
		$args[] = bakery_ordering_messages_thread_id( get_current_user_id() );
	}
	$sql .= ' ORDER BY p.ID DESC LIMIT 100';
	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ) );
	$incoming = null;
	foreach ( $rows as $row ) {
		if ( ! $manager || bakery_ordering_can_access_wholesale( bakery_ordering_messages_customer_for_thread( $row->post_parent ) ) ) {
			$incoming = array( 'thread' => (int) $row->post_parent, 'message' => bakery_ordering_messages_payload( $row->ID, $manager ? 'manager' : 'customer' ) );
			break;
		}
	}
	$message_sql = "SELECT ID FROM {$wpdb->posts} WHERE post_type=%s AND post_status=%s AND ID>%d";
	$message_args = array( 'bo_message', 'private', $since );
	$requested_thread = $manager ? absint( bakery_ordering_customer_input( $_POST, 'thread_id' ) ) : bakery_ordering_messages_thread_id( get_current_user_id() );
	if ( $requested_thread ) {
		if ( $manager && ! bakery_ordering_messages_access( $requested_thread, 0, 'manager' ) ) {
			wp_send_json_error( array( 'message' => 'Conversation unavailable.' ), 403 );
		}
		$message_sql .= ' AND post_parent=%d';
		$message_args[] = $requested_thread;
	} elseif ( ! $manager ) {
		$message_sql .= ' AND post_parent=0';
	}
	$message_sql .= ' ORDER BY ID DESC LIMIT 100';
	$message_ids = $wpdb->get_col( $wpdb->prepare( $message_sql, $message_args ) );
	$messages = array_map( static function ( $id ) use ( $manager ) { return bakery_ordering_messages_payload( $id, $manager ? 'manager' : 'customer' ); }, array_reverse( $message_ids ) );
	wp_send_json_success( array( 'changed' => true, 'last_id' => $last, 'revision' => $revision, 'unread' => $unread, 'incoming' => $incoming, 'receipts' => $receipts, 'deleted' => $deleted, 'hidden' => $hidden, 'edits' => $edits, 'messages' => $messages, 'threads' => $threads, 'typing' => $typing ) );
}

foreach ( array( 'poll', 'thread', 'send', 'mark_read', 'customers', 'delete', 'react', 'edit' ) as $action ) {
	add_action( 'wp_ajax_bakery_ordering_messages_' . $action, 'bakery_ordering_messages_ajax_' . $action );
}

function bakery_ordering_message_send_post() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		wp_die( 'POST required.', '', array( 'response' => 405 ) );
	}
	check_admin_referer( 'bakery_ordering_message_send' );
	list( $customer, $role ) = bakery_ordering_messages_request_access();
	$order_ref = bakery_ordering_messages_requested_order_ref( $customer );
	$result = is_wp_error( $order_ref ) ? $order_ref : bakery_ordering_messages_save( $customer, $role, bakery_ordering_customer_input( $_POST, 'body' ), bakery_ordering_customer_input( $_POST, 'client_id' ), $_FILES['attachments'] ?? array(), absint( bakery_ordering_customer_input( $_POST, 'reply_to' ) ), $order_ref );
	$url = 'manager' === $role ? bakery_ordering_manager_url( 'manager-messages', array( 'customer' => $customer ) ) : bakery_ordering_dashboard_redirect_url( array( 'mode' => 'customer', 'view' => 'messages' ) );
	$notice = is_wp_error( $result ) ? $result->get_error_code() : 'sent';
	wp_safe_redirect( add_query_arg( 'message_notice', $notice, $url ), 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_message_send', 'bakery_ordering_message_send_post' );

function bakery_ordering_message_read_post() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		wp_die( 'POST required.', '', array( 'response' => 405 ) );
	}
	check_admin_referer( 'bakery_ordering_message_read' );
	list( $customer, $role ) = bakery_ordering_messages_request_access();
	bakery_ordering_messages_mark_read( $customer, $role, absint( bakery_ordering_customer_input( $_POST, 'last_read_id' ) ) );
	wp_safe_redirect( 'manager' === $role
		? bakery_ordering_manager_url( 'manager-messages', array( 'customer' => $customer ) )
		: bakery_ordering_dashboard_redirect_url( array( 'mode' => 'customer', 'view' => 'messages' ) ), 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_message_read', 'bakery_ordering_message_read_post' );
