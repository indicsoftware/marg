<?php
/** Run with: php themes/marg/tests/StructuredDataTest.php */

// Minimal WordPress / WooCommerce / ACF test harness.
class WP_Post {
	public $ID;
	public $post_type;
	public $post_status;
	public $post_title;
	public $post_content;
	public $post_excerpt;

	public function __construct( $data ) {
		foreach ( $data as $k => $v ) {
			$this->$k = $v;
		}
	}
}

class WP_Term {
	public $term_id;
	public $name;
	public $slug;
	public $taxonomy;

	public function __construct( $data ) {
		foreach ( $data as $k => $v ) {
			$this->$k = $v;
		}
	}
}

class WP_Post_Type {
	public $name;
}

class WP_Query {
	public $posts = array();

	public function __construct( $args = array() ) {
		global $mock_issue_articles;
		if ( ! empty( $args['meta_query'] ) && is_array( $mock_issue_articles ) ) {
			$this->posts = $mock_issue_articles;
		}
	}
}

class WC_Product {
	private $id;
	private $type;
	private $purchasable;
	private $in_stock;
	private $children;
	private $attrs;

	public function __construct( $id, $type = 'simple', $purchasable = true, $in_stock = true, $children = array(), $attrs = array() ) {
		$this->id          = $id;
		$this->type        = $type;
		$this->purchasable = $purchasable;
		$this->in_stock    = $in_stock;
		$this->children    = $children;
		$this->attrs       = $attrs;
	}

	public function get_id() { return $this->id; }
	public function is_type( $t ) { return $this->type === $t; }
	public function is_purchasable() { return $this->purchasable; }
	public function is_in_stock() { return $this->in_stock; }
	public function get_children() { return $this->children; }
	public function get_attributes() { return $this->attrs; }
	public function get_attribute( $k ) { return $this->attrs[ $k ] ?? ''; }
	public function add_to_cart_url() { return 'https://marg-art.org/?add-to-cart=' . $this->id; }
}

$mock_posts          = array();
$mock_meta           = array();
$mock_fields         = array();
$mock_options        = array();
$mock_terms          = array();
$mock_products       = array();
$mock_images         = array();
$mock_filters        = array();
$mock_actions        = array();
$mock_issue_articles = array();
$mock_state          = array(
	'home_url'            => 'https://marg-art.org/',
	'is_admin'            => false,
	'is_feed'             => false,
	'is_404'              => false,
	'is_singular'         => false,
	'singular_type'       => '',
	'is_product'          => false,
	'is_search'           => false,
	'is_archive'          => false,
	'is_home'             => false,
	'is_product_category' => '',
	'queried_id'          => 0,
	'password_required'   => false,
);

