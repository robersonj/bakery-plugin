<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$report_manager = true;
if ( '1' === bakery_ordering_customer_input( $_GET, 'create' ) ) {
	require __DIR__ . '/manager-refund.php';
	return;
}
$statuses = bakery_ordering_issue_statuses();
$id = absint( bakery_ordering_customer_input( $_GET, 'report' ) );
$active_report = bakery_ordering_issue_record( $id );
$requested = bakery_ordering_customer_input( $_GET, 'issue_status' );
$filter = isset( $statuses[ $requested ] ) || 'all' === $requested ? $requested : 'open';
$search = sanitize_text_field( bakery_ordering_customer_input( $_GET, 'q' ) );
$default_sort = bakery_ordering_problems_list_default_sort( $filter );
$sort = bakery_ordering_problems_list_sort( bakery_ordering_customer_input( $_GET, 'sort' ), $filter );
$tabs = array(
	'open'      => 'Needs attention',
	'new'       => $statuses['new'],
	'in_review' => $statuses['in_review'],
	'handled'   => $statuses['handled'],
	'declined'  => $statuses['declined'],
	'all'       => 'All',
);
$counts = array_fill_keys( array_keys( $tabs ), 0 );
$reports = array();
foreach ( bakery_ordering_issue_reports() as $item ) {
	if ( '' !== $search && false === stripos( $item['order_name'], $search ) && false === stripos( bakery_ordering_issue_customer_label( $item ), $search ) ) {
		continue;
	}
	++$counts['all'];
	if ( isset( $counts[ $item['status'] ] ) ) {
		++$counts[ $item['status'] ];
	}
	$is_open = in_array( $item['status'], array( 'new', 'in_review' ), true );
	if ( $is_open ) {
		++$counts['open'];
	}
	if ( 'all' === $filter || $filter === $item['status'] || ( 'open' === $filter && $is_open ) ) {
		$reports[] = $item;
	}
}
$reports = bakery_ordering_problems_list_sorted( $reports, $sort );
$pages = max( 1, (int) ceil( count( $reports ) / 15 ) );
$page = min( $pages, max( 1, absint( bakery_ordering_customer_input( $_GET, 'bo_page' ) ) ) );
$requested_sort = bakery_ordering_customer_input( $_GET, 'sort' );
$explicit_sort = isset( bakery_ordering_problems_list_sorts()[ $requested_sort ] );
$queue_args = array_filter( array( 'issue_status' => $filter, 'q' => $search, 'bo_page' => $page > 1 ? $page : '', 'sort' => $explicit_sort ? $sort : '' ) );
$clear_url = bakery_ordering_issue_manager_url( array( 'issue_status' => $filter ) );
$now = bakery_ordering_now()->setTimezone( wp_timezone() );
?>
<div class="bo-issue-workspace<?php echo $active_report ? ' bo-issue-workspace-open' : ''; ?>">
	<section class="bo-card bo-issue-queue bo-problems-list" aria-label="Problem reports"<?php echo $active_report ? ' inert' : ''; ?>>
		<nav class="bo-problems-tabs" aria-label="Report status">
			<?php foreach ( $tabs as $value => $label ) :
				$tab_args = array( 'issue_status' => $value );
				if ( '' !== $search ) {
					$tab_args['q'] = $search;
				}
				if ( $explicit_sort ) {
					$tab_args['sort'] = $sort;
				}
				?>
				<a href="<?php echo esc_url( bakery_ordering_issue_manager_url( $tab_args ) ); ?>" <?php echo $filter === $value ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?><?php if ( $counts[ $value ] ) : ?><span<?php echo 'open' === $value ? ' class="is-attention"' : ''; ?>><?php echo esc_html( number_format_i18n( $counts[ $value ] ) ); ?></span><?php endif; ?></a>
			<?php endforeach; ?>
		</nav>
		<form class="bo-manager-filters bo-problems-filters" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
			<input type="hidden" name="bakery_dashboard" value="1">
			<input type="hidden" name="mode" value="admin">
			<input type="hidden" name="view" value="manager-problems">
			<input type="hidden" name="issue_status" value="<?php echo esc_attr( $filter ); ?>">
			<label class="bo-problems-search">Search<input type="search" name="q" value="<?php echo esc_attr( $search ); ?>" placeholder="Customer or order"></label>
			<label>Sort by<select name="sort">
				<?php foreach ( bakery_ordering_problems_list_sorts() as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value === $default_sort && ! $explicit_sort ? '' : $value ); ?>" <?php selected( $sort, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select></label>
			<div class="bo-problems-filter-actions">
				<button class="bo-button bo-primary" type="submit">Apply filters</button>
				<?php if ( '' !== $search || $sort !== $default_sort ) : ?><a class="bo-problems-clear" href="<?php echo esc_url( $clear_url ); ?>">Clear filters</a><?php endif; ?>
			</div>
		</form>
		<p class="bo-problems-count"><?php echo esc_html( sprintf( _n( '%s report', '%s reports', count( $reports ), 'bakery-ordering' ), number_format_i18n( count( $reports ) ) ) ); ?></p>
		<?php if ( ! $reports ) : ?>
			<div class="bo-problems-empty">
				<?php if ( '' !== $search ) : ?>
					<p>No reports match your search.</p>
					<a class="bo-problems-clear" href="<?php echo esc_url( $clear_url ); ?>">Clear filters</a>
				<?php elseif ( 'open' === $filter ) : ?>
					<p>You're all caught up. No problems need attention.</p>
					<a class="bo-problems-clear" href="<?php echo esc_url( bakery_ordering_issue_manager_url( array( 'issue_status' => 'all' ) ) ); ?>">View all reports</a>
				<?php else : ?>
					<p><?php echo esc_html( 'all' === $filter ? 'No reports yet.' : 'No reports in ' . $tabs[ $filter ] . '.' ); ?></p>
				<?php endif; ?>
			</div>
		<?php else : ?>
			<div class="bo-problems-table" role="table">
				<div class="bo-problems-row bo-problems-head" role="row">
					<span role="columnheader">Reported</span>
					<span role="columnheader">Customer</span>
					<span role="columnheader">Order</span>
					<span role="columnheader">Issue</span>
					<span role="columnheader">Status</span>
					<span role="columnheader" class="bo-problems-action-head">Action</span>
				</div>
				<?php foreach ( array_slice( $reports, ( $page - 1 ) * 15, 15 ) as $item ) :
					$open = in_array( $item['status'], array( 'new', 'in_review' ), true );
					$reported = (int) ( $item['created_at'] ?? 0 );
					$customer_name = bakery_ordering_issue_customer_label( $item );
					$report_url = bakery_ordering_issue_manager_url( $queue_args + array( 'report' => $item['id'] ) ) . '#bo-issue-title';
					$outcome = bakery_ordering_issue_outcomes()[ $item['outcome'] ?? 'none' ] ?? '';
					$order_details = array( 'Report #' . $item['id'] );
					if ( ! empty( $item['delivery_date'] ) ) {
						$order_details[] = 'Delivery ' . bakery_ordering_standing_date_label( $item['delivery_date'], 'D, M j' );
					}
					?>
					<div class="bo-problems-row bo-problems-item<?php echo $item['id'] === $id ? ' is-selected' : ''; ?>" role="row">
						<span class="bo-problems-cell bo-problems-reported" role="cell">
							<span class="bo-problems-date"><?php echo esc_html( $reported ? wp_date( 'M j, Y', $reported, wp_timezone() ) : '–' ); ?></span>
							<?php if ( $reported ) : ?><span class="bo-problems-sub"><?php echo esc_html( $reported < $now->getTimestamp() - 60 ? human_time_diff( $reported, $now->getTimestamp() ) . ' ago' : 'Just now' ); ?></span><?php endif; ?>
						</span>
						<span class="bo-problems-cell bo-problems-customer" role="cell"><a href="<?php echo esc_url( $report_url ); ?>"><?php echo esc_html( $customer_name ); ?></a></span>
						<span class="bo-problems-cell bo-problems-order" role="cell"><span class="bo-problems-name"><?php echo esc_html( $item['order_name'] ); ?></span><span class="bo-problems-sub"><?php echo esc_html( implode( ' · ', $order_details ) ); ?></span></span>
						<span class="bo-problems-cell bo-problems-issue" role="cell">
							<span class="bo-problems-summary" title="<?php echo esc_attr( bakery_ordering_problems_list_issue( $item ) ); ?>"><?php echo esc_html( bakery_ordering_problems_list_issue( $item ) ); ?></span>
							<?php if ( '' !== $outcome && 'none' !== ( $item['outcome'] ?? 'none' ) ) : ?><span class="bo-problems-sub"><?php echo esc_html( ( ! empty( $item['manager_filed'] ) ? 'Requested: ' : 'Customer requested: ' ) . $outcome ); ?></span><?php endif; ?>
							<?php if ( ! empty( $item['photo'] ) ) : ?><span class="bo-problems-photo">Photo</span><?php endif; ?>
						</span>
						<span class="bo-problems-cell bo-problems-status" role="cell">
							<span class="bo-problems-pill is-<?php echo esc_attr( isset( $statuses[ $item['status'] ] ) ? str_replace( '_', '-', $item['status'] ) : 'unknown' ); ?>"><?php echo esc_html( bakery_ordering_issue_display_status( $item ) ); ?></span>
							<?php if ( ! $open && ! empty( $item['resolution'] ) ) : ?><span class="bo-problems-sub"><?php echo esc_html( bakery_ordering_issue_history_summary( $item ) ); ?></span><?php endif; ?>
						</span>
						<span class="bo-problems-cell bo-problems-action" role="cell"><a class="bo-problems-open<?php echo $open ? ' is-review' : ''; ?>" href="<?php echo esc_url( $report_url ); ?>" aria-label="<?php echo esc_attr( ( $open ? 'Review' : 'Open' ) . ' report #' . $item['id'] . ' for ' . $customer_name ); ?>" <?php if ( $item['id'] === $id ) { echo 'aria-current="true"'; } ?>><?php echo $open ? 'Review' : 'Open'; ?></a></span>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php if ( $pages > 1 ) : ?>
			<nav class="bo-manager-pages" aria-label="Report pages">
				<?php if ( $page > 1 ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_issue_manager_url( array( 'bo_page' => $page - 1 ) + $queue_args ) ); ?>">Previous</a><?php endif; ?>
				<span><?php echo esc_html( sprintf( 'Page %d of %d', $page, $pages ) ); ?></span>
				<?php if ( $page < $pages ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_issue_manager_url( array( 'bo_page' => $page + 1 ) + $queue_args ) ); ?>">Next</a><?php endif; ?>
			</nav>
		<?php endif; ?>
	</section>
	<?php if ( $active_report ) :
		require __DIR__ . '/manager-problem-detail.php';
	elseif ( $id ) : ?>
		<p class="bo-manager-notice bo-manager-error" role="alert">This report is unavailable.</p>
	<?php endif; ?>
</div>
