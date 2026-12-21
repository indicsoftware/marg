<?php
/**
 * Schema.org JSON-LD graph builder.
 *
 * Pure, read-only static builder (no hooks, no echoing). Every ACF field is
 * optional: missing values are omitted rather than emitted as empty strings.
 *
 * Implements the Marg scholarly publishing hierarchy:
 *   Organization (The Marg Foundation)
 *     └─ Periodical (Marg)
 *          └─ PublicationVolume (Vol. N)
 *               └─ PublicationIssue (Magazine product)
 *                    └─ ScholarlyArticle (Article product)
 *
 * Plus companion entities (WebSite, Book, Person/ProfilePage, Event,
 * CollectionPage, WebPage, SearchResultsPage, BreadcrumbList).
 *
 * @package TenUpTheme
 */

namespace TenUpTheme;

/**
 * Schema.org JSON-LD builder.
 */
final class SchemaBuilder {

	/**
	 * Schema.org JSON-LD context URI.
	 *
	 * @var string
	 */
	const CONTEXT = 'https://schema.org';

	/**
	 * Default Open Access license URL (CC BY 4.0).
	 *
	 * @var string
	 */
	const DEFAULT_OA_LICENSE = 'https://creativecommons.org/licenses/by/4.0/';

	/* ---------------------------------------------------------------------
	 * Canonical @id builders
	 * ------------------------------------------------------------------- */

	/**
	 * Normalized site home URL (trailing-slashed).
	 *
	 * @return string
	 */
	public static function home_url() {
		return trailingslashit( (string) home_url( '/' ) );
	}

	/**
	 * Normalized magazine archive URL (trailing-slashed).
	 *
	 * @return string
	 */
	public static function archive_url() {
		$url = class_exists( __NAMESPACE__ . '\\ProductTemplates' )
			? (string) ProductTemplates::archive_url()
			: self::home_url();
		return '' !== $url ? trailingslashit( $url ) : self::home_url();
	}

	/**
	 * Canonical @id for the publisher Organization.
	 *
	 * @return string
	 */
	public static function organization_id() {
		return self::home_url() . '#organization';
	}

	/**
	 * Canonical @id for the WebSite.
	 *
	 * @return string
	 */
	public static function website_id() {
		return self::home_url() . '#website';
	}

	/**
	 * Canonical @id for the Marg Periodical (journal).
	 *
	 * @return string
	 */
	public static function periodical_id() {
		return self::archive_url() . '#periodical';
	}

	/**
	 * Canonical @id for a PublicationVolume.
	 *
	 * @param int $volume Positive volume number.
	 * @return string
	 */
	public static function volume_id( $volume ) {
		return self::archive_url() . '#volume-' . (int) $volume;
	}

	/**
	 * Canonical @id for an entity anchored to its permalink.
	 *
	 * @param string $url      Permalink.
	 * @param string $fragment Fragment without leading #.
	 * @return string
	 */
	public static function entity_id( $url, $fragment ) {
		$url = trim( (string) $url );
		return '' !== $url ? $url . '#' . $fragment : '';
	}

	/* ---------------------------------------------------------------------
	 * Top-level document builders
	 * ------------------------------------------------------------------- */

