<?php
/**
 * Plugin Name: Page Script Inserter
 * Description: Add named HTML or script snippets to the head or footer of selected pages.
 * Version: 1.0.1
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Carlos Martínez Romero
 * Author URI: https://carlosmr.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: page-script-inserter
 * Domain Path: /languages
 */

namespace CarlosMR\cmr_page_snippets;

defined( 'ABSPATH' ) || exit;

add_action( 'init', static function () {
    // WordPress 6.8+ discovers Domain Path. Older standalone ZIPs need an es_ES fallback.
    if ( version_compare( get_bloginfo( 'version' ), '6.8', '>=' ) || 'es_ES' !== determine_locale() ) return;
    if ( is_textdomain_loaded( 'page-script-inserter' ) || is_readable( WP_LANG_DIR . '/plugins/page-script-inserter-es_ES.mo' ) ) return;
    load_textdomain( 'page-script-inserter', __DIR__ . '/languages/page-script-inserter-es_ES.mo' );
}, 0 );

function allowed() {
    return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' ) && ! is_multisite();
}

function options() {
    return (array) get_option( 'cmr_page_snippets', array() );
}

add_action( 'admin_menu', static function () {
    if ( ! allowed() ) return;
    add_options_page( 'Page Script Inserter', __('Page snippets', 'page-script-inserter'), 'manage_options', 'cmr-page-snippets', static function () {
        if ( ! allowed() ) return;
        $o = options();
        echo '<div class="wrap"><h1>Page Script Inserter</h1>';
        $notice = 'cmr_page_snippets_saved_' . get_current_user_id();
        if ( get_transient( $notice ) ) {
            delete_transient( $notice );
            echo '<div class="notice notice-success"><p>' . esc_html( __('Saved.', 'page-script-inserter') ) . '</p></div>';
        }
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="cmr_page_snippets">';
        wp_nonce_field( 'cmr_page_snippets' );
        echo '<p>' . esc_html( __('Trusted HTML or JavaScript only. Active code runs on public pages.', 'page-script-inserter') ) . '</p>';
        $o[] = array();
        foreach ( $o as $i => $item ) {
            $row = $item + array( 'name' => '', 'area' => 'head', 'ids' => '', 'code' => '', 'active' => false );
            $key = 'rows[' . absint( $i ) . ']';
            echo '<details class="card"><summary>' . esc_html( $row['name'] ?: __('New snippet', 'page-script-inserter') ) . '</summary>';
            echo '<p><label>' . esc_html( __('Name', 'page-script-inserter') ) . ' <input name="' . esc_attr( $key ) . '[name]" value="' . esc_attr( $row['name'] ) . '"></label> ';
            echo '<select aria-label="' . esc_attr( __('Location', 'page-script-inserter') ) . '" name="' . esc_attr( $key ) . '[area]"><option value="head">' . esc_html( __('Head', 'page-script-inserter') ) . '</option><option value="footer"' . selected( $row['area'], 'footer', false ) . '>' . esc_html( __('Footer', 'page-script-inserter') ) . '</option></select></p>';
            echo '<label>' . esc_html( __('Post or page IDs, comma separated. Empty for all.', 'page-script-inserter') ) . '<input class="widefat" name="' . esc_attr( $key ) . '[ids]" value="' . esc_attr( $row['ids'] ) . '"></label>';
            echo '<p><label>HTML<textarea class="widefat code" rows="6" name="' . esc_attr( $key ) . '[code]">' . esc_textarea( $row['code'] ) . '</textarea></label></p>';
            echo '<label><input type="checkbox" name="' . esc_attr( $key ) . '[active]" ' . checked( $row['active'], true, false ) . '>' . esc_html( __('Enabled', 'page-script-inserter') ) . '</label> ';
            if ( $item ) echo '<label><input type="checkbox" name="' . esc_attr( $key ) . '[remove]">' . esc_html( __('Remove', 'page-script-inserter') ) . '</label>';
            echo '</details>';
        }
        echo '<input type="hidden" name="complete" value="1">';
        submit_button();
        echo '</form></div>';
    } );
} );

add_action( 'admin_post_cmr_page_snippets', static function () {
    if ( ! allowed() ) wp_die( 403 );
    check_admin_referer( 'cmr_page_snippets' );
    $input = wp_unslash( $_POST );
    $next = array();
    if ( empty( $input['complete'] ) ) wp_die( 400 );
    foreach ( (array) ( $input['rows'] ?? array() ) as $row ) {
        if ( ! is_array( $row ) || isset( $row['remove'] ) ) continue;
        if ( ! is_string( $row['ids'] ?? null ) || ! is_string( $row['code'] ?? null ) ) wp_die( 400 );
        $code = trim( $row['code'] ?? '' );
        $name = sanitize_text_field( $row['name'] ?? '' );
        $ids = trim( $row['ids'] ?? '' );
        if ( '' === $code && '' === $name ) continue;
        if ( ! $name || ! $code || ( $ids && ! preg_match( '/^[1-9][0-9]*(?:\s*,\s*[1-9][0-9]*)*$/D', $ids ) ) || '0' === $ids ) {
            wp_die( esc_html( __('Check name, code and IDs.', 'page-script-inserter') ) );
        }
        $next[] = array( 'name' => $name, 'ids' => $ids, 'area' => 'footer' === $row['area'] ? 'footer' : 'head', 'code' => $code, 'active' => isset( $row['active'] ) );
    }
    if ( ! update_option( 'cmr_page_snippets', $next, false ) && get_option( 'cmr_page_snippets' ) !== $next ) {
        wp_die( esc_html( __('Could not save settings.', 'page-script-inserter') ) );
    }
    set_transient( 'cmr_page_snippets_saved_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );
    wp_safe_redirect( admin_url( 'options-general.php?page=cmr-page-snippets' ) );
    exit;
} );

function render( $area ) {
    if ( is_admin() || is_feed() || is_multisite() || ( defined( 'DISALLOW_UNFILTERED_HTML' ) && DISALLOW_UNFILTERED_HTML ) ) return;
    foreach ( options() as $row ) {
        if ( ! $row['active'] || $row['area'] !== $area ) continue;
        if ( $row['ids'] && ( ! is_singular() || ! in_array( get_queried_object_id(), wp_parse_id_list( $row['ids'] ), true ) ) ) continue;
        // Intentionally verbatim. Only a single-site administrator with unfiltered_html
        // can save scripts. Escaping here would turn authorized markup into text.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo "\n" . $row['code'] . "\n"; // Intentional trusted markup, restricted at save.
    }
}
add_action( 'wp_head', static function () { render( 'head' ); }, 99 );
add_action( 'wp_footer', static function () { render( 'footer' ); }, 99 );
