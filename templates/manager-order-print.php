<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$doc_customer_id = (int) ( $row['customer_id'] ?? 0 );
$doc_profile     = $doc_customer_id ? get_user_meta( $doc_customer_id, bakery_ordering_customer_meta_key(), true ) : array();
$doc_profile     = is_array( $doc_profile ) ? $doc_profile : array();
$doc_user        = $doc_customer_id ? get_userdata( $doc_customer_id ) : false;
$doc_first       = static function ( ...$values ) {
	foreach ( $values as $value ) {
		if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
			return trim( (string) $value );
		}
	}
	return '';
};
$doc_user_meta = static function ( $key ) use ( $doc_customer_id ) {
	return $doc_customer_id ? get_user_meta( $doc_customer_id, $key, true ) : '';
};
$doc_business = $doc_first( $doc_profile['business'] ?? '', $order ? $order->get_billing_company() : '', $row['customer'] );
$doc_contact  = $doc_first( $doc_profile['contact'] ?? '', $order ? trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) : '' );
$doc_email    = $doc_first( $order ? $order->get_billing_email() : '', $doc_user ? $doc_user->user_email : '' );
$doc_phone    = $doc_first( $doc_profile['phone'] ?? '', $order ? $order->get_billing_phone() : '', $doc_user_meta( 'billing_phone' ) );

$doc_address_source = $order && '' !== trim( (string) $order->get_billing_address_1() ) ? 'order' : 'user';
$doc_field = static function ( $field ) use ( $doc_address_source, $order, $doc_user_meta ) {
	if ( 'order' === $doc_address_source ) {
		$getter = 'get_billing_' . $field;
		return trim( (string) $order->$getter() );
	}
	$value = $doc_user_meta( 'billing_' . $field );
	return is_scalar( $value ) ? trim( (string) $value ) : '';
};
$doc_region  = trim( $doc_field( 'state' ) . ' ' . $doc_field( 'postcode' ) );
$doc_city    = implode( ', ', array_filter( array( $doc_field( 'city' ), $doc_region ), 'strlen' ) );
$doc_address = array_values( array_filter( array( $doc_field( 'address_1' ), $doc_field( 'address_2' ), $doc_city ), 'strlen' ) );
if ( ! $doc_address && '' !== $doc_first( $doc_profile['address'] ?? '' ) ) {
	$doc_address[] = $doc_first( $doc_profile['address'] );
}

if ( ! $order ) {
	$doc_payment = 'No linked WooCommerce order';
} elseif ( 'cod' === $order->get_payment_method() && in_array( $order->get_status(), array( 'processing', 'on-hold' ), true ) ) {
	$doc_payment = $order->get_payment_method_title() ?: 'Cash on delivery';
} elseif ( $order->is_paid() ) {
	$doc_payment = 'Paid';
} elseif ( 'pending' === $order->get_status() ) {
	$doc_payment = 'Awaiting payment';
} else {
	$doc_payment = wc_get_order_status_name( $order->get_status() );
}

