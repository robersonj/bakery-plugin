<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<?php foreach ( $actions as $action => $label ) : ?>
	<details class="bo-manager-closure-choice">
		<summary class="bo-button<?php echo $action === array_key_first( $actions ) ? ' bo-primary' : ''; ?>"><?php echo esc_html( $label ); ?></summary>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php bakery_ordering_manager_closure_fields( $target, $action ); ?>
			<?php if ( ! empty( $from_conflict_queue ) ) : ?><input type="hidden" name="return_to_conflicts" value="1"><?php endif; ?>
			<h4>Confirm <?php echo esc_html( 'move' === $action ? 'the date change' : ( 'cancel' === $action ? 'cancellation' : 'the notice' ) ); ?></h4>
			<?php if ( 'notice' !== $action && $order ) : ?>
				<p class="bo-manager-closure-banner"><strong>WooCommerce order #<?php echo esc_html( $order->get_order_number() ); ?> · <?php echo esc_html( $order->is_paid() ? 'Paid' : 'Not marked paid' ); ?>.</strong>
				No refund will be issued here. Review any payment in WooCommerce or Problems &amp; Refunds.</p>
				<a class="bo-button" href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">Open WooCommerce order</a>
			<?php endif; ?>
			<?php if ( 'move' === $action ) : ?>
				<label>New open delivery date<input type="date" name="new_date" min="<?php echo esc_attr( $today ); ?>" value="<?php echo esc_attr( $default_date ); ?>" required></label>
			<?php endif; ?>
			<p><?php echo esc_html( 'cancel' === $action
				? sprintf( 'Your %s delivery scheduled for %s has been canceled because Hos Bakery is closed for %s.', $row['name'], bakery_ordering_standing_date_label( $row['date'], 'l, F j, Y' ), $closure['label'] )
				: ( 'move' === $action ? 'The customer will be told the old and new delivery dates.' : 'The customer will be told the shop is closed and asked to contact the bakery. The conflict stays open.' ) ); ?></p>
			<label>Optional manager note<textarea name="manager_note" rows="3"></textarea></label>
			<div class="bo-manager-closure-checks">
				<?php if ( $delivery && 'cancel' === $action ) : ?>
					<label><input type="checkbox" name="email_customer" value="1" checked> Email the customer now</label>
				<?php else : ?><p>The customer will be emailed.</p><input type="hidden" name="email_customer" value="1"><?php endif; ?>
				<label><input type="checkbox" name="confirm" value="1" required> I confirm this <?php echo esc_html( $action ); ?> action</label>
			</div>
			<button class="bo-button bo-primary" type="submit"><?php echo esc_html( $action === ( $customer_request['decision'] ?? '' ) ? $label : 'Confirm ' . $action ); ?></button>
		</form>
	</details>
<?php endforeach; ?>
