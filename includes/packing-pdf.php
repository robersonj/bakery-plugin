<?php
/** Generate the fixed-layout packing checklist for a delivery day. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_packing_categories( $items ) {
	$groups = array();
	foreach ( $items as $item ) {
		$terms = $item['catalog_id'] ? get_the_terms( $item['catalog_id'], 'bo_product_category' ) : false;
		$category = is_array( $terms ) && $terms ? $terms[0]->name : 'Other products';
		$groups[ $category ][] = array( 'name' => $item['name'], 'ordered' => bakery_ordering_plan_quantity( $item ) );
		$icing = (int) ( $item['icing_quantity'] ?? 0 );
		if ( $icing ) {
			$groups[ $category ][] = array( 'name' => 'Icing for ' . $item['name'], 'ordered' => $icing > 0 ? number_format_i18n( $icing ) : 'Unspecified' );
		}
	}
	uksort( $groups, 'strnatcasecmp' );
	return $groups;
}

/** The built-in Helvetica fonts use WinAnsi; normalize text before writing PDF operators. */
function bakery_ordering_packing_pdf_text( $value ) {
	$value = preg_replace( '/[\r\n\t ]+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	if ( function_exists( 'iconv' ) ) {
		$encoded = @iconv( 'UTF-8', 'Windows-1252//TRANSLIT', $value );
		if ( false !== $encoded ) {
			return trim( $encoded );
		}
	}
	return trim( preg_replace( '/[^\x20-\x7E]/', '?', remove_accents( $value ) ) );
}

function bakery_ordering_packing_pdf_label( $value, $x, $y, $size = 9, $bold = false, $color = '0.13 0.16 0.13' ) {
	return sprintf( "%s rg BT /%s %d Tf %d %d Td <%s> Tj ET\n", $color, $bold ? 'F2' : 'F1', $size, $x, $y, bin2hex( $value ) );
}

function bakery_ordering_packing_pdf_rule( $y, $dark = false ) {
	return sprintf( "%s RG %s w 36 %d m 576 %d l S\n", $dark ? '0.14 0.29 0.23' : '0.70 0.74 0.71', $dark ? '0.6' : '0.35', $y, $y );
}

/** Match posted notes to the same delivery and product even if the order changes. */
function bakery_ordering_packing_pdf_row_key( $delivery, $category, $index, $item ) {
	return substr( hash( 'sha256', wp_json_encode( array( $delivery['key'] ?? $delivery['label'], $category, $index, $item ) ) ), 0, 24 );
}

