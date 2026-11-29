<?php
defined( 'ABSPATH' ) || exit;

function woo_ai_vision_render_category_seo() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    $categories = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
    ?>
    <div class="wrap" style="max-width:1000px; margin:30px auto; direction:rtl; text-align:right;">
        <h1>🚀 توليد SEO احترافي للتصنيفات</h1>
        <p style="color:#64748b;">اختر تصنيفاً أو أكثر، وسيقوم الذكاء الاصطناعي بتوليد (عنوان SEO، وصف، كلمة مفتاحية) وحفظها تلقائياً.</p>
        <div style="background:#fff; padding:20px; border-radius:8px; border:1px solid #e2e8f0; margin-top:20px;">
            <div style="display:flex; justify-content:space-between; margin-bottom:15px;">
                <button type="button" id="woo-ai-bulk-seo-btn" class="button button-primary" style="background:#2563eb; border:none; font-weight:bold; padding:8px 20px;">🚀 توليد SEO للتصنيفات المحددة</button>
                <div id="seo-progress-text" style="font-weight:bold; color:#2563eb;"></div>
            </div>
            <table class="wp-list-table widefat fixed striped" id="seo-categories-table">
                <thead>
                    <tr>
                        <th style="width:40px; text-align:center;"><input type="checkbox" id="select-all-cats" /></th>
                        <th>اسم التصنيف</th>
                        <th style="width:30%;">عنوان SEO الحالي (Rank Math)</th>
                        <th style="width:100px; text-align:center;">صورة التصنيف</th>
                        <th style="width:200px; text-align:center;">الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( ! empty( $categories ) && ! is_wp_error( $categories ) ) : ?>
                        <?php foreach ( $categories as $cat ) : 
                            $seo_title = get_term_meta( $cat->term_id, 'rank_math_title', true );
                        ?>
                            <tr data-id="<?php echo esc_attr( $cat->term_id ); ?>">
                                <td style="text-align:center;"><input type="checkbox" class="cat-checkbox" value="<?php echo esc_attr( $cat->term_id ); ?>" /></td>
                                <td><strong><?php echo esc_html( $cat->name ); ?></strong></td>
                                <td class="seo-title-preview"><?php echo $seo_title ? esc_html( $seo_title ) : '<span style="color:#cbd5e1;">لم يتم التوليد</span>'; ?></td>
                                <td style="text-align:center;" class="cat-image-preview">
                                    <?php 
                                    $thumbnail_id = get_term_meta( $cat->term_id, 'thumbnail_id', true );
                                    if ( $thumbnail_id ) {
                                        echo wp_get_attachment_image( $thumbnail_id, array(50, 50), false, array('style' => 'border-radius:4px;') );
                                    } else {
                                        echo '<span style="color:#cbd5e1;">لا توجد صورة</span>';
                                    }
                                    ?>
                                </td>
                                <td style="text-align:center; display:flex; gap:5px; justify-content:center;">
                                    <button type="button" class="button generate-single-seo" data-id="<?php echo esc_attr( $cat->term_id ); ?>" data-name="<?php echo esc_attr( $cat->name ); ?>" style="background:#3b82f6; color:#fff; border:none; font-size:11px;">SEO</button>
                                    <button type="button" class="button upload-cat-image" data-id="<?php echo esc_attr( $cat->term_id ); ?>" style="background:#f59e0b; color:#fff; border:none; font-size:11px;">📤 رفع/تعديل</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <tr><td colspan="5">لا توجد تصنيفات.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <script>
    jQuery(document).ready(function($) {
        $('#select-all-cats').on('change', function() {
            $('.cat-checkbox').prop('checked', $(this).prop('checked'));
        });

        // رفع أو تعديل صورة يدوياً
        $(document).on('click', '.upload-cat-image', function(e) {
            e.preventDefault();
            var btn = $(this);
            var termId = btn.data('id');
            var row = btn.closest('tr');

            var frame = wp.media({
                title: 'اختر صورة للتصنيف',
                button: { text: 'اعتماد الصورة' },
                multiple: false
            });

            frame.on('select', function() {
                var attachment = frame.state().get('selection').first().toJSON();
                btn.text('⏳...').prop('disabled', true);

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'woo_ai_set_category_image',
                        term_id: termId,
                        image_id: attachment.id,
                        nonce: '<?php echo wp_create_nonce("woo_ai_seo_nonce"); ?>'
                    },
                    success: function(res) {
                        if (res.success) {
                            var $preview = $('<img>', { src: attachment.url, alt: '' }).css({
                                width: '50px', height: '50px', borderRadius: '4px', objectFit: 'cover'
                            });
                            row.find('.cat-image-preview').empty().append($preview);
                            btn.text('تم ✅').css('background', '#10b981').prop('disabled', false);
                        } else {
                            alert('فشل الحفظ.');
                            btn.text('📤 رفع/تعديل').prop('disabled', false);
                        }
                    },
                    error: function() {
                        alert('خطأ في الاتصال بالخادم.');
                        btn.text('📤 رفع/تعديل').prop('disabled', false);
                    }
                });
            });
            frame.open();
        });

        // توليد SEO
        $('.generate-single-seo').on('click', function() {
            var btn = $(this), id = btn.data('id'), name = btn.data('name'), row = btn.closest('tr');
            btn.prop('disabled', true).text('جاري...'); row.find('.seo-title-preview').html('<span style="color:#f59e0b;">⏳ يتم التوليد...</span>');
            $.ajax({
                url: ajaxurl, type: 'POST',
                data: { action: 'woo_ai_generate_category_seo', term_id: id, cat_name: name, nonce: '<?php echo wp_create_nonce("woo_ai_seo_nonce"); ?>' },
                success: function(res) {
                    if(res.success) { row.find('.seo-title-preview').text(res.data.title); btn.prop('disabled', false).text('تم ✅').css('background', '#64748b'); }
                    else { alert((res.data && res.data.message) || 'فشل التوليد'); btn.prop('disabled', false).text('SEO'); }
                },
                error: function(xhr) {
                    var msg = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
                        ? xhr.responseJSON.data.message : 'تعذر الاتصال بالخادم (' + xhr.status + ').';
                    alert(msg);
                    btn.prop('disabled', false).text('SEO');
                    row.find('.seo-title-preview').text('لم يتم الحفظ');
                }
            });
        });

        // توليد SEO جماعي للتصنيفات المحددة بالتتابع لتجنب ضغط البوابة.
        $('#woo-ai-bulk-seo-btn').on('click', function() {
            var ids = [];
            $('.cat-checkbox:checked').each(function() { ids.push(String($(this).val())); });
            if (!ids.length) { alert('اختر تصنيفاً واحداً على الأقل.'); return; }
            var btn = $(this), index = 0;
            btn.prop('disabled', true);
            function nextCategory() {
                if (index >= ids.length) {
                    btn.prop('disabled', false).text('🚀 توليد SEO للتصنيفات المحددة');
                    $('#seo-progress-text').text('انتهى التنفيذ: ' + ids.length + ' تصنيف.');
                    return;
                }
                var id = ids[index], row = $('tr[data-id="' + id + '"]');
                var name = row.find('td:nth-child(2)').text().trim();
                $('#seo-progress-text').text('جاري المعالجة ' + (index + 1) + ' من ' + ids.length);
                row.find('.seo-title-preview').text('⏳ جاري التوليد...');
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: { action: 'woo_ai_generate_category_seo', term_id: id, cat_name: name, nonce: '<?php echo wp_create_nonce("woo_ai_seo_nonce"); ?>' }
                }).done(function(res) {
                    if (res && res.success) {
                        row.find('.seo-title-preview').text(res.data.title || 'تم الحفظ');
                        row.find('.generate-single-seo').text('تم ✅').prop('disabled', false);
                    } else {
                        var msg = res && res.data && res.data.message ? res.data.message : 'فشل التوليد';
                        row.find('.seo-title-preview').text('فشل: ' + msg);
                    }
                }).fail(function(xhr) {
                    row.find('.seo-title-preview').text('فشل الاتصال (' + xhr.status + ')');
                }).always(function() {
                    index++;
                    setTimeout(nextCategory, 700);
                });
            }
            nextCategory();
        });
    });
    </script>
    <?php
}
