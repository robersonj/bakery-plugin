<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! bakery_ordering_can_manage_orders() ) {
	wp_die( esc_html__( 'You do not have permission to manage bakery orders.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
}

$bo_view = $view;
$bo_admin = true;
$bo_customer_mode = false;
$snapshot = bakery_ordering_manager_snapshot();
$print = 'manager-incoming' === $view && '1' === bakery_ordering_customer_input( $_GET, 'print' );
$is_manager_refund = 'manager-problems' === $view && '1' === bakery_ordering_customer_input( $_GET, 'create' );
$bo_drawer_open = 'manager-problems' === $view && '1' !== bakery_ordering_customer_input( $_GET, 'create' )
	&& bakery_ordering_issue_record( absint( bakery_ordering_customer_input( $_GET, 'report' ) ) );
$titles = array(
	'manager-today'    => 'Today',
	'manager-incoming' => 'Incoming Orders',
	'manager-problems' => 'Problems & Refunds',
	'manager-conflicts' => 'Closure conflicts',
	'manager-calendar' => 'Calendar',
	'manager-messages' => 'Messages',
	'manager-history'  => 'Order History',
);
$heading_title = $titles[ $view ];
$heading_context = 'manager-today' === $view ? bakery_ordering_standing_date_label( $snapshot['today'], 'D, M j' ) : '';
$heading_description = array(
	'manager-today' => 'See what needs attention and what is going out the door.',
	'manager-problems' => 'Review customer reports and decide how to help.',
	'manager-messages' => 'Customer conversations with the bakery team.',
	'manager-history' => 'Past orders and deliveries.',
)[ $view ] ?? '';
?>
<div class="bo-dashboard bo-manager<?php echo $print ? ' bo-manager-print' : ''; ?>">
	<?php if ( ! $print ) { require __DIR__ . '/sidebar.php'; } ?>
	<main class="bo-main bo-manager-main">
		<?php if ( ! $print && ! $is_manager_refund ) { require __DIR__ . '/manager-heading.php'; } elseif ( $print && ! isset( $_GET['source'] ) && ! isset( $_GET['order_id'] ) ) { ?><h1>Incoming Orders</h1><?php } ?>
		<?php if ( 'manager-today' === $view ) : ?>
			<?php require __DIR__ . '/manager-today.php'; ?>
		<?php elseif ( 'manager-incoming' === $view ) : ?>
			<?php require __DIR__ . '/manager-incoming.php'; ?>
		<?php elseif ( 'manager-conflicts' === $view ) :
			$rows = $snapshot['conflicts'];
			?>
			<section class="bo-card">
				<h2>Deliveries needing follow-up</h2>
				<p>Showing unresolved closure requests and affected deliveries through <?php echo esc_html( bakery_ordering_standing_date_label( $snapshot['last'], 'F j, Y' ) ); ?>.</p>
				<?php
				$per_page = 25;
				$pages = (int) ceil( count( $rows ) / $per_page );
				$page  = min( max( 1, $pages ), max( 1, absint( bakery_ordering_customer_input( $_GET, 'bo_page' ) ) ) );
				$rows  = array_slice( $rows, ( $page - 1 ) * $per_page, $per_page );
				require __DIR__ . '/manager-closure-cards.php';
				?>
				<?php if ( $pages > 1 ) : ?>
					<nav class="bo-manager-pages" aria-label="Result pages">
						<?php if ( $page > 1 ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_url( $view, array( 'bo_page' => $page - 1 ) ) ); ?>">Previous</a><?php endif; ?>
						<span><?php echo esc_html( sprintf( 'Page %1$d of %2$d', $page, $pages ) ); ?></span>
						<?php if ( $page < $pages ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_url( $view, array( 'bo_page' => $page + 1 ) ) ); ?>">Next</a><?php endif; ?>
					</nav>
				<?php endif; ?>
			</section>
		<?php elseif ( 'manager-calendar' === $view ) : ?>
			<?php
			$calendar_customers = bakery_ordering_manager_calendar_customers();
			require __DIR__ . '/manager-calendar.php';
			?>
		<?php elseif ( 'manager-messages' === $view ) : ?>
			<?php require __DIR__ . '/manager-messages.php'; ?>
		<?php elseif ( 'manager-history' === $view ) : ?>
			<?php require __DIR__ . '/manager-history.php'; ?>
		<?php else : ?>
			<?php require __DIR__ . '/manager-problems.php'; ?>
		<?php endif; ?>
	</main>
</div>
