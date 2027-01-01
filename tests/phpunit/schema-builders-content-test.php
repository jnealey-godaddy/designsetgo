<?php
/**
 * Schema builder tests — Card and Comparison Table.
 *
 * Driven from markup shaped like card/save.js writes it: the title, subtitle
 * and body are HTML-sourced, so parse_blocks() never puts them in attrs.
 *
 * @package DesignSetGo
 */

/**
 * Card and Comparison Table builder tests.
 *
 * @group schema
 */
class Schema_Builders_Content_Test extends WP_UnitTestCase {

	/**
	 * Load the builders under test.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once DESIGNSETGO_PATH . 'includes/features/schema-builders.php';
		require_once DESIGNSETGO_PATH . 'includes/features/schema-builders-content.php';
	}

	/**
	 * Parse a card the way the saved markup looks.
	 *
	 * @param array  $attrs Block comment attributes.
	 * @param string $title Title HTML ('' to omit the element).
	 * @param string $sub   Subtitle HTML.
	 * @param string $body  Body HTML.
	 * @return array Parsed block.
	 */
	private function card( array $attrs, $title = 'Web Design', $sub = 'Agency', $body = 'We <strong>build</strong> sites.' ) {
		$inner = '';
		if ( '' !== $title ) {
			$inner .= '<h3 class="dsgo-card__title">' . $title . '</h3>';
		}
		if ( '' !== $sub ) {
			$inner .= '<p class="dsgo-card__subtitle">' . $sub . '</p>';
		}
		if ( '' !== $body ) {
			$inner .= '<p class="dsgo-card__body">' . $body . '</p>';
		}

		$markup = '<!-- wp:designsetgo/card ' . wp_json_encode( $attrs ) . ' -->'
			. '<div class="wp-block-designsetgo-card dsgo-card"><div class="dsgo-card__content">' . $inner . '</div></div>'
			. '<!-- /wp:designsetgo/card -->';

		$blocks = parse_blocks( $markup );

		return $blocks[0];
	}

	/**
	 * Parse a comparison table.
	 *
	 * @param array $attrs Block comment attributes.
	 * @return array Parsed block.
	 */
	private function table( array $attrs ) {
		$markup = '<!-- wp:designsetgo/comparison-table ' . wp_json_encode( $attrs ) . ' -->'
			. '<div class="wp-block-designsetgo-comparison-table"></div>'
			. '<!-- /wp:designsetgo/comparison-table -->';

		$blocks = parse_blocks( $markup );

		return $blocks[0];
	}

	/**
	 * Service reads text from the saved markup, not from attrs.
	 */
	public function test_service_reads_title_and_body_from_markup() {
		$block = $this->card( array( 'imageUrl' => 'https://example.com/a.jpg' ) );

		$this->assertArrayNotHasKey( 'title', $block['attrs'] );

		$node = designsetgo_schema_build_card_service( $block );

		$this->assertSame( 'Service', $node['@type'] );
		$this->assertSame( 'Web Design', $node['name'] );
		$this->assertSame( 'We build sites.', $node['description'] );
		$this->assertSame( 'https://example.com/a.jpg', $node['image'] );
	}

	/**
	 * Without a body the subtitle describes the service.
	 */
	public function test_service_falls_back_to_subtitle() {
		$node = designsetgo_schema_build_card_service( $this->card( array(), 'Web Design', 'Fast and cheap', '' ) );

		$this->assertSame( 'Fast and cheap', $node['description'] );
	}

	/**
	 * Person maps the subtitle to jobTitle.
	 */
	public function test_person_maps_subtitle_to_job_title() {
		$node = designsetgo_schema_build_card_person( $this->card( array(), 'Jane Doe', 'Lead Designer', 'Loves type.' ) );

		$this->assertSame( 'Person', $node['@type'] );
		$this->assertSame( 'Jane Doe', $node['name'] );
		$this->assertSame( 'Lead Designer', $node['jobTitle'] );
		$this->assertSame( 'Loves type.', $node['description'] );
	}

	/**
	 * A card with no visible title has nothing valid to emit.
	 */
	public function test_card_without_title_emits_nothing() {
		$this->assertSame( array(), designsetgo_schema_build_card_service( $this->card( array(), '' ) ) );
		$this->assertSame( array(), designsetgo_schema_build_card_person( $this->card( array(), '' ) ) );
	}

