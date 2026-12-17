<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$open = bakery_ordering_issue_open_for( $target );
$settings = bakery_ordering_get_standing_order_settings();
$photo_required = ! $report_manager && $settings['issue_photo_required'];
$show_report_submit = ! $report_manager && ! $open;
?>
<div class="bo-issue-intake">
	<?php if ( $report_manager ) : ?><h3><?php echo esc_html( $source['row']['name'] ); ?></h3><?php endif; ?>
	<?php if ( $source['row']['date'] ) : ?>
		<p class="bo-workspace-info"><?php echo bakery_ordering_icon( 'calendar' ); ?> <?php echo esc_html( 'Delivery date · ' . bakery_ordering_standing_date_label( $source['row']['date'], 'l, F j, Y' ) ); ?></p>
	<?php endif; ?>
	<?php bakery_ordering_issue_render_notice(); ?>
	<?php if ( $open ) : ?>
		<p>There is already an open report for this order or delivery.</p>
		<?php if ( $report_manager || bakery_ordering_issue_can_read( $open ) ) : ?>
			<a class="bo-button bo-primary" href="<?php echo esc_url( $report_manager ? bakery_ordering_issue_manager_url( array( 'report' => $open['id'] ) ) : bakery_ordering_issue_customer_url( 'report-problem', array( 'report' => $open['id'] ) ) ); ?>">Open report</a>
		<?php endif; ?>
	<?php else : ?>
		<form id="bo-issue-create-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bo-issue-form">
			<?php wp_nonce_field( 'bakery_ordering_create_issue:' . (int) $report_manager . ':' . bakery_ordering_issue_source_key( $target ), '_wpnonce', false ); ?>
			<input type="hidden" name="action" value="bakery_ordering_create_issue">
			<input type="hidden" name="manager" value="<?php echo $report_manager ? '1' : '0'; ?>">
			<?php foreach ( $target as $field => $value ) : ?><input type="hidden" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $value ); ?>"><?php endforeach; ?>
			<section class="bo-workspace-form-card">
				<h3>What went wrong?</h3>
				<p><?php echo esc_html( $report_manager ? 'Select affected items or use the note to record the reason for the request.' : 'Pick a problem for each affected item and enter the quantity described below.' ); ?></p>
				<div class="bo-issue-line-list">
					<?php foreach ( $source['items'] as $key => $item ) : ?>
						<fieldset class="bo-issue-line">
							<legend><?php echo esc_html( $item['name'] ); ?></legend>
							<p>Ordered <strong><?php echo esc_html( bakery_ordering_plan_quantity( array( 'qty' => $item['ordered_qty'], 'unit' => $item['unit'] ?? '' ) ) ); ?></strong></p>
							<label>Problem<select name="items[<?php echo esc_attr( $key ); ?>][problem]">
								<option value="">No problem</option>
								<?php foreach ( bakery_ordering_issue_problems() as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
							</select></label>
							<div class="bo-issue-received"><label for="<?php echo esc_attr( 'bo-received-' . $key ); ?>" data-bo-issue-label>Quantity (correct items received if missing, or number wrong or damaged)</label>
								<span class="bo-issue-quantity" data-bo-issue-quantity>
									<button type="button" data-bo-issue-step="-1" hidden aria-label="<?php echo esc_attr( 'Decrease reported quantity for ' . $item['name'] ); ?>">−</button>
									<input id="<?php echo esc_attr( 'bo-received-' . $key ); ?>" type="number" inputmode="decimal" name="items[<?php echo esc_attr( $key ); ?>][received]" min="0" max="<?php echo esc_attr( $item['ordered_qty'] ); ?>" step="any" value="<?php echo esc_attr( $item['ordered_qty'] ); ?>">
									<button type="button" data-bo-issue-step="1" hidden aria-label="<?php echo esc_attr( 'Increase reported quantity for ' . $item['name'] ); ?>">+</button>
								</span>
							</div>
						</fieldset>
					<?php endforeach; ?>
				</div>
			</section>
			<section class="bo-workspace-form-card">
				<h3>Anything else we should know?</h3>
				<label><?php echo $report_manager ? 'Request note' : 'Note for the bakery (optional)'; ?><textarea name="note" rows="4" maxlength="3000"></textarea></label>
				<label><?php echo $photo_required ? 'Photo (required)' : 'Photo (optional)'; ?>
					<input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" <?php echo $photo_required ? 'required' : ''; ?>>
					<small>One JPG, PNG, or WebP up to 5 MB. Only you and bakery managers can access the photo.</small>
				</label>
			</section>
			<fieldset class="bo-workspace-form-card bo-issue-outcomes">
				<legend>What would you like us to do? (optional)</legend>
				<div class="bo-issue-outcome-pills">
					<?php foreach ( bakery_ordering_issue_outcomes() as $value => $label ) : ?>
						<label><input type="radio" name="outcome" value="<?php echo esc_attr( $value ); ?>" <?php checked( $value, $report_manager ? 'refund' : 'none' ); ?>><span><?php echo esc_html( 'none' === $value ? 'Let the bakery decide' : $label ); ?></span></label>
					<?php endforeach; ?>
				</div>
				<p>The bakery will review your preferred outcome.</p>
				<?php if ( $settings['issue_customer_wording'] ) : ?><p class="bo-manager-note"><?php echo esc_html( $settings['issue_customer_wording'] ); ?></p><?php endif; ?>
			</fieldset>
			<?php if ( $report_manager ) : ?><button type="submit" class="bo-button bo-primary">Create request</button><?php endif; ?>
		</form>
	<?php endif; ?>
</div>
