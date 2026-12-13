<?php
/**
 * QuickBooks Online product import.
 */

defined( 'ABSPATH' ) || exit;

function bakery_ordering_qbo_import_skip_codes() {
	return apply_filters( 'bakery_ordering_qbo_import_skip_codes', array( '5001', '4009', '4008', '6003' ) );
}

function bakery_ordering_qbo_import_results_key() {
	return 'bakery_ordering_qbo_results_' . get_current_user_id();
}

function bakery_ordering_qbo_import_category( $name ) {
	$term = get_term_by( 'name', $name, 'bo_product_category' );
	if ( $term ) {
		return (int) $term->term_id;
	}
	$term = wp_insert_term( $name, 'bo_product_category' );
	if ( is_wp_error( $term ) ) {
		return 'term_exists' === $term->get_error_code() ? (int) $term->get_error_data() : $term;
	}
	return (int) $term['term_id'];
}

function bakery_ordering_qbo_category_for_code( $code, $name ) {
	$map = array(
		'Donuts' => array( '3001', '3002', '3003', '3004', '3005', '3006', '3007', '3008', '3009', '3010', '3011', '3012', '3014' ),
		'Muffins' => array( '2001', '2002', '2003', '2004', '2005', '2006', '2007', '2008', '2009', '2010', '2011', '2012', '2013', '2014', '2050', '2051', '2052', '2053', '2054', '6004', '6006' ),
		'Pastries' => array( '4001', '4002', '4005', '4006', '4012', '4021', '4022', '6005' ),
		'Cookies & Bars' => array( '4003', '4004', '4007', '4010', '4011', '4017', '4019', '4020', '6007' ),
		'Bread & Bagels' => array( '1001', '1002', '1003', '1004', '4013', '4014', '4015', '4016', '4018' ),
		'Breakfast & Sandwiches' => array( '1008', '1012', '1013', '1014', '1015', '6001', '6002' ),
		'Deli' => array( '1005', '1006', '1007', '1009', '1010', '1011', '6008' ),
	);
	$map = apply_filters( 'bakery_ordering_qbo_category_code_map', $map );
	$code = trim( (string) $code );
	if ( is_array( $map ) ) {
		foreach ( $map as $category => $codes ) {
			if ( is_string( $category ) && is_array( $codes ) && in_array( $code, array_map( 'strval', $codes ), true ) ) {
				return sanitize_text_field( $category );
			}
		}
	}

	$keywords = array(
		'Donuts' => '/donut|bismark|persian|fritter|donut hole/i',
		'Muffins' => '/muffin/i',
		'Pastries' => '/danish|swirl|twist|cinnamon roll|pastry|croissant/i',
		'Cookies & Bars' => '/cookie|brownie|bar|cake pop/i',
		'Bread & Bagels' => '/bagel|bread|loaf|roll|ciabatta|pretzel/i',
		'Breakfast & Sandwiches' => '/sandwich|burrito|pizza|egg bite/i',
		'Deli' => '/salad|turkey|ham|avocado|artichoke/i',
	);
	$keywords = apply_filters( 'bakery_ordering_qbo_category_name_keywords', $keywords );
	$name = is_string( $name ) ? $name : '';
	if ( is_array( $keywords ) ) {
		foreach ( $keywords as $category => $pattern ) {
			if ( is_string( $category ) && is_string( $pattern ) && @preg_match( $pattern, $name ) ) {
				return sanitize_text_field( $category );
			}
		}
	}
	return '';
}