function add_action( $hook, $cb, $prio = 10, $args = 1 ) {
	global $mock_actions;
	$mock_actions[ $hook ][] = $cb;
}
function add_filter( $hook, $cb, $prio = 10, $args = 1 ) {
	global $mock_filters;
	$mock_filters[ $hook ][] = $cb;
}
function apply_filters( $hook, $value, ...$args ) {
	global $mock_filters;
	if ( empty( $mock_filters[ $hook ] ) ) {
		return $value;
	}
	foreach ( $mock_filters[ $hook ] as $cb ) {
		$value = $cb( $value, ...$args );
	}
	return $value;
}
function __( $text, $domain = '' ) { return $text; }
function _n( $single, $plural, $number, $domain = '' ) { return 1 === (int) $number ? $single : $plural; }
function _n_noop( $single, $plural, $domain = '' ) { return array( $single, $plural ); }
function _x( $text, $ctx, $domain = '' ) { return $text; }
function translate_nooped_plural( $noop, $n, $domain = '' ) { return 1 === (int) $n ? $noop[0] : $noop[1]; }
function trailingslashit( $s ) { return rtrim( (string) $s, '/' ) . '/'; }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/' ); }
function home_url( $path = '' ) { global $mock_state; return rtrim( $mock_state['home_url'], '/' ) . '/' . ltrim( (string) $path, '/' ); }
function get_template_directory_uri() { return 'https://marg-art.org/wp-content/themes/marg'; }
function get_bloginfo( $show = '' ) {
	return array(
		'name'        => 'Marg',
		'description' => 'A Magazine of the Arts',
		'language'    => 'en-US',
	)[ $show ] ?? '';
}
function get_theme_mod( $key, $default = false ) { return $default; }
function get_option( $key, $default = false ) { return $default; }
function wp_strip_all_tags( $text ) { return strip_tags( (string) $text ); }
function esc_attr( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' ); }
function esc_url_raw( $url, $protocols = null ) {
	$url = trim( (string) $url );
	if ( '' === $url || ! preg_match( '#^https?://#i', $url ) ) {
		return '';
	}
	return $url;
}
function wp_json_encode( $data, $flags = 0 ) { return json_encode( $data, $flags ); }
function wp_timezone() { return new DateTimeZone( 'Asia/Kolkata' ); }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, $d ); }
function date_i18n( $format, $ts, $gmt = false ) { return gmdate( $format, $ts ); }
function sanitize_title( $s ) { return strtolower( preg_replace( '/[^a-z0-9]+/i', '-', trim( (string) $s ) ) ); }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function wc_get_cart_url() { return 'https://marg-art.org/cart/'; }
function get_woocommerce_currency() { return 'INR'; }
function wc_get_product( $id ) { global $mock_products; return $mock_products[ (int) $id ] ?? null; }
function get_post( $id ) { global $mock_posts; return $mock_posts[ (int) $id ] ?? null; }
function get_the_ID() { global $mock_state; return $mock_state['queried_id']; }
function get_queried_object_id() { global $mock_state; return $mock_state['queried_id']; }
function get_queried_object() { return null; }
function get_post_type( $id ) { global $mock_posts; return isset( $mock_posts[ (int) $id ] ) ? $mock_posts[ (int) $id ]->post_type : false; }
function get_post_status( $id ) { global $mock_posts; return isset( $mock_posts[ (int) $id ] ) ? $mock_posts[ (int) $id ]->post_status : false; }
function get_the_title( $p ) {
	global $mock_posts;
	$id = $p instanceof WP_Post ? $p->ID : (int) $p;
	return isset( $mock_posts[ $id ] ) ? $mock_posts[ $id ]->post_title : '';
}
function get_post_field( $field, $id ) {
	global $mock_posts;
	return isset( $mock_posts[ (int) $id ] ) ? ( $mock_posts[ (int) $id ]->$field ?? '' ) : '';
}
function get_permalink( $p ) {
	global $mock_posts;
	$id = $p instanceof WP_Post ? $p->ID : (int) $p;
	if ( ! isset( $mock_posts[ $id ] ) ) {
		return '';
	}
	$pt = $mock_posts[ $id ]->post_type;
	return 'https://marg-art.org/' . $pt . '/' . $id . '/';
}
function get_post_modified_time( $d, $gmt, $id ) { return '2026-10-15T10:00:00+00:00'; }
function get_post_meta( $id, $key, $single = true ) {
	global $mock_meta;
	return $mock_meta[ (int) $id ][ $key ] ?? '';
}
function get_field( $name, $id ) {
	global $mock_fields, $mock_options;
	if ( 'option' === $id ) {
		return $mock_options[ $name ] ?? null;
	}
	return $mock_fields[ (int) $id ][ $name ] ?? null;
}
function get_post_thumbnail_id( $id ) { global $mock_meta; return (int) ( $mock_meta[ (int) $id ]['_thumbnail_id'] ?? 0 ); }
function wp_get_attachment_image_src( $id, $size = 'full' ) { global $mock_images; return $mock_images[ (int) $id ] ?? false; }
function wp_get_attachment_caption( $id ) { global $mock_meta; return $mock_meta[ (int) $id ]['_caption'] ?? ''; }
function has_term( $slug, $taxonomy, $post_id ) {
	global $mock_terms;
	foreach ( $mock_terms[ (int) $post_id ][ $taxonomy ] ?? array() as $term ) {
		if ( $term->slug === $slug ) {
			return true;
		}
	}
	return false;
}
function get_the_terms( $post_id, $taxonomy ) {
	global $mock_terms;
	return $mock_terms[ (int) $post_id ][ $taxonomy ] ?? false;
}
function get_term_by( $field, $value, $taxonomy ) {
	return new WP_Term( array( 'term_id' => 99, 'name' => ucfirst( $value ), 'slug' => $value, 'taxonomy' => $taxonomy ) );
}
function get_term_link( $term, $taxonomy = '' ) {
	$slug = $term instanceof WP_Term ? $term->slug : (string) $term;
	$tax  = $term instanceof WP_Term ? $term->taxonomy : (string) $taxonomy;
	return 'https://marg-art.org/' . $tax . '/' . $slug . '/';
}
function taxonomy_exists( $tax ) { return true; }
function is_wp_error( $v ) { return false; }
function update_post_thumbnail_cache( $q ) {}
function get_posts( $args ) { return array(); }
function wp_get_document_title() { return 'Marg'; }
function is_admin() { global $mock_state; return $mock_state['is_admin']; }
function is_feed() { global $mock_state; return $mock_state['is_feed']; }
function is_404() { global $mock_state; return $mock_state['is_404']; }
function is_search() { global $mock_state; return $mock_state['is_search']; }
function is_archive() { global $mock_state; return $mock_state['is_archive']; }
function is_home() { global $mock_state; return $mock_state['is_home']; }
function is_product() { global $mock_state; return $mock_state['is_product']; }
function is_product_category( $slug = '' ) { global $mock_state; return '' !== $slug && $mock_state['is_product_category'] === $slug; }
function is_singular( $type = '' ) {
	global $mock_state;
	if ( ! $mock_state['is_singular'] ) {
		return false;
	}
	return '' === $type || $mock_state['singular_type'] === $type;
}
function post_password_required() { global $mock_state; return $mock_state['password_required']; }

function same( $expected, $actual, $label = '' ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException(
			( '' !== $label ? $label . ': ' : '' )
			. 'Expected ' . var_export( $expected, true )
			. ', got ' . var_export( $actual, true )
		);
	}
}

