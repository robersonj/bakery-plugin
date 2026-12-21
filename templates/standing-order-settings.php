<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$result = bakery_ordering_customer_input( $_GET, 'bo_result' );
$notices = array(
	'saved'            => 'Changes saved.',
	'invalid_issue_settings' => 'Enter a valid reporting window in days.',
	'invalid_settings' => 'Enter a valid cutoff and calendar horizon. Your saved settings were kept.',
	'closures_stale' => 'The closure list changed. Review the latest dates before saving again.',
	'busy' => 'Someone else is updating closures. Try again.',
	'closure_save_failed' => 'Closures could not be saved. Try again.',
	'invalid_closures' => 'Enter a start date and label for each closure. An end date must be on or after the start date. Your saved closures were kept.',
);
$closures_revision = bakery_ordering_closure_revision( $closures );
$closures[] = array( 'start' => '', 'end' => '', 'label' => '' );
?>
<section class="bo-management-settings">
	<?php if ( isset( $notices[ $result ] ) ) : ?>
		<div class="notice <?php echo 'saved' === $result ? 'notice-success' : 'notice-error'; ?>"><p><?php echo esc_html( $notices[ $result ] ); ?></p></div>
	<?php endif; ?>

	<?php require __DIR__ . '/weekly-order-settings.php'; ?>

	<h2>Delivery schedule</h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'bakery_ordering_save_standing_order_settings' ); ?>
		<input type="hidden" name="action" value="bakery_ordering_save_standing_order_settings">
		<input type="hidden" name="section" value="settings">
		<fieldset>
			<legend><strong>Allowed delivery days</strong></legend>
			<?php foreach ( bakery_ordering_weekdays() as $day => $label ) : ?>
				<label><input type="checkbox" name="weekdays[]" value="<?php echo esc_attr( $day ); ?>" <?php checked( in_array( $day, $settings['weekdays'], true ) ); ?>> <?php echo esc_html( $label ); ?></label>
			<?php endforeach; ?>
			<p class="description">Default: Tuesday–Saturday (placeholder – not decided).</p>
		</fieldset>
		<p>
			<label>Days before delivery <input type="number" name="cutoff_days" min="0" max="9999" required value="<?php echo esc_attr( $settings['cutoff_days'] ); ?>"></label>
			<label>Cutoff time <input type="time" name="cutoff_time" required value="<?php echo esc_attr( $settings['cutoff_time'] ); ?>"></label>
		</p>
		<p class="description">Default: 1 day before delivery at 14:00 in the WordPress site timezone (placeholder – not decided).</p>
		<p><label><input type="checkbox" name="shift_cutoff" value="1" <?php checked( $settings['shift_cutoff'] ); ?>> If the cutoff day is a closure, move the cutoff to the previous open day</label></p>
		<p class="description">Default: enabled (placeholder – not decided).</p>
		<p><label>Weeks visible to customers <input type="number" name="visible_weeks" min="1" max="9999" required value="<?php echo esc_attr( $settings['visible_weeks'] ); ?>"></label></p>
		<p class="description">Default: 8 weeks (placeholder – not decided).</p>
		<button type="submit" class="bo-button bo-primary">Save settings</button>
	</form>

	<h2>Problem report settings</h2>
	<form class="bo-issue-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'bakery_ordering_save_standing_order_settings' ); ?>
		<input type="hidden" name="action" value="bakery_ordering_save_standing_order_settings">
		<input type="hidden" name="section" value="issues">
		<label>Reporting window in days (placeholder – not decided)
			<input type="number" name="issue_report_days" min="0" max="9999" required value="<?php echo esc_attr( $settings['issue_report_days'] ); ?>">
			<small>Enter 0 to allow a report without a time limit.</small>
		</label>
		<p><label><input type="checkbox" name="issue_photo_required" value="1" <?php checked( $settings['issue_photo_required'] ); ?>> Require a photo from customers (placeholder – not decided)</label></p>
		<label>Refund and credit wording for customers (placeholder – not decided)
			<textarea name="issue_customer_wording" rows="3" maxlength="3000"><?php echo esc_textarea( $settings['issue_customer_wording'] ); ?></textarea>
		</label>
		<button class="bo-button bo-primary" type="submit">Save reporting settings</button>
	</form>

	<h2>Closures</h2>
	<?php
	$year = bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y' );
	$holidays = array_filter( bakery_ordering_get_effective_closures( $year . '-01-01', $year . '-12-31' ), static function ( $entry ) use ( $year ) {
		return 'holiday' === ( $entry['source'] ?? '' ) && $year === substr( $entry['start'], 0, 4 );
	} );
	?>
	<h3>Availability holidays</h3>
	<p>These recurring closures are read-only here. <a href="<?php echo esc_url( bakery_ordering_manager_url( 'availability' ) ); ?>">Change in Availability</a></p>
	<?php if ( $holidays ) : ?>
		<ul><?php foreach ( $holidays as $holiday ) : ?>
			<li><?php echo esc_html( $holiday['label'] . ' · ' . bakery_ordering_format_calendar_date( $holiday['start'] ) . ' · Availability' ); ?></li>
		<?php endforeach; ?></ul>
	<?php else : ?><p>No Availability holidays selected.</p><?php endif; ?>
	<h3>Manual closures</h3>
	<p>Enter an end date for a multi-day closure. Select Delete to remove a saved closure, then choose Save closures.</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'bakery_ordering_save_standing_order_settings', 'bakery_ordering_closures_nonce' ); ?>
		<input type="hidden" name="action" value="bakery_ordering_save_standing_order_settings">
		<input type="hidden" name="section" value="closures">
		<input type="hidden" name="closures_revision" value="<?php echo esc_attr( $closures_revision ); ?>">
		<div class="bo-management-table-scroll"><table class="bo-management-table">
			<thead><tr><th scope="col">Start date</th><th scope="col">End date (optional)</th><th scope="col">Label</th><th scope="col">Delete</th></tr></thead>
			<tbody>
				<?php foreach ( $closures as $index => $closure ) : ?>
					<tr>
						<td><input type="date" aria-label="<?php echo esc_attr( sprintf( 'Closure %d start date', $index + 1 ) ); ?>" name="closures[<?php echo esc_attr( $index ); ?>][start]" value="<?php echo esc_attr( $closure['start'] ); ?>"></td>
						<td><input type="date" aria-label="<?php echo esc_attr( sprintf( 'Closure %d end date', $index + 1 ) ); ?>" name="closures[<?php echo esc_attr( $index ); ?>][end]" value="<?php echo esc_attr( $closure['end'] !== $closure['start'] ? $closure['end'] : '' ); ?>"></td>
						<td><input type="text" aria-label="<?php echo esc_attr( sprintf( 'Closure %d label', $index + 1 ) ); ?>" name="closures[<?php echo esc_attr( $index ); ?>][label]" value="<?php echo esc_attr( $closure['label'] ); ?>"></td>
						<td><?php if ( '' !== $closure['start'] ) : ?><input type="checkbox" aria-label="<?php echo esc_attr( sprintf( 'Delete closure %d', $index + 1 ) ); ?>" name="closures[<?php echo esc_attr( $index ); ?>][delete]" value="1"><?php endif; ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table></div>
		<input type="hidden" name="bakery_ordering_closures_complete" value="1">
		<button type="submit" class="bo-button bo-primary">Save closures</button>
	</form>
</section>
<section class="bo-card bo-settings-permissions" aria-labelledby="bo-settings-permissions-title">
	<h2 id="bo-settings-permissions-title"><?php echo bakery_ordering_icon( 'users' ); ?> Who can do what</h2>
	<p>Every manager action currently requires a WordPress administrator account. Staff roles are still to be decided.</p>
	<dl class="bo-settings-permission-list">
		<?php foreach ( array( 'Manage orders and deliveries', 'Review standing order requests', 'Review problem reports', 'Record and issue refunds', 'Manage closures and bakery settings' ) as $permission ) : ?>
			<div><dt><?php echo esc_html( $permission ); ?></dt><dd>Administrator</dd></div>
		<?php endforeach; ?>
	</dl>
</section>