	/**
	 * Wrap a list of graph nodes in a complete Schema.org JSON-LD document.
	 *
	 * Deduplicates nodes by @id (keeping the richer definition when two nodes
	 * share an @id) and removes empty properties.
	 *
	 * @param array<int, array<string, mixed>> $nodes Graph nodes.
	 * @return array<string, mixed>
	 */
	public static function document( array $nodes ) {
		$by_id   = array();
		$ordered = array();

		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) || empty( $node ) ) {
				continue;
			}
			$node = self::clean( $node );
			if ( empty( $node ) ) {
				continue;
			}
			if ( ! empty( $node['@id'] ) && is_string( $node['@id'] ) ) {
				$id = $node['@id'];
				if ( isset( $by_id[ $id ] ) ) {
					if ( count( $node ) > count( $by_id[ $id ] ) ) {
						$by_id[ $id ] = $node;
					}
					continue;
				}
				$by_id[ $id ] = $node;
				$ordered[]    = $id;
			} else {
				$ordered[] = $node;
			}
		}

		$graph = array();
		foreach ( $ordered as $entry ) {
			$graph[] = is_string( $entry ) ? $by_id[ $entry ] : $entry;
		}

		return array(
			'@context' => self::CONTEXT,
			'@graph'   => $graph,
		);
	}

	/**
	 * Base graph nodes present on every public page (Organization + WebSite).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function base_nodes() {
		return array(
			self::organization(),
			self::website(),
		);
	}

	/**
	 * Build the full @graph node list for the Magazine Archive page.
	 *
	 * Reads primed archive rows via ProductPresenter::archive_rows() so zero
	 * extra database queries are executed.
	 *
	 * @param array $posts Main query posts (WP_Post[] or int[]).
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_magazine_archive( array $posts = array() ) {
		$archive_url = self::archive_url();
		$rows        = ProductPresenter::archive_rows( $posts );
		$periodical  = self::periodical( null, $rows );
		$breadcrumb  = self::breadcrumb(
			$archive_url,
			array(
				array(
					'name' => __( 'Archives', 'tenup-theme' ),
					'url'  => $archive_url,
				),
			)
		);
		$webpage     = self::webpage(
			$archive_url,
			self::site_name() . ' — ' . __( 'Archives', 'tenup-theme' ),
			'CollectionPage',
			self::periodical_id(),
			$breadcrumb['@id'] ?? ''
		);

		$nodes   = self::base_nodes();
		$nodes[] = $periodical;
		$nodes[] = $webpage;
		if ( ! empty( $breadcrumb ) ) {
			$nodes[] = $breadcrumb;
		}
		return $nodes;
	}

	/**
	 * Build the full @graph node list for a Magazine Issue page (PublicationIssue).
	 *
	 * @param int $post_id Magazine product ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_magazine( $post_id ) {
		$post_id     = (int) $post_id;
		$url         = ProductPresenter::permalink( $post_id );
		$archive_url = self::archive_url();
		$vol_issue   = ProductPresenter::volume_issue( $post_id );
		$people      = array();

		$issue_node = self::issue( $post_id, true, $people );
		$periodical = self::periodical( $post_id );
		$volume     = null !== $vol_issue['volume'] ? self::volume( $vol_issue['volume'] ) : array();

		$breadcrumb = self::breadcrumb(
			$url,
			array(
				array(
					'name' => __( 'Archives', 'tenup-theme' ),
					'url'  => $archive_url,
				),
				array(
					'name' => $issue_node['name'] ?? ProductPresenter::title( $post_id ),
					'url'  => $url,
				),
			)
		);

		$webpage = self::webpage(
			$url,
			$issue_node['name'] ?? ProductPresenter::title( $post_id ),
			'WebPage',
			$issue_node['@id'] ?? '',
			$breadcrumb['@id'] ?? ''
		);

		$nodes   = self::base_nodes();
		$nodes[] = $periodical;
		if ( ! empty( $volume ) ) {
			$nodes[] = $volume;
		}
		$nodes[] = $issue_node;
		foreach ( $people as $person_node ) {
			$nodes[] = $person_node;
		}
		$nodes[] = $webpage;
		if ( ! empty( $breadcrumb ) ) {
			$nodes[] = $breadcrumb;
		}

		return $nodes;
	}

	/**
	 * Build the full @graph node list for an Article page (ScholarlyArticle).
	 *
	 * Includes the complete 4-level scholarly hierarchy:
	 *   ScholarlyArticle -> PublicationIssue -> PublicationVolume -> Periodical -> Organization.
	 *
	 * @param int $post_id Article product ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_article( $post_id ) {
		$post_id     = (int) $post_id;
		$url         = ProductPresenter::permalink( $post_id );
		$archive_url = self::archive_url();
		$parent_id   = ProductPresenter::parent_magazine_id( $post_id );
		$people      = array();

		$article_node = self::article( $post_id, $people );
		$periodical   = self::periodical( $parent_id > 0 ? $parent_id : null );
		$volume       = array();
		$parent_issue = array();

		$crumb_items = array(
			array(
				'name' => __( 'Archives', 'tenup-theme' ),
				'url'  => $archive_url,
			),
		);

		if ( $parent_id > 0 ) {
			$vol_issue = ProductPresenter::volume_issue( $parent_id );
			if ( null !== $vol_issue['volume'] ) {
				$volume = self::volume( $vol_issue['volume'] );
			}
			$parent_issue  = self::issue( $parent_id, false, $people );
			$crumb_items[] = array(
				'name' => $parent_issue['name'] ?? ProductPresenter::title( $parent_id ),
				'url'  => ProductPresenter::permalink( $parent_id ),
			);
		}

		$crumb_items[] = array(
			'name' => ProductPresenter::title( $post_id ),
			'url'  => $url,
		);

		$breadcrumb = self::breadcrumb( $url, $crumb_items );
		$webpage    = self::webpage(
			$url,
			ProductPresenter::title( $post_id ),
			'WebPage',
			$article_node['@id'] ?? '',
			$breadcrumb['@id'] ?? ''
		);

		$nodes   = self::base_nodes();
		$nodes[] = $periodical;
		if ( ! empty( $volume ) ) {
			$nodes[] = $volume;
		}
		if ( ! empty( $parent_issue ) ) {
			$nodes[] = $parent_issue;
		}
		$nodes[] = $article_node;
		foreach ( $people as $person_node ) {
			$nodes[] = $person_node;
		}
		$nodes[] = $webpage;
		if ( ! empty( $breadcrumb ) ) {
			$nodes[] = $breadcrumb;
		}

		return $nodes;
	}

	/**
	 * Build the full @graph node list for a Book product page.
	 *
	 * @param int $post_id Book product ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_book( $post_id ) {
		$post_id = (int) $post_id;
		$url     = ProductPresenter::permalink( $post_id );
		$people  = array();
		$book    = self::book( $post_id, $people );

		$crumbs = array(
			array(
				'name' => self::site_name(),
				'url'  => self::home_url(),
			),
		);

		$books_slug = ProductCategoryResolver::slug( 'books' );
		$books_link = '' !== $books_slug ? get_term_link( $books_slug, ProductCategoryResolver::TAXONOMY ) : '';
		if ( is_string( $books_link ) && '' !== $books_link ) {
			$crumbs[] = array(
				'name' => __( 'Books', 'tenup-theme' ),
				'url'  => $books_link,
			);
		}
		$crumbs[] = array(
			'name' => ProductPresenter::title( $post_id ),
			'url'  => $url,
		);

		$breadcrumb = self::breadcrumb( $url, $crumbs );
		$webpage    = self::webpage(
			$url,
			ProductPresenter::title( $post_id ),
			'WebPage',
			$book['@id'] ?? '',
			$breadcrumb['@id'] ?? ''
		);

		$nodes   = self::base_nodes();
		$nodes[] = $book;
		foreach ( $people as $person_node ) {
			$nodes[] = $person_node;
		}
		$nodes[] = $webpage;
		if ( ! empty( $breadcrumb ) ) {
			$nodes[] = $breadcrumb;
		}
		return $nodes;
	}

	/**
	 * Build the full @graph node list for a singular Person page (ProfilePage + Person).
	 *
	 * @param int $post_id Person post ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_person( $post_id ) {
		$post_id = (int) $post_id;
		$person  = self::person( $post_id );
		if ( empty( $person ) ) {
			return self::base_nodes();
		}

		$url        = (string) ( $person['url'] ?? '' );
		$breadcrumb = self::breadcrumb(
			$url,
			array(
				array(
					'name' => self::site_name(),
					'url'  => self::home_url(),
				),
				array(
					'name' => (string) ( $person['name'] ?? '' ),
					'url'  => $url,
				),
			)
		);

		$webpage = self::webpage(
			$url,
			(string) ( $person['name'] ?? '' ),
			'ProfilePage',
			(string) ( $person['@id'] ?? '' ),
			$breadcrumb['@id'] ?? ''
		);

		$bio_updated = self::str( self::acf_or_meta( $post_id, 'bio_last_updated_on' ) );
		$modified    = self::iso_datetime_from_string( $bio_updated );
		if ( '' === $modified ) {
			$modified = (string) get_post_modified_time( 'c', true, $post_id );
		}
		if ( '' !== $modified ) {
			$webpage['dateModified'] = $modified;
		}

		$nodes   = self::base_nodes();
		$nodes[] = $person;
		$nodes[] = $webpage;
		if ( ! empty( $breadcrumb ) ) {
			$nodes[] = $breadcrumb;
		}
		return $nodes;
	}

	/**
	 * Build the full @graph node list for a singular Event page.
	 *
	 * @param int $post_id Event post ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_event( $post_id ) {
		$post_id = (int) $post_id;
		$event   = self::event( $post_id );
		if ( empty( $event ) ) {
			return self::base_nodes();
		}

		$url        = (string) ( $event['url'] ?? '' );
		$breadcrumb = self::breadcrumb(
			$url,
			array(
				array(
					'name' => self::site_name(),
					'url'  => self::home_url(),
				),
				array(
					'name' => (string) ( $event['name'] ?? '' ),
					'url'  => $url,
				),
			)
		);

		$webpage = self::webpage(
			$url,
			(string) ( $event['name'] ?? '' ),
			'WebPage',
			(string) ( $event['@id'] ?? '' ),
			$breadcrumb['@id'] ?? ''
		);

		$nodes   = self::base_nodes();
		$nodes[] = $event;
		$nodes[] = $webpage;
		if ( ! empty( $breadcrumb ) ) {
			$nodes[] = $breadcrumb;
		}
		return $nodes;
	}

	/**
	 * Build the full @graph node list for standard pages, archives, or search results.
	 *
	 * @param string $url       Current page canonical URL.
	 * @param string $title     Page title.
	 * @param string $page_type WebPage | CollectionPage | SearchResultsPage.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_generic_page( $url, $title, $page_type = 'WebPage' ) {
		$nodes = self::base_nodes();
		if ( '' !== $url ) {
			$nodes[] = self::webpage( $url, $title, $page_type );
		}
		return $nodes;
	}

	/* ---------------------------------------------------------------------
	 * Individual Schema.org entity builders
	 * ------------------------------------------------------------------- */

	/**
	 * Publisher Organization node (The Marg Foundation).
	 *
	 * @return array<string, mixed>
	 */
	public static function organization() {
		$home     = self::home_url();
		$marg_url = SiteChrome::MARG_ART_URL;
		$same_as  = array();
		if ( untrailingslashit( $home ) !== untrailingslashit( $marg_url ) ) {
			$same_as[] = $marg_url;
		}

		$logo = self::organization_logo();

		$data = array(
			'@type'         => 'Organization',
			'@id'           => self::organization_id(),
			'name'          => __( 'The Marg Foundation', 'tenup-theme' ),
			'alternateName' => 'Marg',
			'url'           => $home,
			'sameAs'        => $same_as,
			'logo'          => $logo,
			'telephone'     => SiteChrome::PHONES,
			'address'       => array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => '3rd Floor, Army & Navy Building, 148 Mahatma Gandhi Road',
				'addressLocality' => 'Mumbai',
				'addressRegion'   => 'Maharashtra',
				'postalCode'      => '400001',
				'addressCountry'  => 'IN',
			),
		);

		/**
		 * Filter the Schema.org Organization (publisher) node.
		 *
		 * @param array<string, mixed> $data Organization properties.
		 */
		$data = (array) apply_filters( 'tenup_theme_schema_publisher', $data );

		return self::clean( $data );
	}

	/**
	 * WebSite node.
	 *
	 * @return array<string, mixed>
	 */
	public static function website() {
		$home = self::home_url();
		return self::clean(
			array(
				'@type'           => 'WebSite',
				'@id'             => self::website_id(),
				'url'             => $home,
				'name'            => self::site_name(),
				'description'     => self::str( get_bloginfo( 'description' ) ),
				'inLanguage'      => self::language(),
				'publisher'       => array( '@id' => self::organization_id() ),
				'potentialAction' => array(
					'@type'       => 'SearchAction',
					'target'      => array(
						'@type'       => 'EntryPoint',
						'urlTemplate' => $home . '?s={search_term_string}',
					),
					'query-input' => 'required name=search_term_string',
				),
			)
		);
	}

	/**
	 * Periodical (Journal) node for Marg.
	 *
	 * @param int|null $context_product_id Optional magazine/article ID so issue-specific ISSN overrides are reflected.
	 * @param array    $archive_rows       Optional archive rows (from ProductPresenter::archive_rows()) for the archive page.
	 * @return array<string, mixed>
	 */
	public static function periodical( $context_product_id = null, array $archive_rows = array() ) {
		$issns = ProductPresenter::issns( $context_product_id )['all'];
		$issn  = count( $issns ) === 1 ? $issns[0] : $issns;

		$data = array(
			'@type'         => 'Periodical',
			'@id'           => self::periodical_id(),
			'name'          => 'Marg',
			'alternateName' => 'Marg: A Magazine of the Arts',
			'url'           => self::archive_url(),
			'issn'          => $issn,
			'inLanguage'    => self::language(),
			'publisher'     => array( '@id' => self::organization_id() ),
		);

		if ( ! empty( $archive_rows ) ) {
			/**
			 * Filter whether the archive Periodical node embeds compact PublicationIssue stubs inside each PublicationVolume.
			 *
			 * @param bool $include_issues Default true.
			 */
			$include_issues = (bool) apply_filters( 'tenup_theme_schema_archive_include_issues', true );
			$volumes        = array();

			foreach ( $archive_rows as $row ) {
				$vol_num = isset( $row['volume'] ) ? (int) $row['volume'] : 0;
				if ( $vol_num < 1 ) {
					continue;
				}
				if ( ! isset( $volumes[ $vol_num ] ) ) {
					$volumes[ $vol_num ] = self::volume( $vol_num );
				}
				if ( $include_issues && ! empty( $row['url'] ) ) {
					$issue_name = '' !== (string) ( $row['title'] ?? '' )
						? (string) $row['title']
						: self::fallback_issue_name( $vol_num, isset( $row['issue'] ) ? (int) $row['issue'] : null );

					$issue_stub = self::clean(
						array(
							'@type'         => 'PublicationIssue',
							'@id'           => self::entity_id( (string) $row['url'], 'issue' ),
							'name'          => $issue_name,
							'issueNumber'   => isset( $row['issue'] ) && (int) $row['issue'] > 0 ? (int) $row['issue'] : null,
							'url'           => (string) $row['url'],
							'datePublished' => self::archive_row_iso_date( $row ),
						)
					);

					if ( ! isset( $volumes[ $vol_num ]['hasPart'] ) ) {
						$volumes[ $vol_num ]['hasPart'] = array();
					}
					$volumes[ $vol_num ]['hasPart'][] = $issue_stub;
				}
			}

			if ( ! empty( $volumes ) ) {
				$data['hasPart'] = array_values( $volumes );
			}
		}

		/**
		 * Filter the Schema.org Periodical (journal) node.
		 *
		 * @param array<string, mixed> $data               Periodical properties.
		 * @param int|null             $context_product_id Context product ID, if any.
		 */
		$data = (array) apply_filters( 'tenup_theme_schema_periodical', $data, $context_product_id );

		return self::clean( $data );
	}

	/**
	 * PublicationVolume node.
	 *
	 * @param int $volume Positive volume number.
	 * @return array<string, mixed>
	 */
	public static function volume( $volume ) {
		$volume = (int) $volume;
		if ( $volume < 1 ) {
			return array();
		}

		return array(
			'@type'        => 'PublicationVolume',
			'@id'          => self::volume_id( $volume ),
			'volumeNumber' => $volume,
			/* translators: %d: volume number. */
			'name'         => sprintf( __( 'Marg, Vol. %d', 'tenup-theme' ), $volume ),
			'isPartOf'     => array( '@id' => self::periodical_id() ),
		);
	}

	/**
	 * PublicationIssue node for a Magazine product.
	 *
	 * @param int                                 $post_id      Magazine product ID.
	 * @param bool                                $full         True on single magazine page (includes hasPart articles, offers, taxonomies); false when embedded as parent of an article.
	 * @param array<string, array<string, mixed>> $people_cache Collector for referenced Person nodes, keyed by @id.
	 * @return array<string, mixed>
	 */
	public static function issue( $post_id, $full = true, array &$people_cache = array() ) {
		$post_id     = (int) $post_id;
		$url         = ProductPresenter::permalink( $post_id );
		$vol_issue   = ProductPresenter::volume_issue( $post_id );
		$date        = ProductPresenter::publication_date( $post_id );
		$open_access = ProductPresenter::is_open_access( $post_id );
		$real_name   = ProductPresenter::issue_name( $post_id );
		$name        = '' !== $real_name
			? $real_name
			: self::fallback_issue_name( $vol_issue['volume'], $vol_issue['issue'], ProductPresenter::title( $post_id ) );

		$is_part_of = null !== $vol_issue['volume']
			? array( '@id' => self::volume_id( $vol_issue['volume'] ) )
			: array( '@id' => self::periodical_id() );

		$editor_refs = self::collect_people( ProductPresenter::editors( $post_id )['all'], $people_cache );

		$data = array(
			'@type'               => 'PublicationIssue',
			'@id'                 => self::entity_id( $url, 'issue' ),
			'url'                 => $url,
			'name'                => $name,
			'alternativeHeadline' => ProductPresenter::subtitle( $post_id ),
			'issueNumber'         => $vol_issue['issue'],
			'datePublished'       => self::iso_publication_date( $date ),
			'editor'              => $editor_refs,
			'isPartOf'            => $is_part_of,
			'isAccessibleForFree' => $open_access,
			'license'             => $open_access ? self::oa_license( $post_id ) : '',
			'publisher'           => array( '@id' => self::organization_id() ),
			'inLanguage'          => self::language(),
		);

		$cover = self::image_object( ProductPresenter::cover_id( $post_id ) );
		if ( ! empty( $cover ) ) {
			$data['image'] = $cover;
		}

		$print_length = ProductPresenter::print_length( $post_id );
		if ( null !== $print_length ) {
			/* translators: %d: page count. */
			$data['pagination'] = sprintf( _n( '%d page', '%d pages', $print_length, 'tenup-theme' ), $print_length );
		}

		if ( $full ) {
			$data['mainEntityOfPage'] = array( '@id' => self::entity_id( $url, 'webpage' ) );
			$data['dateModified']     = (string) get_post_modified_time( 'c', true, $post_id );
			$data['description']      = self::magazine_description( $post_id );

			$tax = self::taxonomy_properties( $post_id );
			foreach ( $tax as $prop => $val ) {
				$data[ $prop ] = $val;
			}

			$offers = self::offers( $post_id, $open_access );
			if ( ! empty( $offers ) ) {
				$data['offers'] = $offers;
			}

			$articles = ProductPresenter::issue_articles( $post_id );
			if ( ! empty( $articles ) ) {
				$parts = array();
				foreach ( $articles as $row ) {
					$row_authors = self::collect_people( $row['authors_list'] ?? array(), $people_cache );
					$parts[]     = self::clean(
						array(
							'@type'     => 'ScholarlyArticle',
							'@id'       => self::entity_id( (string) ( $row['url'] ?? '' ), 'article' ),
							'headline'  => (string) ( $row['title'] ?? '' ),
							'url'       => (string) ( $row['url'] ?? '' ),
							'author'    => $row_authors,
							'pageStart' => $row['from'] ?? null,
							'pageEnd'   => $row['to'] ?? null,
						)
					);
				}
				$data['hasPart'] = $parts;
			}
		}

		return self::clean( $data );
	}

	/**
	 * ScholarlyArticle node for an Article product.
	 *
	 * @param int                                 $post_id      Article product ID.
	 * @param array<string, array<string, mixed>> $people_cache Collector for referenced Person nodes, keyed by @id.
	 * @return array<string, mixed>
	 */
	public static function article( $post_id, array &$people_cache = array() ) {
		$post_id     = (int) $post_id;
		$url         = ProductPresenter::permalink( $post_id );
		$title       = ProductPresenter::title( $post_id );
		$open_access = ProductPresenter::is_open_access( $post_id );
		$pages       = ProductPresenter::pages( $post_id );
		$doi         = ProductPresenter::doi( $post_id );
		$date        = ProductPresenter::publication_date( $post_id );
		$abstract    = self::plain_text_content( $post_id );
		$parent_id   = ProductPresenter::parent_magazine_id( $post_id );
		$author_refs = self::collect_people( ProductPresenter::authors( $post_id ), $people_cache );

		$is_part_of = $parent_id > 0
			? array( '@id' => self::entity_id( ProductPresenter::permalink( $parent_id ), 'issue' ) )
			: array( '@id' => self::periodical_id() );

		$image_id = ProductPresenter::image_id( $post_id );
		if ( ! $image_id ) {
			$image_id = ProductPresenter::cover_id( $post_id );
		}

		$data = array(
			'@type'               => 'ScholarlyArticle',
			'@id'                 => self::entity_id( $url, 'article' ),
			'url'                 => $url,
			'mainEntityOfPage'    => array( '@id' => self::entity_id( $url, 'webpage' ) ),
			'headline'            => $title,
			'name'                => $title,
			'abstract'            => $abstract,
			'description'         => $abstract,
			'author'              => $author_refs,
			'datePublished'       => self::iso_publication_date( $date ),
			'dateModified'        => (string) get_post_modified_time( 'c', true, $post_id ),
			'pageStart'           => $pages['from'],
			'pageEnd'             => $pages['to'],
			'pagination'          => $pages['range'],
			'isPartOf'            => $is_part_of,
			'image'               => self::image_object( $image_id ),
			'isAccessibleForFree' => $open_access,
			'license'             => $open_access ? self::oa_license( $post_id ) : '',
			'publisher'           => array( '@id' => self::organization_id() ),
			'inLanguage'          => self::language(),
		);

		if ( '' !== $doi['id'] ) {
			$data['identifier'] = array(
				'@type'      => 'PropertyValue',
				'propertyID' => 'DOI',
				'value'      => $doi['id'],
			);
		}
		if ( '' !== $doi['url'] ) {
			$data['sameAs'] = $doi['url'];
		}

		$tax = self::taxonomy_properties( $post_id );
		foreach ( $tax as $prop => $val ) {
			$data[ $prop ] = $val;
		}

		$offers = self::offers( $post_id, $open_access );
		if ( ! empty( $offers ) ) {
			$data['offers'] = count( $offers ) === 1 ? $offers[0] : $offers;
		}

		if ( $open_access ) {
			$pdf_url = self::public_pdf_url( $post_id );
			if ( '' !== $pdf_url ) {
				$data['encoding'] = array(
					'@type'          => 'MediaObject',
					'encodingFormat' => 'application/pdf',
					'contentUrl'     => $pdf_url,
				);
			}
		}

		return self::clean( $data );
	}

	/**
	 * Book node for a Book product (`product_cat: books`).
	 *
	 * Emitted alongside WooCommerce's default Product JSON-LD with a distinct
	 * `#book` @id so both scholarly Book metadata and e-commerce Product data
	 * validate cleanly.
	 *
	 * @param int                                 $post_id      Book product ID.
	 * @param array<string, array<string, mixed>> $people_cache Collector for referenced Person nodes.
	 * @return array<string, mixed>
	 */
	public static function book( $post_id, array &$people_cache = array() ) {
		$post_id = (int) $post_id;
		$url     = ProductPresenter::permalink( $post_id );
		$group   = self::acf_group( $post_id, 'book_details' );

		$print_isbn   = self::str( $group['print_details']['isbn'] ?? '' );
		$digital_isbn = self::str( $group['digital_details']['isbn'] ?? '' );
		$primary_isbn = '' !== $print_isbn ? $print_isbn : $digital_isbn;

		$raw_date       = self::str( get_post_meta( $post_id, 'book_details_publication_month_year', true ) );
		$date_published = self::iso_date_from_ymd( $raw_date );

		$general_editors = self::resolve_person_posts( $group['general_editors'] ?? null );
		$other_editors   = self::resolve_person_posts( $group['editors'] ?? null );
		$editors_by_id   = array();
		foreach ( array_merge( $general_editors, $other_editors ) as $person_post ) {
			$editors_by_id[ $person_post->ID ] = self::person_summary_from_post( $person_post );
		}
		$editor_refs = self::collect_people( array_values( $editors_by_id ), $people_cache );

		$work_examples = array();
		if ( '' !== $print_isbn ) {
			$work_examples[] = array(
				'@type' => 'Book',
				'name'  => ProductPresenter::title( $post_id ) . ' (' . __( 'Print', 'tenup-theme' ) . ')',
				'isbn'  => $print_isbn,
				'url'   => $url,
			);
		}
		if ( '' !== $digital_isbn ) {
			$work_examples[] = array(
				'@type'      => 'Book',
				'name'       => ProductPresenter::title( $post_id ) . ' (' . __( 'Digital', 'tenup-theme' ) . ')',
				'bookFormat' => 'https://schema.org/EBook',
				'isbn'       => $digital_isbn,
				'url'        => $url,
			);
		}

		$chapters = array();
		if ( ! empty( $group['chapters'] ) && is_array( $group['chapters'] ) ) {
			foreach ( $group['chapters'] as $chapter ) {
				if ( ! is_array( $chapter ) ) {
					continue;
				}
				$ch_title = self::str( $chapter['title'] ?? '' );
				if ( '' === $ch_title ) {
					continue;
				}
				$ch_author_posts = self::resolve_person_posts( $chapter['authors'] ?? null );
				$ch_author_list  = array_map( array( __CLASS__, 'person_summary_from_post' ), $ch_author_posts );
				$ch_author_refs  = self::collect_people( $ch_author_list, $people_cache );

				$chapters[] = self::clean(
					array(
						'@type'       => 'Chapter',
						'name'        => $ch_title,
						'description' => self::str( $chapter['description'] ?? '' ),
						'pagination'  => self::str( $chapter['page_number'] ?? '' ),
						'author'      => $ch_author_refs,
					)
				);
			}
		}

		$data = array(
			'@type'               => 'Book',
			'@id'                 => self::entity_id( $url, 'book' ),
			'url'                 => $url,
			'mainEntityOfPage'    => array( '@id' => self::entity_id( $url, 'webpage' ) ),
			'name'                => ProductPresenter::title( $post_id ),
			'alternativeHeadline' => self::str( $group['subtitle'] ?? '' ),
			'datePublished'       => $date_published,
			'dateModified'        => (string) get_post_modified_time( 'c', true, $post_id ),
			'isbn'                => $primary_isbn,
			'editor'              => $editor_refs,
			'workExample'         => $work_examples,
			'hasPart'             => $chapters,
			'description'         => self::plain_text_content( $post_id ),
			'image'               => self::image_object( ProductPresenter::image_id( $post_id ) ),
			'publisher'           => array( '@id' => self::organization_id() ),
			'inLanguage'          => self::language(),
		);

		$tax = self::taxonomy_properties( $post_id );
		foreach ( $tax as $prop => $val ) {
			$data[ $prop ] = $val;
		}

		return self::clean( $data );
	}

	/**
	 * Person node for a `person` CPT post.
	 *
	 * @param int $person_id Person post ID.
	 * @return array<string, mixed>
	 */
	public static function person( $person_id ) {
		$person_id = (int) $person_id;
		if ( $person_id < 1 ) {
			return array();
		}

		$first = self::str( self::acf_or_meta( $person_id, 'first_name' ) );
		$last  = self::str( self::acf_or_meta( $person_id, 'last_name' ) );
		$name  = trim( wp_strip_all_tags( (string) get_the_title( $person_id ) ) );
		if ( '' === $name ) {
			$name = trim( $first . ' ' . $last );
		} else {
			$name = html_entity_decode( $name, ENT_QUOTES, 'UTF-8' );
		}
		if ( '' === $name ) {
			return array();
		}

		$url         = (string) get_permalink( $person_id );
		$bio         = self::str( self::acf_or_meta( $person_id, 'bio' ) );
		$designation = self::str( self::acf_or_meta( $person_id, 'designation' ) );
		$is_team     = has_term( 'team', 'person-type', $person_id );

		return self::clean(
			array(
				'@type'       => 'Person',
				'@id'         => self::entity_id( $url, 'person' ),
				'name'        => $name,
				'givenName'   => $first,
				'familyName'  => $last,
				'url'         => $url,
				'description' => $bio,
				'jobTitle'    => $is_team ? $designation : '',
				'worksFor'    => $is_team ? array( '@id' => self::organization_id() ) : null,
				'image'       => self::image_object( (int) get_post_thumbnail_id( $person_id ) ),
			)
		);
	}

	/**
	 * Event node for an `event` CPT post.
	 *
	 * @param int $post_id Event post ID.
	 * @return array<string, mixed>
	 */
	public static function event( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return array();
		}

		$url        = (string) get_permalink( $post_id );
		$title      = html_entity_decode( trim( wp_strip_all_tags( (string) get_the_title( $post_id ) ) ), ENT_QUOTES, 'UTF-8' );
		$start_date = self::str( get_post_meta( $post_id, 'start_date', true ) );
		$start_time = self::str( get_post_meta( $post_id, 'start_time', true ) );
		$end_date   = self::str( get_post_meta( $post_id, 'end_date', true ) );
		$end_time   = self::str( get_post_meta( $post_id, 'end_time', true ) );
		$is_online  = (bool) self::acf_or_meta( $post_id, 'online_event' );
		$reg_link   = esc_url_raw( self::str( self::acf_or_meta( $post_id, 'registration_link' ) ) );

		$location = array();
		if ( $is_online ) {
			$location = self::clean(
				array(
					'@type' => 'VirtualLocation',
					'url'   => '' !== $reg_link ? $reg_link : $url,
				)
			);
		} else {
			$address = self::str( self::acf_or_meta( $post_id, 'location_address' ) );
			$map     = self::acf_or_meta( $post_id, 'location' );
			$geo     = array();
			if ( is_array( $map ) && isset( $map['lat'], $map['lng'] ) && is_numeric( $map['lat'] ) && is_numeric( $map['lng'] ) ) {
				$geo = array(
					'@type'     => 'GeoCoordinates',
					'latitude'  => (float) $map['lat'],
					'longitude' => (float) $map['lng'],
				);
				if ( '' === $address && ! empty( $map['address'] ) ) {
					$address = self::str( $map['address'] );
				}
			}
			if ( '' !== $address || ! empty( $geo ) ) {
				$location = self::clean(
					array(
						'@type'   => 'Place',
						'name'    => $address,
						'address' => $address,
						'geo'     => $geo,
					)
				);
			}
		}

		$recorded_in = array();
		if ( (bool) self::acf_or_meta( $post_id, 'is_recording_available' ) ) {
			// Read raw meta so ACF's oembed formatter doesn't turn the URL into an <iframe>.
			$video_url = esc_url_raw( self::str( get_post_meta( $post_id, 'video_recording_link', true ) ) );
			if ( '' !== $video_url ) {
				$recorded_in = array(
					'@type' => 'VideoObject',
					'name'  => $title,
					'url'   => $video_url,
				);
			}
		}

		return self::clean(
			array(
				'@type'               => 'Event',
				'@id'                 => self::entity_id( $url, 'event' ),
				'url'                 => $url,
				'mainEntityOfPage'    => array( '@id' => self::entity_id( $url, 'webpage' ) ),
				'name'                => $title,
				'description'         => self::plain_text_content( $post_id ),
				'image'               => self::image_object( (int) get_post_thumbnail_id( $post_id ) ),
				'startDate'           => self::combine_event_datetime( $start_date, $start_time ),
				'endDate'             => self::combine_event_datetime( '' !== $end_date ? $end_date : $start_date, $end_time ),
				'eventAttendanceMode' => $is_online
					? 'https://schema.org/OnlineEventAttendanceMode'
					: 'https://schema.org/OfflineEventAttendanceMode',
				'location'            => $location,
				'organizer'           => array( '@id' => self::organization_id() ),
				'offers'              => '' !== $reg_link ? array(
					'@type' => 'Offer',
					'url'   => $reg_link,
				) : array(),
				'recordedIn'          => $recorded_in,
			)
		);
	}

	/**
	 * WebPage / CollectionPage / ProfilePage / SearchResultsPage node.
	 *
	 * @param string $url            Page canonical URL.
	 * @param string $name           Page name/title.
	 * @param string $page_type      Schema.org WebPage subtype.
	 * @param string $main_entity_id Optional @id of the page's primary entity.
	 * @param string $breadcrumb_id  Optional @id of the BreadcrumbList node.
	 * @return array<string, mixed>
	 */
	public static function webpage( $url, $name, $page_type = 'WebPage', $main_entity_id = '', $breadcrumb_id = '' ) {
		return self::clean(
			array(
				'@type'      => $page_type,
				'@id'        => self::entity_id( $url, 'webpage' ),
				'url'        => $url,
				'name'       => $name,
				'isPartOf'   => array( '@id' => self::website_id() ),
				'inLanguage' => self::language(),
				'mainEntity' => '' !== $main_entity_id ? array( '@id' => $main_entity_id ) : null,
				'breadcrumb' => '' !== $breadcrumb_id ? array( '@id' => $breadcrumb_id ) : null,
			)
		);
	}

	/**
	 * BreadcrumbList node.
	 *
	 * @param string                                      $url   Current page URL.
	 * @param array<int, array{name:string, url:string}> $items Ordered breadcrumb items.
	 * @return array<string, mixed>
	 */
	public static function breadcrumb( $url, array $items ) {
		$elements = array();
		$pos      = 1;
		foreach ( $items as $item ) {
			$name = self::str( $item['name'] ?? '' );
			if ( '' === $name ) {
				continue;
			}
			$elements[] = self::clean(
				array(
					'@type'    => 'ListItem',
					'position' => $pos++,
					'name'     => $name,
					'item'     => self::str( $item['url'] ?? '' ),
				)
			);
		}
		if ( empty( $elements ) ) {
			return array();
		}

		return self::clean(
			array(
				'@type'           => 'BreadcrumbList',
				'@id'             => self::entity_id( $url, 'breadcrumb' ),
				'itemListElement' => $elements,
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Shared property helpers
	 * ------------------------------------------------------------------- */

	/**
	 * Open Access license URL (filterable).
	 *
	 * @param int $post_id Product ID.
	 * @return string
	 */
	public static function oa_license( $post_id = 0 ) {
		/**
		 * Filter the license URL emitted on Open Access PublicationIssue and ScholarlyArticle nodes.
		 *
		 * @param string $license Default CC BY 4.0 URL.
		 * @param int    $post_id Product ID.
		 */
		return self::str( apply_filters( 'tenup_theme_schema_oa_license', self::DEFAULT_OA_LICENSE, (int) $post_id ) );
	}

	/**
	 * Crawler-accessible PDF URL for Open Access articles (empty by default).
	 *
	 * @param int $post_id Article ID.
	 * @return string
	 */
	public static function public_pdf_url( $post_id ) {
		/**
		 * Filter the publicly crawlable PDF URL for Open Access scholarly metadata
		 * (`encoding.contentUrl` in Schema.org and `citation_pdf_url` in Google Scholar meta tags).
		 *
		 * Returns empty string by default because PDFs are currently served through SecurePDFViewer.
		 *
		 * @param string $url     Default ''.
		 * @param int    $post_id Article product ID.
		 */
		return esc_url_raw( self::str( apply_filters( 'tenup_theme_schema_pdf_url', '', (int) $post_id ) ) );
	}

	/**
	 * Build Schema.org Offer objects for a Magazine or Article product.
	 *
	 * @param int  $post_id     Product ID.
	 * @param bool $open_access Whether the product is Open Access.
	 * @return array<int, array<string, mixed>>
	 */
	private static function offers( $post_id, $open_access ) {
		$url      = ProductPresenter::permalink( $post_id );
		$type     = ProductPresenter::type( $post_id );
		$prices   = ProductPresenter::prices( $post_id );
		$currency = ProductPresenter::currency();
		$offers   = array();

		if ( 'article' === $type ) {
			if ( $open_access ) {
				$offers[] = self::clean(
					array(
						'@type'         => 'Offer',
						'name'          => __( 'Digital copy (Open Access)', 'tenup-theme' ),
						'price'         => '0',
						'priceCurrency' => $currency,
						'availability'  => 'https://schema.org/InStock',
						'url'           => $url,
						'sku'           => self::str( get_post_meta( $post_id, '_sku', true ) ),
						'seller'        => array( '@id' => self::organization_id() ),
					)
				);
				return $offers;
			}

			foreach ( $prices as $entry ) {
				if ( null === $entry['amount'] ) {
					continue;
				}
				$offers[] = self::clean(
					array(
						'@type'         => 'Offer',
						'name'          => __( 'Digital copy', 'tenup-theme' ),
						'price'         => self::format_price( $entry['amount'] ),
						'priceCurrency' => $entry['currency'],
						'availability'  => $entry['purchasable']
							? 'https://schema.org/InStock'
							: 'https://schema.org/OutOfStock',
						'url'           => $url,
						'sku'           => self::str( get_post_meta( $post_id, '_sku', true ) ),
						'seller'        => array( '@id' => self::organization_id() ),
					)
				);
			}
			return $offers;
		}

		if ( 'magazine' === $type ) {
			$group = self::acf_group( $post_id, 'magazine_details' );

			foreach ( $prices as $entry ) {
				$medium = (string) ( $entry['medium'] ?? '' );
				$sku    = self::str( $group[ $medium . '_details' ]['sku'] ?? '' );

				if ( 'digital' === $medium && $open_access ) {
					$offers[] = self::clean(
						array(
							'@type'         => 'Offer',
							'name'          => __( 'Digital copy (Open Access)', 'tenup-theme' ),
							'price'         => '0',
							'priceCurrency' => $entry['currency'] ?: $currency,
							'availability'  => 'https://schema.org/InStock',
							'url'           => $url,
							'sku'           => $sku,
							'seller'        => array( '@id' => self::organization_id() ),
						)
					);
					continue;
				}

				if ( null === $entry['amount'] ) {
					continue;
				}

				$in_stock = ! $entry['out_of_print'] && $entry['purchasable'];
				$offers[] = self::clean(
					array(
						'@type'         => 'Offer',
						'name'          => 'print' === $medium ? __( 'Print copy', 'tenup-theme' ) : __( 'Digital copy', 'tenup-theme' ),
						'price'         => self::format_price( $entry['amount'] ),
						'priceCurrency' => $entry['currency'],
						'availability'  => $in_stock
							? 'https://schema.org/InStock'
							: 'https://schema.org/OutOfStock',
						'url'           => $url,
						'sku'           => $sku,
						'seller'        => array( '@id' => self::organization_id() ),
					)
				);
			}
		}

		return $offers;
	}

	/**
	 * Map product taxonomies (subject, geographic-area, time-period, product_tag)
	 * to Schema.org properties (about, spatialCoverage, temporalCoverage, keywords).
	 *
	 * @param int $post_id Product ID.
	 * @return array<string, mixed>
	 */
	private static function taxonomy_properties( $post_id ) {
		$groups = ProductPresenter::taxonomy_groups( $post_id, 0 );
		$out    = array();

		if ( ! empty( $groups['subjects']['terms'] ) ) {
			$out['about'] = array_map(
				static function ( $term ) {
					return self::clean(
						array(
							'@type' => 'DefinedTerm',
							'name'  => $term['name'],
							'url'   => $term['url'],
						)
					);
				},
				$groups['subjects']['terms']
			);
		}

		if ( ! empty( $groups['geography']['terms'] ) ) {
			$out['spatialCoverage'] = array_map(
				static function ( $term ) {
					return self::clean(
						array(
							'@type' => 'Place',
							'name'  => $term['name'],
							'url'   => $term['url'],
						)
					);
				},
				$groups['geography']['terms']
			);
		}

		if ( ! empty( $groups['time_periods']['terms'] ) ) {
			$out['temporalCoverage'] = array_values(
				array_map(
					static function ( $term ) {
						return $term['name'];
					},
					$groups['time_periods']['terms']
				)
			);
		}

		if ( ! empty( $groups['keywords']['terms'] ) ) {
			$out['keywords'] = array_values(
				array_map(
					static function ( $term ) {
						return $term['name'];
					},
					$groups['keywords']['terms']
				)
			);
		}

		return $out;
	}

	/**
	 * Collect Person @id references and populate full Person nodes in $people_cache.
	 *
	 * @param array<int, array{id:int,name:string,url:string,bio?:string}> $people       Person view-models.
	 * @param array<string, array<string, mixed>>                          $people_cache Collector keyed by @id.
	 * @return array<int, array<string, mixed>>
	 */
	private static function collect_people( array $people, array &$people_cache ) {
		$refs = array();
		foreach ( $people as $entry ) {
			$person_id = isset( $entry['id'] ) ? (int) $entry['id'] : 0;
			$node      = $person_id > 0 ? self::person( $person_id ) : array();
			if ( empty( $node ) ) {
				$name = self::str( $entry['name'] ?? '' );
				if ( '' === $name ) {
					continue;
				}
				$refs[] = self::clean(
					array(
						'@type' => 'Person',
						'name'  => $name,
						'url'   => self::str( $entry['url'] ?? '' ),
					)
				);
				continue;
			}

			if ( ! empty( $node['@id'] ) ) {
				$people_cache[ $node['@id'] ] = $node;
				$refs[]                       = array( '@id' => $node['@id'] );
			} else {
				$refs[] = $node;
			}
		}
		return $refs;
	}

	/**
	 * Build an ImageObject from a WordPress attachment ID.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array<string, mixed>
	 */
	public static function image_object( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		if ( $attachment_id < 1 ) {
			return array();
		}

		$src = wp_get_attachment_image_src( $attachment_id, 'full' );
		if ( ! is_array( $src ) || empty( $src[0] ) ) {
			return array();
		}

		return self::clean(
			array(
				'@type'   => 'ImageObject',
				'url'     => (string) $src[0],
				'width'   => ! empty( $src[1] ) ? (int) $src[1] : null,
				'height'  => ! empty( $src[2] ) ? (int) $src[2] : null,
				'caption' => ProductPresenter::caption( $attachment_id ),
			)
		);
	}

	/**
	 * Organization logo ImageObject (raster PNG required by Google Search).
	 *
	 * @return array<string, mixed>
	 */
	private static function organization_logo() {
		$custom_logo_id = (int) get_theme_mod( 'custom_logo', 0 );
		if ( $custom_logo_id > 0 ) {
			$obj = self::image_object( $custom_logo_id );
			if ( ! empty( $obj ) ) {
				return $obj;
			}
		}

		$site_icon_id = (int) get_option( 'site_icon', 0 );
		if ( $site_icon_id > 0 ) {
			$obj = self::image_object( $site_icon_id );
			if ( ! empty( $obj ) ) {
				return $obj;
			}
		}

		$fallback_url = trailingslashit( (string) get_template_directory_uri() ) . 'assets/images/icon-512.png';
		return array(
			'@type'  => 'ImageObject',
			'url'    => $fallback_url,
			'width'  => 512,
			'height' => 512,
		);
	}

	/**
	 * Format an ISO 8601 date from ProductPresenter::publication_date().
	 *
	 * Uses YYYY-MM when start_date (month+year) exists, else YYYY when a 4-digit year exists.
	 * Never falls back to WordPress post_date to avoid misdating archival items.
	 *
	 * @param array{ymd?:string, year?:string} $date Publication date array.
	 * @return string
	 */
	public static function iso_publication_date( array $date ) {
		$ymd = self::str( $date['ymd'] ?? '' );
		if ( preg_match( '/^(\d{4})(\d{2})\d{2}$/', $ymd, $m ) ) {
			return $m[1] . '-' . $m[2];
		}
		$year = self::str( $date['year'] ?? '' );
		if ( preg_match( '/^\d{4}$/', $year ) ) {
			return $year;
		}
		return '';
	}

	/**
	 * Format an ISO 8601 date for a magazine archive row without extra ACF calls.
	 *
	 * @param array $row Archive row from ProductPresenter::archive_row().
	 * @return string
	 */
	private static function archive_row_iso_date( array $row ) {
		$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
		if ( $id > 0 && ! empty( $row['has_date'] ) ) {
			$ymd = self::str( get_post_meta( $id, 'magazine_details_publication_month_year_start_date', true ) );
			$iso = self::iso_date_from_ymd( $ymd );
			if ( '' !== $iso ) {
				return $iso;
			}
		}
		$year = self::str( $row['year'] ?? '' );
		return preg_match( '/^\d{4}$/', $year ) ? $year : '';
	}

	/**
	 * Convert an ACF Ymd date string to YYYY-MM.
	 *
	 * @param string $ymd Raw ACF date string.
	 * @return string
	 */
	private static function iso_date_from_ymd( $ymd ) {
		if ( preg_match( '/^(\d{4})(\d{2})\d{2}$/', $ymd, $m ) ) {
			return $m[1] . '-' . $m[2];
		}
		if ( preg_match( '/\b(1[89]\d{2}|20\d{2})\b/', $ymd, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * Combine raw ACF event date (Ymd) and optional time (H:i:s / g:i a) into ISO 8601.
	 *
	 * @param string $date_raw Raw date meta (Ymd).
	 * @param string $time_raw Raw time meta.
	 * @return string
	 */
	private static function combine_event_datetime( $date_raw, $time_raw ) {
		if ( ! preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $date_raw, $m ) ) {
			return '';
		}
		$iso_date = $m[1] . '-' . $m[2] . '-' . $m[3];
		if ( '' === $time_raw ) {
			return $iso_date;
		}

		$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'Asia/Kolkata' );
		foreach ( array( 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d g:i a', 'Y-m-d g:ia' ) as $format ) {
			$dt = \DateTimeImmutable::createFromFormat( '!' . $format, $iso_date . ' ' . $time_raw, $tz );
			if ( false !== $dt ) {
				return $dt->format( 'c' );
			}
		}
		return $iso_date;
	}

	/**
	 * Convert a stored Y-m-d H:i:s string into ISO 8601 using the site timezone.
	 *
	 * @param string $value Datetime string.
	 * @return string
	 */
	private static function iso_datetime_from_string( $value ) {
		if ( '' === $value ) {
			return '';
		}
		$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
		$dt = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, $tz );
		return false !== $dt ? $dt->format( 'c' ) : '';
	}

	/**
	 * Magazine description, respecting the theme's `tenup_theme_magazine_show_description` hygiene flag.
	 *
	 * Prefers post_excerpt, then open_access_featured_text, and only falls back to
	 * post_content when the description display filter is enabled.
	 *
	 * @param int $post_id Magazine ID.
	 * @return string
	 */
	private static function magazine_description( $post_id ) {
		$excerpt = self::clean_text( (string) get_post_field( 'post_excerpt', $post_id ) );
		if ( '' !== $excerpt ) {
			return $excerpt;
		}
		$annotation = self::str( get_post_meta( $post_id, 'magazine_details_open_access_featured_text', true ) );
		if ( '' !== $annotation ) {
			return $annotation;
		}
		if ( apply_filters( 'tenup_theme_magazine_show_description', false, $post_id ) ) {
			return self::plain_text_content( $post_id );
		}
		return '';
	}

	/**
	 * Plain-text version of post_content (with excerpt fallback).
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private static function plain_text_content( $post_id ) {
		$content = self::clean_text( (string) get_post_field( 'post_content', $post_id ) );
		if ( '' !== $content ) {
			return $content;
		}
		return self::clean_text( (string) get_post_field( 'post_excerpt', $post_id ) );
	}

	/**
	 * Strip tags, decode entities, and collapse whitespace to plain text.
	 *
	 * @param string $html Raw HTML or text.
	 * @return string
	 */
	private static function clean_text( $html ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( '/\s+/u', ' ', $text );
		return trim( (string) $text );
	}

	/**
	 * Fallback issue name when an issue has a placeholder or empty title.
	 *
	 * @param int|null $volume   Volume number.
	 * @param int|null $issue    Issue number.
	 * @param string   $fallback Final fallback title.
	 * @return string
	 */
	private static function fallback_issue_name( $volume, $issue, $fallback = '' ) {
		$parts = array();
		if ( null !== $volume && $volume > 0 ) {
			/* translators: %d: volume number. */
			$parts[] = sprintf( __( 'Vol. %d', 'tenup-theme' ), $volume );
		}
		if ( null !== $issue && $issue > 0 ) {
			/* translators: %d: issue number. */
			$parts[] = sprintf( __( 'No. %d', 'tenup-theme' ), $issue );
		}
		if ( ! empty( $parts ) ) {
			return 'Marg, ' . implode( ' ', $parts );
		}
		return '' !== $fallback ? $fallback : 'Marg';
	}

	/**
	 * Format a numeric price as an unlocalized decimal string (e.g. "500", "20.5").
	 *
	 * @param float|int $amount Price amount.
	 * @return string
	 */
	private static function format_price( $amount ) {
		$formatted = number_format( (float) $amount, 2, '.', '' );
		return rtrim( rtrim( $formatted, '0' ), '.' );
	}

	/**
	 * Site display name with fallback.
	 *
	 * @return string
	 */
	private static function site_name() {
		$name = self::str( html_entity_decode( wp_strip_all_tags( (string) get_bloginfo( 'name' ) ), ENT_QUOTES, 'UTF-8' ) );
		return '' !== $name ? $name : 'Marg';
	}

	/**
	 * Site BCP-47 language tag.
	 *
	 * @return string
	 */
	private static function language() {
		$lang = self::str( (string) get_bloginfo( 'language' ) );
		return '' !== $lang ? $lang : 'en';
	}

	/**
	 * Read an ACF field if available, falling back to post meta.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $name    Field/meta name.
	 * @return mixed
	 */
	private static function acf_or_meta( $post_id, $name ) {
		if ( function_exists( 'get_field' ) ) {
			$val = get_field( $name, $post_id );
			if ( null !== $val && false !== $val && '' !== $val ) {
				return $val;
			}
		}
		return get_post_meta( $post_id, $name, true );
	}

	/**
	 * Read an ACF group field safely as an array.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $name    Group field name.
	 * @return array<string, mixed>
	 */
	private static function acf_group( $post_id, $name ) {
		if ( ! function_exists( 'get_field' ) || $post_id < 1 ) {
			return array();
		}
		$val = get_field( $name, $post_id );
		return is_array( $val ) ? $val : array();
	}

	/**
	 * Resolve a post_object field value (WP_Post, int, or array) to published `person` posts.
	 *
	 * @param mixed $value ACF field value.
	 * @return \WP_Post[]
	 */
	private static function resolve_person_posts( $value ) {
		if ( empty( $value ) ) {
			return array();
		}
		$items = is_array( $value ) ? $value : array( $value );
		$out   = array();
		foreach ( $items as $item ) {
			$post = $item instanceof \WP_Post ? $item : ( is_numeric( $item ) ? get_post( (int) $item ) : null );
			if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || 'person' !== $post->post_type ) {
				continue;
			}
			$out[ $post->ID ] = $post;
		}
		return array_values( $out );
	}

	/**
	 * Convert a Person WP_Post into the summary array expected by collect_people().
	 *
	 * @param \WP_Post $post Person post.
	 * @return array{id:int, name:string, url:string}
	 */
	private static function person_summary_from_post( \WP_Post $post ) {
		return array(
			'id'   => (int) $post->ID,
			'name' => html_entity_decode( trim( wp_strip_all_tags( (string) get_the_title( $post ) ) ), ENT_QUOTES, 'UTF-8' ),
			'url'  => (string) get_permalink( $post ),
		);
	}

	/**
	 * Scalar to trimmed string.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function str( $value ) {
		return is_scalar( $value ) && ! is_bool( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * Remove null, empty-string, and empty-array values while preserving boolean false and integer 0.
	 *
	 * @param array<string, mixed> $data Input array.
	 * @return array<string, mixed>
	 */
	private static function clean( array $data ) {
		$out = array();
		foreach ( $data as $key => $value ) {
			if ( null === $value || '' === $value ) {
				continue;
			}
			if ( is_array( $value ) ) {
				if ( empty( $value ) ) {
					continue;
				}
				// Re-clean associative sub-arrays, preserve lists of cleaned elements.
				if ( array_is_list( $value ) ) {
					$list = array();
					foreach ( $value as $item ) {
						if ( is_array( $item ) ) {
							$cleaned = self::clean( $item );
							if ( ! empty( $cleaned ) ) {
								$list[] = $cleaned;
							}
						} elseif ( null !== $item && '' !== $item ) {
							$list[] = $item;
						}
					}
					if ( ! empty( $list ) ) {
						$out[ $key ] = $list;
					}
				} else {
					$cleaned = self::clean( $value );
					if ( ! empty( $cleaned ) ) {
						$out[ $key ] = $cleaned;
					}
				}
				continue;
			}
			$out[ $key ] = $value;
		}
		return $out;
	}
}