function find_node_by_type( array $graph, $type ) {
	foreach ( $graph as $node ) {
		if ( ( $node['@type'] ?? '' ) === $type ) {
			return $node;
		}
	}
	return null;
}

require_once dirname( __DIR__ ) . '/src/ProductCategoryResolver.php';
require_once dirname( __DIR__ ) . '/src/ProductTemplates.php';
require_once dirname( __DIR__ ) . '/src/SiteChrome.php';
require_once dirname( __DIR__ ) . '/src/TaxonomyInheritance.php';
require_once dirname( __DIR__ ) . '/src/ProductPresenter.php';
require_once dirname( __DIR__ ) . '/src/SchemaBuilder.php';
require_once dirname( __DIR__ ) . '/src/CitationMetaBuilder.php';
require_once dirname( __DIR__ ) . '/src/StructuredData.php';

use TenUpTheme\CitationMetaBuilder;
use TenUpTheme\ProductPresenter;
use TenUpTheme\SchemaBuilder;
use TenUpTheme\StructuredData;

// ---------------------------------------------------------------------------
// 1. DOI normalization tests
// ---------------------------------------------------------------------------
same(
	array( 'raw' => 'https://doi.org/10.1234/marg.2018.01', 'id' => '10.1234/marg.2018.01', 'url' => 'https://doi.org/10.1234/marg.2018.01' ),
	ProductPresenter::parse_doi( 'https://doi.org/10.1234/marg.2018.01' ),
	'HTTPS doi.org'
);
same(
	array( 'raw' => 'http://dx.doi.org/10.1234/marg.2018.01', 'id' => '10.1234/marg.2018.01', 'url' => 'https://doi.org/10.1234/marg.2018.01' ),
	ProductPresenter::parse_doi( 'http://dx.doi.org/10.1234/marg.2018.01' ),
	'HTTP dx.doi.org'
);
same(
	array( 'raw' => 'doi:10.5555/test-1', 'id' => '10.5555/test-1', 'url' => 'https://doi.org/10.5555/test-1' ),
	ProductPresenter::parse_doi( 'doi:10.5555/test-1' ),
	'doi: prefix'
);
same(
	array( 'raw' => '10.5555/bare', 'id' => '10.5555/bare', 'url' => 'https://doi.org/10.5555/bare' ),
	ProductPresenter::parse_doi( '10.5555/bare' ),
	'bare DOI'
);

// ---------------------------------------------------------------------------
// Fixture setup: Global ISSNs, People, Magazine Issue (Vol 70 No 2), Article, Book, Event
// ---------------------------------------------------------------------------
$mock_options['issn'] = array(
	'print'   => '0972-1444',
	'digital' => '2583-0000',
);

// People: 101 = Author (contributor), 102 = Author 2, 103 = Editor (team)
$mock_posts[101]  = new WP_Post( array( 'ID' => 101, 'post_type' => 'person', 'post_status' => 'publish', 'post_title' => 'Kavita Singh' ) );
$mock_fields[101] = array( 'first_name' => 'Kavita', 'last_name' => 'Singh', 'bio' => 'Art historian in New Delhi.' );
$mock_terms[101]  = array( 'person-type' => array( new WP_Term( array( 'term_id' => 1, 'name' => 'Contributor', 'slug' => 'contributor', 'taxonomy' => 'person-type' ) ) ) );

$mock_posts[102]  = new WP_Post( array( 'ID' => 102, 'post_type' => 'person', 'post_status' => 'publish', 'post_title' => 'Naman Ahuja' ) );
$mock_fields[102] = array( 'first_name' => 'Naman', 'last_name' => 'Ahuja', 'bio' => 'Curator and professor.' );
$mock_terms[102]  = array( 'person-type' => array( new WP_Term( array( 'term_id' => 1, 'name' => 'Contributor', 'slug' => 'contributor', 'taxonomy' => 'person-type' ) ) ) );

$mock_posts[103]  = new WP_Post( array( 'ID' => 103, 'post_type' => 'person', 'post_status' => 'publish', 'post_title' => 'Radhika Sabavala' ) );
$mock_fields[103] = array( 'first_name' => 'Radhika', 'last_name' => 'Sabavala', 'designation' => 'General Editor', 'bio' => 'General Editor at Marg.', 'bio_last_updated_on' => '2026-09-08 14:30:00' );
$mock_terms[103]  = array( 'person-type' => array( new WP_Term( array( 'term_id' => 2, 'name' => 'Team', 'slug' => 'team', 'taxonomy' => 'person-type' ) ) ) );

