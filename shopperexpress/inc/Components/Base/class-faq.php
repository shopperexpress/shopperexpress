<?php
/**
 * Imported FAQ records: the FAQ Hub and the fixed per-page FAQ assignment.
 *
 * Both features read the same `faq` posts (imported by WP All Import), through one index built
 * here, so "active", "category" and the rendered answer mean the same thing on the Hub and on
 * every page that shows FAQs.
 *
 * Per-page assignment: the pages that used to show three random FAQs on every load
 * (template-parts/accordion.php, `type => 'random'`) now pick up to three once, using the same
 * matching rules, and save the picked FAQ keys and their order against the page:
 *   - pages backed by a post (VDPs in CPT mode, offers, research, service offers) → post meta;
 *   - API-mode VDPs, which have no post → the {prefix}faq_assignments table, keyed by VIN.
 * Only keys are stored, never text, so an edited answer shows up in place. On every load each
 * saved slot is checked again; a FAQ that was removed or no longer matches is replaced in that
 * slot only.
 *
 * A FAQ's key is its FAQID (ACF field `faqid`, filled by the import) or, while the import does
 * not map one, `wp:{post ID}` — stable, since the import updates FAQ posts in place. A slot saved
 * under `wp:{ID}` is moved to the FAQID once the import starts providing it.
 *
 * @package Shopperexpress
 */

namespace App\Components\Base;

use App\Components\Theme_Component;

/**
 * Class Faq
 *
 * @package App\Components\Base
 */
class Faq implements Theme_Component {

	const POST_TYPE = 'faq';

	/** Taxonomy holding a FAQ's models (slugs are matched against the page's model). */
	const MODEL_TAXONOMY = 'faq_model';

	/** Most FAQs a page shows. */
	const PAGE_LIMIT = 3;

	/** Post meta holding a post-backed page's assignment. */
	const META_ASSIGNMENT = '_shopperexpress_faq_assignment';

	/** Index cache (transient). Bump the suffix when the record shape changes. */
	const INDEX_CACHE_KEY = 'shopperexpress_faq_index_v1';

	/** Assignment table, without the WP prefix. */
	const TABLE = 'faq_assignments';

	/** Schema version of the assignment table. */
	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'shopperexpress_faq_assignments_db';

	/** The FAQ Hub page template. */
	const HUB_TEMPLATE = 'pages/template-faq-hub.php';

	/**
	 * Hub category order; categories outside this list follow alphabetically.
	 */
	const CATEGORY_ORDER = array(
		'New Vehicles',
		'Used & Certified',
		'Models',
		'Service',
		'Financing & Leasing',
		'Offers',
		'Dealership',
	);

	/**
	 * Category for older records that have no Category, by their Type (a page type).
	 * Keys are sanitize_title() of the Type ("Used Listings" → used-listings).
	 */
	const TYPE_CATEGORY = array(
		'listings'           => 'New Vehicles',
		'used-listings'      => 'Used & Certified',
		'research'           => 'Models',
		'service-offers'     => 'Service',
		'lease-offers'       => 'Financing & Leasing',
		'finance-offers'     => 'Financing & Leasing',
		'offers'             => 'Offers',
		'conditional-offers' => 'Offers',
	);

	/**
	 * Status values that count as active. An empty Status (older records) is active too.
	 */
	const ACTIVE_STATUSES = array( 'active', 'publish', 'published', 'live', 'approved', 'enabled', 'yes', '1' );

	/**
	 * Whether the cached index must be dropped at the end of the request.
	 *
	 * @var bool
	 */
	private static $index_dirty = false;

	/**
	 * Index memoized for the request.
	 *
	 * @var array|null
	 */
	private static $index = null;

	/**
	 * FAQ keys whose question or answer changed in this request (page caches to purge).
	 *
	 * @var string[]
	 */
	private static $changed_keys = array();

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'maybe_create_table' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_hub_assets' ) );

