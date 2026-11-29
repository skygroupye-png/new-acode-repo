<?php
defined( 'ABSPATH' ) || exit;

function woo_ai_vision_render_seo_settings() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }

    if ( isset( $_POST['woo_ai_seo_save'] ) ) {
        $nonce = isset( $_POST['woo_ai_seo_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['woo_ai_seo_nonce'] ) ) : '';
        if ( wp_verify_nonce( $nonce, 'woo_ai_seo_action' ) ) {
            update_option( 'woo_ai_seo_enable', isset( $_POST['woo_ai_seo_enable'] ) && $_POST['woo_ai_seo_enable'] === 'yes' ? 'yes' : 'no' );
            update_option( 'woo_ai_seo_plugin', 'rankmath' );
            echo '<div class="notice notice-success is-dismissible"><p>تم حفظ إعدادات SEO بنجاح! 🚀</p></div>';
        } else {
            echo '<div class="notice notice-error is-dismissible"><p>فشل التحقق الأمني. حدّث الصفحة وحاول مجدداً.</p></div>';
        }
    }

    $enable = get_option( 'woo_ai_seo_enable', 'yes' );
    $plugin = get_option( 'woo_ai_seo_plugin', 'rankmath' );
    ?>
    <div class="wrap" style="max-width:800px; margin:30px auto; direction:rtl; text-align:right;">
        <h1>🚀 إعدادات تحسين محركات البحث (SEO)</h1>
        <p style="color:#64748b;">تتحكم هذه الصفحة في تفعيل أدوات التوليد اليدوي. تحفظ هذه النسخة بيانات SEO في Rank Math فقط.</p>

        <form method="post" style="background:#fff; padding:30px; border-radius:12px; border:1px solid #e2e8f0; margin-top:20px;">
            <?php wp_nonce_field( 'woo_ai_seo_action', 'woo_ai_seo_nonce' ); ?>

            <table class="form-table">
                <tr>
                    <th scope="row">تفعيل توليد SEO بالذكاء الاصطناعي</th>
                    <td>
                        <label>
                            <input type="checkbox" name="woo_ai_seo_enable" value="yes" <?php checked( $enable, 'yes' ); ?> />
                            تفعيل أزرار توليد SEO والوصف اليدوي داخل صفحات المنتجات والتصنيفات.
                        </label>
                    </td>
                </tr>
                
                
                <tr>
                    <th scope="row">تكامل SEO</th>
                    <td>
                        <strong>Rank Math SEO</strong>
                        <p class="description">هذه النسخة تحفظ حقول Rank Math فقط: العنوان والوصف والكلمة المفتاحية.</p>
                    </td>
                </tr>
            </table>

            <div style="margin-top:20px; text-align:left;">
                <input type="submit" name="woo_ai_seo_save" class="button button-primary" value="حفظ إعدادات SEO" style="background:#2563eb; border:none; padding:10px 20px; border-radius:6px; font-weight:bold;" />
            </div>
        </form>
    </div>
    <?php
}