// Magazine Issue 200 (Paid, Vol. 70 No. 2, Nov 2018, print out-of-print, digital Rs 500)
$mock_posts[200]    = new WP_Post( array( 'ID' => 200, 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => 'Ars Botanica', 'post_content' => '<p>Raw TOC dump hidden by default.</p>', 'post_excerpt' => '' ) );
$mock_terms[200]    = array(
	'product_cat' => array( new WP_Term( array( 'term_id' => 10, 'name' => 'Magazines', 'slug' => 'magazines', 'taxonomy' => 'product_cat' ) ) ),
	'subject'     => array( new WP_Term( array( 'term_id' => 30, 'name' => 'Botanical Art', 'slug' => 'botanical-art', 'taxonomy' => 'subject' ) ) ),
);
$mock_meta[200]     = array(
	'_thumbnail_id'                                    => 500,
	'_sku'                                             => 'margmagv70i2',
	'magazine_details_volume_number'                   => '70',
	'magazine_details_issue_number'                    => '2',
	'magazine_details_publication_month_year_start_date' => '20181101',
	'magazine_details_open_access_featured_text'       => 'Botanical painting across South Asia.',
);
$mock_images[500]   = array( 'https://marg-art.org/wp-content/uploads/ars-botanica.jpg', 1200, 1600 );
$mock_meta[500]     = array( '_caption' => 'Cover illustration.' );
$mock_fields[200]   = array(
	'magazine_details' => array(
		'open_access'   => false,
		'subtitle_mag'  => 'Botanical Art in India',
		'volume_number' => 70,
		'issue_number'  => 2,
		'print_length'  => 124,
		'editors'       => array( $mock_posts[103] ),
		'print_details' => array(
			'sku'               => 'margmagv70i2-PRINT',
			'regular_price_inr' => 1200,
			'out_of_print'      => true,
			'issn'              => '',
		),
		'digital_details' => array(
			'sku'               => 'margmagv70i2-DIGITAL',
			'regular_price_inr' => 500,
			'issn'              => '',
		),
	),
);
$mock_products[200] = new WC_Product( 200, 'variable', true, true, array( 201, 202 ) );
$mock_products[201] = new WC_Product( 201, 'variation', true, false, array(), array( 'pa_medium' => 'print' ) );
$mock_products[202] = new WC_Product( 202, 'variation', true, true, array(), array( 'pa_medium' => 'digital' ) );

// Article 300 (Paid, in Magazine 200, pp. 14-23, 2 authors, DOI)
$mock_posts[300]    = new WP_Post( array( 'ID' => 300, 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => 'Flora &amp; Empire', 'post_content' => '<p>An analysis of <em>Company School</em> botanical folios.</p>' ) );
$mock_terms[300]    = array(
	'product_cat'     => array( new WP_Term( array( 'term_id' => 20, 'name' => 'Articles', 'slug' => 'articles', 'taxonomy' => 'product_cat' ) ) ),
	'subject'         => array( new WP_Term( array( 'term_id' => 30, 'name' => 'Botanical Art', 'slug' => 'botanical-art', 'taxonomy' => 'subject' ) ) ),
	'geographic-area' => array( new WP_Term( array( 'term_id' => 31, 'name' => 'Bengal', 'slug' => 'bengal', 'taxonomy' => 'geographic-area' ) ) ),
	'time-period'     => array( new WP_Term( array( 'term_id' => 32, 'name' => '18th Century', 'slug' => '18th-century', 'taxonomy' => 'time-period' ) ) ),
	'product_tag'     => array( new WP_Term( array( 'term_id' => 33, 'name' => 'Watercolour', 'slug' => 'watercolour', 'taxonomy' => 'product_tag' ) ) ),
);
$mock_meta[300]     = array(
	'_sku'                               => 'ARTICLE-300',
	'article_details_parent_publication' => array( 200 ),
	'article_details_authors'            => array( 101, 102 ),
	'article_details_page_from'          => 14,
	'article_details_page_to'            => 23,
);
$mock_fields[300]   = array(
	'article_details' => array(
		'open_access'        => false,
		'parent_publication' => array( $mock_posts[200] ),
		'doi_link'           => 'https://doi.org/10.5555/marg.70.2.14',
		'page_from'          => 14,
		'page_to'            => 23,
		'authors'            => array( $mock_posts[101], $mock_posts[102] ),
		'product_data'       => array(
			'regular_price_inr' => 250,
		),
	),
);
$mock_products[300] = new WC_Product( 300, 'simple', true, true );
$mock_issue_articles = array( $mock_posts[300] );

// ---------------------------------------------------------------------------
// 2. ScholarlyArticle graph (Paid) & full 4-tier hierarchy
// ---------------------------------------------------------------------------
$article_doc   = SchemaBuilder::document( SchemaBuilder::for_article( 300 ) );
$article_graph = $article_doc['@graph'];

same( 'https://schema.org', $article_doc['@context'], 'Context' );

$org        = find_node_by_type( $article_graph, 'Organization' );
$website    = find_node_by_type( $article_graph, 'WebSite' );
$periodical = find_node_by_type( $article_graph, 'Periodical' );
$volume     = find_node_by_type( $article_graph, 'PublicationVolume' );
$issue      = find_node_by_type( $article_graph, 'PublicationIssue' );
$article    = find_node_by_type( $article_graph, 'ScholarlyArticle' );
$webpage    = find_node_by_type( $article_graph, 'WebPage' );
$crumb      = find_node_by_type( $article_graph, 'BreadcrumbList' );

