<?php
/**
 * Plugin Name: WooCommerce AI Vision Auto-Publisher
 * Version: 2.9.2
 * Author: سندباد للحلول الذكية
 */
defined( 'ABSPATH' ) || exit;
define( 'WOO_AI_VISION_VERSION', '2.9.2' );
define( 'WOO_AI_VISION_PATH', plugin_dir_path( __FILE__ ) );
define( 'WOO_AI_VISION_URL', plugin_dir_url( __FILE__ ) );

register_activation_hook( __FILE__, 'woo_ai_vision_activate' );

function woo_ai_vision_activate() {
    require_once WOO_AI_VISION_PATH . 'includes/secret-store.php';
    require_once WOO_AI_VISION_PATH . 'includes/supplier-hub.php';
    Woo_AI_Supplier_Hub::activate();
    add_option( 'woo_ai_vision_provider', 'newapi' );
    add_option( 'woo_ai_vision_default_status', 'draft' );
    add_option( 'woo_ai_vision_image_size', '800x800' );
        add_option( 'woo_ai_vision_auto_optimize', 'yes' );
        add_option( 'woo_ai_vision_text_model', 'smart-advisor' );
        add_option( 'woo_ai_seo_enable', 'yes' );
}

add_action( 'plugins_loaded', 'woo_ai_vision_init' );

function woo_ai_vision_init() {
    if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
        return;
    }
    if ( ! class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', function() {
            echo '<div class="notice notice-error"><p>يلزم تثبيت وتفعيل إضافة WooCommerce.</p></div>';
        } );
        return;
    }

    require_once WOO_AI_VISION_PATH . 'includes/secret-store.php';
    require_once WOO_AI_VISION_PATH . 'includes/ai-handler.php';
    require_once WOO_AI_VISION_PATH . 'includes/image-processor.php';
    require_once WOO_AI_VISION_PATH . 'includes/product-creator.php';
    require_once WOO_AI_VISION_PATH . 'includes/admin-settings.php';
    require_once WOO_AI_VISION_PATH . 'includes/woo-product-metabox.php';
    require_once WOO_AI_VISION_PATH . 'includes/bulk-create.php';
    require_once WOO_AI_VISION_PATH . 'includes/woo-integration.php';
    require_once WOO_AI_VISION_PATH . 'includes/category-seo.php';
    require_once WOO_AI_VISION_PATH . 'includes/seo-settings.php';
    require_once WOO_AI_VISION_PATH . 'includes/product-seo.php';
    require_once WOO_AI_VISION_PATH . 'includes/category-generator.php';
    require_once WOO_AI_VISION_PATH . 'includes/url-importer.php';
    require_once WOO_AI_VISION_PATH . 'includes/content-templates.php';
    require_once WOO_AI_VISION_PATH . 'includes/supplier-hub.php';

    Woo_AI_Vision_Publisher_Core::get_instance();
}

class Woo_AI_Vision_Publisher_Core {
    private static $instance = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
        add_action( 'wp_ajax_woo_ai_vision_analyze', array( $this, 'handle_ajax_analyze' ) );
        add_action( 'wp_ajax_woo_ai_vision_publish', array( $this, 'handle_ajax_publish' ) );
        add_action( 'wp_ajax_woo_ai_auto_categorize', array( $this, 'handle_auto_categorize' ) );
        add_action( 'wp_ajax_woo_ai_generate_category_seo', array( $this, 'handle_category_seo' ) );
        add_action( 'wp_ajax_woo_ai_generate_product_seo', array( $this, 'handle_product_seo' ) );
        add_action( 'wp_ajax_woo_save_seo', array( $this, 'handle_metabox_seo' ) );
        add_action( 'wp_ajax_woo_ai_generate_category_tree', array( $this, 'handle_generate_category_tree' ) );
        add_action( 'wp_ajax_woo_ai_vision_upload', array( $this, 'handle_upload_image' ) );
        add_action( 'wp_ajax_woo_ai_vision_upload_direct', array( $this, 'handle_upload_image' ) );
        add_action( 'wp_ajax_woo_ai_edit_category', array( $this, 'handle_edit_category' ) );
        add_action( 'wp_ajax_woo_ai_move_category', array( $this, 'handle_move_category' ) );
        add_action( 'wp_ajax_woo_ai_delete_category', array( $this, 'handle_delete_category' ) );