function bakery_ordering_qbo_import_csv( $handle, $preview, $edits = array() ) {
	// Consume the BOM before parsing so it cannot interfere with the opening quote.
	if ( "\xEF\xBB\xBF" !== fread( $handle, 3 ) ) {
		rewind( $handle );
	}
	$headers = fgetcsv( $handle, 0, ',', '"', '' );
	$headers = is_array( $headers ) ? array_map( 'trim', $headers ) : array();
	$required = array( 'Product/Service Name', 'Sales Description', 'Price', 'Item type', 'Income Account' );
	if ( array_diff( $required, $headers ) || count( $headers ) !== count( array_unique( $headers ) ) ) {
		return new WP_Error( 'qbo_format' );
	}
	$columns = array_flip( $headers );
	$skip_codes = array_map( 'strval', bakery_ordering_qbo_import_skip_codes() );
	$catalog = array();
	$skus = array();
	$created_skus = array();
	$products = get_posts( array(
		'post_type'   => 'bo_product',
		'post_status' => array_values( get_post_stati( array( 'internal' => false ) ) ),
		'numberposts' => -1,
		'orderby'     => 'ID',
		'order'       => 'ASC',
	) );
	foreach ( $products as $product ) {
		$sku = get_post_meta( $product->ID, '_bo_sku', true );
		if ( '' !== $sku ) {
			$skus[ strtolower( $sku ) ] = $product->ID;
		}
		$catalog[ $product->ID ] = array(
			'code' => get_post_meta( $product->ID, '_bo_qbo_item_code', true ),
			'sku'  => $sku,
			'name' => wp_specialchars_decode( $product->post_title, ENT_QUOTES ),
			'type' => 'retail' === get_post_meta( $product->ID, '_bo_product_type', true ) ? 'retail' : 'wholesale',
		);
	}
	$results = array( 'preview' => $preview, 'totals' => array_fill_keys( array( 'create', 'update', 'skip', 'error' ), 0 ), 'rows' => array() );
	$row_number = 1;
	$import_date = current_time( 'Y-m-d' );
	while ( false !== ( $row = fgetcsv( $handle, 0, ',', '"', '' ) ) ) {
		++$row_number;
		if ( array( null ) === $row ) {
			continue;
		}
		$raw_code = trim( $row[ $columns['Product/Service Name'] ] ?? '' );
		$code = preg_replace( '/^[^a-zA-Z0-9]+|[^a-zA-Z0-9]+$/', '', $raw_code );
		$source_name = sanitize_text_field( trim( $row[ $columns['Sales Description'] ] ?? '' ) );
		$name = $edits[ $row_number ]['name'] ?? $source_name;
		$result = array( 'row' => $row_number, 'code' => $code, 'name' => $name, 'action' => 'skip', 'category' => '', 'sku' => '', 'type' => '', 'reason' => '' );
		$notes = array();
		if ( $raw_code !== $code ) {
			$notes[] = sprintf( 'Cleaned item code from %s to %s.', $raw_code, $code );
		}

		$numbered_item = ctype_digit( $code );
		$on_skip_list = in_array( $code, $skip_codes, true );
		$match_id = 0;
		if ( $numbered_item && ! $on_skip_list ) {
			foreach ( array( 'code' => $code, 'name' => wp_specialchars_decode( $source_name, ENT_QUOTES ) ) as $field => $value ) {
				foreach ( $catalog as $id => $candidate ) {
					if ( $value === $candidate[ $field ] && ( 'name' !== $field || '' === $candidate['code'] ) ) {
						$match_id = (int) $id;
						$notes[] = 'Matched by ' . array( 'code' => 'QuickBooks item code.', 'name' => 'exact title.' )[ $field ];
						break 2;
					}
				}
			}
		}
		$sku_conflict = '';
		if ( $numbered_item && ! $on_skip_list ) {
			$bakery_owner = $skus[ $code ] ?? 0;
			$in_bakery = $bakery_owner && (int) $bakery_owner !== $match_id;
			$woo_id = function_exists( 'wc_get_product_id_by_sku' ) ? wc_get_product_id_by_sku( $code ) : 0;
			$woo_owner = $woo_id ? absint( get_post_meta( $woo_id, '_bo_catalog_product_id', true ) ) : 0;
			$in_woo = $woo_id && ( ! $match_id || $woo_owner !== $match_id );
			if ( isset( $created_skus[ $code ] ) ) {
				$sku_conflict = sprintf( 'SKU %s was already used by an earlier row in this CSV.', $code );
			} elseif ( $in_bakery && $in_woo ) {
				$sku_conflict = sprintf( 'SKU %s already exists in Bakery Ordering and WooCommerce.', $code );
			} elseif ( $in_bakery ) {
				$sku_conflict = sprintf( 'SKU %s already exists in Bakery Ordering.', $code );
			} elseif ( $in_woo ) {
				$sku_conflict = sprintf( 'SKU %s already exists in WooCommerce.', $code );
			}
		}

		if ( ! $numbered_item ) {
			$notes[] = 'not a numbered item';
		} elseif ( $on_skip_list ) {
			$notes[] = 'Item code is on the skip list.';
		} elseif ( '' !== $sku_conflict ) {
			$result['sku'] = $code;
			$notes[] = $sku_conflict;
		} elseif ( '' === $name ) {
			$notes[] = 'Sales Description is blank.';
		} else {
			$price = $edits[ $row_number ]['price'] ?? trim( $row[ $columns['Price'] ] ?? '' );
			if ( '' === $price && ! $match_id ) {
				$notes[] = 'Price is blank for a new product.';
			} elseif ( '' !== $price && ( ! is_numeric( $price ) || ! is_finite( (float) $price ) ) ) {
				$result['action'] = 'error';
				$notes[] = 'Price is not a valid number.';
			} else {
				$result['action'] = $match_id ? 'update' : 'create';
				$result['category'] = bakery_ordering_qbo_category_for_code( $code, $name );
				if ( '' === $result['category'] ) {
					$result['category'] = 'needs category';
					$notes[] = 'needs category';
				}
				$sku = $match_id ? $catalog[ $match_id ]['sku'] : $code;
				$result['type'] = $match_id ? $catalog[ $match_id ]['type'] : 'wholesale';
				if ( '' === $price ) {
					$notes[] = 'Kept existing price.';
				}
				$result['sku'] = $sku;
				$result['price'] = '' === $price ? '' : number_format( (float) $price, 2, '.', '' );

				try {
					$product_id = $match_id ?: -$row_number;
					if ( ! $preview ) {
						$meta = array(
							'_bo_qbo_item_code'      => $code,
							'_bo_qbo_item_type'      => sanitize_text_field( $row[ $columns['Item type'] ] ?? '' ),
							'_bo_qbo_income_account' => sanitize_text_field( $row[ $columns['Income Account'] ] ?? '' ),
							'_bo_qbo_last_import'    => $import_date,
						);
						if ( '' !== $price ) {
							$meta['_bo_base_price'] = $result['price'];
						}
						$term_id = 0;
						if ( 'needs category' !== $result['category'] ) {
							$term_id = bakery_ordering_qbo_import_category( $result['category'] );
							if ( is_wp_error( $term_id ) ) {
								throw new RuntimeException( $term_id->get_error_message() );
							}
						}
						$product_id = bakery_ordering_qbo_import_save( $match_id, $name, $sku, $meta );
					}
					// Keep subsequent rows consistent with the products created or adopted in this run.
					$catalog[ $product_id ] = array( 'code' => $code, 'sku' => $sku, 'name' => wp_specialchars_decode( $name, ENT_QUOTES ), 'type' => $match_id ? $catalog[ $match_id ]['type'] : 'wholesale' );
					if ( ! $match_id ) {
						$created_skus[ $sku ] = true;
					}
					if ( ! $preview ) {
						$assigned = wp_set_object_terms( $product_id, $term_id ? array( $term_id ) : array(), 'bo_product_category', false );
						if ( is_wp_error( $assigned ) ) {
							throw new RuntimeException( $assigned->get_error_message() );
						}
						$synced = bakery_ordering_sync_woocommerce_product( $product_id );
						if ( is_wp_error( $synced ) ) {
							throw new RuntimeException( $synced->get_error_message() );
						}
					}
				} catch ( Exception $exception ) { // Includes WC_Data_Exception.
					$result['action'] = 'error';
					$notes[] = $exception->getMessage();
				}
			}
		}
		$result['reason'] = implode( ' ', $notes );
		++$results['totals'][ $result['action'] ];
		$results['rows'][] = $result;
	}
	return $results;
}

