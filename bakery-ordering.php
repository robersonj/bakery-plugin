<?php
/**
 * Plugin Name: Bakery Ordering
 * Description: A preliminary wholesale bakery dashboard. Ordering workflows are not yet implemented.
 * Version: 0.1.0
 * Text Domain: bakery-ordering
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/includes/customers.php';
require_once __DIR__ . '/includes/qbo-import.php';
require_once __DIR__ . '/includes/standing-order-settings.php';
require_once __DIR__ . '/includes/standing-orders.php';
require_once __DIR__ . '/includes/weekly-orders.php';
require_once __DIR__ . '/includes/standing-order-actions.php';
require_once __DIR__ . '/includes/standing-order-billing.php';
require_once __DIR__ . '/includes/standing-order-views.php';
require_once __DIR__ . '/includes/standing-order-management.php';
require_once __DIR__ . '/includes/manager.php';
require_once __DIR__ . '/includes/manager-activity.php';
require_once __DIR__ . '/includes/manager-incoming.php';
require_once __DIR__ . '/includes/manager-history.php';
require_once __DIR__ . '/includes/customer-notifications.php';
require_once __DIR__ . '/includes/messages.php';
require_once __DIR__ . '/includes/message-attachments.php';
require_once __DIR__ . '/includes/problem-reports.php';
require_once __DIR__ . '/includes/problem-photos.php';
require_once __DIR__ . '/includes/problem-resolutions.php';
require_once __DIR__ . '/includes/manager-refund.php';
require_once __DIR__ . '/includes/manager-planning.php';
require_once __DIR__ . '/includes/packing-pdf.php';
require_once __DIR__ . '/includes/manager-calendar.php';
require_once __DIR__ . '/includes/standing-order-fulfillment.php';
require_once __DIR__ . '/includes/customer-view.php';
require_once __DIR__ . '/includes/wholesale-checkout.php';
require_once __DIR__ . '/includes/customer-access.php';

function bakery_ordering_declare_woocommerce_compatibility() {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'bakery_ordering_declare_woocommerce_compatibility' );

function bakery_ordering_ajax_bulk_delete_products() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'You do not have permission to delete products.' ), 403 );
	}
	check_ajax_referer( 'bakery_ordering_bulk_delete_products', 'nonce' );
	$ids = isset( $_POST['product_ids'] ) && is_array( $_POST['product_ids'] ) ? array_values( array_unique( array_filter( array_map( 'absint', wp_unslash( $_POST['product_ids'] ) ) ) ) ) : array();
	if ( ! $ids ) {
		wp_send_json_error( array( 'message' => 'Select at least one product.' ), 400 );
	}
	$deleted = array();
	foreach ( $ids as $product_id ) {
		$product = get_post( $product_id );
		if ( ! $product || 'bo_product' !== $product->post_type ) {
			continue;
		}
		$woocommerce_id = absint( get_post_meta( $product_id, '_bo_woocommerce_product_id', true ) );
		if ( $woocommerce_id && function_exists( 'wc_get_product' ) ) {
			$woocommerce_product = wc_get_product( $woocommerce_id );
			if ( $woocommerce_product ) {
				$woocommerce_product->delete( true );
			}
		}
		wp_delete_post( $product_id, true );
		$deleted[] = $product_id;
	}
	wp_send_json_success( array( 'deleted' => $deleted ) );
}
add_action( 'wp_ajax_bakery_ordering_bulk_delete_products', 'bakery_ordering_ajax_bulk_delete_products' );

function bakery_ordering_ajax_add_bulk_option() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'You do not have permission to add options.' ), 403 );
	}
	if ( ! check_ajax_referer( 'bakery_ordering_add_bulk_option', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => 'Reload the page and try again.' ), 403 );
	}

	$type = isset( $_POST['type'] ) && is_string( $_POST['type'] ) ? wp_unslash( $_POST['type'] ) : '';
	$name = isset( $_POST['name'] ) && is_string( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
	$settings = array(
		'unit'        => 'bakery_ordering_custom_product_units',
		'packaged_by' => 'bakery_ordering_custom_packaging_types',
	);
	if ( 'category' !== $type && ! isset( $settings[ $type ] ) ) {
		wp_send_json_error( array( 'message' => 'Choose a valid option type.' ), 400 );
	}
	$limit = 'category' === $type ? 80 : 40;
	$length = function_exists( 'mb_strlen' ) ? mb_strlen( $name, 'UTF-8' ) : preg_match_all( '/./us', $name );
	if ( ! $length || $length > $limit ) {
		wp_send_json_error( array( 'message' => sprintf( 'Enter a name of up to %d characters.', $limit ) ), 400 );
	}

	if ( 'category' === $type ) {
		$term = wp_insert_term( $name, 'bo_product_category' );
		if ( is_wp_error( $term ) && 'term_exists' !== $term->get_error_code() ) {
			wp_send_json_error( array( 'message' => $term->get_error_message() ), 400 );
		}
		$term_id = is_wp_error( $term ) ? (int) $term->get_error_data() : (int) $term['term_id'];
		$category = get_term( $term_id, 'bo_product_category' );
		if ( ! $category || is_wp_error( $category ) ) {
			wp_send_json_error( array( 'message' => 'The category could not be loaded.' ), 500 );
		}
		wp_send_json_success( array( 'value' => (string) $term_id, 'label' => wp_specialchars_decode( $category->name, ENT_QUOTES ) ) );
	}

	$choices = 'unit' === $type ? bakery_ordering_product_units() : bakery_ordering_packaging_types();
	foreach ( $choices as $choice ) {
		if ( 0 === strcasecmp( $choice, $name ) ) {
			$name = $choice;
			break;
		}
	}
	if ( ! in_array( $name, $choices, true ) ) {
		$stored = get_option( $settings[ $type ], array() );
		$stored = is_array( $stored ) ? $stored : array();
		$stored[] = $name;
		if ( ! update_option( $settings[ $type ], $stored, false ) && ! in_array( $name, (array) get_option( $settings[ $type ] ), true ) ) {
			wp_send_json_error( array( 'message' => 'The option could not be saved.' ), 500 );
		}
	}
	wp_send_json_success( array( 'value' => $name, 'label' => wp_specialchars_decode( $name, ENT_QUOTES ) ) );
}
add_action( 'wp_ajax_bakery_ordering_add_bulk_option', 'bakery_ordering_ajax_add_bulk_option' );

function bakery_ordering_activate() {
	bakery_ordering_register_wholesale_role();
	bakery_ordering_schedule_catalog_update();
}
register_activation_hook( __FILE__, 'bakery_ordering_activate' );

function bakery_ordering_schedule_catalog_update() {
	if ( ! wp_next_scheduled( 'bakery_ordering_catalog_update' ) ) {
		wp_schedule_event( time(), 'hourly', 'bakery_ordering_catalog_update' );
	}
}

function bakery_ordering_deactivate() {
	wp_clear_scheduled_hook( 'bakery_ordering_catalog_update' );
	wp_clear_scheduled_hook( 'bakery_ordering_fulfill_standing_orders' );
}
register_deactivation_hook( __FILE__, 'bakery_ordering_deactivate' );

// Bootstrap the schedule and reconcile existing WooCommerce products on upgrade.
function bakery_ordering_upgrade_catalog() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	bakery_ordering_schedule_catalog_update();
	if ( function_exists( 'wc_get_product' ) && ! get_option( 'bakery_ordering_private_wholesale_synced' ) ) {
		bakery_ordering_update_catalog();
	}
}
add_action( 'admin_init', 'bakery_ordering_upgrade_catalog' );

function bakery_ordering_register_catalog_types() {
	register_post_type(
		'bo_product',
		array(
			'labels' => array( 'name' => 'Bakery Products', 'singular_name' => 'Bakery Product', 'add_new_item' => 'Add Bakery Product', 'edit_item' => 'Edit Bakery Product' ),
			'public' => false,
			'show_ui' => false,
			'show_in_rest' => false,
			'supports' => array( 'title', 'thumbnail' ),
			'capability_type' => 'post',
		)
	);
	register_taxonomy( 'bo_product_category', array( 'bo_product' ), array( 'labels' => array( 'name' => 'Bakery Product Categories', 'singular_name' => 'Bakery Product Category', 'search_items' => 'Search Product Categories', 'all_items' => 'Product Categories', 'edit_item' => 'Edit Product Category', 'add_new_item' => 'Add Product Category', 'new_item_name' => 'New Product Category Name' ), 'public' => false, 'show_ui' => false, 'show_in_rest' => false, 'hierarchical' => true, 'rewrite' => false, 'query_var' => false ) );
	register_post_type(
		'bo_price_group',
		array(
			'labels' => array( 'name' => 'Wholesale Price Groups', 'singular_name' => 'Wholesale Price Group' ),
			'public' => false,
			'show_ui' => false,
			'show_in_rest' => false,
			'supports' => array( 'title' ),
		)
	);
}
add_action( 'init', 'bakery_ordering_register_catalog_types' );
function bakery_ordering_woocommerce_product_type_column( $columns ) {
	$columns['bo_product_type'] = 'Type';
	return $columns;
}
add_filter( 'manage_edit-product_columns', 'bakery_ordering_woocommerce_product_type_column', 20 );

function bakery_ordering_woocommerce_product_type_column_content( $column, $post_id ) {
	if ( 'bo_product_type' !== $column ) {
		return;
	}
	$types = wp_get_object_terms( $post_id, 'pa_product_type', array( 'fields' => 'names' ) );
	if ( is_wp_error( $types ) || ! $types ) {
		$types = array( get_post_meta( $post_id, '_bo_product_type', true ) );
		$types = array_filter( $types );
		$types = array_map( 'ucfirst', $types );
	}
	echo esc_html( implode( ', ', $types ) );
}
add_action( 'manage_product_posts_custom_column', 'bakery_ordering_woocommerce_product_type_column_content', 10, 2 );


function bakery_ordering_price_groups() {
	return get_posts( array( 'post_type' => 'bo_price_group', 'post_status' => array( 'publish', 'draft' ), 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
}

function bakery_ordering_product_units() {
	$units = array( 'Each', 'Dozen', 'Pan', 'Loaf', 'Box', 'Case', 'Pound', 'Tray' );
	$custom = get_option( 'bakery_ordering_custom_product_units', array() );
	foreach ( is_array( $custom ) ? $custom : array() as $unit ) {
		if ( ! is_string( $unit ) ) {
			continue;
		}
		$unit = trim( sanitize_text_field( $unit ) );
		if ( '' === $unit ) {
			continue;
		}
		$exists = false;
		foreach ( $units as $existing ) {
			if ( 0 === strcasecmp( $existing, $unit ) ) {
				$exists = true;
				break;
			}
		}
		if ( ! $exists ) {
			$units[] = $unit;
		}
	}
	return $units;
}

function bakery_ordering_packaging_types() {
	$types = array( 'Box', 'Bag', 'Case', 'Pan', 'Tray' );
	$custom = get_option( 'bakery_ordering_custom_packaging_types', array() );
	foreach ( is_array( $custom ) ? $custom : array() as $type ) {
		if ( ! is_string( $type ) || '' === trim( $type ) ) {
			continue;
		}
		$type = sanitize_text_field( trim( $type ) );
		$exists = false;
		foreach ( $types as $existing ) {
			if ( 0 === strcasecmp( $existing, $type ) ) {
				$exists = true;
				break;
			}
		}
		if ( ! $exists ) {
			$types[] = $type;
		}
	}
	return $types;
}

function bakery_ordering_product_unit_suffix( $unit ) {
	$unit = strtolower( trim( sanitize_text_field( $unit ) ) );
	$suffixes = array(
		'each'  => 'ea',
		'dozen' => 'doz',
		'pound' => 'lb',
	);
	return isset( $suffixes[ $unit ] ) ? $suffixes[ $unit ] : $unit;
}

function bakery_ordering_product_order_rule( $unit, $order_increment, $unit_quantity, $packaged_by = '' ) {
	$unit = trim( sanitize_text_field( $unit ) );
	$unit = '' !== $unit ? $unit : 'Each';
	$packaged_by = trim( sanitize_text_field( $packaged_by ) );
	$order_increment = max( 1, absint( $order_increment ) );
	$unit_quantity = absint( $unit_quantity );
	$rule = 'Sold by ' . strtolower( $unit ) . '.';
	if ( 1 < $order_increment ) {
		return $rule . ' Ordered in multiples of ' . $order_increment . '.';
	}
	if ( $unit_quantity ) {
		if ( $packaged_by ) {
			return $rule . ' Packaged in ' . strtolower( $packaged_by ) . ' of ' . $unit_quantity . '.';
		}
		return $rule . ' ' . ucfirst( $unit ) . ' includes ' . $unit_quantity . ' ' . ( 1 === $unit_quantity ? 'piece.' : 'pieces.' );
	}
	return $rule;
}

function bakery_ordering_handle_product_image_upload( $product_id, $field = 'product_image' ) {
	if ( empty( $_FILES[ $field ]['name'] ) ) {
		return 0;
	}
	$file = $_FILES[ $field ];
	if ( UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
		return new WP_Error( 'bakery_ordering_image_upload', 'The product photo could not be uploaded.' );
	}
	if ( (int) $file['size'] > wp_max_upload_size() ) {
		return new WP_Error( 'bakery_ordering_image_size', 'The product photo exceeds the site upload limit.' );
	}
	$handle = fopen( $file['tmp_name'], 'rb' );
	$header = $handle ? fread( $handle, 12 ) : '';
	if ( $handle ) {
		fclose( $handle );
	}
	$extension = strtolower( pathinfo( sanitize_file_name( $file['name'] ), PATHINFO_EXTENSION ) );
	$mime = '';
	if ( in_array( $extension, array( 'jpg', 'jpeg', 'jpe' ), true ) && 0 === strncmp( $header, "\xFF\xD8\xFF", 3 ) ) {
		$mime = 'image/jpeg';
	} elseif ( 'png' === $extension && 0 === strncmp( $header, "\x89PNG\r\n\x1A\n", 8 ) ) {
		$mime = 'image/png';
	} elseif ( 'gif' === $extension && in_array( substr( $header, 0, 6 ), array( 'GIF87a', 'GIF89a' ), true ) ) {
		$mime = 'image/gif';
	} elseif ( 'webp' === $extension && 'RIFF' === substr( $header, 0, 4 ) && 'WEBP' === substr( $header, 8, 4 ) ) {
		$mime = 'image/webp';
	}
	if ( '' === $mime ) {
		return new WP_Error( 'bakery_ordering_image_type', 'Choose a valid JPG, PNG, WebP, or GIF image.' );
	}
	$uploads = wp_upload_dir();
	if ( ! empty( $uploads['error'] ) ) {
		return new WP_Error( 'bakery_ordering_upload_directory', $uploads['error'] );
	}
	$filename = wp_unique_filename( $uploads['path'], sanitize_file_name( $file['name'] ) );
	$destination = trailingslashit( $uploads['path'] ) . $filename;
	if ( ! move_uploaded_file( $file['tmp_name'], $destination ) ) {
		return new WP_Error( 'bakery_ordering_image_move', 'The product photo could not be stored.' );
	}
	$upload_url = trailingslashit( $uploads['url'] ) . rawurlencode( $filename );
	$attachment_id = wp_insert_attachment(
		array(
			'guid'           => $upload_url,
			'post_mime_type' => $mime,
			'post_status'    => 'inherit',
			'post_title'     => sanitize_text_field( pathinfo( $filename, PATHINFO_FILENAME ) ),
		),
		$destination,
		$product_id,
		true
	);
	if ( is_wp_error( $attachment_id ) ) {
		wp_delete_file( $destination );
	}
	return $attachment_id;
}

function bakery_ordering_clean_product_date( $value ) {
	$value = is_string( $value ) ? sanitize_text_field( $value ) : '';
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts ) || ! wp_checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1], $value ) ) {
		return '';
	}
	return $value;
}

function bakery_ordering_is_seasonal_product( $product_id ) {
	$flag = get_post_meta( $product_id, '_bo_product_seasonal', true );
	if ( '' !== $flag ) {
		return '1' === $flag;
	}
	$start = bakery_ordering_clean_product_date( get_post_meta( $product_id, '_bo_product_start_date', true ) );
	$end = bakery_ordering_clean_product_date( get_post_meta( $product_id, '_bo_product_end_date', true ) );
	return bakery_ordering_valid_seasonal_dates( $start, $end );
}

function bakery_ordering_valid_seasonal_dates( $start, $end ) {
	return '' !== $start && '' !== $end && $start <= $end;
}

function bakery_ordering_sync_woocommerce_categories( $catalog_product_id, $woocommerce_product_id ) {
	if ( ! taxonomy_exists( 'product_cat' ) || ! function_exists( 'wc_get_product' ) ) {
		return new WP_Error( 'bakery_ordering_woocommerce_categories_missing', 'WooCommerce product categories are unavailable.' );
	}
	$catalog_terms = wp_get_object_terms( $catalog_product_id, 'bo_product_category' );
	if ( is_wp_error( $catalog_terms ) ) {
		return $catalog_terms;
	}
	$woocommerce_term_ids = array();
	foreach ( $catalog_terms as $catalog_term ) {
		$term = term_exists( $catalog_term->name, 'product_cat' );
		$created_by_plugin = false;
		if ( ! $term ) {
			$term = wp_insert_term( $catalog_term->name, 'product_cat' );
			$created_by_plugin = ! is_wp_error( $term );
		}
		if ( is_wp_error( $term ) ) {
			if ( 'term_exists' === $term->get_error_code() ) {
				$term_id = absint( $term->get_error_data() );
			} else {
				return $term;
			}
		} else {
			$term_id = is_array( $term ) ? absint( $term['term_id'] ) : absint( $term );
			if ( $created_by_plugin && $term_id ) {
				update_term_meta( $term_id, '_bo_created_by_plugin', 1 );
			}
		}
		if ( $term_id ) {
			$woocommerce_term_ids[] = $term_id;
		}
	}
	$result = wp_set_object_terms( $woocommerce_product_id, $woocommerce_term_ids, 'product_cat', false );
	return is_wp_error( $result ) ? $result : true;
}

function bakery_ordering_sync_woocommerce_product_type( $catalog_product_id, $woocommerce_product_id ) {
	if ( ! function_exists( 'wc_get_attribute_taxonomies' ) || ! function_exists( 'wc_get_product' ) ) {
		return new WP_Error( 'bakery_ordering_woocommerce_attributes_missing', 'WooCommerce product attributes are unavailable.' );
	}
	$attribute_id = 0;
	foreach ( wc_get_attribute_taxonomies() as $attribute ) {
		if ( 'product_type' === $attribute->attribute_name ) {
			$attribute_id = absint( $attribute->attribute_id );
			break;
		}
	}
	if ( ! $attribute_id ) {
		$attribute_id = wc_create_attribute( array( 'name' => 'Product Type', 'slug' => 'product_type', 'type' => 'select', 'order_by' => 'menu_order', 'has_archives' => false ) );
		if ( is_wp_error( $attribute_id ) ) {
			return $attribute_id;
		}
		delete_transient( 'wc_attribute_taxonomies' );
	}
	$taxonomy = wc_attribute_taxonomy_name( 'product_type' );
	if ( ! taxonomy_exists( $taxonomy ) ) {
		return new WP_Error( 'bakery_ordering_product_type_taxonomy', 'WooCommerce product type attribute is not registered yet. Reload the catalog and save again.' );
	}
	foreach ( array( 'Retail', 'Wholesale' ) as $type_name ) {
		if ( ! term_exists( $type_name, $taxonomy ) ) {
			$created = wp_insert_term( $type_name, $taxonomy );
			if ( is_wp_error( $created ) && 'term_exists' !== $created->get_error_code() ) {
				return $created;
			}
		}
	}
	$type = get_post_meta( $catalog_product_id, '_bo_product_type', true );
	$type = 'retail' === $type ? 'Retail' : 'Wholesale';
	$result = wp_set_object_terms( $woocommerce_product_id, array( $type ), $taxonomy, false );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	$product = wc_get_product( $woocommerce_product_id );
	if ( ! $product ) {
		return new WP_Error( 'bakery_ordering_product_type_product_missing', 'The WooCommerce product could not be loaded.' );
	}
	$attribute = new WC_Product_Attribute();
	$attribute->set_id( $attribute_id );
	$attribute->set_name( $taxonomy );
	$attribute->set_options( array( get_term_by( 'name', $type, $taxonomy )->term_id ) );
	$attribute->set_visible( true );
	$attribute->set_variation( false );
	$product->set_attributes( array( $attribute ) );
	$product->save();
	return true;
}

function bakery_ordering_is_wholesale_product( $catalog_product_id ) {
	return 'retail' !== get_post_meta( $catalog_product_id, '_bo_product_type', true );
}

function bakery_ordering_woocommerce_status( $catalog_product ) {
	if ( 'publish' !== $catalog_product->post_status ) {
		return 'draft';
	}
	return bakery_ordering_is_wholesale_product( $catalog_product->ID ) ? 'private' : 'publish';
}

function bakery_ordering_retail_visibility( $visible, $product_id ) {
	$catalog_id = absint( get_post_meta( $product_id, '_bo_catalog_product_id', true ) );
	return $visible && ( ! $catalog_id || ! bakery_ordering_is_wholesale_product( $catalog_id ) );
}
add_filter( 'woocommerce_product_is_visible', 'bakery_ordering_retail_visibility', 10, 2 );

function bakery_ordering_exclude_wholesale_from_retail( $purchasable, $product ) {
	$product_id = $product->get_parent_id() ?: $product->get_id();
	$catalog_id = absint( get_post_meta( $product_id, '_bo_catalog_product_id', true ) );
	if ( ! $catalog_id || ! bakery_ordering_is_wholesale_product( $catalog_id ) ) {
		return $purchasable;
	}
	if ( ! bakery_ordering_can_access_wholesale( get_current_user_id() ) && ! current_user_can( 'manage_woocommerce' ) ) {
		return false;
	}
	$status = get_post_status( $product_id );
	return $product->exists() && in_array( $status, array( 'private', 'publish' ), true ) && '' !== $product->get_price();
}
add_filter( 'woocommerce_is_purchasable', 'bakery_ordering_exclude_wholesale_from_retail', 10, 2 );
add_filter( 'woocommerce_variation_is_purchasable', 'bakery_ordering_exclude_wholesale_from_retail', 10, 2 );

function bakery_ordering_is_linked_wholesale_wc_product( $wc_product_id ) {
	$wc_product_id = absint( $wc_product_id );
	if ( ! $wc_product_id ) {
		return false;
	}
	$parent_id = wp_get_post_parent_id( $wc_product_id );
	$base_id = $parent_id ? $parent_id : $wc_product_id;
	$catalog_id = absint( get_post_meta( $base_id, '_bo_catalog_product_id', true ) );
	if ( ! $catalog_id && $base_id !== $wc_product_id ) {
		$catalog_id = absint( get_post_meta( $wc_product_id, '_bo_catalog_product_id', true ) );
	}
	return $catalog_id > 0 && bakery_ordering_is_wholesale_product( $catalog_id );
}

function bakery_ordering_cart_type_flags() {
	$flags = array( 'wholesale' => false, 'retail' => false );
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return $flags;
	}
	foreach ( WC()->cart->get_cart() as $cart_item ) {
		if ( empty( $cart_item['quantity'] ) ) {
			continue;
		}
		$product_id = ! empty( $cart_item['product_id'] ) ? absint( $cart_item['product_id'] ) : 0;
		$variation_id = ! empty( $cart_item['variation_id'] ) ? absint( $cart_item['variation_id'] ) : 0;
		$is_wholesale = bakery_ordering_is_linked_wholesale_wc_product( $product_id )
			|| ( $variation_id && bakery_ordering_is_linked_wholesale_wc_product( $variation_id ) );
		if ( $is_wholesale ) {
			$flags['wholesale'] = true;
		} else {
			$flags['retail'] = true;
		}
	}
	return $flags;
}

function bakery_ordering_validate_add_to_cart( $passed, $product_id, $quantity = 1, $variation_id = 0 ) {
	if ( ! $passed || ! function_exists( 'WC' ) || ! WC()->cart ) {
		return $passed;
	}
	$adding_wholesale = bakery_ordering_is_linked_wholesale_wc_product( $product_id )
		|| ( $variation_id && bakery_ordering_is_linked_wholesale_wc_product( $variation_id ) );
	$flags = bakery_ordering_cart_type_flags();
	if ( $adding_wholesale && $flags['retail'] ) {
		if ( function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( __( 'Wholesale and retail items cannot be purchased in the same order. Complete or empty your retail cart before adding wholesale products.', 'bakery-ordering' ), 'error' );
		}
		return false;
	}
	if ( ! $adding_wholesale && $flags['wholesale'] ) {
		if ( function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( __( 'Wholesale and retail items cannot be purchased in the same order. Complete or empty your wholesale cart before adding retail products.', 'bakery-ordering' ), 'error' );
		}
		return false;
	}
	return $passed;
}
add_filter( 'woocommerce_add_to_cart_validation', 'bakery_ordering_validate_add_to_cart', 10, 4 );

function bakery_ordering_check_cart_items() {
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return;
	}
	$flags = bakery_ordering_cart_type_flags();
	if ( $flags['wholesale'] && $flags['retail'] ) {
		$mixed_message = __( 'Wholesale and retail items cannot be purchased in the same order. Remove either the wholesale or retail items to continue.', 'bakery-ordering' );
		if ( function_exists( 'wc_add_notice' ) && ( ! function_exists( 'wc_has_notice' ) || ! wc_has_notice( $mixed_message, 'error' ) ) ) {
			wc_add_notice( $mixed_message, 'error' );
		}
	}
	if ( $flags['wholesale'] && ! bakery_ordering_can_access_wholesale( get_current_user_id() ) && ! current_user_can( 'manage_woocommerce' ) ) {
		$access_message = __( 'Your account does not have active wholesale ordering access. Remove wholesale items from your cart to continue.', 'bakery-ordering' );
		if ( function_exists( 'wc_add_notice' ) && ( ! function_exists( 'wc_has_notice' ) || ! wc_has_notice( $access_message, 'error' ) ) ) {
			wc_add_notice( $access_message, 'error' );
		}
	}
}
add_action( 'woocommerce_check_cart_items', 'bakery_ordering_check_cart_items' );

function bakery_ordering_sync_woocommerce_product( $catalog_product_id ) {
	if ( ! function_exists( 'wc_get_product' ) || ! function_exists( 'wc_get_product_id_by_sku' ) ) {
		return new WP_Error( 'bakery_ordering_woocommerce_missing', 'WooCommerce must be active to save bakery products.' );
	}
	$catalog_product = get_post( $catalog_product_id );
	if ( ! $catalog_product || 'bo_product' !== $catalog_product->post_type ) {
		return new WP_Error( 'bakery_ordering_invalid_product', 'The bakery product could not be found.' );
	}
	$woocommerce_id = absint( get_post_meta( $catalog_product_id, '_bo_woocommerce_product_id', true ) );
	$woocommerce_product = $woocommerce_id ? wc_get_product( $woocommerce_id ) : false;
	if ( ! $woocommerce_product ) {
		$sku = (string) get_post_meta( $catalog_product_id, '_bo_sku', true );
		$sku_product_id = $sku ? wc_get_product_id_by_sku( $sku ) : 0;
		if ( $sku_product_id ) {
			$linked_catalog_id = absint( get_post_meta( $sku_product_id, '_bo_catalog_product_id', true ) );
			if ( ( $linked_catalog_id && $linked_catalog_id !== $catalog_product_id ) || ( ! $linked_catalog_id && bakery_ordering_is_wholesale_product( $catalog_product_id ) ) ) {
				return new WP_Error( 'bakery_ordering_sku_conflict', __( 'This SKU belongs to another WooCommerce product. Use a unique SKU for this bakery product.', 'bakery-ordering' ) );
			}
			$woocommerce_product = wc_get_product( $sku_product_id );
		}
	}
	$is_new = ! $woocommerce_product;
	if ( $is_new ) {
		$woocommerce_product = new WC_Product_Simple();
	}
	$woocommerce_product->set_name( $catalog_product->post_title );
	$woocommerce_product->set_description( $catalog_product->post_content );
	$woocommerce_product->set_status( bakery_ordering_woocommerce_status( $catalog_product ) );
	$sku = (string) get_post_meta( $catalog_product_id, '_bo_sku', true );
	if ( '' !== $sku ) {
		$woocommerce_product->set_sku( $sku );
	}
	$price = get_post_meta( $catalog_product_id, '_bo_base_price', true );
	$woocommerce_product->set_regular_price( '' !== $price && is_numeric( $price ) ? wc_format_decimal( $price ) : '' );
	$taxable = get_post_meta( $catalog_product_id, '_bo_taxable', true );
	if ( in_array( $taxable, array( 'yes', 'no' ), true ) ) {
		$woocommerce_product->set_tax_status( 'yes' === $taxable ? 'taxable' : 'none' );
	}
	$woocommerce_product->update_meta_data( '_bo_catalog_product_id', $catalog_product_id );
	$unit = get_post_meta( $catalog_product_id, '_bo_pack_label', true ) ?: get_post_meta( $catalog_product_id, '_bo_unit', true ) ?: 'Each';
	$increment = max( 1, absint( get_post_meta( $catalog_product_id, '_bo_pack_quantity', true ) ) );
	$woocommerce_product->update_meta_data( '_bo_selling_unit', sanitize_text_field( $unit ) );
	$woocommerce_product->update_meta_data( '_bo_order_increment', $increment );
	$woocommerce_product->update_meta_data( '_bo_group_prices', get_post_meta( $catalog_product_id, '_bo_group_prices', true ) );
	$image_id = get_post_thumbnail_id( $catalog_product_id );
	if ( $image_id ) {
		$woocommerce_product->set_image_id( $image_id );
	} else {
		$woocommerce_product->set_image_id( 0 );
	}
	$saved_id = $woocommerce_product->save();
	if ( ! $saved_id ) {
		return new WP_Error( 'bakery_ordering_woocommerce_save', 'WooCommerce could not save this product.' );
	}
	update_post_meta( $catalog_product_id, '_bo_woocommerce_product_id', $saved_id );
	$category_result = bakery_ordering_sync_woocommerce_categories( $catalog_product_id, $saved_id );
	if ( is_wp_error( $category_result ) ) { return $category_result; }
	$type_result = bakery_ordering_sync_woocommerce_product_type( $catalog_product_id, $saved_id );
	return is_wp_error( $type_result ) ? $type_result : $saved_id;
}

function bakery_ordering_sync_woocommerce_product_status( $catalog_product ) {
	$woocommerce_id = absint( get_post_meta( $catalog_product->ID, '_bo_woocommerce_product_id', true ) );
	$woocommerce_product = $woocommerce_id && function_exists( 'wc_get_product' ) ? wc_get_product( $woocommerce_id ) : false;
	if ( ! $woocommerce_product || 'trash' === $woocommerce_product->get_status() ) {
		return true;
	}
	$status = bakery_ordering_woocommerce_status( $catalog_product );
	if ( $status === $woocommerce_product->get_status() ) {
		return true;
	}
	$woocommerce_product->set_status( $status );
	return (bool) $woocommerce_product->save();
}

function bakery_ordering_update_catalog() {
	$success = true;
	foreach ( bakery_ordering_products() as $product ) {
		$product = bakery_ordering_update_product_schedule( $product );
		if ( is_wp_error( $product ) || ! bakery_ordering_sync_woocommerce_product_status( $product ) ) {
			$success = false;
		}
	}
	if ( $success && function_exists( 'wc_get_product' ) ) {
		update_option( 'bakery_ordering_private_wholesale_synced', true, false );
	}
}
add_action( 'bakery_ordering_catalog_update', 'bakery_ordering_update_catalog' );

function bakery_ordering_update_product_schedule( $product ) {
	$today = current_time( 'Y-m-d' );
	$start_date = bakery_ordering_clean_product_date( get_post_meta( $product->ID, '_bo_product_start_date', true ) );
	$end_date = bakery_ordering_clean_product_date( get_post_meta( $product->ID, '_bo_product_end_date', true ) );
	$inactive_reason = sanitize_key( (string) get_post_meta( $product->ID, '_bo_inactive_reason', true ) );
	$new_status = $product->post_status;
	$new_reason = $inactive_reason;

	if ( $end_date && $end_date < $today ) {
		$new_status = 'draft';
		$new_reason = 'expired';
	} elseif ( $start_date && $start_date > $today ) {
		$new_status = 'draft';
		$new_reason = 'scheduled';
	} elseif ( 'draft' === $product->post_status && in_array( $inactive_reason, array( 'expired', 'scheduled' ), true ) ) {
		$new_status = 'publish';
		$new_reason = '';
	}

	if ( $new_status !== $product->post_status ) {
		$result = wp_update_post( array( 'ID' => $product->ID, 'post_status' => $new_status ), true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$product = get_post( $product->ID );
		if ( 'publish' === $new_status && 'scheduled' === $inactive_reason
			&& '1' === get_post_meta( $product->ID, '_bo_product_schedule_recurring', true ) ) {
			bakery_ordering_record_weekly_product_reactivation( $product->ID );
		}
	}
	if ( $new_reason !== $inactive_reason ) {
		if ( $new_reason ) {
			update_post_meta( $product->ID, '_bo_inactive_reason', $new_reason );
		} else {
			delete_post_meta( $product->ID, '_bo_inactive_reason' );
		}
	}
	return $product;
}

function bakery_ordering_products() {
	$products = get_posts( array( 'post_type' => 'bo_product', 'post_status' => array( 'publish', 'draft' ), 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
	usort(
		$products,
		static function ( $first, $second ) {
			if ( $first->post_status !== $second->post_status ) {
				return 'publish' === $first->post_status ? -1 : 1;
			}
			return strcasecmp( $first->post_title, $second->post_title );
		}
	);
	return $products;
}

function bakery_ordering_weekdays() {
	return array(
		'monday'    => 'Monday',
		'tuesday'   => 'Tuesday',
		'wednesday' => 'Wednesday',
		'thursday'  => 'Thursday',
		'friday'    => 'Friday',
		'saturday'  => 'Saturday',
		'sunday'    => 'Sunday',
	);
}

function bakery_ordering_clean_weekdays( $input ) {
	$weekdays = bakery_ordering_weekdays();
	$selected = array();
	foreach ( is_array( $input ) ? $input : array() as $day ) {
		if ( ! is_string( $day ) ) {
			continue;
		}
		$day = sanitize_key( $day );
		if ( isset( $weekdays[ $day ] ) ) {
			$selected[] = $day;
		}
	}
	return array_values( array_unique( $selected ) );
}

function bakery_ordering_weekday_summary( $selected ) {
	$weekdays = bakery_ordering_weekdays();
	$selected = bakery_ordering_clean_weekdays( $selected );
	if ( count( $selected ) === count( $weekdays ) ) {
		return 'Available every day';
	}
	if ( empty( $selected ) ) {
		return 'No weekdays selected';
	}
	$labels = array();
	foreach ( $selected as $day ) {
		$labels[] = $weekdays[ $day ];
	}
	return 'Available ' . implode( ', ', $labels );
}

function bakery_ordering_holidays() {
	return array(
		'new_years_day'          => array( 'name' => 'New Year’s Day', 'rule' => 'January 1' ),
		'martin_luther_king_day'  => array( 'name' => 'Martin Luther King Jr. Day', 'rule' => 'Third Monday in January' ),
		'presidents_day'          => array( 'name' => 'Presidents’ Day', 'rule' => 'Third Monday in February' ),
		'good_friday'             => array( 'name' => 'Good Friday', 'rule' => 'Friday before Easter' ),
		'easter_sunday'           => array( 'name' => 'Easter Sunday', 'rule' => 'Date changes each year' ),
		'mothers_day'             => array( 'name' => 'Mother’s Day', 'rule' => 'Second Sunday in May' ),
		'memorial_day'            => array( 'name' => 'Memorial Day', 'rule' => 'Last Monday in May' ),
		'fathers_day'             => array( 'name' => 'Father’s Day', 'rule' => 'Third Sunday in June' ),
		'juneteenth'              => array( 'name' => 'Juneteenth', 'rule' => 'June 19' ),
		'independence_day'        => array( 'name' => 'Independence Day', 'rule' => 'July 4' ),
		'labor_day'               => array( 'name' => 'Labor Day', 'rule' => 'First Monday in September' ),
		'indigenous_peoples_day'  => array( 'name' => 'Indigenous Peoples’ Day', 'rule' => 'Second Monday in October' ),
		'veterans_day'            => array( 'name' => 'Veterans Day', 'rule' => 'November 11' ),
		'thanksgiving'            => array( 'name' => 'Thanksgiving', 'rule' => 'Fourth Thursday in November' ),
		'christmas_eve'           => array( 'name' => 'Christmas Eve', 'rule' => 'December 24' ),
		'christmas_day'           => array( 'name' => 'Christmas Day', 'rule' => 'December 25' ),
		'new_years_eve'           => array( 'name' => 'New Year’s Eve', 'rule' => 'December 31' ),
	);
}

function bakery_ordering_nth_weekday_date( $year, $month, $weekday, $occurrence ) {
	$date = new DateTimeImmutable( sprintf( '%04d-%02d-01', $year, $month ), wp_timezone() );
	$offset = ( ( $weekday - (int) $date->format( 'N' ) ) + 7 ) % 7;
	return $date->modify( '+' . ( $offset + ( 7 * ( $occurrence - 1 ) ) ) . ' days' )->format( 'Y-m-d' );
}

function bakery_ordering_easter_date( $year ) {
	$a = $year % 19;
	$b = intdiv( $year, 100 );
	$c = $year % 100;
	$d = intdiv( $b, 4 );
	$e = $b % 4;
	$f = intdiv( $b + 8, 25 );
	$g = intdiv( $b - $f + 1, 3 );
	$h = ( 19 * $a + $b - $d - $g + 15 ) % 30;
	$i = intdiv( $c, 4 );
	$k = $c % 4;
	$l = ( 32 + ( 2 * $e ) + ( 2 * $i ) - $h - $k ) % 7;
	$m = intdiv( $a + ( 11 * $h ) + ( 22 * $l ), 451 );
	$value = $h + $l - ( 7 * $m ) + 114;
	$month = intdiv( $value, 31 );
	$day = ( $value % 31 ) + 1;
	return new DateTimeImmutable( sprintf( '%04d-%02d-%02d', $year, $month, $day ), wp_timezone() );
}

function bakery_ordering_clean_holidays( $input ) {
	$selected = array();
	$valid_holidays = bakery_ordering_holidays();
	foreach ( is_array( $input ) ? $input : array() as $holiday ) {
		if ( ! is_string( $holiday ) ) {
			continue;
		}
		$holiday = sanitize_key( $holiday );
		if ( isset( $valid_holidays[ $holiday ] ) ) {
			$selected[] = $holiday;
		}
	}
	return array_values( array_unique( $selected ) );
}

function bakery_ordering_format_calendar_date( $date ) {
	$date_object = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
	return $date_object ? wp_date( get_option( 'date_format' ), $date_object->getTimestamp(), wp_timezone() ) : $date;
}

function bakery_ordering_format_short_calendar_date( $date ) {
	$date_object = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
	return $date_object ? wp_date( 'M j, Y', $date_object->getTimestamp(), wp_timezone() ) : $date;
}

function bakery_ordering_holiday_dates( $year ) {
	$year = absint( $year );
	$dates = array(
		'new_years_day'   => sprintf( '%04d-01-01', $year ),
		'juneteenth'      => sprintf( '%04d-06-19', $year ),
		'independence_day'=> sprintf( '%04d-07-04', $year ),
		'veterans_day'    => sprintf( '%04d-11-11', $year ),
		'christmas_eve'   => sprintf( '%04d-12-24', $year ),
		'christmas_day'   => sprintf( '%04d-12-25', $year ),
		'new_years_eve'   => sprintf( '%04d-12-31', $year ),
		'martin_luther_king_day' => bakery_ordering_nth_weekday_date( $year, 1, 1, 3 ),
		'presidents_day'         => bakery_ordering_nth_weekday_date( $year, 2, 1, 3 ),
		'memorial_day'           => ( new DateTimeImmutable( sprintf( '%04d-05-01', $year ), wp_timezone() ) )->modify( 'last monday of May' )->format( 'Y-m-d' ),
		'mothers_day'            => bakery_ordering_nth_weekday_date( $year, 5, 7, 2 ),
		'fathers_day'            => bakery_ordering_nth_weekday_date( $year, 6, 7, 3 ),
		'labor_day'              => bakery_ordering_nth_weekday_date( $year, 9, 1, 1 ),
		'indigenous_peoples_day' => bakery_ordering_nth_weekday_date( $year, 10, 1, 2 ),
		'thanksgiving'           => bakery_ordering_nth_weekday_date( $year, 11, 4, 4 ),
	);
	$easter = bakery_ordering_easter_date( $year );
	$dates['easter_sunday'] = $easter->format( 'Y-m-d' );
	$dates['good_friday'] = $easter->modify( '-2 days' )->format( 'Y-m-d' );
	return $dates;
}

function bakery_ordering_global_availability() {
	$settings = get_option( 'bakery_ordering_global_availability', array() );
	$settings = is_array( $settings ) ? $settings : array();
	$blocked_dates = isset( $settings['blocked_dates'] ) && is_array( $settings['blocked_dates'] ) ? $settings['blocked_dates'] : array();
	$clean_dates = array();
	foreach ( $blocked_dates as $date => $note ) {
		if ( ! is_string( $date ) || ! is_scalar( $note ) ) {
			continue;
		}
		$date = sanitize_text_field( $date );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$clean_dates[ $date ] = sanitize_text_field( $note );
		}
	}
	ksort( $clean_dates );
	return array(
		'closed_weekdays' => bakery_ordering_clean_weekdays( isset( $settings['closed_weekdays'] ) ? $settings['closed_weekdays'] : array() ),
		'closed_holidays' => bakery_ordering_clean_holidays( isset( $settings['closed_holidays'] ) ? $settings['closed_holidays'] : array() ),
		'blocked_dates'   => $clean_dates,
	);
}

function bakery_ordering_dashboard_redirect_url( $args = array() ) {
	$mode = isset( $_POST['bakery_ordering_mode'] ) && 'customer' === sanitize_key( wp_unslash( $_POST['bakery_ordering_mode'] ) ) ? 'customer' : ( isset( $_GET['mode'] ) && 'customer' === sanitize_key( wp_unslash( $_GET['mode'] ) ) ? 'customer' : 'admin' );
	return add_query_arg( array_merge( array( 'bakery_dashboard' => '1', 'mode' => $mode ), $args ), home_url( '/' ) );
}

function bakery_ordering_handle_catalog_actions() {
	if ( empty( $_POST['bakery_ordering_action'] ) ) {
		return;
	}
	if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to manage the bakery catalog.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to manage the bakery catalog.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	$action = sanitize_key( wp_unslash( $_POST['bakery_ordering_action'] ) );
	check_admin_referer( 'bakery_ordering_catalog_' . $action );

	if ( 'recategorize_qbo_products' === $action ) {
		$preview_value = $_POST['qbo_recategory_preview'] ?? '1';
		$preview_only = ! is_string( $preview_value ) || '0' !== $preview_value;
		$results = bakery_ordering_qbo_recategorize_products( $preview_only );
		set_transient( bakery_ordering_qbo_recategory_results_key(), $results, 30 * MINUTE_IN_SECONDS );
		wp_safe_redirect( bakery_ordering_dashboard_redirect_url( array( 'view' => 'products', 'qbo_recategory_results' => '1' ) ) );
		exit;
	}

	if ( 'import_qbo_products' === $action ) {
		$file = $_FILES['qbo_products_file'] ?? array();
		$redirect = array( 'view' => 'products' );
		if ( UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || ! is_string( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ||
			'csv' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) || $file['size'] > 512 * 1024 ) {
			$redirect['error'] = 'qbo_file';
		} else {
			$handle = fopen( $file['tmp_name'], 'r' );
			if ( ! $handle ) {
				$redirect['error'] = 'qbo_file';
			} else {
				$preview = '1' === ( $_POST['qbo_preview'] ?? '' );
				$results = bakery_ordering_qbo_import_csv( $handle, $preview );
				if ( $preview && ! is_wp_error( $results ) ) {
					rewind( $handle );
					$results['csv'] = stream_get_contents( $handle );
					$results['token'] = wp_generate_uuid4();
				}
				fclose( $handle );
				if ( is_wp_error( $results ) ) {
					$redirect['error'] = $results->get_error_code();
				} else {
					set_transient( bakery_ordering_qbo_import_results_key(), $results, ( $preview ? 30 : 5 ) * MINUTE_IN_SECONDS );
					$redirect['qbo_results'] = '1';
				}
			}
		}
		wp_safe_redirect( bakery_ordering_dashboard_redirect_url( $redirect ) );
		exit;
	}

	if ( 'apply_qbo_preview' === $action ) {
		$key = bakery_ordering_qbo_import_results_key();
		$preview = get_transient( $key );
		$token = $_POST['qbo_preview_token'] ?? '';
		$redirect = array( 'view' => 'products' );
		if ( empty( $preview['token'] ) || ! is_string( $token ) || ! hash_equals( $preview['token'], wp_unslash( $token ) ) ) {
			$redirect['error'] = 'qbo_preview_expired';
		} else {
			$edits = bakery_ordering_qbo_preview_edits( $preview['rows'], $_POST['qbo_edits'] ?? null );
			if ( is_wp_error( $edits ) ) {
				$redirect['error'] = $edits->get_error_code();
				$redirect['qbo_results'] = '1';
			} else {
				$handle = fopen( 'php://temp', 'w+' );
				fwrite( $handle, $preview['csv'] );
				rewind( $handle );
				if ( delete_transient( $key ) ) {
					$results = bakery_ordering_qbo_import_csv( $handle, false, $edits );
					if ( is_wp_error( $results ) ) {
						$redirect['error'] = $results->get_error_code();
					} else {
						set_transient( $key, $results, 5 * MINUTE_IN_SECONDS );
						$redirect['qbo_results'] = '1';
					}
				} else {
					$redirect['error'] = 'qbo_preview_expired';
				}
				fclose( $handle );
			}
		}
		wp_safe_redirect( bakery_ordering_dashboard_redirect_url( $redirect ) );
		exit;
	}

	if ( 'assign_product_category' === $action ) {
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$product = get_post( $product_id );
		if ( ! $product || 'bo_product' !== $product->post_type ) {
			wp_die( esc_html__( 'Invalid product.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
		}
		$term_id = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
		$new_name = isset( $_POST['new_category_name'] ) ? sanitize_text_field( wp_unslash( $_POST['new_category_name'] ) ) : '';
		if ( '' !== $new_name ) {
			$existing_term = get_term_by( 'name', $new_name, 'bo_product_category' );
			if ( $existing_term ) {
				$term_id = (int) $existing_term->term_id;
			} else {
				$created_term = wp_insert_term( $new_name, 'bo_product_category' );
				if ( is_wp_error( $created_term ) ) {
					if ( 'term_exists' !== $created_term->get_error_code() ) {
						wp_die( esc_html( $created_term->get_error_message() ) );
					}
					$term_id = absint( $created_term->get_error_data() );
				} else {
					$term_id = (int) $created_term['term_id'];
				}
			}
		}
		$term = $term_id ? get_term( $term_id, 'bo_product_category' ) : null;
		if ( $term && ! is_wp_error( $term ) ) {
			$result = wp_add_object_terms( $product_id, $term_id, 'bo_product_category' );
			if ( is_wp_error( $result ) ) {
				wp_die( esc_html( $result->get_error_message() ) );
			}
		}
		wp_safe_redirect( bakery_ordering_dashboard_redirect_url( array( 'view' => 'products', 'updated' => '1' ) ) );
		exit;
	}

	if ( 'edit_product_category' === $action ) {
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$term_id = isset( $_POST['term_id'] ) ? absint( $_POST['term_id'] ) : 0;
		$product = get_post( $product_id );
		$term = $term_id ? get_term( $term_id, 'bo_product_category' ) : null;
		if ( ! $product || 'bo_product' !== $product->post_type || ! $term || is_wp_error( $term ) ) {
			wp_die( esc_html__( 'Invalid product category.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
		}
		$operation = isset( $_POST['category_operation'] ) ? sanitize_key( wp_unslash( $_POST['category_operation'] ) ) : '';
		if ( 'switch_category' === $operation ) {
			$new_term_id = isset( $_POST['new_category_id'] ) ? absint( $_POST['new_category_id'] ) : 0;
			$new_term = $new_term_id ? get_term( $new_term_id, 'bo_product_category' ) : null;
			if ( ! $new_term || is_wp_error( $new_term ) ) {
				wp_die( esc_html__( 'Invalid replacement category.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
			}
			$result = wp_set_object_terms( $product_id, array( $new_term_id ), 'bo_product_category', false );
			if ( is_wp_error( $result ) ) {
				wp_die( esc_html( $result->get_error_message() ) );
			}
		} elseif ( 'rename_category' === $operation ) {
			$new_name = isset( $_POST['category_name'] ) ? sanitize_text_field( wp_unslash( $_POST['category_name'] ) ) : '';
			if ( '' !== $new_name ) {
				$result = wp_update_term( $term_id, 'bo_product_category', array( 'name' => $new_name ) );
				if ( is_wp_error( $result ) ) {
					wp_die( esc_html( $result->get_error_message() ) );
				}
			}
		} elseif ( 'remove_from_product' === $operation ) {
			wp_remove_object_terms( $product_id, $term_id, 'bo_product_category' );
		}
		wp_safe_redirect( bakery_ordering_dashboard_redirect_url( array( 'view' => 'products', 'updated' => '1' ) ) );
		exit;
	}

	if ( 'save_product_schedule' === $action ) {
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$product = get_post( $product_id );
		if ( ! $product || 'bo_product' !== $product->post_type ) {
			wp_die( esc_html__( 'Invalid product.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
		}
		$previous_status = $product->post_status;
		$start_date = bakery_ordering_clean_product_date( isset( $_POST['product_start_date'] ) ? wp_unslash( $_POST['product_start_date'] ) : '' );
		$end_date = bakery_ordering_clean_product_date( isset( $_POST['product_end_date'] ) ? wp_unslash( $_POST['product_end_date'] ) : '' );
		$dated_season = $start_date && $end_date
			&& ( $start_date !== get_post_meta( $product_id, '_bo_product_start_date', true )
				|| $end_date !== get_post_meta( $product_id, '_bo_product_end_date', true ) );
		if ( ( $dated_season || '1' === get_post_meta( $product_id, '_bo_product_seasonal', true ) )
			&& ! bakery_ordering_valid_seasonal_dates( $start_date, $end_date ) ) {
			wp_die( esc_html__( 'Seasonal products need a start date and an end date on or after the start date.', 'bakery-ordering' ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		if ( $start_date ) {
			update_post_meta( $product_id, '_bo_product_start_date', $start_date );
		} else {
			delete_post_meta( $product_id, '_bo_product_start_date' );
		}
		if ( $end_date ) {
			update_post_meta( $product_id, '_bo_product_end_date', $end_date );
		} else {
			delete_post_meta( $product_id, '_bo_product_end_date' );
		}
		if ( $dated_season ) {
			update_post_meta( $product_id, '_bo_product_seasonal', '1' );
		}
		$status_action = isset( $_POST['product_status_action'] ) ? sanitize_key( wp_unslash( $_POST['product_status_action'] ) ) : '';
		$today = current_time( 'Y-m-d' );
		if ( 'active' === $status_action && $end_date && $end_date < $today ) {
			wp_safe_redirect( bakery_ordering_dashboard_redirect_url( array( 'view' => 'products', 'error' => 'expired_schedule' ) ) );
			exit;
		}
		if ( in_array( $status_action, array( 'active', 'inactive' ), true ) ) {
			$result = wp_update_post(
				array(
					'ID'          => $product_id,
					'post_status' => 'active' === $status_action ? 'publish' : 'draft',
				),
				true
			);
			if ( is_wp_error( $result ) ) {
				wp_die( esc_html( $result->get_error_message() ) );
			}
			if ( 'inactive' === $status_action ) {
				update_post_meta( $product_id, '_bo_inactive_reason', $start_date && $start_date > $today ? 'scheduled' : 'manual' );
			} else {
				delete_post_meta( $product_id, '_bo_inactive_reason' );
			}
		}
		$product = bakery_ordering_update_product_schedule( get_post( $product_id ) );
		if ( is_wp_error( $product ) ) {
			wp_die( esc_html( $product->get_error_message() ) );
		}
		if ( 'active' === $status_action && 'draft' === $previous_status && 'publish' === $product->post_status ) {
			bakery_ordering_record_weekly_product_reactivation( $product_id );
		}
		bakery_ordering_sync_woocommerce_product_status( $product );
		if ( $previous_status === $product->post_status ) {
			bakery_ordering_record_manager_event( 'Product updated', $product->post_title, bakery_ordering_dashboard_redirect_url( array( 'view' => 'products', 'edit_product' => $product_id ) ) );
		}
		wp_safe_redirect( bakery_ordering_dashboard_redirect_url( array( 'view' => 'products', 'updated' => '1' ) ) );
		exit;
	}


	if ( 'add_category' === $action ) {
		$name = isset( $_POST['category_name'] ) ? sanitize_text_field( wp_unslash( $_POST['category_name'] ) ) : '';
		if ( '' !== $name ) {
			$result = wp_insert_term( $name, 'bo_product_category' );
			if ( is_wp_error( $result ) && 'term_exists' !== $result->get_error_code() ) {
				wp_die( esc_html( $result->get_error_message() ) );
			}
			if ( ! is_wp_error( $result ) ) {
				bakery_ordering_record_manager_event( 'Product category created', $name, bakery_ordering_manager_url( 'categories' ) );
			}
		}
		wp_safe_redirect( bakery_ordering_dashboard_redirect_url( array( 'view' => 'categories', 'updated' => '1' ) ) );
		exit;
	}

	if ( 'delete_category' === $action ) {
		$term_id = isset( $_POST['term_id'] ) ? absint( $_POST['term_id'] ) : 0;
		if ( $term_id ) {
			$term = get_term( $term_id, 'bo_product_category' );
			$deleted = wp_delete_term( $term_id, 'bo_product_category' );
			if ( $term && ! is_wp_error( $term ) && $deleted && ! is_wp_error( $deleted ) ) {
				bakery_ordering_record_manager_event( 'Product category removed', $term->name, bakery_ordering_manager_url( 'categories' ) );
			}
		}
		wp_safe_redirect( bakery_ordering_dashboard_redirect_url( array( 'view' => 'categories', 'updated' => '1' ) ) );
		exit;
	}

	if ( 'save_group' === $action ) {
		$name = isset( $_POST['group_name'] ) ? sanitize_text_field( wp_unslash( $_POST['group_name'] ) ) : '';
		$group_id = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;
		if ( '' !== $name ) {
			$result = wp_insert_post( array( 'ID' => $group_id, 'post_type' => 'bo_price_group', 'post_status' => 'publish', 'post_title' => $name ), true );
			if ( is_wp_error( $result ) ) {
				wp_die( esc_html( $result->get_error_message() ) );
			}
			if ( ! empty( $_POST['group_description'] ) ) {
				update_post_meta( $result, '_bo_group_description', sanitize_textarea_field( wp_unslash( $_POST['group_description'] ) ) );
			}
			bakery_ordering_record_manager_event( $group_id ? 'Pricing group updated' : 'Pricing group created', $name, bakery_ordering_manager_url( 'groups' ) );
		}
		wp_safe_redirect( bakery_ordering_dashboard_redirect_url( array( 'view' => 'groups', 'updated' => '1' ) ) );
		exit;
	}

	if ( 'delete_group' === $action ) {
		$group_id = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;
		$group = get_post( $group_id );
		if ( $group && 'bo_price_group' === $group->post_type ) {
			foreach ( get_posts( array( 'post_type' => 'bo_product', 'post_status' => array( 'publish', 'draft' ), 'numberposts' => -1, 'fields' => 'ids' ) ) as $product_id ) {
				$prices = get_post_meta( $product_id, '_bo_group_prices', true );
				if ( is_array( $prices ) && isset( $prices[ $group_id ] ) ) {
					unset( $prices[ $group_id ] );
					update_post_meta( $product_id, '_bo_group_prices', $prices );
				}
			}
			foreach ( get_posts( array( 'post_type' => 'bo_product', 'post_status' => array( 'publish', 'draft' ), 'numberposts' => -1, 'fields' => 'ids' ) ) as $product_id ) {
				bakery_ordering_sync_woocommerce_product( $product_id );
			}
			if ( wp_delete_post( $group_id, true ) ) {
				bakery_ordering_record_manager_event( 'Pricing group removed', $group->post_title, bakery_ordering_manager_url( 'groups' ) );
			}
		}
		wp_safe_redirect( bakery_ordering_dashboard_redirect_url( array( 'view' => 'groups', 'updated' => '1' ) ) );
		exit;
	}

	if ( 'bulk_update_products' === $action ) {
		$rows = isset( $_POST['products'] ) && is_array( $_POST['products'] ) ? wp_unslash( $_POST['products'] ) : array();
		$delete_ids = isset( $_POST['delete_products'] ) && is_array( $_POST['delete_products'] ) ? array_unique( array_map( 'absint', wp_unslash( $_POST['delete_products'] ) ) ) : array();
		$photo_fields = array();
		foreach ( $_FILES as $field => $file ) {
			if ( preg_match( '/^product_image_([1-9][0-9]*)$/D', $field, $match ) && ! empty( $file['name'] ) ) {
				$photo_fields[ (int) $match[1] ] = $field;
			}
		}
		if ( absint( $_POST['bulk_photo_count'] ?? 0 ) > count( $photo_fields ) ) {
			wp_safe_redirect( bakery_ordering_dashboard_redirect_url( array( 'view' => 'products', 'error' => 'bulk_photo_limit' ) ) );
			exit;
		}
		$sync_ids = array();
		$photo_failed = false;
		$units = bakery_ordering_product_units();
		$packaging_types = bakery_ordering_packaging_types();
		foreach ( $rows as $product_id => $row ) {
			$product_id = absint( $product_id );
			$product = get_post( $product_id );
			if ( ! $product || 'bo_product' !== $product->post_type || ! is_array( $row ) ) {
				continue;
			}
			if ( in_array( $product_id, $delete_ids, true ) ) {
				continue;
			}
			$name = sanitize_text_field( $row['name'] ?? '' );
			$price = trim( (string) ( $row['price'] ?? '' ) );
			$unit = sanitize_text_field( $row['unit'] ?? '' );
			$increment = absint( $row['increment'] ?? 0 );
			$unit_quantity = trim( (string) ( $row['unit_quantity'] ?? '' ) );
			$packaged_by = sanitize_text_field( $row['packaged_by'] ?? '' );
			$category_id = absint( $row['category'] ?? 0 );
			if ( '' === $name || ( '' !== $price && ( ! is_numeric( $price ) || (float) $price < 0 ) ) || ! in_array( strtolower( $unit ), array_map( 'strtolower', $units ), true ) || 0 === $increment || ( '' !== $unit_quantity && ( ! ctype_digit( $unit_quantity ) || (int) $unit_quantity < 1 ) ) || ( '' !== $packaged_by && ! in_array( strtolower( $packaged_by ), array_map( 'strtolower', $packaging_types ), true ) ) ) {
				continue;
			}
			$term = $category_id ? get_term( $category_id, 'bo_product_category' ) : null;
			if ( $category_id && ( ! $term || is_wp_error( $term ) ) ) {
				continue;
			}
			$unit = current( array_filter( $units, static function ( $option ) use ( $unit ) { return 0 === strcasecmp( $option, $unit ); } ) );
			$packaged_by = '' === $packaged_by ? '' : current( array_filter( $packaging_types, static function ( $option ) use ( $packaged_by ) { return 0 === strcasecmp( $option, $packaged_by ); } ) );
			wp_update_post( array( 'ID' => $product_id, 'post_title' => $name ) );
			update_post_meta( $product_id, '_bo_base_price', '' === $price ? '' : number_format( (float) $price, 2, '.', '' ) );
			update_post_meta( $product_id, '_bo_pack_label', $unit );
			update_post_meta( $product_id, '_bo_unit', $unit );
			update_post_meta( $product_id, '_bo_pack_quantity', $increment );
			if ( '' === $unit_quantity ) { delete_post_meta( $product_id, '_bo_unit_quantity' ); } else { update_post_meta( $product_id, '_bo_unit_quantity', absint( $unit_quantity ) ); }
			if ( '' === $packaged_by ) { delete_post_meta( $product_id, '_bo_packaged_by' ); } else { update_post_meta( $product_id, '_bo_packaged_by', $packaged_by ); }
			wp_set_object_terms( $product_id, $category_id ? array( $category_id ) : array(), 'bo_product_category', false );
			$sync_ids[ $product_id ] = true;
		}
		foreach ( $photo_fields as $product_id => $field ) {
			$product = get_post( $product_id );
			if ( ! $product || 'bo_product' !== $product->post_type || in_array( $product_id, $delete_ids, true ) ) {
				continue;
			}
			$attachment_id = bakery_ordering_handle_product_image_upload( $product_id, $field );
			if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
				$photo_failed = true;
				continue;
			}
			update_post_meta( $product_id, '_thumbnail_id', $attachment_id );
			$sync_ids[ $product_id ] = true;
		}
		foreach ( array_keys( $sync_ids ) as $product_id ) {
			$synced = bakery_ordering_sync_woocommerce_product( $product_id );
			if ( isset( $photo_fields[ $product_id ] ) && is_wp_error( $synced ) ) {
				$photo_failed = true;
			}
		}
		foreach ( $delete_ids as $product_id ) {
			$product = get_post( $product_id );
			if ( ! $product || 'bo_product' !== $product->post_type ) { continue; }
			$woocommerce_id = absint( get_post_meta( $product_id, '_bo_woocommerce_product_id', true ) );
			if ( $woocommerce_id && function_exists( 'wc_get_product' ) ) {
				$woocommerce_product = wc_get_product( $woocommerce_id );
				if ( $woocommerce_product ) { $woocommerce_product->delete( true ); }
			}
			wp_delete_post( $product_id, true );
		}
		wp_safe_redirect( bakery_ordering_dashboard_redirect_url( array( 'view' => 'products', $photo_failed ? 'error' : 'updated' => $photo_failed ? 'bulk_photo_failed' : '1' ) ) );
		exit;
	}

	if ( 'delete_product' === $action ) {
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$product = get_post( $product_id );
		if ( $product && 'bo_product' === $product->post_type ) {
			$woocommerce_id = absint( get_post_meta( $product_id, '_bo_woocommerce_product_id', true ) );
			if ( $woocommerce_id && function_exists( 'wc_get_product' ) ) {
				$woocommerce_product = wc_get_product( $woocommerce_id );
				if ( $woocommerce_product ) {
					$woocommerce_product->delete( true );
				}
			}
			wp_delete_post( $product_id, true );
		}
		wp_safe_redirect( bakery_ordering_dashboard_redirect_url( array( 'view' => 'products', 'updated' => '1' ) ) );
		exit;
	}

	if ( 'save_availability' === $action ) {
		$settings = bakery_ordering_global_availability();
		$previous_settings = $settings;
		$settings['closed_weekdays'] = bakery_ordering_clean_weekdays( isset( $_POST['closed_weekdays'] ) ? wp_unslash( $_POST['closed_weekdays'] ) : array() );
		$holiday_input = isset( $_POST['closed_holidays'] ) && is_array( $_POST['closed_holidays'] ) ? wp_unslash( $_POST['closed_holidays'] ) : array();
		$settings['closed_holidays'] = bakery_ordering_clean_holidays( $holiday_input );
		$remove_dates = isset( $_POST['remove_blocked_dates'] ) && is_array( $_POST['remove_blocked_dates'] ) ? wp_unslash( $_POST['remove_blocked_dates'] ) : array();
		foreach ( $remove_dates as $date ) {
			if ( is_string( $date ) ) {
				unset( $settings['blocked_dates'][ sanitize_text_field( $date ) ] );
			}
		}
		$date_error = false;
		$date_input = isset( $_POST['blocked_date'] ) ? wp_unslash( $_POST['blocked_date'] ) : '';
		$date = is_string( $date_input ) ? sanitize_text_field( $date_input ) : '';
		if ( '' !== $date ) {
			$date_parts = array();
			if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $date_parts ) && wp_checkdate( (int) $date_parts[2], (int) $date_parts[3], (int) $date_parts[1], $date ) ) {
				$note = isset( $_POST['blocked_date_note'] ) ? wp_unslash( $_POST['blocked_date_note'] ) : '';
				$settings['blocked_dates'][ $date ] = is_string( $note ) ? sanitize_text_field( $note ) : '';
			} else {
				$date_error = true;
			}
		}
		update_option( 'bakery_ordering_global_availability', $settings, false );
		if ( $settings !== $previous_settings ) {
			bakery_ordering_record_manager_event( 'Availability settings updated', 'Bakery availability', bakery_ordering_manager_url( 'availability' ) );
		}
		$status_key = $date_error ? 'error' : 'updated';
		$redirect = bakery_ordering_dashboard_redirect_url( array( 'view' => 'availability', $status_key => '1' ) );
		wp_safe_redirect( $redirect );
		exit;
	}

	if ( 'save_product' === $action ) {
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			wp_die( esc_html__( 'WooCommerce must be active before saving bakery products.', 'bakery-ordering' ), '', array( 'response' => 503 ) );
		}
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$existing = $product_id ? get_post( $product_id ) : null;
		if ( $existing && 'bo_product' !== $existing->post_type ) {
			wp_die( esc_html__( 'Invalid product.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
		}
		$name = isset( $_POST['product_name'] ) ? sanitize_text_field( wp_unslash( $_POST['product_name'] ) ) : '';
		if ( '' === $name ) {
			wp_safe_redirect( bakery_ordering_dashboard_redirect_url( array( 'view' => 'products', 'edit_product' => $product_id, 'error' => 'name' ) ) );
			exit;
		}
		$start_date = bakery_ordering_clean_product_date( isset( $_POST['product_start_date'] ) ? wp_unslash( $_POST['product_start_date'] ) : '' );
		$end_date = bakery_ordering_clean_product_date( isset( $_POST['product_end_date'] ) ? wp_unslash( $_POST['product_end_date'] ) : '' );
		$seasonal = '1' === bakery_ordering_customer_input( $_POST, 'product_seasonal' );
		if ( $seasonal && ! bakery_ordering_valid_seasonal_dates( $start_date, $end_date ) ) {
			wp_die( esc_html__( 'Seasonal products need a start date and an end date on or after the start date.', 'bakery-ordering' ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$product_status = $existing && 'draft' === $existing->post_status ? 'draft' : 'publish';
		$product_id = wp_insert_post( array( 'ID' => $product_id, 'post_type' => 'bo_product', 'post_status' => $product_status, 'post_title' => $name, 'post_content' => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '' ), true );
		if ( is_wp_error( $product_id ) ) {
			wp_die( esc_html( $product_id->get_error_message() ) );
		}
		$category_ids = isset( $_POST['product_categories'] ) && is_array( $_POST['product_categories'] ) ? array_values( array_unique( array_filter( array_map( 'absint', wp_unslash( $_POST['product_categories'] ) ) ) ) ) : array();
		$valid_category_ids = array();
		foreach ( $category_ids as $category_id ) {
			$term = get_term( $category_id, 'bo_product_category' );
			if ( $term && ! is_wp_error( $term ) ) {
				$valid_category_ids[] = $category_id;
			}
		}
		$new_category_names = isset( $_POST['new_product_categories'] ) && is_array( $_POST['new_product_categories'] ) ? wp_unslash( $_POST['new_product_categories'] ) : array();
		foreach ( $new_category_names as $new_category_name ) {
			if ( ! is_string( $new_category_name ) ) {
				continue;
			}
			$new_category_name = sanitize_text_field( $new_category_name );
			if ( '' === $new_category_name ) {
				continue;
			}
			$existing_term = get_term_by( 'name', $new_category_name, 'bo_product_category' );
			if ( $existing_term ) {
				$valid_category_ids[] = (int) $existing_term->term_id;
				continue;
			}
			$created_term = wp_insert_term( $new_category_name, 'bo_product_category' );
			if ( is_wp_error( $created_term ) ) {
				if ( 'term_exists' === $created_term->get_error_code() ) {
					$existing_term_id = absint( $created_term->get_error_data() );
					if ( $existing_term_id ) {
						$valid_category_ids[] = $existing_term_id;
					}
					continue;
				}
				wp_die( esc_html( $created_term->get_error_message() ) );
			}
			$valid_category_ids[] = (int) $created_term['term_id'];
		}
		$valid_category_ids = array_values( array_unique( array_map( 'absint', $valid_category_ids ) ) );
		wp_set_object_terms( $product_id, $valid_category_ids, 'bo_product_category', false );
		$product_type_input = isset( $_POST['product_type'] ) && is_string( $_POST['product_type'] ) ? sanitize_key( wp_unslash( $_POST['product_type'] ) ) : '';
		$product_type = in_array( $product_type_input, array( 'wholesale', 'retail' ), true ) ? $product_type_input : 'wholesale';
		update_post_meta( $product_id, '_bo_product_type', $product_type );
		update_post_meta( $product_id, '_bo_taxable', 'yes' === ( $_POST['taxable'] ?? '' ) ? 'yes' : 'no' );
		$sku = isset( $_POST['sku'] ) ? sanitize_text_field( wp_unslash( $_POST['sku'] ) ) : '';
		$pack_quantity = isset( $_POST['order_increment'] ) ? absint( $_POST['order_increment'] ) : 1;
		$unit_quantity_input = isset( $_POST['unit_quantity'] ) ? wp_unslash( $_POST['unit_quantity'] ) : '';
		$unit_quantity = is_string( $unit_quantity_input ) && '' !== trim( $unit_quantity_input ) ? absint( $unit_quantity_input ) : 0;
		$pack_label = isset( $_POST['item_unit'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['item_unit'] ) ) ) : 'Each';
		if ( function_exists( 'mb_substr' ) ) {
			$pack_label = mb_substr( $pack_label, 0, 40 );
		} else {
			$pack_label = substr( $pack_label, 0, 40 );
		}
		$pack_label = '' !== $pack_label ? $pack_label : 'Each';
		$known_units = bakery_ordering_product_units();
		$packaged_by = isset( $_POST['packaged_by'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['packaged_by'] ) ) ) : '';
		$known_packaging = bakery_ordering_packaging_types();
		if ( $packaged_by && ! in_array( strtolower( $packaged_by ), array_map( 'strtolower', $known_packaging ), true ) ) {
			$packaged_by = '';
		}
		foreach ( $known_units as $known_unit ) {
			if ( 0 === strcasecmp( $known_unit, $pack_label ) ) {
				$pack_label = $known_unit;
				break;
			}
		}
		$standard_units = array( 'Each', 'Dozen', 'Pan', 'Loaf', 'Box', 'Case', 'Pound', 'Tray' );
		$custom_units = get_option( 'bakery_ordering_custom_product_units', array() );
		$custom_units = is_array( $custom_units ) ? $custom_units : array();
		$clean_custom_units = array();
		foreach ( $custom_units as $custom_unit ) {
			if ( is_string( $custom_unit ) ) {
				$custom_unit = trim( sanitize_text_field( $custom_unit ) );
				if ( '' !== $custom_unit ) {
					$clean_custom_units[] = $custom_unit;
				}
			}
		}
		$custom_units = $clean_custom_units;
		$unit_is_standard = false;
		foreach ( $standard_units as $standard_unit ) {
			if ( 0 === strcasecmp( $standard_unit, $pack_label ) ) {
				$unit_is_standard = true;
				break;
			}
		}
		if ( ! $unit_is_standard && ! in_array( $pack_label, $known_units, true ) ) {
			$custom_units[] = $pack_label;
			update_option( 'bakery_ordering_custom_product_units', array_values( array_unique( $custom_units ) ), false );
		}
		$pack_quantity = max( 1, $pack_quantity );
		if ( $packaged_by && ! in_array( strtolower( $packaged_by ), array_map( 'strtolower', array( 'Box', 'Bag', 'Case', 'Pan', 'Tray' ) ), true ) ) {
			$custom_packaging = get_option( 'bakery_ordering_custom_packaging_types', array() );
			$custom_packaging = is_array( $custom_packaging ) ? $custom_packaging : array();
			$custom_packaging[] = $packaged_by;
			update_option( 'bakery_ordering_custom_packaging_types', array_values( array_unique( $custom_packaging ) ), false );
		}
		$base_price = isset( $_POST['base_price'] ) ? wp_unslash( $_POST['base_price'] ) : '';
		$prices_in = isset( $_POST['group_prices'] ) && is_array( $_POST['group_prices'] ) ? wp_unslash( $_POST['group_prices'] ) : array();
		update_post_meta( $product_id, '_bo_sku', $sku );
		update_post_meta( $product_id, '_bo_unit', $pack_label );
		update_post_meta( $product_id, '_bo_pack_quantity', $pack_quantity );
		update_post_meta( $product_id, '_bo_pack_label', $pack_label );
		if ( $unit_quantity ) { update_post_meta( $product_id, '_bo_unit_quantity', $unit_quantity ); } else { delete_post_meta( $product_id, '_bo_unit_quantity' ); }
		if ( $packaged_by ) { update_post_meta( $product_id, '_bo_packaged_by', $packaged_by ); } else { delete_post_meta( $product_id, '_bo_packaged_by' ); }
		$available_weekdays = isset( $_POST['available_weekdays'] ) && is_array( $_POST['available_weekdays'] ) ? wp_unslash( $_POST['available_weekdays'] ) : array();
		update_post_meta( $product_id, '_bo_available_weekdays', bakery_ordering_clean_weekdays( $available_weekdays ) );
		if ( $start_date && $end_date && $end_date < $start_date ) {
			$end_date = $start_date;
		}
		if ( $start_date ) { update_post_meta( $product_id, '_bo_product_start_date', $start_date ); } else { delete_post_meta( $product_id, '_bo_product_start_date' ); }
		if ( $end_date ) { update_post_meta( $product_id, '_bo_product_end_date', $end_date ); } else { delete_post_meta( $product_id, '_bo_product_end_date' ); }
		update_post_meta( $product_id, '_bo_product_seasonal', $seasonal ? '1' : '0' );
		update_post_meta( $product_id, '_bo_product_schedule_recurring', isset( $_POST['product_schedule_recurring'] ) ? '1' : '0' );
		$clean_base = '' === $base_price ? '' : sanitize_text_field( $base_price );
		$clean_base = '' === $clean_base ? '' : preg_replace( '/[^0-9.]/', '', $clean_base );
		update_post_meta( $product_id, '_bo_base_price', '' === $clean_base ? '' : number_format( (float) $clean_base, 2, '.', '' ) );
		$valid_groups = wp_list_pluck( bakery_ordering_price_groups(), 'ID' );
		$prices = array();
		foreach ( $prices_in as $group_id => $price ) {
			$group_id = absint( $group_id );
			$clean_price = preg_replace( '/[^0-9.]/', '', sanitize_text_field( $price ) );
			if ( in_array( $group_id, $valid_groups, true ) && '' !== $clean_price && is_numeric( $clean_price ) && (float) $clean_price >= 0 ) {
				$prices[ $group_id ] = $clean_price;
			}
		}
		update_post_meta( $product_id, '_bo_group_prices', $prices );
		$duplicate_source_id = isset( $_POST['duplicate_source_id'] ) ? absint( $_POST['duplicate_source_id'] ) : 0;
		$duplicate_source = $duplicate_source_id ? get_post( $duplicate_source_id ) : null;
		if ( ! empty( $_FILES['product_image']['name'] ) ) {
			$attachment_id = bakery_ordering_handle_product_image_upload( $product_id );
			if ( is_wp_error( $attachment_id ) ) {
				wp_die( esc_html( $attachment_id->get_error_message() ) );
			}
			set_post_thumbnail( $product_id, $attachment_id );
		} elseif ( $duplicate_source && 'bo_product' === $duplicate_source->post_type && has_post_thumbnail( $duplicate_source ) ) {
			set_post_thumbnail( $product_id, get_post_thumbnail_id( $duplicate_source ) );
		}
		if ( ! empty( $_POST['remove_image'] ) && has_post_thumbnail( $product_id ) ) {
			delete_post_thumbnail( $product_id );
		}
		$product = bakery_ordering_update_product_schedule( get_post( $product_id ) );
		if ( is_wp_error( $product ) ) {
			wp_die( esc_html( $product->get_error_message() ) );
		}
		$woocommerce_id = bakery_ordering_sync_woocommerce_product( $product_id );
		if ( is_wp_error( $woocommerce_id ) ) {
			wp_die( esc_html( $woocommerce_id->get_error_message() ), '', array( 'response' => 500 ) );
		}
		if ( $existing && $existing->post_status === $product->post_status ) {
			bakery_ordering_record_manager_event( 'Product updated', $product->post_title, bakery_ordering_dashboard_redirect_url( array( 'view' => 'products', 'edit_product' => $product_id ) ) );
		} elseif ( ! $existing && 'draft' === $product->post_status ) {
			bakery_ordering_record_manager_event( 'Product created', $product->post_title, bakery_ordering_dashboard_redirect_url( array( 'view' => 'products', 'edit_product' => $product_id ) ) );
		}
		$next = isset( $_POST['save_and_add'] ) ? array( 'view' => 'products', 'created' => '1' ) : array( 'view' => 'products', 'updated' => '1' );
		wp_safe_redirect( bakery_ordering_dashboard_redirect_url( $next ) );
		exit;
	}
}
add_action( 'init', 'bakery_ordering_handle_catalog_actions', 20 );

function bakery_ordering_assets() {
	wp_enqueue_style( 'bakery-ordering-cart', plugins_url( 'assets/css/cart.css', __FILE__ ), array( 'bakery-ordering-dashboard' ), filemtime( __DIR__ . '/assets/css/cart.css' ) );
	wp_enqueue_script( 'bakery-ordering-cart', plugins_url( 'assets/js/cart.js', __FILE__ ), array(), filemtime( __DIR__ . '/assets/js/cart.js' ), true );
	wp_enqueue_script( 'bakery-ordering-dashboard', plugins_url( 'assets/js/dashboard.js', __FILE__ ), array(), filemtime( __DIR__ . '/assets/js/dashboard.js' ), true );
	wp_enqueue_script( 'bakery-ordering-sidebar', plugins_url( 'assets/js/sidebar.js', __FILE__ ), array(), filemtime( __DIR__ . '/assets/js/sidebar.js' ), true );
	$view = sanitize_key( bakery_ordering_customer_input( $_GET, 'view' ) );
	if ( 'manager-calendar' === $view && bakery_ordering_can_manage_orders() && 'customer' !== sanitize_key( bakery_ordering_customer_input( $_GET, 'mode' ) ) ) {
		wp_enqueue_style( 'bakery-ordering-order-actions', plugins_url( 'assets/css/order-actions.css', __FILE__ ), array( 'bakery-ordering-dashboard' ), filemtime( __DIR__ . '/assets/css/order-actions.css' ) );
		wp_enqueue_script( 'bakery-ordering-manager-calendar', plugins_url( 'assets/js/manager-calendar.js', __FILE__ ), array(), filemtime( __DIR__ . '/assets/js/manager-calendar.js' ), true );
	}
	if ( 'manager-problems' === $view && '1' === bakery_ordering_customer_input( $_GET, 'create' ) && bakery_ordering_can_manage_orders() && 'customer' !== sanitize_key( bakery_ordering_customer_input( $_GET, 'mode' ) ) ) {
		wp_enqueue_script( 'bakery-ordering-manager-refund', plugins_url( 'assets/js/manager-refund.js', __FILE__ ), array(), filemtime( __DIR__ . '/assets/js/manager-refund.js' ), true );
	}
	wp_enqueue_style( 'bakery-ordering-messenger', plugins_url( 'assets/css/messenger.css', __FILE__ ), array(), filemtime( __DIR__ . '/assets/css/messenger.css' ) );
	wp_enqueue_script( 'bakery-ordering-messenger', plugins_url( 'assets/js/messenger.js', __FILE__ ), array(), filemtime( __DIR__ . '/assets/js/messenger.js' ), true );
	if ( in_array( $view, array( 'order-history', 'report-problem' ), true ) || ( bakery_ordering_can_manage_orders() && 'customer' !== sanitize_key( bakery_ordering_customer_input( $_GET, 'mode' ) ) ) ) {
		wp_enqueue_style( 'bakery-ordering-manager', plugins_url( 'assets/css/manager.css', __FILE__ ), array( 'bakery-ordering-dashboard' ), filemtime( __DIR__ . '/assets/css/manager.css' ) );
	}
	if ( in_array( $view, array( '', 'dashboard', 'weekly-order' ), true ) ) {
		wp_enqueue_style( 'bakery-ordering-weekly-order', plugins_url( 'assets/css/weekly-order.css', __FILE__ ), array( 'bakery-ordering-dashboard' ), filemtime( __DIR__ . '/assets/css/weekly-order.css' ) );
	}
	if ( 'weekly-order' === $view ) {
		wp_enqueue_script( 'bakery-ordering-weekly-order', plugins_url( 'assets/js/weekly-order.js', __FILE__ ), array(), filemtime( __DIR__ . '/assets/js/weekly-order.js' ), true );
	}
	if ( in_array( $view, bakery_ordering_standing_views(), true ) ) {
		wp_enqueue_style( 'bakery-ordering-standing-orders', plugins_url( 'assets/css/standing-orders.css', __FILE__ ), array( 'bakery-ordering-cart' ), filemtime( __DIR__ . '/assets/css/standing-orders.css' ) );
		wp_enqueue_script( 'bakery-ordering-standing-orders', plugins_url( 'assets/js/standing-orders.js', __FILE__ ), array(), filemtime( __DIR__ . '/assets/js/standing-orders.js' ), true );
	}
	if ( in_array( $view, array( 'products', 'groups', 'availability', 'categories', 'customers', 'order' ), true ) ) {
		bakery_ordering_enqueue_catalog_assets();
		return;
	}
	wp_enqueue_style( 'bakery-ordering-dashboard', plugins_url( 'assets/css/dashboard.css', __FILE__ ), array(), filemtime( __DIR__ . '/assets/css/dashboard.css' ) );
	if ( 'standing-management' === $view && bakery_ordering_can_manage_standing_orders() ) {
		wp_enqueue_style( 'bakery-ordering-standing-management', plugins_url( 'assets/css/standing-order-management.css', __FILE__ ), array( 'bakery-ordering-dashboard' ), filemtime( __DIR__ . '/assets/css/standing-order-management.css' ) );
	}
}

function bakery_ordering_shortcode_assets() {
	global $post;
	if ( $post instanceof WP_Post && has_shortcode( $post->post_content, 'bakery_ordering_dashboard' )
		&& ( current_user_can( 'manage_options' ) || bakery_ordering_can_access_wholesale( get_current_user_id() ) ) ) {
		bakery_ordering_assets();
	}
	if ( $post instanceof WP_Post && has_shortcode( $post->post_content, 'bakery_ordering_wholesale_application' ) ) {
		wp_enqueue_script( 'bakery-ordering-catalog', plugins_url( 'assets/js/catalog.js', __FILE__ ), array(), filemtime( __DIR__ . '/assets/js/catalog.js' ), true );
	}
}
add_action( 'wp_enqueue_scripts', 'bakery_ordering_shortcode_assets' );

function bakery_ordering_dashboard() {
	if ( ! is_user_logged_in() ) {
		return '<p>' . esc_html__( 'Please sign in to view your bakery dashboard.', 'bakery-ordering' ) . '</p>';
	}

	$admin = current_user_can( 'manage_options' );
	if ( ! $admin && ! bakery_ordering_can_access_wholesale( get_current_user_id() ) ) {
		return '<p>' . esc_html__( 'Your account isn’t approved for wholesale ordering.', 'bakery-ordering' ) . '</p>';
	}

	$customer_mode = ! $admin || 'customer' === sanitize_key( bakery_ordering_customer_input( $_GET, 'mode' ) );
	$view = sanitize_key( bakery_ordering_customer_input( $_GET, 'view' ) ) ?: 'dashboard';
	if ( $customer_mode && ! in_array( $view, array_merge( array( 'dashboard', 'products', 'order-history', 'report-problem', 'messages', 'weekly-order' ), bakery_ordering_standing_views() ), true ) ) {
		$view = 'dashboard';
	}

	bakery_ordering_assets();
	ob_start();
	if ( ! $customer_mode && bakery_ordering_can_manage_orders() && 'dashboard' === $view ) {
		$view = 'manager-today';
	}
	if ( ! $customer_mode && in_array( $view, bakery_ordering_manager_views(), true ) ) {
		require __DIR__ . '/templates/manager.php';
	} elseif ( in_array( $view, array( 'products', 'groups', 'availability', 'categories' ), true ) ) {
		require __DIR__ . '/templates/catalog.php';
	} elseif ( 'standing-management' === $view && ! $customer_mode ) {
		bakery_ordering_standing_management_page();
	} elseif ( $customer_mode && 'weekly-order' === $view ) {
		require __DIR__ . '/templates/weekly-order.php';
	} elseif ( $customer_mode && 'messages' === $view ) {
		require __DIR__ . '/templates/customer-messages.php';
	} elseif ( $customer_mode && in_array( $view, array( 'order-history', 'report-problem' ), true ) ) {
		require __DIR__ . '/templates/customer-problems.php';
	} elseif ( $customer_mode && in_array( $view, bakery_ordering_standing_views(), true ) ) {
		require __DIR__ . '/templates/standing-orders.php';
	} else {
		require __DIR__ . '/templates/dashboard.php';
	}
	if ( '1' !== bakery_ordering_customer_input( $_GET, 'print' ) && ! bakery_ordering_production_sheet( $_GET )
		&& ( ! $customer_mode || bakery_ordering_can_access_wholesale( get_current_user_id() ) ) ) {
		require __DIR__ . '/templates/messenger.php';
	}
	return ob_get_clean();
}

function bakery_ordering_enqueue_catalog_assets() {
	wp_enqueue_style( 'dashicons' );
	wp_enqueue_style( 'bakery-ordering-dashboard', plugins_url( 'assets/css/dashboard.css', __FILE__ ), array(), filemtime( __DIR__ . '/assets/css/dashboard.css' ) );
	wp_enqueue_style( 'bakery-ordering-catalog', plugins_url( 'assets/css/catalog.css', __FILE__ ), array( 'bakery-ordering-dashboard' ), filemtime( __DIR__ . '/assets/css/catalog.css' ) );
	wp_enqueue_style( 'bakery-ordering-order-actions', plugins_url( 'assets/css/order-actions.css', __FILE__ ), array( 'bakery-ordering-catalog', 'dashicons' ), filemtime( __DIR__ . '/assets/css/order-actions.css' ) );
	wp_enqueue_script( 'bakery-ordering-catalog', plugins_url( 'assets/js/catalog.js', __FILE__ ), array(), filemtime( __DIR__ . '/assets/js/catalog.js' ), true );
	if ( ! current_user_can( 'manage_options' ) || 'customer' === sanitize_key( bakery_ordering_customer_input( $_GET, 'mode' ) ) ) {
		return;
	}
	$product_id = absint( bakery_ordering_customer_input( $_GET, 'edit_product' ) ?: bakery_ordering_customer_input( $_GET, 'duplicate_product' ) );
	if ( 'bo_product' !== get_post_type( $product_id ) ) {
		$product_id = 0;
	}
	wp_add_inline_script( 'bakery-ordering-catalog', 'window.bakeryOrderingProductSchedule = ' . wp_json_encode( array( 'start' => $product_id ? get_post_meta( $product_id, '_bo_product_start_date', true ) : '', 'end' => $product_id ? get_post_meta( $product_id, '_bo_product_end_date', true ) : '', 'recurring' => $product_id && '1' === get_post_meta( $product_id, '_bo_product_schedule_recurring', true ), 'seasonal' => $product_id && bakery_ordering_is_seasonal_product( $product_id ) ) ) . ';', 'before' );
}
add_shortcode( 'bakery_ordering_dashboard', 'bakery_ordering_dashboard' );

function bakery_ordering_preview() {
	if ( ! isset( $_GET['bakery_dashboard'] ) && ! isset( $_POST['bakery_ordering_action'] ) ) {
		$post = is_singular() ? get_queried_object() : null;
		if ( $post instanceof WP_Post && has_shortcode( $post->post_content, 'bakery_ordering_dashboard' ) ) {
			nocache_headers();
		}
		return;
	}
	// This is a front-end route: use the logged-in cookie, not the admin-only auth cookie.
	if ( ! is_user_logged_in() ) {
		$preview_url = add_query_arg( 'bakery_dashboard', '1', home_url( '/' ) );
		wp_safe_redirect( wp_login_url( $preview_url ) );
		exit;
	}
	nocache_headers();
	if ( ! current_user_can( 'manage_options' ) && ! bakery_ordering_can_access_wholesale( get_current_user_id() ) ) {
		status_header( 403 );
	}
	if ( isset( $_GET['bakery_dashboard'] ) && 'customer' === bakery_ordering_customer_input( $_GET, 'mode' ) ) {
		global $bakery_ordering_customer_view;
		$bakery_ordering_customer_view = bakery_ordering_enter_customer_view();
		if ( $bakery_ordering_customer_view ) {
			show_admin_bar( false );
		}
	}
	$title = __( 'Hos Bakery — Dashboard Preview', 'bakery-ordering' );
	if ( ! current_user_can( 'manage_options' ) && bakery_ordering_is_wholesale_customer() ) {
		$title = __( 'Hos Bakery Ordering', 'bakery-ordering' );
	}
	$sheet = bakery_ordering_production_sheet( $_GET );
	if ( $sheet && bakery_ordering_can_manage_orders() && 'customer' !== sanitize_key( bakery_ordering_customer_input( $_GET, 'mode' ) )
		&& 'standing-management' === sanitize_key( bakery_ordering_customer_input( $_GET, 'view' ) )
		&& 'deliveries' === bakery_ordering_customer_input( $_GET, 'tab' ) ) {
		show_admin_bar( false );
		$sheet_titles = array(
			'production' => __( 'Hos Bakery — Production sheet', 'bakery-ordering' ),
			'deliveries' => __( 'Hos Bakery — Delivery sheets', 'bakery-ordering' ),
			'packing' => __( 'Hos Bakery — Packing lists', 'bakery-ordering' ),
		);
		$title = $sheet_titles[ $sheet ];
	}
	$dashboard = bakery_ordering_dashboard();
	?><!doctype html>
	<html <?php language_attributes(); ?>>
	<head><meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?php echo esc_html( $title ); ?></title><?php wp_head(); ?></head>
	<body class="bakery-ordering-preview"><?php echo $dashboard; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in template. ?><?php wp_footer(); ?></body>
	</html><?php
	exit;
}
add_action( 'template_redirect', 'bakery_ordering_preview' );

function bakery_ordering_admin_menu() {
	add_menu_page( 'Bakery Ordering', 'Bakery Ordering', 'manage_options', 'bakery-ordering', 'bakery_ordering_admin_page', 'dashicons-store', 26 );
}
add_action( 'admin_menu', 'bakery_ordering_admin_menu' );

function bakery_ordering_admin_page() {
	?>
	<div class="wrap"><h1><?php esc_html_e( 'Bakery Ordering', 'bakery-ordering' ); ?></h1>
	<p><a class="button button-primary" href="<?php echo esc_url( bakery_ordering_dashboard_redirect_url( array( 'mode' => 'admin', 'view' => 'dashboard' ) ) ); ?>">Open Bakery Ordering</a></p></div>
	<?php
}

/** Return a fixed, decorative icon; never accepts user-provided SVG. */
function bakery_ordering_icon( $name ) {
	$paths = array(
		'home' => '<path d="m3 10 9-7 9 7v11h-6v-7H9v7H3z"/>',
		'logout' => '<path d="M10 4H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h5M15 8l4 4-4 4M19 12H9"/>',
		'settings' => '<path d="m10 3-.6 2.6-1.8.8-2.3-1.4-2.2 3.8 2 1.8v2.1l-2 1.8 2.2 3.8 2.3-1.4 1.8.8.6 2.6h4l.6-2.6 1.8-.8 2.3 1.4 2.2-3.8-2-1.8v-2.1l2-1.8-2.2-3.8-2.3 1.4-1.8-.8L14 3z"/><circle cx="12" cy="11.7" r="3"/>',
		'clipboard' => '<path d="M8 5H5a2 2 0 0 0-2 2v14h18V7a2 2 0 0 0-2-2h-3"/><rect x="8" y="3" width="8" height="4" rx="1.5"/><path d="M8 12h8m-8 4h8"/>',
		'inbox' => '<path d="M3 13 6 5h12l3 8v8H3zM3 13h5l2 3h4l2-3h5"/>',
		'repeat' => '<path d="m17 3 4 4-4 4M3 11V9a2 2 0 0 1 2-2h16M7 21l-4-4 4-4m14 0v2a2 2 0 0 1-2 2H3"/>',
		'alert-circle' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v6m0 4h.01"/>',
		'alert-triangle' => '<path d="M10.3 4.5a2 2 0 0 1 3.4 0l8 14A2 2 0 0 1 20 21H4a2 2 0 0 1-1.7-2.5zM12 9v5m0 3h.01"/>',
		'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 6v6l4 3"/>',
		'dollar' => '<circle cx="12" cy="12" r="9"/><path d="M15.5 8.5c-.7-1-2-1.5-3.5-1.5-2 0-3.5 1.2-3.5 2.7 0 4 7 1.8 7 5.5 0 1.5-1.5 2.8-3.5 2.8-1.6 0-3-.6-3.8-1.8M12 5v14"/>',
		'calendar' => '<rect x="4" y="5" width="16" height="16" rx="3"/><path d="M8 3v4m8-4v4M4 10h16"/><circle cx="8" cy="14" r=".8"/><circle cx="12" cy="14" r=".8"/><circle cx="16" cy="14" r=".8"/><circle cx="8" cy="18" r=".8"/><circle cx="12" cy="18" r=".8"/>',
		'layers' => '<path d="m2 8 10-6 10 6-10 6zM2 13l10 6 10-6M2 18l10 6 10-6"/>',
		'tag' => '<path d="M3 4h8l10 10-7 7L4 11z"/><circle cx="8" cy="9" r="1.5"/>',
		'users' => '<circle cx="9" cy="8" r="3.5"/><circle cx="17" cy="9" r="2.5"/><path d="M2 21v-2a7 7 0 0 1 14 0v2m0-8a6 6 0 0 1 6 6v2"/>',
		'print' => '<path d="M6 9V3h12v6M6 17H3V9h18v8h-3M6 14h12v7H6zM6 11h1"/>',
		'box' => '<path d="m3 8 9-5 9 5v11l-9 5-9-5zM3 8l9 5 9-5m-9 5v11"/>',
		'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/>',
		'box-add' => '<path d="m3 8 9-5 9 5v11l-9 5-9-5zM3 8l9 5 9-5m-9 5v11M17 2v6m-3-3h6"/>',
		'croissant' => '<path d="M8 8c-3-3-6 0-5 4l-1 6 5-2m9-8c3-3 6 0 5 4l1 6-5-2M7 16 9 6q3-3 6 0l2 10q-5 4-10 0ZM10 5l1 13m3-13-1 13"/>',
		'history' => '<path d="M3 10a9 9 0 1 1 0 6M3 3v7h7m2-4v6l4 2"/>',
		'user' => '<circle cx="12" cy="7" r="4"/><path d="M3 22v-2a9 9 0 0 1 18 0v2z"/>',
		'user-filled' => '<circle cx="12" cy="7.5" r="4.5"/><path d="M3 22c0-5.2 4-8.5 9-8.5s9 3.3 9 8.5z"/>',
		'user-add' => '<circle cx="9" cy="7" r="4"/><path d="M2 22v-2a8 8 0 0 1 14-5.3M19 12v8m-4-4h8"/>',
		'truck' => '<path d="M2 5h12v13H2zM14 9h4l4 5v4h-8"/><circle cx="6" cy="19" r="2"/><circle cx="18" cy="19" r="2"/>',
		'delete' => '<path d="M3 6h18m-2 0-.9 14H5.9L5 6m4 0V4h6v2m-5 4v6m4-6v6"/>',
		'view' => '<path d="M2 13s4-7 10-7 10 7 10 7-4 7-10 7S2 13 2 13z"/><circle cx="12" cy="13" r="3"/>',
		'upload' => '<path d="M12 16V3m-5 5 5-5 5 5M4 15v5a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-5"/>',
		'edit' => '<path d="m4 16 12-12q2-2 4 0t0 4L8 20l-5 1zM14 6l4 4"/>',
		'duplicate' => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/>',
		'bolt' => '<path d="m14 2-11 13h8l-1 9 11-14h-8z"/>',
		'cart' => '<path d="M3 4h2l2.5 11.5a2 2 0 0 0 2 1.5h8.8a2 2 0 0 0 1.9-1.4L22 9H6"/><circle cx="10" cy="21" r="1"/><circle cx="18" cy="21" r="1"/>',
		'pause' => '<circle cx="12" cy="12" r="10"/><path d="M9 8v8m6-8v8"/>',
		'help' => '<circle cx="12" cy="12" r="10"/><path d="M9 8a3 3 0 0 1 6 0c0 2-3 2-3 5m0 3v1"/>',
		'mail' => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m2 5 10 8L22 5"/>',
		'phone' => '<path d="M7 3H4a2 2 0 0 0-2 2c0 9.4 7.6 17 17 17a2 2 0 0 0 2-2v-3l-5-1-2 3a16 16 0 0 1-9-9l3-2z"/>',
		'mail-filled' => '<path d="M2 6.5A2.5 2.5 0 0 1 4.5 4h15A2.5 2.5 0 0 1 22 6.5L12 13.6z"/><path d="M2 9.2 11.1 16a1.5 1.5 0 0 0 1.8 0L22 9.2v8.3a2.5 2.5 0 0 1-2.5 2.5h-15A2.5 2.5 0 0 1 2 17.5z"/>',
		'phone-filled' => '<path d="m6.7 2.5 3.4 5.7-2.5 2.3a15.6 15.6 0 0 0 5.9 5.9l2.3-2.5 5.7 3.4-.8 3.4c-.2.8-.9 1.3-1.7 1.3C9.6 22 2 14.4 2 5c0-.8.5-1.5 1.3-1.7z"/>',
		'arrow' => '<path d="M3 12h18m-6-6 6 6-6 6"/>',
		'chevron' => '<path d="m9 4 8 8-8 8"/>',
	);
	$filled = in_array( $name, array( 'user-filled', 'mail-filled', 'phone-filled' ), true );
	return '<svg class="bo-icon" viewBox="' . ( 'grid' === $name ? '0 0 24 24' : '0 0 24 26' ) . '" fill="' . ( $filled ? 'currentColor' : 'none' ) . '" stroke="' . ( $filled ? 'none' : 'currentColor' ) . '" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( isset( $paths[ $name ] ) ? $paths[ $name ] : $paths['home'] ) . '</svg>';
}
