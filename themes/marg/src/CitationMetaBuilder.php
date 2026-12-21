<?php
/**
 * Highwire Press citation meta tag builder for Google Scholar, Scopus, and reference managers.
 *
 * Pure, read-only static builder (no hooks, no echoing). Returns an ordered list of
 * `array{name:string, content:string}` pairs so repeated tags (multiple `citation_author`,
 * `citation_issn`, `citation_isbn`) are preserved in exact order.
 *
 * Per Google Scholar's inclusion guidelines, article citation tags are emitted on
 * individual Article pages (and book citation tags on Book pages), and intentionally
 * NOT emitted on Magazine Issue table-of-contents pages.
 *
 * @package TenUpTheme
 */

namespace TenUpTheme;

/**
 * Highwire Press citation meta builder.
 */
final class CitationMetaBuilder {

	/**
	 * Build Highwire Press citation meta tags for a single Article page.
	 *
	 * @param int $post_id Article product ID.
	 * @return array<int, array{name:string, content:string}>
	 */
	public static function for_article( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return array();
		}

		$tags      = array();
		$title     = ProductPresenter::title( $post_id );
		$authors   = ProductPresenter::authors( $post_id );
		$date      = ProductPresenter::publication_date( $post_id );
		$vol_issue = ProductPresenter::volume_issue( $post_id );
		$pages     = ProductPresenter::pages( $post_id );
		$doi       = ProductPresenter::doi( $post_id );
		$issns     = ProductPresenter::issns( $post_id )['all'];
		$url       = ProductPresenter::permalink( $post_id );

		self::push( $tags, 'citation_title', $title );

		foreach ( $authors as $author ) {
			self::push( $tags, 'citation_author', (string) ( $author['name'] ?? '' ) );
		}

		self::push( $tags, 'citation_publication_date', self::scholar_date( $date ) );
		self::push( $tags, 'citation_journal_title', self::journal_title() );
		self::push( $tags, 'citation_journal_abbrev', self::journal_abbrev() );
		self::push( $tags, 'citation_publisher', self::publisher_name() );

		foreach ( $issns as $issn ) {
			self::push( $tags, 'citation_issn', $issn );
		}

		if ( null !== $vol_issue['volume'] ) {
			self::push( $tags, 'citation_volume', (string) $vol_issue['volume'] );
		}
		if ( null !== $vol_issue['issue'] ) {
			self::push( $tags, 'citation_issue', (string) $vol_issue['issue'] );
		}

		if ( null !== $pages['from'] ) {
			self::push( $tags, 'citation_firstpage', (string) $pages['from'] );
		}
		if ( null !== $pages['to'] ) {
			self::push( $tags, 'citation_lastpage', (string) $pages['to'] );
		}

		if ( '' !== $doi['id'] ) {
			self::push( $tags, 'citation_doi', $doi['id'] );
		}

		self::push( $tags, 'citation_abstract_html_url', $url );
		self::push( $tags, 'citation_language', self::language_code() );

		$keywords = self::keywords_string( $post_id );
		if ( '' !== $keywords ) {
			self::push( $tags, 'citation_keywords', $keywords );
		}

		if ( ProductPresenter::is_open_access( $post_id ) ) {
			$pdf_url = SchemaBuilder::public_pdf_url( $post_id );
			if ( '' !== $pdf_url ) {
				self::push( $tags, 'citation_pdf_url', $pdf_url );
			}
		}