        add_action( 'wp_ajax_woo_generate_desc', array( $this, 'handle_generate_desc' ) );
        add_action( 'wp_ajax_woo_ai_restore_desc', array( $this, 'handle_restore_desc' ) );
        add_action( 'wp_ajax_woo_ai_set_category_image', array( $this, 'handle_set_category_image' ) );
        add_action( 'init', array( $this, 'load_textdomain' ) );
    }

    public function load_textdomain() {
        load_plugin_textdomain( 'woo-ai-vision-publisher', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
    }

    public function register_admin_menu() {
        add_menu_page( 'الناشر الذكي', '🧠 الناشر الذكي', 'manage_options', 'woo-ai-vision-publisher', 'woo_ai_vision_render_admin_settings', 'dashicons-art', 58 );
        add_submenu_page( 'woo-ai-vision-publisher', 'إعدادات SEO', '⚙️ إعدادات SEO', 'manage_options', 'woo-ai-seo-settings', 'woo_ai_vision_render_seo_settings' );
        add_submenu_page( 'woo-ai-vision-publisher', 'SEO للتصنيفات', '🚀 SEO للتصنيفات', 'manage_options', 'woo-ai-category-seo', 'woo_ai_vision_render_category_seo' );
        add_submenu_page( 'woo-ai-vision-publisher', 'SEO للمنتجات', '🛍️ SEO للمنتجات', 'manage_options', 'woo-ai-product-seo', 'woo_ai_vision_render_product_seo' );
        add_submenu_page( 'woo-ai-vision-publisher', 'قوالب المحتوى', '📝 قوالب المحتوى', 'manage_options', 'woo-ai-content-templates', array( 'Woo_AI_Content_Templates', 'render_page' ) );

        // Supplier Hub pages are registered beside the publisher's other admin pages
        // so they remain visible under the same parent menu on all supported installs.
        add_submenu_page( 'woo-ai-vision-publisher', 'الموردون', '📦 الموردون', 'manage_options', 'woo-ai-suppliers', array( 'Woo_AI_Supplier_Hub', 'page_suppliers' ) );
        add_submenu_page( 'woo-ai-vision-publisher', 'مجموعات الموردين', '👥 مجموعات الموردين', 'manage_options', 'woo-ai-supplier-groups', array( 'Woo_AI_Supplier_Hub', 'page_groups' ) );
        add_submenu_page( 'woo-ai-vision-publisher', 'وارد الموردين', '📥 وارد الموردين', 'manage_options', 'woo-ai-supplier-inbox', array( 'Woo_AI_Supplier_Hub', 'page_inbox' ) );
        add_submenu_page( 'woo-ai-vision-publisher', 'ربط WhatsApp للموردين', '🟢 WhatsApp الموردين', 'manage_options', 'woo-ai-supplier-whatsapp', array( 'Woo_AI_Supplier_Hub', 'page_whatsapp' ) );

        add_submenu_page(
            'woo-ai-vision-publisher',
            'توليد التصنيفات',
            '🌳 شجرة التصنيفات',
            'manage_options',
            'woo-ai-category-generator',
            'woo_ai_vision_render_category_generator'
        );
    }

    public function enqueue_assets( $hook ) {
        if ( strpos( $hook, 'woo-ai-vision-publisher' ) === false && strpos( $hook, 'woo-ai-category-seo' ) === false && strpos( $hook, 'woo-ai-product-seo' ) === false && strpos( $hook, 'woo-ai-category-generator' ) === false && strpos( $hook, 'woo-ai-seo-settings' ) === false ) {
            return;
        }
        wp_enqueue_media();
        wp_enqueue_script( 'woo-ai-vision-admin', WOO_AI_VISION_URL . 'assets/admin.js', array( 'jquery' ), WOO_AI_VISION_VERSION, true );
        wp_localize_script( 'woo-ai-vision-admin', 'wooAiVision', array(
            'ajaxurl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'woo_ai_vision_ajax_nonce' ),
            'seo_nonce' => wp_create_nonce( 'woo_ai_seo_nonce' ),
        ) );
        wp_enqueue_style( 'woo-ai-vision-admin', WOO_AI_VISION_URL . 'assets/admin.css', array(), WOO_AI_VISION_VERSION );
    }

    public function handle_ajax_analyze() {
        check_ajax_referer( 'woo_ai_vision_ajax_nonce', 'nonce' );
        if ( ! current_user_can( 'edit_products' ) ) wp_send_json_error( array( 'message' => 'صلاحيات غير كافية!' ) );

        $main_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
        $attr_id = isset( $_POST['attr_attachment_id'] ) ? absint( $_POST['attr_attachment_id'] ) : 0;
        if ( ! $main_id || get_post_type( $main_id ) !== 'attachment' || ! wp_attachment_is_image( $main_id ) ) {
            wp_send_json_error( array( 'message' => 'يرجى تحديد مرفق صورة صالح للصورة الرئيسية.' ), 400 );
        }
        $main_path = get_attached_file( $main_id );
        if ( ! $main_path || ! is_readable( $main_path ) ) {
            wp_send_json_error( array( 'message' => 'ملف الصورة الرئيسية غير موجود على الخادم.' ), 400 );
        }

        $attr_path = '';
        if ( $attr_id ) {
            if ( get_post_type( $attr_id ) !== 'attachment' || ! wp_attachment_is_image( $attr_id ) ) {
                wp_send_json_error( array( 'message' => 'صورة السمات المحددة غير صالحة.' ), 400 );
            }
            $attr_path = get_attached_file( $attr_id );
            if ( ! $attr_path || ! is_readable( $attr_path ) ) {
                wp_send_json_error( array( 'message' => 'ملف صورة السمات غير موجود على الخادم.' ), 400 );
            }
        }

        $api_key = Woo_AI_Vision_Secrets::get( 'woo_ai_vision_api_key' );
        $product_data = Woo_AI_Vision_Handler::extract_product_data( $main_path, $attr_path, $api_key );

        if ( is_array( $product_data ) && isset( $product_data['error'] ) ) {
            wp_send_json_error( array( 'message' => 'فشل: ' . $product_data['error'] ) );
        }
        if ( ! is_array( $product_data ) || empty( $product_data['name'] ) || ! isset( $product_data['product_type'] ) ) {
            wp_send_json_error( array( 'message' => 'بيانات المنتج المستخرجة ناقصة (الاسم أو النوع).' ), 422 );
        }
        if ( $product_data['product_type'] === 'variable' && empty( $product_data['attributes'] ) ) {
            wp_send_json_error( array( 'message' => 'المنتج متغير لكن لم يتم العثور على سمات.' ), 422 );
        }
        wp_send_json_success( $product_data );
    }

    public function handle_ajax_publish() {
        check_ajax_referer( 'woo_ai_vision_ajax_nonce', 'nonce' );
        if ( ! current_user_can( 'edit_products' ) ) wp_send_json_error( array( 'message' => 'صلاحيات غير كافية!' ) );

        $name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
        $description = isset( $_POST['description'] ) ? wp_kses_post( wp_unslash( $_POST['description'] ) ) : '';
        $price = isset( $_POST['price'] ) ? wc_format_decimal( wp_unslash( $_POST['price'] ) ) : '0';
        $categories = isset( $_POST['categories'] ) ? json_decode( wp_unslash( $_POST['categories'] ), true ) : array();
        if ( ! is_array( $categories ) ) $categories = array();
        $attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
        $sku = isset( $_POST['sku'] ) ? sanitize_text_field( wp_unslash( $_POST['sku'] ) ) : '';
        $gallery_ids = array();
        if ( isset( $_POST['gallery_ids'] ) ) {
            $raw_gallery = wp_unslash( $_POST['gallery_ids'] );
            if ( is_string( $raw_gallery ) ) {
                $decoded = json_decode( $raw_gallery, true );
                $raw_gallery = is_array( $decoded ) ? $decoded : explode( ',', $raw_gallery );
            }
            if ( is_array( $raw_gallery ) ) {
                foreach ( $raw_gallery as $gid ) {
                    $gid = absint( $gid );
                    if ( $gid && $gid !== $attachment_id && ! in_array( $gid, $gallery_ids, true ) ) {
                        $gallery_ids[] = $gid;
                    }
                    if ( count( $gallery_ids ) >= 20 ) {
                        break;
                    }
                }
            }
        }

        if ( empty( $name ) ) wp_send_json_error( array( 'message' => 'اسم المنتج مطلوب!' ) );
        if ( $attachment_id && ( get_post_type( $attachment_id ) !== 'attachment' || ! wp_attachment_is_image( $attachment_id ) ) ) {
            wp_send_json_error( array( 'message' => 'معرّف صورة المنتج غير صالح.' ), 400 );
        }

        $product_type = isset( $_POST['product_type'] ) ? sanitize_text_field( wp_unslash( $_POST['product_type'] ) ) : 'simple';
        $attributes_json = isset( $_POST['attributes'] ) ? wp_unslash( $_POST['attributes'] ) : '[]';
        $attributes = json_decode( $attributes_json, true );
        if ( ! is_array( $attributes ) ) $attributes = array();

        $product_data = array(
            'name' => $name, 'description' => $description, 'price' => $price,
            'categories' => $categories, 'sku' => $sku, 'product_type' => $product_type, 'attributes' => $attributes,
        );

        $status = isset( $_POST['status'] ) && ! empty( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : get_option( 'woo_ai_vision_default_status', 'draft' );
        if ( $status === 'publish' && ! current_user_can( 'publish_products' ) ) {
            wp_send_json_error( array( 'message' => 'لا تملك صلاحية نشر المنتجات مباشرة.' ), 403 );
        }
        $product_id = Woo_AI_Vision_Product_Creator::create_woocommerce_product( $product_data, $attachment_id, $status, $gallery_ids );

        if ( ! $product_id || is_wp_error( $product_id ) ) {
            $msg = is_wp_error( $product_id ) ? $product_id->get_error_message() : 'فشل في إدراج المنتج.';
            wp_send_json_error( array( 'message' => $msg ) );
        }
        wp_send_json_success( array( 'product_id' => $product_id, 'edit_url' => get_edit_post_link( $product_id, 'raw' ), 'status' => $status ) );
    }

    public function handle_category_seo() {
        check_ajax_referer( 'woo_ai_seo_nonce', 'nonce' );
        if ( ! current_user_can( 'edit_products' ) ) wp_send_json_error( array( 'message' => 'صلاحيات غير كافية' ) );
        if ( get_option( 'woo_ai_seo_enable', 'yes' ) !== 'yes' ) {
            wp_send_json_error( array( 'message' => 'وحدة SEO معطلة من إعدادات الإضافة.' ), 403 );
        }

        $term_id = isset( $_POST['term_id'] ) ? absint( $_POST['term_id'] ) : 0;
        $term = $term_id ? get_term( $term_id, 'product_cat' ) : null;
        if ( ! $term || is_wp_error( $term ) ) {
            wp_send_json_error( array( 'message' => 'التصنيف المحدد غير صالح.' ), 400 );
        }
        $cat_name = $term->name;

        $provider = get_option( 'woo_ai_vision_provider', 'newapi' );
        $api_key = Woo_AI_Vision_Secrets::get( 'woo_ai_vision_api_key' );
        $newapi_url = get_option( 'woo_ai_vision_newapi_url', '' );
        $newapi_key = Woo_AI_Vision_Secrets::get( 'woo_ai_vision_newapi_key' );

        $seo_data = Woo_AI_Vision_Handler::generate_category_seo( $cat_name, $api_key, $provider, $newapi_url, $newapi_key );
        if ( ! is_array( $seo_data ) || ! empty( $seo_data['error'] ) ) {
            wp_send_json_error( array( 'message' => $seo_data['error'] ?? 'فشل التوليد.' ), 502 );
        }
        foreach ( array( 'title', 'description', 'keyword' ) as $required_key ) {
            if ( empty( $seo_data[ $required_key ] ) || ! is_scalar( $seo_data[ $required_key ] ) ) {
                wp_send_json_error( array( 'message' => 'استجابة SEO للتصنيف ناقصة؛ لم يتم حفظها.' ), 422 );
            }
        }
        $seo_data['title'] = sanitize_text_field( (string) $seo_data['title'] );
        $seo_data['description'] = sanitize_textarea_field( (string) $seo_data['description'] );
        $seo_data['keyword'] = sanitize_text_field( (string) $seo_data['keyword'] );
        $seo_title_length = function_exists( 'mb_strlen' ) ? mb_strlen( $seo_data['title'], 'UTF-8' ) : strlen( $seo_data['title'] );
        $seo_keyword_words = preg_split( '/\\s+/u', trim( $seo_data['keyword'] ) );
        if ( $seo_title_length > 60 || ! $seo_keyword_words || count( $seo_keyword_words ) > 4 ) {
            wp_send_json_error( array( 'message' => 'عنوان التصنيف أو الكلمة المفتاحية خارج الحدود المسموحة.' ), 422 );
        }

        update_term_meta( $term_id, 'rank_math_title', sanitize_text_field( $seo_data['title'] ?? '' ) );
        update_term_meta( $term_id, 'rank_math_description', sanitize_textarea_field( $seo_data['description'] ?? '' ) );
        update_term_meta( $term_id, 'rank_math_focus_keyword', sanitize_text_field( $seo_data['keyword'] ?? $cat_name ) );
        
        wp_send_json_success( array( 'title' => $seo_data['title'] ?? '' ) );
    }

    public function handle_product_seo() {
        check_ajax_referer( 'woo_ai_seo_nonce', 'nonce' );
        $this->save_generated_product_seo( true );
    }

    public function handle_metabox_seo() {
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'woo_ai_seo_nonce' ) ) {
            wp_send_json_error( array( 'message' => 'فشل التحقق الأمني.' ) );
        }
        $this->save_generated_product_seo( false );
    }

    private function save_generated_product_seo( $require_submitted_name ) {
        if ( ! current_user_can( 'edit_products' ) ) {
            wp_send_json_error( array( 'message' => 'صلاحيات غير كافية.' ) );
        }
        if ( get_option( 'woo_ai_seo_enable', 'yes' ) !== 'yes' ) {
            wp_send_json_error( array( 'message' => 'وحدة SEO معطلة من إعدادات الإضافة.' ), 403 );
        }

        $product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
        if ( ! $product_id || get_post_type( $product_id ) !== 'product' || ! current_user_can( 'edit_post', $product_id ) ) {
            wp_send_json_error( array( 'message' => 'المنتج غير صالح أو لا تملك صلاحية تعديله.' ), 400 );
        }

        if ( $require_submitted_name ) {
            $submitted_name = isset( $_POST['product_name'] ) ? sanitize_text_field( wp_unslash( $_POST['product_name'] ) ) : '';
            if ( $submitted_name === '' ) {
                wp_send_json_error( array( 'message' => 'المنتج غير صالح أو لا تملك صلاحية تعديله.' ), 400 );
            }
        }

        $product_name = get_the_title( $product_id );
        if ( $product_name === '' ) {
            wp_send_json_error( array( 'message' => 'اسم المنتج فارغ.' ) );
        }

        $provider = get_option( 'woo_ai_vision_provider', 'newapi' );
        $api_key = Woo_AI_Vision_Secrets::get( 'woo_ai_vision_api_key' );
        $newapi_url = get_option( 'woo_ai_vision_newapi_url', '' );
        $newapi_key = Woo_AI_Vision_Secrets::get( 'woo_ai_vision_newapi_key' );

        $seo_data = Woo_AI_Vision_Handler::generate_product_seo( $product_name, $api_key, $provider, $newapi_url, $newapi_key );
        if ( ! is_array( $seo_data ) || ! empty( $seo_data['error'] ) ) {
            wp_send_json_error( array( 'message' => $seo_data['error'] ?? 'فشل التوليد.' ) );
        }

        foreach ( array( 'title', 'description', 'keyword' ) as $required_key ) {
            if ( empty( $seo_data[ $required_key ] ) || ! is_scalar( $seo_data[ $required_key ] ) ) {
                wp_send_json_error( array( 'message' => 'استجابة SEO ناقصة؛ لم يتم حفظ أي بيانات.' ), 422 );
            }
        }
        $seo_data['title'] = sanitize_text_field( (string) $seo_data['title'] );
        $seo_data['description'] = sanitize_textarea_field( (string) $seo_data['description'] );
        $seo_data['keyword'] = sanitize_text_field( (string) $seo_data['keyword'] );
        $title_length = function_exists( 'mb_strlen' ) ? mb_strlen( $seo_data['title'], 'UTF-8' ) : strlen( $seo_data['title'] );
        $keyword_words = preg_split( '/\\s+/u', trim( $seo_data['keyword'] ) );
        $desc_length = function_exists( 'mb_strlen' ) ? mb_strlen( $seo_data['description'], 'UTF-8' ) : strlen( $seo_data['description'] );
        if ( $title_length > 60 || $desc_length > 160 || ! $keyword_words || count( $keyword_words ) > 4 ) {
            wp_send_json_error( array( 'message' => 'عنوان SEO يجب ألا يتجاوز 60 حرفاً، الوصف 160 حرفاً، والكلمة المفتاحية 4 كلمات.' ), 422 );
        }

        update_post_meta( $product_id, 'rank_math_title', $seo_data['title'] );
        update_post_meta( $product_id, 'rank_math_description', $seo_data['description'] );
        update_post_meta( $product_id, 'rank_math_focus_keyword', $seo_data['keyword'] );

        wp_send_json_success( array( 'title' => $seo_data['title'] ) );
    }

    // 🌟 هذا هو الكود الكامل لدالة حفظ الوصف التي كنت تبحث عنها
    public function handle_generate_desc() {
        set_time_limit(300);
        ini_set('memory_limit', '1024M');
        
        try {
            check_ajax_referer( 'woo_ai_vision_ajax_nonce', 'nonce' );
            if ( ! current_user_can( 'edit_products' ) ) wp_send_json_error( array( 'message' => 'صلاحيات غير كافية' ) );
        if ( get_option( 'woo_ai_seo_enable', 'yes' ) !== 'yes' ) {
            wp_send_json_error( array( 'message' => 'وحدة SEO معطلة من إعدادات الإضافة.' ), 403 );
        }

            $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
            $product_name = isset($_POST['product_name']) ? sanitize_text_field( wp_unslash( $_POST['product_name'] ) ) : '';
            if ( ! $product_id || get_post_type( $product_id ) !== 'product' || ! current_user_can( 'edit_post', $product_id ) || empty( $product_name ) ) {
                wp_send_json_error( array( 'message' => 'المنتج غير صالح أو لا تملك صلاحية تعديله.' ), 400 );
            }

            $provider = get_option( 'woo_ai_vision_provider', 'newapi' );
            $api_key = Woo_AI_Vision_Secrets::get( 'woo_ai_vision_api_key' );
            $newapi_url = get_option( 'woo_ai_vision_newapi_url', '' );
            $newapi_key = Woo_AI_Vision_Secrets::get( 'woo_ai_vision_newapi_key' );

            $content_data = Woo_AI_Vision_Handler::generate_cosmetics_content( $product_id, $product_name, $api_key, $provider, $newapi_url, $newapi_key );

            if ( ! is_array( $content_data ) || ! empty( $content_data['error'] ) ||
                empty( $content_data['long_description'] ) || empty( $content_data['short_description'] ) ||
                empty( $content_data['seo_title'] ) || empty( $content_data['seo_description'] ) || empty( $content_data['focus_keyword'] ) ) {
                $message = ( is_array( $content_data ) && ! empty( $content_data['error'] ) )
                    ? $content_data['error']
                    : 'استجابة التوليد ناقصة؛ لم يتم تعديل المنتج.';
                wp_send_json_error( array( 'message' => $message ), 422 );
            }
            $content_data['seo_title'] = sanitize_text_field( (string) $content_data['seo_title'] );
            $content_data['seo_description'] = sanitize_textarea_field( (string) $content_data['seo_description'] );
            $content_data['focus_keyword'] = sanitize_text_field( (string) $content_data['focus_keyword'] );
            $seo_title_len = function_exists( 'mb_strlen' ) ? mb_strlen( $content_data['seo_title'], 'UTF-8' ) : strlen( $content_data['seo_title'] );
            $seo_desc_len = function_exists( 'mb_strlen' ) ? mb_strlen( $content_data['seo_description'], 'UTF-8' ) : strlen( $content_data['seo_description'] );
            $seo_kw_words = preg_split( '/\\s+/u', trim( $content_data['focus_keyword'] ) );
            if ( $seo_title_len > 60 || $seo_desc_len > 160 || ! $seo_kw_words || count( $seo_kw_words ) > 4 ) {
                wp_send_json_error( array( 'message' => 'عنوان SEO يجب ألا يتجاوز 60 حرفاً، الوصف 160 حرفاً، والكلمة المفتاحية 4 كلمات.' ), 422 );
            }

            $old_content = get_post_field( 'post_content', $product_id );
            $old_excerpt = get_post_field( 'post_excerpt', $product_id );
            if ( ! empty( $old_content ) && ! metadata_exists( 'post', $product_id, '_woo_ai_content_backup' ) ) {
                update_post_meta( $product_id, '_woo_ai_content_backup', $old_content );
            }
            if ( ! empty( $old_excerpt ) && ! metadata_exists( 'post', $product_id, '_woo_ai_excerpt_backup' ) ) {
                update_post_meta( $product_id, '_woo_ai_excerpt_backup', $old_excerpt );
            }

            // 🌟 تحديث المنتج بالوصفين الجديدين (هذا هو الكود المفقود)
            $update_result = wp_update_post( array(
                'ID'           => $product_id,
                'post_content' => wp_kses_post( $content_data['long_description'] ),
                'post_excerpt' => wp_kses_post( $content_data['short_description'] )
            ), true );

            if ( is_wp_error( $update_result ) ) {
                wp_send_json_error( array( 'message' => 'فشل تحديث المنتج في قاعدة البيانات: ' . $update_result->get_error_message() ) );
            }

            // حفظ عنوان السيو والكلمة المفتاحية في Rank Math
            update_post_meta( $product_id, 'rank_math_title', sanitize_text_field( $content_data['seo_title'] ) );
            update_post_meta( $product_id, 'rank_math_description', sanitize_textarea_field( $content_data['seo_description'] ) );
            update_post_meta( $product_id, 'rank_math_focus_keyword', sanitize_text_field( $content_data['focus_keyword'] ) );

            // حفظ النص البديل للصورة (Alt Text) الذي ولده الذكاء الاصطناعي
            if ( ! empty( $content_data['image_alt'] ) ) {
                $image_id = get_post_thumbnail_id( $product_id );
                if ( $image_id ) {
                    update_post_meta( $image_id, '_wp_attachment_image_alt', sanitize_text_field( $content_data['image_alt'] ) );
                }
            }

            wp_send_json_success( $content_data );

        } catch ( Throwable $e ) {
            if ( function_exists( 'wc_get_logger' ) ) {
                wc_get_logger()->error( 'AI description generation failed: ' . $e->getMessage(), array( 'source' => 'woo-ai-vision-publisher' ) );
            }
            wp_send_json_error( array( 'message' => 'حدث خطأ داخلي أثناء توليد الوصف. راجع سجل WooCommerce لمزيد من التفاصيل.' ), 500 );
        }
    }

    public function handle_restore_desc() {
        check_ajax_referer( 'woo_ai_vision_ajax_nonce', 'nonce' );
        if ( ! current_user_can( 'edit_products' ) ) {
            wp_send_json_error( array( 'message' => 'صلاحيات غير كافية.' ), 403 );
        }
        $product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
        if ( ! $product_id || get_post_type( $product_id ) !== 'product' || ! current_user_can( 'edit_post', $product_id ) ) {
            wp_send_json_error( array( 'message' => 'المنتج غير صالح أو لا تملك صلاحية تعديله.' ), 400 );
        }
        $has_content = metadata_exists( 'post', $product_id, '_woo_ai_content_backup' );
        $has_excerpt = metadata_exists( 'post', $product_id, '_woo_ai_excerpt_backup' );
        if ( ! $has_content && ! $has_excerpt ) {
            wp_send_json_error( array( 'message' => 'لا توجد نسخة احتياطية محفوظة لهذا المنتج.' ), 404 );
        }
        $backup_content = $has_content ? get_post_meta( $product_id, '_woo_ai_content_backup', true ) : '';
        $backup_excerpt = $has_excerpt ? get_post_meta( $product_id, '_woo_ai_excerpt_backup', true ) : '';
        $update_data = array( 'ID' => $product_id );
        if ( $has_content ) {
            $update_data['post_content'] = $backup_content;
        }
        if ( $has_excerpt ) {
            $update_data['post_excerpt'] = $backup_excerpt;
        }
        $update = wp_update_post( $update_data, true );
        if ( is_wp_error( $update ) ) {
            wp_send_json_error( array( 'message' => 'تعذرت استعادة الوصف: ' . $update->get_error_message() ), 500 );
        }
        delete_post_meta( $product_id, '_woo_ai_content_backup' );
        delete_post_meta( $product_id, '_woo_ai_excerpt_backup' );
        wp_send_json_success( array(
            'message'           => 'تمت استعادة الوصف السابق بنجاح.',
            'long_description'  => $backup_content,
            'short_description' => $backup_excerpt,
        ) );
    }

    public function handle_set_category_image() {
        check_ajax_referer( 'woo_ai_seo_nonce', 'nonce' );
        if ( ! current_user_can( 'edit_products' ) ) wp_send_json_error( array( 'message' => 'صلاحيات غير كافية' ) );

        $term_id = isset($_POST['term_id']) ? absint($_POST['term_id']) : 0;
        $image_id = isset($_POST['image_id']) ? absint($_POST['image_id']) : 0;
        if ( ! $term_id || ! term_exists( $term_id, 'product_cat' ) ) {
            wp_send_json_error( array( 'message' => 'التصنيف المحدد غير صالح.' ), 400 );
        }
        if ( ! $image_id || get_post_type( $image_id ) !== 'attachment' || ! wp_attachment_is_image( $image_id ) ) {
            wp_send_json_error( array( 'message' => 'يجب اختيار ملف صورة صالح من مكتبة الوسائط.' ), 400 );
        }

        update_term_meta( $term_id, 'thumbnail_id', $image_id );
        wp_send_json_success( array( 'message' => 'تم الحفظ.' ) );
    }

    public function handle_generate_category_tree() {
        set_time_limit(600);
        ini_set('memory_limit', '512M');
        
        try {
            check_ajax_referer( 'woo_ai_seo_nonce', 'nonce' );
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( array( 'message' => 'صلاحيات غير كافية' ) );
            }

            $parent_id = isset( $_POST['parent_id'] ) ? absint( $_POST['parent_id'] ) : 0;
            $parent_name = isset( $_POST['parent_name'] ) ? sanitize_text_field( wp_unslash( $_POST['parent_name'] ) ) : '';
            if ( ! $parent_id || empty( $parent_name ) ) {
                wp_send_json_error( array( 'message' => 'بيانات ناقصة: parent_id=' . $parent_id . ', name=' . $parent_name ) );
            }

            $api_key = Woo_AI_Vision_Secrets::get( 'woo_ai_vision_api_key' );
            $provider = get_option( 'woo_ai_vision_provider', 'newapi' );
            $newapi_url = get_option( 'woo_ai_vision_newapi_url', '' );
            $newapi_key = Woo_AI_Vision_Secrets::get( 'woo_ai_vision_newapi_key' );

            // سؤال الذكاء الاصطناعي عن الهيكل
            $tree = Woo_AI_Vision_Handler::generate_category_hierarchy( $parent_name, $api_key, $provider, $newapi_url, $newapi_key );

            if ( ! is_array( $tree ) ) {
                wp_send_json_error( array( 'message' => 'الذكاء الاصطناعي أعاد استجابة غير صالحة.' ) );
            }
            if ( isset( $tree['error'] ) ) {
                wp_send_json_error( array( 'message' => 'خطأ من الذكاء الاصطناعي: ' . $tree['error'] ) );
            }

            $created = 0;
            $seo_generated = 0;

            // الدالة المساعدة لإنشاء تصنيف + سيو
            $create_term_with_seo = function( $name, $parent ) use ( &$created, &$seo_generated, $api_key, $provider, $newapi_url, $newapi_key ) {
                $name = sanitize_text_field( $name );
                if ( empty( $name ) ) return 0;

                $term = term_exists( $name, 'product_cat', $parent );
                if ( $term ) {
                    return is_array( $term ) ? (int) $term['term_id'] : (int) $term;
                }

                $new_term = wp_insert_term( $name, 'product_cat', array( 'parent' => $parent ) );
                if ( is_wp_error( $new_term ) ) {
                    error_log( 'AI Vision: Failed to insert category: ' . $name . ' - ' . $new_term->get_error_message() );
                    return 0;
                }

                $new_id = (int) $new_term['term_id'];
                $created++;

                // توليد SEO
                $seo_data = Woo_AI_Vision_Handler::generate_category_seo( $name, $api_key, $provider, $newapi_url, $newapi_key );
                if ( is_array( $seo_data ) && ! isset( $seo_data['error'] ) && ! empty( $seo_data['title'] ) ) {
                    update_term_meta( $new_id, 'rank_math_title', sanitize_text_field( $seo_data['title'] ) );
                    update_term_meta( $new_id, 'rank_math_description', sanitize_textarea_field( $seo_data['description'] ) );
                    update_term_meta( $new_id, 'rank_math_focus_keyword', sanitize_text_field( $seo_data['keyword'] ) );
                    $seo_generated++;
                }

                return $new_id;
            };

            // معالجة كل تصنيف فرعي
            foreach ( $tree as $subcat ) {
                if ( ! is_array( $subcat ) || empty( $subcat['name'] ) ) continue;

                $sub_id = $create_term_with_seo( $subcat['name'], $parent_id );
                if ( ! $sub_id ) continue;

                // معالجة التصنيفات الدقيقة
                if ( ! empty( $subcat['children'] ) && is_array( $subcat['children'] ) ) {
                    foreach ( $subcat['children'] as $child ) {
                        if ( ! is_array( $child ) || empty( $child['name'] ) ) continue;
                        $create_term_with_seo( $child['name'], $sub_id );
                    }
                }
            }

            wp_send_json_success( array(
                'message' => 'تم إنشاء ' . $created . ' تصنيف جديد، وتم توليد السيو لـ ' . $seo_generated . ' تصنيف.'
            ) );

        } catch ( Throwable $e ) {
            error_log( 'AI Vision Category Tree Error: ' . $e->getMessage() . ' | Line: ' . $e->getLine() );
            wp_send_json_error( array( 'message' => 'خطأ داخلي: ' . $e->getMessage() ) );
        }
    }


    public function handle_edit_category() {
        check_ajax_referer( 'woo_ai_seo_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_product_terms' ) ) wp_send_json_error( array( 'message' => 'صلاحيات غير كافية.' ) );

        $term_id = isset($_POST['term_id']) ? absint($_POST['term_id']) : 0;
        $new_name = isset($_POST['new_name']) ? sanitize_text_field( wp_unslash( $_POST['new_name'] ) ) : '';

        if ( ! $term_id || empty( $new_name ) ) wp_send_json_error( array( 'message' => 'بيانات ناقصة.' ) );

        $updated = wp_update_term( $term_id, 'product_cat', array( 'name' => $new_name ) );
        if ( is_wp_error( $updated ) ) {
            wp_send_json_error( array( 'message' => $updated->get_error_message() ) );
        }
        wp_send_json_success( array( 'message' => 'تم تعديل الاسم بنجاح.' ) );
    }

    public function handle_move_category() {
        check_ajax_referer( 'woo_ai_seo_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_product_terms' ) ) wp_send_json_error( array( 'message' => 'صلاحيات غير كافية.' ) );

        $term_id = isset($_POST['term_id']) ? absint($_POST['term_id']) : 0;
        $new_parent_id = isset($_POST['new_parent_id']) ? absint($_POST['new_parent_id']) : 0;

        if ( ! $term_id ) wp_send_json_error( array( 'message' => 'بيانات ناقصة.' ) );
        if ( $term_id === $new_parent_id ) wp_send_json_error( array( 'message' => 'لا يمكن نقل التصنيف إلى نفسه.' ) );

        $updated = wp_update_term( $term_id, 'product_cat', array( 'parent' => $new_parent_id ) );
        if ( is_wp_error( $updated ) ) {
            wp_send_json_error( array( 'message' => $updated->get_error_message() ) );
        }
        wp_send_json_success( array( 'message' => 'تم نقل التصنيف بنجاح.' ) );
    }

    public function handle_delete_category() {
        check_ajax_referer( 'woo_ai_seo_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_product_terms' ) ) wp_send_json_error( array( 'message' => 'صلاحيات غير كافية.' ) );

        $term_id = isset($_POST['term_id']) ? absint($_POST['term_id']) : 0;
        $default_cat_id = (int) get_option( 'default_product_cat' );

        if ( ! $term_id ) wp_send_json_error( array( 'message' => 'بيانات ناقصة.' ) );
        if ( $term_id === $default_cat_id ) wp_send_json_error( array( 'message' => 'لا يمكن حذف التصنيف الافتراضي للمتجر.' ) );

        $deleted = wp_delete_term( $term_id, 'product_cat' );
        if ( is_wp_error( $deleted ) ) {
            wp_send_json_error( array( 'message' => $deleted->get_error_message() ) );
        }
        if ( ! $deleted ) {
            wp_send_json_error( array( 'message' => 'فشل حذف التصنيف.' ) );
        }
        wp_send_json_success( array( 'message' => 'تم حذف التصنيف بنجاح.' ) );
    }


    public function handle_upload_image() {
        check_ajax_referer( 'woo_ai_vision_ajax_nonce', 'nonce' );
        if ( ! current_user_can( 'upload_files' ) ) {
            wp_send_json_error( array( 'message' => 'لا تملك صلاحية رفع الملفات.' ), 403 );
        }
        if ( empty( $_FILES['file'] ) || ! isset( $_FILES['file']['error'] ) || (int) $_FILES['file']['error'] !== UPLOAD_ERR_OK ) {
            wp_send_json_error( array( 'message' => 'لم يصل ملف صالح للرفع.' ), 400 );
        }
        $file = $_FILES['file'];
        $max_size = min( wp_max_upload_size(), 12 * MB_IN_BYTES );
        if ( empty( $file['size'] ) || (int) $file['size'] > $max_size ) {
            wp_send_json_error( array( 'message' => 'حجم الصورة يتجاوز الحد المسموح.' ), 413 );
        }
        $checked = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'] );
        $allowed_mimes = array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' );
        if ( empty( $checked['type'] ) || ! in_array( $checked['type'], $allowed_mimes, true ) ) {
            wp_send_json_error( array( 'message' => 'نوع الملف غير مدعوم. استخدم JPG أو PNG أو WebP أو GIF.' ), 415 );
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $attachment_id = media_handle_upload( 'file', 0 );
        if ( is_wp_error( $attachment_id ) ) {
            wp_send_json_error( array( 'message' => 'فشل رفع الصورة: ' . $attachment_id->get_error_message() ), 400 );
        }
        if ( ! wp_attachment_is_image( $attachment_id ) ) {
            wp_delete_attachment( $attachment_id, true );
            wp_send_json_error( array( 'message' => 'الملف المرفوع ليس صورة صالحة.' ), 415 );
        }
        wp_send_json_success( array( 'attachment_id' => (int) $attachment_id, 'url' => wp_get_attachment_url( $attachment_id ) ) );
    }

}
