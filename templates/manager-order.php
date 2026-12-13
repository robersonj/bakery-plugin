<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$row      = $record['row'];
$order    = $record['order'];
$delivery = $record['delivery'] ?? null;
$statuses = bakery_ordering_fulfillment_statuses();
$before   = $row['fulfillment'];
$next     = bakery_ordering_manager_fulfillment_next( $before );
$detail   = bakery_ordering_manager_url( 'manager-incoming', $target );
$flag     = ! $print && 'flagged' !== $before && '1' === bakery_ordering_customer_input( $_GET, 'flag' );
$notice   = bakery_ordering_customer_input( $_GET, 'bo_result' );
$success  = array(
	'confirmed'     => '%s confirmed.',
	'in_production' => '%s marked in production.',
	'delivered'     => '%s marked delivered.',
	'flagged'       => '%s flagged.',
);
$errors = array(
	'stale'       => 'This order’s fulfillment status changed. Review the latest details and try again.',
	'invalid'     => 'That change could not be applied. Flagging requires a reason.',
	'busy'        => 'Another update is in progress. Try again.',
	'save_failed' => 'The update could not be saved. Try again.',
	'unavailable' => 'This order or delivery is unavailable.',
);
$items = array();
if ( $order ) {
	foreach ( $order->get_items() as $item ) {
		$items[] = array( $item->get_name(), $item->get_quantity() );
	}
} elseif ( $delivery ) {
	foreach ( $delivery['items'] as $product_id => $quantity ) {
		$items[] = array( get_the_title( $product_id ), bakery_ordering_standing_unit( $product_id, $quantity ) );
	}
}
?>
<section class="bo-card bo-manager-order">
	<?php if ( $print ) : ?>
		<div class="bo-manager-order-actions">
			<a class="bo-button" href="<?php echo esc_url( $detail ); ?>">Back to order</a>
			<button class="bo-button bo-primary" type="button" data-bo-print hidden>Print order</button>
		</div>
		<noscript><p class="bo-manager-print-help">Use your browser’s Print command to print this order.</p></noscript>
	<?php else : ?>
		<div class="bo-manager-order-actions">
			<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-incoming' ) ); ?>">Back to incoming orders</a>
			<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-incoming', $target + array( 'print' => '1' ) ) ); ?>"><?php echo bakery_ordering_icon( 'box' ); ?> Print order</a>
			<a class="bo-button" href="<?php echo esc_url( bakery_ordering_issue_manager_url( $target + array( 'create' => '1' ) ) ); ?>"><?php echo bakery_ordering_icon( 'help' ); ?> Open refund request</a>
		</div>
	<?php endif; ?>
	<h2><?php echo esc_html( $row['name'] ); ?></h2>
	<?php if ( ! $print && isset( $success[ $notice ] ) && $notice === $before ) : ?>
		<p class="bo-manager-notice" role="status"><?php echo esc_html( sprintf( $success[ $notice ], $row['name'] ) ); ?></p>
	<?php elseif ( ! $print && isset( $errors[ $notice ] ) ) : ?>
		<p class="bo-manager-notice bo-manager-error" role="alert"><?php echo esc_html( $errors[ $notice ] ); ?></p>
	<?php endif; ?>
	<dl class="bo-manager-order-facts">
		<div><dt>Customer</dt><dd>
			<?php if ( $row['customer_id'] && ! $print ) : ?>
				<a href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-incoming', array( 'customer' => $row['customer_id'] ) ) ); ?>"><?php echo esc_html( $row['customer'] ); ?></a>
			<?php else : ?>
				<?php echo esc_html( $row['customer'] ); ?>
			<?php endif; ?>
		</dd></div>
		<div><dt>Delivery date</dt><dd><?php echo esc_html( $row['date'] ? bakery_ordering_standing_date_label( $row['date'], 'l, F j, Y' ) : 'No delivery date recorded' ); ?></dd></div>
		<div><dt>Fulfillment</dt><dd class="bo-manager-status"><?php echo bakery_ordering_icon( $statuses[ $before ][1] ); ?> <?php echo esc_html( $statuses[ $before ][0] ); ?></dd></div>
		<?php if ( ! $print ) : ?>
			<div><dt>Payment</dt><dd><?php echo esc_html( $order ? ( $order->is_paid() ? 'Paid · ' : '' ) . 'WooCommerce ' . wc_get_order_status_name( $order->get_status() ) : 'No linked WooCommerce order' ); ?></dd></div>
		<?php endif; ?>
	</dl>
	<?php if ( ! empty( $row['status'] ) ) : ?><p><?php echo bakery_ordering_icon( 'calendar' ); ?> <?php echo esc_html( $row['status'] ); ?></p><?php endif; ?>

	<?php if ( ! $print && $flag ) : ?>
		<form class="bo-manager-flag" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<h3>Flag this order?</h3>
			<?php bakery_ordering_manager_fulfillment_fields( $target, $before, 'flagged' ); ?>
			<label>Reason for flagging<textarea name="reason" rows="3" required></textarea></label>
			<div class="bo-manager-order-actions">
				<button class="bo-button bo-primary" type="submit">Confirm flag</button>
				<a class="bo-button" href="<?php echo esc_url( $detail ); ?>">Cancel</a>
			</div>
		</form>
	<?php elseif ( ! $print ) : ?>
		<div class="bo-manager-order-actions">
			<?php if ( $next ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php bakery_ordering_manager_fulfillment_fields( $target, $before, $next ); ?>
					<button class="bo-button bo-primary" type="submit"><?php echo esc_html( $statuses[ $before ][2] ?: 'Confirm order' ); ?></button>
				</form>
			<?php endif; ?>
			<?php if ( 'flagged' !== $before ) : ?>
				<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-incoming', $target + array( 'flag' => '1' ) ) ); ?>"><?php echo bakery_ordering_icon( 'help' ); ?> Flag order</a>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<h3>Items</h3>
	<?php if ( $items ) : ?>
		<table class="bo-manager-items">
			<thead><tr><th scope="col">Product</th><th scope="col">Quantity</th></tr></thead>
			<tbody>
				<?php foreach ( $items as list( $name, $quantity ) ) : ?>
					<tr><th scope="row"><?php echo esc_html( $name ); ?></th><td><?php echo esc_html( $quantity ); ?></td></tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php else : ?><p>No items available.</p><?php endif; ?>
	<?php if ( $delivery && $delivery['invalid_products'] && ! $order ) : ?><p>Some scheduled items need product review.</p><?php endif; ?>
	<h3>Notes</h3>
	<?php
	$notes = $order ? array( $order->get_customer_note() ) : array();
	if ( $delivery ) {
		$overrides = get_post_meta( $target['order_id'], '_bo_overrides', true );
		$notes[]   = $overrides[ $row['date'] ]['note'] ?? '';
	}
	$notes = array_filter( $notes );
	?>
	<?php if ( ! $notes ) : ?><p>No delivery notes.</p><?php endif; ?>
	<?php foreach ( $notes as $note ) : ?><p class="bo-manager-note"><?php echo esc_html( $note ); ?></p><?php endforeach; ?>
</section>

<?php if ( ! $print ) :
	$history = array();
	if ( $delivery ) {
		$events = (array) get_post_meta( $target['order_id'], '_bo_history', true );
		foreach ( array_reverse( $events ) as $event ) {
			if ( isset( $event['date'] ) && $row['date'] !== $event['date'] ) {
				continue;
			}
			$action = $event['action'] ?? '';
			$state  = str_replace( 'fulfillment_', '', $action );
			$label  = isset( $statuses[ $state ] ) ? $statuses[ $state ][0] : ucwords( str_replace( '_', ' ', $action ) );
			$actor  = ! empty( $event['by'] ) ? get_userdata( $event['by'] ) : false;
			$when   = DateTimeImmutable::createFromFormat( DATE_ATOM, $event['at'] ?? '' );
			$reason = $event['reason'] ?? $event['note'] ?? '';
			$history[] = array(
				$label . ( $actor ? ' · ' . $actor->display_name : '' ) . ( $reason ? "\n" . $reason : '' ),
				$when ? $when->getTimestamp() : 0,
			);
		}
	}
	if ( $order ) {
		foreach ( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ) as $note ) {
			$history[] = array( wp_strip_all_tags( $note->content ), $note->date_created ? $note->date_created->getTimestamp() : 0 );
		}
	}
	usort( $history, static function ( $a, $b ) { return $b[1] <=> $a[1]; } );
	?>
	<section class="bo-card bo-manager-order-history">
		<h2>History</h2>
		<?php if ( ! $history ) : ?><p>No history recorded.</p><?php else : ?>
			<ul class="bo-manager-activity">
				<?php foreach ( $history as list( $entry, $timestamp ) ) : ?>
					<li><span class="bo-manager-note"><?php echo esc_html( $entry ); ?></span>
						<?php if ( $timestamp ) : ?><time datetime="<?php echo esc_attr( wp_date( DATE_ATOM, $timestamp ) ); ?>"><?php echo esc_html( wp_date( 'M j, Y g:i a', $timestamp ) ); ?></time><?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>
<?php endif; ?>
