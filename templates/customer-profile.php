<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$contact_name = $profile['contact'] ?? $user->display_name;
$customer_name = bakery_ordering_customer_name( $profile['business'], $contact_name );
$status_label = $statuses[ $profile['status'] ] ?? '';
$initial = function_exists( 'mb_substr' ) ? mb_substr( $customer_name, 0, 1 ) : substr( $customer_name, 0, 1 );
$sample_order_number = sprintf( 'HB-%04d', 1040 + (int) $user_id );
?>
<div class="bo-customer-profile-header">
	<span class="bo-customer-profile-avatar"><?php echo esc_html( strtoupper( $initial ) ); ?></span>
	<div><h2><?php echo esc_html( $customer_name ); ?></h2><p><?php echo esc_html( $contact_name ); ?> <span aria-hidden="true">·</span> <?php echo esc_html( $user->user_email ); ?></p></div>
	<span class="bo-customer-status"><?php echo esc_html( $status_label ); ?></span>
</div>
<?php if ( '1' === bakery_ordering_customer_input( $_GET, 'saved' ) ) : ?><div class="notice notice-success"><p><?php esc_html_e( 'Customer saved.', 'bakery-ordering' ); ?></p></div><?php endif; ?>
<?php $added = bakery_ordering_customer_input( $_GET, 'added' ); ?>
<?php if ( '1' === $added ) : ?><div class="notice notice-success"><p><?php esc_html_e( 'Wholesale customer added and approved.', 'bakery-ordering' ); ?></p></div>
<?php elseif ( 'existing' === $added ) : ?><div class="notice notice-info"><p><?php esc_html_e( 'This account already has a wholesale profile. You can review its status below.', 'bakery-ordering' ); ?></p></div><?php endif; ?>

