<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bo_view = $view;
$bo_admin = $admin;
$bo_customer_mode = true;
$customer = get_current_user_id();
$settings = bakery_ordering_weekly_settings();
$allowed = bakery_ordering_can_access_wholesale( $customer );
$now = bakery_ordering_now()->setTimezone( wp_timezone() );
$cycle = bakery_ordering_weekly_cycles( $now, $settings );
$late = $now >= $cycle['cutoff'];
$next_week = $cycle['d2']->modify( 'monday this week' )->format( 'Y-m-d' );
$current_id = $allowed ? bakery_ordering_weekly_for_cycle( $customer, $cycle['week_key'] ) : 0;
$next_id = $allowed ? bakery_ordering_weekly_for_cycle( $customer, $next_week ) : 0;
$view_next = $next_id && ( 'next' === bakery_ordering_customer_input( $_GET, 'cycle' ) || ( $late && ! $current_id && ! $cycle['late_fee_available'] ) );
$id = $view_next ? $next_id : $current_id;
$status = $id ? get_post_meta( $id, '_bo_status', true ) : '';
$target = $view_next ? $cycle['d2'] : $cycle['d1'];
$target_date = $target->format( 'Y-m-d' );
$editable_order = $settings['enabled'] && bakery_ordering_weekly_customer_can_edit( $id, $customer, $now );
$editing = $editable_order && $id === absint( bakery_ordering_customer_input( $_GET, 'edit_order' ) );
$readonly = $id && ! $editing;
$order_url = bakery_ordering_standing_url( 'weekly-order', $view_next ? array( 'cycle' => 'next' ) : array() );
$date = $id ? get_post_meta( $id, '_bo_delivery_date', true ) : bakery_ordering_weekly_open_date( $target );
$current_date = $view_next ? '' : $date;
$next_date = $late && ! $next_id ? bakery_ordering_weekly_open_date( $cycle['d2'] ) : '';
$can_edit = $allowed && $settings['enabled'] && ! $readonly;
$fee_choice = $late && ! $id && $current_date && $cycle['late_fee_available'];
$free_choice = $late && ! $id && $next_date;
$preselect_late = $fee_choice && 'late' === bakery_ordering_customer_input( $_GET, 'choice' );
$selected = $late ? ( $preselect_late ? 'late_fee' : ( $free_choice ? 'next_monday' : '' ) ) : 'on_time';
$panels = array();
if ( $editing ) {
	$selected = 'edit';
	$panels['edit'] = array( $date, get_post_meta( $id, '_bo_week_key', true ) );
} elseif ( $can_edit && $late ) {
	if ( $free_choice ) {
		$panels['next_monday'] = array( $next_date, $next_week );
	}
	if ( $fee_choice ) {
		$panels['late_fee'] = array( $current_date, $cycle['week_key'] );
	}
} elseif ( $can_edit && $current_date ) {
	$panels['on_time'] = array( $current_date, $cycle['week_key'] );
}
$statuses = array( 'submitted' => 'Submitted', 'pending_late_approval' => 'Pending approval', 'confirmed' => 'Confirmed', 'declined' => 'Declined', 'cancelled' => 'Cancelled', 'missed' => 'Missed' );
$notice = bakery_ordering_customer_input( $_GET, 'bo_weekly_notice' );
$messages = array(
	'saved' => 'Weekly order submitted.',
	'edited' => 'Weekly order changes saved.',
	'edit_closed' => 'This order can no longer be edited.',
	'edit_stale' => 'This order changed while you were editing. Open it again to review the current quantities.',
	'saved_next' => 'Weekly order submitted for the next delivery cycle with no late fee.',
	'empty' => 'Add at least 1 item to submit.',
	'stale' => 'The delivery cycle or terms changed. Review the dates and try again.',
	'invalid_items' => 'Review your quantities and order increments. Some products may no longer be available for this date.',
	'cycle_exists' => 'You already have an order for that delivery cycle.',
	'late_choice_required' => 'The cutoff or late fee deadline has passed. Review the available delivery choices.',
	'busy' => 'Another change is being saved. Try again.',
	'invalid' => 'The selected delivery is unavailable.',
	'unavailable' => 'Weekly ordering is unavailable.',
	'save_failed' => 'Your order could not be saved. Try again.',
);
$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD';
$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
$money = static function ( $amount ) use ( $decimals ) {
	return function_exists( 'wc_price' ) ? wc_price( $amount ) : '$' . number_format_i18n( $amount, $decimals );
};
$date_label = static function ( $value ) {
	return bakery_ordering_standing_date_label( $value, 'l, F j' );
};
$fee_label = 'percent' === $settings['late_fee_type']
	? number_format_i18n( (float) $settings['late_fee_amount'], $decimals ) . '%'
	: html_entity_decode( wp_strip_all_tags( $money( (float) $settings['late_fee_amount'] ) ), ENT_QUOTES, 'UTF-8' );
