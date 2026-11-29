<?php
/**
 * Supplier hub: supplier directory, internal groups, WhatsApp Cloud API inbox and media staging.
 * All incoming supplier products are created as drafts and require an administrator review.
 */
defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Woo_AI_Supplier_Hub' ) ) { return; }

class Woo_AI_Supplier_Hub {
    const DB_VERSION = '1.0.0';
    const REST_NS = 'woo-ai-vision/v1';

    public static function boot() {
        add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
        add_action( 'admin_post_woo_ai_supplier_save', array( __CLASS__, 'save_supplier' ) );
        add_action( 'admin_post_woo_ai_supplier_group_save', array( __CLASS__, 'save_group' ) );
        add_action( 'admin_post_woo_ai_supplier_settings_save', array( __CLASS__, 'save_settings' ) );
        add_action( 'admin_post_woo_ai_supplier_stage_product', array( __CLASS__, 'stage_product' ) );
        add_action( 'admin_post_woo_ai_supplier_delete', array( __CLASS__, 'delete_record' ) );
        add_action( 'admin_post_woo_ai_supplier_meta_check', array( __CLASS__, 'meta_check' ) );
        add_action( 'plugins_loaded', array( __CLASS__, 'maybe_upgrade' ), 5 );
    }

    public static function maybe_upgrade() {
        if ( get_option( 'woo_ai_supplier_hub_db_version' ) !== self::DB_VERSION ) { self::activate(); }
    }

