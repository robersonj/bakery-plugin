<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$weekday_labels = bakery_ordering_weekdays();
$allowed = bakery_ordering_get_standing_order_settings()['weekdays'];
$columns = array_intersect_key( $weekday_labels, array_fill_keys( $allowed, true ) );
$matrix = $record_schedule['items'];
$catalog = array();
foreach ( bakery_ordering_products() as $product ) {
	if ( 'publish' === $product->post_status && bakery_ordering_is_wholesale_product( $product->ID ) ) {
		$catalog[ $product->ID ] = $product->post_title;
	}
}
$extras = isset( $_GET['add_product'] ) && is_array( $_GET['add_product'] ) ? wp_unslash( $_GET['add_product'] ) : array();
$extras = array_intersect( array_keys( $catalog ), array_filter( $extras, 'is_scalar' ) );
foreach ( $extras as $id ) {
	$matrix[ $id ] = $matrix[ $id ] ?? array();
}
$choices = array_diff_key( $catalog, $matrix );
$billing = $record_schedule['billing'];
?>
<div class="bo-review-decision">
	<h4>Edit for <?php echo esc_html( $customers[ $filter_owner ] ); ?></h4>
	<p>Changes apply immediately to deliveries whose cutoff is still open. Later approved changes keep their start dates. The customer will receive an email.</p>
	<?php if ( bakery_ordering_standing_pending_revision( $record_id ) ) : ?><p>A customer change is also waiting for review.</p><?php endif; ?>
	<?php if ( $choices ) : ?>
		<form class="bo-management-form bo-review-picker" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
			<input type="hidden" name="bakery_dashboard" value="1"><input type="hidden" name="mode" value="admin"><input type="hidden" name="view" value="standing-management">
			<input type="hidden" name="tab" value="orders"><input type="hidden" name="standing_action" value="edit">
			<?php foreach ( $record_args as $field => $value ) : ?><input type="hidden" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $value ); ?>"><?php endforeach; ?>
			<?php foreach ( $extras as $value ) : ?><input type="hidden" name="add_product[]" value="<?php echo esc_attr( $value ); ?>"><?php endforeach; ?>
			<label>Add a product<select name="add_product[]" required><option value="">Choose a product</option>
				<?php foreach ( $choices as $id => $label ) : ?><option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
			</select></label>
			<button class="bo-button" type="submit">Add product row</button>
			<p>Add product rows before changing quantities.</p>
		</form>
	<?php endif; ?>
	<form class="bo-management-decision bo-review-editor" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php bakery_ordering_standing_manager_fields( 'edit', $record_id, $record_token ); ?>
		<label>Standing order name <input type="text" name="name" value="<?php echo esc_attr( $record_schedule['name'] ); ?>" required></label>
		<?php if ( 'weekly' === $record_schedule['order_type'] ) : ?>
			<label>Weekly delivery day <select name="weekly_day" required>
				<?php foreach ( $columns as $day => $label ) : ?><option value="<?php echo esc_attr( $day ); ?>" <?php selected( in_array( $day, $record_schedule['weekdays'], true ) ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
			</select></label>
		<?php else : ?>
			<fieldset class="bo-review-weekdays"><legend>Delivery days</legend>
				<?php foreach ( $columns as $day => $label ) : ?><label><input type="checkbox" name="weekdays[]" value="<?php echo esc_attr( $day ); ?>" <?php checked( in_array( $day, $record_schedule['weekdays'], true ) ); ?>> <?php echo esc_html( $label ); ?></label><?php endforeach; ?>
			</fieldset>
		<?php endif; ?>
		<div class="bo-management-form">
			<label>Billing frequency<select name="billing_frequency">
				<option value="weekly" <?php selected( $billing['frequency'], 'weekly' ); ?>>Weekly</option>
				<option value="daily" <?php selected( $billing['frequency'], 'daily' ); ?>>Daily</option>
			</select></label>
			<label>Weekly billing day<select name="billing_day">
				<option value="">Choose a day</option>
				<?php foreach ( $weekday_labels as $day => $label ) : ?><option value="<?php echo esc_attr( $day ); ?>" <?php selected( $billing['day'], $day ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
			</select></label>
		</div>
		<?php if ( $matrix ) : ?>
			<p>Enter quantities for each selected delivery day. Enter 0 to remove a product from that day.</p>
			<div class="bo-management-table-scroll"><table class="bo-management-table bo-review-matrix">
				<thead><tr><th scope="col">Product</th><?php foreach ( $columns as $label ) : ?><th scope="col"><?php echo esc_html( $label ); ?></th><?php endforeach; ?></tr></thead>
				<tbody><?php foreach ( $matrix as $id => $quantities ) :
					$name = get_the_title( $id ) ?: 'Product #' . $id;
					$step = max( 1, absint( get_post_meta( $id, '_bo_pack_quantity', true ) ) );
					?>
					<tr><th scope="row"><?php echo esc_html( $name ); ?></th>
						<?php foreach ( $columns as $day => $label ) :
							$available = false !== bakery_ordering_validate_standing_quantity( $id, $day, $step );
							?>
							<td><?php if ( $available ) : ?>
								<input type="number" name="items[<?php echo esc_attr( $id ); ?>][<?php echo esc_attr( $day ); ?>]" aria-label="<?php echo esc_attr( $name . ' on ' . $label ); ?>" min="0" step="<?php echo esc_attr( $step ); ?>" value="<?php echo esc_attr( $quantities[ $day ] ?? 0 ); ?>" required>
							<?php else : ?>Unavailable<?php endif; ?></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?></tbody>
			</table></div>
		<?php else : ?><p>No products selected.</p><?php endif; ?>
		<label>Note to customer (optional)<textarea name="manager_note" rows="3"></textarea></label>
		<input type="hidden" name="schedule_complete" value="1">
		<div class="bo-management-form">
			<button class="bo-button bo-primary" type="submit">Save schedule</button>
			<a class="bo-button" href="<?php echo esc_url( $record_url . '#bo-standing-record' ); ?>">Cancel</a>
		</div>
	</form>
</div>
