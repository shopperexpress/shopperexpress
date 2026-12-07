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

$settings   = Faq::get_hub_settings( (int) get_the_ID() );
$faqs       = Faq::get_hub_faqs();
$categories = Faq::get_hub_categories( $faqs, array_keys( $settings['categories'] ) );
$page_size  = (int) apply_filters( 'shopperexpress_faq_hub_page_size', 8 );
$all_label  = $settings['all_label'];

$count_label  = static function ( int $count ): string {
	/* translators: %s: number of FAQs. */
	return sprintf( _n( '%s answer', '%s answers', $count, 'shopperexpress' ), number_format_i18n( $count ) );
};
$general_name = __( 'General', 'shopperexpress' );
$schema       = array();

// Category display settings (label, icon) by FAQ category name.
$category_settings = array();
foreach ( array_keys( $categories ) as $category_name ) {
	$category_settings[ $category_name ] = Faq::get_hub_category( $settings, $category_name );
}

// Breadcrumb: Home / <Yoast breadcrumb title, else "FAQ Hub">.
$crumb_title = trim( (string) get_post_meta( get_the_ID(), '_yoast_wpseo_bctitle', true ) );
$crumb_title = '' !== $crumb_title ? wp_strip_all_tags( do_shortcode( $crumb_title ) ) : __( 'FAQ Hub', 'shopperexpress' );
?>
<div class="faq-hub" data-faq-hub data-page-size="<?php echo esc_attr( (string) max( 1, $page_size ) ); ?>">
	<div class="faq-hub__layout">
		<aside class="faq-hub__side" aria-labelledby="faq-hub-categories-title">
			<h2 class="faq-hub__side-title" id="faq-hub-categories-title"><?php echo esc_html( $settings['title'] ); ?></h2>
			<div class="faq-hub__categories">
				<button type="button" class="faq-hub__category" data-faq-hub-category="" aria-pressed="true">
					<?php echo Faq::render_hub_icon( $settings['all_icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Faq::render_hub_icon(). ?>
					<span class="faq-hub__category-name"><?php echo esc_html( $all_label ); ?></span>
					<span class="faq-hub__category-count" aria-hidden="true"><?php echo esc_html( number_format_i18n( count( $faqs ) ) ); ?></span>
				</button>
				<?php foreach ( $categories as $category_name => $category_count ) : ?>
					<button type="button" class="faq-hub__category" data-faq-hub-category="<?php echo esc_attr( sanitize_title( $category_name ) ); ?>" aria-pressed="false">
						<?php echo Faq::render_hub_icon( $category_settings[ $category_name ]['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Faq::render_hub_icon(). ?>
						<span class="faq-hub__category-name"><?php echo esc_html( $category_settings[ $category_name ]['label'] ); ?></span>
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
						<option value="<?php echo esc_attr( sanitize_title( $category_name ) ); ?>"><?php echo esc_html( $category_settings[ $category_name ]['label'] ); ?></option>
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
								<span class="faq-hub__eyebrow"><?php echo esc_html( $category_settings[ $category_name ]['label'] ?? $category_name ); ?></span>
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
