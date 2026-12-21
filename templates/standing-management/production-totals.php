<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$sections = array();
$breakdown = array();
if ( ! $sheet ) {
	foreach ( $rows as $row ) {
		if ( $row['included'] ) {
			foreach ( bakery_ordering_plan_production_items( $row['items'] ) as $item ) {
				$key = $item['key'];
				$customer = $row['customer'];
				$breakdown[ $key ][ $customer ] = ( $breakdown[ $key ][ $customer ] ?? 0 ) + $item['qty'];
			}
		}
	}
}
foreach ( $totals as $key => $item ) {
	$terms = ! $sheet && $item['catalog_id'] ? get_the_terms( $item['catalog_id'], 'bo_product_category' ) : false;
	$category = is_array( $terms ) && $terms ? $terms[0]->name : '';
	$sections[ $category ][ $key ] = $item;
}
ksort( $sections, SORT_NATURAL | SORT_FLAG_CASE );
?>
<?php if ( ! $totals ) : ?><p>No quantities scheduled for production.</p><?php else : ?>
	<table class="bo-management-table bo-plan-table">
		<thead><tr><th scope="col">Product</th><th scope="col">Total quantity</th></tr></thead>
		<?php foreach ( $sections as $category => $items ) : ?>
			<tbody>
				<?php if ( $category ) : ?><tr class="bo-plan-category"><th scope="rowgroup" colspan="2"><?php echo esc_html( $category ); ?></th></tr><?php endif; ?>
				<?php foreach ( $items as $key => $item ) :
					$entries = array();
					foreach ( $breakdown[ $key ] ?? array() as $customer => $qty ) {
						$entries[] = $customer . ' ' . bakery_ordering_plan_quantity( array( 'qty' => $qty, 'unit' => '' ) );
					}
					?>
					<tr><th scope="row"><?php echo esc_html( $item['name'] ); ?><?php if ( $entries ) : ?><small><?php echo esc_html( implode( ' · ', $entries ) ); ?></small><?php endif; ?></th>
						<td><strong><?php echo esc_html( bakery_ordering_plan_quantity( $item ) ); ?></strong></td></tr>
				<?php endforeach; ?>
			</tbody>
		<?php endforeach; ?>
	</table>
<?php endif; ?>
