<?php
/**
 * Template for displaying vehicle offer card.
 *
 * @param array $args Array of arguments containing post ID and other data.
 *
 * @package Shopperexpress
 */

$post_id    = ! empty( $args['post_id'] ) ? $args['post_id'] : get_the_id();
$make       = get_field( 'make', $post_id );
$year       = get_field( 'year', $post_id );
$model      = get_field( 'model', $post_id );
$aria_label = array( esc_html__( 'Go to', 'shopperexpress' ), esc_html( $year ), esc_html( $make ), esc_html( $model ), 'page' );

?>
<div class="col-sm-6 col-lg-4 col-xxl-3">
	<div class="card">
		<div class="card-body">
			<a class="ghost-link" href="<?php echo esc_url( get_the_permalink( $post_id ) ); ?>" aria-label="<?php echo esc_attr( implode( ' ', $aria_label ) ); ?>"></a>
			<div class="card-head">
				<span class="card-brand"><?php echo $year; ?> <?php echo $make; ?></span>
				<strong class="card-model"><?php echo $model; ?></strong>
			</div>
			<?php
			get_template_part(
				'template-parts/gallery',
				null,
				array(
					'post_type' => get_post_type( $post_id ),
					'post_id'   => $post_id,
				)
			);
			?>
			<a href="<?php echo esc_url( get_the_permalink( $post_id ) ); ?>" class="btn btn-primary btn-custom d-block w-100"><?php esc_html_e( 'Explore', 'shopperexpress' ); ?></a>
			<?php
			$searchinventory = get_field( 'searchinventory', $post_id );
			if ( $searchinventory ) :
				?>
				<a href="<?php echo $searchinventory; ?>" class="btn btn-primary btn-custom d-block w-100"><?php esc_html_e( 'Search Inventory', 'shopperexpress' ); ?></a>
			<?php endif; ?>
		</div>
	</div>
</div>