same( 'The Marg Foundation', $org['name'], 'Org name' );
same( 'https://marg-art.org/#organization', $org['@id'], 'Org @id' );
same( 'https://marg-art.org/wp-content/themes/marg/assets/images/icon-512.png', $org['logo']['url'], 'Org PNG logo fallback' );
same( 'Marg', $periodical['name'], 'Periodical name' );
same( array( '0972-1444', '2583-0000' ), $periodical['issn'], 'Periodical ISSNs' );
same( 70, $volume['volumeNumber'], 'Volume number' );
same( $periodical['@id'], $volume['isPartOf']['@id'], 'Volume -> Periodical' );
same( 2, $issue['issueNumber'], 'Issue number' );
same( $volume['@id'], $issue['isPartOf']['@id'], 'Issue -> Volume' );
same( false, array_key_exists( 'issn', $issue ), 'No issn directly on PublicationIssue' );
same( false, array_key_exists( 'numberOfPages', $issue ), 'No numberOfPages on PublicationIssue' );
same( '124 pages', $issue['pagination'], 'Issue pagination' );

same( 'Flora & Empire', $article['headline'], 'Article headline decoded' );
same( 'An analysis of Company School botanical folios.', $article['abstract'], 'Article abstract plain text' );
same( '2018-11', $article['datePublished'], 'Article datePublished YYYY-MM' );
same( 14, $article['pageStart'], 'pageStart' );
same( 23, $article['pageEnd'], 'pageEnd' );
same( '14–23', $article['pagination'], 'pagination' );
same( 'DOI', $article['identifier']['propertyID'], 'DOI identifier propertyID' );
same( '10.5555/marg.70.2.14', $article['identifier']['value'], 'DOI identifier bare value' );
same( 'https://doi.org/10.5555/marg.70.2.14', $article['sameAs'], 'DOI sameAs' );
same( $issue['@id'], $article['isPartOf']['@id'], 'Article -> Issue' );
same( false, $article['isAccessibleForFree'], 'Paid article isAccessibleForFree=false' );
same( false, array_key_exists( 'license', $article ), 'Paid article has no CC BY license' );
same( '250', $article['offers']['price'], 'Article paid offer price' );
same( 'INR', $article['offers']['priceCurrency'], 'Article offer currency' );
same( 'https://schema.org/InStock', $article['offers']['availability'], 'Article offer availability' );
same( false, array_key_exists( 'encoding', $article ), 'No encoding by default' );
same( 'Botanical Art', $article['about'][0]['name'], 'Subject -> about' );
same( 'Bengal', $article['spatialCoverage'][0]['name'], 'Geography -> spatialCoverage' );
same( array( '18th Century' ), $article['temporalCoverage'], 'Time period -> temporalCoverage' );
same( array( 'Watercolour' ), $article['keywords'], 'Tag -> keywords' );
same( $article['@id'], $webpage['mainEntity']['@id'], 'WebPage -> mainEntity' );
same( 3, count( $crumb['itemListElement'] ), 'Article breadcrumb has 3 items' );

// Verify Person nodes: Contributor must NOT have worksFor; Team editor MUST have worksFor.
$people_by_id = array();
foreach ( $article_graph as $node ) {
	if ( 'Person' === ( $node['@type'] ?? '' ) ) {
		$people_by_id[ $node['name'] ] = $node;
	}
}
same( 'Kavita', $people_by_id['Kavita Singh']['givenName'], 'Author givenName' );
same( false, array_key_exists( 'worksFor', $people_by_id['Kavita Singh'] ), 'Contributor has no worksFor' );
same( 'https://marg-art.org/#organization', $people_by_id['Radhika Sabavala']['worksFor']['@id'], 'Team editor has worksFor' );

// ---------------------------------------------------------------------------
// 3. Google Scholar Highwire Press citation meta tags (Article)
// ---------------------------------------------------------------------------
$citation_tags = CitationMetaBuilder::for_article( 300 );
$by_name       = array();
foreach ( $citation_tags as $tag ) {
	$by_name[ $tag['name'] ][] = $tag['content'];
}
same( array( 'Flora & Empire' ), $by_name['citation_title'], 'citation_title' );
same( array( 'Kavita Singh', 'Naman Ahuja' ), $by_name['citation_author'], 'Repeated citation_author in order' );
same( array( '2018/11' ), $by_name['citation_publication_date'], 'citation_publication_date YYYY/MM' );
same( array( 'Marg' ), $by_name['citation_journal_title'], 'citation_journal_title' );
same( array( 'The Marg Foundation' ), $by_name['citation_publisher'], 'citation_publisher' );
same( array( '0972-1444', '2583-0000' ), $by_name['citation_issn'], 'Repeated citation_issn' );
same( array( '70' ), $by_name['citation_volume'], 'citation_volume' );
same( array( '2' ), $by_name['citation_issue'], 'citation_issue' );
same( array( '14' ), $by_name['citation_firstpage'], 'citation_firstpage' );
same( array( '23' ), $by_name['citation_lastpage'], 'citation_lastpage' );
same( array( '10.5555/marg.70.2.14' ), $by_name['citation_doi'], 'Bare citation_doi' );
same( array( 'en' ), $by_name['citation_language'], 'citation_language' );
same( array( 'Botanical Art; Watercolour' ), $by_name['citation_keywords'], 'citation_keywords' );
same( false, isset( $by_name['citation_pdf_url'] ), 'No citation_pdf_url on paid article' );

