<?php
/**
 * صفحة إنشاء دفعة منتجات بالذكاء الاصطناعي
 */

defined( 'ABSPATH' ) || exit;

class Woo_AI_Vision_Bulk_Create {

    public static function init() {
        add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 100 );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
        add_action( 'wp_ajax_woo_ai_bulk_analyze', array( __CLASS__, 'ajax_analyze_one' ) );
        add_action( 'wp_ajax_woo_ai_bulk_publish', array( __CLASS__, 'ajax_publish_one' ) );
        add_action( 'wp_ajax_woo_ai_vision_upload', array( __CLASS__, 'ajax_upload_image' ) );
        
        // Background processing actions
        add_action( 'wp_ajax_woo_ai_bulk_start_import', array( __CLASS__, 'ajax_start_bulk_import' ) );
        add_action( 'wp_ajax_woo_ai_bulk_get_progress', array( __CLASS__, 'ajax_get_bulk_progress' ) );
        add_action( 'wp_ajax_woo_ai_bulk_cancel', array( __CLASS__, 'ajax_cancel_bulk_import' ) );
        
        // Cron for background processing
        add_action( 'woo_ai_process_bulk_queue', array( __CLASS__, 'process_bulk_queue' ) );
        add_action( 'woo_ai_process_bulk_publish', array( __CLASS__, 'process_bulk_publish' ) );
        
