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
$closure  = $row['closure'] ?? null;
$override = $delivery ? ( (array) get_post_meta( $target['order_id'], '_bo_overrides', true ) )[ $row['date'] ] ?? array() : array();
$resolve = $closure && empty( $override['manager_canceled'] ) && 'moved' !== ( $override['closure_action'] ?? '' )
	&& 'delivered' !== $before && ( ! $order || ! in_array( $order->get_status(), array( 'cancelled', 'failed', 'refunded' ), true ) );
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
	'closed' => 'This delivery cannot be fulfilled because the bakery is closed.',
	'invalid_date' => 'Choose a future or current open date without a fulfilled order.',
	'stale' => 'This closure has already changed. Review the latest details.',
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
<?php if ( ! $print ) : ?>
	<?php if ( ! empty( $history_back_url ) ) : ?>
		<a class="bo-manager-order-back" href="<?php echo esc_url( $history_back_url ); ?>">← Back to order history</a>
	<?php else : ?>
		<a class="bo-manager-order-back" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-incoming' ) ); ?>">← Back to orders</a>
	<?php endif; ?>
<?php endif; ?>
<?php if ( $print ) : ?>
	<div class="bo-manager-order bo-order-print-toolbar">
		<div class="bo-manager-order-actions">
			<a class="bo-button" href="<?php echo esc_url( $detail ); ?>">Back to order</a>
			<button class="bo-button bo-primary" type="button" data-bo-print hidden>Print order</button>
		</div>
		<noscript><p class="bo-manager-print-help">Use your browser’s Print command to print this order.</p></noscript>
	</div>
	<?php require __DIR__ . '/manager-order-print.php'; ?>
	<?php return; ?>