// ---------------------------------------------------------------------------
// 4. Magazine Issue page (Full PublicationIssue + Open Access + Placeholder title + Legacy year)
// ---------------------------------------------------------------------------
$mag_doc   = SchemaBuilder::document( SchemaBuilder::for_magazine( 200 ) );
$mag_issue = find_node_by_type( $mag_doc['@graph'], 'PublicationIssue' );
same( 'Botanical painting across South Asia.', $mag_issue['description'], 'Magazine uses OA featured text, not hidden raw TOC post_content' );
same( 1, count( $mag_issue['hasPart'] ), 'Magazine hasPart lists issue articles' );
same( 'https://schema.org/OutOfStock', $mag_issue['offers'][0]['availability'], 'Out-of-print print offer is OutOfStock' );
same( 'https://schema.org/InStock', $mag_issue['offers'][1]['availability'], 'Digital offer is InStock' );

// Open Access magazine (210) with placeholder title and legacy year only (no start_date).
$mock_posts[210]  = new WP_Post( array( 'ID' => 210, 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => 'Volume 12 Number 3' ) );
$mock_terms[210]  = array( 'product_cat' => array( new WP_Term( array( 'term_id' => 10, 'name' => 'Magazines', 'slug' => 'magazines', 'taxonomy' => 'product_cat' ) ) ) );
$mock_meta[210]   = array( 'magazine_details_year' => '1959', 'magazine_details_open_access' => '1' );
$mock_fields[210] = array(
	'magazine_details' => array(
		'open_access'   => true,
		'volume_number' => 12,
		'issue_number'  => 3,
		'year'          => '1959',
	),
);
$mock_issue_articles = array();
ProductPresenter::flush();

$oa_mag_doc   = SchemaBuilder::document( SchemaBuilder::for_magazine( 210 ) );
$oa_mag_issue = find_node_by_type( $oa_mag_doc['@graph'], 'PublicationIssue' );
same( 'Marg, Vol. 12 No. 3', $oa_mag_issue['name'], 'Placeholder issue name falls back to Marg, Vol. 12 No. 3' );
same( '1959', $oa_mag_issue['datePublished'], 'Legacy magazine_details_year fallback' );
same( true, $oa_mag_issue['isAccessibleForFree'], 'OA magazine isAccessibleForFree=true' );
same( false, array_key_exists( 'license', $oa_mag_issue ), 'Free-to-read issue has no default reuse license' );
same( '0', $oa_mag_issue['offers'][0]['price'], 'OA digital offer price 0' );

// Free-to-read article (310) with an undated parent -> must NOT use WP post_date.
$mock_posts[211] = new WP_Post( array( 'ID' => 211, 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => 'Undated issue' ) );
$mock_terms[211] = $mock_terms[210];
$mock_meta[211]  = array( 'magazine_details_open_access' => '1' );
$mock_posts[310]  = new WP_Post( array( 'ID' => 310, 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => 'Open Essay </script><script>alert(1)</script>' ) );
$mock_terms[310]  = array( 'product_cat' => array( new WP_Term( array( 'term_id' => 20, 'name' => 'Articles', 'slug' => 'articles', 'taxonomy' => 'product_cat' ) ) ) );
$mock_meta[310]   = array( 'article_details_parent_publication' => array( 211 ) );
ProductPresenter::flush();

$oa_art_doc  = SchemaBuilder::document( SchemaBuilder::for_article( 310 ) );
$oa_art_node = find_node_by_type( $oa_art_doc['@graph'], 'ScholarlyArticle' );
same( true, $oa_art_node['isAccessibleForFree'], 'OA article isAccessibleForFree=true' );
same( false, array_key_exists( 'license', $oa_art_node ), 'Child article inherits read access, not a reuse license' );
same( false, array_key_exists( 'datePublished', $oa_art_node ), 'Undated article omits datePublished instead of using WP post_date' );
same( false, array_key_exists( 'encoding', $oa_art_node ), 'OA article omits encoding by default' );

// Only the post with confirmed reuse rights receives a license.
$approved_license = 'https://creativecommons.org/licenses/by/4.0/';
$mock_filters['tenup_theme_schema_oa_license'][] = static function ( $license, $id ) use ( $approved_license ) {
	return 211 === $id ? $approved_license : $license;
};
$licensed_issue = find_node_by_type( SchemaBuilder::document( SchemaBuilder::for_magazine( 211 ) )['@graph'], 'PublicationIssue' );
same( $approved_license, $licensed_issue['license'], 'Explicit issue license for the licensed post' );
same( false, array_key_exists( 'license', SchemaBuilder::article( 310 ) ), 'Explicit issue license is not inherited by the child' );
unset( $mock_filters['tenup_theme_schema_oa_license'] );

// Verify JSON_HEX_TAG XSS protection.
$encoded = StructuredData::encode_json_ld( $oa_art_doc );
same( false, str_contains( $encoded, '</script>' ), 'encode_json_ld escapes </script> tags' );

