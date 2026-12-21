<?php
/**
 * Structured data and scholarly citation metadata output.
 *
 * Hooks into `wp_head` to emit:
 *  1. A single `<script type="application/ld+json">` `@graph` document built by SchemaBuilder.
 *  2. Highwire Press `<meta name="citation_*">` tags built by CitationMetaBuilder.
 *
 * Also suppresses WooCommerce's generic `@type: Product` JSON-LD on Articles and
 * Magazines (which emit `ScholarlyArticle` / `PublicationIssue` with native offers),
 * while leaving WooCommerce Product structured data intact for Books and Subscription Plans.
 *
 * @package TenUpTheme
 */

namespace TenUpTheme;

/**
 * WordPress hook coordinator for Schema.org JSON-LD and citation meta tags.
 */
class StructuredData {

	/**
	 * Register WordPress and WooCommerce hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'wp_head', array( $this, 'render_head' ), 5 );
		add_filter( 'woocommerce_structured_data_product', array( $this, 'suppress_wc_product_schema' ), 20, 2 );
	}

	/**
	 * Suppress WooCommerce's default Product structured data on Articles and Magazines.
	 *
	 * Books and Subscription Plans keep WooCommerce's Product JSON-LD untouched.
	 *
	 * @param array       $markup  WooCommerce product structured data.
	 * @param \WC_Product $product Product object.
	 * @return array
	 */
	public function suppress_wc_product_schema( $markup, $product ) {
		$type = ProductPresenter::type( $product );
		if ( in_array( $type, array( 'article', 'magazine' ), true ) ) {
			return array();
		}
		return $markup;
	}

	/**
	 * Print JSON-LD and citation meta tags into `<head>`.
	 *
	 * @return void
	 */
	public function render_head() {
		if ( $this->should_skip() ) {
			return;
		}

		$nodes = $this->build_graph();

		/**
		 * Filter the Schema.org `@graph` nodes before document assembly and JSON encoding.
		 *
		 * @param array<int, array<string, mixed>> $nodes Graph nodes for the current request.
		 */
		$nodes = (array) apply_filters( 'tenup_theme_schema_graph', $nodes );

		$document = SchemaBuilder::document( $nodes );
		if ( ! empty( $document['@graph'] ) ) {
			$json = self::encode_json_ld( $document );
			if ( '' !== $json ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with JSON_HEX_TAG.
				echo '<script type="application/ld+json">' . $json . "</script>\n";
			}
		}

		$citation_tags = $this->build_citation_meta();

		/**
		 * Filter the Highwire Press citation `<meta>` tags before output.
		 *
		 * @param array<int, array{name:string, content:string}> $citation_tags Tag list.
		 */
		$citation_tags = (array) apply_filters( 'tenup_theme_citation_meta', $citation_tags );

		foreach ( $citation_tags as $tag ) {
			if ( ! is_array( $tag ) ) {
				continue;
			}
			$name    = trim( (string) ( $tag['name'] ?? '' ) );
			$content = trim( (string) ( $tag['content'] ?? '' ) );
			if ( '' === $name || '' === $content ) {
				continue;
			}
			printf(
				'<meta name="%1$s" content="%2$s" />' . "\n",
				esc_attr( $name ),
				esc_attr( $content )
			);
		}
	}

