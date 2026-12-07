<?php
/**
 * Template Name: FAQ Hub
 *
 * Public FAQ Hub: every active imported FAQ, with search, category filters and expandable
 * answers. Data and rendering rules live in App\Components\Base\Faq.
 *
 * @package Shopperexpress
 */

get_header();

while ( have_posts() ) :
	the_post();
	get_template_part( 'template-parts/faq/hub' );
endwhile;

get_footer();
