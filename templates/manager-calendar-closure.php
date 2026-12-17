<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$result = bakery_ordering_customer_input( $_GET, 'closure_result' );
$token  = bakery_ordering_customer_input( $_GET, 'confirmation' );
$draft  = $token ? bakery_ordering_calendar_closure_draft( $token ) : null;
if ( $token && ( ! $draft || $draft['day'] !== $selected ) ) {
	$draft = null;
	$result = 'closure_expired';
}
$notices = array(
	'closure_saved'           => 'Closure saved.',
	'closure_removed'         => 'Closure removed.',
	'closure_expired'         => 'The confirmation expired. Open the closure and review it again.',
	'closure_invalid'         => 'Choose valid dates and enter a closure label.',
	'closures_stale'          => 'The closure list changed. Review the latest dates before trying again.',
	'closure_preview_changed' => 'The affected deliveries changed. Review the updated count before saving.',
	'closure_save_failed'     => 'The closure could not be saved. Try again.',
	'busy'                    => 'Someone else is updating closures. Try again.',
);
$ok = in_array( $result, array( 'closure_saved', 'closure_removed' ), true );
?>
<div class="bo-calendar-closure-form">
	<h3>Closures</h3>
	<?php if ( isset( $notices[ $result ] ) ) : ?><p class="bo-manager-notice<?php echo $ok ? '' : ' bo-manager-error'; ?>" role="<?php echo $ok ? 'status' : 'alert'; ?>"><?php echo esc_html( $notices[ $result ] ); ?></p><?php endif; ?>
	<?php if ( $draft ) :
		$entry  = $draft['closure'];
		$remove = 'remove' === $draft['task'];
		$count  = count( $draft['impact']['keys'] );
		?>
		<section class="bo-review-decision">
			<h4><?php echo $remove ? 'Remove this closure?' : 'Save this closure?'; ?></h4>
			<p><strong><?php echo esc_html( $entry['label'] ); ?></strong><br>
				<?php echo esc_html( bakery_ordering_standing_date_label( $entry['start'], 'M j, Y' ) ); ?><?php if ( $entry['start'] !== $entry['end'] ) : ?> – <?php echo esc_html( bakery_ordering_standing_date_label( $entry['end'], 'M j, Y' ) ); ?><?php endif; ?>
			</p>
			<?php if ( $remove ) : ?>
				<p>Dates covered by another closure will still be closed.</p>
			<?php elseif ( $count ) : ?>
				<p class="bo-manager-notice bo-manager-error" role="alert"><strong><?php echo esc_html( sprintf( _n( '%d existing delivery will be affected.', '%d existing deliveries will be affected.', $count, 'bakery-ordering' ), $count ) ); ?></strong></p>
				<ul><?php foreach ( array_slice( $draft['impact']['days'], 0, 7, true ) as $affected_day => $amount ) : ?>
					<li><?php echo esc_html( bakery_ordering_standing_date_label( $affected_day, 'D, M j' ) . ' · ' . sprintf( _n( '%d delivery', '%d deliveries', $amount, 'bakery-ordering' ), $amount ) ); ?></li>
				<?php endforeach; ?></ul>
				<?php if ( count( $draft['impact']['days'] ) > 7 ) : ?><p><?php echo esc_html( sprintf( '%d more affected dates', count( $draft['impact']['days'] ) - 7 ) ); ?></p><?php endif; ?>
				<p>Affected deliveries need follow-up. Saving the closure keeps their original dates.</p>
			<?php else : ?><p>No existing deliveries will be affected by the newly closed dates.</p><?php endif; ?>
			<form class="bo-manager-order-actions" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( bakery_ordering_calendar_closure_nonce( $draft['task'], $selected, $draft['index'], $token ), '_wpnonce', false ); ?>
				<input type="hidden" name="action" value="bakery_ordering_calendar_closure">
				<input type="hidden" name="confirmation" value="<?php echo esc_attr( $token ); ?>">
				<button class="bo-button bo-primary" type="submit"><?php echo $remove ? 'Confirm removal' : 'Save closure'; ?></button>
				<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_calendar_url( $selected ) ); ?>">Cancel</a>
			</form>
		</section>
	<?php else :
		$task      = bakery_ordering_customer_input( $_GET, 'closure_task' );
		$raw_index = bakery_ordering_customer_input( $_GET, 'closure_index' );
		$index     = 'edit' === $task ? filter_var( $raw_index, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) ) : '';
		$entry     = 'edit' === $task && false !== $index ? ( $closures[ $index ] ?? null ) : null;
		if ( $entry && ( $selected < $entry['start'] || $selected > $entry['end'] ) ) {
			$entry = null;
		}
		$revision = bakery_ordering_closure_revision( $closures );
		foreach ( $effective_closures as $holiday ) :
			if ( 'holiday' !== ( $holiday['source'] ?? '' ) || $selected !== $holiday['start'] ) {
				continue;
			}
			?>
			<div class="bo-calendar-existing-closure">
				<p><strong><?php echo esc_html( $holiday['label'] ); ?></strong> · Availability holiday (read-only)</p>
				<a href="<?php echo esc_url( bakery_ordering_manager_url( 'availability' ) ); ?>">Change in Availability</a>
			</div>
		<?php endforeach;
		if ( 'add' === $task || $entry ) :
			$entry = $entry ?: array( 'start' => $selected, 'end' => '', 'label' => '' );
			?>
			<form class="bo-issue-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( bakery_ordering_calendar_closure_nonce( $task, $selected, $index ), '_wpnonce', false ); ?>
				<input type="hidden" name="action" value="bakery_ordering_calendar_closure">
				<input type="hidden" name="day" value="<?php echo esc_attr( $selected ); ?>">
				<input type="hidden" name="closure_task" value="<?php echo esc_attr( $task ); ?>">
				<input type="hidden" name="closure_index" value="<?php echo esc_attr( $index ); ?>">
				<input type="hidden" name="revision" value="<?php echo esc_attr( $revision ); ?>">
				<label>Closure label<input type="text" name="label" value="<?php echo esc_attr( $entry['label'] ); ?>" maxlength="120" required></label>
				<label>Starts<input type="date" name="start" value="<?php echo esc_attr( $entry['start'] ); ?>" required></label>
				<label>Ends (optional)<input type="date" name="end" value="<?php echo esc_attr( $entry['end'] === $entry['start'] ? '' : $entry['end'] ); ?>"></label>
				<div class="bo-manager-order-actions"><button class="bo-button bo-primary" type="submit">Review closure</button>
					<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_calendar_url( $selected ) ); ?>">Cancel</a></div>
			</form>
		<?php else : ?>
			<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_calendar_url( $selected, array( 'closure_task' => 'add' ) ) ); ?>"><?php echo bakery_ordering_icon( 'calendar' ); ?> Add closure</a>
			<?php foreach ( $closures as $index => $entry ) :
				if ( $selected < $entry['start'] || $selected > $entry['end'] ) {
					continue;
				}
				?>
				<div class="bo-calendar-existing-closure">
					<p><strong><?php echo esc_html( $entry['label'] ); ?></strong><br><?php echo esc_html( bakery_ordering_standing_date_label( $entry['start'], 'M j, Y' ) ); ?><?php if ( $entry['start'] !== $entry['end'] ) : ?> – <?php echo esc_html( bakery_ordering_standing_date_label( $entry['end'], 'M j, Y' ) ); ?><?php endif; ?></p>
					<div class="bo-manager-order-actions">
						<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_calendar_url( $selected, array( 'closure_task' => 'edit', 'closure_index' => $index ) ) ); ?>"><?php echo bakery_ordering_icon( 'edit' ); ?> Edit closure</a>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( bakery_ordering_calendar_closure_nonce( 'remove', $selected, $index ), '_wpnonce', false ); ?>
							<input type="hidden" name="action" value="bakery_ordering_calendar_closure">
							<input type="hidden" name="day" value="<?php echo esc_attr( $selected ); ?>">
							<input type="hidden" name="closure_task" value="remove">
							<input type="hidden" name="closure_index" value="<?php echo esc_attr( $index ); ?>">
							<input type="hidden" name="revision" value="<?php echo esc_attr( $revision ); ?>">
							<button class="bo-button" type="submit"><?php echo bakery_ordering_icon( 'delete' ); ?> Remove closure</button>
						</form>
					</div>
				</div>
			<?php endforeach; ?>
		<?php endif; ?>
	<?php endif; ?>
</div>