function bakery_ordering_qbo_preview_edits( $rows, $submitted ) {
	if ( ! is_string( $submitted ) ) {
		return new WP_Error( 'qbo_edits' );
	}
	$decoded = json_decode( wp_unslash( $submitted ), true );
	if ( ! is_array( $decoded ) ) {
		return new WP_Error( 'qbo_edits' );
	}
	$edits = array();
	foreach ( $rows as $row ) {
		$number = $row['row'];
		if ( ! array_key_exists( $number, $decoded ) ) {
			continue;
		}
		if ( ! in_array( $row['action'], array( 'create', 'update' ), true ) || ! is_array( $decoded[ $number ] ) ) {
			return new WP_Error( 'qbo_edits' );
		}
		foreach ( $decoded[ $number ] as $field => $value ) {
			if ( ! is_string( $value ) || ! in_array( $field, array( 'name', 'price' ), true ) ) {
				return new WP_Error( 'qbo_edits' );
			}
			$value = trim( $value );
			if ( 'name' === $field ) {
				$value = sanitize_text_field( $value );
				if ( '' === $value ) {
					return new WP_Error( 'qbo_edits' );
				}
			} elseif ( '' === $value ? 'create' === $row['action'] : ( ! is_numeric( $value ) || ! is_finite( (float) $value ) ) ) {
				return new WP_Error( 'qbo_edits' );
			}
			$edits[ $number ][ $field ] = $value;
		}
		unset( $decoded[ $number ] );
	}
	return $decoded ? new WP_Error( 'qbo_edits' ) : $edits;
}