	/**
	 * Hidden and bound content is not on the page, or not readable.
	 */
	public function test_hidden_and_bound_fields_are_skipped() {
		$hidden = designsetgo_schema_build_card_service( $this->card( array( 'showTitle' => false ) ) );
		$this->assertSame( array(), $hidden );

		$bound = designsetgo_schema_build_card_service(
			$this->card( array( 'metadata' => array( 'bindings' => array( 'title' => array( 'source' => 'core/post-meta' ) ) ) ) )
		);
		$this->assertSame( array(), $bound );

		$no_body = designsetgo_schema_build_card_service( $this->card( array( 'showBody' => false ), 'Web Design', '', 'Hidden text' ) );
		$this->assertArrayNotHasKey( 'description', $no_body );
	}

	/**
	 * The image is dropped when the card does not show it or it is not http(s).
	 */
	public function test_image_rules() {
		$url = 'https://example.com/a.jpg';

		foreach ( array(
			array( 'layoutPreset' => 'minimal' ),
			array( 'showImage' => false ),
		) as $extra ) {
			$node = designsetgo_schema_build_card_service( $this->card( array_merge( array( 'imageUrl' => $url ), $extra ) ) );
			$this->assertArrayNotHasKey( 'image', $node );
		}

		$node = designsetgo_schema_build_card_service( $this->card( array( 'imageUrl' => 'javascript:alert(1)' ) ) );
		$this->assertArrayNotHasKey( 'image', $node );
	}

	/**
	 * Columns become ordered list items with links.
	 */
	public function test_itemlist_lists_named_columns_with_links() {
		$node = designsetgo_schema_build_comparison_itemlist(
			$this->table(
				array(
					'columns' => array(
						array(
							'name' => 'Basic',
							'link' => 'https://example.com/basic',
						),
						array(
							'name' => '<strong>Pro</strong> &amp; Co',
							'link' => 'javascript:alert(1)',
						),
						array( 'name' => '' ),
					),
				)
			)
		);

		$this->assertSame( 'ItemList', $node['@type'] );
		$this->assertSame( 2, $node['numberOfItems'] );
		$this->assertSame( 1, $node['itemListElement'][0]['position'] );
		$this->assertSame( 'https://example.com/basic', $node['itemListElement'][0]['url'] );
		$this->assertSame( 'Pro & Co', $node['itemListElement'][1]['name'] );
		$this->assertArrayNotHasKey( 'url', $node['itemListElement'][1] );
	}

	/**
	 * Links are omitted when the CTA buttons are hidden.
	 */
	public function test_itemlist_omits_links_when_ctas_hidden() {
		$node = designsetgo_schema_build_comparison_itemlist(
			$this->table(
				array(
					'showCtaButtons' => false,
					'columns'        => array(
						array(
							'name' => 'A',
							'link' => 'https://example.com/a',
						),
						array( 'name' => 'B' ),
					),
				)
			)
		);

		$this->assertArrayNotHasKey( 'url', $node['itemListElement'][0] );
	}

	/**
	 * An untouched table (default columns are not stored) or a single column emits nothing.
	 */
	public function test_itemlist_needs_two_stored_columns() {
		$this->assertSame( array(), designsetgo_schema_build_comparison_itemlist( $this->table( array() ) ) );
		$this->assertSame(
			array(),
			designsetgo_schema_build_comparison_itemlist( $this->table( array( 'columns' => array( array( 'name' => 'Only' ) ) ) ) )
		);
	}

	/**
	 * End to end: only an opted-in block reaches the graph.
	 */
	public function test_collector_requires_opt_in() {
		$output = new \DesignSetGo\SchemaOutput();

		$off = $output->collect( array( $this->card( array() ), $this->table( array( 'columns' => array( array( 'name' => 'A' ), array( 'name' => 'B' ) ) ) ) ) );
		$this->assertSame( array(), $off );

		$on = $output->collect(
			array(
				$this->card( array( 'dsgoSchema' => 'service' ) ),
				$this->table(
					array(
						'dsgoSchema' => 'itemlist',
						'columns'    => array( array( 'name' => 'A' ), array( 'name' => 'B' ) ),
					)
				),
			)
		);
		$this->assertSame( array( 'Service', 'ItemList' ), wp_list_pluck( $on, '@type' ) );

		$wrong = $output->collect( array( $this->card( array( 'dsgoSchema' => 'itemlist' ) ) ) );
		$this->assertSame( array(), $wrong );
	}
}
