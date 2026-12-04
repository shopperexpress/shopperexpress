<?php
/**
 * FAQ Hub markup (pages/template-faq-hub.php).
 *
 * Every active FAQ is rendered in the HTML, so shoppers and crawlers get the full text; the
 * script (src/js/faq-hub.js) only filters, searches and paginates what is already here.
 * Without JS every FAQ stays visible and expandable. Layout and look follow the client's
 * Bay Ridge Honda FAQ Hub prototype.
 *
 * @package Shopperexpress
 */

use App\Components\Base\Faq;

$faqs       = Faq::get_hub_faqs();
$categories = Faq::get_hub_categories( $faqs );
$page_size  = (int) apply_filters( 'shopperexpress_faq_hub_page_size', 8 );
$all_label  = __( 'All FAQs', 'shopperexpress' );

// Category icons (24×24 stroke paths): "All FAQs", then Faq::CATEGORY_ORDER.
$icons        = array(
	'M4 6h16M4 12h16M4 18h16',
	'M5 17H3v-5l3-5h12l3 5v5h-2m-14 0h14M5 17v2m14-2v2M6 13h2m8 0h2',
	'M12 3l2.8 2 3.4.2 1.2 3.2 2 2.6-1.7 3-.4 3.3-3.2 1.3L12 21l-3.1-2.4-3.2-1.3-.4-3.3-1.7-3 2-2.6L6.8 5.2l3.4-.2L12 3zM8.5 12l2.3 2.3 4.7-4.7',
	'M3 5h8v6H3zM13 5h8v6h-8zM3 13h8v6H3zM13 13h8v6h-8z',
	'M14 6l4-4a6 6 0 0 1-6 9L6 19a2.2 2.2 0 0 1-3-3l8-6a6 6 0 0 1 3-8l-2 4 2 2 2-2',
	'M3 7h18v11H3zM3 10h18M6 15h4',
	'M3 4h8l10 10-7 7L4 11zM7 8h.1',
	'M3 9l9-5 9 5v11H3zM7 20v-7h10v7',
);
$icon_for     = static function ( string $category ) use ( $icons ): string {
	$position = array_search( $category, Faq::CATEGORY_ORDER, true );
	return false === $position ? $icons[0] : $icons[ $position + 1 ];
};
$render_icon  = static function ( string $path ): void {
	printf(
		'<svg class="faq-hub__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="%s"/></svg>',
		esc_attr( $path )
	);
};
$count_label  = static function ( int $count ): string {
	/* translators: %s: number of FAQs. */
	return sprintf( _n( '%s answer', '%s answers', $count, 'shopperexpress' ), number_format_i18n( $count ) );
};
$general_name = __( 'General', 'shopperexpress' );
$schema       = array();