<form class="bo-customer-profile-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="bakery_ordering_save_customer">
	<input type="hidden" name="customer_id" value="<?php echo esc_attr( $user_id ); ?>">
	<?php if ( isset( $_GET['bakery_dashboard'] ) ) : ?><input type="hidden" name="dashboard" value="1"><?php endif; ?>
	<input type="hidden" name="revision" value="<?php echo esc_attr( count( $profile['history'] ) ); ?>">
	<?php wp_nonce_field( 'bakery_ordering_save_customer_' . $user_id ); ?>
	<section class="bo-customer-profile-section">
		<div class="bo-customer-section-heading"><h3><?php esc_html_e( 'Account details', 'bakery-ordering' ); ?></h3><p><?php esc_html_e( 'The business and primary contact for this wholesale account.', 'bakery-ordering' ); ?></p></div>
		<div class="bo-customer-account-grid">
			<label><?php esc_html_e( 'Business name (optional)', 'bakery-ordering' ); ?><input type="text" name="business" value="<?php echo esc_attr( $profile['business'] ); ?>" maxlength="150"></label>
			<label><?php esc_html_e( 'Contact name', 'bakery-ordering' ); ?><input type="text" name="contact" value="<?php echo esc_attr( $contact_name ); ?>" maxlength="150" autocomplete="name" required></label>
			<label><?php esc_html_e( 'Phone number', 'bakery-ordering' ); ?><input type="tel" name="phone" value="<?php echo esc_attr( $profile['phone'] ?? '' ); ?>" maxlength="14" autocomplete="tel" inputmode="tel" data-bo-phone></label>
			<label><?php esc_html_e( 'Email address', 'bakery-ordering' ); ?><input type="email" value="<?php echo esc_attr( $user->user_email ); ?>" readonly></label>
		</div>
	</section>
	<section class="bo-customer-profile-section">
		<div class="bo-customer-section-heading"><h3><?php esc_html_e( 'Wholesale settings', 'bakery-ordering' ); ?></h3><p><?php esc_html_e( 'Control account access, customer pricing, and tax treatment.', 'bakery-ordering' ); ?></p></div>
		<div class="bo-customer-settings-grid">
			<label><?php esc_html_e( 'Wholesale status', 'bakery-ordering' ); ?><select name="status"><?php foreach ( $statuses as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $profile['status'], $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
			<label><?php esc_html_e( 'Pricing group', 'bakery-ordering' ); ?><select name="group"><option value="0"><?php esc_html_e( 'No group', 'bakery-ordering' ); ?></option><?php foreach ( bakery_ordering_price_groups() as $group ) : ?><option value="<?php echo esc_attr( $group->ID ); ?>" <?php selected( $profile['group'], $group->ID ); ?>><?php echo esc_html( $group->post_title ); ?></option><?php endforeach; ?></select></label>
			<label><?php esc_html_e( 'Tax status', 'bakery-ordering' ); ?><select name="tax" data-bo-tax-status><option value="taxable" <?php selected( $profile['tax'], 'taxable' ); ?>><?php esc_html_e( 'Taxable', 'bakery-ordering' ); ?></option><option value="exempt" <?php selected( $profile['tax'], 'exempt' ); ?>><?php esc_html_e( 'Exempt', 'bakery-ordering' ); ?></option></select></label>
		</div>
		<div class="bo-tax-exempt-upload" data-bo-tax-exempt-upload-section<?php echo 'exempt' !== $profile['tax'] ? ' hidden' : ''; ?>>
			<div><h4><?php esc_html_e( 'Tax-exempt form', 'bakery-ordering' ); ?></h4><p><?php esc_html_e( 'Attach the customer’s completed exemption certificate. PDF, JPG, or PNG.', 'bakery-ordering' ); ?></p></div>
			<label class="bo-tax-upload-button" data-bo-tax-upload-label><span data-bo-tax-upload-text><?php echo ! empty( $profile['tax_exempt_attachment'] ) ? esc_html__( 'Replace form', 'bakery-ordering' ) : esc_html__( 'Upload form', 'bakery-ordering' ); ?></span><input type="file" name="tax_exempt_form" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" data-bo-tax-upload></label>
			<?php if ( ! empty( $profile['tax_exempt_attachment'] ) && wp_get_attachment_url( $profile['tax_exempt_attachment'] ) ) : ?>
				<div class="bo-tax-current-file-row">
					<a class="bo-tax-current-file" href="<?php echo esc_url( wp_get_attachment_url( $profile['tax_exempt_attachment'] ) ); ?>" target="_blank" rel="noopener"><?php echo bakery_ordering_icon( 'upload' ); ?><span><?php echo esc_html( get_the_title( $profile['tax_exempt_attachment'] ) ?: __( 'View current form', 'bakery-ordering' ) ); ?></span></a>
					<button type="submit" class="bo-tax-delete-file" name="remove_tax_exempt_form" value="1" data-bo-confirm-tax-delete aria-label="<?php esc_attr_e( 'Delete tax-exempt form', 'bakery-ordering' ); ?>" title="<?php esc_attr_e( 'Delete tax-exempt form', 'bakery-ordering' ); ?>"><svg aria-hidden="true" viewBox="0 0 10 10" focusable="false"><path d="M2 2l6 6M8 2L2 8" /></svg></button>
				</div>
			<?php endif; ?>
		</div>
	</section>
	<div class="bo-customer-profile-actions"><button type="submit" class="bo-button bo-primary"><?php esc_html_e( 'Save customer', 'bakery-ordering' ); ?></button></div>
</form>

<section class="bo-customer-history" id="bo-customer-history" data-bo-customer-history-tabs>
	<div class="bo-customer-history-heading">
		<div class="bo-customer-section-heading"><h3><?php esc_html_e( 'Customer history', 'bakery-ordering' ); ?></h3><p><?php esc_html_e( 'Review profile activity separately from customer orders.', 'bakery-ordering' ); ?></p></div>
		<div class="bo-customer-history-tablist" role="tablist" aria-label="<?php esc_attr_e( 'Customer history', 'bakery-ordering' ); ?>">
			<button type="button" role="tab" aria-selected="true" aria-controls="bo-order-history-<?php echo esc_attr( $user_id ); ?>" data-bo-history-tab="bo-order-history-<?php echo esc_attr( $user_id ); ?>"><?php esc_html_e( 'Order history', 'bakery-ordering' ); ?></button>
			<button type="button" role="tab" aria-selected="false" aria-controls="bo-profile-activity-<?php echo esc_attr( $user_id ); ?>" data-bo-history-tab="bo-profile-activity-<?php echo esc_attr( $user_id ); ?>"><?php esc_html_e( 'Profile activity', 'bakery-ordering' ); ?></button>
		</div>
	</div>
	<div class="bo-customer-history-panel" id="bo-profile-activity-<?php echo esc_attr( $user_id ); ?>" role="tabpanel" data-bo-history-panel hidden>
	<div class="bo-customer-history-list">
	<?php foreach ( array_reverse( $profile['history'] ) as $event ) :
		$actor = get_userdata( $event['actor'] );
		$changes = array();
		$fields = array( 'business' => __( 'Business', 'bakery-ordering' ), 'contact' => __( 'Contact', 'bakery-ordering' ), 'phone' => __( 'Phone', 'bakery-ordering' ), 'status' => __( 'Status', 'bakery-ordering' ), 'group' => __( 'Pricing group ID', 'bakery-ordering' ), 'tax' => __( 'Tax status', 'bakery-ordering' ), 'tax_exempt_attachment' => __( 'Tax-exempt form', 'bakery-ordering' ) );
		foreach ( $fields as $field => $label ) {
			$old = $event['before'][ $field ] ?? '';
			$new = $event['after'][ $field ] ?? '';
			if ( $old !== $new ) {
				if ( 'tax_exempt_attachment' === $field ) {
					$changes[] = $label . ': ' . ( ! $new ? __( 'deleted', 'bakery-ordering' ) : ( $old ? __( 'replaced', 'bakery-ordering' ) : __( 'uploaded', 'bakery-ordering' ) ) );
				} else {
					$changes[] = $label . ': ' . ( '' === $old ? $new : $old . ' → ' . $new );
				}
			}
		}
		?>
		<article class="bo-customer-history-item"><div><strong><?php echo esc_html( $actor ? $actor->display_name : '#' . $event['actor'] ); ?></strong><time><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' · ' . get_option( 'time_format' ), $event['time'] ) ); ?></time></div><p><?php echo esc_html( implode( ' · ', $changes ) ); ?></p></article>
	<?php endforeach; ?>
	</div>
	</div>
	<div class="bo-customer-history-panel" id="bo-order-history-<?php echo esc_attr( $user_id ); ?>" role="tabpanel" data-bo-history-panel>
		<div class="bo-customer-order-grid">
			<article class="bo-customer-order-card">
				<div class="bo-customer-order-card-header">
					<div><span class="bo-order-type-chip is-one-time"><?php esc_html_e( 'One-time order', 'bakery-ordering' ); ?></span><h4><?php echo esc_html( sprintf( __( 'Order #%s', 'bakery-ordering' ), $sample_order_number ) ); ?></h4><p><?php esc_html_e( 'Placed November 10, 2026', 'bakery-ordering' ); ?></p></div>
					<span class="bo-customer-order-status"><?php esc_html_e( 'Delivered', 'bakery-ordering' ); ?></span>
				</div>
				<div class="bo-customer-order-facts">
					<div><span><?php esc_html_e( 'Delivery date', 'bakery-ordering' ); ?></span><strong><?php esc_html_e( 'Nov 17, 2026', 'bakery-ordering' ); ?></strong></div>
					<div><span><?php esc_html_e( 'Quantity', 'bakery-ordering' ); ?></span><strong class="bo-customer-order-quantity"><span><?php esc_html_e( '3 products', 'bakery-ordering' ); ?></span><span><?php esc_html_e( '24 total items', 'bakery-ordering' ); ?></span></strong></div>
					<div><span><?php esc_html_e( 'Total', 'bakery-ordering' ); ?></span><strong><?php esc_html_e( '$128.50', 'bakery-ordering' ); ?></strong></div>
					<p class="bo-customer-order-products"><?php esc_html_e( 'Croissants, Blueberry Muffins, Sourdough Loaves', 'bakery-ordering' ); ?></p>
				</div>
				<div class="bo-customer-order-card-footer">
					<div class="bo-customer-order-tools" aria-label="<?php esc_attr_e( 'Order actions', 'bakery-ordering' ); ?>">
						<button type="button" class="bo-card-tool bo-order-flag" disabled aria-label="<?php esc_attr_e( 'Flag order', 'bakery-ordering' ); ?>" title="<?php esc_attr_e( 'Flag order — coming later', 'bakery-ordering' ); ?>"><span class="dashicons dashicons-flag" aria-hidden="true"></span></button>
						<button type="button" class="bo-card-tool bo-order-refund" disabled aria-label="<?php esc_attr_e( 'Refund order', 'bakery-ordering' ); ?>" title="<?php esc_attr_e( 'Full or partial refund — coming later', 'bakery-ordering' ); ?>"><span class="bo-wc-refund-icon" aria-hidden="true"></span></button>
					</div>
					<button type="button" disabled><?php esc_html_e( 'View order', 'bakery-ordering' ); ?></button>
				</div>
			</article>
		</div>
	</div>
</section>
