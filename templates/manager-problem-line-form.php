<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$can_refund = bakery_ordering_can_issue_refunds() && ( $order || 'standing' === $report['target']['source'] );
$line_actions = array( 'refund' => 'Refund', 'redeliver' => 'Re-deliver', 'decline' => 'Decline', 'handled' => 'No action needed' );
if ( ! $can_refund ) {
	unset( $line_actions['refund'] );
}
$original_lines = bakery_ordering_issue_charge_lines( $report, $order );
?>
<section class="bo-workspace-form-card bo-issue-line-decisions">
	<h3>Decide what to do for each item</h3>
	<?php if ( $token ) : ?><p role="alert">This confirmation expired or is unavailable. Review your choices again.</p><?php endif; ?>
	<form class="bo-issue-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'bakery_ordering_issue_resolution_' . $id . ':', '_wpnonce', false ); ?>
		<input type="hidden" name="action" value="bakery_ordering_issue_resolution">
		<input type="hidden" name="report" value="<?php echo esc_attr( $id ); ?>">
		<input type="hidden" name="decision" value="lines">
		<?php foreach ( $report['items'] as $key => $item ) :
			$name = 'lines[' . $key . ']';
			$affected = bakery_ordering_issue_affected_qty( $item );
			$original = $original_lines[ $item['line_id'] ] ?? null;
			$charge = $can_refund && ! isset( $report['line_resolutions'][ $key ] ) && $original && $original->get_quantity() > 0 ? array(
				'qty' => (float) $original->get_quantity(),
				'parts' => array_merge( array( $original->get_total() ), array_values( $original->get_taxes()['total'] ) ),
				'decimals' => wc_get_price_decimals(),
			) : null;
			?>
			<fieldset class="bo-issue-line"<?php if ( $charge ) : ?> data-bo-refund-charge="<?php echo esc_attr( wp_json_encode( $charge ) ); ?>"<?php endif; ?>>
				<legend><?php echo esc_html( $item['name'] ); ?></legend>
				<div class="bo-issue-line-summary">
					<p><?php echo esc_html( 'Ordered ' . $item['ordered_qty'] ); ?><?php if ( 'missing' === $item['problem'] ) : ?> · <?php echo esc_html( 'Received ' . ( $item['ordered_qty'] - bakery_ordering_issue_affected_qty( $item ) ) ); ?><?php endif; ?></p>
					<strong><?php echo esc_html( 'missing' === $item['problem'] ? $affected . ' missing' : bakery_ordering_issue_problem_summary( $item ) ); ?></strong>
				</div>
				<?php if ( isset( $report['line_resolutions'][ $key ] ) ) : ?>
					<p><strong>Handled</strong> · <?php echo esc_html( bakery_ordering_issue_customer_resolution( $report['line_resolutions'][ $key ] ) ); ?></p>
				<?php else : ?>
				<label>Action for this item<select name="<?php echo esc_attr( $name . '[type]' ); ?>">
					<option value="">Leave in review</option>
					<?php foreach ( $line_actions as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
				</select></label>
				<label>Quantity to refund or re-deliver
					<input type="number" name="<?php echo esc_attr( $name . '[qty]' ); ?>" min="0" max="<?php echo esc_attr( $affected ); ?>" step="any" value="<?php echo esc_attr( $affected ); ?>">
				</label>
				<?php if ( $can_refund ) : ?>
					<div data-bo-item-action="refund">
						<label>Refund amount
							<input type="text" inputmode="decimal" name="<?php echo esc_attr( $name . '[amount]' ); ?>">
						</label>
						<?php if ( $charge ) : ?>
							<p>The original charge including tax is used when the amount is blank.</p>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<div data-bo-item-action="redeliver">
					<label>Re-delivery date
						<input type="date" name="<?php echo esc_attr( $name . '[redelivery_date]' ); ?>" min="<?php echo esc_attr( $now->format( 'Y-m-d' ) ); ?>">
					</label>
				</div>
				<?php endif; ?>
			</fieldset>
		<?php endforeach; ?>
		<?php if ( $can_refund && $order ) : ?>
			<label>Refund method (if refunding any item)<select name="refund_method">
				<option value="">Choose a refund method</option>
				<?php if ( bakery_ordering_issue_refund_gateway( $order ) ) : ?><option value="gateway">Refund through the original payment method</option><?php endif; ?>
				<option value="manual">Record a manual refund in WooCommerce</option>
			</select></label>
		<?php elseif ( $can_refund ) : ?><p>Standing delivery refunds are recorded for staff to return separately.</p><?php endif; ?>
		<label>Note to customer (required if declining any item)<textarea name="customer_note" rows="3" maxlength="3000"></textarea></label>
		<label>Internal note (optional)<textarea name="internal_note" rows="3" maxlength="3000"></textarea></label>
		<p>Choose actions for the items you want to handle now. Items left in review can be handled later.</p>
		<div><button class="bo-button bo-primary" type="submit">Review item decisions</button></div>
	</form>
</section>
