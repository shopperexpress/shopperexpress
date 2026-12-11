<?php
/**
 * Shared: Reviews Section
 *
 * @package ShopperExpress
 *
 * @param array $args {
 *   @type string $subtitle     "lp" layout style only — small label shown above the heading.
 *   @type string $heading      Section heading.
 *   @type string $description  Section intro text (allows inline markup/links).
 *   @type string $layout_style "list" (default), "slider", or "lp" (slider behavior, wrapped in the
 *                               landing-page lp-section/lp-card-slider markup instead).
 *   @type bool   $hide_header  Slider only. Hides the logo/rating/count bar above the slider.
 *   @type int    $slides_per_view Slider only. Number of cards shown side by side on desktop.
 *   @type int    $min_reviews_count Auto-fetch further Business Profile pages until at least
 *                               this many qualifying (5-star, has text) reviews are loaded.
 *   @type string $place_id     Google Place ID — resolved server-side from the connected
 *                               Business Profile location (not an ACF field; see
 *                               App\Components\Base\Google_Business_Reviews::get_settings()).
 *   @type string $keyword_filter Optional comma-separated keyword(s) — only reviews whose text
 *                               mentions at least one of them (case-insensitive) are shown/schema'd.
 *                               Lets a page (e.g. an Oil Change service page) surface only the
 *                               reviews relevant to it.
 *   @type string $cta_text     "Review us on Google" button label.
 *   @type string $cta_url      "Review us on Google" button link.
 *   @type string $anchor       Optional HTML id (Gutenberg block "HTML anchor") so other
 *                               links on the page can scroll directly to this section.
 * }
 *
 * Note: rating, stars, count and the review list itself are populated at
 * runtime by the GoogleReviews JS module (assets/src/js/static/app.js), which
 * calls the theme's own /wp-json/v1/google-reviews REST proxy (see
 * App\Components\Base\Google_Business_Reviews). That proxy prefers the
 * Business Profile API (real pagination) when connected, falling back to the
 * Places API (New) — capped at 5 reviews with no pagination — otherwise.
 *
 * Note: on the slider layout, a truncated review's "Read more" button opens
 * a companion modal (#$modal_id, wired via data-google-reviews-modal on the
 * <section>) showing the full, untruncated review list instead of expanding
 * the text inline.
 */

$subtitle          = $args['subtitle'] ?? '';
$heading           = $args['heading'] ?? '';
$description       = $args['description'] ?? '';
$layout_style      = ! empty( $args['layout_style'] ) ? $args['layout_style'] : 'list';
$place_id          = $args['place_id'] ?? '';
$keyword_filter    = $args['keyword_filter'] ?? '';
$cta_text          = $args['cta_text'] ?? '';
$cta_url           = $args['cta_url'] ?? '#';
$anchor            = $args['anchor'] ?? '';
$is_lp             = 'lp' === $layout_style;
$is_slider         = $is_lp || 'slider' === $layout_style;
$hide_header       = $is_slider && ! empty( $args['hide_header'] );
$slides_per_view   = $is_slider ? (int) ( $args['slides_per_view'] ?? 0 ) : 0;
$min_reviews_count = (int) ( $args['min_reviews_count'] ?? 0 );
$modal_id          = $is_slider ? wp_unique_id( 'reviews-modal-' ) : '';

// Manageable from SOC → JSON-LD Schema → Reviews (sidebar toggle "Output Review
// schema site-wide"); on by default to match the previous unconditional behaviour.
$reviews_schema_config  = \App\Components\Base\JSON_LD::get_config();
$reviews_schema_enabled = $reviews_schema_config['reviews_schema_enabled'] ?? true;

