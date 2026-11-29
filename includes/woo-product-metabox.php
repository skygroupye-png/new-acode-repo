<?php
defined( 'ABSPATH' ) || exit;

class Woo_AI_Vision_Product_Metabox {

    public static function init() {
        add_action( 'add_meta_boxes_product', array( __CLASS__, 'add_metabox' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
        add_action( 'admin_head', array( __CLASS__, 'metabox_styles' ) );
    }

    public static function enqueue( $hook ) {
        global $post_type;
        if ( $post_type !== 'product' ) return;

        wp_enqueue_media();

        wp_enqueue_script(
            'woo-ai-vision-metabox',
            WOO_AI_VISION_URL . 'assets/metabox-upload.js',
            array( 'jquery' ),
            WOO_AI_VISION_VERSION,
            true
        );

        wp_localize_script( 'woo-ai-vision-metabox', 'wooAiVision', array(
            'ajaxurl'   => admin_url( 'admin-ajax.php' ),
            'nonce'     => wp_create_nonce( 'woo_ai_vision_ajax_nonce' ),
            'seo_nonce' => wp_create_nonce( 'woo_ai_seo_nonce' ),
        ) );
    }

    public static function add_metabox() {
        add_meta_box(
            'woo_ai_vision_quick_access',
            '🧠 الناشر الذكي بالذكاء الاصطناعي',
            array( __CLASS__, 'render_metabox' ),
            'product',
            'side',
            'high'
        );
    }

    public static function render_metabox() {
        ?>
        <div style="padding:8px 4px;direction:rtl;">

            <div id="woo-ai-mb-upload-area">
                <div style="background:linear-gradient(135deg,#eff6ff 0%,#dbeafe 100%);border-radius:10px;padding:14px 10px;margin-bottom:10px;text-align:center;">
                    <div style="font-size:32px;line-height:1;margin-bottom:6px;">🧠</div>
                    <p style="margin:0;color:#1e40af;font-weight:700;font-size:12px;">ولّد منتجاً من صورة</p>
                </div>

                <button type="button" id="woo-ai-mb-direct-upload-btn" class="button button-primary button-hero"
                    style="width:100%;background:linear-gradient(135deg,#10b981 0%,#059669 100%);border:none;font-weight:700;font-size:12px;padding:10px;height:auto;line-height:1.4;border-radius:6px;margin-bottom:6px;color:#fff;">
                    📱 رفع من الهاتف
                </button>

                <button type="button" id="woo-ai-mb-select-btn" class="button"
                    style="width:100%;font-size:11px;padding:7px;line-height:1.4;height:auto;border-radius:6px;">
                    🖼️ اختر من مكتبة الوسائط
                </button>

                <input type="file" id="woo-ai-mb-file-input" accept="image/*" style="display:none;" />
            </div>

            <div id="woo-ai-mb-preview-area" style="display:none;text-align:center;">
                <img id="woo-ai-mb-preview-img" src="" style="max-width:100%;max-height:220px;border-radius:8px;margin-bottom:10px;" />
                <input type="hidden" id="woo-ai-mb-attachment-id" value="" />

                <button type="button" id="woo-ai-mb-analyze-btn" class="button button-primary"
                    style="width:100%;background:linear-gradient(135deg,#3b82f6 0%,#2563eb 100%);border:none;font-weight:700;font-size:12px;padding:10px;height:auto;line-height:1.4;border-radius:6px;margin-bottom:6px;color:#fff;">
                    🧠 تحليل بالذكاء الاصطناعي
                </button>

                <button type="button" id="woo-ai-mb-remove-btn" class="button"
                    style="width:100%;font-size:11px;padding:6px;border-radius:6px;">
                    ✕ إزالة الصورة
                </button>
            </div>

            <!-- زر تحسين SEO -->
            <div style="margin-top: 15px; border-top: 1px solid #e2e8f0; padding-top: 15px;">
                <button type="button" id="woo-ai-mb-seo-btn" class="button button-primary" style="width:100%; background:linear-gradient(135deg,#3b82f6 0%,#2563eb 100%); border:none; font-weight:700; font-size:12px; padding:10px; height:auto; line-height:1.4; border-radius:6px; color:#fff; margin-bottom: 8px;">
                    🚀 تحسين SEO بالذكاء الاصطناعي
                </button>
                <button type="button" id="woo-ai-mb-desc-btn" class="button button-primary" style="width:100%; background:linear-gradient(135deg,#8b5cf6 0%,#6d28d9 100%); border:none; font-weight:700; font-size:12px; padding:10px; height:auto; line-height:1.4; border-radius:6px; color:#fff;">
                    ✨ توليد الوصف التلقائي (للتجميل)
                </button>
                <button type="button" id="woo-ai-mb-restore-btn" class="button" style="width:100%; margin-top:8px;">
                    ↩️ استعادة الوصف السابق
                </button>
                <p style="font-size:11px;color:#64748b;margin:6px 0 0;">يفضل توليد الوصف أولاً ثم تحسين SEO. الاستعادة تعيد آخر نسخة محفوظة قبل أول توليد.</p>
            </div>

            <div id="woo-ai-mb-status" style="margin-top:8px;"></div>
        </div>
        <?php
    }

    public static function metabox_styles() {
        $screen = get_current_screen();
        if ( ! $screen || $screen->id !== 'product' ) return;
        ?>
        <style>
            #woo_ai_vision_quick_access .postbox-header {
                background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%) !important;
                border-bottom: none !important;
                border-radius: 8px 8px 0 0;
            }
            #woo_ai_vision_quick_access .postbox-header h2 {
                color: #fff !important;
                font-weight: 700 !important;
                font-size: 12px !important;
            }
            #woo_ai_vision_quick_access .postbox-header .handle-actions button {
                color: #fff !important;
            }
            #woo_ai_vision_quick_access {
                border: none !important;
                box-shadow: 0 2px 8px rgba(0,0,0,0.08) !important;
                border-radius: 8px !important;
                overflow: hidden;
            }
            #woo_ai_vision_quick_access .inside {
                padding: 10px 12px !important;
                margin: 0 !important;
            }
        </style>
        <?php
    }
}

Woo_AI_Vision_Product_Metabox::init();
