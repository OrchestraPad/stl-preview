<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WC_STL_Preview_Admin {

    public function __construct() {
        // Add meta box to product page
        add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
        // Save meta box data
        add_action( 'woocommerce_process_product_meta', array( $this, 'save_meta_box_data' ) );
        // Enqueue admin scripts
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
    }

    public function enqueue_admin_scripts( $hook ) {
        global $post;
        if ( $hook == 'post-new.php' || $hook == 'post.php' ) {
            if ( 'product' === $post->post_type ) {
                wp_enqueue_script( 'wc-stl-admin-uploader', plugin_dir_url( dirname( __FILE__ ) ) . 'assets/js/admin-uploader.js', array(), '1.0', true );
            }
        }
    }

    public function add_meta_box() {
        add_meta_box(
            'wc_stl_preview_settings',
            '3D STL Preview Settings',
            array( $this, 'render_meta_box' ),
            'product',
            'normal',
            'default'
        );
    }

    public function render_meta_box( $post ) {
        // Add nonce for security
        wp_nonce_field( 'wc_stl_preview_save_data', 'wc_stl_preview_meta_nonce' );

        $enable = get_post_meta( $post->ID, '_wc_stl_preview_enable', true );
        $folder_url = get_post_meta( $post->ID, '_wc_stl_preview_folder_url', true );
        $name_id = get_post_meta( $post->ID, '_wc_stl_preview_name_id', true );
        $color_id = get_post_meta( $post->ID, '_wc_stl_preview_color_id', true );
        $color_mapping = get_post_meta( $post->ID, '_wc_stl_preview_color_mapping', true );

        echo '<div style="padding: 10px 0;">';
        
        // Enable Checkbox
        echo '<p><label><input type="checkbox" name="wc_stl_preview_enable" value="yes" ' . checked( $enable, 'yes', false ) . '> <strong>Enable 3D STL Preview for this product</strong></label></p>';
        
        // Folder URL
        echo '<p><label for="wc_stl_preview_folder_url"><strong>STL Folder URL:</strong></label><br>';
        echo '<input type="text" id="wc_stl_preview_folder_url" name="wc_stl_preview_folder_url" value="' . esc_attr( $folder_url ) . '" style="width:100%; max-width: 600px;" placeholder="https://example.com/wp-content/uploads/stls/"><br>';
        echo '<small>Absolute URL to the folder containing the STL files.</small></p>';

        // PPOM Name Field Selector
        echo '<p><label for="wc_stl_preview_name_id"><strong>PPOM Name Field (HTML ID or Name):</strong></label><br>';
        echo '<input type="text" id="wc_stl_preview_name_id" name="wc_stl_preview_name_id" value="' . esc_attr( $name_id ) . '" style="width:100%; max-width: 600px;" placeholder="input[name=\'ppom[fields][wunschname_spardose]\']"><br>';
        echo '<small>CSS selector for the input field where the user types the desired name.</small></p>';

        // PPOM Color Field Selector
        echo '<p><label for="wc_stl_preview_color_id"><strong>PPOM Color Field (HTML ID or Name):</strong></label><br>';
        echo '<input type="text" id="wc_stl_preview_color_id" name="wc_stl_preview_color_id" value="' . esc_attr( $color_id ) . '" style="width:100%; max-width: 600px;" placeholder="select#pa_farbe, select[name=\'attribute_pa_farbe\']"><br>';
        echo '<small>CSS selector for the dropdown/input where the user selects the color.</small></p>';

        // Color Mapping
        echo '<p><label for="wc_stl_preview_color_mapping"><strong>Color Mapping (Option -> HEX):</strong></label><br>';
        echo '<input type="text" id="wc_stl_preview_color_mapping" name="wc_stl_preview_color_mapping" value="' . esc_attr( $color_mapping ) . '" style="width:100%; max-width: 600px;" placeholder="hellblau:#add8e6, dunkelblau:#00008b, pink:#e0347a, schwarz:#1a1a1a, weiß:#f5f5f5, grün:#6ab04c, gelb:#f9ca24, rot:#eb4d4b, orange:#f0932b, silber:#c0c0c0, kupferbraun:#c88141"><br>';
        echo '<small>Comma separated list linking PPOM color names to HEX codes. Leave empty if the PPOM field already outputs HEX codes.</small></p>';

        // Drag & Drop STL Uploader
        echo '<hr>';
        echo '<h4>STL Dateien direkt hochladen</h4>';
        echo '<p><small>Sie können hier mehrere STL-Dateien (die Namen) direkt für dieses Produkt hochladen. Sie werden in einem sicheren Ordner gespeichert.</small></p>';
        echo '<div id="wc-stl-upload-area" style="border: 2px dashed #b4b9be; padding: 20px; text-align: center; cursor: pointer; background: #f9f9f9;">';
        echo '<strong>STLs hier ablegen</strong> oder klicken zum Auswählen';
        echo '<input type="file" id="wc-stl-file-input" multiple accept=".stl" style="display:none;">';
        echo '</div>';
        echo '<input type="hidden" id="wc-stl-post-id" value="' . $post->ID . '">';
        echo '<input type="hidden" id="wc-stl-upload-nonce" value="' . wp_create_nonce('wc_stl_upload_nonce') . '">';
        echo '<ul id="wc-stl-file-list" style="margin-top:10px; max-height:200px; overflow-y:auto; border:1px solid #ddd; padding:10px; background:#fff;"></ul>';

        echo '</div>';
        
        // CSS for highlights
        echo '<style>.highlight { background-color: #e5f5fa !important; border-color: #00a0d2 !important; }</style>';
    }

    public function save_meta_box_data( $post_id ) {
        if ( ! isset( $_POST['wc_stl_preview_meta_nonce'] ) ) {
            return;
        }
        if ( ! wp_verify_nonce( $_POST['wc_stl_preview_meta_nonce'], 'wc_stl_preview_save_data' ) ) {
            return;
        }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        $fields = array(
            '_wc_stl_preview_enable' => isset($_POST['wc_stl_preview_enable']) ? 'yes' : 'no',
            '_wc_stl_preview_folder_url' => isset($_POST['wc_stl_preview_folder_url']) ? sanitize_text_field( $_POST['wc_stl_preview_folder_url'] ) : '',
            '_wc_stl_preview_name_id' => isset($_POST['wc_stl_preview_name_id']) ? sanitize_text_field( $_POST['wc_stl_preview_name_id'] ) : '',
            '_wc_stl_preview_color_id' => isset($_POST['wc_stl_preview_color_id']) ? sanitize_text_field( $_POST['wc_stl_preview_color_id'] ) : '',
            '_wc_stl_preview_color_mapping' => isset($_POST['wc_stl_preview_color_mapping']) ? sanitize_text_field( $_POST['wc_stl_preview_color_mapping'] ) : ''
        );

        foreach ( $fields as $key => $value ) {
            update_post_meta( $post_id, $key, $value );
        }
    }
}

new WC_STL_Preview_Admin();