/** Independent pages repeat the customer, date, column labels and continued category. */
function bakery_ordering_packing_pdf_pages( $groups, $date_label, $entries = array() ) {
	$pages = array();
	$label = 'bakery_ordering_packing_pdf_label';
	$green = '0.14 0.29 0.23';
	foreach ( $groups as $group ) {
		$customer = bakery_ordering_packing_pdf_text( $group['name'] );
		$start_page = static function () use ( $label, $green, $customer, $date_label ) {
			$header = $label( 'HOS BAKERY  /  PACKING LIST', 36, 751, 9, true, $green );
			$header .= $label( $date_label, 375, 751 );
			$y = 725;
			foreach ( explode( "\n", wordwrap( $customer, 42, "\n", true ) ) as $line ) {
				$header .= $label( $line, 36, $y, 18, true, $green );
				$y -= 21;
			}
			$header .= bakery_ordering_packing_pdf_rule( $y + 6, true );
			$header .= $label( 'Check each item. Record shortages on the same row and return this sheet to the manager.', 36, $y - 9, 9 );
			foreach ( array( 57 => 'PRODUCT', 238 => 'ORDERED', 287 => 'ACTUAL PACKED', 364 => 'SHORTAGE NOTE' ) as $x => $heading ) {
				$header .= $label( $heading, $x, $y - 30, 8, true, $green );
			}
			$y -= 37;
			return array( $header . bakery_ordering_packing_pdf_rule( $y, true ), $y );
		};
		$category_row = static function ( $heading, $y ) use ( $label, $green ) {
			$fill = sprintf( "0.93 0.95 0.93 rg 36 %d 540 19 re f\n", $y - 19 );
			return $fill . $label( $heading, 44, $y - 13, 9, true, $green );
		};

		list( $page, $y ) = $start_page();
		foreach ( $group['rows'] as $delivery ) {
			$order = bakery_ordering_packing_pdf_text( $delivery['label'] );
			$categories = bakery_ordering_packing_categories( $delivery['items'] );
			if ( ! $categories ) {
				$categories = array( 'Other products' => array( array( 'name' => 'No item quantities available.', 'ordered' => '' ) ) );
			}
			foreach ( $categories as $category => $items ) {
				$category_label = bakery_ordering_packing_pdf_text( $category );
				$rows = array();
				foreach ( $items as $index => $item ) {
					$key = bakery_ordering_packing_pdf_row_key( $delivery, $category, $index, $item );
					$entry = isset( $entries[ $key ] ) && is_array( $entries[ $key ] ) ? $entries[ $key ] : array();
					$actual = substr( bakery_ordering_packing_pdf_text( bakery_ordering_customer_input( $entry, 'actual' ) ), 0, 12 );
					$note = substr( bakery_ordering_packing_pdf_text( bakery_ordering_customer_input( $entry, 'note' ) ), 0, 160 );
					$lines = explode( "\n", wordwrap( bakery_ordering_packing_pdf_text( $item['name'] ), 34, "\n", true ) );
					$notes = '' === $note ? array() : explode( "\n", wordwrap( $note, 36, "\n", true ) );
					$rows[] = array(
						'lines' => $lines,
						'ordered' => bakery_ordering_packing_pdf_text( $item['ordered'] ),
						'checked' => '1' === bakery_ordering_customer_input( $entry, 'checked' ),
						'actual' => $actual,
						'notes' => $notes,
						'height' => 18 + 11 * ( max( count( $lines ), count( $notes ) ) - 1 ),
					);
				}
				$total_height = array_sum( array_column( $rows, 'height' ) ) + 19;
				if ( $y - $total_height < 75 && ( $y - $rows[0]['height'] - 19 < 75 || $total_height < 500 ) ) {
					$pages[] = $page;
					list( $page, $y ) = $start_page();
				}
				$heading = substr( $category_label . '  /  ' . $order, 0, 100 );
				$page .= $category_row( $heading, $y );
				$y -= 19;
				foreach ( $rows as $row ) {
					if ( $y - $row['height'] < 75 ) {
						$pages[] = $page;
						list( $page, $y ) = $start_page();
						$page .= $category_row( substr( $heading, 0, 86 ) . ' (continued)', $y );
						$y -= 19;
					}
					foreach ( $row['lines'] as $line_index => $line ) {
						$page .= $label( $line, 57, $y - 12 - 11 * $line_index );
					}
					$page .= $label( $row['ordered'], 238, $y - 12, 8 );
					$page .= sprintf( "0.33 0.40 0.36 RG 0.7 w 41 %d 8 8 re S 287 %d 64 %d re S 364 %d 207 %d re S\n", $y - 13, $y - $row['height'] + 2, $row['height'] - 4, $y - $row['height'] + 2, $row['height'] - 4 );
					if ( $row['checked'] ) {
						$page .= sprintf( "0.14 0.29 0.23 RG 1 w 42 %d m 44 %d l 48 %d l S\n", $y - 9, $y - 11, $y - 6 );
					}
					$page .= $label( $row['actual'], 290, $y - 12, 8 );
					foreach ( $row['notes'] as $index => $note_line ) {
						$page .= $label( $note_line, 368, $y - 12 - 11 * $index, 8 );
					}
					$y -= $row['height'];
					$page .= bakery_ordering_packing_pdf_rule( $y );
				}
			}
		}
		$pages[] = $page;
	}
	if ( ! $pages ) {
		$pages[] = $label( 'HOS BAKERY  /  PACKING LIST', 36, 751, 12, true, $green )
			. $label( $date_label, 36, 730 ) . $label( 'No deliveries scheduled for packing.', 36, 703 );
	}
	return $pages;
}

