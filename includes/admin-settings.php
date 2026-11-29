<?php
/**
 * قالب إعدادات لوحة التحكم
 */
defined( 'ABSPATH' ) || exit;

function woo_ai_vision_render_admin_settings() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }

    // معالجة حفظ الإعدادات
    if ( isset( $_POST['woo_ai_vision_save_settings'] ) ) {
        $secret_save_failed = false;
        if ( isset( $_POST['woo_ai_vision_settings_nonce'] ) && wp_verify_nonce( $_POST['woo_ai_vision_settings_nonce'], 'woo_ai_vision_save_nonce' ) ) {
            
            $submitted_api_key = isset( $_POST['woo_ai_vision_api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['woo_ai_vision_api_key'] ) ) ) : '';
            $submitted_newapi_key = isset( $_POST['woo_ai_vision_newapi_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['woo_ai_vision_newapi_key'] ) ) ) : '';
            if ( $submitted_api_key !== '' ) {
                $secret_result = Woo_AI_Vision_Secrets::set( 'woo_ai_vision_api_key', $submitted_api_key );
                if ( is_wp_error( $secret_result ) ) {
                    $secret_save_failed = true;
                    echo '<div class="notice notice-error"><p>' . esc_html( $secret_result->get_error_message() ) . '</p></div>';
                }
            }
            if ( $submitted_newapi_key !== '' ) {
                $secret_result = Woo_AI_Vision_Secrets::set( 'woo_ai_vision_newapi_key', $submitted_newapi_key );
                if ( is_wp_error( $secret_result ) ) {
                    $secret_save_failed = true;
                    echo '<div class="notice notice-error"><p>' . esc_html( $secret_result->get_error_message() ) . '</p></div>';
                }
            }

            $provider = isset( $_POST['woo_ai_vision_provider'] ) ? sanitize_key( wp_unslash( $_POST['woo_ai_vision_provider'] ) ) : 'newapi';
            update_option( 'woo_ai_vision_provider', in_array( $provider, array( 'newapi', 'gemini' ), true ) ? $provider : 'newapi' );
            $newapi_url = isset( $_POST['woo_ai_vision_newapi_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['woo_ai_vision_newapi_url'] ) ), array( 'http', 'https' ) ) : '';
            if ( $newapi_url !== '' ) {
                update_option( 'woo_ai_vision_newapi_url', $newapi_url );
            }
            update_option( 'woo_ai_vision_image_model', sanitize_text_field( wp_unslash( $_POST['woo_ai_vision_image_model'] ?? 'openai/dall-e-3' ) ) );
            $text_model = isset( $_POST['woo_ai_vision_text_model'] ) ? sanitize_text_field( wp_unslash( $_POST['woo_ai_vision_text_model'] ) ) : 'smart-advisor';
            update_option( 'woo_ai_vision_text_model', $text_model !== '' ? $text_model : 'smart-advisor' );
            $default_status = isset( $_POST['woo_ai_vision_default_status'] ) ? sanitize_key( wp_unslash( $_POST['woo_ai_vision_default_status'] ) ) : 'draft';
            update_option( 'woo_ai_vision_default_status', in_array( $default_status, array( 'draft', 'publish' ), true ) ? $default_status : 'draft' );
            $image_size = isset( $_POST['woo_ai_vision_image_size'] ) ? sanitize_text_field( wp_unslash( $_POST['woo_ai_vision_image_size'] ) ) : '800x800';
            update_option( 'woo_ai_vision_image_size', in_array( $image_size, array( '800x800', '1000x1000', 'original' ), true ) ? $image_size : '800x800' );
            update_option( 'woo_ai_vision_auto_optimize', isset( $_POST['woo_ai_vision_auto_optimize'] ) && $_POST['woo_ai_vision_auto_optimize'] === 'yes' ? 'yes' : 'no' );

            if ( ! $secret_save_failed ) {
                echo '<div class="notice notice-success is-dismissible"><p>تم حفظ الإعدادات بنجاح! 💾</p></div>';
            }
        } else {
            echo '<div class="notice notice-error is-dismissible"><p>فشل التحقق الأمني (Nonce). يرجى تحديث الصفحة والمحاولة مجدداً.</p></div>';
        }
    }

    // جلب الإعدادات الحالية
    $api_key        = Woo_AI_Vision_Secrets::get( 'woo_ai_vision_api_key' );
    $provider       = get_option( 'woo_ai_vision_provider', 'newapi' );
    $newapi_url     = get_option( 'woo_ai_vision_newapi_url', '' );
    $newapi_key     = Woo_AI_Vision_Secrets::get( 'woo_ai_vision_newapi_key' );
    $image_model    = get_option( 'woo_ai_vision_image_model', 'openai/dall-e-3' );
    $text_model     = get_option( 'woo_ai_vision_text_model', 'smart-advisor' );
    $default_status = get_option( 'woo_ai_vision_default_status', 'draft' );
    $image_size     = get_option( 'woo_ai_vision_image_size', '800x800' );
    $auto_optimize  = get_option( 'woo_ai_vision_auto_optimize', 'yes' );

    ?>
    
<style>
    @media (max-width: 768px) {
        .woo-ai-grid { grid-template-columns: 1fr !important; }
    }
</style>
<div class="wrap" style="max-width:1000px; margin:30px auto; font-family:system-ui, sans-serif; direction:rtl; text-align:right;">
        <h1 style="font-weight:800; display:flex; align-items:center; gap:10px; color:#0f172a; margin-bottom:5px;">
            🧠 WooCommerce AI Vision Auto-Publisher
        </h1>
        <p style="color:#64748b; font-size:15px; margin-bottom:25px;">
            أداة لتحويل صور المنتجات إلى منتجات WooCommerce، مع توليد بيانات المحتوى وSEO.
        </p>
        <div class="notice notice-info"><p>مفاتيح API تُخزّن مشفّرة في قاعدة البيانات. اترك حقول المفاتيح فارغة للاحتفاظ بالقيم الحالية.</p></div>

        <div style="display:grid; grid-template-columns:1fr; gap:25px;">
            
            <!-- 1. قسم رفع الصور -->
            <div style="background:#fff; padding:30px; border-radius:12px; border:1px solid #e2e8f0; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
                <h3 style="margin-top:0; font-size:18px; color:#1e293b; border-bottom:1px solid #f1f5f9; padding-bottom:12px; margin-bottom:20px;">
                    🔮 رفع ومعالجة صورة منتج جديد
                </h3>

                <div class="woo-ai-grid" style="display:grid; grid-template-columns:1fr 1fr; gap:15px; margin-bottom:20px;">
                    <div class="woo-ai-vision-uploader-area" id="woo-ai-vision-main-uploader" style="border:2px dashed #10b981; border-radius:8px; text-align:center; padding:20px; background:#ecfdf5;">
                        <span style="font-size:30px; display:block; margin-bottom:10px;">📸</span>
                        <h4 style="margin:0 0 10px; font-size:14px; color:#047857;">صورة المنتج الرئيسية</h4>
                        <div style="display:flex; gap:8px; justify-content:center; flex-wrap:wrap;">
                            <button type="button" class="button" id="woo-ai-vision-select-main-btn" style="background:#10b981; color:#fff; border:none;">اختر من المكتبة</button>
                            <label for="woo-ai-vision-upload-main-input" class="button" style="background:#059669; color:#fff; border:none; cursor:pointer; padding:0 12px; height:30px; line-height:28px; display:inline-block;">📱 رفع من الهاتف</label>
                        </div>
                        <input type="file" id="woo-ai-vision-upload-main-input" accept="image/*" style="opacity:0; position:absolute; z-index:-1; width:1px; height:1px;" />
                        <div id="woo-ai-vision-main-preview" style="display:none; margin-top:15px;">
                            <img id="woo-ai-vision-main-preview-img" src="" style="max-height:120px; border-radius:8px;" />
                        </div>
                    </div>

                    <div class="woo-ai-vision-uploader-area" id="woo-ai-vision-attr-uploader" style="border:2px dashed #f59e0b; border-radius:8px; text-align:center; padding:20px; background:#fffbeb;">
                        <span style="font-size:30px; display:block; margin-bottom:10px;">🏷️</span>
                        <h4 style="margin:0 0 10px; font-size:14px; color:#b45309;">صورة السمات (المقاسات/الألوان)</h4>
                        <div style="display:flex; gap:8px; justify-content:center; flex-wrap:wrap;">
                            <button type="button" class="button" id="woo-ai-vision-select-attr-btn" style="background:#f59e0b; color:#fff; border:none;">اختر من المكتبة</button>
                            <label for="woo-ai-vision-upload-attr-input" class="button" style="background:#d97706; color:#fff; border:none; cursor:pointer; padding:0 12px; height:30px; line-height:28px; display:inline-block;">📱 رفع من الهاتف</label>
                        </div>
                        <input type="file" id="woo-ai-vision-upload-attr-input" accept="image/*" style="opacity:0; position:absolute; z-index:-1; width:1px; height:1px;" />
                        <div id="woo-ai-vision-attr-preview" style="display:none; margin-top:15px;">
                            <img id="woo-ai-vision-attr-preview-img" src="" style="max-height:120px; border-radius:8px;" />
                        </div>
                    </div>
                </div>

                <input type="hidden" id="woo-ai-import-source-url" value="" />
                <input type="hidden" id="woo-ai-vision-attr-id" value="" />
                <input type="hidden" id="woo-ai-vision-main-id" value="" />

                <div style="text-align:center; margin-bottom:25px;">
                    <button type="button" id="woo-ai-vision-analyze-btn" class="button button-primary" style="width:100%; background:#3b82f6; color:#fff; border:none; font-weight:bold; font-size:16px; padding:12px; border-radius:6px;">🔍 تحليل الصور بالذكاء الاصطناعي</button>
                </div>

                <div id="woo-ai-vision-loading-box" style="display:none; background:#eff6ff; border:1px solid #bfdbfe; border-radius:8px; padding:20px; margin-bottom:20px; color:#1e40af;">
                    <div style="display:flex; align-items:center; gap:10px; font-weight:bold;">
                        <span class="spinner is-active" style="float:none; margin:0;"></span>
                        <span>جاري معالجة البيانات...</span>
                    </div>
                </div>

                <div id="woo-ai-vision-step-2" style="display:none; border-top:2px dashed #e2e8f0; padding-top:25px;">
                    <h3 style="font-size:18px; color:#1e293b; margin-bottom:15px;">خطوة 2: مراجعة تفاصيل المنتج</h3>
                    <div style="margin-bottom:15px;">
                        <label style="display:block; font-weight:600; margin-bottom:5px;">اسم المنتج المقترح</label>
                        <input type="text" id="generated-product-name" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:6px;" />
                    </div>
                    <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:15px; margin-bottom:15px;">
                        <div>
                            <label style="display:block; font-weight:600; margin-bottom:5px;">السعر المقترح</label>
                            <input type="text" id="generated-product-price" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:6px;" />
                        </div>
                        <div>
                            <label style="display:block; font-weight:600; margin-bottom:5px;">رمز المنتج (SKU)</label>
                            <input type="text" id="generated-product-sku" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:6px; background:#f1f5f9;" />
                        </div>
                        <div>
                            <label style="display:block; font-weight:600; margin-bottom:5px;">الكمية</label>
                            <input type="number" id="generated-product-stock" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:6px;" value="0" />
                        </div>
                    </div>
                    <div style="margin-bottom:15px;">
                        <label style="display:block; font-weight:600; margin-bottom:5px;">التصنيف المقترح</label>
                        <select id="generated-product-cat" multiple size="4" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:6px;">
                            <option value="" disabled>— اختر تصنيفاً (يمكن اختيار أكثر من واحد) —</option>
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
                    <div style="margin-bottom:20px;">
                        <label style="display:block; font-weight:600; margin-bottom:5px;">الوصف التسويقي</label>
                        <textarea id="generated-product-desc" rows="4" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:6px;"></textarea>
                    </div>
                    <button type="button" id="woo-ai-vision-publish-btn" class="button button-primary" style="background:#2563eb; width:100%; padding:12px; font-size:15px; color:#fff; border:none; border-radius:6px; font-weight:bold;">نشر المنتج فورا في كتالوج ووكومرس 🚀</button>
                </div>

                <div id="woo-ai-vision-notice-center" style="margin-top:15px;"></div>
            </div>

            <!-- 2. قسم الاستيراد الفردي والسريع -->
            <div style="background:#fff; padding:30px; border-radius:12px; border:1px solid #e2e8f0; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
                <h3 style="margin-top:0; font-size:18px; color:#1e293b; border-bottom:1px solid #f1f5f9; padding-bottom:12px; margin-bottom:20px;">
                    🔗 استيراد منتج من رابط خارجي
                </h3>
                
                <div style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:20px;">
                    <input type="url" id="woo-ai-import-url" placeholder="https://example.com/product/..." style="flex:1; min-width:250px; padding:10px; border:1px solid #cbd5e1; border-radius:6px;" />
                    <button type="button" id="woo-ai-import-url-btn" style="background:#6366f1; color:#fff; border:none; padding:10px 25px; border-radius:6px; font-weight:bold; cursor:pointer;">📥 استيراد</button>
                </div>

                <hr style="border:0; border-top:1px dashed #cbd5e1; margin:20px 0;" />
                
                <h4 style="margin:0 0 10px; color:#1e293b; font-size:16px;">⚡ استيراد سريع متعدد (بدون انتظار)</h4>
                <p style="color:#64748b; font-size:13px; margin:0 0 10px;">الصق عدة روابط هنا (كل رابط في سطر). سيتم استيرادها فوراً.</p>
                
                <div style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:10px; background:#f8fafc; padding:10px; border-radius:6px; border:1px solid #e2e8f0;">
                    <div style="flex:1; min-width:150px;">
                        <label style="display:block; font-weight:600; margin-bottom:5px; font-size:13px; color:#334155;">📌 حالة النشر:</label>
                        <select id="woo-ai-fast-publish-status" style="width:100%; padding:8px; border:1px solid #cbd5e1; border-radius:6px;">
                            <option value="draft" selected>📝 حفظ كمسودة</option>
                            <option value="publish">✅ نشر مباشر</option>
                        </select>
                        <label style="display:flex; align-items:center; gap:6px; margin-top:10px; font-size:13px; color:#1e293b; cursor:pointer;">
                            <input type="checkbox" id="woo-ai-fast-ai-rewrite" value="yes" />
                            <span>✨ إعادة صياغة الوصف (حسب القالب)</span>
                        </label>
                        <label style="display:flex; align-items:center; gap:6px; margin-top:5px; font-size:13px; color:#1e293b; cursor:pointer;">
                            <input type="checkbox" id="woo-ai-fast-auto-cat" value="yes" />
                            <span>🧠 تصنيف تلقائي بالذكاء (حسب الاسم والوصف)</span>
                        </label>
                    </div>
                    <div style="flex:1; min-width:220px;">
                        <label style="display:block; font-weight:600; margin-bottom:5px; font-size:13px; color:#334155;">🔍 بحث عن تصنيف:</label>
                        <input type="text" id="woo-ai-fast-cat-search" placeholder="اكتب للبحث..." style="width:100%; padding:8px; border:1px solid #cbd5e1; border-radius:6px;" />
                    </div>
                    <div style="flex:1; min-width:220px;">
                        <label style="display:block; font-weight:600; margin-bottom:5px; font-size:13px; color:#334155;">📁 التصنيف المستهدف:</label>
                        <select id="woo-ai-fast-cat" style="width:100%; padding:8px; border:1px solid #cbd5e1; border-radius:6px;">
                            <option value="">— بدون تصنيف —</option>
                            <?php 
                            $all_cats_fast = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
                            if ( ! is_wp_error( $all_cats_fast ) && ! empty( $all_cats_fast ) ) {
                                foreach ( $all_cats_fast as $cat_fast ) {
                                    $ancestors_fast = get_ancestors( $cat_fast->term_id, 'product_cat', 'taxonomy' );
                                    $path_fast = array();
                                    if ( ! empty( $ancestors_fast ) ) {
                                        foreach ( array_reverse( $ancestors_fast ) as $anc_id_fast ) {
                                            $anc_fast = get_term( $anc_id_fast, 'product_cat' );
                                            if ( ! is_wp_error( $anc_fast ) ) $path_fast[] = $anc_fast->name;
                                        }
                                    }
                                    $path_fast[] = $cat_fast->name;
                                    $display_name_fast = implode( ' > ', $path_fast );
                                    echo '<option value="' . esc_attr( $cat_fast->name ) . '">' . esc_html( $display_name_fast ) . '</option>';
                                }
                            }
                            ?>
                        </select>
                    </div>
                </div>

                
                <div style="background:#f8fafc; padding:15px; border:1px dashed #cbd5e1; border-radius:8px; margin-top:15px; margin-bottom:15px;">
                    <label style="display:block; font-weight:600; margin-bottom:5px; color:#1e293b;">🪄 سحب منتجات من رابط تصنيف تلقائياً:</label>
                    <div style="display:flex; gap:10px; flex-wrap:wrap;">
                        <input type="url" id="woo-ai-cat-url" placeholder="https://example.com/category/..." style="flex:1; padding:10px; border:1px solid #cbd5e1; border-radius:6px;" />
                        <button type="button" id="woo-ai-extract-cat-btn" style="background:#8b5cf6; color:#fff; border:none; padding:10px 20px; border-radius:6px; font-weight:bold; cursor:pointer;">🔗 استخراج الروابط</button>
                    </div>
                </div>

                <label style="display:block; font-weight:bold; font-size:14px; color:#1e293b; margin-bottom:8px; margin-top:15px;">📋 ضع روابط المنتجات هنا (كل رابط في سطر منفصل):</label>
                <textarea id="woo-ai-fast-urls" rows="5" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:6px; direction:ltr; text-align:left; font-family:monospace; margin-bottom:10px;" placeholder="https://example.com/product/1&#10;https://example.com/product/2"></textarea>
                
                <button type="button" id="woo-ai-fast-import-btn" style="background:#f59e0b; color:#fff; border:none; padding:10px 25px; border-radius:6px; font-weight:bold; cursor:pointer;">🚀 بدء الاستيراد السريع</button>
                <div id="woo-ai-fast-status-log" style="margin-top:10px; font-size:13px; font-weight:bold; color:#2563eb;"></div>
            </div>

            <!-- 3. نموذج الإعدادات -->
            <div style="background:#fff; padding:30px; border-radius:12px; border:1px solid #e2e8f0; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
                <h3 style="margin-top:0; font-size:18px; color:#1e293b; border-bottom:1px solid #f1f5f9; padding-bottom:12px; margin-bottom:20px;">
                    ⚙️ إعدادات الإضافة والذكاء الاصطناعي
                </h3>

                <form method="post" action="">
                    <?php wp_nonce_field( 'woo_ai_vision_save_nonce', 'woo_ai_vision_settings_nonce' ); ?>

                    <table class="form-table" style="width:100%;">
                        <tr>
                            <th scope="row" style="width:30%; font-weight:600; text-align:right; padding:15px 10px;">
                                مزود الذكاء الاصطناعي:
                            </th>
                            <td style="padding:15px 10px;">
                                <select name="woo_ai_vision_provider" style="width:100%; max-width:500px; padding:10px; border:1px solid #cbd5e1; border-radius:6px;">
                                    <option value="newapi" <?php selected( $provider, 'newapi' ); ?>>بوابة New API (المعتمد الرئيسي)</option>
                                    <option value="gemini" <?php selected( $provider, 'gemini' ); ?>>Google Gemini (احتياطي)</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row" style="width:30%; font-weight:600; text-align:right; padding:15px 10px;">رابط بوابة New API:</th>
                            <td style="padding:15px 10px;">
                                <input type="url" name="woo_ai_vision_newapi_url" value="<?php echo esc_attr( $newapi_url ); ?>" style="width:100%; max-width:500px; padding:10px; border:1px solid #cbd5e1; border-radius:6px;" placeholder="https://your-newapi-host/v1" />
                            </td>
                        </tr>
                        <tr>
                            <th scope="row" style="width:30%; font-weight:600; text-align:right; padding:15px 10px;">مفتاح بوابة New API (Token):</th>
                            <td style="padding:15px 10px;">
                                <input type="password" name="woo_ai_vision_newapi_key" value="" autocomplete="new-password" style="width:100%; max-width:500px; padding:10px; border:1px solid #cbd5e1; border-radius:6px;" placeholder="اتركه فارغاً للاحتفاظ بالمفتاح الحالي" />
                            </td>
                        </tr>
                        <tr>
                            <th scope="row" style="width:30%; font-weight:600; text-align:right; padding:15px 10px;">نموذج النصوص والتحليل (Text Model):</th>
                            <td style="padding:15px 10px;">
                                <input type="text" name="woo_ai_vision_text_model" value="<?php echo esc_attr( $text_model ); ?>" style="width:100%; max-width:500px; padding:10px; border:1px solid #cbd5e1; border-radius:6px;" placeholder="smart-advisor" />
                            </td>
                        </tr>
                        <tr>
                            <th scope="row" style="width:30%; font-weight:600; text-align:right; padding:15px 10px;">مفتاح Gemini API (احتياطي):</th>
                            <td style="padding:15px 10px;">
                                <input type="password" name="woo_ai_vision_api_key" value="" autocomplete="new-password" style="width:100%; max-width:500px; padding:10px; border:1px solid #cbd5e1; border-radius:6px;" placeholder="يُستخدم فقط عند اختيار Gemini" />
                            </td>
                        </tr>
                        <tr>
                            <th scope="row" style="width:30%; font-weight:600; text-align:right; padding:15px 10px;">حالة نشر المنتج الافتراضية:</th>
                            <td style="padding:15px 10px;">
                                <select name="woo_ai_vision_default_status" style="width:100%; max-width:500px; padding:10px; border:1px solid #cbd5e1; border-radius:6px;">
                                    <option value="draft" <?php selected( $default_status, 'draft' ); ?>>حفظ كمسودة</option>
                                    <option value="publish" <?php selected( $default_status, 'publish' ); ?>>نشر مباشر</option>
                                </select>
                            </td>
                        </tr>
                    </table>

                    <div style="margin-top:25px; border-top:1px solid #f1f5f9; padding-top:20px; display:flex; justify-content:flex-end;">
                        <input type="submit" name="woo_ai_vision_save_settings" class="button button-primary" value="حفظ إعدادات الملحق الذكي" style="background:#2563eb; color:#fff; padding:10px 20px; border:none; border-radius:6px; font-weight:bold; cursor:pointer;" />
                    </div>
                </form>
            </div>
            
        </div>
    </div>
    <?php
}
