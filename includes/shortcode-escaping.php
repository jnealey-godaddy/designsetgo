<?php
/**
 * Literal text in block output.
 *
 * @package DesignSetGo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Keep visitor text literal through the_content's later do_shortcode pass.
 *
 * Use padded entities so unescape_invalid_shortcodes() leaves them alone.
 * Still escape for the HTML context in which the value is printed.
 *
 * @param string $text Text to display.
 * @return string
 */
function designsetgo_encode_shortcode_brackets( $text ) {
	return str_replace( array( '[', ']' ), array( '&#091;', '&#093;' ), $text );
}
