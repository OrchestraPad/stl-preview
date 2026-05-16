<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WC_STL_Uploader {

    public function __construct() {
        add_action( 'wp_ajax_wc_stl_upload_file', array( $this, 'ajax_upload_file' ) );
        add_action( 'wp_ajax_wc_stl_delete_file', array( $this, 'ajax_delete_file' ) );
        add_action( 'wp_ajax_wc_stl_list_files', array( $this, 'ajax_list_files' ) );
    }

    private function get_upload_dir( $post_id ) {
        $upload_dir = wp_upload_dir();
        $base_dir = $upload_dir['basedir'] . '/wc-stls/product-' . intval( $post_id );
        $base_url = $upload_dir['baseurl'] . '/wc-stls/product-' . intval( $post_id );

        if ( ! file_exists( $base_dir ) ) {
            wp_mkdir_p( $base_dir );
            // Protect directory
            file_put_contents( $base_dir . '/index.php', '<?php // silence is golden' );
        }

        return array( 'dir' => $base_dir, 'url' => $base_url );
    }

    public function ajax_upload_file() {
        check_ajax_referer( 'wc_stl_upload_nonce', 'nonce' );

        $post_id = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
        if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
            wp_send_json_error( 'Permission denied.' );
        }

        if ( empty( $_FILES['file'] ) ) {
            wp_send_json_error( 'No file uploaded.' );
        }

        $file = $_FILES['file'];
        $filename = sanitize_file_name( $file['name'] );
        $ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );

        if ( $ext !== 'stl' ) {
            wp_send_json_error( 'Only .stl files are allowed.' );
        }

        $dirs = $this->get_upload_dir( $post_id );
        $target_path = $dirs['dir'] . '/' . $filename;

        if ( move_uploaded_file( $file['tmp_name'], $target_path ) ) {
            wp_send_json_success( array(
                'filename' => $filename,
                'url'      => $dirs['url'] . '/' . $filename
            ) );
        } else {
            wp_send_json_error( 'Failed to move uploaded file.' );
        }
    }

    public function ajax_delete_file() {
        check_ajax_referer( 'wc_stl_upload_nonce', 'nonce' );

        $post_id = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
        $filename = isset( $_POST['filename'] ) ? sanitize_file_name( wp_unslash( $_POST['filename'] ) ) : '';

        if ( ! $post_id || ! $filename || ! current_user_can( 'edit_post', $post_id ) ) {
            wp_send_json_error( 'Permission denied.' );
        }

        $dirs = $this->get_upload_dir( $post_id );
        $file_path = $dirs['dir'] . '/' . $filename;

        if ( file_exists( $file_path ) && unlink( $file_path ) ) {
            wp_send_json_success( 'File deleted.' );
        } else {
            wp_send_json_error( 'File not found or could not be deleted.' );
        }
    }

    public function ajax_list_files() {
        check_ajax_referer( 'wc_stl_upload_nonce', 'nonce' );

        $post_id = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
        if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
            wp_send_json_error( 'Permission denied.' );
        }

        $dirs = $this->get_upload_dir( $post_id );
        $files = array();

        if ( is_dir( $dirs['dir'] ) ) {
            foreach ( glob( $dirs['dir'] . '/*.stl' ) as $file ) {
                $files[] = array(
                    'filename' => basename( $file ),
                    'size'     => size_format( filesize( $file ) )
                );
            }
        }

        wp_send_json_success( array( 'files' => $files, 'folder_url' => $dirs['url'] . '/' ) );
    }
}

new WC_STL_Uploader();
