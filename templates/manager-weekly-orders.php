<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$weekly_results = array(
	'confirmed' => 'Weekly order confirmed.',
	'updated' => 'Weekly order updated.',
	'stale' => 'This weekly order changed. Review the current request.',
	'busy' => 'Another change is in progress. Try again.',
	'cycle_exists' => 'This customer already has a weekly order for the next cycle.',
	'unavailable' => 'The customer, delivery date, or WooCommerce is unavailable.',
	'delivery_closed' => 'The bakery is closed on the saved delivery date. Move or decline this request.',
	'save_failed' => 'The weekly order could not be saved. Check the products, selling increments, and WooCommerce links before retrying.',
);
$weekly_result = bakery_ordering_customer_input( $_GET, 'weekly_result' );
?>
<?php if ( isset( $weekly_results[ $weekly_result ] ) ) : ?>
	<p role="status" class="bo-standing-notice"><?php echo esc_html( $weekly_results[ $weekly_result ] ); ?></p>
<?php endif; ?>
<?php if ( $weekly_pending ) : ?>
	<section class="bo-weekly-queue" aria-labelledby="bo-weekly-pending">
		<h2 id="bo-weekly-pending"><?php echo esc_html( sprintf( _n( '%d weekly order to confirm', '%d weekly orders to confirm', count( $weekly_pending ), 'bakery-ordering' ), count( $weekly_pending ) ) ); ?></h2>
		<?php foreach ( $weekly_pending as $id ) :
			$status = get_post_meta( $id, '_bo_status', true );
			$late = 'pending_late_approval' === $status;
			$revision = bakery_ordering_weekly_revision( $id );
			$icing_quantities = bakery_ordering_weekly_icing_quantities( $id );
			$date = get_post_meta( $id, '_bo_delivery_date', true );
			$customer = (int) get_post_meta( $id, '_bo_customer_id', true );
			$items = bakery_ordering_plan_standing_items( (array) get_post_meta( $id, '_bo_items', true ) );
			$estimate = bakery_ordering_weekly_estimated_total( $id, $items, $customer, $late );
			$groups = array();
			foreach ( $items as $item ) {
				$terms = get_the_terms( $item['catalog_id'], 'bo_product_category' );
				$category = is_array( $terms ) && $terms ? $terms[0]->name : 'Other products';
				$groups[ $category ][] = $item;
			}
			uksort( $groups, 'strnatcasecmp' );
			$category_stacks = array();
			$pair_deli = isset( $groups['Cookies & Bars'], $groups['Deli'] );
			foreach ( $groups as $category => $category_items ) {
				if ( $pair_deli && 'Deli' === $category ) {
					continue;
				}
				$stack = array( $category => $category_items );
				if ( $pair_deli && 'Cookies & Bars' === $category ) {
					$stack['Deli'] = $groups['Deli'];
				}
				$category_stacks[] = $stack;
			}
			$actions = array( 'confirm' => $late ? 'Approve & Confirm (+fee)' : 'Confirm', 'move_next_monday' => 'Move to Next Monday (No Fee)', 'decline' => 'Decline' );
			?>
			<details id="weekly-<?php echo esc_attr( $id ); ?>" class="bo-weekly-request">
				<summary>
					<span class="bo-weekly-request-title"><strong><?php echo esc_html( bakery_ordering_standing_customer_label( $customer ) ); ?></strong><span><?php echo esc_html( bakery_ordering_format_calendar_date( $date ) ); ?></span></span>
					<span class="bo-weekly-pill<?php echo $late ? ' bo-weekly-alert' : ''; ?>"><?php echo $late ? 'Late request' : 'Weekly order'; ?></span>
					<span class="bo-weekly-request-count"><?php echo esc_html( sprintf( _n( '%s product', '%s products', count( $items ), 'bakery-ordering' ), number_format_i18n( count( $items ) ) ) ); ?></span>
					<span class="bo-weekly-request-total"><span>Estimated total</span><strong><?php echo null === $estimate ? 'Unavailable' : wp_kses_post( wc_price( $estimate ) ); ?></strong></span>
					<span class="bo-weekly-request-review">Review order</span>
				</summary>
				<div class="bo-weekly-request-detail">
				<?php if ( $late ) :
					$fee = get_post_meta( $id, '_bo_late_fee_amount', true );
					$percent = 'percent' === get_post_meta( $id, '_bo_late_fee_type', true );
					?>
					<p>Late order fee <?php echo $percent ? esc_html( $fee . '%' ) : wp_kses_post( function_exists( 'wc_price' ) ? wc_price( $fee ) : $fee ); ?></p>
				<?php endif; ?>
				<div class="bo-weekly-review-groups">
					<?php foreach ( $category_stacks as $stack ) : ?>
						<div class="bo-weekly-review-stack">
							<?php foreach ( $stack as $category => $category_items ) : ?>
								<section class="bo-weekly-review-group">
									<h3><?php echo esc_html( $category ); ?></h3>
									<ul>
										<?php foreach ( $category_items as $item ) :
											$product = $item['catalog_id'];
											$needs_review = bakery_ordering_weekly_product_exclusion( $product, $date );
											?>
											<li>
												<div>
													<strong><?php echo esc_html( $item['name'] ); ?></strong>
													<?php if ( isset( $icing_quantities[ $product ] ) ) : ?>
														<small><?php echo esc_html( bakery_ordering_weekly_icing_quantity_label( $icing_quantities[ $product ] ) ); ?></small>
													<?php endif; ?>
													<?php if ( $needs_review ) : ?><small class="bo-weekly-review-warning">Needs product review</small><?php endif; ?>
												</div>
												<span class="bo-weekly-review-quantity"><?php echo esc_html( bakery_ordering_plan_quantity( $item ) ); ?></span>
											</li>
										<?php endforeach; ?>
									</ul>
								</section>
							<?php endforeach; ?>
						</div>
					<?php endforeach; ?>
				</div>
				<div class="bo-manager-order-actions">
					<?php foreach ( $actions as $action => $label ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'bakery_ordering_weekly_manager_' . $action . '_' . $id . '_' . $status . '_' . $revision, '_wpnonce', false ); ?>
							<input type="hidden" name="action" value="<?php echo esc_attr( 'bakery_ordering_weekly_manager_' . $action ); ?>">
							<input type="hidden" name="weekly_id" value="<?php echo esc_attr( $id ); ?>">
							<input type="hidden" name="expected_status" value="<?php echo esc_attr( $status ); ?>">
							<input type="hidden" name="revision" value="<?php echo esc_attr( $revision ); ?>">
							<input type="hidden" name="return_view" value="<?php echo esc_attr( $view ); ?>">
							<?php if ( 'decline' === $action ) : ?><label class="bo-weekly-manager-note">Manager note<textarea name="manager_note" rows="4"></textarea></label><?php endif; ?>
							<button class="bo-button<?php echo 'confirm' === $action ? ' bo-primary' : ''; ?>" type="submit"><?php echo esc_html( $label ); ?></button>
						</form>
					<?php endforeach; ?>
				</div>
				</div>
			</details>
		<?php endforeach; ?>
	</section>
<?php endif; ?>
