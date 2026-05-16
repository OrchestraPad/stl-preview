<?php
/**
 * Plugin Name: WooCommerce STL Product Preview
 * Description: Interactive 3D STL preview for WooCommerce products using Three.js with auto-alignment.
 * Version: 1.0.0
 * Author: Antigravity
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'WC_STL_PREVIEW_VERSION', '1.0.0' );
define( 'WC_STL_PREVIEW_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WC_STL_PREVIEW_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Include Admin Settings
if ( is_admin() ) {
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-admin-settings.php';
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-stl-uploader.php';

    // Plugin Update Checker (GitHub)
    require_once plugin_dir_path( __FILE__ ) . 'includes/plugin-update-checker/plugin-update-checker.php';

    $myUpdateChecker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
        'https://github.com/OrchestraPad/stl-preview', // GitHub Repo URL
        __FILE__,
        'wc-stl-preview'
    );

    // Optional: Wenn es ein privates Repository ist, Token setzen:
    // $myUpdateChecker->setAuthentication('ihr-github-token');
}

// Enqueue Scripts and Styles
add_action( 'wp_enqueue_scripts', 'wc_stl_preview_enqueue_scripts' );
function wc_stl_preview_enqueue_scripts() {
    if ( is_product() ) {
        global $post;
        $enable_preview = get_post_meta( $post->ID, '_wc_stl_preview_enable', true );
        
        if ( $enable_preview === 'yes' ) {
            wp_enqueue_style( 'wc-stl-preview-style', WC_STL_PREVIEW_PLUGIN_URL . 'assets/css/style.css', array(), WC_STL_PREVIEW_VERSION );
            
            wp_register_script( 'wc-stl-preview-viewer', WC_STL_PREVIEW_PLUGIN_URL . 'assets/js/viewer.js', array(), WC_STL_PREVIEW_VERSION, true );
            wp_enqueue_script( 'wc-stl-preview-viewer' );
            
            $stl_url = get_post_meta( $post->ID, '_wc_stl_preview_folder_url', true );
            $ppom_name_id = get_post_meta( $post->ID, '_wc_stl_preview_name_id', true );
            $ppom_color_id = get_post_meta( $post->ID, '_wc_stl_preview_color_id', true );
            $color_mapping_raw = get_post_meta( $post->ID, '_wc_stl_preview_color_mapping', true );

            // Ensure URL ends with slash
            if ( !empty($stl_url) && substr($stl_url, -1) !== '/' ) {
                $stl_url .= '/';
            }

            // Parse color mapping (Format: "Rot:#FF0000, Blau:#0000FF")
            $color_mapping = array();
            if ( !empty($color_mapping_raw) ) {
                $pairs = explode(',', $color_mapping_raw);
                foreach ( $pairs as $pair ) {
                    $parts = explode(':', $pair);
                    if ( count($parts) === 2 ) {
                        $key = trim($parts[0]);
                        $val = trim($parts[1]);
                        $color_mapping[strtolower($key)] = $val;
                    }
                }
            }
            
            // Provide data as global variable for JS to pick up before module execution
            $data = array(
                'stlFolderUrl' => $stl_url,
                'nameSelector' => $ppom_name_id,
                'colorSelector' => $ppom_color_id,
                'colorMapping' => $color_mapping
            );
            wp_add_inline_script( 'wc-stl-preview-viewer', 'window.wcStlPreviewData = ' . wp_json_encode( $data ) . ';', 'before' );
        }
    }
}

// Add module type to script so we can use ES6 imports in JS
add_filter( 'script_loader_tag', 'wc_stl_preview_script_type_module', 10, 3 );
function wc_stl_preview_script_type_module( $tag, $handle, $src ) {
    if ( 'wc-stl-preview-viewer' === $handle ) {
        $import_map = '
        <script type="importmap">
          {
            "imports": {
              "three": "https://unpkg.com/three@0.160.0/build/three.module.js",
              "three/addons/": "https://unpkg.com/three@0.160.0/examples/jsm/"
            }
          }
        </script>';
        return $import_map . '<script type="module" src="' . esc_url( $src ) . '"></script>';
    }
    return $tag;
}

// Inject Viewer HTML into the product page
add_action( 'woocommerce_before_single_product_summary', 'wc_stl_preview_display_viewer', 15 );
function wc_stl_preview_display_viewer() {
    global $post;
    if ( get_post_meta( $post->ID, '_wc_stl_preview_enable', true ) === 'yes' ) {
        echo '<div class="wc-stl-preview-container" style="display:none;">';
        echo '<div id="wc-stl-preview-canvas"></div>';
        echo '<div class="wc-stl-preview-loader"><span></span>Lade 3D Vorschau...</div>';
        echo '<div class="wc-stl-preview-error"></div>';
        echo '</div>';
    }
}
