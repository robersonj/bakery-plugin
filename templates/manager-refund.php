<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$target        = bakery_ordering_manager_incoming_target( $_GET );
$back_url      = $target ? bakery_ordering_manager_url( 'manager-incoming', $target ) : bakery_ordering_issue_manager_url();
$context       = bakery_ordering_manager_refund_context( $target );
$error_code    = bakery_ordering_customer_input( $_GET, 'refund_error' );
$error_map     = bakery_ordering_manager_refund_error_messages();
$error_text    = isset( $_GET['refund_error'] )
	? ( $error_map[ $error_code ] ?? 'The refund could not be completed. Check the order before trying again.' )
	: '';
$confirm_token = bakery_ordering_customer_input( $_GET, 'confirm_token' );
$confirm_entry = 'ready' === $context['status'] && $confirm_token
	? bakery_ordering_manager_refund_get_confirm( $confirm_token, $target )
	: null;
if ( $confirm_token && 'ready' === $context['status'] ) {
	$confirm_current = $confirm_entry ? bakery_ordering_manager_refund_validate_quantities( $context['lines'], $confirm_entry['qty'], $context['order_remaining'], $context['decimals'] ) : null;
	if ( ! $confirm_entry || ! is_array( $confirm_current )
		|| ! bakery_ordering_manager_refund_matches( $context, $confirm_current, $confirm_entry['expected_total'] ?? '', $confirm_entry['expected_method'] ?? '' ) ) {
		$confirm_entry = null;
		$error_text    = $error_map['stale'];
	}
}
?>
<a class="bo-manager-order-back" href="<?php echo esc_url( $back_url ); ?>">← Back to order</a>

