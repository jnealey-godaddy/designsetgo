<?php
/**
 * Schema builders — Card and Comparison Table.
 *
 * Pure functions, same contract as schema-builders.php: a parsed block array
 * in, a schema.org array out.
 *
 * WHAT THIS DELIBERATELY DOES NOT DO
 *
 * Neither block can honestly produce a `Product` with an `Offer`. The Card has
 * no price, and the Comparison Table keeps its prices as free-text cells with
 * no currency, so inventing a `price` / `priceCurrency` would publish a claim
 * nobody typed. A Product node without an offer, review or rating is also
 * flagged as incomplete by Google. So:
 *
 * - Card offers `Service` and `Person`, both of which are valid on a name,
 *   a description and an image alone.
 * - Comparison Table offers an `ItemList` of its columns (name and link). A
 *   site that wants Product / Offer markup can build it from this node through
 *   the `designsetgo_schema_nodes` filter, where the price is known.
 *
 * Content that is hidden, or bound to dynamic data, is skipped: structured
 * data has to describe what visitors see, and `parse_blocks()` cannot resolve
 * Block Bindings (see schema-builders-rating.php).
 *
 * @package DesignSetGo
 * @since   2.9.0
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'designsetgo_schema_http_url' ) ) {
	/**
	 * Sanitise a URL for schema output, allowing http(s) only.
	 *
	 * @param mixed $url Raw URL.
	 * @return string Safe URL, or '' when absent or not http(s).
	 */
	function designsetgo_schema_http_url( $url ) {
		if ( ! is_string( $url ) || '' === trim( $url ) ) {
			return '';
		}

		return esc_url_raw( trim( $url ), array( 'http', 'https' ) );
	}
}

if ( ! function_exists( 'designsetgo_schema_card_fields' ) ) {
	/**
	 * Read the visible text and image of a Card from its parsed block.
	 *
	 * The title, subtitle and body are HTML-sourced attributes, so they exist
	 * only in the saved markup, never in `attrs`. Defaults mirror
	 * src/blocks/card/block.json (WordPress omits attributes equal to their
	 * default from the block comment).
	 *
	 * @param array $block Parsed block.
	 * @return array { title, subtitle, body, image } — '' for anything hidden,
	 *               bound or absent.
	 */
	function designsetgo_schema_card_fields( array $block ) {
		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		$html  = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';

		$read = static function ( $attr, $toggle, $class_name ) use ( $attrs, $html ) {
			if ( isset( $attrs['metadata']['bindings'][ $attr ] )
				|| ( array_key_exists( $toggle, $attrs ) && false === $attrs[ $toggle ] ) ) {
				return '';
			}

			return designsetgo_schema_text_from_html( $html, $class_name );
		};

		$layout = isset( $attrs['layoutPreset'] ) ? $attrs['layoutPreset'] : 'standard';
		$image  = '';

		// The minimal layout never renders its image, and showImage hides it.
		if ( 'minimal' !== $layout
			&& ! ( array_key_exists( 'showImage', $attrs ) && false === $attrs['showImage'] )
			&& ! isset( $attrs['metadata']['bindings']['imageUrl'] ) ) {
			$image = designsetgo_schema_http_url( isset( $attrs['imageUrl'] ) ? $attrs['imageUrl'] : '' );
		}

		return array(
			'title'    => $read( 'title', 'showTitle', 'dsgo-card__title' ),
			'subtitle' => $read( 'subtitle', 'showSubtitle', 'dsgo-card__subtitle' ),
			'body'     => $read( 'bodyText', 'showBody', 'dsgo-card__body' ),
			'image'    => $image,
		);
	}
}

if ( ! function_exists( 'designsetgo_schema_build_card_service' ) ) {
	/**
	 * Build a Service node from a Card.
	 *
	 * Emits nothing without a visible title: a Service without a name is not
	 * valid, and there is nothing to describe.
	 *
	 * @param array $block Parsed block.
	 * @return array Schema node, or an empty array to emit nothing.
	 */
	function designsetgo_schema_build_card_service( $block ) {
		$fields = designsetgo_schema_card_fields( (array) $block );

		if ( '' === $fields['title'] ) {
			return array();
		}

		$node = array(
			'@type' => 'Service',
			'name'  => $fields['title'],
		);

		$description = '' !== $fields['body'] ? $fields['body'] : $fields['subtitle'];

		if ( '' !== $description ) {
			$node['description'] = $description;
		}

		if ( '' !== $fields['image'] ) {
			$node['image'] = $fields['image'];
		}

		return $node;
	}
}

if ( ! function_exists( 'designsetgo_schema_build_card_person' ) ) {
	/**
	 * Build a Person node from a Card (a team-member card).
	 *
	 * The subtitle is read as the job title, and the body as the description.
	 *
	 * @param array $block Parsed block.
	 * @return array Schema node, or an empty array to emit nothing.
	 */
	function designsetgo_schema_build_card_person( $block ) {
		$fields = designsetgo_schema_card_fields( (array) $block );

		if ( '' === $fields['title'] ) {
			return array();
		}

		$node = array(
			'@type' => 'Person',
			'name'  => $fields['title'],
		);

		if ( '' !== $fields['subtitle'] ) {
			$node['jobTitle'] = $fields['subtitle'];
		}

		if ( '' !== $fields['body'] ) {
			$node['description'] = $fields['body'];
		}

		if ( '' !== $fields['image'] ) {
			$node['image'] = $fields['image'];
		}

		return $node;
	}
}

if ( ! function_exists( 'designsetgo_schema_build_comparison_itemlist' ) ) {
	/**
	 * Build an ItemList from a Comparison Table's columns.
	 *
	 * One ListItem per named column, in order, with the column's link when it
	 * has an http(s) one. A table with no stored columns (the untouched default
	 * set, which WordPress leaves out of the block comment) emits nothing, as
	 * does a table with fewer than two named columns: a list of one is not a
	 * comparison.
	 *
	 * @param array $block Parsed block.
	 * @return array Schema node, or an empty array to emit nothing.
	 */
	function designsetgo_schema_build_comparison_itemlist( $block ) {
		$block   = (array) $block;
		$columns = isset( $block['attrs']['columns'] ) ? $block['attrs']['columns'] : array();

		if ( ! is_array( $columns ) ) {
			return array();
		}

		$show_links = ! isset( $block['attrs']['showCtaButtons'] ) || false !== $block['attrs']['showCtaButtons'];
		$items      = array();

		foreach ( $columns as $column ) {
			if ( ! is_array( $column ) || ! isset( $column['name'] ) || ! is_string( $column['name'] ) ) {
				continue;
			}

			$name = designsetgo_schema_normalize_text( $column['name'] );

			if ( '' === $name ) {
				continue;
			}

			$item = array(
				'@type'    => 'ListItem',
				'position' => count( $items ) + 1,
				'name'     => $name,
			);

			$url = designsetgo_schema_http_url( isset( $column['link'] ) ? $column['link'] : '' );

			// The link is only on the page while CTA buttons are shown
			// (showCtaButtons defaults to true, so it is usually absent).
			if ( '' !== $url && $show_links ) {
				$item['url'] = $url;
			}

			$items[] = $item;
		}

		if ( count( $items ) < 2 ) {
			return array();
		}

		return array(
			'@type'           => 'ItemList',
			'numberOfItems'   => count( $items ),
			'itemListElement' => $items,
		);
	}
}