// Verify opt-in filter for public PDF URL works for OA only.
$mock_filters['tenup_theme_schema_pdf_url'][] = static function ( $url, $id ) {
	return 'https://marg-art.org/pdfs/' . $id . '.pdf';
};
$oa_art_with_pdf = SchemaBuilder::article( 310 );
same( 'https://marg-art.org/pdfs/310.pdf', $oa_art_with_pdf['encoding']['contentUrl'], 'Filter enables encoding for OA article' );
$oa_cite_with_pdf = CitationMetaBuilder::for_article( 310 );
$pdf_tags         = array_values( array_filter( $oa_cite_with_pdf, static fn( $t ) => 'citation_pdf_url' === $t['name'] ) );
same( 'https://marg-art.org/pdfs/310.pdf', $pdf_tags[0]['content'], 'Filter enables citation_pdf_url for OA article' );
$paid_art_node = SchemaBuilder::article( 300 );
same( false, array_key_exists( 'encoding', $paid_art_node ), 'Filter never exposes PDF URL on paid article' );
unset( $mock_filters['tenup_theme_schema_pdf_url'] );

// ---------------------------------------------------------------------------
// 5. Magazine Archive page (CollectionPage + Periodical -> PublicationVolume -> PublicationIssue)
// ---------------------------------------------------------------------------
$mock_meta[210]['magazine_details_volume_number'] = '12';
$mock_meta[210]['magazine_details_issue_number']  = '3';
$mock_meta[210]['_sku']                           = 'margmagv12i3';
ProductPresenter::flush();

$archive_doc  = SchemaBuilder::document( SchemaBuilder::for_magazine_archive( array( $mock_posts[210], $mock_posts[200] ) ) );
$archive_page = find_node_by_type( $archive_doc['@graph'], 'CollectionPage' );
$archive_per  = find_node_by_type( $archive_doc['@graph'], 'Periodical' );
same( $archive_per['@id'], $archive_page['mainEntity']['@id'], 'CollectionPage -> Periodical' );
same( 2, count( $archive_per['hasPart'] ), 'Periodical lists 2 volumes' );
same( 12, $archive_per['hasPart'][0]['volumeNumber'], 'First volume is Vol 12' );
same( 70, $archive_per['hasPart'][1]['volumeNumber'], 'Second volume is Vol 70' );
same( 'Ars Botanica', $archive_per['hasPart'][1]['hasPart'][0]['name'], 'Volume 70 embeds Ars Botanica issue stub' );

// ---------------------------------------------------------------------------
// 6. Book, Person (ProfilePage), and Event
// ---------------------------------------------------------------------------
$mock_posts[400]  = new WP_Post( array( 'ID' => 400, 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => 'Sacred Architecture', 'post_content' => '<p>A landmark monograph.</p>' ) );
$mock_terms[400]  = array( 'product_cat' => array( new WP_Term( array( 'term_id' => 40, 'name' => 'Books', 'slug' => 'books', 'taxonomy' => 'product_cat' ) ) ) );
$mock_meta[400]   = array( 'book_details_publication_month_year' => '20240301' );
$mock_fields[400] = array(
	'book_details' => array(
		'subtitle'        => 'Temples of the Deccan',
		'general_editors' => array( $mock_posts[103] ),
		'print_details'   => array( 'isbn' => '978-93-83243-40-1' ),
		'digital_details' => array( 'isbn' => '978-93-83243-41-8' ),
		'chapters'        => array(
			array(
				'title'       => 'Introduction',
				'description' => 'Framing the Deccan.',
				'page_number' => '1–18',
				'authors'     => $mock_posts[101],
			),
		),
	),
);
$mock_products[400] = new WC_Product( 400, 'variable', true, true );
ProductPresenter::flush();

$book_doc  = SchemaBuilder::document( SchemaBuilder::for_book( 400 ) );
$book_node = find_node_by_type( $book_doc['@graph'], 'Book' );
same( '978-93-83243-40-1', $book_node['isbn'], 'Book primary ISBN' );
same( '2024-03', $book_node['datePublished'], 'Book datePublished' );
same( 2, count( $book_node['workExample'] ), 'Book print + digital workExample' );
same( 'https://schema.org/EBook', $book_node['workExample'][1]['bookFormat'], 'Digital bookFormat EBook' );
same( 'Introduction', $book_node['hasPart'][0]['name'], 'Book chapter' );

$book_cite = CitationMetaBuilder::for_book( 400 );
$book_isbns = array_values( array_map( static fn( $t ) => $t['content'], array_filter( $book_cite, static fn( $t ) => 'citation_isbn' === $t['name'] ) ) );
same( array( '978-93-83243-40-1', '978-93-83243-41-8' ), $book_isbns, 'Book citation_isbn tags' );

// Person ProfilePage
$person_doc  = SchemaBuilder::document( SchemaBuilder::for_person( 103 ) );
$profile_pg  = find_node_by_type( $person_doc['@graph'], 'ProfilePage' );
$person_node = find_node_by_type( $person_doc['@graph'], 'Person' );
same( $person_node['@id'], $profile_pg['mainEntity']['@id'], 'ProfilePage -> Person' );
same( '2026-09-08T14:30:00+05:30', $profile_pg['dateModified'], 'ProfilePage dateModified from bio_last_updated_on' );