	/**
	 * Encode a Schema.org document safely for an inline `<script type="application/ld+json">` tag.
	 *
	 * `JSON_HEX_TAG` encodes `<` and `>` as `\u003C` / `\u003E`, preventing any
	 * `</script>` sequence inside titles or abstracts from breaking out of the tag.
	 *
	 * @param array<string, mixed> $document Schema.org document.
	 * @return string
	 */
	public static function encode_json_ld( array $document ) {
		$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG;
		$json  = function_exists( 'wp_json_encode' )
			? wp_json_encode( $document, $flags )
			: json_encode( $document, $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		return is_string( $json ) ? $json : '';
	}

	/**
	 * Determine whether structured data output should be skipped on this request.
	 *
	 * @return bool
	 */
	private function should_skip() {
		if ( is_admin() || is_feed() || is_404() ) {
			return true;
		}
		if ( class_exists( __NAMESPACE__ . '\\MarginaliaLab' ) && MarginaliaLab::is_lab() ) {
			return true;
		}
		return false;
	}

	/**
	 * Resolve the Schema.org `@graph` nodes for the current WordPress request.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function build_graph() {
		if ( is_singular() && post_password_required() ) {
			return SchemaBuilder::base_nodes();
		}

		if ( class_exists( __NAMESPACE__ . '\\ProductTemplates' ) && ProductTemplates::is_magazine_archive() ) {
			global $wp_query;
			$posts = ( $wp_query instanceof \WP_Query && is_array( $wp_query->posts ) ) ? $wp_query->posts : array();
			return SchemaBuilder::for_magazine_archive( $posts );
		}

		if ( ( function_exists( 'is_product' ) && is_product() ) || is_singular( 'product' ) ) {
			$post_id = (int) get_queried_object_id();
			$type    = ProductPresenter::type( $post_id );

			if ( 'article' === $type ) {
				return SchemaBuilder::for_article( $post_id );
			}
			if ( 'magazine' === $type ) {
				return SchemaBuilder::for_magazine( $post_id );
			}
			if ( 'book' === $type ) {
				return SchemaBuilder::for_book( $post_id );
			}

			return SchemaBuilder::for_generic_page(
				ProductPresenter::permalink( $post_id ),
				ProductPresenter::title( $post_id ),
				'WebPage'
			);
		}

		if ( is_singular( 'person' ) ) {
			return SchemaBuilder::for_person( (int) get_queried_object_id() );
		}

		if ( is_singular( 'event' ) ) {
			return SchemaBuilder::for_event( (int) get_queried_object_id() );
		}

		if ( is_search() ) {
			$url = function_exists( 'get_search_link' ) ? (string) get_search_link() : '';
			return SchemaBuilder::for_generic_page(
				$url,
				self::document_title(),
				'SearchResultsPage'
			);
		}

		if ( is_archive() || is_home() ) {
			return SchemaBuilder::for_generic_page(
				self::current_archive_url(),
				self::document_title(),
				'CollectionPage'
			);
		}

		if ( is_singular() ) {
			$post_id = (int) get_queried_object_id();
			$title   = html_entity_decode( trim( wp_strip_all_tags( (string) get_the_title( $post_id ) ) ), ENT_QUOTES, 'UTF-8' );
			return SchemaBuilder::for_generic_page(
				(string) get_permalink( $post_id ),
				'' !== $title ? $title : self::document_title(),
				'WebPage'
			);
		}

		return SchemaBuilder::base_nodes();
	}

	/**
	 * Resolve Highwire Press citation meta tags for the current WordPress request.
	 *
	 * @return array<int, array{name:string, content:string}>
	 */
	public function build_citation_meta() {
		if ( is_singular() && post_password_required() ) {
			return array();
		}

		if ( ( function_exists( 'is_product' ) && is_product() ) || is_singular( 'product' ) ) {
			$post_id = (int) get_queried_object_id();
			$type    = ProductPresenter::type( $post_id );

			if ( 'article' === $type ) {
				return CitationMetaBuilder::for_article( $post_id );
			}
			if ( 'book' === $type ) {
				return CitationMetaBuilder::for_book( $post_id );
			}
		}

		return array();
	}

	/**
	 * Best-effort canonical URL for a generic archive or blog index.
	 *
	 * @return string
	 */
	private static function current_archive_url() {
		$queried = get_queried_object();
		if ( $queried instanceof \WP_Term ) {
			$link = get_term_link( $queried );
			if ( is_string( $link ) ) {
				return $link;
			}
		}
		if ( $queried instanceof \WP_Post_Type ) {
			$link = get_post_type_archive_link( $queried->name );
			if ( is_string( $link ) ) {
				return $link;
			}
		}
		if ( is_home() ) {
			$posts_page = (int) get_option( 'page_for_posts', 0 );
			if ( $posts_page > 0 ) {
				return (string) get_permalink( $posts_page );
			}
			return SchemaBuilder::home_url();
		}
		return '';
	}

	/**
	 * Plain-text document title for generic pages/archives.
	 *
	 * @return string
	 */
	private static function document_title() {
		if ( function_exists( 'wp_get_document_title' ) ) {
			return html_entity_decode( trim( wp_strip_all_tags( (string) wp_get_document_title() ) ), ENT_QUOTES, 'UTF-8' );
		}
		return (string) get_bloginfo( 'name' );
	}
}
