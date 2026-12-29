<?php
/**
 * "Similar Cars at {site name}" row on New and Used vehicle pages.
 *
 * Everything is server-rendered; slick (src/js/components/similarCars.js) only
 * turns the list into a slider.
 *
 * Accepts $args:
 *   post_type (string) — 'listings' or 'used-listings'
 *   post_id   (int)    — current vehicle, WordPress mode
 *   vehicle   (array)  — current Intice vehicle, API mode
 *
 * @package Shopperexpress
 */

use App\Components\Base\Similar_Cars;

$post_type = $args['post_type'] ?? 'listings';
$cards     = ! empty( $args['vehicle'] )
	? Similar_Cars::get_api_cards( $args['vehicle'], $post_type )
	: Similar_Cars::get_cpt_cards( (int) ( $args['post_id'] ?? 0 ), $post_type );

if ( empty( $cards ) ) {
	return;
}

$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
/* translators: %s: site name. */
$heading = sprintf( __( 'Similar Cars at %s', 'shopperexpress' ), $site_name );
$see_all = sprintf(
	'used-listings' === $post_type
		/* translators: %s: site name. */
		? __( 'See All Used Cars at %s', 'shopperexpress' )
		/* translators: %s: site name. */
		: __( 'See All New Cars at %s', 'shopperexpress' ),
	$site_name
);

$items = array();
?>
<section class="similar-cars" aria-labelledby="similar-cars-title">
	<div class="container-fluid">
		<h2 class="similar-cars__title" id="similar-cars-title"><?php echo esc_html( $heading ); ?></h2>
		<div class="similar-cars__slider">
			<ul class="similar-cars__list list-unstyled">
				<?php
				foreach ( $cards as $index => $card ) :
					$items[] = array(
						'@type'    => 'ListItem',
						'position' => $index + 1,
						'url'      => $card['url'],
						'name'     => $card['name'],
						'image'    => $card['image'],
					);
					?>
					<li class="similar-cars__item">
						<article class="similar-cars__card">
							<div class="similar-cars__media">
								<a href="<?php echo esc_url( $card['url'] ); ?>" tabindex="-1">
									<img src="<?php echo esc_url( $card['image'] ); ?>" alt="<?php echo esc_attr( $card['alt'] ); ?>" width="400" height="300" loading="lazy" decoding="async">
								</a>
								<?php echo $card['favorite']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Similar_Cars or by the favorites plugin. ?>
							</div>
							<?php if ( $card['price'] ) : ?>
								<div class="similar-cars__price"><?php echo $card['price']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Similar_Cars::price_html(). ?></div>
							<?php endif; ?>
							<h3 class="similar-cars__name"><a href="<?php echo esc_url( $card['url'] ); ?>"><?php echo esc_html( $card['name'] ); ?></a></h3>
							<?php if ( $card['mileage'] ) : ?>
								<p class="similar-cars__mileage"><?php echo esc_html( $card['mileage'] ); ?></p>
							<?php endif; ?>
						</article>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<p class="similar-cars__more">
			<a href="<?php echo esc_url( home_url( trailingslashit( $post_type ) ) ); ?>"><?php echo esc_html( $see_all ); ?></a>
		</p>
	</div>
	<script type="application/ld+json">
	<?php
	echo wp_json_encode(
		array(
			'@context'        => 'https://schema.org',
			'@type'           => 'ItemList',
			'name'            => $heading,
			'itemListElement' => $items,
		),
		JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE
	); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with tags hex-encoded.
	?>
	</script>
</section>
