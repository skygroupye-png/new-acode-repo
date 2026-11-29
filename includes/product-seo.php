<?php
defined( 'ABSPATH' ) || exit;

function woo_ai_vision_render_product_seo() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    
    // جلب آخر 50 منتج لتجنب إبطاء الصفحة
    $products = get_posts( array( 'post_type' => 'product', 'numberposts' => 50, 'post_status' => 'publish' ) );
    ?>
    <div class="wrap" style="max-width:1000px; margin:30px auto; direction:rtl; text-align:right;">
        <h1>🛍️ توليد SEO احترافي للمنتجات</h1>
        <p style="color:#64748b;">اختر منتجاً أو أكثر، وسيقوم الذكاء الاصطناعي بتوليد (عنوان SEO، وصف، كلمة مفتاحية) وحفظها تلقائياً في إعدادات المنتج.</p>
        
        <div style="background:#fff; padding:20px; border-radius:8px; border:1px solid #e2e8f0; margin-top:20px;">
            <div style="display:flex; justify-content:space-between; margin-bottom:15px;">
                <button type="button" id="woo-ai-bulk-product-seo-btn" class="button button-primary" style="background:#2563eb; border:none; font-weight:bold; padding:8px 20px;">🚀 توليد SEO للمنتجات المحددة</button>
                <div id="product-seo-progress" style="font-weight:bold; color:#2563eb;"></div>
            </div>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width:40px; text-align:center;"><input type="checkbox" id="select-all-products" /></th>
                        <th>اسم المنتج</th>
                        <th style="width:30%;">عنوان SEO الحالي</th>
                        <th style="width:120px; text-align:center;">الإجراء</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( ! empty( $products ) ) : ?>
                        <?php foreach ( $products as $product ) : 
                            $seo_title = get_post_meta( $product->ID, 'rank_math_title', true );
                        ?>
                            <tr data-id="<?php echo esc_attr( $product->ID ); ?>">
                                <td style="text-align:center;"><input type="checkbox" class="product-checkbox" value="<?php echo esc_attr( $product->ID ); ?>" /></td>
                                <td><strong><?php echo esc_html( $product->post_title ); ?></strong></td>
                                <td class="product-seo-preview"><?php echo $seo_title ? esc_html( $seo_title ) : '<span style="color:#cbd5e1;">لم يتم التوليد</span>'; ?></td>
                                <td style="text-align:center;">
                                    <button type="button" class="button generate-single-product-seo" data-id="<?php echo esc_attr( $product->ID ); ?>" data-name="<?php echo esc_attr( $product->post_title ); ?>" style="background:#3b82f6; color:#fff; border:none; font-size:11px;">توليد SEO</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <tr><td colspan="4">لا توجد منتجات منشورة.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <script>
    jQuery(document).ready(function($) {
        $('#select-all-products').on('change', function() {
            $('.product-checkbox').prop('checked', $(this).prop('checked'));
        });

        // توليد فردي
        $('.generate-single-product-seo').on('click', function() {
            var btn = $(this), id = btn.data('id'), name = btn.data('name'), row = btn.closest('tr');
            btn.prop('disabled', true).text('جاري...'); row.find('.product-seo-preview').html('<span style="color:#f59e0b;">⏳ يتم التوليد...</span>');
            
            $.ajax({
                url: ajaxurl, type: 'POST',
                data: { action: 'woo_ai_generate_product_seo', product_id: id, product_name: name, nonce: '<?php echo wp_create_nonce("woo_ai_seo_nonce"); ?>' },
                success: function(res) {
                    if(res.success) { 
                        row.find('.product-seo-preview').text(res.data.title); 
                        btn.prop('disabled', false).text('تم ✅').css('background', '#10b981'); 
                    } else { 
                        alert(res.data.message || 'فشل التوليد'); 
                        btn.prop('disabled', false).text('توليد SEO'); 
                    }
                },
                error: function(xhr) {
                    var msg = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
                        ? xhr.responseJSON.data.message : 'تعذر الاتصال بالخادم (' + xhr.status + ').';
                    alert(msg);
                    btn.prop('disabled', false).text('توليد SEO');
                    row.find('.product-seo-preview').text('لم يتم الحفظ');
                }
            });
        });

        // توليد جماعي
        $('#woo-ai-bulk-product-seo-btn').on('click', function() {
            var ids = [];
            $('.product-checkbox:checked').each(function() { ids.push($(this).val()); });
            if(ids.length === 0) { alert('اختر منتجاً واحداً على الأقل.'); return; }

            var btn = $(this); btn.prop('disabled', true);
            var current = 0;

            function processNext() {
                if(current >= ids.length) {
                    btn.prop('disabled', false);
                    $('#product-seo-progress').text('اكتمل التوليد بنجاح! 🎉');
                    return;
                }
                var id = ids[current];
                var row = $('tr[data-id="' + id + '"]');
                var name = row.find('td:nth-child(2)').text();
                
                $('#product-seo-progress').text('جاري المعالجة: ' + (current + 1) + ' من ' + ids.length);
                row.find('.product-seo-preview').html('<span style="color:#f59e0b;">⏳...</span>');

                $.ajax({
                    url: ajaxurl, type: 'POST',
                    data: { action: 'woo_ai_generate_product_seo', product_id: id, product_name: name, nonce: '<?php echo wp_create_nonce("woo_ai_seo_nonce"); ?>' },
                    complete: function(res) {
                        if(res.responseJSON && res.responseJSON.success) {
                            row.find('.product-seo-preview').text(res.responseJSON.data.title);
                            row.find('.generate-single-product-seo').prop('disabled', false).text('تم ✅');
                        } else {
                            row.find('.product-seo-preview').text('فشل');
                        }
                        current++;
                        setTimeout(processNext, 1000);
                    }
                });
            }
            processNext();
        });
    });
    </script>
    <?php
}
