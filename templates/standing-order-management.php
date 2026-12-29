<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sheet = 'deliveries' === $tab ? bakery_ordering_production_sheet( $_GET ) : '';
if ( $sheet ) {
	?>
	<div class="bo-dashboard bo-standing-management bo-delivery-print">
		<main class="bo-main bo-management-main">
			<?php require __DIR__ . '/standing-management/deliveries.php'; ?>
		</main>
	</div>
	<?php
	return;
}

$customers = array();
$states    = array( 'pending' => 'Pending approval', 'active' => 'Active', 'paused' => 'Paused', 'rejected' => 'Rejected', 'ended' => 'Ended' );
foreach ( $orders as $order ) {
	$customer_id = (int) get_post_meta( $order->ID, '_bo_customer_id', true );
	if ( $customer_id && ! isset( $customers[ $customer_id ] ) ) {
		$customers[ $customer_id ] = bakery_ordering_standing_customer_label( $customer_id );
	}
}
asort( $customers, SORT_NATURAL | SORT_FLAG_CASE );
$result  = bakery_ordering_customer_input( $_GET, 'bo_result' );
$notices = array(
	'approved'                 => 'Request approved. The customer was notified.',
	'rejected'                 => 'Request rejected. The customer was notified.',
	'approved_mail_failed'     => 'Request approved. WordPress could not send the customer email.',
	'rejected_mail_failed'     => 'Request rejected. WordPress could not send the customer email.',
	'handled'                  => 'Closure request marked as handled. The customer was notified.',
	'handled_mail_failed'      => 'Closure request marked as handled. WordPress could not send the customer email.',
	'closure_move'             => 'Delivery moved and customer notified.',
	'closure_cancel'           => 'Delivery canceled and customer notified.',
	'closure_move_mail_failed' => 'Delivery moved. WordPress could not send the customer email.',
	'closure_cancel_mail_failed' => 'Delivery canceled. WordPress could not send the customer email.',
	'invalid_date'             => 'The requested date is unavailable. Review the delivery and choose an open date.',
	'edited'                   => 'Standing order updated. The customer was notified.',
	'edited_mail_failed'       => 'Standing order updated. WordPress could not send the customer email.',
	'paused'                   => 'Standing order paused. The customer was notified.',
	'paused_mail_failed'       => 'Standing order paused. WordPress could not send the customer email.',
	'no_changes'               => 'This schedule already has those settings.',
	'invalid_effective_date'   => 'Choose a start date within the requested schedule whose delivery cutoff is still open.',
	'rejection_note_required'  => 'Add a note for the customer before rejecting.',
	'closure_note_required'    => 'Add a reply to the customer before marking the request as handled.',
	'stale'                    => 'This request changed or was already reviewed. Check the latest details.',
	'customer_unapproved'      => 'This customer no longer has approved wholesale access.',
	'invalid_schedule'         => 'The proposal no longer meets the current delivery-day, date, or product rules. It is still waiting for review.',
	'busy'                     => 'Another change is being saved. Try again.',
	'save_failed'              => 'The change could not be saved. Try again.',
	'fulfillment_finished'     => 'Fulfillment check finished.',
	'fulfillment_needs_review' => 'Fulfillment check finished. Some deliveries are awaiting retry.',
	'woocommerce_unavailable' => 'WooCommerce is unavailable. No orders were created.',
);
$success = in_array( $result, array( 'approved', 'rejected', 'handled', 'closure_move', 'closure_cancel', 'edited', 'paused', 'no_changes', 'fulfillment_finished' ), true );
$heading_title = array( 'deliveries' => 'Production & Deliveries', 'settings' => 'Settings' )[ $tab ] ?? 'Standing Orders';
$heading_context = array( 'deliveries' => 'What to bake and deliver', 'settings' => 'Bakery workspace' )[ $tab ] ?? '';
$workspace_tabs  = ! in_array( $tab, array( 'deliveries', 'settings' ), true );
$heading_description = array(
	'deliveries' => 'Pick a day to see customer deliveries and totals for the baking team.',
	'settings' => 'Manage delivery days, cutoffs, closures, and problem reporting.',
)[ $tab ] ?? 'Review customer requests and manage recurring delivery schedules.';
?>
<div class="bo-dashboard bo-standing-management<?php echo $workspace_tabs ? ' bo-standing-workspace' : ''; ?>">
	<?php require __DIR__ . '/sidebar.php'; ?>
	<main class="bo-main bo-management-main">
	<?php require __DIR__ . '/manager-heading.php'; ?>
	<?php if ( ! in_array( $tab, array( 'deliveries', 'settings' ), true ) ) : ?>
		<nav class="bo-management-tabs bo-standing-workspace-tabs" aria-label="Standing order management">
			<?php foreach ( array( 'approvals' => 'Needs approval', 'orders' => 'All standing orders', 'closure-requests' => 'Closure requests', 'fulfillment' => 'Fulfillment' ) as $key => $label ) :
				$count = 'approvals' === $key ? bakery_ordering_attention_counts()['approvals'] : ( 'orders' === $key ? count( $orders ) : null );
				?>
				<a class="bo-management-tab" href="<?php echo esc_url( bakery_ordering_standing_management_url( $key ) ); ?>" <?php echo $key === $tab ? 'aria-current="page"' : ''; ?>>
					<?php echo esc_html( $label ); ?><?php if ( $count ) : ?><span<?php echo 'approvals' === $key ? ' class="is-attention"' : ''; ?>><?php echo esc_html( number_format_i18n( $count ) ); ?></span><?php endif; ?>
				</a>
				<?php if ( 'orders' === $key ) : ?><a class="bo-management-tab" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'orders' ) . '#bo-standing-filter' ); ?>">By customer<?php if ( $customers ) : ?> <span><?php echo esc_html( number_format_i18n( count( $customers ) ) ); ?></span><?php endif; ?></a><?php endif; ?>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>
	<?php if ( isset( $notices[ $result ] ) ) : ?>
		<div class="notice inline <?php echo $success ? 'notice-success' : 'notice-warning'; ?>" role="<?php echo $success ? 'status' : 'alert'; ?>"><p><?php echo esc_html( $notices[ $result ] ); ?></p></div>
	<?php endif; ?>
	<?php
	if ( 'approvals' === $tab ) {
		require __DIR__ . '/standing-management/approvals.php';
	} elseif ( 'closure-requests' === $tab ) {
		require __DIR__ . '/standing-management/closure-requests.php';
	} elseif ( 'deliveries' === $tab ) {
		require __DIR__ . '/standing-management/deliveries.php';
	} elseif ( 'settings' === $tab ) {
		bakery_ordering_standing_order_settings_page();
	} elseif ( 'fulfillment' === $tab ) {
		require __DIR__ . '/standing-management/fulfillment.php';
	} else {
		require __DIR__ . '/standing-management/orders.php';
	}
	?>
	</main>
</div>
