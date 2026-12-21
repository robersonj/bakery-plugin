<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$weekly = bakery_ordering_weekly_settings();
$weekly_result = bakery_ordering_customer_input( $_GET, 'weekly_settings' );
?>
<h2>Weekly Order Sheet</h2>
<?php if ( $weekly_result ) : ?>
	<p role="status"><?php echo 'saved' === $weekly_result ? 'Weekly Order Sheet settings saved.' : 'Enter valid schedule and fee settings.'; ?></p>
<?php endif; ?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bo-issue-form">
	<?php wp_nonce_field( 'bakery_ordering_weekly_settings' ); ?>
	<input type="hidden" name="action" value="bakery_ordering_weekly_settings">
	<label><input type="checkbox" name="enabled" value="1" <?php checked( $weekly['enabled'] ); ?>> Enable Weekly Order Sheet submissions</label>
	<?php foreach ( array( 'delivery_weekday' => 'Delivery weekday', 'cutoff_weekday' => 'Cutoff weekday in the prior week', 'late_fee_deadline_weekday' => 'Late fee deadline weekday' ) as $field => $label ) : ?>
		<label><?php echo esc_html( $label ); ?>
			<select name="<?php echo esc_attr( $field ); ?>">
				<?php if ( 'late_fee_deadline_weekday' === $field ) : ?><option value="">No hard deadline</option><?php endif; ?>
				<?php foreach ( bakery_ordering_weekdays() as $day => $day_label ) : ?>
					<option value="<?php echo esc_attr( $day ); ?>" <?php selected( $weekly[ $field ], $day ); ?>><?php echo esc_html( $day_label ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
	<?php endforeach; ?>
	<label>Cutoff time (site timezone) <input type="time" name="cutoff_time" required value="<?php echo esc_attr( $weekly['cutoff_time'] ); ?>"></label>
	<label>Late fee deadline time (site timezone) <input type="time" name="late_fee_deadline_time" value="<?php echo esc_attr( $weekly['late_fee_deadline_time'] ); ?>"></label>
	<label>Late fee type
		<select name="late_fee_type">
			<option value="flat" <?php selected( $weekly['late_fee_type'], 'flat' ); ?>>Flat</option>
			<option value="percent" <?php selected( $weekly['late_fee_type'], 'percent' ); ?>>Percent</option>
		</select>
	</label>
	<label>Late fee amount <input type="number" name="late_fee_amount" min="0" step="any" value="<?php echo esc_attr( $weekly['late_fee_amount'] ); ?>">
		<small>Leave blank to disable the late fee choice.</small>
	</label>
	<label>New product window in days <input type="number" name="new_product_days" min="0" step="1" required value="<?php echo esc_attr( $weekly['new_product_days'] ); ?>"></label>
	<label>Holiday rule <select name="holiday_rule"><option value="shift_next_open">Shift to the next open day</option></select></label>
	<button class="bo-button bo-primary" type="submit">Save Weekly Order Sheet settings</button>
</form>