<?php endif; ?>
<section class="bo-card bo-manager-order">
	<div class="bo-manager-order-header">
		<h2><?php echo esc_html( $row['name'] ); ?></h2>
		<div class="bo-manager-order-actions">
			<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-incoming', $target + array( 'print' => '1' ) ) ); ?>"><?php echo bakery_ordering_icon( 'box' ); ?> Print order</a>
			<a class="bo-button" href="<?php echo esc_url( bakery_ordering_issue_manager_url( $target + array( 'create' => '1' ) ) ); ?>">Refund</a>
			<?php if ( ! $flag && ( ( $next && ! $closure ) || 'flagged' !== $before ) ) : ?>
				<div class="bo-manager-order-decisions">
					<?php if ( 'flagged' !== $before ) : ?>
						<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-incoming', $target + array( 'flag' => '1' ) ) ); ?>">Flag order</a>
					<?php endif; ?>
					<?php if ( $next && ! $closure ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php bakery_ordering_manager_fulfillment_fields( $target, $before, $next ); ?>
							<button class="bo-button bo-primary" type="submit"><?php echo esc_html( $statuses[ $before ][2] ?: 'Confirm order' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
	<?php if ( $closure && ! $print ) : ?>
		<p class="bo-manager-closure-banner" role="status"><strong><?php echo esc_html( sprintf( 'Shop closed on %s (%s) — this delivery cannot go out on this date.', bakery_ordering_standing_date_label( $row['date'], 'D, M j' ), $closure['label'] ) ); ?></strong></p>
	<?php endif; ?>
	<?php if ( ! $print && 0 === strpos( $notice, 'closure_' ) ) : ?>
		<p class="bo-manager-notice" role="status"><?php echo esc_html( false !== strpos( $notice, '_mail_failed' ) ? 'Change saved, but the email could not be sent. Contact the customer directly.' : 'Closure update saved.' ); ?></p>
	<?php endif; ?>
	<?php
	$refund_notice = ! $print && function_exists( 'bakery_ordering_manager_refund_notice_for_order' )
		? bakery_ordering_manager_refund_notice_for_order( $target, absint( bakery_ordering_customer_input( $_GET, 'refund_report' ) ), $notice )
		: '';
	?>
	<?php if ( $refund_notice ) : ?>
		<p class="bo-manager-notice" role="status"><?php echo esc_html( $refund_notice ); ?></p>
	<?php endif; ?>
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
			<div><dt>Payment</dt><dd>
				<?php
				if ( ! $order ) {
					$payment_label = 'No linked WooCommerce order';
				} elseif ( 'cod' === $order->get_payment_method() && in_array( $order->get_status(), array( 'processing', 'on-hold' ), true ) ) {
					$payment_label = $order->get_payment_method_title() ?: 'Cash on delivery';
				} elseif ( $order->is_paid() ) {
					$payment_label = 'Paid';
				} elseif ( 'pending' === $order->get_status() ) {
					$payment_label = 'Awaiting payment';
				} else {
					$payment_label = wc_get_order_status_name( $order->get_status() );
				}
				echo esc_html( $payment_label );
				?>
			</dd></div>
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
	<?php endif; ?>

	<?php if ( ! $print && $resolve ) :
		$today = bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' );
		$previous = ( new DateTimeImmutable( $row['date'], wp_timezone() ) )->modify( '-1 day' );
		while ( bakery_ordering_is_closed( $previous->format( 'Y-m-d' ) ) ) {
			$previous = $previous->modify( '-1 day' );
		}
		$default_date = $previous->format( 'Y-m-d' );
		if ( $default_date < $today ) {
			$next_day = new DateTimeImmutable( $today, wp_timezone() );
			while ( bakery_ordering_is_closed( $next_day->format( 'Y-m-d' ) ) ) {
				$next_day = $next_day->modify( '+1 day' );
			}
			$default_date = $next_day->format( 'Y-m-d' );
		}
		$actions = $delivery
			? array( 'cancel' => 'Cancel this delivery & notify customer', 'move' => 'Move delivery to an open day & notify customer', 'notice' => 'Send closure notice only' )
			: array( 'move' => 'Reschedule delivery date & notify customer', 'cancel' => 'Cancel order & notify customer', 'notice' => 'Send closure notice only' );
		$customer_request = bakery_ordering_customer_closure_request( $target, $row['date'], $order );
		if ( $customer_request ) {
			$requested_action = $customer_request['decision'];
			$label = 'move' === $requested_action ? 'Approve requested date' : 'Confirm requested cancellation';
			$actions = array( $requested_action => $label ) + $actions;
			if ( 'move' === $requested_action ) {
				$default_date = $customer_request['new_date'];
			}
		}
		?>
		<section class="bo-manager-closure-panel">
			<h3>Resolve closure conflict</h3>
			<?php if ( $customer_request ) : ?>
				<p class="bo-manager-closure-banner"><?php echo esc_html( 'move' === $customer_request['decision']
					? sprintf( 'The customer requested delivery on %s.', bakery_ordering_standing_date_label( $default_date, 'l, M j, Y' ) )
					: 'The customer requested cancellation for this delivery.' ); ?></p>
			<?php endif; ?>
			<?php $notice_at = $override['notice_sent_at'] ?? $row['closure_notice_at'] ?? ''; ?>
			<?php if ( $notice_at ) :
				$notice_time = DateTimeImmutable::createFromFormat( DATE_ATOM, $notice_at );
				?>
				<p>Notice sent <?php echo esc_html( $notice_time ? wp_date( 'M j, Y g:i a', $notice_time->getTimestamp() ) : $notice_at ); ?></p>
			<?php endif; ?>
			<?php require __DIR__ . '/manager-closure-actions.php'; ?>
		</section>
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
		$overrides = (array) get_post_meta( $target['order_id'], '_bo_overrides', true );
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
			$closure_labels = array(
				'closure_canceled_by_manager' => 'Delivery canceled by bakery for closure',
				'closure_moved_by_manager'    => 'Delivery moved by bakery',
				'calendar_moved_by_manager'   => 'Delivery moved by bakery',
				'closure_notice_sent'         => 'Closure notice sent',
			);
			$label  = $closure_labels[ $action ] ?? ( isset( $statuses[ $state ] ) ? $statuses[ $state ][0] : ucwords( str_replace( '_', ' ', $action ) ) );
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
