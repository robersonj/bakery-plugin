<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bo_view          = $view;
$bo_admin         = $admin;
$bo_customer_mode = true;
$customer_id      = get_current_user_id();
$can_order        = bakery_ordering_can_access_wholesale( $customer_id );
$profile          = get_user_meta( $customer_id, bakery_ordering_customer_meta_key(), true );
$account          = $profile['business'] ?? '';
$account          = $account ?: wp_get_current_user()->display_name;
$now              = bakery_ordering_now()->setTimezone( wp_timezone() );
$today            = $now->format( 'Y-m-d' );
$settings         = bakery_ordering_get_standing_order_settings();
$horizon          = $now->modify( '+' . $settings['visible_weeks'] . ' weeks' )->format( 'Y-m-d' );
$orders           = $can_order ? bakery_ordering_standing_owned_orders( $customer_id ) : array();
$order_map        = array_column( $orders, null, 'ID' );
$forecast         = $can_order ? bakery_ordering_get_deliveries( $customer_id, $today, $horizon ) : array();
$upcoming         = array_values( array_filter( $forecast, static function ( $row ) { return ! $row['pending']; } ) );
$conflicts        = array_filter( $upcoming, static function ( $row ) { return $row['conflict']; } );
$filters          = bakery_ordering_standing_filters();
$delivery_filter_counts           = array_fill_keys( array_keys( $filters ), 0 );
foreach ( $upcoming as $row ) {
	foreach ( $filters as $key => $label ) {
		$delivery_filter_counts[ $key ] += (int) bakery_ordering_standing_matches( $row, $key, $now );
	}
}
$filter = bakery_ordering_customer_input( $_GET, 'filter' );
$filter = isset( $filters[ $filter ] ) ? $filter : 'all';
$context = array( 'return_view' => $view, 'return_filter' => $filter );
$headings = array(
	'standing-orders'     => array( 'Standing Orders', 'Review recurring deliveries, request schedule changes, or adjust a single delivery.' ),
	'upcoming-deliveries' => array( 'Upcoming Deliveries', 'Review the deliveries generated from your standing orders and make one-off changes.' ),
	'delivery-calendar'   => array( 'Delivery Calendar', 'See deliveries, adjustment deadlines, and shop closures in one place.' ),
);
list( $title, $intro ) = $headings[ $view ];
?>
<div class="bo-dashboard bo-customer-view bo-standing-app">
	<?php require __DIR__ . '/sidebar.php'; ?>
	<main class="bo-main">
		<header class="bo-header bo-standing-header">
			<img class="bo-hero-pastry" src="<?php echo esc_url( plugins_url( 'assets/images/croissants.png', dirname( __FILE__ ) ) ); ?>" alt="">
			<span class="bo-account"><?php echo bakery_ordering_icon( 'user' ); ?><span><?php echo esc_html( $account ); ?></span></span>
			<div class="bo-greeting"><h1><?php echo esc_html( $title ); ?></h1><p class="bo-intro"><?php echo esc_html( $intro ); ?></p></div>
		</header>

		<?php if ( ! $can_order ) : ?>
			<p class="bo-standing-notice">An approved wholesale account is required to view and manage deliveries. The administrator preview has no customer records.</p>
		<?php else : ?>
			<?php if ( 'delivery-calendar' !== $view ) : ?>
				<div class="bo-standing-toolbar">
					<nav class="bo-standing-segments" aria-label="Standing orders views">
						<a href="<?php echo esc_url( bakery_ordering_standing_url( 'standing-orders' ) ); ?>" <?php echo 'standing-orders' === $view ? 'aria-current="page"' : ''; ?>><?php echo bakery_ordering_icon( 'layers' ); ?> Standing orders <span><?php echo esc_html( count( $orders ) ); ?></span></a>
						<a href="<?php echo esc_url( bakery_ordering_standing_url( 'upcoming-deliveries' ) ); ?>" <?php echo 'upcoming-deliveries' === $view ? 'aria-current="page"' : ''; ?>><?php echo bakery_ordering_icon( 'truck' ); ?> Upcoming deliveries &amp; adjustments <?php if ( ! empty( $delivery_filter_counts['attention'] ) ) : ?><span><?php echo esc_html( $delivery_filter_counts['attention'] . ' need attention' ); ?></span><?php endif; ?></a>
					</nav>
					<?php if ( 'standing-orders' === $view ) : ?>
						<a class="bo-button bo-primary" href="<?php echo esc_url( bakery_ordering_standing_url( $view, array( 'editor' => 'new' ) ) ); ?>">＋ New standing order</a>
					<?php else : ?>
						<p class="bo-standing-muted">Through <?php echo esc_html( bakery_ordering_standing_date_label( $horizon, 'M j' ) ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php bakery_ordering_standing_notice( bakery_ordering_customer_input( $_GET, 'bo_standing_notice' ) ); ?>
			<?php if ( $conflicts ) : ?>
				<aside class="bo-standing-notice is-warning bo-standing-closure-banner">
					<div><strong><?php echo esc_html( sprintf( _n( '%d upcoming delivery can’t be fulfilled — shop closed', '%d upcoming deliveries can’t be fulfilled — shop closed', count( $conflicts ), 'bakery-ordering' ), count( $conflicts ) ) ); ?></strong>
						<ul><?php foreach ( array_slice( $conflicts, 0, 4 ) as $row ) : ?><li><b><?php echo esc_html( bakery_ordering_standing_date_label( $row['date'], 'D, M j' ) ); ?></b> — <?php echo esc_html( $row['closure']['label'] . ' (' . $row['standing_order']->post_title . ')' ); ?></li><?php endforeach; ?></ul>
					</div>
					<a class="bo-button bo-primary" href="<?php echo esc_url( bakery_ordering_standing_url( 'upcoming-deliveries', array( 'filter' => 'attention' ) ) ); ?>">Review options</a>
				</aside>
			<?php endif; ?>

			<?php
			if ( 'standing-orders' === $view ) {
				require __DIR__ . '/standing-orders/overview.php';
				require __DIR__ . '/standing-orders/editor.php';
			} elseif ( 'upcoming-deliveries' === $view ) {
				require __DIR__ . '/standing-orders/upcoming.php';
			} else {
				require __DIR__ . '/standing-orders/calendar.php';
			}
			?>
		<?php endif; ?>
	</main>
	<?php require __DIR__ . '/cart.php'; ?>
</div>
