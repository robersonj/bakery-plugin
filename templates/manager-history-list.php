<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section class="bo-card bo-history-list">
	<form class="bo-manager-filters bo-history-filters" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
		<input type="hidden" name="bakery_dashboard" value="1">
		<input type="hidden" name="mode" value="admin">
		<input type="hidden" name="view" value="manager-history">
		<label class="bo-history-search">Search<input type="search" name="q" value="<?php echo esc_attr( $history_filters['q'] ); ?>" placeholder="Customer or order number"></label>
		<label>Customer<select name="customer">
			<option value="0">All customers</option>
			<?php foreach ( $customers as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $history_filters['customer'], $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select></label>
		<label>Type<select name="type">
			<option value="">All types</option>
			<?php foreach ( $types as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $history_filters['type'], $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select></label>
		<label>Status<select name="status">
			<option value="">All statuses</option>
			<?php foreach ( $statuses as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $history_filters['status'], $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select></label>
		<label>Delivery from<input name="from" type="date" value="<?php echo esc_attr( $history_filters['from'] ); ?>"></label>
		<label>Delivery through<input name="to" type="date" value="<?php echo esc_attr( $history_filters['to'] ); ?>"></label>
		<label>Sort by<select name="sort">
			<?php foreach ( $sorts as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $history_sort, $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select></label>
		<div class="bo-history-filter-actions">
			<button class="bo-button bo-primary" type="submit">Apply filters</button>
			<?php if ( $filtered ) : ?><a class="bo-history-clear" href="<?php echo esc_url( bakery_ordering_manager_history_url() ); ?>">Clear filters</a><?php endif; ?>
		</div>
	</form>
	<?php if ( $invalid_range ) : ?><p role="alert">Choose an end date on or after the start date.</p><?php endif; ?>
	<?php if ( ! function_exists( 'wc_get_orders' ) ) : ?><p role="status">WooCommerce is unavailable. Showing recorded standing deliveries and weekly orders only.</p><?php endif; ?>
	<p class="bo-history-count"><?php echo esc_html( $summary ); ?></p>
	<?php if ( ! $rows ) : ?>
		<p class="bo-history-empty"><?php echo $filtered || ! $using_default_window ? 'No past orders match these filters.' : 'No past orders in the last 90 days. Choose an earlier delivery date to look further back.'; ?></p>
	<?php else : ?>
		<div class="bo-history-table" role="table">
			<div class="bo-history-row bo-history-head" role="row">
				<span role="columnheader">Delivery date</span>
				<span role="columnheader">Customer</span>
				<span role="columnheader">Order</span>
				<span role="columnheader" class="bo-history-total-head">Total</span>
				<span role="columnheader">Status</span>
				<span role="columnheader" class="bo-history-action-head">Action</span>
			</div>
			<?php foreach ( $rows as $row ) : ?>
				<?php require __DIR__ . '/manager-history-row.php'; ?>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	<?php if ( $pages > 1 ) : ?>
		<nav class="bo-manager-pages" aria-label="Order history pages">
			<?php if ( $page > 1 ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_history_url( $list_args + array( 'bo_page' => $page - 1 ) ) ); ?>">Previous</a><?php endif; ?>
			<span><?php echo esc_html( sprintf( 'Page %1$d of %2$d', $page, $pages ) ); ?></span>
			<?php if ( $page < $pages ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_history_url( $list_args + array( 'bo_page' => $page + 1 ) ) ); ?>">Next</a><?php endif; ?>
		</nav>
	<?php endif; ?>
	<?php if ( $using_default_window ) : ?>
		<p class="bo-history-note">Showing the last 90 days, from <?php echo esc_html( bakery_ordering_standing_date_label( $default_from, 'F j, Y' ) ); ?> through <?php echo esc_html( bakery_ordering_standing_date_label( $today, 'F j, Y' ) ); ?>. Choose delivery dates to see another period.</p>
	<?php endif; ?>
</section>