    public static function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $tables = array(
            "CREATE TABLE {$wpdb->prefix}woo_ai_suppliers (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                name varchar(190) NOT NULL,
                phone varchar(32) NOT NULL,
                email varchar(190) NOT NULL DEFAULT '',
                notes text NULL,
                status varchar(20) NOT NULL DEFAULT 'active',
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY phone (phone)
            ) $charset;",
            "CREATE TABLE {$wpdb->prefix}woo_ai_supplier_groups (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                name varchar(190) NOT NULL,
                description text NULL,
                category_id bigint(20) unsigned NOT NULL DEFAULT 0,
                status varchar(20) NOT NULL DEFAULT 'active',
                created_at datetime NOT NULL,
                PRIMARY KEY  (id)
            ) $charset;",
            "CREATE TABLE {$wpdb->prefix}woo_ai_supplier_group_members (
                group_id bigint(20) unsigned NOT NULL,
                supplier_id bigint(20) unsigned NOT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (group_id,supplier_id),
                KEY supplier_id (supplier_id)
            ) $charset;",
            "CREATE TABLE {$wpdb->prefix}woo_ai_supplier_inbox (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                message_id varchar(190) NOT NULL,
                supplier_id bigint(20) unsigned NOT NULL DEFAULT 0,
                sender_phone varchar(32) NOT NULL,
                message_text longtext NULL,
                media_id varchar(190) NOT NULL DEFAULT '',
                attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
                mime_type varchar(100) NOT NULL DEFAULT '',
                product_id bigint(20) unsigned NOT NULL DEFAULT 0,
                state varchar(24) NOT NULL DEFAULT 'received',
                raw_event longtext NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY message_id (message_id),
                KEY supplier_id (supplier_id),
                KEY state (state)
            ) $charset;",
            "CREATE TABLE {$wpdb->prefix}woo_ai_whatsapp_groups (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                meta_group_id varchar(190) NOT NULL DEFAULT '',
                name varchar(190) NOT NULL,
                invite_link text NULL,
                state varchar(24) NOT NULL DEFAULT 'blocked',
                notes text NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                KEY meta_group_id (meta_group_id)
            ) $charset;"
        );
        foreach ( $tables as $sql ) { dbDelta( $sql ); }
        update_option( 'woo_ai_supplier_hub_db_version', self::DB_VERSION, false );
        add_option( 'woo_ai_supplier_webhook_verify_token', wp_generate_password( 32, false, false ) );
        add_option( 'woo_ai_supplier_meta_api_version', 'v27.0' );
        add_option( 'woo_ai_supplier_group_eligibility', 'unknown' );
    }

    private static function table( $suffix ) {
        global $wpdb;
        return $wpdb->prefix . 'woo_ai_' . $suffix;
    }

    public static function menu() {
        add_submenu_page( 'woo-ai-vision-publisher', 'الموردون', '📦 الموردون', 'manage_woocommerce', 'woo-ai-suppliers', array( __CLASS__, 'page_suppliers' ) );
        add_submenu_page( 'woo-ai-vision-publisher', 'مجموعات الموردين', '👥 مجموعات الموردين', 'manage_woocommerce', 'woo-ai-supplier-groups', array( __CLASS__, 'page_groups' ) );
        add_submenu_page( 'woo-ai-vision-publisher', 'وارد الموردين', '📥 وارد الموردين', 'manage_woocommerce', 'woo-ai-supplier-inbox', array( __CLASS__, 'page_inbox' ) );
        add_submenu_page( 'woo-ai-vision-publisher', 'ربط WhatsApp للموردين', '🟢 WhatsApp الموردين', 'manage_options', 'woo-ai-supplier-whatsapp', array( __CLASS__, 'page_whatsapp' ) );
    }

    private static function header( $title ) {
        echo '<div class="wrap" style="direction:rtl;text-align:right;max-width:1200px"><h1>' . esc_html( $title ) . '</h1>';
        if ( isset( $_GET['updated'] ) ) { echo '<div class="notice notice-success"><p>تم حفظ التغييرات.</p></div>'; }
        if ( isset( $_GET['error'] ) ) { echo '<div class="notice notice-error"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['error'] ) ) ) . '</p></div>'; }
    }
    private static function footer() { echo '</div>'; }

    public static function page_suppliers() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) return;
        global $wpdb;
        self::header( '📦 إدارة الموردين' );
        $rows = $wpdb->get_results( 'SELECT * FROM ' . self::table( 'suppliers' ) . ' ORDER BY id DESC LIMIT 300' );
        echo '<div class="card" style="max-width:none;padding:18px"><h2>إضافة مورد</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'woo_ai_supplier_save' ); echo '<input type="hidden" name="action" value="woo_ai_supplier_save"><p><label>اسم المورد <input required name="name" class="regular-text"></label>　<label>رقم واتساب مع مفتاح الدولة <input required name="phone" placeholder="9677XXXXXXXX"></label></p><p><label>البريد <input type="email" name="email" class="regular-text"></label>　<label>ملاحظات <input name="notes" class="regular-text"></label></p><button class="button button-primary">حفظ المورد</button></form></div>';
        echo '<h2>قائمة الموردين</h2><table class="widefat striped"><thead><tr><th>الاسم</th><th>رقم WhatsApp</th><th>البريد</th><th>الحالة</th><th>إجراء</th></tr></thead><tbody>';
        foreach ( (array) $rows as $r ) { echo '<tr><td>' . esc_html( $r->name ) . '</td><td dir="ltr">' . esc_html( $r->phone ) . '</td><td>' . esc_html( $r->email ) . '</td><td>' . esc_html( $r->status ) . '</td><td>' . self::delete_link( 'supplier', $r->id ) . '</td></tr>'; }
        if ( empty( $rows ) ) echo '<tr><td colspan="5">لا يوجد موردون بعد.</td></tr>';
        echo '</tbody></table>'; self::footer();
    }

    public static function page_groups() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) return;
        global $wpdb;
        self::header( '👥 مجموعات الموردين الداخلية' );
        $groups = $wpdb->get_results( 'SELECT * FROM ' . self::table( 'supplier_groups' ) . ' ORDER BY id DESC' );
        $suppliers = $wpdb->get_results( 'SELECT id,name FROM ' . self::table( 'suppliers' ) . ' WHERE status="active" ORDER BY name' );
        $cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
        echo '<div class="card" style="max-width:none;padding:18px"><h2>إنشاء مجموعة داخلية</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'woo_ai_supplier_group_save' ); echo '<input type="hidden" name="action" value="woo_ai_supplier_group_save"><p><label>اسم المجموعة <input required name="name" class="regular-text"></label>　<label>تصنيف WooCommerce <select name="category_id"><option value="0">بدون تصنيف</option>';
        if ( ! is_wp_error( $cats ) ) foreach ( $cats as $cat ) echo '<option value="' . absint( $cat->term_id ) . '">' . esc_html( $cat->name ) . '</option>';
        echo '</select></label></p><p><label>الوصف <input name="description" class="large-text"></label></p><p><strong>الموردون:</strong><br>';
        foreach ( (array) $suppliers as $s ) echo '<label style="display:inline-block;margin:6px 14px 6px 0"><input type="checkbox" name="supplier_ids[]" value="' . absint( $s->id ) . '"> ' . esc_html( $s->name ) . '</label>';
        echo '</p><button class="button button-primary">إنشاء المجموعة</button></form></div><h2>المجموعات الحالية</h2><table class="widefat striped"><thead><tr><th>المجموعة</th><th>التصنيف</th><th>الموردون</th><th>الحالة</th></tr></thead><tbody>';
        foreach ( (array) $groups as $g ) { $count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table( 'supplier_group_members' ) . ' WHERE group_id=%d', $g->id ) ); $cat = $g->category_id ? get_term( $g->category_id, 'product_cat' ) : null; echo '<tr><td>' . esc_html( $g->name ) . '</td><td>' . ( $cat && ! is_wp_error( $cat ) ? esc_html( $cat->name ) : '—' ) . '</td><td>' . $count . '</td><td>' . esc_html( $g->status ) . '</td></tr>'; }
        if ( empty( $groups ) ) echo '<tr><td colspan="4">لا توجد مجموعات بعد.</td></tr>';
        echo '</tbody></table>'; self::footer();
    }

    public static function page_inbox() {
        if ( ! current_user_can( 'edit_products' ) ) return;
        global $wpdb;
        self::header( '📥 وارد الموردين — مراجعة الصور والمنتجات' );
        $rows = $wpdb->get_results( 'SELECT i.*,s.name supplier_name FROM ' . self::table( 'supplier_inbox' ) . ' i LEFT JOIN ' . self::table( 'suppliers' ) . ' s ON s.id=i.supplier_id ORDER BY i.id DESC LIMIT 100' );
        echo '<p>كل عنصر وارد يبقى قيد المراجعة. إنشاء المنتج هنا ينشئ مسودة WooCommerce فقط.</p><table class="widefat striped"><thead><tr><th>التاريخ</th><th>المورد</th><th>الرسالة</th><th>الصورة</th><th>الحالة</th><th>الإجراء</th></tr></thead><tbody>';
        foreach ( (array) $rows as $r ) { $img = $r->attachment_id ? wp_get_attachment_image( $r->attachment_id, array( 70,70 ) ) : '—'; echo '<tr><td>' . esc_html( $r->created_at ) . '</td><td>' . esc_html( $r->supplier_name ? $r->supplier_name : $r->sender_phone ) . '</td><td>' . esc_html( wp_trim_words( (string) $r->message_text, 24 ) ) . '</td><td>' . $img . '</td><td>' . esc_html( $r->state ) . '</td><td>';
            if ( $r->state === 'received' && $r->attachment_id ) { echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'; wp_nonce_field( 'woo_ai_supplier_stage_' . $r->id ); echo '<input type="hidden" name="action" value="woo_ai_supplier_stage_product"><input type="hidden" name="inbox_id" value="' . absint( $r->id ) . '"><input name="product_name" placeholder="اسم المنتج" value="' . esc_attr( self::guess_product_name( $r->message_text ) ) . '" required><button class="button button-primary">إنشاء مسودة</button></form>'; } elseif ( $r->product_id ) { echo '<a href="' . esc_url( get_edit_post_link( $r->product_id ) ) . '">فتح المسودة</a>'; } else { echo 'بانتظار صورة'; }
            echo '</td></tr>'; }
        if ( empty( $rows ) ) echo '<tr><td colspan="6">لا توجد رسائل واردة حتى الآن.</td></tr>';
        echo '</tbody></table>'; self::footer();
    }

    public static function page_whatsapp() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        self::header( '🟢 WhatsApp للموردين — Cloud API' );
        $token = class_exists( 'Woo_AI_Vision_Secrets' ) ? Woo_AI_Vision_Secrets::get( 'woo_ai_supplier_access_token' ) : '';
        $verify = get_option( 'woo_ai_supplier_webhook_verify_token', '' );
        $waba = get_option( 'woo_ai_supplier_waba_id', '' ); $phone_id = get_option( 'woo_ai_supplier_phone_number_id', '' );
        $app_secret = class_exists( 'Woo_AI_Vision_Secrets' ) ? Woo_AI_Vision_Secrets::get( 'woo_ai_supplier_app_secret' ) : '';
        $eligibility = get_option( 'woo_ai_supplier_group_eligibility', 'unknown' );
        echo '<div class="notice notice-info"><p>هذه البوابة مستقلة داخل الناشر الذكي. لا تستخدم WhatsApp Web ولا أي مكتبة غير رسمية. استقبال الرسائل الفردية يعمل منفصلاً عن أهلية Groups API.</p></div>';
        echo '<div class="card" style="max-width:none;padding:18px"><h2>إعدادات Cloud API</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'; wp_nonce_field( 'woo_ai_supplier_settings_save' ); echo '<input type="hidden" name="action" value="woo_ai_supplier_settings_save">';
        echo '<p><label>WABA ID <input name="waba_id" value="' . esc_attr( $waba ) . '" class="regular-text"></label>　<label>Phone Number ID <input name="phone_number_id" value="' . esc_attr( $phone_id ) . '" class="regular-text"></label></p>';
        echo '<p><label>Graph API version <input name="api_version" value="' . esc_attr( get_option( 'woo_ai_supplier_meta_api_version', 'v27.0' ) ) . '" class="small-text"></label></p>';
        echo '<p><label>Access Token <input type="password" autocomplete="new-password" name="access_token" class="large-text" placeholder="' . ( $token ? 'مخزن — اتركه فارغاً للاحتفاظ به' : 'أدخل System User Access Token' ) . '"></label></p>';
        echo '<p><label>Meta App Secret <input type="password" autocomplete="new-password" name="app_secret" class="large-text" placeholder="' . ( $app_secret ? 'مخزن — اتركه فارغاً للاحتفاظ به' : 'مطلوب للتحقق من توقيع Webhook' ) . '"></label></p>';
        echo '<p><label>Webhook Verify Token <input name="verify_token" value="' . esc_attr( $verify ) . '" class="regular-text"></label></p>';
        echo '<p><strong>Webhook Callback URL:</strong> <code>' . esc_html( rest_url( self::REST_NS . '/webhook' ) ) . '</code></p><p><button class="button button-primary">حفظ إعدادات الاتصال</button></p></form></div>';
        global $wpdb; $wa_groups = $wpdb->get_results( 'SELECT * FROM ' . self::table( 'whatsapp_groups' ) . ' ORDER BY id DESC LIMIT 50' );
        echo '<div class="card" style="max-width:none;padding:18px;margin-top:18px"><h2>فحص أهلية مجموعات WhatsApp الحقيقية</h2><p>الحالة الحالية: <strong>' . esc_html( $eligibility ) . '</strong></p><p>وفق وثائق Meta المتاحة، Groups API تتطلب OBA، ولا تعمل مع أرقام Coexistence أو WhatsApp Business App. لا تكفي صلاحية الرسائل الفردية لإثبات الأهلية.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'woo_ai_supplier_meta_check' );
        echo '<input type="hidden" name="action" value="woo_ai_supplier_meta_check"><p><label><input type="checkbox" name="confirm_oba" value="1"> أؤكد أن الحساب يحمل شارة Official Business Account (OBA) حسب Meta.</label></p><p><label><input type="checkbox" name="confirm_cloud_only" value="1"> أؤكد أن الرقم مسجل Cloud API بشكل مستقل وليس Coexistence أو WhatsApp Business App.</label></p><button class="button">فحص WABA والرقم مع Meta</button></form><p><strong>تنبيه:</strong> لا يتم تفعيل إنشاء المجموعات الحقيقية إلا بعد تحقق API ومراجعة أهلية الحساب. لن نحاول إنشاء مجموعة كاختبار تلقائي.</p></div>'; 
        echo '<h2>سجل مجموعات Meta المرتبطة</h2><table class="widefat striped"><thead><tr><th>اسم المجموعة</th><th>معرّف Meta</th><th>رابط الدعوة</th><th>الحالة</th></tr></thead><tbody>';
        foreach ( (array) $wa_groups as $group ) { echo '<tr><td>' . esc_html( $group->name ) . '</td><td>' . esc_html( $group->meta_group_id ) . '</td><td>' . ( $group->invite_link ? '<a href="' . esc_url( $group->invite_link ) . '" target="_blank" rel="noopener noreferrer">فتح الدعوة</a>' : '—' ) . '</td><td>' . esc_html( $group->state ) . '</td></tr>'; }
        if ( empty( $wa_groups ) ) echo '<tr><td colspan="4">لا توجد مجموعات Meta مرتبطة. الإنشاء غير مفعل في هذه المرحلة قبل إثبات أهلية Groups API.</td></tr>';
        echo '</tbody></table>'; self::footer();
    }

    public static function save_supplier() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( 'Forbidden', 403 );
        check_admin_referer( 'woo_ai_supplier_save' ); global $wpdb;
        $name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ); $phone = self::normalize_phone( wp_unslash( $_POST['phone'] ?? '' ) );
        if ( $name === '' || $phone === '' ) self::redirect( 'woo-ai-suppliers', 'error', 'اسم المورد ورقم الهاتف مطلوبان.' );
        $wpdb->replace( self::table( 'suppliers' ), array( 'name'=>$name, 'phone'=>$phone, 'email'=>sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ), 'notes'=>sanitize_textarea_field( wp_unslash( $_POST['notes'] ?? '' ) ), 'status'=>'active', 'created_at'=>current_time( 'mysql' ) ), array( '%s','%s','%s','%s','%s','%s' ) );
        self::redirect( 'woo-ai-suppliers', 'updated' );
    }

    public static function save_group() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( 'Forbidden', 403 ); check_admin_referer( 'woo_ai_supplier_group_save' ); global $wpdb;
        $wpdb->insert( self::table( 'supplier_groups' ), array( 'name'=>sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ), 'description'=>sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) ), 'category_id'=>absint( $_POST['category_id'] ?? 0 ), 'status'=>'active', 'created_at'=>current_time( 'mysql' ) ), array( '%s','%s','%d','%s','%s' ) );
        $group_id = (int) $wpdb->insert_id;
        foreach ( (array) ( $_POST['supplier_ids'] ?? array() ) as $supplier_id ) { $supplier_id = absint( $supplier_id ); if ( $supplier_id ) $wpdb->insert( self::table( 'supplier_group_members' ), array( 'group_id'=>$group_id, 'supplier_id'=>$supplier_id, 'created_at'=>current_time( 'mysql' ) ), array( '%d','%d','%s' ) ); }
        self::redirect( 'woo-ai-supplier-groups', 'updated' );
    }

    public static function save_settings() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Forbidden', 403 ); check_admin_referer( 'woo_ai_supplier_settings_save' );
        update_option( 'woo_ai_supplier_waba_id', sanitize_text_field( wp_unslash( $_POST['waba_id'] ?? '' ) ), false );
        update_option( 'woo_ai_supplier_phone_number_id', sanitize_text_field( wp_unslash( $_POST['phone_number_id'] ?? '' ) ), false );
        $version = sanitize_text_field( wp_unslash( $_POST['api_version'] ?? 'v27.0' ) ); if ( ! preg_match( '/^v[0-9]+\.[0-9]+$/', $version ) ) $version = 'v27.0'; update_option( 'woo_ai_supplier_meta_api_version', $version, false );
        update_option( 'woo_ai_supplier_webhook_verify_token', sanitize_text_field( wp_unslash( $_POST['verify_token'] ?? '' ) ), false );
        foreach ( array( 'access_token'=>'woo_ai_supplier_access_token', 'app_secret'=>'woo_ai_supplier_app_secret' ) as $field=>$option ) { $value = trim( (string) wp_unslash( $_POST[ $field ] ?? '' ) ); if ( $value !== '' ) { $result = Woo_AI_Vision_Secrets::set( $option, $value ); if ( is_wp_error( $result ) ) self::redirect( 'woo-ai-supplier-whatsapp', 'error', $result->get_error_message() ); } }
        self::redirect( 'woo-ai-supplier-whatsapp', 'updated' );
    }

    public static function meta_check() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Forbidden', 403 ); check_admin_referer( 'woo_ai_supplier_meta_check' );
        $waba = get_option( 'woo_ai_supplier_waba_id', '' ); $phone_id = get_option( 'woo_ai_supplier_phone_number_id', '' ); $token = Woo_AI_Vision_Secrets::get( 'woo_ai_supplier_access_token' );
        $oba = ! empty( $_POST['confirm_oba'] ); $cloud_only = ! empty( $_POST['confirm_cloud_only'] );
        if ( ! $waba || ! $phone_id || ! $token ) { update_option( 'woo_ai_supplier_group_eligibility', 'unknown' ); self::redirect( 'woo-ai-supplier-whatsapp', 'error', 'أدخل WABA ID وPhone Number ID وAccess Token أولاً.' ); }
        $version = get_option( 'woo_ai_supplier_meta_api_version', 'v27.0' );
        $response = wp_remote_get( 'https://graph.facebook.com/' . rawurlencode( $version ) . '/' . rawurlencode( $waba ) . '?fields=id,name,status,business_verification_status,whatsapp_business_manager_messaging_limit&access_token=' . rawurlencode( $token ), array( 'timeout'=>20 ) );
        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) { update_option( 'woo_ai_supplier_group_eligibility', 'unknown' ); self::redirect( 'woo-ai-supplier-whatsapp', 'error', 'تعذر التحقق من WABA لدى Meta. راجع الصلاحيات والبيانات.' ); }
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( empty( $data['id'] ) || (string) $data['id'] !== (string) $waba ) { update_option( 'woo_ai_supplier_group_eligibility', 'unknown' ); self::redirect( 'woo-ai-supplier-whatsapp', 'error', 'لم تتطابق هوية WABA في استجابة Meta.' ); }
        // OBA and Cloud-only are explicitly confirmed by the account owner; the Graph WABA read alone does not prove OBA or exclude Coexistence.
        if ( $oba && $cloud_only && isset( $data['status'] ) && $data['status'] === 'ACTIVE' ) {
            update_option( 'woo_ai_supplier_group_eligibility', 'provisionally_verified' );
            update_option( 'woo_ai_supplier_group_eligibility_note', 'WABA API read succeeded; OBA and non-Coexistence were owner-confirmed. A live Groups API capability check is still required before enabling group creation.' );
            self::redirect( 'woo-ai-supplier-whatsapp', 'error', 'تم التحقق من WABA فقط. الأهلية مبدئية؛ لم يتم إثبات Groups API ولم يتم تفعيل إنشاء المجموعات.' );
        }
        update_option( 'woo_ai_supplier_group_eligibility', 'ineligible_or_unconfirmed' );
        self::redirect( 'woo-ai-supplier-whatsapp', 'error', 'فحص WABA نجح، لكن تأكيد OBA وCloud API غير Coexistence مطلوب. لم يتم تفعيل Groups API.' );
    }

    public static function register_routes() {
        register_rest_route( self::REST_NS, '/webhook', array(
            array( 'methods'=>'GET', 'callback'=>array( __CLASS__, 'verify_webhook' ), 'permission_callback'=>'__return_true' ),
            array( 'methods'=>'POST', 'callback'=>array( __CLASS__, 'receive_webhook' ), 'permission_callback'=>'__return_true' ),
        ) );
    }
    public static function verify_webhook( $request ) {
        $mode = (string) $request->get_param( 'hub_mode' ); $token = (string) $request->get_param( 'hub_verify_token' ); $challenge = (string) $request->get_param( 'hub_challenge' );
        // Meta sends dotted parameter names; support both forms.
        if ( ! $mode ) $mode = (string) $request->get_param( 'hub.mode' ); if ( ! $token ) $token = (string) $request->get_param( 'hub.verify_token' ); if ( ! $challenge ) $challenge = (string) $request->get_param( 'hub.challenge' );
        if ( $mode === 'subscribe' && hash_equals( (string) get_option( 'woo_ai_supplier_webhook_verify_token', '' ), $token ) ) return new WP_REST_Response( $challenge, 200, array( 'Content-Type'=>'text/plain' ) );
        return new WP_REST_Response( 'Forbidden', 403 );
    }

    public static function receive_webhook( $request ) {
        $raw = $request->get_body(); $secret = Woo_AI_Vision_Secrets::get( 'woo_ai_supplier_app_secret' );
        if ( $secret === '' ) return new WP_REST_Response( array( 'error'=>'webhook_secret_not_configured' ), 503 );
        $signature = $request->get_header( 'x-hub-signature-256' ); $expected = 'sha256=' . hash_hmac( 'sha256', $raw, $secret ); if ( ! $signature || ! hash_equals( $expected, $signature ) ) return new WP_REST_Response( array( 'error'=>'invalid_signature' ), 401 );
        $payload = json_decode( $raw, true ); if ( ! is_array( $payload ) ) return new WP_REST_Response( array( 'error'=>'invalid_json' ), 400 );
        foreach ( (array) ( $payload['entry'] ?? array() ) as $entry ) foreach ( (array) ( $entry['changes'] ?? array() ) as $change ) {
            $value = $change['value'] ?? array(); foreach ( (array) ( $value['messages'] ?? array() ) as $message ) self::store_message( $message );
        }
        return new WP_REST_Response( array( 'received'=>true ), 200 );
    }

    private static function store_message( $message ) {
        global $wpdb;
        $message_id = sanitize_text_field( $message['id'] ?? '' ); if ( $message_id === '' ) return;
        $table = self::table( 'supplier_inbox' ); if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE message_id=%s", $message_id ) ) ) return;
        $phone = self::normalize_phone( $message['from'] ?? '' ); $supplier = $wpdb->get_row( $wpdb->prepare( 'SELECT id FROM ' . self::table( 'suppliers' ) . ' WHERE phone=%s AND status="active"', $phone ) );
        $text = ''; $media_id = ''; $mime = '';
        if ( isset( $message['text']['body'] ) ) $text = sanitize_textarea_field( $message['text']['body'] );
        foreach ( array( 'image','document' ) as $kind ) if ( isset( $message[ $kind ]['id'] ) ) { $media_id = sanitize_text_field( $message[ $kind ]['id'] ); $mime = sanitize_mime_type( $message[ $kind ]['mime_type'] ?? '' ); if ( $kind === 'document' && $text === '' ) $text = sanitize_text_field( $message[ $kind ]['filename'] ?? '' ); break; }
        $wpdb->insert( $table, array( 'message_id'=>$message_id, 'supplier_id'=>$supplier ? (int) $supplier->id : 0, 'sender_phone'=>$phone, 'message_text'=>$text, 'media_id'=>$media_id, 'mime_type'=>$mime, 'state'=>'received', 'raw_event'=>wp_json_encode( $message ), 'created_at'=>current_time( 'mysql' ) ), array( '%s','%d','%s','%s','%s','%s','%s','%s','%s' ) );
        $inbox_id = (int) $wpdb->insert_id;
        if ( $inbox_id && ! $supplier ) { $wpdb->update( $table, array( 'state'=>'unregistered_sender' ), array( 'id'=>$inbox_id ), array( '%s' ), array( '%d' ) ); return; }
        if ( $inbox_id && $media_id ) self::download_media( $inbox_id, $media_id, $mime );
    }

    private static function download_media( $inbox_id, $media_id, $mime_hint ) {
        global $wpdb;
        $token = Woo_AI_Vision_Secrets::get( 'woo_ai_supplier_access_token' ); $version = get_option( 'woo_ai_supplier_meta_api_version', 'v27.0' );
        if ( ! $token ) return;
        $meta = wp_remote_get( 'https://graph.facebook.com/' . rawurlencode( $version ) . '/' . rawurlencode( $media_id ), array( 'headers'=>array( 'Authorization'=>'Bearer ' . $token ), 'timeout'=>20 ) );
        if ( is_wp_error( $meta ) || wp_remote_retrieve_response_code( $meta ) !== 200 ) { $wpdb->update( self::table( 'supplier_inbox' ), array( 'state'=>'media_error' ), array( 'id'=>$inbox_id ), array( '%s' ), array( '%d' ) ); return; }
        $info = json_decode( wp_remote_retrieve_body( $meta ), true ); $url = esc_url_raw( $info['url'] ?? '' ); $mime = sanitize_mime_type( $info['mime_type'] ?? $mime_hint ); $size = absint( $info['file_size'] ?? 0 );
        if ( ! $url || ( $size && $size > 15 * MB_IN_BYTES ) || ! in_array( $mime, array( 'image/jpeg','image/png','image/webp' ), true ) ) { $wpdb->update( self::table( 'supplier_inbox' ), array( 'state'=>'media_rejected' ), array( 'id'=>$inbox_id ) ); return; }
        $download = wp_remote_get( $url, array( 'headers'=>array( 'Authorization'=>'Bearer ' . $token ), 'timeout'=>45, 'limit_response_size'=>15 * MB_IN_BYTES ) );
        if ( is_wp_error( $download ) || wp_remote_retrieve_response_code( $download ) !== 200 ) { $wpdb->update( self::table( 'supplier_inbox' ), array( 'state'=>'media_error' ), array( 'id'=>$inbox_id ) ); return; }
        $bytes = wp_remote_retrieve_body( $download ); if ( strlen( $bytes ) < 100 || strlen( $bytes ) > 15 * MB_IN_BYTES ) { $wpdb->update( self::table( 'supplier_inbox' ), array( 'state'=>'media_rejected' ), array( 'id'=>$inbox_id ) ); return; }
        $tmp = wp_tempnam( 'woo-ai-supplier-' ); if ( ! $tmp ) return; file_put_contents( $tmp, $bytes );
        $checked = wp_check_filetype_and_ext( $tmp, 'supplier-upload' ); $real_mime = function_exists( 'mime_content_type' ) ? mime_content_type( $tmp ) : '';
        if ( ! in_array( $real_mime, array( 'image/jpeg','image/png','image/webp' ), true ) ) { @unlink( $tmp ); $wpdb->update( self::table( 'supplier_inbox' ), array( 'state'=>'media_rejected' ), array( 'id'=>$inbox_id ) ); return; }
        require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/media.php'; require_once ABSPATH . 'wp-admin/includes/image.php';
        $ext = $real_mime === 'image/png' ? 'png' : ( $real_mime === 'image/webp' ? 'webp' : 'jpg' ); $file = array( 'name'=>'supplier-' . $inbox_id . '.' . $ext, 'type'=>$real_mime, 'tmp_name'=>$tmp, 'error'=>0, 'size'=>strlen( $bytes ) );
        $attachment_id = media_handle_sideload( $file, 0, 'صورة واردة من مورد' );
        if ( is_wp_error( $attachment_id ) ) { @unlink( $tmp ); $wpdb->update( self::table( 'supplier_inbox' ), array( 'state'=>'media_error' ), array( 'id'=>$inbox_id ) ); return; }
        $sha = hash( 'sha256', $bytes );
        $duplicate = get_posts( array( 'post_type'=>'attachment', 'post_status'=>'inherit', 'fields'=>'ids', 'posts_per_page'=>1, 'meta_key'=>'_woo_ai_supplier_sha256', 'meta_value'=>$sha ) );
        if ( ! empty( $duplicate ) ) { wp_delete_attachment( $attachment_id, true ); $attachment_id = (int) $duplicate[0]; }
        else { update_post_meta( $attachment_id, '_woo_ai_supplier_sha256', $sha ); }
        $wpdb->update( self::table( 'supplier_inbox' ), array( 'attachment_id'=>(int) $attachment_id, 'mime_type'=>$real_mime, 'state'=>'received' ), array( 'id'=>$inbox_id ), array( '%d','%s','%s' ), array( '%d' ) );
    }

    public static function stage_product() {
        if ( ! current_user_can( 'edit_products' ) ) wp_die( 'Forbidden', 403 ); $id = absint( $_POST['inbox_id'] ?? 0 ); check_admin_referer( 'woo_ai_supplier_stage_' . $id ); global $wpdb;
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'supplier_inbox' ) . ' WHERE id=%d', $id ) );
        if ( ! $row || ! $row->attachment_id || $row->product_id ) self::redirect( 'woo-ai-supplier-inbox', 'error', 'العنصر غير جاهز أو سبق تحويله.' );
        $name = sanitize_text_field( wp_unslash( $_POST['product_name'] ?? '' ) ); if ( $name === '' ) self::redirect( 'woo-ai-supplier-inbox', 'error', 'اسم المنتج مطلوب.' );
        $product = new WC_Product_Simple(); $product->set_name( $name ); $product->set_status( 'draft' ); $product->set_description( sanitize_textarea_field( $row->message_text ) ); $product->set_image_id( (int) $row->attachment_id ); $product->set_catalog_visibility( 'hidden' ); $product_id = $product->save();
        if ( $product_id ) { update_post_meta( $product_id, '_woo_ai_supplier_id', (int) $row->supplier_id ); update_post_meta( $product_id, '_woo_ai_supplier_inbox_id', $id ); $wpdb->update( self::table( 'supplier_inbox' ), array( 'product_id'=>(int) $product_id, 'state'=>'draft_created' ), array( 'id'=>$id ), array( '%d','%s' ), array( '%d' ) ); }
        self::redirect( 'woo-ai-supplier-inbox', 'updated' );
    }

    public static function delete_record() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Forbidden', 403 ); $kind = sanitize_key( $_GET['kind'] ?? '' ); $id = absint( $_GET['id'] ?? 0 ); check_admin_referer( 'woo_ai_supplier_delete_' . $kind . '_' . $id ); global $wpdb;
        if ( $kind === 'supplier' ) { $wpdb->delete( self::table( 'suppliers' ), array( 'id'=>$id ), array( '%d' ) ); $wpdb->delete( self::table( 'supplier_group_members' ), array( 'supplier_id'=>$id ), array( '%d' ) ); }
        self::redirect( 'woo-ai-suppliers', 'updated' );
    }

    private static function delete_link( $kind, $id ) { $url = wp_nonce_url( admin_url( 'admin-post.php?action=woo_ai_supplier_delete&kind=' . $kind . '&id=' . absint( $id ) ), 'woo_ai_supplier_delete_' . $kind . '_' . absint( $id ) ); return '<a href="' . esc_url( $url ) . '" onclick="return confirm(\'هل أنت متأكد؟\')">حذف</a>'; }
    private static function normalize_phone( $phone ) { $phone = preg_replace( '/[^0-9]/', '', (string) $phone ); return strlen( $phone ) >= 8 && strlen( $phone ) <= 15 ? $phone : ''; }
    private static function guess_product_name( $text ) { $text = trim( wp_strip_all_tags( (string) $text ) ); if ( ! $text ) return ''; return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 100 ) : substr( $text, 0, 100 ); }
    private static function redirect( $page, $key = '', $value = '' ) { $url = admin_url( 'admin.php?page=' . $page ); if ( $key ) $url = add_query_arg( $key, $value, $url ); wp_safe_redirect( $url ); exit; }
}

Woo_AI_Supplier_Hub::boot();