		// Any change to a FAQ post or its fields invalidates the index.
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'flush_index' ) );
		add_action( 'before_delete_post', array( $this, 'on_post_removed' ) );
		add_action( 'trashed_post', array( $this, 'on_post_removed' ) );
		add_action( 'untrashed_post', array( $this, 'on_post_removed' ) );
		add_action( 'transition_post_status', array( $this, 'on_status_change' ), 10, 3 );
		add_action( 'post_updated', array( $this, 'on_post_updated' ), 10, 3 );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( $this, 'on_meta_change' ), 10, 2 );
		}
		add_action( 'set_object_terms', array( $this, 'on_terms_change' ), 10, 4 );
		add_action( 'pmxi_after_xml_import', array( __CLASS__, 'flush_index' ) );
		add_action( 'shutdown', array( $this, 'on_shutdown' ) );
	}

	// ── Index ────────────────────────────────────────────────────────────────

	/**
	 * Every published FAQ (active or not), in import order, keyed by FAQ key.
	 *
	 * Record: post_id, faq_id, key, question, answer (raw post content), type, category,
	 * status, active, models (display names), model_slugs (faq_model term slugs).
	 *
	 * @return array<string, array>
	 */
	public static function get_index(): array {
		if ( null !== self::$index ) {
			return self::$index;
		}

		// FAQs changed earlier in this request: the shared copy is stale until shutdown drops it.
		if ( self::$index_dirty ) {
			self::$index = self::build_index();
			return self::$index;
		}

		$cached = get_transient( self::INDEX_CACHE_KEY );
		if ( is_array( $cached ) ) {
			self::$index = $cached;
			return self::$index;
		}

		self::$index = self::build_index();
		set_transient( self::INDEX_CACHE_KEY, self::$index, DAY_IN_SECONDS );

		return self::$index;
	}

	/**
	 * Build the index from the database.
	 *
	 * @return array<string, array>
	 */
	private static function build_index(): array {
		$ids = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'orderby'          => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
				'suppress_filters' => true,
			)
		);

		if ( ! $ids ) {
			return array();
		}

		update_meta_cache( 'post', $ids );
		$has_tax = taxonomy_exists( self::MODEL_TAXONOMY );
		if ( $has_tax ) {
			update_object_term_cache( $ids, self::POST_TYPE );
		}

		$index = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}

			$faq_id = trim( (string) get_post_meta( $id, self::faq_id_meta_key(), true ) );
			$status = trim( (string) get_post_meta( $id, 'status', true ) );
			$type   = trim( (string) get_post_meta( $id, 'type', true ) );

			$models      = array_filter( array_map( 'trim', explode( '|', (string) get_post_meta( $id, 'model', true ) ) ) );
			$model_slugs = array();
			if ( $has_tax ) {
				$terms = get_the_terms( $id, self::MODEL_TAXONOMY );
				if ( is_array( $terms ) ) {
					foreach ( $terms as $term ) {
						$model_slugs[] = $term->slug;
						$models[]      = $term->name;
					}
				}
			}

			$record = array(
				'post_id'     => (int) $id,
				'faq_id'      => $faq_id,
				'key'         => '' !== $faq_id ? $faq_id : 'wp:' . $id,
				'question'    => (string) $post->post_title,
				'answer'      => (string) $post->post_content,
				'type'        => $type,
				'category'    => self::resolve_category( trim( (string) get_post_meta( $id, 'category', true ) ), $type ),
				'status'      => $status,
				'active'      => self::is_active_status( $status ),
				'models'      => array_values( array_unique( $models ) ),
				'model_slugs' => array_values( array_unique( $model_slugs ) ),
			);

			// Two posts with the same FAQID: keep the first, so a key always names one record.
			if ( ! isset( $index[ $record['key'] ] ) ) {
				$index[ $record['key'] ] = $record;
			}
		}

		return $index;
	}

	/**
	 * Find a record by FAQ key, also accepting `wp:{ID}` for a FAQ that has a FAQID by now.
	 *
	 * @param string $key FAQ key.
	 * @return array|null
	 */
	public static function find( string $key ): ?array {
		$index = self::get_index();

		if ( isset( $index[ $key ] ) ) {
			return $index[ $key ];
		}

		if ( 0 === strpos( $key, 'wp:' ) ) {
			$post_id = (int) substr( $key, 3 );
			foreach ( $index as $record ) {
				if ( $record['post_id'] === $post_id ) {
					return $record;
				}
			}
		}

		return null;
	}

	/**
	 * Drop the cached index.
	 *
	 * The request's own copy goes at once; the shared transient is deleted at shutdown, once
	 * per request — an import touches thousands of FAQ fields per batch.
	 *
	 * @return void
	 */
	public static function flush_index(): void {
		self::$index       = null;
		self::$index_dirty = true;
	}

	/**
	 * End of request: drop the shared index if FAQs changed, purge affected page caches.
	 *
	 * @return void
	 */
	public function on_shutdown(): void {
		if ( self::$index_dirty ) {
			self::$index_dirty = false;
			delete_transient( self::INDEX_CACHE_KEY );
		}
		$this->purge_changed_pages();
	}

	/**
	 * Post meta key holding the FAQID.
	 *
	 * @return string
	 */
	public static function faq_id_meta_key(): string {
		return (string) apply_filters( 'shopperexpress_faq_id_meta_key', 'faqid' );
	}

	// ── Record helpers ───────────────────────────────────────────────────────

	/**
	 * Whether a Status value counts as active.
	 *
	 * @param string $status Status field value.
	 * @return bool
	 */
	private static function is_active_status( string $status ): bool {
		if ( '' === $status ) {
			return true;
		}

		$active = (array) apply_filters( 'shopperexpress_faq_active_statuses', self::ACTIVE_STATUSES );

		return in_array( strtolower( $status ), array_map( 'strtolower', $active ), true );
	}

	/**
	 * Category, falling back to one derived from Type for older records.
	 *
	 * @param string $category Category field value.
	 * @param string $type     Type field value.
	 * @return string
	 */
	private static function resolve_category( string $category, string $type ): string {
		if ( '' !== $category ) {
			return $category;
		}
		if ( '' === $type ) {
			return '';
		}

		$map  = (array) apply_filters( 'shopperexpress_faq_type_categories', self::TYPE_CATEGORY );
		$slug = sanitize_title( $type );

		return $map[ $slug ] ?? ucwords( str_replace( '-', ' ', $slug ) );
	}

	/**
	 * Question text, shortcodes expanded.
	 *
	 * @param array $record FAQ record.
	 * @return string Plain text (escape on output).
	 */
	public static function render_question( array $record ): string {
		return trim( html_entity_decode( wp_strip_all_tags( do_shortcode( $record['question'] ) ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Answer HTML — the one rendering used on the Hub and on pages.
	 *
	 * @param array $record FAQ record.
	 * @return string Safe HTML.
	 */
	public static function render_answer( array $record ): string {
		return wp_kses_post( do_shortcode( wpautop( $record['answer'] ) ) );
	}

	/**
	 * Normalized text for matching questions/search (lowercase, no accents or punctuation).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function normalize( string $text ): string {
		$text = strtolower( remove_accents( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) ) );

		return trim( (string) preg_replace( '/[^a-z0-9]+/', ' ', $text ) );
	}

	// ── Matching (the rules the random rotation used) ────────────────────────

	/**
	 * Whether a FAQ may appear on a page.
	 *
	 * Same rules as the old random rotation: the FAQ's Type is the page's post type, and when
	 * the page has a model, the FAQ is tagged with that model or with no model at all. On top of
	 * that the FAQ must be active (filterable), so pages never show a FAQ the Hub hides.
	 *
	 * @param array $record  FAQ record.
	 * @param array $context Page context: post_type, model (string|string[]).
	 * @return bool
	 */
	public static function matches( array $record, array $context ): bool {
		$matches = true;

		if ( ! $record['active'] && apply_filters( 'shopperexpress_faq_pages_require_active', true ) ) {
			$matches = false;
		}

		$page_type = sanitize_title( (string) ( $context['post_type'] ?? '' ) );
		if ( $matches && ( '' === $page_type || sanitize_title( $record['type'] ) !== $page_type ) ) {
			$matches = false;
		}

		$page_models = array_filter( array_map( 'sanitize_title', (array) ( $context['model'] ?? array() ) ) );
		if ( $matches && $page_models && $record['model_slugs'] && ! array_intersect( $record['model_slugs'], $page_models ) ) {
			$matches = false;
		}

		return (bool) apply_filters( 'shopperexpress_faq_matches_page', $matches, $record, $context );
	}

	/**
	 * Randomly pick matching FAQs not already used.
	 *
	 * @param array    $context        Page context.
	 * @param int      $count          How many to pick.
	 * @param string[] $used_keys      FAQ keys already on the page.
	 * @param string[] $used_questions Normalized questions already on the page.
	 * @return array[] Records.
	 */
	private static function pick( array $context, int $count, array $used_keys = array(), array $used_questions = array() ): array {
		if ( $count < 1 ) {
			return array();
		}

		$unique_questions = (bool) apply_filters( 'shopperexpress_faq_unique_questions', true );
		$candidates       = array();
		foreach ( self::get_index() as $record ) {
			if ( in_array( $record['key'], $used_keys, true ) || ! self::matches( $record, $context ) ) {
				continue;
			}
			$candidates[] = $record;
		}
		shuffle( $candidates );

		$picked = array();
		foreach ( $candidates as $record ) {
			$question = self::normalize( $record['question'] );
			if ( $unique_questions && in_array( $question, $used_questions, true ) ) {
				continue;
			}
			$picked[]         = $record;
			$used_questions[] = $question;
			if ( count( $picked ) >= $count ) {
				break;
			}
		}

		return $picked;
	}

	// ── Per-page assignment ──────────────────────────────────────────────────

	/**
	 * Key of the page being rendered: `post:{ID}`, or `vin:{post_type}:{VIN}` for an API VDP.
	 *
	 * @param string $post_type Page post type (as passed to the accordion).
	 * @return string '' when the page cannot be identified.
	 */
	public static function current_page_key( string $post_type ): string {
		global $wp;
		$vin = (string) ( $wp->query_vars['intice_vin'] ?? '' ); // Intice_VDP::QUERY_VAR_VIN.
		if ( '' !== $vin ) {
			$vin = strtoupper( (string) preg_replace( '/[^A-Za-z0-9]/', '', $vin ) );
			return '' !== $vin ? 'vin:' . sanitize_key( $post_type ) . ':' . $vin : '';
		}

		$post_id = (int) get_queried_object_id();
		if ( $post_id && is_singular() ) {
			return 'post:' . $post_id;
		}

		return '';
	}

	/**
	 * The FAQs for a page: its saved set, checked and repaired slot by slot, or a new set saved on
	 * the first load.
	 *
	 * @param array $context Page context: post_type, model, page_key (optional, else current page).
	 * @return array[] Records, in slot order.
	 */
	public static function get_page_faqs( array $context ): array {
		$page_key = (string) ( $context['page_key'] ?? self::current_page_key( (string) ( $context['post_type'] ?? '' ) ) );

		// Unidentifiable page: behave like the old rotation rather than show nothing.
		if ( '' === $page_key ) {
			return self::pick( $context, self::PAGE_LIMIT );
		}

		$saved = self::load_assignment( $page_key );

		if ( null === $saved ) {
			$picked = self::pick( $context, self::PAGE_LIMIT );
			if ( self::create_assignment( $page_key, array_column( $picked, 'key' ) ) ) {
				return $picked;
			}
			// Another request saved this page first: use its set.
			$saved = self::load_assignment( $page_key ) ?? array();
		}

		return self::validate_assignment( $page_key, $saved, $context );
	}

	/**
	 * Check every saved slot; replace a FAQ that is gone or no longer matches in its own slot.
	 *
	 * @param string   $page_key Page key.
	 * @param string[] $saved    Saved FAQ keys, in order.
	 * @param array    $context  Page context.
	 * @return array[] Records, in slot order.
	 */
	private static function validate_assignment( string $page_key, array $saved, array $context ): array {
		$slots   = array();
		$changed = false;

		foreach ( array_values( $saved ) as $i => $key ) {
			$record = self::find( (string) $key );
			if ( $record && self::matches( $record, $context ) ) {
				$slots[ $i ] = $record;
				if ( $record['key'] !== $key ) {
					$changed = true; // `wp:{ID}` → FAQID.
				}
			} else {
				$slots[ $i ] = null;
				$changed     = true;
			}
		}

		$used_keys      = array();
		$used_questions = array();
		foreach ( $slots as $record ) {
			if ( $record ) {
				$used_keys[]      = $record['key'];
				$used_questions[] = self::normalize( $record['question'] );
			}
		}

		foreach ( $slots as $i => $record ) {
			if ( $record ) {
				continue;
			}
			$replacement = self::pick( $context, 1, $used_keys, $used_questions );
			if ( $replacement ) {
				$slots[ $i ]      = $replacement[0];
				$used_keys[]      = $replacement[0]['key'];
				$used_questions[] = self::normalize( $replacement[0]['question'] );
			}
		}

		$records = array_values( array_filter( $slots ) );

		if ( $changed ) {
			self::save_assignment( $page_key, array_column( $records, 'key' ) );
		}

		return $records;
	}

	/**
	 * Saved FAQ keys of a page, or null when it has none yet.
	 *
	 * @param string $page_key Page key.
	 * @return string[]|null
	 */
	public static function load_assignment( string $page_key ): ?array {
		$post_id = self::page_post_id( $page_key );
		if ( $post_id ) {
			$value = get_post_meta( $post_id, self::META_ASSIGNMENT, true );
			return is_array( $value ) && isset( $value['faqs'] ) ? array_map( 'strval', (array) $value['faqs'] ) : null;
		}

		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, must not be cached (race check).
		$row = $wpdb->get_var( $wpdb->prepare( "SELECT faq_keys FROM {$table} WHERE page_key = %s", $page_key ) );
		if ( null === $row ) {
			return null;
		}
		$keys = json_decode( (string) $row, true );

		return is_array( $keys ) ? array_map( 'strval', $keys ) : array();
	}

	/**
	 * Save a page's first set, unless another request already did.
	 *
	 * @param string   $page_key Page key.
	 * @param string[] $keys     FAQ keys, in order.
	 * @return bool True when this call created it.
	 */
	private static function create_assignment( string $page_key, array $keys ): bool {
		$post_id = self::page_post_id( $page_key );
		if ( $post_id ) {
			return (bool) add_post_meta( $post_id, self::META_ASSIGNMENT, self::meta_value( $keys ), true );
		}

		global $wpdb;
		$table = self::table();
		$now   = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; INSERT IGNORE makes the first writer win.
		$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (page_key, faq_keys, page_url, assigned_at, updated_at) VALUES (%s, %s, %s, %s, %s)", $page_key, wp_json_encode( array_values( $keys ) ), self::current_url(), $now, $now ) );

		return 1 === (int) $inserted;
	}

	/**
	 * Overwrite a page's saved set.
	 *
	 * @param string   $page_key Page key.
	 * @param string[] $keys     FAQ keys, in order.
	 * @return void
	 */
	private static function save_assignment( string $page_key, array $keys ): void {
		$post_id = self::page_post_id( $page_key );
		if ( $post_id ) {
			$value             = (array) get_post_meta( $post_id, self::META_ASSIGNMENT, true );
			$new               = self::meta_value( $keys );
			$new['assigned']   = $value['assigned'] ?? $new['assigned'];
			$new['updated_at'] = time();
			update_post_meta( $post_id, self::META_ASSIGNMENT, $new );
			return;
		}

		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			self::table(),
			array(
				'faq_keys'   => wp_json_encode( array_values( $keys ) ),
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'page_key' => $page_key )
		);
	}

	/**
	 * Post meta value for an assignment.
	 *
	 * @param string[] $keys FAQ keys, in order.
	 * @return array
	 */
	private static function meta_value( array $keys ): array {
		return array(
			'faqs'       => array_values( $keys ),
			'assigned'   => time(),
			'updated_at' => time(),
		);
	}

	/**
	 * Post ID of a `post:{ID}` page key, else 0.
	 *
	 * @param string $page_key Page key.
	 * @return int
	 */
	private static function page_post_id( string $page_key ): int {
		return 0 === strpos( $page_key, 'post:' ) ? (int) substr( $page_key, 5 ) : 0;
	}

	/**
	 * URL of the current request (stored for API VDP rows so their page cache can be purged).
	 *
	 * @return string
	 */
	private static function current_url(): string {
		$path = isset( $_SERVER['REQUEST_URI'] ) ? strtok( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '?' ) : '/';

		return home_url( (string) $path );
	}

	/**
	 * Assignment table name.
	 *
	 * @return string
	 */
	private static function table(): string {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Create/upgrade the assignment table when its schema version changes.
	 *
	 * @return void
	 */
	public function maybe_create_table(): void {
		if ( self::DB_VERSION === get_option( self::DB_VERSION_OPTION ) ) {
			return;
		}

		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				page_key varchar(191) NOT NULL,
				faq_keys text NOT NULL,
				page_url varchar(2048) NOT NULL DEFAULT '',
				assigned_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (page_key)
			) {$charset};"
		);

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, true );
	}

	// ── Change tracking & page cache ─────────────────────────────────────────

	/**
	 * A FAQ is about to be deleted, or was trashed or restored. Runs before deletion so the
	 * FAQID can still be read.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function on_post_removed( $post_id ): void {
		if ( self::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		$this->remember_change( (int) $post_id );
		self::flush_index();
	}

	/**
	 * A FAQ was published or unpublished.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 * @return void
	 */
	public function on_status_change( $new_status, $old_status, $post ): void {
		if ( self::POST_TYPE !== $post->post_type || $new_status === $old_status ) {
			return;
		}
		if ( 'publish' === $old_status ) {
			$this->remember_change( (int) $post->ID );
		}
		self::flush_index();
	}

	/**
	 * A FAQ's question or answer was edited: purge the pages showing it.
	 *
	 * Imports re-save every FAQ, so only a real text change counts — otherwise every import
	 * would purge every page that has FAQs.
	 *
	 * @param int      $post_id     Post ID.
	 * @param \WP_Post $post_after  Post after the update.
	 * @param \WP_Post $post_before Post before the update.
	 * @return void
	 */
	public function on_post_updated( $post_id, $post_after, $post_before ): void {
		if ( self::POST_TYPE !== $post_after->post_type ) {
			return;
		}
		if ( $post_after->post_title !== $post_before->post_title || $post_after->post_content !== $post_before->post_content ) {
			$this->remember_change( (int) $post_id );
		}
	}

	/**
	 * A FAQ's field changed (Type, Category, Status, FAQID, …).
	 *
	 * @param int|int[] $meta_id   Meta ID(s).
	 * @param int       $object_id Post ID.
	 * @return void
	 */
	public function on_meta_change( $meta_id, $object_id ): void {
		if ( self::POST_TYPE === get_post_type( (int) $object_id ) ) {
			self::flush_index();
		}
	}

	/**
	 * A FAQ's model terms changed.
	 *
	 * @param int    $object_id Object ID.
	 * @param array  $terms     Terms.
	 * @param array  $tt_ids    Term taxonomy IDs.
	 * @param string $taxonomy  Taxonomy.
	 * @return void
	 */
	public function on_terms_change( $object_id, $terms, $tt_ids, $taxonomy ): void {
		if ( self::MODEL_TAXONOMY === $taxonomy ) {
			self::flush_index();
		}
	}

	/**
	 * Remember a FAQ's keys so the pages showing it are purged at shutdown.
	 *
	 * @param int $post_id FAQ post ID.
	 * @return void
	 */
	private function remember_change( int $post_id ): void {
		self::$changed_keys[] = 'wp:' . $post_id;
		$faq_id               = trim( (string) get_post_meta( $post_id, self::faq_id_meta_key(), true ) );
		if ( '' !== $faq_id ) {
			self::$changed_keys[] = $faq_id;
		}
	}

	/**
	 * Purge the page cache of every page whose saved set holds a changed FAQ, so an edited
	 * answer or a replaced slot is not held back by a cached copy.
	 *
	 * @return void
	 */
	public function purge_changed_pages(): void {
		$keys = array_unique( self::$changed_keys );
		if ( ! $keys ) {
			return;
		}
		self::$changed_keys = array();

		global $wpdb;
		$post_ids = array();
		$urls     = array();

		foreach ( $keys as $key ) {
			$like = '%' . $wpdb->esc_like( '"' . $key . '"' ) . '%';
			// Serialized post meta stores each key as s:N:"key"; — the quoted key is unique enough.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off lookup on change.
			$found    = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s", self::META_ASSIGNMENT, $like ) );
			$post_ids = array_merge( $post_ids, array_map( 'intval', $found ) );

			$table = self::table();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
			$found_urls = $wpdb->get_col( $wpdb->prepare( "SELECT page_url FROM {$table} WHERE faq_keys LIKE %s", $like ) );
			$urls       = array_merge( $urls, array_filter( $found_urls ) );
		}

		$post_ids = array_values( array_unique( $post_ids ) );
		$urls     = array_values( array_unique( $urls ) );

		foreach ( $post_ids as $post_id ) {
			clean_post_cache( $post_id );
			if ( function_exists( 'rocket_clean_post' ) ) {
				rocket_clean_post( $post_id );
			}
		}
		if ( $urls && function_exists( 'rocket_clean_files' ) ) {
			rocket_clean_files( $urls );
		}

		/**
		 * Pages whose FAQs changed — hook a non-WP-Rocket page cache here.
		 *
		 * @param int[]    $post_ids Post-backed pages.
		 * @param string[] $urls     API VDP URLs.
		 */
		do_action( 'shopperexpress_faq_pages_changed', $post_ids, $urls );
	}

	// ── FAQ Hub ──────────────────────────────────────────────────────────────

	/**
	 * Active FAQs for the Hub, in import order.
	 *
	 * @return array[]
	 */
	public static function get_hub_faqs(): array {
		$faqs = array_values(
			array_filter(
				self::get_index(),
				static fn( $record ) => $record['active'] && '' !== trim( $record['question'] ) && '' !== trim( wp_strip_all_tags( $record['answer'] ) )
			)
		);

		return (array) apply_filters( 'shopperexpress_faq_hub_faqs', $faqs );
	}

	/**
	 * Hub categories with counts, in display order.
	 *
	 * @param array[] $faqs Hub FAQs.
	 * @return array<string, int> Category name → count.
	 */
	public static function get_hub_categories( array $faqs ): array {
		$counts = array();
		foreach ( $faqs as $record ) {
			$name            = '' !== $record['category'] ? $record['category'] : __( 'General', 'shopperexpress' );
			$counts[ $name ] = ( $counts[ $name ] ?? 0 ) + 1;
		}

		$ordered = array();
		foreach ( self::CATEGORY_ORDER as $name ) {
			if ( isset( $counts[ $name ] ) ) {
				$ordered[ $name ] = $counts[ $name ];
				unset( $counts[ $name ] );
			}
		}
		uksort( $counts, 'strnatcasecmp' );

		return $ordered + $counts;
	}

	/**
	 * Hub stylesheet and script, on the Hub page only.
	 *
	 * @return void
	 */
	public function enqueue_hub_assets(): void {
		if ( ! is_page_template( self::HUB_TEMPLATE ) ) {
			return;
		}

		wp_enqueue_style(
			'shopperexpress/faq-hub',
			get_theme_file_uri( 'assets/css/faq-hub.css' ),
			array( 'shopperexpress' ),
			shopperexpress_asset_version( 'assets/css/faq-hub.css' )
		);

		wp_enqueue_script(
			'shopperexpress/faq-hub',
			get_theme_file_uri( 'assets/js/faq-hub.js' ),
			array(),
			shopperexpress_asset_version( 'assets/js/faq-hub.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}
}
