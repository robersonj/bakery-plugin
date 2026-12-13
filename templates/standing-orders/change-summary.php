<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( $pending_change && in_array( $status, array( 'active', 'paused' ), true ) ) :
	$changes = array();
	if ( $schedule['name'] !== $pending_change['name'] ) {
		$changes[] = sprintf( 'Order name changed to %s', $pending_change['name'] );
	}
	foreach ( $weekday_labels as $day => $label ) {
		$was_selected = in_array( $day, $days, true );
		$is_selected  = in_array( $day, $pending_change['weekdays'], true );
		if ( $was_selected !== $is_selected ) {
			$changes[] = $label . ( $is_selected ? ' added to the delivery schedule' : ' removed from the delivery schedule' );
		}
	}
	$billing = $pending_change['billing'] ?? $schedule['billing'];
	if ( $billing !== $schedule['billing'] ) {
		$changes[] = 'daily' === $billing['frequency']
			? 'Requested daily billing'
			: sprintf( 'Requested weekly billing on %s', $weekday_labels[ $billing['day'] ] ?? $billing['day'] );
	}
	$proposed_items = $pending_change['items'];
	foreach ( array_keys( $matrix + $proposed_items ) as $product_id ) {
		$name = get_the_title( $product_id ) ?: 'Unavailable item';
		if ( ! isset( $matrix[ $product_id ] ) ) {
			$changes[] = $name . ' added';
		} elseif ( ! isset( $proposed_items[ $product_id ] ) ) {
			$changes[] = $name . ' removed';
		}
		foreach ( $weekday_labels as $day => $label ) {
			$before = (int) ( $matrix[ $product_id ][ $day ] ?? 0 );
			$after  = (int) ( $proposed_items[ $product_id ][ $day ] ?? 0 );
			if ( $before !== $after ) {
				$changes[] = sprintf( '%s · %s: %d → %d', $name, $label, $before, $after );
			}
		}
	}
	?>
	<div class="bo-standing-notice is-info" id="<?php echo esc_attr( 'bo-pending-change-' . $id ); ?>" tabindex="-1">
		<strong>Permanent adjustment · Awaiting approval</strong>
		<p>Your current standing order stays in effect until approval.</p>
		<?php if ( $changes ) : ?>
			<ul><?php foreach ( $changes as $change ) : ?><li><?php echo esc_html( $change ); ?></li><?php endforeach; ?></ul>
		<?php else : ?><p>No differences from the current standing order.</p><?php endif; ?>
	</div>
<?php endif; ?>

<?php if ( $temporary_deliveries ) : ?>
	<section class="bo-standing-inset">
		<strong>Temporary Adjustment Active</strong>
		<p>These changes apply to the dates shown.</p>
		<?php require __DIR__ . '/temporary-details.php'; ?>
	</section>
<?php endif; ?>