		return $tags;
	}

	/**
	 * Build Highwire Press citation meta tags for a single Book page.
	 *
	 * @param int $post_id Book product ID.
	 * @return array<int, array{name:string, content:string}>
	 */
	public static function for_book( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return array();
		}

		$tags  = array();
		$group = function_exists( 'get_field' ) ? get_field( 'book_details', $post_id ) : array();
		$group = is_array( $group ) ? $group : array();

		self::push( $tags, 'citation_title', ProductPresenter::title( $post_id ) );

		$seen_ids = array();
		foreach ( array( 'general_editors', 'editors' ) as $field_key ) {
			$raw_people = $group[ $field_key ] ?? null;
			if ( empty( $raw_people ) ) {
				continue;
			}
			$items = is_array( $raw_people ) ? $raw_people : array( $raw_people );
			foreach ( $items as $item ) {
				$person = $item instanceof \WP_Post ? $item : ( is_numeric( $item ) ? get_post( (int) $item ) : null );
				if ( ! $person instanceof \WP_Post || 'publish' !== $person->post_status || 'person' !== $person->post_type ) {
					continue;
				}
				if ( isset( $seen_ids[ $person->ID ] ) ) {
					continue;
				}
				$seen_ids[ $person->ID ] = true;
				$name                    = html_entity_decode( trim( wp_strip_all_tags( (string) get_the_title( $person ) ) ), ENT_QUOTES, 'UTF-8' );
				self::push( $tags, 'citation_author', $name );
			}
		}

		$raw_date = trim( (string) get_post_meta( $post_id, 'book_details_publication_month_year', true ) );
		self::push( $tags, 'citation_publication_date', self::scholar_date_from_ymd( $raw_date ) );
		self::push( $tags, 'citation_publisher', self::publisher_name() );

		$isbns = array_values(
			array_unique(
				array_filter(
					array(
						trim( (string) ( $group['print_details']['isbn'] ?? '' ) ),
						trim( (string) ( $group['digital_details']['isbn'] ?? '' ) ),
					),
					'strlen'
				)
			)
		);
		foreach ( $isbns as $isbn ) {
			self::push( $tags, 'citation_isbn', $isbn );
		}

		self::push( $tags, 'citation_language', self::language_code() );

		return $tags;
	}

	/**
	 * Format a publication date for Google Scholar (`YYYY/MM` or `YYYY`).
	 *
	 * @param array{ymd?:string, year?:string} $date Result of ProductPresenter::publication_date().
	 * @return string
	 */
	public static function scholar_date( array $date ) {
		$ymd = trim( (string) ( $date['ymd'] ?? '' ) );
		if ( preg_match( '/^(\d{4})(\d{2})\d{2}$/', $ymd, $m ) ) {
			return $m[1] . '/' . $m[2];
		}
		$year = trim( (string) ( $date['year'] ?? '' ) );
		if ( preg_match( '/^\d{4}$/', $year ) ) {
			return $year;
		}
		return '';
	}

	/**
	 * Format an ACF Ymd or year string for Google Scholar (`YYYY/MM` or `YYYY`).
	 *
	 * @param string $raw Raw date value.
	 * @return string
	 */
	private static function scholar_date_from_ymd( $raw ) {
		if ( preg_match( '/^(\d{4})(\d{2})\d{2}$/', $raw, $m ) ) {
			return $m[1] . '/' . $m[2];
		}
		if ( preg_match( '/\b(1[89]\d{2}|20\d{2})\b/', $raw, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * Semicolon-separated list of subjects and product tags for `citation_keywords`.
	 *
	 * @param int $post_id Product ID.
	 * @return string
	 */
	private static function keywords_string( $post_id ) {
		$groups = ProductPresenter::taxonomy_groups( $post_id, 0 );
		$terms  = array();
		foreach ( array( 'subjects', 'keywords' ) as $key ) {
			if ( empty( $groups[ $key ]['terms'] ) ) {
				continue;
			}
			foreach ( $groups[ $key ]['terms'] as $term ) {
				$name = trim( (string) ( $term['name'] ?? '' ) );
				if ( '' !== $name ) {
					$terms[] = $name;
				}
			}
		}
		$terms = array_values( array_unique( $terms ) );
		return implode( '; ', $terms );
	}

	/**
	 * Journal title (filterable).
	 *
	 * @return string
	 */
	private static function journal_title() {
		/**
		 * Filter the `citation_journal_title` value.
		 *
		 * @param string $title Default 'Marg'.
		 */
		return trim( (string) apply_filters( 'tenup_theme_citation_journal_title', 'Marg' ) );
	}

	/**
	 * Journal abbreviation (filterable).
	 *
	 * @return string
	 */
	private static function journal_abbrev() {
		/**
		 * Filter the `citation_journal_abbrev` value.
		 *
		 * @param string $abbrev Default 'Marg'.
		 */
		return trim( (string) apply_filters( 'tenup_theme_citation_journal_abbrev', 'Marg' ) );
	}

	/**
	 * Publisher name (filterable).
	 *
	 * @return string
	 */
	private static function publisher_name() {
		/**
		 * Filter the `citation_publisher` value.
		 *
		 * @param string $publisher Default 'The Marg Foundation'.
		 */
		return trim( (string) apply_filters( 'tenup_theme_citation_publisher', __( 'The Marg Foundation', 'tenup-theme' ) ) );
	}

	/**
	 * Two-letter ISO 639-1 language code (e.g. 'en' from 'en-US').
	 *
	 * @return string
	 */
	private static function language_code() {
		$lang = trim( (string) get_bloginfo( 'language' ) );
		if ( '' === $lang ) {
			return 'en';
		}
		$parts = preg_split( '/[-_]/', $lang );
		return ! empty( $parts[0] ) ? strtolower( $parts[0] ) : 'en';
	}

	/**
	 * Append a meta tag pair if content is non-empty.
	 *
	 * @param array<int, array{name:string, content:string}> $tags    Tag list (by reference).
	 * @param string                                         $name    Meta tag name.
	 * @param string                                         $content Meta tag content.
	 * @return void
	 */
	private static function push( array &$tags, $name, $content ) {
		$content = trim( (string) $content );
		if ( '' !== $content ) {
			$tags[] = array(
				'name'    => $name,
				'content' => $content,
			);
		}
	}
}
