<?php
/**
 * Visitor text must survive the shortcode pass following block rendering.
 *
 * @package DesignSetGo
 */

use DesignSetGo\Blocks\Form_No_JS_Refill;

/**
 * Exercise a real shortcode callback, including alongside authored content.
 */
class DesignSetGo_Literal_Block_Values_Test extends WP_UnitTestCase {

	private $calls = 0;

	public function set_up() {
		parent::set_up();
		add_shortcode(
			'dsgo_literal',
			function () {
				++$this->calls;
				return 'AUTHOR';
			}
		);
	}

	public function tear_down() {
		remove_shortcode( 'dsgo_literal' );
		$_GET                   = array();
		$_SERVER['REQUEST_URI'] = '/';
		unset( $GLOBALS['designsetgo_query_rendered_ids'] );
		parent::tear_down();
	}

	public function test_refill_preserves_literal_answers_and_authored_shortcode() {
		$value = '[dsgo_literal] "A&B" <test> &#91;';
		$html  = Form_No_JS_Refill::refill(
			'<form><input name="city"><textarea name="message"></textarea>[dsgo_literal]</form>',
			array(
				'city' => $value,
				'message' => $value,
			)
		);
		$html  = do_shortcode( $html );
		$this->assertSame( 1, $this->calls );
		$this->assertStringContainsString( 'AUTHOR</form>', $html );
		$dom = new DOMDocument();
		$dom->loadHTML( $html );
		$this->assertSame( $value, $dom->getElementsByTagName( 'input' )->item( 0 )->getAttribute( 'value' ) );
		$this->assertSame( $value, $dom->getElementsByTagName( 'textarea' )->item( 0 )->textContent );
	}

	public function test_search_breadcrumbs_keep_both_titles_literal() {
		$this->go_to( home_url( '/?s=' . rawurlencode( '[dsgo_literal]' ) ) );
		foreach ( array( false, true ) as $linked ) {
			$attrs = array(
				'showCurrent' => true,
				'linkCurrent' => $linked,
			);
			$html  = apply_filters( 'the_content', '<!-- wp:designsetgo/breadcrumbs ' . wp_json_encode( $attrs ) . ' /-->' );
			$this->assertSame( 0, $this->calls );
			$this->assertStringContainsString( '[dsgo_literal]', html_entity_decode( $html ) );
			$this->assertStringNotContainsString( 'application/ld+json', $html );
			$this->assertStringContainsString( $linked ? 'dsgo-breadcrumbs__link" aria-current' : 'dsgo-breadcrumbs__text" aria-current', $html );
		}
	}

	public function test_query_chips_only_show_configured_filters() {
		$_GET = array(
			'filter_unknown' => 'ignored',
			'filter_category' => 'news',
		);
		$html = do_blocks( $this->query() );
		$this->assertStringNotContainsString( 'data-dsgo-filter-param="filter_unknown"', $html );
		$this->assertStringContainsString( 'data-dsgo-filter-param="filter_category"', $html );
	}

	public function test_query_preserves_literal_chips_search_and_hidden_inputs() {
		$_GET                   = array(
			'q'                         => '[dsgo_literal]',
			'sort'                      => '[dsgo_literal]',
			'filter_category__qa1a1a1a1' => array( '[dsgo_literal]' ),
			'other'                     => '[dsgo_literal]',
		);
		$_SERVER['REQUEST_URI'] = '/?' . http_build_query( $_GET );
		$html                   = apply_filters( 'the_content', $this->query() );
		$this->assertSame( 0, $this->calls );
		$html = html_entity_decode( $html );
		$this->assertSame( 3, substr_count( $html, 'data-dsgo-filter-value="[dsgo_literal]"' ) );
		$this->assertStringContainsString( '>[dsgo_literal]<span', $html );
		$this->assertStringContainsString( 'Remove category: [dsgo_literal]', $html );
		$this->assertStringContainsString( 'name="q" value="[dsgo_literal]"', $html );
		$this->assertStringContainsString( 'name="other" value="[dsgo_literal]"', $html );
	}

	private function query() {
		return '<!-- wp:designsetgo/query {"queryId":"qa1a1a1a1"} --><div class="wp-block-designsetgo-query">'
			. '<!-- wp:designsetgo/query-filter {"filterKind":"active","paramName":""} /-->'
			. '<!-- wp:designsetgo/query-filter {"filterKind":"search","paramName":"q"} /-->'
			. '<!-- wp:designsetgo/query-filter {"filterKind":"checkbox","paramName":"filter_category"} /-->'
			. '<!-- wp:designsetgo/query-results --><div class="wp-block-designsetgo-query-results"><!-- wp:post-title /--></div><!-- /wp:designsetgo/query-results -->'
			. '</div><!-- /wp:designsetgo/query -->';
	}
}
