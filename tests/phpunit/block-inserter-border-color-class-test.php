<?php
/**
 * `has-border-color` follows save(), on every supported WordPress version.
 *
 * Card declares its own `borderColor` attribute (a raw colour, default ''),
 * which is also the attribute core's border support reads its preset slug
 * from. Before WordPress 7.3, wp_apply_border_support() treated the presence
 * of the key as a preset, so the filled-in '' default became
 * `var:preset|color|` and every card got `has-border-color`. save() never
 * emits it without a border colour, and 7.3 stopped emitting it too, so the
 * stored markup depended on the WordPress version that generated it.
 *
 * The block validator does not catch this: it moves an unexpected class into
 * the block's `className` and reports the block valid, so the JS fixture
 * suites stay green either way. These tests pin the behaviour directly, and
 * emulate the pre-7.3 border support so they also run on trunk.
 *
 * @package DesignSetGo
 */

use DesignSetGo\Abilities\Block_Inserter;

/**
 * Card border-colour class parity with save().
 *
 * @group abilities
 */
class Block_Inserter_Border_Color_Class_Test extends WP_UnitTestCase {

	/**
	 * Registered block supports, captured so each test can restore them.
	 *
	 * @var array<string, mixed>|null
	 */
	private $original_supports = null;

	/**
	 * Restore the block supports registry.
	 */
	public function tear_down() {
		if ( null !== $this->original_supports ) {
			$this->support_property()->setValue( WP_Block_Supports::get_instance(), $this->original_supports );
			$this->original_supports = null;
		}
		parent::tear_down();
	}

	/**
	 * Accessor for WP_Block_Supports' private registry.
	 */
	private function support_property(): ReflectionProperty {
		$property = ( new ReflectionClass( WP_Block_Supports::get_instance() ) )->getProperty( 'block_supports' );
		$property->setAccessible( true );

		return $property;
	}

	/**
	 * Reproduce the WP 6.7-7.2 border support: an empty `borderColor` slug
	 * still yields `has-border-color`.
	 */
	private function emulate_border_support_before_wp_7_3() {
		$property                = $this->support_property();
		$instance                = WP_Block_Supports::get_instance();
		$this->original_supports = $property->getValue( $instance );

		if ( ! isset( $this->original_supports['border'] ) ) {
			$this->markTestSkipped( 'This WordPress has no border block support to replace.' );
		}

		$legacy                                = $this->original_supports;
		$legacy['border']['apply']             = static function ( $block_type, $block_attributes ) {
			if ( ! wp_has_border_feature_support( $block_type, 'color' ) || ! array_key_exists( 'borderColor', $block_attributes ) ) {
				return array();
			}

			$styles = wp_style_engine_get_styles(
				array( 'border' => array( 'color' => "var:preset|color|{$block_attributes['borderColor']}" ) )
			);

			return empty( $styles['classnames'] ) ? array() : array( 'class' => $styles['classnames'] );
		};
		$property->setValue( $instance, $legacy );
	}

	/**
	 * Class list of the first element in the generated markup.
	 *
	 * @param string $markup Serialized block markup.
	 * @return array<int, string>
	 */
	private function root_classes( string $markup ): array {
		$processor = new WP_HTML_Tag_Processor( $markup );
		$this->assertTrue( $processor->next_tag(), 'The markup has no root element.' );

		return preg_split( '/\s+/', (string) $processor->get_attribute( 'class' ), -1, PREG_SPLIT_NO_EMPTY );
	}

	/**
	 * No border colour, no class - on the running WordPress.
	 */
	public function test_card_without_a_border_color_has_no_border_color_class() {
		$classes = $this->root_classes( Block_Inserter::build_block_markup( 'designsetgo/card', array( 'title' => 'Plain' ) ) );

		$this->assertNotContains( 'has-border-color', $classes );
	}

	/**
	 * The class pre-7.3 core reports for the '' default is not written.
	 */
	public function test_empty_border_color_slug_reported_by_older_core_is_dropped() {
		$this->emulate_border_support_before_wp_7_3();

		$classes = $this->root_classes( Block_Inserter::build_block_markup( 'designsetgo/card', array( 'title' => 'Plain' ) ) );

		$this->assertNotContains( 'has-border-color', $classes );
	}

	/**
	 * A real preset border colour keeps both classes save() emits.
	 */
	public function test_preset_border_color_keeps_its_classes() {
		$this->emulate_border_support_before_wp_7_3();

		$classes = $this->root_classes( Block_Inserter::build_block_markup( 'designsetgo/card', array( 'borderColor' => 'contrast' ) ) );

		$this->assertContains( 'has-border-color', $classes );
		$this->assertContains( 'has-contrast-border-color', $classes );
	}

	/**
	 * A custom border colour keeps `has-border-color`.
	 */
	public function test_custom_border_color_keeps_the_class() {
		$classes = $this->root_classes(
			Block_Inserter::build_block_markup(
				'designsetgo/card',
				array( 'style' => array( 'border' => array( 'color' => '#123456' ) ) )
			)
		);

		$this->assertContains( 'has-border-color', $classes );
	}
}