/** Assemble uncompressed PDF objects; no filesystem writes or external renderer are required. */
function bakery_ordering_packing_pdf_document( $pages ) {
	$objects = array(
		1 => '<< /Type /Catalog /Pages 2 0 R >>',
		2 => '',
		3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
		4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
	);
	$kids = array();
	foreach ( $pages as $index => $commands ) {
		$commands .= bakery_ordering_packing_pdf_rule( 65, true );
		$commands .= bakery_ordering_packing_pdf_label( 'Packed by:', 36, 48, 9, true );
		$commands .= bakery_ordering_packing_pdf_label( 'Checked by:', 282, 48, 9, true );
		$commands .= "0.33 0.40 0.36 RG 0.35 w 87 47 m 243 47 l S 343 47 m 502 47 l S\n";
		$commands .= bakery_ordering_packing_pdf_label( ( $index + 1 ) . ' / ' . count( $pages ), 545, 48, 8 );
		$id = count( $objects ) + 1;
		$kids[] = $id . ' 0 R';
		$objects[ $id ] = sprintf( '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', $id + 1 );
		$objects[ $id + 1 ] = '<< /Length ' . strlen( $commands ) . " >>\nstream\n" . $commands . 'endstream';
	}
	$objects[2] = '<< /Type /Pages /Count ' . count( $kids ) . ' /Kids [ ' . implode( ' ', $kids ) . ' ] >>';
	$pdf = "%PDF-1.4\n";
	$xref = "0000000000 65535 f \n";
	foreach ( $objects as $id => $object ) {
		$xref .= sprintf( "%010d 00000 n \n", strlen( $pdf ) );
		$pdf .= "$id 0 obj\n$object\nendobj\n";
	}
	$offset = strlen( $pdf );
	$size = count( $objects ) + 1;
	return $pdf . "xref\n0 $size\n$xref" . "trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n$offset\n%%EOF\n";
}

function bakery_ordering_packing_pdf_url( $date ) {
	return add_query_arg( array(
		'action' => 'bakery_ordering_packing_pdf',
		'delivery_date' => $date,
		'_wpnonce' => wp_create_nonce( 'bakery_ordering_packing_pdf_' . $date ),
	), admin_url( 'admin-post.php' ) );
}

function bakery_ordering_handle_packing_pdf() {
	$method = $_SERVER['REQUEST_METHOD'] ?? '';
	$input = 'POST' === $method ? $_POST : $_GET;
	$date = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $input, 'delivery_date' ) );
	if ( ! in_array( $method, array( 'GET', 'POST' ), true ) || ! bakery_ordering_can_manage_orders() ) {
		wp_die( 'Permission denied.', '', array( 'response' => 403 ) );
	}
	if ( ! $date ) {
		wp_die( 'Choose a valid delivery date.', '', array( 'response' => 400 ) );
	}
	check_admin_referer( 'bakery_ordering_packing_pdf_' . $date );
	$rows = array_filter( bakery_ordering_manager_plan_rows( $date, $date ), static function ( $row ) {
		return $row['included'];
	} );
	$groups = bakery_ordering_manager_plan_groups( $rows );
	$heading = bakery_ordering_packing_pdf_text( bakery_ordering_standing_date_label( $date, 'l, F j, Y' ) );
	$entries = 'POST' === $method && is_array( $_POST['packing'] ?? null ) ? $_POST['packing'] : array();
	$pdf = bakery_ordering_packing_pdf_document( bakery_ordering_packing_pdf_pages( $groups, $heading, $entries ) );
	nocache_headers();
	header( 'Content-Type: application/pdf' );
	header( 'Content-Disposition: attachment; filename="hos-bakery-packing-' . $date . '.pdf"' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Content-Length: ' . strlen( $pdf ) );
	echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Generated PDF binary.
	exit;
}
add_action( 'admin_post_bakery_ordering_packing_pdf', 'bakery_ordering_handle_packing_pdf' );