<div class="bo-manager-refund">
	<header class="bo-manager-refund-header">
		<h2><?php echo esc_html( $context['heading'] ?? 'Refund order' ); ?></h2>
		<?php if ( 'ready' === $context['status'] ) : ?>
			<p class="bo-manager-refund-sub"><?php echo esc_html( $context['customer_label'] . ' · ' . $context['available_label'] . ' available to refund' ); ?></p>
		<?php elseif ( ! empty( $context['customer_label'] ) ) : ?>
			<p class="bo-manager-refund-sub"><?php echo esc_html( $context['customer_label'] ); ?></p>
		<?php endif; ?>
	</header>

	<?php if ( $error_text ) : ?>
		<p class="bo-manager-notice bo-manager-error" role="alert"><?php echo esc_html( $error_text ); ?></p>
	<?php endif; ?>

	<?php if ( 'ready' !== $context['status'] ) : ?>
		<section class="bo-card bo-manager-refund-card">
			<p class="bo-manager-refund-status-msg"><?php echo esc_html( $context['message'] ); ?></p>
			<div class="bo-manager-refund-actions">
				<?php if ( 'open_report' === $context['status'] && ! empty( $context['report']['id'] ) ) : ?>
					<a class="bo-button bo-primary" href="<?php echo esc_url( bakery_ordering_issue_manager_url( array( 'report' => $context['report']['id'] ) ) ); ?>">Open existing report</a>
				<?php endif; ?>
				<a class="bo-button" href="<?php echo esc_url( $back_url ); ?>">Back to order</a>
			</div>
		</section>
	<?php elseif ( $confirm_entry ) :
		$v           = $confirm_entry['validated'];
		$total_label = bakery_ordering_manager_refund_money( $v['total_float'], $context['currency'] );
		$confirmation = bakery_ordering_manager_refund_confirmation_text( $context['is_manual'], $total_label, $context['customer_label'], array_sum( array_column( $v['items'], 'qty' ) ) );
		$confirm_btn = $context['is_manual'] ? sprintf( 'Yes, record %s refund', $total_label ) : sprintf( 'Yes, refund %s', $total_label );
		$cancel_url  = bakery_ordering_issue_manager_url( $target + array( 'create' => '1' ) );
		?>
		<section class="bo-card bo-manager-refund-card">
			<h3><?php echo esc_html( $confirmation['title'] ); ?></h3>
			<?php if ( ! empty( $confirm_entry['total_updated'] ) ) : ?>
				<p class="bo-manager-refund-amber" role="status"><?php echo esc_html( sprintf( 'The refund total was updated to %s. No refund has been processed. Review the new total and confirm to continue.', $total_label ) ); ?></p>
			<?php endif; ?>
			<p><?php echo esc_html( $confirmation['body'] ); ?></p>
			<?php if ( $context['is_manual'] ) : ?>
				<p class="bo-manager-refund-amber"><?php echo esc_html( $context['manual_warning'] ); ?></p>
			<?php endif; ?>
			<ul class="bo-manager-refund-confirm-list">
				<?php foreach ( $v['items'] as $sel ) : ?>
					<li><?php echo esc_html( sprintf( '%s × %s — %s', $sel['name'], bakery_ordering_manager_refund_qty( $sel['qty'] ), bakery_ordering_manager_refund_money( $sel['amount_float'], $context['currency'] ) ) ); ?></li>
				<?php endforeach; ?>
			</ul>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bo-manager-refund-actions">
				<?php wp_nonce_field( bakery_ordering_manager_refund_nonce_action( $target ), '_wpnonce', false ); ?>
				<input type="hidden" name="action" value="bakery_ordering_manager_refund">
				<input type="hidden" name="source" value="<?php echo esc_attr( $target['source'] ); ?>">
				<input type="hidden" name="order_id" value="<?php echo esc_attr( $target['order_id'] ); ?>">
				<?php if ( ! empty( $target['delivery_date'] ) ) : ?>
					<input type="hidden" name="delivery_date" value="<?php echo esc_attr( $target['delivery_date'] ); ?>">
				<?php endif; ?>
				<input type="hidden" name="confirm_token" value="<?php echo esc_attr( $confirm_token ); ?>">
				<input type="hidden" name="confirmed" value="1">
				<input type="hidden" name="expected_total" value="<?php echo esc_attr( $confirm_entry['expected_total'] ); ?>">
				<input type="hidden" name="expected_method" value="<?php echo esc_attr( $confirm_entry['expected_method'] ); ?>">
				<a class="bo-button" href="<?php echo esc_url( $cancel_url ); ?>">Cancel</a>
				<button class="bo-button bo-primary" type="submit"><?php echo esc_html( $confirm_btn ); ?></button>
			</form>
		</section>
	<?php else :
		$refund_token   = bakery_ordering_manager_refund_issue_token( $target );
		$zero_money     = bakery_ordering_manager_refund_money( 0, $context['currency'] );
		$currency_sym   = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol( $context['currency'] ), ENT_QUOTES, 'UTF-8' ) : '$';
		$submit_initial = $context['is_manual'] ? sprintf( 'Record %s refund', $zero_money ) : sprintf( 'Refund %s', $zero_money );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bo-manager-refund-form"
			data-bo-manager-refund
			data-customer="<?php echo esc_attr( $context['customer_label'] ); ?>"
			data-method-label="<?php echo esc_attr( $context['method_label'] ); ?>"
			data-is-manual="<?php echo $context['is_manual'] ? '1' : '0'; ?>"
			data-currency-symbol="<?php echo esc_attr( $currency_sym ); ?>"
			data-decimals="<?php echo esc_attr( $context['decimals'] ); ?>"
			data-max-total="<?php echo esc_attr( number_format( $context['available_amount'], $context['decimals'], '.', '' ) ); ?>">
			<?php wp_nonce_field( bakery_ordering_manager_refund_nonce_action( $target ), '_wpnonce', false ); ?>
			<input type="hidden" name="action" value="bakery_ordering_manager_refund">
			<input type="hidden" name="source" value="<?php echo esc_attr( $target['source'] ); ?>">
			<input type="hidden" name="order_id" value="<?php echo esc_attr( $target['order_id'] ); ?>">
			<?php if ( ! empty( $target['delivery_date'] ) ) : ?>
				<input type="hidden" name="delivery_date" value="<?php echo esc_attr( $target['delivery_date'] ); ?>">
			<?php endif; ?>
			<input type="hidden" name="refund_token" value="<?php echo esc_attr( $refund_token ); ?>">
			<input type="hidden" name="confirmed" value="0" data-bo-refund-confirmed>
			<input type="hidden" name="expected_total" value="" data-bo-refund-expected-total>
			<input type="hidden" name="expected_method" value="<?php echo esc_attr( $context['method'] ); ?>">

			<section class="bo-card bo-manager-refund-card">
				<div class="bo-manager-refund-card-head">
					<h3>Items to refund</h3>
					<button type="button" class="bo-manager-refund-toggle" data-bo-refund-toggle hidden>Refund all items</button>
				</div>
				<table class="bo-manager-refund-table">
					<thead>
						<tr>
							<th scope="col">Item</th>
							<th scope="col" class="bo-num">Price</th>
							<th scope="col" class="bo-num">Ordered</th>
							<th scope="col" class="bo-num">Refund qty</th>
							<th scope="col" class="bo-num">Refund</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $context['lines'] as $key => $line ) :
							$ordered_label = bakery_ordering_plan_quantity( array( 'qty' => $line['ordered_qty'], 'unit' => $line['unit'] ) );
							$already_label = $line['already_refunded'] > 0
								? bakery_ordering_manager_refund_qty( $line['already_refunded'] ) . ' already refunded'
								: '';
							?>
							<tr data-bo-refund-row data-charge="<?php echo esc_attr( wp_json_encode( $line['charge'] ) ); ?>" data-max-qty="<?php echo esc_attr( bakery_ordering_manager_refund_qty( $line['remaining_qty'] ) ); ?>">
								<th scope="row" class="bo-refund-col-item">
									<span class="bo-refund-item-name"><?php echo esc_html( $line['name'] ); ?></span>
									<span class="bo-refund-item-price-mobile"><?php echo esc_html( $line['unit_price_label'] ); ?></span>
								</th>
								<td class="bo-num bo-refund-col-price" data-label="Price"><?php echo esc_html( $line['unit_price_label'] ); ?></td>
								<td class="bo-num bo-refund-col-ordered" data-label="Ordered">
									<span class="bo-refund-ordered-val">
										<span><?php echo esc_html( $ordered_label ); ?></span>
										<?php if ( $already_label ) : ?>
											<small class="bo-refund-already"><?php echo esc_html( $already_label ); ?></small>
										<?php endif; ?>
									</span>
								</td>
								<td class="bo-num bo-refund-col-qty" data-label="Refund qty">
									<?php if ( $line['remaining_qty'] > 0 ) : ?>
										<div class="bo-refund-stepper">
											<button type="button" class="bo-refund-step" data-bo-step="-1" aria-label="<?php echo esc_attr( 'Decrease refund quantity for ' . $line['name'] ); ?>" disabled>−</button>
											<input type="number"
												name="qty[<?php echo esc_attr( $key ); ?>]"
												value="0"
												min="0"
												max="<?php echo esc_attr( bakery_ordering_manager_refund_qty( $line['remaining_qty'] ) ); ?>"
												step="<?php echo esc_attr( $line['step'] ); ?>"
												inputmode="decimal"
												aria-label="<?php echo esc_attr( 'Refund quantity for ' . $line['name'] ); ?>"
												data-bo-refund-qty>
											<button type="button" class="bo-refund-step" data-bo-step="1" aria-label="<?php echo esc_attr( 'Increase refund quantity for ' . $line['name'] ); ?>">+</button>
										</div>
									<?php else : ?>
										<span class="bo-refund-done"><?php echo ! empty( $line['zero_value'] ) ? 'No refundable value' : 'Fully refunded'; ?></span>
									<?php endif; ?>
								</td>
								<td class="bo-num bo-refund-col-amount" data-label="Refund" data-bo-line-total><?php echo esc_html( $zero_money ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</section>

		<section class="bo-card bo-manager-refund-card">
			<h3>Details</h3>
			<div class="bo-manager-refund-fields">
				<label class="bo-manager-refund-field">
					<span>Reason <small>(optional)</small></span>
					<select name="reason">
						<option value="">Select a reason</option>
						<?php foreach ( bakery_ordering_manager_refund_reasons() as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="bo-manager-refund-field">
					<span>Note to customer <small>(optional)</small></span>
					<textarea name="customer_note" rows="3" maxlength="3000"></textarea>
					<small class="bo-manager-refund-hint">The customer will see this note.</small>
				</label>
			</div>
		</section>

		<section class="bo-card bo-manager-refund-card bo-manager-refund-summary">
			<h3>Summary</h3>
			<div class="bo-manager-refund-method">
				<span class="bo-manager-refund-label">Refund method</span>
				<p class="bo-manager-refund-method-value"><?php echo esc_html( $context['method_label'] ); ?></p>
				<?php if ( $context['is_manual'] ) : ?>
					<p class="bo-manager-refund-amber"><?php echo esc_html( $context['manual_warning'] ); ?></p>
				<?php endif; ?>
			</div>
			<div class="bo-manager-refund-total-row">
				<span>Refund total</span>
				<strong data-bo-refund-total><?php echo esc_html( $zero_money ); ?></strong>
			</div>
			<div class="bo-manager-refund-submit-row">
				<p class="bo-manager-refund-submit-hint" data-bo-refund-hint>Choose at least one item to refund.</p>
				<button type="submit" class="bo-button bo-primary" data-bo-refund-submit><?php echo esc_html( $submit_initial ); ?></button>
			</div>
		</section>
	</form>

	<dialog class="bo-manager-refund-dialog" data-bo-refund-dialog aria-labelledby="bo-refund-dialog-title">
		<h3 id="bo-refund-dialog-title" data-bo-dialog-title></h3>
		<p class="bo-manager-refund-dialog-body" data-bo-dialog-body></p>
		<div class="bo-manager-refund-dialog-actions">
			<button type="button" class="bo-button" data-bo-dialog-cancel>Cancel</button>
			<button type="button" class="bo-button bo-primary" data-bo-dialog-confirm></button>
		</div>
	</dialog>
	<?php endif; ?>
</div>
