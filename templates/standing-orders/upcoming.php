<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$this_week_order = absint( bakery_ordering_customer_input( $_GET, 'this_week_order' ) );
$current_week = $now->modify( '-' . $now->format( 'w' ) . ' days' )->setTime( 0, 0 );
$max_offset = (int) $settings['visible_weeks'];
$offset = min( $max_offset, max( 0, (int) bakery_ordering_customer_input( $_GET, 'delivery_week' ) ) );
$week_start = $current_week->modify( '+' . $offset . ' weeks' )->format( 'Y-m-d' );
$week_end = $current_week->modify( '+' . $offset . ' weeks' )->modify( '+6 days' )->format( 'Y-m-d' );
$context['return_delivery_week'] = $offset;
$context['return_week_order'] = $this_week_order;
$week_label = 0 === $offset ? 'Current week' : ( 1 === $offset ? 'Next week' : sprintf( '%d weeks ahead', $offset ) );
$rows = array_filter( $upcoming, static function ( $row ) use ( $week_start, $week_end, $filter, $now, $this_week_order ) {
	return $row['date'] >= $week_start && $row['date'] <= $week_end
		&& ( ! $this_week_order || $this_week_order === (int) $row['standing_order']->ID )
		&& bakery_ordering_standing_matches( $row, $filter, $now );
} );
$week_url = static function ( $week, $selected_filter ) use ( $this_week_order ) {
	$args = array( 'delivery_week' => $week, 'filter' => $selected_filter );
	if ( $this_week_order ) {
		$args['this_week_order'] = $this_week_order;
	}
	return bakery_ordering_standing_url( 'upcoming-deliveries', $args );
};
?>
<?php if ( $this_week_order ) : ?>
	<p class="bo-standing-inset">Showing deliveries for the selected standing order. <a href="<?php echo esc_url( bakery_ordering_standing_url( 'upcoming-deliveries' ) ); ?>">View all upcoming deliveries</a></p>
<?php else : ?>
<nav class="bo-standing-filters" aria-label="Filter deliveries">
	<?php foreach ( $filters as $key => $label ) : ?>
		<a class="bo-standing-pill" href="<?php echo esc_url( $week_url( $offset, $key ) ); ?>" <?php echo $key === $filter ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?><?php if ( 'all' !== $key ) : ?> <span><?php echo esc_html( $delivery_filter_counts[ $key ] ); ?></span><?php endif; ?></a>
	<?php endforeach; ?>
</nav>
<?php endif; ?>
<section class="bo-standing-week<?php echo $offset ? ' is-future-week' : ''; ?>">
	<h2><?php echo esc_html( $week_label . ' · ' . bakery_ordering_standing_date_label( $week_start, 'M j' ) . ' – ' . bakery_ordering_standing_date_label( $week_end, 'M j, Y' ) ); ?></h2>
	<?php if ( ! $rows ) : ?><p class="bo-card bo-standing-empty">No deliveries match this week.</p><?php else : ?>
		<div class="bo-standing-row-list">
			<?php foreach ( $rows as $row ) { require __DIR__ . '/delivery.php'; } ?>
		</div>
	<?php endif; ?>
	<nav class="bo-standing-actions bo-standing-week-nav" aria-label="Delivery weeks">
		<?php if ( $offset > 0 ) : ?><a class="bo-button" href="<?php echo esc_url( $week_url( $offset - 1, $filter ) ); ?>">← Previous week</a><?php endif; ?>
		<?php if ( $offset > 0 ) : ?><a class="bo-button" href="<?php echo esc_url( $week_url( 0, $filter ) ); ?>">Current week</a><?php endif; ?>
		<?php if ( $offset < $max_offset ) : ?><a class="bo-button" href="<?php echo esc_url( $week_url( $offset + 1, $filter ) ); ?>">Next week →</a><?php endif; ?>
	</nav>
</section>
