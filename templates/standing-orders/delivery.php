<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$delivery_id = $row['standing_order']->ID;
$date        = $row['date'];
$in_calendar = 'delivery-calendar' === $view;
$editable    = ! $row['locked'] && ! $row['pending'] && empty( $row['moved_delivery'] ) && $date >= $today;
$classes     = bakery_ordering_standing_tone( $delivery_id ) . ( $row['closure'] ? ' is-closed' : '' ) . ( $row['pending'] ? ' is-pending' : '' );
$products    = array();
foreach ( $row['items'] as $product_id => $quantity ) {
	$products[] = bakery_ordering_standing_unit( $product_id, $quantity ) . ' ' . get_the_title( $product_id );
}
?>
<article class="bo-standing-delivery <?php echo esc_attr( $classes ); ?>" id="<?php echo esc_attr( 'delivery-' . $delivery_id . '-' . $date ); ?>">
	<div class="bo-standing-delivery-head">
		<?php if ( ! $in_calendar ) : ?><time class="bo-standing-date<?php echo $date === $today ? ' is-today' : ''; ?>" datetime="<?php echo esc_attr( $date ); ?>"><span><?php echo esc_html( bakery_ordering_standing_date_label( $date, 'D' ) ); ?></span><strong><?php echo esc_html( bakery_ordering_standing_date_label( $date, 'j' ) ); ?></strong></time><?php endif; ?>
		<div class="bo-standing-delivery-content">
			<h3><?php echo esc_html( $row['standing_order']->post_title ); ?></h3>
			<?php if ( $row['pending'] ) : ?><span class="bo-standing-pill is-pending">Pending approval</span>
			<?php elseif ( ! empty( $row['manager_canceled'] ) ) : ?><span class="bo-standing-pill">Canceled by bakery (shop closed)</span>
			<?php elseif ( ! empty( $row['moved_to'] ) ) : ?><span class="bo-standing-pill">Moved by bakery</span>
			<?php elseif ( $row['skipped'] ) : ?><span class="bo-standing-pill">Skipped</span>
			<?php elseif ( $date === $today ) : ?><span class="bo-standing-pill is-active">Today</span>
			<?php elseif ( $editable && bakery_ordering_standing_matches( $row, 'attention', $now ) && ! $row['closure'] ) : ?><span class="bo-standing-pill is-pending">Due soon</span>
			<?php elseif ( $in_calendar && ! $row['closure'] && ! $row['locked'] ) : ?><span class="bo-standing-pill is-active">Scheduled</span><?php endif; ?>
			<?php if ( $row['locked'] && ! $row['pending'] ) : ?><span class="bo-standing-pill">Locked</span><?php endif; ?>
			<?php
			$adjustment_details = array();
			if ( $row['pending_adjustment'] ) {
				$adjustment_details[] = array( 'Permanent adjustment pending approval', 'is-pending', $row['standing_items'], $row['proposed_items'] );
			}
			if ( $row['permanent_adjustment'] ) {
				$adjustment_details[] = array( 'Permanent adjustment approved', 'is-active', $row['prior_items'], $row['standing_items'] );
			}
			if ( $row['adjusted'] || ( $row['skipped'] && '' === $row['closure_action'] ) ) {
				$adjustment_details[] = array( 'Temporary adjustment recorded', 'is-adjusted', $row['standing_items'], $row['items'] );
			}
			foreach ( $adjustment_details as list( $label, $tone, $before, $after ) ) :
				?>
				<details class="bo-standing-delivery-change">
					<summary class="bo-standing-pill <?php echo esc_attr( $tone ); ?>"><?php echo esc_html( $label ); ?></summary>
					<ul><?php
					foreach ( array_keys( $before + $after ) as $product_id ) :
						$old_quantity = $before[ $product_id ] ?? 0;
						$new_quantity = $after[ $product_id ] ?? 0;
						if ( $old_quantity !== $new_quantity ) :
							?><li><?php echo esc_html( sprintf( '%s: %d → %d', get_the_title( $product_id ) ?: 'Unavailable item', $old_quantity, $new_quantity ) ); ?></li><?php
						endif;
					endforeach;
					?></ul>
				</details>
			<?php endforeach; ?>
			<?php if ( $row['closure'] ) : ?>
				<p class="bo-standing-conflict"><strong>Shop closed — <?php echo esc_html( $row['closure']['label'] ); ?></strong>
				<?php echo esc_html( array( 'move_request' => ' · Move requested', 'ask' => ' · Message sent', 'skip' => ' · Skipped' )[ $row['closure_action'] ] ?? ( $row['conflict'] ? ' · Can’t be fulfilled' : '' ) ); ?><?php if ( $row['closure_handled'] ) : ?> · Bakery follow-up recorded<?php endif; ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $row['closure_response'] ) ) : ?><p class="bo-standing-inset"><strong>Reply from the bakery</strong><br><?php echo esc_html( $row['closure_response'] ); ?></p><?php endif; ?>
			<?php if ( ! empty( $row['moved_to'] ) ) : ?><p>Moved to <?php echo esc_html( bakery_ordering_standing_date_label( $row['moved_to'], 'l, F j, Y' ) ); ?>.</p><?php endif; ?>
			<?php if ( ! $row['skipped'] && $products ) : ?>
				<?php if ( $in_calendar ) : ?><ul class="bo-standing-product-list"><?php foreach ( $row['items'] as $product_id => $quantity ) : ?><li><?php echo esc_html( get_the_title( $product_id ) ); ?><strong><?php echo esc_html( bakery_ordering_standing_unit( $product_id, $quantity ) ); ?></strong></li><?php endforeach; ?></ul>
				<?php else : ?><p><?php echo esc_html( implode( ' · ', $products ) ); ?></p><?php endif; ?>
				<p>Est. subtotal <strong><?php echo esc_html( bakery_ordering_standing_price( $row['estimated_subtotal'] ) ); ?></strong></p>
			<?php endif; ?>
			<?php if ( $row['invalid_products'] ) : ?><p class="bo-standing-conflict">One or more products need review.</p><?php endif; ?>
			<?php if ( $date === $now->modify( '+1 day' )->format( 'Y-m-d' ) && ! $row['pending'] && ! $row['skipped'] && ! $row['closure'] && $row['locked'] && $row['cutoff'] && $now >= $row['cutoff'] ) : ?>
				<p class="bo-standing-conflict" role="status"><strong>Tomorrow’s delivery is past cutoff.</strong> Contact the bakery if you need a change.</p>
			<?php else : ?>
			<?php if ( ! $row['pending'] && ! $row['skipped'] && ( ! $row['closure'] || $row['locked'] ) ) : ?><p class="bo-standing-deadline"><?php echo esc_html( bakery_ordering_standing_deadline_label( $row['cutoff'], $now ) ); ?></p><?php endif; ?>
			<?php endif; ?>
		</div>
	</div>
	<?php if ( $date <= $today && $row['woocommerce_id'] ) :
		$billable_lines = bakery_ordering_standing_billable_lines( $delivery_id, $date, (int) $customer_id );
		foreach ( $billable_lines as $product_id => $line ) : ?>
			<?php if ( $line['report'] ) : ?>
				<p class="bo-standing-inset"><?php echo esc_html( $line['name'] . ' · Shortage report awaiting review' ); ?></p>
			<?php elseif ( $line['quantity'] < $line['ordered'] ) : ?>
				<p class="bo-standing-inset"><?php echo esc_html( $line['name'] . ' · Corrected billable quantity: ' . $line['quantity'] ); ?></p>
			<?php endif; ?>
		<?php endforeach; ?>
	<?php endif; ?>
	<?php
	$issue_target = array( 'source' => 'standing', 'order_id' => (int) $delivery_id, 'delivery_date' => $date );
	if ( $date <= $today && ! $row['pending'] && ! $row['skipped'] && bakery_ordering_issue_source( $issue_target ) ) :
		?>
		<div class="bo-standing-delivery-actions"><a class="bo-button" href="<?php echo esc_url( bakery_ordering_issue_customer_url( 'report-problem', $issue_target ) ); ?>">Report a problem</a></div>
	<?php endif; ?>
	<?php if ( $editable ) : ?>
		<div class="bo-standing-delivery-actions">
			<?php if ( ! empty( $row['manager_canceled'] ) || ! empty( $row['moved_to'] ) ) : ?>
				<?php /* Bakery-managed changes cannot be undone by the customer. */ ?>
			<?php elseif ( $row['skipped'] || '' !== $row['closure_action'] ) : ?>
				<?php bakery_ordering_standing_button( 'undo_override', 'Undo', $context, $delivery_id, $date ); ?>
			<?php elseif ( $row['closure'] ) : ?>
				<?php bakery_ordering_standing_button( 'resolve_closure', 'Skip this delivery', $context, $delivery_id, $date, 'skip' ); ?>
				<?php bakery_ordering_standing_button( 'resolve_closure', 'Request move to previous open day', $context, $delivery_id, $date, 'move_request' ); ?>
				<details class="bo-standing-inline"><summary class="bo-button">Ask the bakery</summary>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php bakery_ordering_standing_fields( 'resolve_closure', $context, $delivery_id, $date ); ?><input type="hidden" name="closure_action" value="ask">
						<label class="bo-standing-field">Message to the bakery <textarea name="note" required rows="3"></textarea></label>
						<button class="bo-button bo-primary" type="submit">Send message</button>
					</form>
				</details>
			<?php else :
				$day = strtolower( ( new DateTimeImmutable( $date, wp_timezone() ) )->format( 'l' ) );
				$standing_items = array_filter( $row['standing_items'], static function ( $quantity, $product_id ) use ( $day ) {
					return false !== bakery_ordering_validate_standing_quantity( $product_id, $day, $quantity );
				}, ARRAY_FILTER_USE_BOTH );
				?>
				<?php if ( $standing_items ) : ?>
				<details class="bo-standing-inline bo-standing-adjust" <?php echo bakery_ordering_customer_input( $_GET, 'adjust' ) === (string) $delivery_id && bakery_ordering_customer_input( $_GET, 'date' ) === $date ? 'open' : ''; ?>>
					<summary class="bo-button bo-primary">Adjust this delivery only</summary>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-adjustment>
						<?php bakery_ordering_standing_fields( 'adjust', $context, $delivery_id, $date ); ?>
						<h4><?php echo esc_html( 'Adjust ' . bakery_ordering_standing_date_label( $date, 'l, F j' ) . ' — ' . $row['standing_order']->post_title ); ?></h4>
						<p><strong><?php echo esc_html( 'Changing delivery on ' . bakery_ordering_standing_date_label( $date, 'l, M j, Y' ) . ( ! empty( $offset ) ? ' · ' . $week_label : '' ) ); ?></strong></p>
						<p>Your standing schedule stays in effect. <?php echo esc_html( bakery_ordering_standing_deadline_label( $row['cutoff'], $now ) ); ?></p>
						<div class="bo-standing-table-wrap"><table class="bo-standing-table">
							<thead><tr><th scope="col">Item</th><th scope="col">Standing</th><th scope="col">This delivery</th><th scope="col">Change</th><th scope="col">Est.</th></tr></thead>
							<tbody><?php foreach ( $standing_items as $product_id => $quantity ) :
								$value = $row['adjusted'] ? ( $row['items'][ $product_id ] ?? 0 ) : $quantity;
								$increment = max( 1, absint( get_post_meta( $product_id, '_bo_pack_quantity', true ) ) );
								?>
								<tr data-standing-quantity="<?php echo esc_attr( $quantity ); ?>" data-price="<?php echo esc_attr( bakery_ordering_standing_unit_price( $product_id, $customer_id ) ); ?>">
									<th scope="row"><?php echo esc_html( get_the_title( $product_id ) ); ?></th><td><?php echo esc_html( bakery_ordering_standing_unit( $product_id, $quantity ) ); ?></td>
									<td><?php bakery_ordering_standing_stepper( 'items[' . $product_id . ']', get_the_title( $product_id ), $value, $increment ); ?></td>
									<td><output data-delta><?php echo esc_html( $value - $quantity ?: '—' ); ?></output></td>
									<td><output data-line-estimate><?php echo esc_html( bakery_ordering_standing_price( bakery_ordering_estimate_standing_delivery( $value ? array( $product_id => $value ) : array(), $customer_id ) ) ); ?></output></td>
								</tr>
							<?php endforeach; ?></tbody>
						</table></div>
						<div class="bo-standing-actions"><button class="bo-button bo-primary" type="submit">Save adjustment</button><button class="bo-button" type="reset">Reset quantities</button><button class="bo-button" type="button" data-close-adjustment hidden>Cancel</button><output data-adjustment-estimate><?php echo esc_html( 'Est. subtotal ' . bakery_ordering_standing_price( $row['estimated_subtotal'] ) ); ?></output></div>
					</form>
				</details>
				<?php endif; ?>
				<?php bakery_ordering_standing_button( 'skip', 'Skip this delivery', $context, $delivery_id, $date ); ?>
				<?php if ( $row['adjusted'] ) : bakery_ordering_standing_button( 'undo_override', 'Reset to standing order', $context, $delivery_id, $date ); endif; ?>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</article>
