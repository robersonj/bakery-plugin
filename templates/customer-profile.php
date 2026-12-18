<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$contact_name = $profile['contact'] ?? $user->display_name;
$display_name_source = $profile['display_name_source'] ?? ( $profile['business'] === $user->display_name ? 'business' : 'contact' );
$customer_name = bakery_ordering_customer_name( $profile['business'], $contact_name );
$status_label = $statuses[ $profile['status'] ] ?? '';
$login_status = bakery_ordering_customer_login_status( $user_id );
$login_status_labels = array( 'ready' => __( 'Login ready', 'bakery-ordering' ), 'pending' => __( 'Setup pending', 'bakery-ordering' ), 'missing' => __( 'No login', 'bakery-ordering' ) );
$login_status_tooltips = array( 'ready' => __( 'This customer has set their password from the setup email.', 'bakery-ordering' ), 'pending' => __( 'This customer has not set their password from the setup email yet.', 'bakery-ordering' ), 'missing' => __( 'The WordPress account linked to this profile could not be found.', 'bakery-ordering' ) );
$initial = function_exists( 'mb_substr' ) ? mb_substr( $customer_name, 0, 1 ) : substr( $customer_name, 0, 1 );
$customer_profile_url = add_query_arg( 'customer', $user_id, $base_url );
$confirm_customer_delete = 'delete' === bakery_ordering_customer_input( $_GET, 'customer_action' );
$can_delete_customer = current_user_can( 'delete_user', $user_id );
?>
<div class="bo-customer-profile-header">
	<span class="bo-customer-profile-avatar"><?php echo esc_html( strtoupper( $initial ) ); ?></span>
	<div class="bo-customer-profile-identity"><div class="bo-customer-profile-title"><h2><?php echo esc_html( $customer_name ); ?></h2><span class="bo-customer-status"><?php echo esc_html( $status_label ); ?></span><span class="bo-customer-status bo-chip-login-<?php echo esc_attr( $login_status ); ?>" title="<?php echo esc_attr( $login_status_tooltips[ $login_status ] ); ?>"><?php echo esc_html( $login_status_labels[ $login_status ] ); ?></span></div><p><?php echo esc_html( $contact_name ); ?> <span aria-hidden="true">·</span> <?php echo esc_html( $user->user_email ); ?></p></div>
	<div class="bo-customer-profile-header-actions">
		<?php if ( bakery_ordering_can_use_customer_view( $user_id ) ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bakery_ordering_customer_view_start">
				<input type="hidden" name="customer_id" value="<?php echo esc_attr( $user_id ); ?>">
				<?php wp_nonce_field( 'bakery_ordering_customer_view_start_' . $user_id, '_wpnonce', false ); ?>
				<button type="submit" class="bo-button"><?php esc_html_e( 'Use as customer', 'bakery-ordering' ); ?></button>
			</form>
		<?php endif; ?>
		<button type="submit" form="bo-customer-profile-form" class="bo-button bo-primary" aria-label="<?php esc_attr_e( 'Save', 'bakery-ordering' ); ?>"><?php echo bakery_ordering_icon( 'save' ); ?> <span><?php esc_html_e( 'Save', 'bakery-ordering' ); ?></span></button>
		<?php if ( $can_delete_customer ) : ?>
			<a href="<?php echo esc_url( add_query_arg( 'customer_action', 'delete', $customer_profile_url ) . '#bo-customer-delete-confirmation' ); ?>" class="bo-button bo-button-danger" data-bo-open-customer-delete aria-haspopup="dialog"><?php echo bakery_ordering_icon( 'delete' ); ?> <span><?php esc_html_e( 'Delete', 'bakery-ordering' ); ?></span></a>
		<?php endif; ?>
	</div>
</div>
<?php if ( '1' === bakery_ordering_customer_input( $_GET, 'saved' ) ) : ?><div class="notice notice-success"><p><?php esc_html_e( 'Customer saved.', 'bakery-ordering' ); ?></p></div><?php endif; ?>
<?php $delete_notice = bakery_ordering_customer_input( $_GET, 'customer_deleted' ); ?>
<?php if ( 'deleted' === $delete_notice ) : ?><div class="notice notice-success"><p><?php esc_html_e( 'Customer and login deleted.', 'bakery-ordering' ); ?></p></div><?php elseif ( 'kept' === $delete_notice ) : ?><div class="notice notice-info"><p><?php esc_html_e( 'Customer removed. WordPress account kept because it has orders or other roles.', 'bakery-ordering' ); ?></p></div><?php endif; ?>
<?php $added = bakery_ordering_customer_input( $_GET, 'added' ); ?>
<?php if ( '1' === $added ) : ?><div class="notice notice-success"><p><?php esc_html_e( 'Wholesale customer added and approved.', 'bakery-ordering' ); ?></p></div>
<?php elseif ( 'existing' === $added ) : ?><div class="notice notice-info"><p><?php esc_html_e( 'This account already has a wholesale profile. You can review its status below.', 'bakery-ordering' ); ?></p></div><?php endif; ?>

<form id="bo-customer-profile-form" class="bo-customer-profile-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="bakery_ordering_save_customer">
	<input type="hidden" name="customer_id" value="<?php echo esc_attr( $user_id ); ?>">
	<?php if ( isset( $_GET['bakery_dashboard'] ) ) : ?><input type="hidden" name="dashboard" value="1"><?php endif; ?>
	<input type="hidden" name="revision" value="<?php echo esc_attr( count( $profile['history'] ) ); ?>">
	<?php wp_nonce_field( 'bakery_ordering_save_customer_' . $user_id ); ?>
	<section class="bo-customer-profile-section">
		<div class="bo-customer-section-heading"><h3><?php esc_html_e( 'Account details', 'bakery-ordering' ); ?></h3><p><?php esc_html_e( 'Choose a Display Name and click Save to update the name shown in WordPress Users.', 'bakery-ordering' ); ?></p></div>
		<div class="bo-customer-account-grid">
			<div class="bo-customer-account-name-field">
				<div class="bo-customer-account-field-heading">
					<label for="bo-customer-business"><?php esc_html_e( 'Business name (optional)', 'bakery-ordering' ); ?></label>
					<label class="bo-display-name-option">
						<input type="radio" name="display_name_source" value="business" aria-label="<?php esc_attr_e( 'Use business name as display name', 'bakery-ordering' ); ?>" <?php checked( $display_name_source, 'business' ); ?>>
						<?php esc_html_e( 'Display Name', 'bakery-ordering' ); ?>
					</label>
				</div>
				<input id="bo-customer-business" type="text" name="business" value="<?php echo esc_attr( $profile['business'] ); ?>" maxlength="150">
			</div>
			<div class="bo-customer-account-name-field">
				<div class="bo-customer-account-field-heading">
					<label for="bo-customer-contact"><?php esc_html_e( 'Contact name', 'bakery-ordering' ); ?></label>
					<label class="bo-display-name-option">
						<input type="radio" name="display_name_source" value="contact" aria-label="<?php esc_attr_e( 'Use contact name as display name', 'bakery-ordering' ); ?>" <?php checked( $display_name_source, 'contact' ); ?>>
						<?php esc_html_e( 'Display Name', 'bakery-ordering' ); ?>
					</label>
				</div>
				<input id="bo-customer-contact" type="text" name="contact" value="<?php echo esc_attr( $contact_name ); ?>" maxlength="150" autocomplete="name" required>
			</div>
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
		<?php
		$tax_exempt_form_info = bakery_ordering_customer_tax_exempt_form_info( $profile, $user_id );
		$has_tax_exempt_form = ! empty( $profile['tax_exempt_form']['stored'] ) || ! empty( $profile['tax_exempt_attachment'] );
		?>
		<div class="bo-tax-exempt-upload" data-bo-tax-exempt-upload-section<?php echo 'exempt' !== $profile['tax'] ? ' hidden' : ''; ?>>
			<div><h4><?php esc_html_e( 'Tax-exempt form', 'bakery-ordering' ); ?></h4><p><?php esc_html_e( 'Attach the customer’s completed exemption certificate. PDF, JPG, or PNG.', 'bakery-ordering' ); ?></p></div>
			<label class="bo-tax-upload-button" data-bo-tax-upload-label><span data-bo-tax-upload-text><?php echo $has_tax_exempt_form ? esc_html__( 'Replace form', 'bakery-ordering' ) : esc_html__( 'Upload form', 'bakery-ordering' ); ?></span><input type="file" name="tax_exempt_form" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" data-bo-tax-upload></label>
			<?php if ( ! empty( $tax_exempt_form_info['url'] ) ) : ?>
				<div class="bo-tax-current-file-row">
					<a class="bo-tax-current-file" href="<?php echo esc_url( $tax_exempt_form_info['url'] ); ?>" rel="noopener"><?php echo bakery_ordering_icon( 'upload' ); ?><span><?php echo esc_html( $tax_exempt_form_info['label'] ); ?></span></a>
					<button type="submit" class="bo-tax-delete-file" name="remove_tax_exempt_form" value="1" data-bo-confirm-tax-delete aria-label="<?php esc_attr_e( 'Delete tax-exempt form', 'bakery-ordering' ); ?>" title="<?php esc_attr_e( 'Delete tax-exempt form', 'bakery-ordering' ); ?>"><svg aria-hidden="true" viewBox="0 0 10 10" focusable="false"><path d="M2 2l6 6M8 2L2 8" /></svg></button>
				</div>
			<?php endif; ?>
		</div>
	</section>
</form>
<?php if ( $can_delete_customer ) : ?>
	<dialog id="bo-customer-delete-confirmation" class="bo-customer-delete-dialog" aria-labelledby="bo-customer-delete-title" aria-describedby="bo-customer-delete-description"<?php echo $confirm_customer_delete ? ' open' : ''; ?>>
		<h2 id="bo-customer-delete-title"><?php echo esc_html( sprintf( __( 'Delete %s?', 'bakery-ordering' ), $customer_name ) ); ?></h2>
		<p id="bo-customer-delete-description"><?php esc_html_e( 'This permanently removes the wholesale profile and revokes wholesale access. It may also delete the WordPress login.', 'bakery-ordering' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bakery_ordering_delete_customer">
			<input type="hidden" name="customer_id" value="<?php echo esc_attr( $user_id ); ?>">
			<?php if ( isset( $_GET['bakery_dashboard'] ) ) : ?><input type="hidden" name="dashboard" value="1"><?php endif; ?>
			<?php wp_nonce_field( 'bakery_ordering_confirm_delete_customer_' . $user_id ); ?>
			<div class="bo-qbo-dialog-actions">
				<a href="<?php echo esc_url( $customer_profile_url ); ?>" class="bo-button" data-bo-cancel-customer-delete autofocus><?php esc_html_e( 'Cancel', 'bakery-ordering' ); ?></a>
				<button type="submit" class="bo-button bo-button-danger"><?php esc_html_e( 'Delete customer', 'bakery-ordering' ); ?></button>
			</div>
		</form>
	</dialog>
<?php endif; ?>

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
		$fields = array( 'business' => __( 'Business', 'bakery-ordering' ), 'contact' => __( 'Contact', 'bakery-ordering' ), 'phone' => __( 'Phone', 'bakery-ordering' ), 'status' => __( 'Status', 'bakery-ordering' ), 'group' => __( 'Pricing group ID', 'bakery-ordering' ), 'tax' => __( 'Tax status', 'bakery-ordering' ) );
		foreach ( $fields as $field => $label ) {
			$old = $event['before'][ $field ] ?? '';
			$new = $event['after'][ $field ] ?? '';
			if ( $old !== $new ) {
				$changes[] = $label . ': ' . ( '' === $old ? $new : $old . ' → ' . $new );
			}
		}
		$old_form = bakery_ordering_customer_tax_exempt_history_value( $event['before'] ?? array() );
		$new_form = bakery_ordering_customer_tax_exempt_history_value( $event['after'] ?? array() );
		if ( $old_form !== $new_form ) {
			$changes[] = __( 'Tax-exempt form', 'bakery-ordering' ) . ': ' . ( '' === $new_form ? __( 'deleted', 'bakery-ordering' ) : ( '' !== $old_form ? __( 'replaced', 'bakery-ordering' ) : __( 'uploaded', 'bakery-ordering' ) ) );
		}
		?>
		<article class="bo-customer-history-item"><div><strong><?php echo esc_html( $actor ? $actor->display_name : '#' . $event['actor'] ); ?></strong><time><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' · ' . get_option( 'time_format' ), $event['time'] ) ); ?></time></div><p><?php echo esc_html( implode( ' · ', $changes ) ); ?></p></article>
	<?php endforeach; ?>
	</div>
	</div>
	<div class="bo-customer-history-panel" id="bo-order-history-<?php echo esc_attr( $user_id ); ?>" role="tabpanel" data-bo-history-panel>
		<?php
		$history_owner = (int) $user_id;
		$report_manager = true;
		require __DIR__ . '/problem-history.php';
		?>
	</div>
</section>