        // Schedule cleanup
        add_action( 'woo_ai_bulk_cleanup_old_jobs', array( __CLASS__, 'cleanup_old_jobs' ) );
        if ( ! wp_next_scheduled( 'woo_ai_bulk_cleanup_old_jobs' ) ) {
            wp_schedule_event( time(), 'daily', 'woo_ai_bulk_cleanup_old_jobs' );
        }
    }

    public static function add_menu() {
        add_submenu_page(
            'edit.php?post_type=product',
            '📦 إنشاء دفعة منتجات',
            '📦 إنشاء دفعة منتجات',
            'manage_options',
            'woo-ai-bulk-create',
            array( __CLASS__, 'render_page' ),
            98
        );
    }

    public static function enqueue( $hook ) {
        if ( strpos( $hook, 'woo-ai-bulk-create' ) === false ) {
            return;
        }

        wp_enqueue_media();

        wp_enqueue_script(
            'woo-ai-bulk',
            plugins_url( 'assets/bulk-create.js', dirname( __FILE__ ) . '/../woo-ai-vision-publisher.php' ),
            array( 'jquery' ),
            WOO_AI_VISION_VERSION,
            true
        );

        wp_enqueue_style(
            'woo-ai-bulk',
            plugins_url( 'assets/bulk-create.css', dirname( __FILE__ ) . '/../woo-ai-vision-publisher.php' ),
            array(),
            WOO_AI_VISION_VERSION
        );

        wp_localize_script( 'woo-ai-bulk', 'wooAiBulk', array(
            'ajaxurl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'woo_ai_vision_ajax_nonce' ),
            'l10n'    => array(
                'analyzing'     => 'جاري التحليل...',
                'analyzeFailed' => 'فشل التحليل',
                'publishing'    => 'جاري النشر...',
                'publishFailed' => 'فشل النشر',
                'confirm'       => 'هل أنت متأكد؟',
            ),
        ) );
    }

    public static function ajax_upload_image() {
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
            wp_send_json_error( array( 'message' => 'نوع الملف غير مدعوم.' ), 415 );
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
        wp_send_json_success( array(
            'attachment_id' => (int) $attachment_id,
            'url'           => wp_get_attachment_url( $attachment_id ),
        ) );
    }

    public static function ajax_analyze_one() {
        check_ajax_referer( 'woo_ai_vision_ajax_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'صلاحيات غير كافية.' ), 403 );
        }
        $attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
        if ( ! $attachment_id || get_post_type( $attachment_id ) !== 'attachment' || ! wp_attachment_is_image( $attachment_id ) ) {
            wp_send_json_error( array( 'message' => 'الصورة المحددة غير صالحة.' ), 400 );
        }
        $file_path = get_attached_file( $attachment_id );
        if ( ! $file_path || ! is_readable( $file_path ) ) {
            wp_send_json_error( array( 'message' => 'ملف الصورة غير موجود أو غير قابل للقراءة.' ), 400 );
        }
        $provider = get_option( 'woo_ai_vision_provider', 'newapi' );
        $api_key = trim( (string) Woo_AI_Vision_Secrets::get( 'woo_ai_vision_api_key' ) );
        $newapi_url = trim( (string) get_option( 'woo_ai_vision_newapi_url', '' ) );
        $newapi_key = trim( (string) Woo_AI_Vision_Secrets::get( 'woo_ai_vision_newapi_key' ) );
        if ( ( $provider === 'gemini' && $api_key === '' ) || ( $provider !== 'gemini' && ( $newapi_url === '' || $newapi_key === '' ) ) ) {
            wp_send_json_error( array( 'message' => $provider === 'gemini' ? 'مفتاح Gemini API غير مُعدّ.' : 'يرجى ضبط رابط البوابة ومفتاح New API.' ), 400 );
        }
        $product_data = Woo_AI_Vision_Handler::extract_product_data( $file_path, '', $api_key );
        if ( is_array( $product_data ) && isset( $product_data['error'] ) ) {
            wp_send_json_error( array( 'message' => $product_data['error'] ), 400 );
        }
        if ( ! is_array( $product_data ) || empty( $product_data['name'] ) ) {
            wp_send_json_error( array( 'message' => 'فشل في تحليل الصورة.' ), 502 );
        }
        $product_data['attachment_id'] = $attachment_id;
        wp_send_json_success( $product_data );
    }

    public static function ajax_publish_one() {
        check_ajax_referer( 'woo_ai_vision_ajax_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'صلاحيات غير كافية.' ), 403 );
        }
        $attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
        $name          = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
        $description   = isset( $_POST['description'] ) ? wp_kses_post( wp_unslash( $_POST['description'] ) ) : '';
        $price         = isset( $_POST['price'] ) ? sanitize_text_field( wp_unslash( $_POST['price'] ) ) : '';
        $category      = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
        $sku            = isset( $_POST['sku'] ) ? sanitize_text_field( wp_unslash( $_POST['sku'] ) ) : '';
        $product_type   = isset( $_POST['product_type'] ) ? sanitize_key( wp_unslash( $_POST['product_type'] ) ) : 'simple';
        $attributes_json = isset( $_POST['attributes'] ) ? wp_unslash( $_POST['attributes'] ) : '[]';
        $attributes = json_decode( $attributes_json, true );
        $status = isset( $_POST['status'] ) && ! empty( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : get_option( 'woo_ai_vision_default_status', 'draft' );

        if ( $name === '' ) {
            wp_send_json_error( array( 'message' => 'اسم المنتج مطلوب.' ), 400 );
        }
        if ( ! in_array( $status, array( 'draft', 'pending', 'publish' ), true ) ) {
            $status = 'draft';
        }
        if ( $status === 'publish' && ! current_user_can( 'publish_products' ) ) {
            wp_send_json_error( array( 'message' => 'لا تملك صلاحية نشر المنتجات مباشرة.' ), 403 );
        }
        if ( ! in_array( $product_type, array( 'simple', 'variable' ), true ) || ! is_array( $attributes ) ) {
            wp_send_json_error( array( 'message' => 'نوع المنتج أو السمات غير صالحة.' ), 400 );
        }
        if ( $product_type === 'variable' && empty( $attributes ) ) {
            wp_send_json_error( array( 'message' => 'المنتج المتغير يحتاج إلى سمات وقيم.' ), 400 );
        }
        if ( $attachment_id && ( get_post_type( $attachment_id ) !== 'attachment' || ! wp_attachment_is_image( $attachment_id ) ) ) {
            wp_send_json_error( array( 'message' => 'الصورة المحددة غير صالحة.' ), 400 );
        }

        $product_data = array(
            'name' => $name,
            'description' => $description,
            'price' => $price,
            'category' => $category,
            'sku' => $sku,
            'product_type' => $product_type,
            'attributes' => $attributes,
        );
        $product_id = Woo_AI_Vision_Product_Creator::create_woocommerce_product( $product_data, $attachment_id, $status );
        if ( is_wp_error( $product_id ) ) {
            wp_send_json_error( array( 'message' => $product_id->get_error_message(), 'code' => $product_id->get_error_code() ), 400 );
        }
        if ( ! $product_id ) {
            wp_send_json_error( array( 'message' => 'فشل في إنشاء المنتج.' ), 500 );
        }
        wp_send_json_success( array(
            'product_id' => (int) $product_id,
            'edit_url' => get_edit_post_link( $product_id, 'raw' ),
            'view_url' => get_permalink( $product_id ),
            'status' => $status,
        ) );
    }

    /**
     * Return approved VMP vendors for the bulk-import selector.
     * Uses the same VMP tables and status convention as VMP Quick Vendor Publish.
     */
    private static function get_approved_vmp_vendors() {
        global $wpdb;
        $table = $wpdb->prefix . 'vmp_vendors';
        $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
        if ( $exists !== $table ) {
            return array();
        }
        $vendors = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, store_name FROM {$table} WHERE status = %s ORDER BY store_name ASC",
                'approved'
            )
        );
        return is_array( $vendors ) ? $vendors : array();
    }

    /**
     * Attach a newly-created WooCommerce product to an approved VMP vendor.
     * Mirrors VMP Quick Vendor Publish: vmp_vendor_products + _vendor_id.
     */
    private static function assign_product_to_vmp_vendor( $product_id, $vendor_id ) {
        global $wpdb;
        $product_id = absint( $product_id );
        $vendor_id  = absint( $vendor_id );
        if ( ! $product_id || ! $vendor_id ) {
            return new WP_Error( 'woo_ai_vmp_invalid_assignment', 'معرّف المنتج أو البائع غير صالح.' );
        }

        $vendors_table = $wpdb->prefix . 'vmp_vendors';
        $products_table = $wpdb->prefix . 'vmp_vendor_products';
        $vendor = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, status FROM {$vendors_table} WHERE id = %d LIMIT 1",
            $vendor_id
        ) );
        if ( ! $vendor || ( $vendor->status ?? '' ) !== 'approved' ) {
            return new WP_Error( 'woo_ai_vmp_vendor_not_approved', 'البائع المحدد غير موجود أو غير معتمد.' );
        }

        $products_table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $products_table ) ) );
        if ( $products_table_exists !== $products_table ) {
            return new WP_Error( 'woo_ai_vmp_table_missing', 'جدول ربط منتجات البائعين غير موجود في VendorMarketplace.' );
        }

        $sql = $wpdb->prepare(
            "INSERT INTO {$products_table} (vendor_id, product_id, status, created_at, updated_at)
             VALUES (%d, %d, %s, NOW(), NOW())
             ON DUPLICATE KEY UPDATE
                vendor_id = VALUES(vendor_id),
                status = VALUES(status),
                updated_at = VALUES(updated_at)",
            $vendor_id,
            $product_id,
            'approved'
        );
        $result = $wpdb->query( $sql );
        if ( $result === false ) {
            error_log( '[Woo AI Bulk/VMP] assignment failed for product ' . $product_id . ': ' . $wpdb->last_error );
            return new WP_Error( 'woo_ai_vmp_assignment_failed', 'تعذر ربط المنتج بمتجر البائع: ' . $wpdb->last_error );
        }

        update_post_meta( $product_id, '_vendor_id', $vendor_id );
        return true;
    }

    /**
     * Start a bulk import job (background processing)
     */
    public static function ajax_start_bulk_import() {
        check_ajax_referer( 'woo_ai_vision_ajax_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'صلاحيات غير كافية.' ), 403 );
        }

        $urls_text = isset( $_POST['urls'] ) ? sanitize_textarea_field( wp_unslash( $_POST['urls'] ) ) : '';
        $target_category = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
        $publish_status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'draft';
        if ( ! in_array( $publish_status, array( 'draft', 'pending', 'publish' ), true ) ) {
            $publish_status = 'draft';
        }
        if ( $publish_status === 'publish' && ! current_user_can( 'publish_products' ) ) {
            wp_send_json_error( array( 'message' => 'لا تملك صلاحية نشر المنتجات مباشرة.' ), 403 );
        }
        $skip_duplicates = isset( $_POST['skip_duplicates'] )
            ? in_array( strtolower( (string) wp_unslash( $_POST['skip_duplicates'] ) ), array( '1', 'true', 'yes', 'on' ), true )
            : true;

        $publish_to_vendor = isset( $_POST['publish_to_vendor'] )
            && in_array( strtolower( (string) wp_unslash( $_POST['publish_to_vendor'] ) ), array( '1', 'true', 'yes', 'on' ), true );
        $vendor_id = isset( $_POST['vendor_id'] ) ? absint( $_POST['vendor_id'] ) : 0;
        if ( $publish_to_vendor ) {
            if ( ! class_exists( 'VMP\\Core\\Container' ) && ! class_exists( 'VMP\\Support\\VendorHelper' ) ) {
                wp_send_json_error( array( 'message' => 'إضافة VendorMarketplace غير مفعّلة.' ), 400 );
            }
            if ( ! $vendor_id ) {
                wp_send_json_error( array( 'message' => 'اختر البائع قبل بدء إنشاء الدفعة.' ), 400 );
            }
            global $wpdb;
            $vendor = $wpdb->get_row( $wpdb->prepare(
                "SELECT id, status FROM {$wpdb->prefix}vmp_vendors WHERE id = %d LIMIT 1",
                $vendor_id
            ) );
            if ( ! $vendor || ( $vendor->status ?? '' ) !== 'approved' ) {
                wp_send_json_error( array( 'message' => 'البائع المحدد غير موجود أو غير معتمد.' ), 400 );
            }
        } else {
            $vendor_id = 0;
        }

        if ( empty( $urls_text ) ) {
            wp_send_json_error( array( 'message' => 'لم يتم إدخال أي روابط.' ) );
        }

        $urls = array_filter( array_map( 'trim', explode( "\n", $urls_text ) ) );
        if ( empty( $urls ) ) {
            wp_send_json_error( array( 'message' => 'لا توجد روابط صالحة.' ) );
        }

        // Create job record
        $job_id = 'bulk_import_' . time() . '_' . wp_generate_password( 8, false );
        $job_data = array(
            'id'              => $job_id,
            'type'            => 'import',
            'status'          => 'pending',
            'created_at'      => current_time( 'mysql' ),
            'updated_at'      => current_time( 'mysql' ),
            'urls'            => $urls,
            'total'           => count( $urls ),
            'processed'       => 0,
            'success'         => 0,
            'failed'          => 0,
            'skipped'         => 0,
            'published'       => 0,
            'publish_failed'  => 0,
            'current_url'     => '',
            'target_category' => $target_category,
            'publish_status'  => $publish_status,
            'skip_duplicates' => $skip_duplicates,
            'publish_to_vendor' => $publish_to_vendor,
            'vendor_id'       => $vendor_id,
            'results'         => array(),
            'user_id'         => get_current_user_id(),
        );

        update_option( 'woo_ai_bulk_job_' . $job_id, $job_data );

        // Schedule the processing
        wp_schedule_single_event( time() + 2, 'woo_ai_process_bulk_queue', array( $job_id ) );

        wp_send_json_success( array(
            'job_id' => $job_id,
            'message' => 'تم بدء عملية الاستيراد في الخلفية. يمكنك مغادرة الصفحة.',
        ) );
    }

    /**
     * Get bulk job progress
     */
    public static function ajax_get_bulk_progress() {
        check_ajax_referer( 'woo_ai_vision_ajax_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'صلاحيات غير كافية.' ), 403 );
        }

        $job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
        if ( empty( $job_id ) ) {
            wp_send_json_error( array( 'message' => 'معرف المهمة مطلوب.' ) );
        }

        $job_data = get_option( 'woo_ai_bulk_job_' . $job_id );
        if ( ! $job_data ) {
            wp_send_json_error( array( 'message' => 'المهمة غير موجودة.' ) );
        }

        wp_send_json_success( $job_data );
    }

    /**
     * Cancel a bulk job
     */
    public static function ajax_cancel_bulk_import() {
        check_ajax_referer( 'woo_ai_vision_ajax_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'صلاحيات غير كافية.' ), 403 );
        }

        $job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
        if ( empty( $job_id ) ) {
            wp_send_json_error( array( 'message' => 'معرف المهمة مطلوب.' ) );
        }

        $job_data = get_option( 'woo_ai_bulk_job_' . $job_id );
        if ( ! $job_data ) {
            wp_send_json_error( array( 'message' => 'المهمة غير موجودة.' ) );
        }

        if ( in_array( $job_data['status'], array( 'pending', 'processing' ), true ) ) {
            $job_data['status'] = 'cancelled';
            $job_data['updated_at'] = current_time( 'mysql' );
            update_option( 'woo_ai_bulk_job_' . $job_id, $job_data );
            
            // Clear scheduled events
            wp_clear_scheduled_hook( 'woo_ai_process_bulk_queue', array( $job_id ) );
            wp_clear_scheduled_hook( 'woo_ai_process_bulk_publish', array( $job_id ) );
        }

        wp_send_json_success( array( 'message' => 'تم إلغاء المهمة.' ) );
    }

    /**
     * Process bulk import queue (runs via cron)
     */
    public static function process_bulk_queue( $job_id ) {
        $job_data = get_option( 'woo_ai_bulk_job_' . $job_id );
        if ( ! $job_data || $job_data['status'] === 'cancelled' ) {
            return;
        }

        $job_data['status'] = 'processing';
        $job_data['updated_at'] = current_time( 'mysql' );

        $urls = $job_data['urls'];
        $start_idx = $job_data['processed'];
        $batch_size = 5; // Process 5 URLs per cron run
        $end_idx = min( $start_idx + $batch_size, count( $urls ) );

        for ( $i = $start_idx; $i < $end_idx; $i++ ) {
            // Check if job was cancelled
            $job_data = get_option( 'woo_ai_bulk_job_' . $job_id );
            if ( ! $job_data || $job_data['status'] === 'cancelled' ) {
                return;
            }

            $url = $urls[ $i ];
            $job_data['current_url'] = $url;

            try {
                // Check for duplicates if enabled
                if ( $job_data['skip_duplicates'] ) {
                    // We'll check after getting the name from the page
                    // For now, just process
                }

                $response = wp_safe_remote_get( $url, array(
                    'timeout' => 20,
                    'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                ) );

                if ( is_wp_error( $response ) ) {
                    $job_data['failed']++;
                    $job_data['results'][] = array(
                        'url' => $url,
                        'status' => 'failed',
                        'error' => 'تعذر الاتصال: ' . $response->get_error_message(),
                    );
                    continue;
                }

                $status_code = (int) wp_remote_retrieve_response_code( $response );
                if ( $status_code < 200 || $status_code >= 300 ) {
                    $job_data['failed']++;
                    $job_data['results'][] = array(
                        'url' => $url,
                        'status' => 'failed',
                        'error' => 'الموقع رفض الطلب (HTTP ' . $status_code . ')',
                    );
                    continue;
                }

                $html = wp_remote_retrieve_body( $response );
                $product_data = Woo_AI_Vision_URL_Importer::parse_product_data( $html, $url );

                if ( empty( $product_data['name'] ) ) {
                    $job_data['failed']++;
                    $job_data['results'][] = array(
                        'url' => $url,
                        'status' => 'failed',
                        'error' => 'لم يتم العثور على بيانات منتج',
                    );
                    continue;
                }

                // Check for duplicates
                if ( $job_data['skip_duplicates'] ) {
                    $dup_title = new WP_Query( array(
                        'post_type' => 'product',
                        'post_status' => array( 'publish', 'draft', 'pending', 'private' ),
                        'title' => $product_data['name'],
                        'posts_per_page' => 1,
                        'fields' => 'ids',
                        'suppress_filters' => true
                    ) );
                    if ( ! empty( $dup_title->posts ) ) {
                        $job_data['skipped']++;
                        $job_data['results'][] = array(
                            'url' => $url,
                            'status' => 'skipped',
                            'name' => $product_data['name'],
                            'error' => 'منتج مكرر: ' . $product_data['name'],
                            'existing_id' => $dup_title->posts[0],
                        );
                        continue;
                    }
                }

                // Download image if available
                if ( ! empty( $product_data['image'] ) ) {
                    $attachment_id = Woo_AI_Vision_URL_Importer::download_image( $product_data['image'], $product_data['name'] );
                    if ( ! is_wp_error( $attachment_id ) ) {
                        $product_data['attachment_id'] = $attachment_id;
                        $product_data['attachment_url'] = wp_get_attachment_url( $attachment_id );
                    }
                }

                $product_data['source_url'] = $url;
                $product_data['status'] = 'ready_to_publish';

                $job_data['results'][] = array(
                    'url' => $url,
                    'status' => 'ready_to_publish',
                    'data' => $product_data,
                );
                $job_data['success']++;

            } catch ( Throwable $e ) {
                $job_data['failed']++;
                $job_data['results'][] = array(
                    'url' => $url,
                    'status' => 'failed',
                    'error' => $e->getMessage(),
                );
            } finally {
                // Count every attempted URL, including all early-continue failure paths.
                $latest_job = get_option( 'woo_ai_bulk_job_' . $job_id );
                if ( ! is_array( $latest_job ) ) {
                    return;
                }
                $job_data['processed'] = max( (int) $job_data['processed'], (int) $latest_job['processed'] ) + 1;
                if ( isset( $latest_job['status'] ) && $latest_job['status'] === 'cancelled' ) {
                    $job_data['status'] = 'cancelled';
                }
                $job_data['updated_at'] = current_time( 'mysql' );
                update_option( 'woo_ai_bulk_job_' . $job_id, $job_data );
            }
        }

        $job_data = get_option( 'woo_ai_bulk_job_' . $job_id );
        if ( ! is_array( $job_data ) || $job_data['status'] === 'cancelled' ) {
            return;
        }

        // Schedule next batch if more URLs
        if ( $job_data['processed'] < $job_data['total'] ) {
            wp_schedule_single_event( time() + 5, 'woo_ai_process_bulk_queue', array( $job_id ) );
        } else {
            $job_data['status'] = 'import_completed';
            $job_data['updated_at'] = current_time( 'mysql' );
            update_option( 'woo_ai_bulk_job_' . $job_id, $job_data );
            
            // Auto-start publishing if there are ready items
            $ready_count = 0;
            foreach ( $job_data['results'] as $result ) {
                if ( $result['status'] === 'ready_to_publish' ) {
                    $ready_count++;
                }
            }
            if ( $ready_count > 0 ) {
                wp_schedule_single_event( time() + 2, 'woo_ai_process_bulk_publish', array( $job_id ) );
            } else {
                $job_data['status'] = 'completed';
                update_option( 'woo_ai_bulk_job_' . $job_id, $job_data );
            }
        }

        update_option( 'woo_ai_bulk_job_' . $job_id, $job_data );
    }

    /**
     * Process bulk publish (runs via cron)
     */
    public static function process_bulk_publish( $job_id ) {
        $job_data = get_option( 'woo_ai_bulk_job_' . $job_id );
        if ( ! $job_data || $job_data['status'] === 'cancelled' ) {
            return;
        }

        $job_data['status'] = 'publishing';
        $job_data['updated_at'] = current_time( 'mysql' );
        update_option( 'woo_ai_bulk_job_' . $job_id, $job_data );

        $target_category = $job_data['target_category'];
        $publish_status = $job_data['publish_status'];

        foreach ( $job_data['results'] as $index => $result ) {
            if ( $result['status'] !== 'ready_to_publish' ) {
                continue;
            }

            // Check if job was cancelled
            $job_data = get_option( 'woo_ai_bulk_job_' . $job_id );
            if ( ! $job_data || $job_data['status'] === 'cancelled' ) {
                return;
            }

            $product_data = $result['data'];
            $job_data['current_url'] = 'جاري نشر: ' . $product_data['name'];

            try {
                $product_data_for_create = array(
                    'name' => $product_data['name'],
                    'description' => $product_data['description'],
                    'price' => $product_data['price'],
                    'category' => $target_category,
                    'sku' => isset( $product_data['sku'] ) ? $product_data['sku'] : '',
                    'product_type' => 'simple',
                    'attributes' => array(),
                );

                $attachment_id = isset( $product_data['attachment_id'] ) ? $product_data['attachment_id'] : 0;
                $product_id = Woo_AI_Vision_Product_Creator::create_woocommerce_product( $product_data_for_create, $attachment_id, $publish_status );

                if ( ! is_wp_error( $product_id ) && $product_id && ! empty( $job_data['publish_to_vendor'] ) ) {
                    $assignment = self::assign_product_to_vmp_vendor( $product_id, absint( $job_data['vendor_id'] ?? 0 ) );
                    if ( is_wp_error( $assignment ) ) {
                        // Do not leave a product that appears successfully imported but has no vendor ownership.
                        wp_delete_post( $product_id, true );
                        $product_id = $assignment;
                    }
                }

                if ( is_wp_error( $product_id ) ) {
                    $job_data['results'][ $index ]['status'] = 'publish_failed';
                    $job_data['results'][ $index ]['error'] = $product_id->get_error_message();
                    $job_data['publish_failed'] = (int) $job_data['publish_failed'] + 1;
                } elseif ( $product_id ) {
                    $job_data['results'][ $index ]['status'] = 'published';
                    $job_data['results'][ $index ]['product_id'] = $product_id;
                    $job_data['results'][ $index ]['edit_url'] = get_edit_post_link( $product_id, 'raw' );
                    $job_data['published'] = (int) $job_data['published'] + 1;
                } else {
                    $job_data['results'][ $index ]['status'] = 'publish_failed';
                    $job_data['results'][ $index ]['error'] = 'فشل في إنشاء المنتج';
                    $job_data['publish_failed'] = (int) $job_data['publish_failed'] + 1;
                }

            } catch ( Throwable $e ) {
                $job_data['results'][ $index ]['status'] = 'publish_failed';
                $job_data['results'][ $index ]['error'] = $e->getMessage();
                $job_data['publish_failed'] = (int) $job_data['publish_failed'] + 1;
            }

            $latest_job = get_option( 'woo_ai_bulk_job_' . $job_id );
            if ( ! is_array( $latest_job ) ) {
                return;
            }
            $latest_job['results'][ $index ] = $job_data['results'][ $index ];
            $latest_job['published'] = (int) $job_data['published'];
            $latest_job['publish_failed'] = (int) $job_data['publish_failed'];
            $latest_job['current_url'] = $job_data['current_url'];
            $latest_job['updated_at'] = current_time( 'mysql' );
            $job_data = $latest_job;
            update_option( 'woo_ai_bulk_job_' . $job_id, $job_data );
            if ( $job_data['status'] === 'cancelled' ) {
                return;
            }

            // Small delay between publishes
            sleep( 1 );
        }

        $job_data = get_option( 'woo_ai_bulk_job_' . $job_id );
        if ( ! is_array( $job_data ) || $job_data['status'] === 'cancelled' ) {
            return;
        }
        $job_data['status'] = 'completed';
        $job_data['updated_at'] = current_time( 'mysql' );
        update_option( 'woo_ai_bulk_job_' . $job_id, $job_data );
    }

    /**
     * Cleanup old bulk jobs (older than 7 days)
     */
    public static function cleanup_old_jobs() {
        global $wpdb;
        $threshold = time() - ( 7 * DAY_IN_SECONDS );
        $prefix = $wpdb->esc_like( 'woo_ai_bulk_job_' ) . '%';
        $option_names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $prefix ) );

        foreach ( $option_names as $option_name ) {
            $job_data = get_option( $option_name );
            if ( is_array( $job_data ) && ! empty( $job_data['created_at'] ) ) {
                $created_at_gmt = get_gmt_from_date( $job_data['created_at'] );
                $created_timestamp = $created_at_gmt ? strtotime( $created_at_gmt . ' UTC' ) : false;
                if ( $created_timestamp && $created_timestamp < $threshold ) {
                    delete_option( $option_name );
                }
            }
        }
    }

    public static function render_page() {
        ?>
        <style>
            .bulk-tabs { display: flex; gap: 10px; margin-bottom: 20px; border-bottom: 2px solid #e2e8f0; padding-bottom: 10px; }
            .bulk-tab { padding: 10px 20px; background: #f1f5f9; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; color: #475569; }
            .bulk-tab.active { background: #3b82f6; color: #fff; }
            .bulk-content { display: none; }
            .bulk-content.active { display: block; }
        </style>
        <div class="wrap woo-ai-bulk-wrap">
            <h1 style="display:flex; align-items:center; gap:12px; margin-bottom:5px;">
                <span style="font-size:38px;">📦</span>
                <span>إنشاء دفعة منتجات بالذكاء الاصطناعي</span>
            </h1>
            <p style="color:#64748b; font-size:14px; margin-bottom:25px;">
                اختر بين رفع الصور، أو الاستيراد من روابط وتصنيفات.
            </p>
            <div id="woo-ai-vision-bulk-notice" role="status" style="margin:10px 0; color:#334155;"></div>

            <div class="bulk-tabs">
                <button type="button" class="bulk-tab active" data-target="tab-images">📸 رفع صور المنتجات</button>
                <button type="button" class="bulk-tab" data-target="tab-links">🔗 استيراد من روابط / تصنيفات</button>
            </div>

            <!-- تبويب الصور -->
            <div id="tab-images" class="bulk-content active">
                <div id="bulk-upload-zone" class="bulk-upload-zone">
                    <div class="bulk-upload-inner">
                        <div style="font-size:60px; margin-bottom:15px;">📸</div>
                        <h2 style="margin:0 0 8px; color:#1e293b; font-size:18px;">اسحب وأفلت الصور هنا</h2>
                        <p style="color:#64748b; margin:0 0 20px; font-size:13px;">يمكنك رفع حتى 50 صورة دفعة واحدة (JPG، PNG، WebP)</p>
                        <div style="display:flex; gap:10px; justify-content:center; flex-wrap:wrap;">
                            <button type="button" id="bulk-select-files-btn" class="button button-primary button-hero bulk-btn-primary">📁 اختر من الحاسوب</button>
                            <button type="button" id="bulk-select-media-btn" class="button button-hero">🖼️ من مكتبة الوسائط</button>
                        </div>
                        <input type="file" id="bulk-file-input" accept="image/*" multiple style="display:none;" />
                    </div>
                </div>

                <div id="bulk-queue-section" style="display:none; margin-top:25px;">
                    <div class="bulk-card">
                        <div class="bulk-card-header">
                            <h3 style="margin:0; font-size:15px;">📋 قائمة الانتظار (<span id="queue-count">0</span> صورة)</h3>
                            <div>
                                <button type="button" id="bulk-analyze-all-btn" class="button button-primary" style="background:#3b82f6; border-color:#3b82f6;">🚀 تحليل الكل</button>
                                <button type="button" id="bulk-clear-btn" class="button" style="margin-inline-start:6px;">🗑️ مسح الكل</button>
                            </div>
                        </div>
                        <div id="bulk-queue" class="bulk-queue"></div>
                    </div>
                </div>

                <div id="bulk-review-section" style="display:none; margin-top:25px;">
                    <div class="bulk-card">
                        <div class="bulk-card-header">
                            <h3 style="margin:0; font-size:15px;">🔍 مراجعة المنتجات (<span id="review-count">0</span>)</h3>
                            <div style="display:flex; gap:10px; align-items:center;">
                                <label style="font-size:13px; color:#475569; display:flex; align-items:center; gap:5px;">
                                    حالة النشر:
                                    <select id="bulk-publish-status" style="font-size:12px;">
                                        <option value="draft">مسودة</option>
                                        <option value="pending">قيد المراجعة</option>
                                        <option value="publish">نشر مباشر</option>
                                    </select>
                                </label>
                                <button type="button" id="bulk-publish-all-btn" class="button button-primary button-hero" style="background:#10b981; border-color:#10b981;">✅ نشر الكل</button>
                            </div>
                        </div>
                        <table class="wp-list-table widefat fixed striped" id="bulk-review-table">
                            <thead>
                                <tr>
                                    <th style="width:80px;">الصورة</th>
                                    <th style="width:25%;">الاسم</th>
                                    <th style="width:15%;">السعر</th>
                                    <th style="width:15%;">التصنيف</th>
                                    <th style="width:30%;">الوصف</th>
                                    <th style="width:100px;">الحالة</th>
                                    <th style="width:60px;"></th>
                                </tr>
                            </thead>
                            <tbody id="bulk-review-body"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- تبويب الروابط -->
            <div id="tab-links" class="bulk-content">
                <div class="bulk-card" style="padding:20px;">
                    <h3 style="margin-top:0; font-size:18px; color:#1e293b; border-bottom:1px solid #f1f5f9; padding-bottom:12px; margin-bottom:20px;">📚 الاستيراد الدفعي (قائمة روابط أو تصنيف)</h3>
                    
                    <div style="background:#eff6ff; padding:15px; border:1px solid #bfdbfe; border-radius:8px; margin-bottom:20px;">
                        <div style="display:flex; gap:15px; flex-wrap:wrap; align-items:flex-end;">
                            <div style="flex:1; min-width:250px;">
                                <label style="display:block; font-weight:bold; color:#1e40af; margin-bottom:8px; font-size:14px;">⬇️ الخطوة 1: اختر التصنيف المستهدف</label>
                                <input type="text" id="woo-ai-bulk-category-search" placeholder="🔍 اكتب للبحث في التصنيفات..." style="width:100%; padding:10px; border:1px solid #93c5fd; border-radius:6px; margin-bottom:8px; font-size:13px; direction:rtl;" />
                                <select id="woo-ai-bulk-category" style="width:100%; padding:10px; border:1px solid #93c5fd; border-radius:6px; font-weight:bold;">
                            <option value="">— بدون تصنيف —</option>
                            <?php 
                            $all_cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
                            if ( ! is_wp_error( $all_cats ) && ! empty( $all_cats ) ) {
                                foreach ( $all_cats as $cat ) {
                                    $ancestors = get_ancestors( $cat->term_id, 'product_cat', 'taxonomy' );
                                    $path = array();
                                    if ( ! empty( $ancestors ) ) {
                                        foreach ( array_reverse( $ancestors ) as $anc_id ) {
                                            $anc = get_term( $anc_id, 'product_cat' );
                                            if ( ! is_wp_error( $anc ) ) $path[] = $anc->name;
                                        }
                                    }
                                    $path[] = $cat->name;
                                    $display_name = implode( ' > ', $path );
                                    echo '<option value="' . esc_attr( $cat->name ) . '">' . esc_html( $display_name ) . '</option>';
                                }
                            }
                            ?>
                                </select>
                            </div>
                            <div style="width:100%; display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap; margin-top:12px; padding:12px; background:#f8fbff; border:1px solid #bfdbfe; border-radius:8px;">
                                <label style="display:flex; align-items:center; gap:8px; cursor:pointer; font-weight:bold; color:#1e40af; font-size:14px;">
                                    <input type="checkbox" id="woo-ai-bulk-publish-to-vendor" value="1" style="width:18px; height:18px; accent-color:#3b82f6;" />
                                    <span>🏪 النشر على متجر البائعين</span>
                                </label>
                                <div style="flex:1; min-width:220px;">
                                    <label for="woo-ai-bulk-vendor-id" style="display:block; font-weight:bold; color:#1e40af; margin-bottom:6px; font-size:13px;">اختر البائع:</label>
                                    <select id="woo-ai-bulk-vendor-id" disabled style="width:100%; padding:9px; border:1px solid #93c5fd; border-radius:6px;">
                                        <option value="">— اختر بائعاً —</option>
                                        <?php foreach ( self::get_approved_vmp_vendors() as $vmp_vendor ) : ?>
                                            <option value="<?php echo esc_attr( $vmp_vendor->id ); ?>"><?php echo esc_html( $vmp_vendor->store_name ); ?> (#<?php echo esc_html( $vmp_vendor->id ); ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if ( ! class_exists( 'VMP\\Core\\Container' ) && ! class_exists( 'VMP\\Support\\VendorHelper' ) ) : ?>
                                        <small style="display:block;color:#b45309;margin-top:5px;">VendorMarketplace غير مفعّلة؛ خيار البائعين لن يعمل.</small>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div style="width:200px;">
                                <label style="display:block; font-weight:bold; color:#1e40af; margin-bottom:8px; font-size:14px;">حالة النشر:</label>
                                <select id="woo-ai-bulk-publish-status" style="width:100%; padding:10px; border:1px solid #93c5fd; border-radius:6px; font-weight:bold;">
                                    <option value="publish" selected>✅ نشر مباشر</option>
                                    <option value="draft">📝 حفظ كمسودة</option>
                                    <option value="pending">⏳ قيد المراجعة</option>
                                </select>
                            </div>
                            <div style="width:200px; display:flex; align-items:flex-end;">
                                <label style="display:flex; align-items:center; gap:8px; cursor:pointer; font-weight:bold; color:#1e40af; font-size:14px;">
                                    <input type="checkbox" id="woo-ai-bulk-skip-duplicates" checked style="width:18px; height:18px; accent-color:#3b82f6;" />
                                    <span>تخطي المنتجات المكررة</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div style="background:#f8fafc; padding:15px; border:1px dashed #cbd5e1; border-radius:8px; margin-bottom:15px;">
                        <label style="display:block; font-weight:600; margin-bottom:5px; color:#1e293b;">🪄 سحب منتجات من رابط تصنيف:</label>
                        <div style="display:flex; gap:10px; flex-wrap:wrap;">
                            <input type="url" id="woo-ai-cat-url" placeholder="https://example.com/category/..." style="flex:1; padding:10px; border:1px solid #cbd5e1; border-radius:6px;" />
                            <button type="button" id="woo-ai-extract-cat-btn" style="background:#8b5cf6; color:#fff; border:none; padding:10px 20px; border-radius:6px; font-weight:bold; cursor:pointer;">🔗 استخراج الروابط</button>
                        </div>
                    </div>

                    <p style="color:#64748b; font-size:13px; margin:0 0 10px;">أو الصق روابط المنتجات مباشرة (كل رابط في سطر منفصل).</p>
                    <textarea id="woo-ai-bulk-urls" rows="5" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:6px; font-family:monospace; direction:ltr; text-align:left;" placeholder="https://example.com/product/1&#10;https://example.com/product/2"></textarea>
                    
                    <div style="margin-top:10px; display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                        <button type="button" id="woo-ai-bulk-parse-btn" style="background:#3b82f6; color:#fff; border:none; padding:10px 25px; border-radius:6px; font-weight:bold; cursor:pointer;">🚀 بدء الاستيراد في الخلفية</button>
                        <button type="button" id="woo-ai-bulk-cancel-btn" style="background:#ef4444; color:#fff; border:none; padding:10px 20px; border-radius:6px; font-weight:bold; cursor:pointer; display:none;">🚫 إلغاء</button>
                        <span id="woo-ai-bulk-status" style="font-size:13px; font-weight:bold; color:#64748b;"></span>
                    </div>
                    
                    <div id="woo-ai-bulk-results" style="display:none; margin-top:20px;">
                        <table class="wp-list-table widefat fixed striped" style="margin-top:10px;">
                            <thead>
                                <tr>
                                    <th style="width:60px;">الصورة</th>
                                    <th>الاسم</th>
                                    <th style="width:80px;">السعر</th>
                                    <th style="width:100px;">الحالة</th>
                                </tr>
                            </thead>
                            <tbody id="woo-ai-bulk-tbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

<!-- Progress bar عام -->
            <div id="bulk-progress-bar" style="display:none; position:fixed; bottom:0; left:0; right:0; background:#1e293b; color:#fff; padding:12px 20px; z-index:99999; direction:rtl;">
                <div style="display:flex; align-items:center; gap:15px; max-width:1200px; margin:0 auto;">
                    <span id="bulk-progress-text" style="font-weight:600;">جاري المعالجة...</span>
                    <div style="flex:1; height:8px; background:#334155; border-radius:4px; overflow:hidden;">
                        <div id="bulk-progress-fill" style="height:100%; background:linear-gradient(90deg,#3b82f6,#10b981); width:0%; transition:width 0.3s;"></div>
                    </div>
                    <span id="bulk-progress-counter" style="font-variant-numeric:tabular-nums;">0 / 0</span>
                </div>
            </div>
        </div>
        <script>
        jQuery(document).ready(function($) {
            // Category search/filter for bulk create - using detach/append for better browser compatibility
            var $categorySelect = $('#woo-ai-bulk-category');
            var $originalOptions = $categorySelect.children('option').clone();
            $categorySelect.data('original-options', $originalOptions);
            
            $('#woo-ai-bulk-category-search').on('keyup', function() {
                var search = $(this).val().toLowerCase().trim();
                
                var $optionsToShow = $originalOptions.filter(function() {
                    var text = $(this).text().toLowerCase();
                    return search === '' || text.indexOf(search) !== -1;
                });
                
                $categorySelect.empty().append($optionsToShow);
            });
        });
        </script>
        <?php
    }
}
Woo_AI_Vision_Bulk_Create::init();
