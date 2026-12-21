<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<form id="bo-packing-pdf-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php wp_nonce_field( 'bakery_ordering_packing_pdf_' . $date ); ?>
	<input type="hidden" name="action" value="bakery_ordering_packing_pdf">
	<input type="hidden" name="delivery_date" value="<?php echo esc_attr( $date ); ?>">
<?php if ( ! $groups ) : ?>
	<h1>Packing lists</h1>
	<h2><?php echo esc_html( $heading ); ?></h2>
	<p>No deliveries scheduled for packing.</p>
<?php endif; ?>
<?php foreach ( $groups as $group ) : ?>
	<section class="bo-plan-delivery-sheet bo-packing-sheet">
		<header class="bo-packing-heading">
			<div><p class="bo-packing-kicker">Hos Bakery · Packing list</p><h1><?php echo esc_html( $group['name'] ); ?></h1></div>
			<p><?php echo esc_html( $heading ); ?></p>
		</header>
		<p>Check off each product as you pack it. If the quantity differs from the order, enter the actual quantity and a shortage note on that product’s row. Return the list to the bakery manager.</p>
		<p class="bo-plan-tools">Download the PDF to include any boxes you checked or fields you filled in.</p>
		<?php foreach ( $group['rows'] as $delivery ) : ?>
			<div class="bo-plan-delivery-row">
				<header><strong><?php echo esc_html( $delivery['label'] ); ?></strong></header>
				<?php if ( ! $delivery['items'] ) : ?><p>No item quantities available.</p></div><?php continue; endif; ?>
					<?php
					$packing_groups = bakery_ordering_packing_categories( $delivery['items'] );
					foreach ( $packing_groups as $category => $packing_items ) :
						?>
						<table class="bo-packing-table" aria-label="<?php echo esc_attr( $delivery['label'] . ' · ' . $category ); ?>">
							<thead>
								<tr class="bo-packing-category"><th scope="colgroup" colspan="5"><?php echo esc_html( $category ); ?></th></tr>
								<tr><th scope="col" aria-label="Packed"></th><th scope="col">Product</th><th scope="col">Ordered</th><th scope="col" class="bo-packing-actual-column">Actual packed</th><th scope="col" class="bo-packing-note-column">Shortage note</th></tr>
							</thead>
							<tbody>
							<?php foreach ( $packing_items as $index => $item ) :
									$field = 'packing[' . bakery_ordering_packing_pdf_row_key( $delivery, $category, $index, $item ) . ']';
									?>
								<tr>
									<td><input type="checkbox" name="<?php echo esc_attr( $field . '[checked]' ); ?>" value="1" aria-label="<?php echo esc_attr( 'Packed ' . $item['name'] ); ?>"></td>
									<th scope="row"><?php echo esc_html( $item['name'] ); ?></th>
									<td><?php echo esc_html( $item['ordered'] ); ?></td>
									<td><input class="bo-packing-actual" name="<?php echo esc_attr( $field . '[actual]' ); ?>" maxlength="12" type="text" inputmode="decimal" aria-label="<?php echo esc_attr( 'Actual quantity packed for ' . $item['name'] ); ?>"></td>
									<td><input class="bo-packing-note" name="<?php echo esc_attr( $field . '[note]' ); ?>" maxlength="160" type="text" aria-label="<?php echo esc_attr( 'Shortage note for ' . $item['name'] ); ?>"></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php endforeach; ?>

			</div>
		<?php endforeach; ?>
	</section>
<?php endforeach; ?>
</form>