$doc_created = $order ? $order->get_date_created() : null;
$doc_money   = static function ( $amount ) use ( $order ) {
	$html = wc_price( (float) $amount, array( 'currency' => $order->get_currency() ) );
	return html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
};
?>
<article class="bo-order-doc" aria-label="<?php echo esc_attr( $row['name'] ); ?>">
	<header class="bo-order-doc-header">
		<div class="bo-order-doc-brand">
			<div class="bo-order-doc-wordmark">Hos Bakery</div>
			<div class="bo-order-doc-brand-label">Wholesale Order</div>
		</div>
		<div class="bo-order-doc-reference">
			<div class="bo-order-doc-label"><?php echo $order ? 'Order' : 'Standing order'; ?></div>
			<div class="bo-order-doc-number">#<?php echo esc_html( $order ? $order->get_order_number() : $row['number'] ); ?></div>
			<?php if ( $doc_created ) : ?><div class="bo-order-doc-placed">Placed <?php echo esc_html( wp_date( 'F j, Y', $doc_created->getTimestamp(), wp_timezone() ) ); ?></div><?php endif; ?>
		</div>
	</header>

	<div class="bo-order-doc-info">
		<section class="bo-order-doc-col">
			<div class="bo-order-doc-label">Customer</div>
			<div class="bo-order-doc-strong"><?php echo esc_html( $doc_business ); ?></div>
			<?php if ( '' !== $doc_contact && $doc_contact !== $doc_business ) : ?><div><?php echo esc_html( $doc_contact ); ?></div><?php endif; ?>
			<?php if ( '' !== $doc_email ) : ?><div><?php echo esc_html( $doc_email ); ?></div><?php endif; ?>
			<?php if ( '' !== $doc_phone ) : ?><div><?php echo esc_html( $doc_phone ); ?></div><?php endif; ?>
			<?php if ( $doc_address ) : ?>
				<div class="bo-order-doc-address">
					<?php foreach ( $doc_address as $doc_line ) : ?><div><?php echo esc_html( $doc_line ); ?></div><?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>
		<section class="bo-order-doc-col">
			<div class="bo-order-doc-label">Delivery</div>
			<div class="bo-order-doc-strong"><?php echo esc_html( $row['date'] ? bakery_ordering_standing_date_label( $row['date'], 'l, F j, Y' ) : 'No delivery date recorded' ); ?></div>
			<div>Fulfillment: <?php echo esc_html( $statuses[ $before ][0] ); ?></div>
			<?php if ( ! empty( $row['status'] ) ) : ?><div><?php echo esc_html( $row['status'] ); ?></div><?php endif; ?>
		</section>
		<section class="bo-order-doc-col">
			<div class="bo-order-doc-label">Payment</div>
			<div class="bo-order-doc-strong"><?php echo esc_html( $doc_payment ); ?></div>
		</section>
	</div>
	<section class="bo-order-doc-items">
		<div class="bo-order-doc-label">Items</div>
		<table class="bo-order-doc-table">
			<thead>
				<tr>
					<th scope="col">Item</th>
					<th scope="col" class="bo-order-doc-num">Quantity</th>
					<?php if ( $order ) : ?>
						<th scope="col" class="bo-order-doc-num">Unit price</th>
						<th scope="col" class="bo-order-doc-num">Amount</th>
					<?php endif; ?>
				</tr>
			</thead>
			<tbody>
				<?php if ( $order ) : ?>
					<?php foreach ( $order->get_items() as $doc_item ) : ?>
						<?php
						$doc_qty    = (float) $doc_item->get_quantity();
						$doc_amount = (float) $doc_item->get_subtotal();
						$doc_unit   = $doc_qty > 0 ? $doc_amount / $doc_qty : 0;
						?>
						<tr>
							<td><?php echo esc_html( $doc_item->get_name() ); ?></td>
							<td class="bo-order-doc-num"><?php echo esc_html( number_format_i18n( $doc_qty, floor( $doc_qty ) == $doc_qty ? 0 : 2 ) ); ?></td>
							<td class="bo-order-doc-num"><?php echo esc_html( $doc_money( $doc_unit ) ); ?></td>
							<td class="bo-order-doc-num"><?php echo esc_html( $doc_money( $doc_amount ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php else : ?>
					<?php foreach ( $items as list( $doc_name, $doc_quantity ) ) : ?>
						<tr>
							<td><?php echo esc_html( $doc_name ); ?></td>
							<td class="bo-order-doc-num"><?php echo esc_html( $doc_quantity ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				<?php if ( empty( $items ) ) : ?>
					<tr><td colspan="<?php echo $order ? '4' : '2'; ?>">No items available.</td></tr>
				<?php endif; ?>
			</tbody>
		</table>
		<?php if ( $delivery && ! empty( $delivery['invalid_products'] ) && ! $order ) : ?><p class="bo-order-doc-warning">Some scheduled items need product review.</p><?php endif; ?>
	</section>
	<?php if ( $order ) : ?>
		<?php
		$doc_fees     = (float) $order->get_total_fees();
		$doc_discount = (float) $order->get_total_discount();
		$doc_shipping = (float) $order->get_shipping_total();
		$doc_tax      = (float) $order->get_total_tax();
		?>
		<dl class="bo-order-doc-totals">
			<div><dt>Subtotal</dt><dd><?php echo esc_html( $doc_money( $order->get_subtotal() ) ); ?></dd></div>
			<?php if ( 0.0 !== $doc_discount ) : ?><div><dt>Discount</dt><dd><?php echo esc_html( '−' . $doc_money( $doc_discount ) ); ?></dd></div><?php endif; ?>
			<?php if ( 0.0 !== $doc_fees || $order->get_fees() ) : ?><div><dt>Fees</dt><dd><?php echo esc_html( $doc_money( $doc_fees ) ); ?></dd></div><?php endif; ?>
			<?php if ( 0.0 !== $doc_shipping ) : ?><div><dt>Shipping</dt><dd><?php echo esc_html( $doc_money( $doc_shipping ) ); ?></dd></div><?php endif; ?>
			<div><dt>Tax</dt><dd><?php echo esc_html( $doc_money( $doc_tax ) ); ?></dd></div>
			<div class="bo-order-doc-total"><dt>Total</dt><dd><?php echo esc_html( $doc_money( $order->get_total() ) ); ?></dd></div>
		</dl>
	<?php endif; ?>

	<?php
	$doc_notes = $order ? array( $order->get_customer_note() ) : array();
	if ( $delivery ) {
		$doc_overrides = (array) get_post_meta( $target['order_id'], '_bo_overrides', true );
		$doc_notes[]   = $doc_overrides[ $row['date'] ]['note'] ?? '';
	}
	$doc_notes = array_filter( $doc_notes, static function ( $doc_note ) {
		return is_scalar( $doc_note ) && '' !== trim( (string) $doc_note );
	} );
	?>
	<?php if ( $doc_notes ) : ?>
		<section class="bo-order-doc-notes">
			<div class="bo-order-doc-label">Notes</div>
			<?php foreach ( $doc_notes as $doc_note ) : ?><p><?php echo esc_html( (string) $doc_note ); ?></p><?php endforeach; ?>
		</section>
	<?php endif; ?>

	<footer class="bo-order-doc-footer">
		<span>Thank you for ordering from Hos Bakery.</span>
		<span>Printed on <?php echo esc_html( wp_date( 'F j, Y', null, wp_timezone() ) ); ?></span>
	</footer>
</article>
