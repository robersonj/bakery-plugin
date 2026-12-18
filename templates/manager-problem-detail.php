<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$report = $active_report;
$open = in_array( $report['status'], array( 'new', 'in_review' ), true );
$actions = bakery_ordering_issue_actions();
$base = $queue_args + array( 'report' => $id );
$token = bakery_ordering_customer_input( $_GET, 'confirmation' );
$entry = $open && $token ? bakery_ordering_issue_confirmation( $id, $token ) : null;
$decision = bakery_ordering_customer_input( $_GET, 'decision' );
$allowed = array( 'handled', 'credit', 'redeliver', 'decline' );
$order = bakery_ordering_issue_resolution_order( $report );
if ( bakery_ordering_can_issue_refunds() && ( $order || 'standing' === $report['target']['source'] ) ) {
	$allowed[] = 'refund';
}
if ( ! empty( $report['refund_attempt'] ) ) {
	$allowed = bakery_ordering_can_issue_refunds() ? array( 'reconcile' ) : array();
}
$line_form = $open && $report['items'] && empty( $report['refund_attempt'] );
if ( $line_form ) {
	$allowed = array();
}
$waiting = bakery_ordering_manager_waiting_label( $report['created_at'] ?? 0, $now->getTimestamp() );
$close_url = bakery_ordering_issue_manager_url( $queue_args );
?>
<div class="bo-workspace-overlay" aria-hidden="true"></div>
<section class="bo-workspace-drawer bo-issue-detail" data-bo-drawer role="dialog" aria-modal="true" aria-labelledby="bo-issue-title">
	<header class="bo-workspace-drawer-header">
		<div>
			<h2 id="bo-issue-title" tabindex="-1"><?php echo esc_html( 'Problem · ' . bakery_ordering_issue_customer_label( $report ) ); ?></h2>
			<p><?php echo esc_html( $report['order_name'] . ' · ' . ( $open ? $waiting : $statuses[ $report['status'] ] ) ); ?></p>
		</div>
		<a class="bo-button" data-bo-close-drawer href="<?php echo esc_url( $close_url ); ?>"><span aria-hidden="true">×</span> Close</a>
	</header>
	<div class="bo-workspace-drawer-body">
	<?php bakery_ordering_issue_render_notice(); ?>
	<section class="bo-workspace-form-card">
		<dl class="bo-manager-order-facts bo-issue-key-facts">
			<div><dt>Customer</dt><dd><?php echo esc_html( bakery_ordering_issue_customer_label( $report ) ); ?></dd></div>
			<div><dt>Order or delivery</dt><dd><a href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-incoming', $report['target'] ) ); ?>"><?php echo esc_html( $report['order_name'] ); ?></a></dd></div>
			<div><dt>Reported</dt><dd><?php echo ! empty( $report['created_at'] ) ? esc_html( wp_date( 'D, M j g:i a', $report['created_at'] ) ) : 'Date unavailable'; ?></dd></div>
			<div><dt>Status</dt><dd><?php echo esc_html( bakery_ordering_issue_display_status( $report ) ); ?></dd></div>
		</dl>
	</section>


	<?php if ( ! empty( $report['refund_attempt'] ) ) : ?>
		<div class="bo-manager-notice bo-manager-error" role="alert">
			<p>Check the WooCommerce order and the payment provider for this refund before taking further action.</p>
			<?php if ( ! empty( $report['refund_attempt']['error'] ) ) : ?><p><?php echo esc_html( $report['refund_attempt']['error'] ); ?></p><?php endif; ?>
		</div>
	<?php endif; ?>

	<section class="bo-workspace-form-card">
	<h3>Ordered vs received</h3>
	<?php if ( ! $report['items'] ) : ?><p>No item quantities were entered on this manager-created request.</p><?php else : ?>
		<div class="bo-issue-table"><table class="bo-manager-items">
			<thead><tr><th scope="col">Item</th><th scope="col">Ordered</th><th scope="col">Received / Problem</th></tr></thead>
			<tbody><?php foreach ( $report['items'] as $item ) : ?>
				<tr class="bo-issue-affected-line"><th scope="row"><?php echo esc_html( $item['name'] ); ?></th>
					<td><?php echo esc_html( bakery_ordering_plan_quantity( array( 'qty' => $item['ordered_qty'], 'unit' => $item['unit'] ?? '' ) ) ); ?></td>
					<td><?php echo esc_html( bakery_ordering_issue_problem_summary( $item ) ); ?></td></tr>
			<?php endforeach; ?></tbody>
		</table></div>
	<?php endif; ?>
	</section>
	<section class="bo-workspace-form-card">
	<dl class="bo-manager-order-facts">
		<div><dt>Preferred outcome</dt><dd><?php echo esc_html( bakery_ordering_issue_outcomes()[ $report['outcome'] ] ); ?></dd></div>
		<?php if ( $report['delivery_date'] ) : ?><div><dt>Delivery date</dt><dd><?php echo esc_html( bakery_ordering_standing_date_label( $report['delivery_date'], 'M j, Y' ) ); ?></dd></div><?php endif; ?>
	</dl>
	<h3><?php echo $report['manager_filed'] ? 'Request note' : 'Customer note'; ?></h3>
	<p class="bo-manager-note"><?php echo esc_html( $report['note'] ?: 'No note provided.' ); ?></p>
	<?php if ( $report['photo'] ) :
		$photo_url = bakery_ordering_issue_photo_url( $id );
		?>
		<figure class="bo-issue-photo">
			<img src="<?php echo esc_url( $photo_url ); ?>" alt="Photo attached to this report" loading="lazy">
			<figcaption><a class="bo-button" href="<?php echo esc_url( $photo_url ); ?>"><?php echo bakery_ordering_icon( 'box' ); ?> Open photo</a></figcaption>
		</figure>
	<?php endif; ?>

	</section>
	<?php if ( $line_form && ! $entry ) : ?>
		<?php require __DIR__ . '/manager-problem-line-form.php'; ?>
	<?php elseif ( $entry && ( isset( $entry['decision']['lines'] ) || in_array( $entry['decision']['type'], $allowed, true ) ) ) :
		$pending = $entry['decision'];
		?>
		<section class="bo-issue-decision">
			<h3><?php echo esc_html( isset( $pending['lines'] ) ? 'Review item decisions' : $actions[ $pending['type'] ] . '?' ); ?></h3>
			<?php if ( isset( $pending['lines'] ) ) : ?>
				<ul><?php foreach ( $pending['lines'] as $key => $line ) :
					$item = $report['items'][ $key ];
					switch ( $line['type'] ) {
						case 'refund':
							$text = 'Refund ' . bakery_ordering_issue_amount_label( $line ) . ' for ' . $line['qty'] . ' · ' . array(
								'gateway' => 'Return through the original payment method',
								'manual' => 'Record a manual refund in WooCommerce',
								'record' => 'Record for the bakery to return separately',
							)[ $pending['refund_method'] ];
							break;
						case 'credit':
							$text = 'Record store credit of ' . bakery_ordering_issue_amount_label( $line );
							break;
						case 'redeliver':
							$text = 'Re-deliver ' . $line['qty'] . ' on ' . bakery_ordering_standing_date_label( $line['redelivery_date'], 'l, F j, Y' );
							break;
						default:
							$text = 'decline' === $line['type'] ? 'Decline' : 'No action needed';
					}
					?>
					<li><strong><?php echo esc_html( $item['name'] . ' (' . bakery_ordering_issue_problem_summary( $item ) . ')' ); ?></strong>
						<?php echo esc_html( $text ); ?>
						<?php if ( isset( $line['redelivery_date'] ) && bakery_ordering_is_closed( $line['redelivery_date'] ) ) : ?>
							<p class="bo-manager-notice bo-manager-error">The bakery is closed on this date. This re-delivery will be flagged and excluded from production totals.</p>
						<?php endif; ?>
					</li>
				<?php endforeach; ?></ul>
				<?php if ( isset( $pending['credit_total'] ) ) : ?><p><?php echo esc_html( 'Total credit ' . $pending['credit_total'] . ' ' . $pending['currency'] ); ?></p><?php endif; ?>
			<?php endif; ?>
			<?php if ( isset( $pending['amount'] ) ) : ?><p>Total refund <strong><?php echo esc_html( bakery_ordering_issue_amount_label( $pending ) ); ?></strong></p><?php endif; ?>
			<?php if ( isset( $pending['refund_method'] ) ) : ?>
				<p><?php echo esc_html( 'gateway' === $pending['refund_method'] ? 'This will send the refund through the original payment gateway.' : 'This will record the refund. Return the funds separately.' ); ?></p>
			<?php elseif ( isset( $pending['redelivery_items'] ) ) : ?>
				<p><?php echo esc_html( bakery_ordering_standing_date_label( $pending['redelivery_date'], 'l, F j, Y' ) ); ?></p>
				<?php if ( isset( $pending['redelivery_date'] ) && bakery_ordering_is_closed( $pending['redelivery_date'] ) ) : ?>
					<p class="bo-manager-notice bo-manager-error">The bakery is closed on this date. This re-delivery will be flagged and excluded from production totals.</p>
				<?php endif; ?>
				<ul><?php foreach ( $pending['redelivery_items'] as $item ) : ?><li><?php echo esc_html( $item['name'] . ' · ' . $item['qty'] . ( $item['unit'] ? ' ' . $item['unit'] : '' ) ); ?></li><?php endforeach; ?></ul>
			<?php endif; ?>
			<?php if ( $pending['customer_note'] ) : ?><p class="bo-manager-note"><?php echo esc_html( $pending['customer_note'] ); ?></p><?php endif; ?>
			<form class="bo-manager-order-actions" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'bakery_ordering_issue_resolution_' . $id . ':' . $token, '_wpnonce', false ); ?>
				<input type="hidden" name="action" value="bakery_ordering_issue_resolution">
				<input type="hidden" name="report" value="<?php echo esc_attr( $id ); ?>">
				<input type="hidden" name="confirmation" value="<?php echo esc_attr( $token ); ?>">
				<button class="bo-button bo-primary" type="submit">Confirm &amp; apply</button>
				<a class="bo-button" href="<?php echo esc_url( bakery_ordering_issue_manager_url( $base ) ); ?>">Cancel</a>
			</form>
		</section>
	<?php elseif ( $open && in_array( $decision, $allowed, true ) ) : ?>
		<section class="bo-issue-decision">
			<h3><?php echo esc_html( $actions[ $decision ] ); ?></h3>
			<form class="bo-issue-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'bakery_ordering_issue_resolution_' . $id . ':', '_wpnonce', false ); ?>
				<input type="hidden" name="action" value="bakery_ordering_issue_resolution">
				<input type="hidden" name="report" value="<?php echo esc_attr( $id ); ?>">
				<input type="hidden" name="decision" value="<?php echo esc_attr( $decision ); ?>">
				<?php if ( in_array( $decision, array( 'refund', 'credit' ), true ) ) : ?>
					<label>Amount<?php if ( $order ) : ?> (<?php echo esc_html( $order->get_currency() ); ?>)<?php endif; ?>
						<input type="text" inputmode="decimal" name="amount" required>
					</label>
				<?php endif; ?>
				<?php if ( 'refund' === $decision && $order ) :
					$gateway = bakery_ordering_issue_refund_gateway( $order );
					?>
					<p><?php echo esc_html( 'Remaining refundable amount ' . $order->get_remaining_refund_amount() . ' ' . $order->get_currency() ); ?></p>
					<label>Refund method<select name="refund_method" required>
						<option value="">Choose refund method</option>
						<?php if ( $gateway ) : ?><option value="gateway"><?php echo esc_html( 'Return via ' . $gateway->get_title() ); ?></option><?php endif; ?>
						<option value="manual">Record as manual refund</option>
					</select></label>
					<?php if ( ! $gateway ) : ?><p>Automatic refunds are unavailable for this order.</p><?php endif; ?>
				<?php elseif ( 'refund' === $decision ) : ?><p>Record only. Standing delivery refunds are handled outside WooCommerce.</p>
				<?php elseif ( 'credit' === $decision ) : ?><p>This records an amount for the bakery. It does not add a store balance.</p>
				<?php elseif ( 'redeliver' === $decision ) : ?>
					<label>Re-delivery date<input type="date" name="redelivery_date" min="<?php echo esc_attr( $now->format( 'Y-m-d' ) ); ?>" required></label>
					<?php foreach ( $report['items'] as $key => $item ) : ?>
						<label><?php echo esc_html( 'Quantity to re-deliver · ' . $item['name'] ); ?>
							<input type="number" name="redelivery_qty[<?php echo esc_attr( $key ); ?>]" min="0" max="<?php echo esc_attr( $item['ordered_qty'] ); ?>" step="any" inputmode="decimal">
						</label>
					<?php endforeach; ?>
				<?php endif; ?>
				<?php if ( 'reconcile' !== $decision ) : ?>
					<label>Note to customer<?php echo 'decline' === $decision ? ' (required)' : ' (optional)'; ?><textarea name="customer_note" rows="3" maxlength="3000" <?php echo 'decline' === $decision ? 'required' : ''; ?>></textarea></label>
					<label>Internal note (optional)<textarea name="internal_note" rows="3" maxlength="3000"></textarea></label>
				<?php endif; ?>
				<div class="bo-manager-order-actions">
					<button class="bo-button bo-primary" type="submit">Review and confirm</button>
					<a class="bo-button" href="<?php echo esc_url( bakery_ordering_issue_manager_url( $base ) ); ?>">Cancel</a>
				</div>
			</form>
		</section>
	<?php elseif ( $open ) : ?>
		<?php if ( $token ) : ?><p class="bo-manager-notice bo-manager-error" role="alert">This confirmation expired or is unavailable.</p><?php endif; ?>
		<section class="bo-workspace-form-card">
			<h3>What would you like to do?</h3>
		<?php if ( count( $allowed ) ) : ?><div class="bo-issue-resolution-grid" aria-label="Resolution options">
			<?php foreach ( array_diff( $allowed, array( 'handled' ) ) as $action ) : ?>
				<a class="bo-button" href="<?php echo esc_url( bakery_ordering_issue_manager_url( $base + array( 'decision' => $action ) ) . '#bo-issue-title' ); ?>">
					<?php echo bakery_ordering_icon( array( 'credit' => 'tag', 'refund' => 'history', 'redeliver' => 'truck', 'decline' => 'edit' )[ $action ] ?? 'help' ); ?>
					<?php echo esc_html( $actions[ $action ] ); ?>
				</a>
			<?php endforeach; ?>
		</div><?php endif; ?>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $report['resolution'] ) ) :
		$resolution = $report['resolution'];
		?>
		<h3>Resolution</h3>
		<p><strong><?php echo esc_html( $actions[ $resolution['type'] ] ); ?></strong>
			<?php if ( isset( $resolution['amount'] ) ) : ?> · <?php echo esc_html( bakery_ordering_issue_amount_label( $resolution ) ); ?><?php endif; ?></p>
		<?php if ( 'refund' === $resolution['type'] ) : ?><p><?php echo esc_html( bakery_ordering_issue_refund_message( $resolution ) ); ?><?php if ( ! empty( $resolution['refund_id'] ) ) : ?> <?php echo esc_html( 'WooCommerce refund #' . $resolution['refund_id'] ); ?><?php endif; ?></p><?php endif; ?>
		<?php if ( isset( $resolution['redelivery_date'] ) ) : ?><p><a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'deliveries', array( 'delivery_date' => $resolution['redelivery_date'] ) ) ); ?>">Open re-delivery date</a></p><?php endif; ?>
		<?php if ( ! empty( $report['line_resolutions'] ) ) : ?>
			<ul><?php foreach ( bakery_ordering_issue_outcome_lines( $report ) as $outcome ) : ?><li><?php echo esc_html( $outcome ); ?></li><?php endforeach; ?></ul>
		<?php endif; ?>
		<?php if ( $resolution['customer_note'] ) : ?><h4>Note to customer</h4><p class="bo-manager-note"><?php echo esc_html( $resolution['customer_note'] ); ?></p><?php endif; ?>
		<?php if ( $resolution['internal_note'] ) : ?><h4>Internal note</h4><p class="bo-manager-note"><?php echo esc_html( $resolution['internal_note'] ); ?></p><?php endif; ?>
	<?php endif; ?>
	<details class="bo-issue-audit">
		<summary class="bo-button">View report history</summary>
		<ul class="bo-manager-activity"><?php foreach ( array_reverse( $report['history'] ) as $event ) :
			$actor = get_userdata( $event['by'] );
			$at = DateTimeImmutable::createFromFormat( DATE_ATOM, $event['at'] );
			$label = array( 'submitted' => 'Report submitted', 'refund_started' => 'Refund attempted', 'refund_error' => 'Refund needs review', 'refund_amount_only' => 'Refund recorded by amount without item allocation' )[ $event['action'] ] ?? $actions[ $event['action'] ] ?? '';
			?><li><span><?php echo esc_html( $label . ( $actor ? ' · ' . $actor->display_name : '' ) ); ?></span>
				<?php if ( $at ) : ?><time datetime="<?php echo esc_attr( $event['at'] ); ?>"><?php echo esc_html( wp_date( 'M j, Y g:i a', $at->getTimestamp() ) ); ?></time><?php endif; ?></li>
		<?php endforeach; ?></ul>
	</details>
	</div>
	<?php if ( $open && ! $entry && ! in_array( $decision, $allowed, true ) && in_array( 'handled', $allowed, true ) ) : ?>
		<footer class="bo-workspace-drawer-footer">
			<a class="bo-button bo-primary" href="<?php echo esc_url( bakery_ordering_issue_manager_url( $base + array( 'decision' => 'handled' ) ) . '#bo-issue-title' ); ?>">Mark as handled</a>
			<a class="bo-button" href="<?php echo esc_url( $close_url ); ?>">Close</a>
		</footer>
	<?php endif; ?>
</section>