if ( $place_id && $reviews_schema_enabled ) :
	// Review JSON-LD — server-rendered from the same (already 5-star + has-text
	// + keyword filtered) data the widget displays, so search engines see it
	// without needing to run the client-side Google Reviews JS module.
	//
	// Note: Google does not grant review-star rich results for reviews of a
	// business on that business's own site (self-serving reviews) — this
	// markup fixes the structured-data validity error reported by Search
	// Console, it does not make the stars appear in search results.
	$reviews_data = ( new \App\Components\Base\Google_Business_Reviews() )->get_reviews( $place_id, '', '', $keyword_filter, $min_reviews_count );

	if ( ! is_wp_error( $reviews_data ) && ! empty( $reviews_data['reviews'] ) ) :
		// itemReviewed carries its own @type + name inline rather than just a
		// bare @id — a per-site "Rich Snippet Auto Dealer" Code Snippets entry
		// used to be relied on to define a same-@id AutoDealer node elsewhere
		// on the page, but that entry was missing or used a different @id on
		// several dealer sites, leaving itemReviewed pointing at an untyped
		// entity ("Invalid object type for field itemReviewed" in Search
		// Console). Typing the reference here makes it self-contained and
		// independent of that external snippet, with no separate top-level
		// AutoDealer node to risk duplicating.
		// Precedence for the itemReviewed node:
		// 1. An explicit itemReviewedId override in SOC (static value or ACF field).
		// 2. The site-wide Organization (or else LocalBusiness) node when SOC outputs one —
		// same @id/@type/name as the <head> block, so the reviews attach to that entity
		// instead of a second, disconnected dealer node.
		// 3. The original hardcoded '#dealer' AutoDealer every live site already uses.
		$review_cfg     = $reviews_schema_config['review'] ?? array();
		$dealer_id_prop = \App\Components\Base\JSON_LD::prop_cfg( $review_cfg, 'itemReviewedId' );
		$dealer_id      = '' !== $dealer_id_prop['static_value']
			? esc_url( $dealer_id_prop['static_value'] )
			: ( $dealer_id_prop['acf_key']
				? esc_url( (string) get_field( $dealer_id_prop['acf_key'], get_the_ID() ) )
				: '' );

		$site_entity = '' === $dealer_id ? \App\Components\Base\JSON_LD::get_site_entity_reference() : null;
		$dealer_type = 'AutoDealer';
		$dealer_name = '';

		if ( $site_entity ) {
			$dealer_type = $site_entity['@type'];
			$dealer_id   = esc_url( $site_entity['@id'] );
			// Same @id must carry the same name as the <head> node.
			$dealer_name = $site_entity['name'];
		} elseif ( '' === $dealer_id ) {
			$dealer_id = esc_url( home_url( '/' ) ) . '#dealer';
		}

		if ( '' === $dealer_name ) {
			$dealer_name_prop = \App\Components\Base\JSON_LD::prop_cfg( $review_cfg, 'itemReviewedName' );
			$dealer_name      = '' !== $dealer_name_prop['static_value']
				? wp_strip_all_tags( $dealer_name_prop['static_value'] )
				: wp_strip_all_tags( (string) get_field( $dealer_name_prop['acf_key'] ?: 'dealer_name', get_the_ID() ) );
		}
		if ( '' === $dealer_name ) {
			$dealer_name = wp_strip_all_tags( get_bloginfo( 'name' ) );
		}

		$graph = array();

		foreach ( $reviews_data['reviews'] as $_i => $_review ) {
			$_published = $_review['publishTime'] ?? '';
			$graph[]    = array(
				'@type'         => 'Review',
				'@id'           => esc_url( home_url( '/' ) ) . '#review-' . ( $_i + 1 ),
				'itemReviewed'  => array(
					'@type' => $dealer_type,
					'@id'   => $dealer_id,
					'name'  => $dealer_name,
				),
				'author'        => array(
					'@type' => 'Person',
					'name'  => wp_strip_all_tags( $_review['authorAttribution']['displayName'] ?? __( 'Google user', 'shopperexpress' ) ),
				),
				'datePublished' => $_published ? gmdate( 'Y-m-d', strtotime( $_published ) ) : gmdate( 'Y-m-d' ),
				'reviewBody'    => wp_strip_all_tags( $_review['text'] ?? '' ),
				'reviewRating'  => array(
					'@type'       => 'Rating',
					'ratingValue' => (int) ( $_review['rating'] ?? 5 ),
					'bestRating'  => 5,
					'worstRating' => 1,
				),
			);
		}

		$review_schema = array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);
		?>
		<script type="application/ld+json">
			<?php echo wp_json_encode( $review_schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); ?>
		</script>
		<?php
	endif;
	?>
	<section
		<?php if ( $anchor ) : ?>
		id="<?php echo esc_attr( $anchor ); ?>"
		<?php endif; ?>
		<?php // "lp" style intentionally skips the review-section/review-section--slider classes — their base padding/max-width rules (_review-section.scss) conflict with the lp-section layout; JS only needs the [data-google-reviews] attribute, not the class. ?>
		class="<?php echo $is_lp ? 'lp-section bg-gray' : 'review-section' . ( $is_slider ? ' review-section--slider' : '' ); ?>"
		data-google-reviews
		data-google-reviews-style="<?php echo esc_attr( $layout_style ); ?>"
		data-google-reviews-place-id="<?php echo esc_attr( $place_id ); ?>"
		<?php if ( $keyword_filter ) : ?>
		data-google-reviews-keyword-filter="<?php echo esc_attr( $keyword_filter ); ?>"
		<?php endif; ?>
		<?php if ( $slides_per_view > 0 ) : ?>
		data-google-reviews-slides="<?php echo esc_attr( $slides_per_view ); ?>"
		<?php endif; ?>
		<?php if ( $min_reviews_count > 0 ) : ?>
		data-google-reviews-min-count="<?php echo esc_attr( $min_reviews_count ); ?>"
		<?php endif; ?>
		<?php if ( $modal_id ) : ?>
		data-google-reviews-modal="#<?php echo esc_attr( $modal_id ); ?>"
		<?php endif; ?>>
		<div class="container">
			<?php if ( $is_lp ) : ?>
				<div class="lp-section__holder">
			<?php endif; ?>
			<?php if ( $is_lp && ( $subtitle || $heading ) ) : ?>
				<div class="lp-section__head-row">
					<div class="lp-section__head">
						<?php if ( $subtitle ) : ?>
							<span class="lp-subtitle"><?php echo esc_html( $subtitle ); ?></span>
						<?php endif; ?>
						<?php if ( $heading ) : ?>
							<h2 class="lp-title"><?php echo esc_html( $heading ); ?></h2>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>
			<?php if ( ! $is_slider && ( $heading || $description ) ) : ?>
				<div class="review-section__heading">
					<?php if ( $heading ) : ?>
						<h1><?php echo esc_html( $heading ); ?></h1>
					<?php endif; ?>
					<?php if ( $description ) : ?>
						<p><?php echo wp_kses_post( $description ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php // "lp" style renders the rating/stars/count bar as the slider's own first slide (see the handlebars template below) instead of this static block. ?>
			<?php if ( ! $hide_header && ! $is_lp ) : ?>
				<div class="widget-review__head">
					<div class="widget-review__head-holder">
						<div class="widget-review__head-row">
							<img src="<?php echo esc_url( \App\asset_url( 'images/google.svg' ) ); ?>" alt="Google" />
							<h3><?php echo esc_html( $heading ? $heading : __( 'Reviews', 'shopperexpress' ) ); ?></h3>
						</div>
						<div class="widget-review__head-row">
							<strong class="rating" data-google-reviews-rating></strong>
							<span class="google-reviews__stars" data-google-reviews-stars></span>
							<span class="count" data-google-reviews-count></span>
						</div>
					</div>
					<?php if ( ! $is_slider && $cta_text ) : ?>
						<a class="btn" href="<?php echo esc_url( $cta_url ); ?>" data-google-reviews-cta target="_blank" rel="noopener"><?php echo esc_html( $cta_text ); ?></a>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( $is_slider ) : ?>
				<?php // "lp" style intentionally skips the "reviews-slider" class too — its rules (_review-section.scss) are sized/spaced for the old slider layout and conflict with .lp-card-slider. ?>
				<div class="<?php echo $is_lp ? 'lp-card-slider slick-slider' : 'reviews-slider'; ?>" data-google-reviews-list></div>
			<?php else : ?>
				<div class="widget-review">
					<div class="widget-review__list" data-google-reviews-list></div>
					<div class="widget-review__btn-row" data-load-more-holder hidden>
						<a class="btn" data-more-reviews-link target="_blank" rel="noopener"><?php esc_html_e( 'Show More Reviews', 'shopperexpress' ); ?></a>
					</div>
				</div>
			<?php endif; ?>
			<?php if ( $is_lp ) : ?>
				</div><!-- .lp-section__holder -->
			<?php endif; ?>
			<?php if ( $is_slider ) : ?>
				<script type="text/x-handlebars-template" data-google-reviews-template="reviews">
					<?php if ( $is_lp ) : ?>
						<div class='lp-slide'>
							<div class='widget-review__head'>
								<div class='widget-review__head-holder'>
									<div class='widget-review__head-row'>
										<strong class='rating' data-google-reviews-rating></strong>
										<span class='google-reviews__stars' data-google-reviews-stars></span>
										<span class='count' data-google-reviews-count></span>
									</div>
									<div class='widget-review__head-row'>
										<img src='<?php echo esc_url( \App\asset_url( 'images/google-logo-full.svg' ) ); ?>' alt='Google' />
									</div>
								</div>
							</div>
						</div>
					<?php endif; ?>
					{{#each reviews}}
						<?php if ( $is_lp ) : ?>
						<div class='lp-slide'>
							<div class='review-item'>
								<div class='review-item__body'>
									{{{stars}}}
									<p>{{text}}</p>
								</div>
								<div class='review-item__head'>
						<?php else : ?>
						<div class='slick-slide'>
							<div class='review-item review-item--vertical'>
								<div class='review-item__body'>
									{{{stars}}}
									<p class='review-item__text'>{{text}}</p>
									<button type='button' class='review-item__read-more btn btn-link' data-bs-toggle='modal' data-bs-target='#<?php echo esc_attr( $modal_id ); ?>' hidden><?php esc_html_e( 'Read more', 'shopperexpress' ); ?></button>
								</div>
								<div class='review-item__head'>
						<?php endif; ?>
									<div class='review-item__avatar'>
										<img src='{{authorAttribution.photoURI}}' alt='{{authorAttribution.displayName}} photo' referrerpolicy='no-referrer' />
										<span class='review-item__source' data-bs-toggle='tooltip' data-bs-placement='top' title='Posted on Google'>
											<img src='<?php echo esc_url( \App\asset_url( 'images/google-logo.svg' ) ); ?>' alt='Google' />
										</span>
									</div>
									<div class='review-item__head-holder'>
										<strong class='review-item__name'>
											<?php if ( $is_lp ) : ?>
												<a href='#' class='text' data-bs-toggle='modal' data-bs-target='#<?php echo esc_attr( $modal_id ); ?>' title='{{authorAttribution.displayName}}' tabindex='0'>{{authorAttribution.displayName}}</a>
											<?php else : ?>
												{{#if googleMapsURI}}
													<a href='{{googleMapsURI}}' target='_blank' rel='noopener noreferrer'>
														<span class='text' title='{{authorAttribution.displayName}}'>{{authorAttribution.displayName}}</span>
													</a>
												{{else}}
													<span class='text' title='{{authorAttribution.displayName}}'>{{authorAttribution.displayName}}</span>
												{{/if}}
											<?php endif; ?>
											<span data-bs-toggle='tooltip' data-bs-placement='top' title='Verified Customer'>
												<img src='<?php echo esc_url( \App\asset_url( 'images/verified.svg' ) ); ?>' aria-hidden='true' alt='' />
											</span>
										</strong>
										<span class='review-item__info'>
											<span data-bs-toggle='tooltip' data-bs-placement='top' title='{{publishTime}}'>
												{{relativePublishTimeDescription}}
											</span>
										</span>
									</div>
								</div>
							</div>
						</div>
					{{else}}
						<p>No reviews were found for this place yet.</p>
					{{/each}}
				</script>
				<script type="text/x-handlebars-template" data-google-reviews-template="modal-reviews">
					{{#each reviews}}
						<div class='review-item'>
							<div class='review-item__head'>
								<div class='review-item__avatar'>
									<img src='{{authorAttribution.photoURI}}' alt='{{authorAttribution.displayName}} photo' referrerpolicy='no-referrer' />
									<span class='review-item__source' data-bs-toggle='tooltip' data-bs-placement='top' title='Posted on Google'>
										<img src='<?php echo esc_url( \App\asset_url( 'images/google-logo.svg' ) ); ?>' alt='Google' />
									</span>
								</div>
								<div class='review-item__head-holder'>
									<strong class='review-item__name'>
										{{#if googleMapsURI}}
											<a href='{{googleMapsURI}}' target='_blank' rel='noopener noreferrer'>
												<span class='text' title='{{authorAttribution.displayName}}'>{{authorAttribution.displayName}}</span>
											</a>
										{{else}}
											<span class='text' title='{{authorAttribution.displayName}}'>{{authorAttribution.displayName}}</span>
										{{/if}}
										<span data-bs-toggle='tooltip' data-bs-placement='top' title='Verified Customer'>
											<img src='<?php echo esc_url( \App\asset_url( 'images/verified.svg' ) ); ?>' aria-hidden='true' alt='' />
										</span>
									</strong>
									<span class='review-item__info'>
										<span data-bs-toggle='tooltip' data-bs-placement='top' title='{{publishTime}}'>
											{{relativePublishTimeDescription}}
										</span>
									</span>
								</div>
							</div>
							<div class='review-item__body'>
								{{{stars}}}
								<p>{{fullText}}</p>
							</div>
						</div>
					{{else}}
						<p>No reviews were found for this place yet.</p>
					{{/each}}
				</script>
			<?php else : ?>
				<script type="text/x-handlebars-template" data-google-reviews-template="reviews">
					{{#each reviews}}
						<div class='review-item'>
							<div class='review-item__head'>
								<div class='review-item__avatar'>
									{{#if googleMapsURI}}
										<a href='{{googleMapsURI}}' target='_blank' rel='noopener noreferrer'>
											<img src='{{authorAttribution.photoURI}}' alt='{{authorAttribution.displayName}} photo' referrerpolicy='no-referrer' />
										</a>
									{{else}}
										<img src='{{authorAttribution.photoURI}}' alt='{{authorAttribution.displayName}} photo' referrerpolicy='no-referrer' />
									{{/if}}
								</div>
								<div class='review-item__head-holder'>
									<strong class='review-item__name'>
										{{#if googleMapsURI}}
											<a href='{{googleMapsURI}}' target='_blank' rel='noopener noreferrer'>
												<span class='text' title='{{authorAttribution.displayName}}'>{{authorAttribution.displayName}}</span>
											</a>
										{{else}}
											<span class='text' title='{{authorAttribution.displayName}}'>{{authorAttribution.displayName}}</span>
										{{/if}}
										<span data-bs-toggle='tooltip' data-bs-placement='top' title='Verified Customer'>
											<img src='<?php echo esc_url( \App\asset_url( 'images/verified.svg' ) ); ?>' aria-hidden='true' alt='' />
										</span>
									</strong>
									<span class='review-item__info'>
										<span data-bs-toggle='tooltip' data-bs-placement='top' title='{{publishTime}}'>
											{{relativePublishTimeDescription}}
										</span>
										{{#if googleMapsURI}}
											on
											<a href='{{googleMapsURI}}' target='_blank' rel='noopener noreferrer'>Google</a>
										{{/if}}
									</span>
								</div>
							</div>
							<div class='review-item__body'>
								{{{stars}}}
								<p class='review-item__text'>{{text}}</p>
								<button type='button' class='review-item__read-more btn btn-link' hidden><?php esc_html_e( 'Read more', 'shopperexpress' ); ?></button>
							</div>
						</div>
					{{else}}
						<p>No reviews were found for this place yet.</p>
					{{/each}}
				</script>
			<?php endif; ?>
		</div>
	</section>
	<?php if ( $modal_id ) : ?>
		<div class="modal fade modal-reviews" id="<?php echo esc_attr( $modal_id ); ?>" tabindex="-1" aria-labelledby="<?php echo esc_attr( $modal_id ); ?>-label" aria-hidden="true">
			<div class="modal-dialog modal-md modal-dialog-scrollable modal-dialog-centered">
				<div class="modal-content">
					<div class="widget-review">
						<div class="widget-review__head">
							<div class="widget-review__head-holder">
								<div class="widget-review__head-row">
									<img src="<?php echo esc_url( \App\asset_url( 'images/google-logo.svg' ) ); ?>" alt="Google" />
									<h3 id="<?php echo esc_attr( $modal_id ); ?>-label"><?php echo esc_html( $heading ? $heading : __( 'Reviews', 'shopperexpress' ) ); ?></h3>
								</div>
								<div class="widget-review__head-row">
									<strong class="rating" data-google-reviews-rating></strong>
									<span class="google-reviews__stars" data-google-reviews-stars></span>
									<span class="count" data-google-reviews-count></span>
								</div>
							</div>
							<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php esc_attr_e( 'Close', 'shopperexpress' ); ?>">
								<svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" height="24px" viewBox="0 -960 960 960" width="24px" fill="#000000">
									<path d="M480-424 284-228q-11 11-28 11t-28-11q-11-11-11-28t11-28l196-196-196-196q-11-11-11-28t11-28q11-11 28-11t28 11l196 196 196-196q11-11 28-11t28 11q11 11 11 28t-11 28L536-480l196 196q11 11 11 28t-11 28q-11 11-28 11t-28-11L480-424Z" />
								</svg>
							</button>
						</div>
					</div>
					<div class="modal-body">
						<div class="review-items-list" data-google-reviews-list></div>
					</div>
				</div>
			</div>
		</div>
	<?php endif; ?>
<?php endif; ?>
