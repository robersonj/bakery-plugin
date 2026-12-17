<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$result = bakery_ordering_customer_input( $_GET, 'bo_result' );
$from_conflict_queue = true;
$today = $snapshot['today'];
?>
<?php if ( 0 === strpos( $result, 'closure_' ) ) : ?>
	<p class="bo-manager-notice" role="status"><?php echo esc_html( false !== strpos( $result, '_mail_failed' ) ? 'Closure updated. The customer email could not be sent.' : 'Closure update saved.' ); ?></p>
<?php endif; ?>
<?php if ( ! $rows ) : ?><p>No deliveries need closure follow-up.</p><?php endif; ?>
<div class="bo-manager-conflict-cards">
	<?php foreach ( $rows as $row ) :
		$customer_request = $row['customer_request'] ?? array();
		$target = $row['target'] ?? array();
		$closure = $row['closure'] ?? null;
		$record = $target ? bakery_ordering_manager_incoming_record( $target ) : array();
		$delivery = $record['delivery'] ?? null;
		$order = $record['order'] ?? null;
		?>
		<article class="bo-card bo-manager-conflict-card<?php echo $customer_request ? ' has-customer-request' : ''; ?>">
			<p><strong class="bo-manager-conflict-label"><?php echo $customer_request ? 'Customer request' : 'Closure follow-up'; ?></strong></p>
			<h3><?php echo esc_html( bakery_ordering_standing_date_label( $row['date'], 'l, M j' ) ); ?></h3>
			<p><strong><?php echo esc_html( $row['customer'] ); ?></strong> · <?php echo esc_html( $row['name'] ); ?></p>
			<p><?php echo esc_html( $row['status'] ); ?></p>
			<?php if ( $record && $closure ) :
				$default_date = '';
				$actions = array( 'move' => 'Move delivery', 'cancel' => 'Cancel delivery' );
				if ( $customer_request ) {
					$requested_action = $customer_request['decision'];
					$actions = array( $requested_action => 'move' === $requested_action ? 'Approve requested date' : 'Approve cancellation' );
					$default_date = $customer_request['new_date'];
				}
				?>
				<div class="bo-manager-conflict-actions">
					<?php require __DIR__ . '/manager-closure-actions.php'; ?>
				</div>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( $row['url'] ); ?>"><?php echo $record ? 'View delivery details' : 'Review details'; ?></a></p>
		</article>
	<?php endforeach; ?>
</div>