// Event (Online + Recording)
$mock_posts[600]  = new WP_Post( array( 'ID' => 600, 'post_type' => 'event', 'post_status' => 'publish', 'post_title' => 'Marg Lecture', 'post_content' => 'Online talk on Indian art.' ) );
$mock_meta[600]   = array(
	'start_date'           => '20260908',
	'start_time'           => '18:00:00',
	'end_date'             => '20260908',
	'end_time'             => '19:00:00',
	'video_recording_link' => 'https://www.youtube.com/watch?v=abc123',
);
$mock_fields[600] = array(
	'online_event'           => true,
	'registration_link'      => 'https://marg-art.org/register',
	'is_recording_available' => true,
);
$event_doc  = SchemaBuilder::document( SchemaBuilder::for_event( 600 ) );
$event_node = find_node_by_type( $event_doc['@graph'], 'Event' );
same( '2026-09-08T18:00:00+05:30', $event_node['startDate'], 'Event ISO startDate IST' );
same( 'https://schema.org/OnlineEventAttendanceMode', $event_node['eventAttendanceMode'], 'Online attendance mode' );
same( 'VirtualLocation', $event_node['location']['@type'], 'VirtualLocation' );
same( 'https://www.youtube.com/watch?v=abc123', $event_node['recordedIn']['url'], 'Recording VideoObject URL from raw meta' );

// Offline Event (Place + GeoCoordinates)
$mock_posts[601]  = new WP_Post( array( 'ID' => 601, 'post_type' => 'event', 'post_status' => 'publish', 'post_title' => 'Book Launch in Mumbai', 'post_content' => 'In-person launch.' ) );
$mock_meta[601]   = array(
	'start_date' => '20261010',
	'start_time' => '',
);
$mock_fields[601] = array(
	'online_event'     => false,
	'location_address' => 'CSMVS Museum, Fort, Mumbai',
	'location'         => array( 'lat' => 18.9269, 'lng' => 72.8326 ),
);
$offline_doc  = SchemaBuilder::document( SchemaBuilder::for_event( 601 ) );
$offline_node = find_node_by_type( $offline_doc['@graph'], 'Event' );
same( '2026-10-10', $offline_node['startDate'], 'Offline event date-only ISO startDate' );
same( 'https://schema.org/OfflineEventAttendanceMode', $offline_node['eventAttendanceMode'], 'Offline attendance mode' );
same( 'Place', $offline_node['location']['@type'], 'Offline Place location' );
same( 18.9269, $offline_node['location']['geo']['latitude'], 'Offline GeoCoordinates latitude' );

// ---------------------------------------------------------------------------
// 7. StructuredData hooks: WC suppression, magazine no-citation, password guard, render_head()
// ---------------------------------------------------------------------------
$sd = new StructuredData();
$sd->init();
same( array(), $sd->suppress_wc_product_schema( array( '@type' => 'Product' ), $mock_products[300] ), 'Suppress WC Product JSON-LD on article' );
same( array(), $sd->suppress_wc_product_schema( array( '@type' => 'Product' ), $mock_products[200] ), 'Suppress WC Product JSON-LD on magazine' );
same( array( '@type' => 'Product' ), $sd->suppress_wc_product_schema( array( '@type' => 'Product' ), $mock_products[400] ), 'Preserve WC Product JSON-LD on book' );

// Magazine request produces NO citation meta tags.
$mock_state['is_singular']   = true;
$mock_state['singular_type'] = 'product';
$mock_state['is_product']    = true;
$mock_state['queried_id']    = 200;
same( array(), $sd->build_citation_meta(), 'Magazine issue emits no article citation_* tags' );

// Password-protected article emits base nodes only and no citation tags.
$mock_state['queried_id']        = 300;
$mock_state['password_required'] = true;
$pw_graph                        = $sd->build_graph();
same( 2, count( $pw_graph ), 'Password-protected post emits only Organization + WebSite' );
same( array(), $sd->build_citation_meta(), 'Password-protected post emits no citation tags' );

// Full render_head() HTML output on Article 300.
$mock_state['password_required'] = false;
ob_start();
$sd->render_head();
$head_html = (string) ob_get_clean();
same( true, 1 === preg_match( '#<script type="application/ld\+json">(.*?)</script>#s', $head_html, $json_match ), 'render_head emits JSON-LD script tag' );
$decoded_head = json_decode( $json_match[1], true );
same( 'https://schema.org', $decoded_head['@context'] ?? '', 'Rendered JSON-LD decodes cleanly' );
same( true, str_contains( $head_html, '<meta name="citation_title" content="Flora &amp; Empire" />' ), 'Rendered citation_title is HTML-escaped' );
same( true, str_contains( $head_html, '<meta name="citation_doi" content="10.5555/marg.70.2.14" />' ), 'Rendered bare citation_doi meta tag' );

// 404 skips all structured data output.
$mock_state['is_404'] = true;
ob_start();
$sd->render_head();
same( '', (string) ob_get_clean(), '404 emits no structured data' );
$mock_state['is_404'] = false;

echo "StructuredDataTest: ALL ASSERTIONS PASSED\n";
