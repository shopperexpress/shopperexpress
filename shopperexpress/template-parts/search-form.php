<?php
/**
 * Template for displaying search form.
 *
 * Inventory search over the vehicles feed (same data and matching as the header
 * search modal): instant results with photo and price, Enter/GO goes to the SRP
 * with ?search=<query> - Used SRP when only used vehicles match, New SRP otherwise.
 * Without JS the form submits to the New SRP as a plain GET.
 *
 * @package Shopperexpress
 */

$new_url  = get_post_type_archive_link( 'listings' );
$new_url  = $new_url ? $new_url : home_url( 'listings/' );
$used_url = get_post_type_archive_link( 'used-listings' );
$used_url = $used_url ? $used_url : home_url( 'used-listings/' );
$label    = __( 'Search Makes, Models, Stock Number or VIN', 'shopperexpress' );
?>
<div class="search-bar js-search-bar">
	<form action="<?php echo esc_url( $new_url ); ?>" method="get" role="search" class="search-bar-form search-row" data-new-url="<?php echo esc_url( $new_url ); ?>" data-used-url="<?php echo esc_url( $used_url ); ?>">
		<div class="icon">
			<span>
				<svg viewBox="0 0 40 40">
					<path d="M3,3 L37,37"></path>
				</svg>
			</span>
		</div>
		<input class="form-control" type="search" aria-label="<?php echo esc_attr( $label ); ?>" placeholder="<?php echo esc_attr( $label ); ?>" name="search" autocomplete="off" />
		<button type="submit" class="search-bar-submit"><?php esc_html_e( 'GO', 'shopperexpress' ); ?></button>
		<div class="results-search-drop search-bar-drop" data-search-bar-drop hidden>
			<div class="search-buttons-holder">
				<a class="search-link-new search-link" href="<?php echo esc_url( $new_url ); ?>" data-search-bar-link="new" hidden>
					<?php esc_html_e( 'All New', 'shopperexpress' ); ?>: <span data-search-bar-query></span> (<span data-search-bar-count></span>)
				</a>
				<a class="search-link-used search-link" href="<?php echo esc_url( $used_url ); ?>" data-search-bar-link="used" hidden>
					<?php esc_html_e( 'All Used', 'shopperexpress' ); ?>: <span data-search-bar-query></span> (<span data-search-bar-count></span>)
				</a>
			</div>
			<ul class="search-bar-results" data-search-bar-results></ul>
			<p class="search-bar-empty" data-search-bar-empty hidden><?php esc_html_e( 'No results found', 'shopperexpress' ); ?></p>
		</div>
		<template data-search-bar-item-template>
			<li class="search-bar-item">
				<a class="search-bar-item-link" href="#">
					<img class="search-bar-item-photo" src="" alt="" width="90" height="68" loading="lazy" decoding="async">
					<span class="search-bar-item-info">
						<span class="search-bar-item-title"></span>
						<span class="search-bar-item-price"></span>
					</span>
				</a>
			</li>
		</template>
	</form>
</div>
