<?php
defined( 'ABSPATH' ) || exit;

class Woo_AI_Vision_URL_Importer {
    public static function init() {
        add_action( 'wp_ajax_woo_ai_import_url', array( __CLASS__, 'handle_import' ) );
        add_action( 'wp_ajax_woo_ai_extract_category_links', array( __CLASS__, 'extract_category_links' ) );
    }

    public static function handle_import() {
        check_ajax_referer( 'woo_ai_vision_ajax_nonce', 'nonce' );
        if ( ! current_user_can( 'edit_products' ) ) wp_send_json_error( array( 'message' => 'صلاحيات غير كافية' ) );
        
        $url = isset( $_POST['url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['url'] ) ) ) : '';
        if ( empty( $url ) || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
            wp_send_json_error( array( 'message' => 'الرجاء إدخال رابط صحيح.' ) );
        }

        $response = wp_safe_remote_get( $url, array(
            'timeout' => 20,
            'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
        ) );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => 'تعذر الاتصال: ' . $response->get_error_message() ) );
        }
        
        $status = (int) wp_remote_retrieve_response_code( $response );
        if ( $status < 200 || $status >= 300 ) {
            wp_send_json_error( array( 'message' => 'الموقع رفض الطلب (HTTP ' . $status . ').' ) );
        }

        $html = wp_remote_retrieve_body( $response );
        $data = self::parse_product_data( $html, $url );

        if ( empty( $data['name'] ) ) {
            wp_send_json_error( array( 'message' => 'لم يتم العثور على بيانات منتج واضحة في هذا الرابط.' ) );
        }

        // الحماية من التكرار
        $dup_title = new WP_Query( array(
            'post_type' => 'product',
            'post_status' => array( 'publish', 'draft', 'pending', 'private' ),
            'title' => $data['name'],
            'posts_per_page' => 1,
            'fields' => 'ids',
            'suppress_filters' => true
        ) );
        if ( ! empty( $dup_title->posts ) ) {
            wp_send_json_error( array( 'message' => 'يوجد منتج مسبقاً بنفس الاسم "' . esc_html($data['name']) . '" (معرف: ' . $dup_title->posts[0] . ').' ) );
        }

        if ( ! empty( $data['image'] ) ) {
            $attachment_id = self::download_image( $data['image'], $data['name'] );
            if ( ! is_wp_error( $attachment_id ) ) {
                $data['attachment_id'] = $attachment_id;
                $data['attachment_url'] = wp_get_attachment_url( $attachment_id );
            }
        }

        wp_send_json_success( $data );
    }

    public static function extract_category_links() {
        check_ajax_referer( 'woo_ai_vision_ajax_nonce', 'nonce' );
        if ( ! current_user_can( 'edit_products' ) ) wp_send_json_error( array( 'message' => 'صلاحيات غير كافية' ) );
        
        $url = isset( $_POST['url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['url'] ) ) ) : '';
        if ( empty( $url ) || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
            wp_send_json_error( array( 'message' => 'الرجاء إدخال رابط تصنيف صحيح.' ) );
        }

        $response = wp_safe_remote_get( $url, array(
            'timeout' => 30,
            'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
        ) );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => 'تعذر الاتصال: ' . $response->get_error_message() ) );
        }
        
        $html = wp_remote_retrieve_body( $response );
        $links = array();
        
        if ( preg_match_all( '/href=["\']([^"\']*\/(?:product|products)\/[^"\']+)["\']/i', $html, $matches ) ) {
            $parsed_url = wp_parse_url( $url );
            $base = $parsed_url['scheme'] . '://' . $parsed_url['host'];
            
            foreach ( $matches[1] as $link ) {
                if ( strpos( $link, 'add-to-cart' ) !== false || strpos( $link, '?add-to-cart' ) !== false ) continue;
                
                if ( strpos( $link, 'http' ) !== 0 ) {
                    if ( strpos( $link, '/' ) === 0 ) {
                        $link = $base . $link;
                    } else {
                        $link = rtrim( $url, '/' ) . '/' . $link;
                    }
                }
                $links[] = strtok( $link, '?' );
            }
        }
        
        $links = array_values( array_unique( $links ) );
        
        if ( empty( $links ) ) {
            wp_send_json_error( array( 'message' => 'لم يتم العثور على روابط منتجات في هذه الصفحة.' ) );
        }

        wp_send_json_success( array( 'links' => $links, 'count' => count( $links ) ) );
    }

    public static function parse_product_data( $html, $url ) {
        $data = array( 'name' => '', 'description' => '', 'price' => '', 'image' => '', 'source_url' => $url );
        if ( preg_match_all( '/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $m ) ) {
            foreach ( $m[1] as $json ) {
                $obj = json_decode( trim( $json ), true );
                if ( ! $obj ) continue;
                $items = isset( $obj['@graph'] ) ? $obj['@graph'] : ( isset( $obj[0] ) ? $obj : array( $obj ) );
                foreach ( $items as $item ) {
                    if ( ! is_array( $item ) ) continue;
                    $type = $item['@type'] ?? '';
                    $is_product = ( $type === 'Product' ) || ( is_array( $type ) && in_array( 'Product', $type ) );
                    if ( ! $is_product ) continue;
                    if ( empty( $data['name'] ) && ! empty( $item['name'] ) ) $data['name'] = $item['name'];
                    if ( empty( $data['description'] ) && ! empty( $item['description'] ) ) $data['description'] = $item['description'];
                    if ( empty( $data['price'] ) && ! empty( $item['offers'] ) ) {
                        $offers = isset( $item['offers'][0] ) ? $item['offers'][0] : $item['offers'];
                        if ( ! empty( $offers['price'] ) ) $data['price'] = $offers['price'];
                    }
                    if ( empty( $data['image'] ) && ! empty( $item['image'] ) ) {
                        $img = is_array( $item['image'] ) ? reset( $item['image'] ) : $item['image'];
                        if ( is_array( $img ) ) $img = $img['url'] ?? '';
                        $data['image'] = $img;
                    }
                }
            }
        }
        if ( empty( $data['name'] ) && preg_match( '/<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m ) ) $data['name'] = html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
        if ( empty( $data['description'] ) && preg_match( '/<meta[^>]+(?:name|property)=["\'](?:og:)?description["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m ) ) $data['description'] = html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
        if ( empty( $data['image'] ) && preg_match( '/<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m ) ) $data['image'] = $m[1];
        if ( empty( $data['price'] ) && preg_match( '/<meta[^>]+property=["\']product:price:amount["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m ) ) $data['price'] = $m[1];
        
        if ( ! empty( $data['image'] ) && strpos( $data['image'], 'http' ) !== 0 ) {
            $parsed = wp_parse_url( $url );
            $base = $parsed['scheme'] . '://' . $parsed['host'];
            $data['image'] = ( strpos( $data['image'], '/' ) === 0 ) ? $base . $data['image'] : $base . '/' . $data['image'];
        }
        $data['description'] = wp_strip_all_tags( (string) $data['description'] );
        return $data;
    }

    public static function download_image( $image_url, $title ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $tmp = download_url( $image_url, 30 );
        if ( is_wp_error( $tmp ) ) return $tmp;
        $file_array = array( 'name' => sanitize_file_name( basename( parse_url( $image_url, PHP_URL_PATH ) ) ) ?: 'imported.jpg', 'tmp_name' => $tmp );
        $id = media_handle_sideload( $file_array, 0, $title );
        if ( is_wp_error( $id ) ) { @unlink( $tmp ); return $id; }
        return $id;
    }
}
Woo_AI_Vision_URL_Importer::init();