$cutoff_label = wp_date( 'l', $cycle['cutoff']->getTimestamp(), wp_timezone() ) . ' at ' . wp_date( 'g:i A', $cycle['cutoff']->getTimestamp(), wp_timezone() );
$next_label = $next_date ? $date_label( $next_date ) : '';
$availability_chip = static function ( $product ) {
	$end = bakery_ordering_clean_product_date( get_post_meta( $product, '_bo_product_end_date', true ) );
	if ( ! $end ) {
		return;
	}
	?>
	<time class="bo-weekly-availability-chip" datetime="<?php echo esc_attr( $end ); ?>"><?php echo esc_html( sprintf( 'Availability Ends %s', bakery_ordering_standing_date_label( $end, 'n/j/y' ) ) ); ?></time>
	<?php
};
$product_names = static function ( $ids ) {
	$names = array();
	foreach ( $ids as $product ) {
		$names[ $product ] = get_the_title( $product ) ?: 'Product #' . $product;
	}
	natcasesort( $names );
	return $names;
};
$submit_labels = array(
	'edit' => 'Save changes',
	'on_time' => $id ? 'Save weekly order' : 'Submit weekly order',
	'next_monday' => 'Submit for ' . $next_label,
	'late_fee' => 'Request Late Order (+' . $fee_label . ')',
);
$product_categories = static function ( $ids ) use ( $product_names ) {
	$groups = array();
	foreach ( $product_names( $ids ) as $product => $name ) {
		$terms = get_the_terms( $product, 'bo_product_category' );
		if ( ! is_array( $terms ) ) {
			$groups[0]['label'] = 'Other products';
			$groups[0]['products'][ $product ] = $name;
			continue;
		}
		usort( $terms, static function ( $a, $b ) {
			return strnatcasecmp( $a->name, $b->name ) ?: $a->term_id <=> $b->term_id;
		} );
		$term = $terms[0];
		$groups[ $term->term_id ]['label'] = $term->name;
		$groups[ $term->term_id ]['products'][ $product ] = $name;
	}
	$other = $groups[0] ?? null;
	unset( $groups[0] );
	uasort( $groups, static function ( $a, $b ) {
		return strnatcasecmp( $a['label'], $b['label'] );
	} );
	if ( $other ) {
		$groups[0] = $other;
	}
	foreach ( $groups as &$group ) {
		$group['seasonal'] = array_filter( $group['products'], 'bakery_ordering_is_seasonal_product', ARRAY_FILTER_USE_KEY );
		$group['products'] = array_diff_key( $group['products'], $group['seasonal'] ) + $group['seasonal'];
	}
	unset( $group );
	return $groups;
};
?>
<div class="bo-dashboard bo-customer-view bo-weekly-app">
	<?php require __DIR__ . '/sidebar.php'; ?>
	<main class="bo-main bo-weekly-main">
		<header class="bo-weekly-heading">
			<h1><?php echo esc_html( $allowed && $date ? 'Weekly Order — ' . $date_label( $date ) : 'Weekly Order' ); ?></h1>
			<?php if ( $allowed && ( $id || $panels ) ) : ?>
				<span class="bo-weekly-status<?php echo 'pending_late_approval' === $status ? ' is-amber' : ''; ?>"><?php echo esc_html( $statuses[ $status ] ?? 'Not submitted yet' ); ?></span>
			<?php endif; ?>
		</header>
		<?php if ( ! $allowed ) : ?>
			<p class="bo-weekly-info">An approved wholesale account is required to use the Weekly Order Sheet.</p>
		<?php else : ?>
			<?php if ( $date && $date !== $target_date ) : ?>
				<p class="bo-weekly-info"><?php echo esc_html( sprintf( 'The bakery is closed %1$s. Delivery has shifted to %2$s.', $date_label( $target_date ), $date_label( $date ) ) ); ?></p>
			<?php endif; ?>
			<?php if ( 'pending_late_approval' === $status ) : ?>
				<p class="bo-weekly-info is-amber" role="status">Late order request sent — waiting on bakery confirmation. Nothing is final until a manager approves it.</p>
			<?php endif; ?>
			<?php if ( isset( $messages[ $notice ] ) ) : ?>
				<p class="bo-weekly-info" role="status"><?php echo esc_html( $messages[ $notice ] ); ?></p>
			<?php endif; ?>
			<?php if ( ! $settings['enabled'] ) : ?>
				<p class="bo-weekly-info">Weekly Order Sheet submissions are currently paused.</p>
			<?php elseif ( $editable_order ) : ?>
				<p class="bo-weekly-info"><?php echo $editing ? 'Review your quantities and save any changes.' : 'You can edit this order until the bakery confirms it or the delivery day begins.'; ?></p>
			<?php elseif ( $late && ! $view_next && 'pending_late_approval' !== $status ) : ?>
				<p class="bo-weekly-info is-amber"><?php echo esc_html( sprintf( 'The %s cutoff has passed.', $cutoff_label ) ); ?> <?php echo $panels ? 'Choose an available delivery below.' : ( $id ? 'This sheet is closed for edits.' : 'There are no delivery choices available for this sheet.' ); ?></p>
			<?php elseif ( $panels && $date ) : ?>
				<p class="bo-weekly-info"><?php echo esc_html( sprintf( "Submit by %1\$s for %2\$s delivery. Your order won't be placed until you submit.", $cutoff_label, $date_label( $date ) ) ); ?></p>
			<?php elseif ( ! $date && ! $id ) : ?>
				<p class="bo-weekly-info">No open delivery date is available for this cycle.</p>
			<?php endif; ?>

			<?php if ( $readonly ) :
				$saved_icing = bakery_ordering_weekly_icing_quantities( $id );
				$saved_items = array_filter( (array) get_post_meta( $id, '_bo_items', true ) );
				?>
				<section class="bo-card bo-weekly-sheet">
					<header class="bo-weekly-sheet-header">
						<h2>Your Order Sheet</h2>
						<?php if ( $editable_order ) : ?>
							<a class="bo-button bo-primary" href="<?php echo esc_url( add_query_arg( 'edit_order', $id, $order_url ) ); ?>">Edit order</a>
						<?php endif; ?>
					</header>
					<?php foreach ( $product_categories( array_keys( $saved_items ) ) as $group ) : ?>
						<h3 class="bo-weekly-category-title"><?php echo esc_html( $group['label'] ); ?></h3>
						<ul class="bo-weekly-saved">
							<?php foreach ( $group['products'] as $product => $name ) : ?>
								<?php if ( $product === array_key_first( $group['seasonal'] ) ) : ?>
									<li class="bo-weekly-seasonal-divider">Seasonal options</li>
								<?php endif; ?>
								<li><div class="bo-weekly-product-name"><strong><?php echo esc_html( $name ); ?></strong><?php $availability_chip( $product ); ?><?php if ( isset( $saved_icing[ $product ] ) ) : ?><small><?php echo esc_html( bakery_ordering_weekly_icing_quantity_label( $saved_icing[ $product ] ) . ' · No charge' ); ?></small><?php endif; ?></div><span><?php echo esc_html( number_format_i18n( $saved_items[ $product ] ) . ' · ' . ( bakery_ordering_issue_catalog_unit( $product ) ?: 'Each' ) ); ?></span></li>
							<?php endforeach; ?>
						</ul>
					<?php endforeach; ?>
					<?php if ( 'declined' === $status && get_post_meta( $id, '_bo_manager_note', true ) ) : ?>
						<p><?php echo esc_html( get_post_meta( $id, '_bo_manager_note', true ) ); ?></p>
					<?php endif; ?>
				</section>
			<?php elseif ( $panels ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-weekly-form data-default-panel="<?php echo esc_attr( $selected ); ?>" data-currency="<?php echo esc_attr( $currency ); ?>" data-decimals="<?php echo esc_attr( $decimals ); ?>">
					<?php wp_nonce_field( 'bakery_ordering_weekly_submit' ); ?>
					<input type="hidden" name="action" value="bakery_ordering_weekly_submit">
					<input type="hidden" name="week_key" value="<?php echo esc_attr( $cycle['week_key'] ); ?>">
					<?php if ( $editing ) : ?>
						<input type="hidden" name="edit_order" value="<?php echo esc_attr( $id ); ?>">
						<input type="hidden" name="edit_revision" value="<?php echo esc_attr( bakery_ordering_weekly_revision( $id ) ); ?>">
						<input type="hidden" name="return_cycle" value="<?php echo $view_next ? 'next' : 'current'; ?>">
					<?php endif; ?>
					<?php foreach ( $panels as $choice => list( $panel_date, $week ) ) :
						require __DIR__ . '/weekly-order-sheet.php';
					endforeach; ?>
					<?php if ( $late && ! $editing ) : ?>
						<fieldset class="bo-weekly-choices" data-weekly-enhanced hidden>
							<legend>Choose a delivery</legend>
							<?php if ( $free_choice ) : ?>
								<label><input type="radio" name="late_choice" value="next_monday" required disabled <?php checked( 'next_monday', $selected ); ?>><span><?php echo esc_html( 'Deliver ' . $next_label . ' — No fee' ); ?><?php if ( $next_date !== $cycle['d2']->format( 'Y-m-d' ) ) : ?><small>The bakery is closed on the regular delivery day.</small><?php endif; ?></span></label>
							<?php endif; ?>
							<?php if ( $fee_choice ) : ?>
								<label class="is-amber"><input type="radio" name="late_choice" value="late_fee" required disabled <?php checked( 'late_fee', $selected ); ?>><span><?php echo esc_html( 'Request delivery this ' . $date_label( $current_date ) . ' — +' . $fee_label . ' late fee' ); ?><small>Not confirmed until a bakery manager approves it.</small></span></label>
							<?php endif; ?>
						</fieldset>
						<noscript>
							<?php if ( $free_choice ) : ?><p><a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_url( 'weekly-order' ) ); ?>">Open the no-fee sheet</a></p><?php endif; ?>
							<?php if ( $fee_choice ) : ?><p><a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_url( 'weekly-order', array( 'choice' => 'late' ) ) ); ?>">Open the late request sheet</a></p><?php endif; ?>
						</noscript>
					<?php endif; ?>
					<div class="bo-weekly-summary">
						<div>
							<strong data-weekly-total aria-live="polite"><?php echo esc_html( sprintf( _n( '%d item', '%d items', $initial_count ?? 0, 'bakery-ordering' ), $initial_count ?? 0 ) ); ?> · <?php echo wp_kses_post( $money( $initial_total ?? 0 ) ); ?></strong>
							<p data-weekly-empty<?php echo ! empty( $initial_count ) ? ' hidden' : ''; ?>>Add at least 1 item to submit</p>
						</div>
						<?php if ( $editing ) : ?><a class="bo-button" href="<?php echo esc_url( $order_url ); ?>">Cancel edits</a><?php endif; ?>
						<button type="submit" class="bo-button bo-primary" data-weekly-submit data-weekly-enhanced hidden <?php disabled( empty( $initial_count ) ); ?>><?php echo esc_html( $submit_labels[ $selected ] ?? 'Choose a delivery' ); ?></button>
						<?php if ( $selected ) : ?>
							<noscript><button type="submit" class="bo-button bo-primary"><?php echo esc_html( $submit_labels[ $selected ] ); ?></button></noscript>
						<?php endif; ?>
					</div>
				</form>
			<?php endif; ?>
			<?php if ( $next_id && ! $view_next ) : ?>
				<p class="bo-weekly-other"><a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_url( 'weekly-order', array( 'cycle' => 'next' ) ) ); ?>">View next week’s order</a></p>
			<?php elseif ( $view_next && ( $current_id || ! $late || $cycle['late_fee_available'] ) ) : ?>
				<p class="bo-weekly-other"><a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_url( 'weekly-order' ) ); ?>">View this week’s order</a></p>
			<?php endif; ?>
		<?php endif; ?>
	</main>
</div>