function bakery_ordering_qbo_recategory_results_key() {
	return 'bakery_ordering_qbo_recategory_' . get_current_user_id();
}

function bakery_ordering_qbo_product_category_names( $product_id ) {
	$terms = wp_get_object_terms( $product_id, 'bo_product_category', array( 'fields' => 'names' ) );
	return is_array( $terms ) ? array_map( 'sanitize_text_field', $terms ) : array();
}

function bakery_ordering_qbo_recategorize_products( $preview = true ) {
	$products = get_posts( array(
		'post_type' => 'bo_product',
		'post_status' => array_values( get_post_stati( array( 'internal' => false ) ) ),
		'numberposts' => -1,
		'orderby' => 'ID',
		'order' => 'ASC',
	) );
	$results = array( 'preview' => (bool) $preview, 'rows' => array(), 'cleanup' => array() );
	foreach ( $products as $product ) {
		$code = trim( (string) get_post_meta( $product->ID, '_bo_qbo_item_code', true ) );
		if ( '' === $code ) {
			$sku = trim( (string) get_post_meta( $product->ID, '_bo_sku', true ) );
			if ( ! ctype_digit( $sku ) ) {
				continue;
			}
			$code = $sku;
		}
		$category = bakery_ordering_qbo_category_for_code( $code, $product->post_title );
		$old_categories = bakery_ordering_qbo_product_category_names( $product->ID );
		$flags = array();
		if ( '' === $category ) {
			$category_label = 'needs category';
			$flags[] = 'needs category';
			$term_id = 0;
		} else {
			$category_label = $category;
			$term_id = 0;
			$category_failed = false;
			if ( ! $preview ) {
				$term_id = bakery_ordering_qbo_import_category( $category );
				if ( is_wp_error( $term_id ) ) {
					$flags[] = 'category error: ' . $term_id->get_error_message();
					$term_id = 0;
					$category_failed = true;
				}
			}
		}
		if ( ! $preview ) {
			if ( '' === get_post_meta( $product->ID, '_bo_product_type', true ) ) {
				update_post_meta( $product->ID, '_bo_product_type', 'wholesale' );
				$flags[] = 'type set to Wholesale';
			}
			if ( empty( $category_failed ) ) {
				$assigned = wp_set_object_terms( $product->ID, $term_id ? array( $term_id ) : array(), 'bo_product_category', false );
				if ( is_wp_error( $assigned ) ) {
					$flags[] = 'category error: ' . $assigned->get_error_message();
				}
			}
			try {
				$synced = bakery_ordering_sync_woocommerce_product( $product->ID );
				if ( is_wp_error( $synced ) ) {
					$flags[] = 'WooCommerce sync error: ' . $synced->get_error_message();
				}
			} catch ( Throwable $exception ) {
				$flags[] = 'WooCommerce sync error: ' . $exception->getMessage();
			}
		}
		$results['rows'][] = array(
			'code' => $code,
			'name' => wp_specialchars_decode( $product->post_title, ENT_QUOTES ),
			'old_categories' => $old_categories,
			'new_category' => $category_label,
			'flags' => $flags,
		);
	}

	foreach ( array( 'Wholesale', 'Wholesale Donuts' ) as $legacy_name ) {
			$term = get_term_by( 'name', $legacy_name, 'bo_product_category' );
			$users = $term ? get_posts( array(
				'post_type' => 'bo_product',
				'post_status' => array_values( get_post_stati( array( 'internal' => false ) ) ),
				'numberposts' => -1,
				'fields' => 'ids',
				'tax_query' => array( array( 'taxonomy' => 'bo_product_category', 'field' => 'term_id', 'terms' => (int) $term->term_id ) ),
			) ) : array();
			$entry = array( 'name' => $legacy_name, 'bo_exists' => (bool) $term, 'deleted' => false, 'products' => array(), 'woocommerce_products' => array(), 'woocommerce_deleted' => false, 'woocommerce_note' => '' );
			foreach ( $users as $product_id ) {
				$entry['products'][] = array( 'code' => get_post_meta( $product_id, '_bo_qbo_item_code', true ) ?: get_post_meta( $product_id, '_bo_sku', true ), 'name' => get_the_title( $product_id ) );
			}
			if ( $term && ! $users ) {
				if ( ! $preview ) {
					$deleted = wp_delete_term( (int) $term->term_id, 'bo_product_category' );
					$entry['deleted'] = ! is_wp_error( $deleted ) && (bool) $deleted;
				}
			}
			$woo_term = taxonomy_exists( 'product_cat' ) ? get_term_by( 'name', $legacy_name, 'product_cat' ) : false;
			if ( $woo_term ) {
				$woo_ids = get_objects_in_term( (int) $woo_term->term_id, 'product_cat' );
			$woo_lookup_failed = is_wp_error( $woo_ids );
			$woo_ids = $woo_lookup_failed ? array() : array_filter( array_map( 'absint', $woo_ids ), static function ( $id ) { return 'product' === get_post_type( $id ); } );
				foreach ( $woo_ids as $woo_product_id ) {
					$entry['woocommerce_products'][] = array( 'sku' => get_post_meta( $woo_product_id, '_sku', true ), 'name' => get_the_title( $woo_product_id ) );
				}
				if ( $woo_lookup_failed ) {
					$entry['woocommerce_note'] = 'WooCommerce usage could not be checked; category kept.';
				} elseif ( ! $woo_ids && get_term_meta( $woo_term->term_id, '_bo_created_by_plugin', true ) && ! $preview ) {
					$deleted = wp_delete_term( (int) $woo_term->term_id, 'product_cat' );
					$entry['woocommerce_deleted'] = ! is_wp_error( $deleted ) && (bool) $deleted;
				} elseif ( ! $woo_ids && get_term_meta( $woo_term->term_id, '_bo_created_by_plugin', true ) ) {
					$entry['woocommerce_note'] = 'WooCommerce category is empty and may be deleted when the recategorization is applied.';
				} elseif ( ! $woo_ids ) {
					$entry['woocommerce_note'] = 'WooCommerce category kept because plugin ownership is not recorded.';
				} else {
					$entry['woocommerce_note'] = 'WooCommerce category is still assigned to products.';
				}
			}
			$results['cleanup'][] = $entry;
	}
	return $results;
}

function bakery_ordering_qbo_import_save( $product_id, $name, $sku, $meta ) {
	$post = array( 'post_title' => $name, 'meta_input' => $meta );
	if ( $product_id ) {
		$post['ID'] = $product_id;
		$saved_id = wp_update_post( wp_slash( $post ), true );
	} else {
		$post['post_type'] = 'bo_product';
		$post['post_status'] = 'publish';
		$post['post_content'] = '';
		$post['meta_input'] += array( '_bo_sku' => $sku, '_bo_product_type' => 'wholesale', '_bo_taxable' => 'yes' );
		$saved_id = wp_insert_post( wp_slash( $post ), true );
	}
	if ( is_wp_error( $saved_id ) ) {
		throw new RuntimeException( $saved_id->get_error_message() );
	}
	return $saved_id;
}