// Breadcrumb: Home / <Yoast breadcrumb title, else "FAQ Hub">.
$crumb_title = trim( (string) get_post_meta( get_the_ID(), '_yoast_wpseo_bctitle', true ) );
$crumb_title = '' !== $crumb_title ? wp_strip_all_tags( do_shortcode( $crumb_title ) ) : __( 'FAQ Hub', 'shopperexpress' );
?>
<div class="faq-hub" data-faq-hub data-page-size="<?php echo esc_attr( (string) max( 1, $page_size ) ); ?>">
	<div class="faq-hub__layout">
		<aside class="faq-hub__side" aria-labelledby="faq-hub-categories-title">
			<h2 class="faq-hub__side-title" id="faq-hub-categories-title"><?php esc_html_e( 'FAQ Categories', 'shopperexpress' ); ?></h2>
			<div class="faq-hub__categories">
				<button type="button" class="faq-hub__category" data-faq-hub-category="" aria-pressed="true">
					<?php $render_icon( $icons[0] ); ?>
					<span class="faq-hub__category-name"><?php echo esc_html( $all_label ); ?></span>
					<span class="faq-hub__category-count" aria-hidden="true"><?php echo esc_html( number_format_i18n( count( $faqs ) ) ); ?></span>
				</button>
				<?php foreach ( $categories as $category_name => $category_count ) : ?>
					<button type="button" class="faq-hub__category" data-faq-hub-category="<?php echo esc_attr( sanitize_title( $category_name ) ); ?>" aria-pressed="false">
						<?php $render_icon( $icon_for( $category_name ) ); ?>
						<span class="faq-hub__category-name"><?php echo esc_html( $category_name ); ?></span>
						<span class="faq-hub__category-count" aria-hidden="true"><?php echo esc_html( number_format_i18n( $category_count ) ); ?></span>
					</button>
				<?php endforeach; ?>
			</div>
		</aside>

		<section class="faq-hub__main" aria-labelledby="faq-hub-results-title">
			<div class="faq-hub__intro">
				<h1 class="faq-hub__title"><?php echo esc_html( wp_strip_all_tags( do_shortcode( get_the_title() ) ) ); ?></h1>
				<p class="faq-hub__crumb">
					<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'shopperexpress' ); ?></a><span aria-hidden="true">/</span><?php echo esc_html( $crumb_title ); ?>
				</p>
				<?php if ( '' !== trim( (string) get_the_content() ) ) : ?>
					<div class="faq-hub__lead">
						<?php the_content(); ?>
					</div>
				<?php endif; ?>
			</div>

			<div class="faq-hub__search" role="search">
				<svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="6.5"/><path d="M16 16l4 4"/></svg>
				<label for="faq-hub-search" class="faq-hub__sr-only"><?php esc_html_e( 'Search FAQs', 'shopperexpress' ); ?></label>
				<input class="faq-hub__search-input" type="search" id="faq-hub-search" autocomplete="off" placeholder="<?php esc_attr_e( 'Search by question, model, or topic', 'shopperexpress' ); ?>" data-faq-hub-search>
				<button type="button" class="faq-hub__search-clear" data-faq-hub-clear hidden><?php esc_html_e( 'Clear', 'shopperexpress' ); ?></button>
			</div>

			<div class="faq-hub__mobile-cats">
				<label for="faq-hub-category-select" class="faq-hub__sr-only"><?php esc_html_e( 'Browse by category', 'shopperexpress' ); ?></label>
				<select class="faq-hub__select" id="faq-hub-category-select" data-faq-hub-select>
					<option value=""><?php echo esc_html( $all_label ); ?></option>
					<?php foreach ( $categories as $category_name => $category_count ) : ?>
						<option value="<?php echo esc_attr( sanitize_title( $category_name ) ); ?>"><?php echo esc_html( $category_name ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>

			<div class="faq-hub__results-head">
				<h2 class="faq-hub__results-title" id="faq-hub-results-title" tabindex="-1" data-faq-hub-heading data-all-label="<?php echo esc_attr( $all_label ); ?>"><?php echo esc_html( $all_label ); ?></h2>
				<p class="faq-hub__results-count" role="status" data-faq-hub-count data-singular="<?php /* translators: %s: number of FAQs. */ echo esc_attr( _n( '%s answer', '%s answers', 1, 'shopperexpress' ) ); ?>" data-plural="<?php /* translators: %s: number of FAQs. */ echo esc_attr( _n( '%s answer', '%s answers', 2, 'shopperexpress' ) ); ?>"><?php echo esc_html( $count_label( count( $faqs ) ) ); ?></p>
			</div>

			<div class="faq-hub__list" data-faq-hub-list>
				<?php
				foreach ( $faqs as $faq ) :
					$question      = Faq::render_question( $faq );
					$answer        = Faq::render_answer( $faq );
					$category_name = '' !== $faq['category'] ? $faq['category'] : $general_name;
					if ( '' === $question || '' === trim( wp_strip_all_tags( $answer ) ) ) {
						continue;
					}
					$schema[] = array(
						'@type'          => 'Question',
						'name'           => $question,
						'acceptedAnswer' => array(
							'@type' => 'Answer',
							'text'  => trim( html_entity_decode( wp_strip_all_tags( $answer ), ENT_QUOTES, 'UTF-8' ) ),
						),
					);
					// data-search holds question, category and models only; the script adds the answer
					// text from the rendered answer below (it would double the page weight here).
					?>
					<details class="faq-hub__item" id="<?php echo esc_attr( 'faq-' . sanitize_title( $faq['key'] ) ); ?>" data-faq-hub-item data-category="<?php echo esc_attr( sanitize_title( $category_name ) ); ?>" data-search="<?php echo esc_attr( Faq::normalize( implode( ' ', array( $question, $category_name, implode( ' ', $faq['models'] ) ) ) ) ); ?>">
						<summary class="faq-hub__summary">
							<span class="faq-hub__question">
								<span class="faq-hub__eyebrow"><?php echo esc_html( $category_name ); ?></span>
								<?php echo esc_html( $question ); ?>
							</span>
							<span class="faq-hub__toggle" aria-hidden="true"></span>
						</summary>
						<div class="faq-hub__answer">
							<?php echo $answer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Faq::render_answer() returns wp_kses_post() output. ?>
						</div>
					</details>
				<?php endforeach; ?>
			</div>

			<div class="faq-hub__empty" data-faq-hub-empty <?php echo $schema ? 'hidden' : ''; ?>>
				<p><?php echo $schema ? esc_html__( 'No FAQs match your search.', 'shopperexpress' ) : esc_html__( 'No FAQs are available right now.', 'shopperexpress' ); ?></p>
				<?php if ( $schema ) : ?>
					<button type="button" class="faq-hub__button" data-faq-hub-reset><?php esc_html_e( 'Show all FAQs', 'shopperexpress' ); ?></button>
				<?php endif; ?>
			</div>

			<nav class="faq-hub__pagination" aria-label="<?php esc_attr_e( 'FAQ pages', 'shopperexpress' ); ?>" data-faq-hub-pagination hidden>
				<button type="button" class="faq-hub__button" data-faq-hub-prev><?php esc_html_e( 'Previous', 'shopperexpress' ); ?></button>
				<span class="faq-hub__page-label" data-faq-hub-page-label data-template="<?php /* translators: 1: current page, 2: total pages. */ echo esc_attr__( 'Page %1$s of %2$s', 'shopperexpress' ); ?>"></span>
				<button type="button" class="faq-hub__button" data-faq-hub-next><?php esc_html_e( 'Next', 'shopperexpress' ); ?></button>
			</nav>
		</section>
	</div>
</div>
<?php
if ( $schema ) {
	$faq_page = array(
		'@context'   => 'https://schema.org',
		'@type'      => 'FAQPage',
		'@id'        => get_permalink() . '#faq',
		'url'        => get_permalink(),
		'mainEntity' => $schema,
	);
	echo '<script type="application/ld+json">' . wp_json_encode( $faq_page, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON.
}
