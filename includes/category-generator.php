<?php
defined( 'ABSPATH' ) || exit;

function woo_ai_vision_render_cat_rows( $cats, $depth = 0 ) {
    $colors = array( '#0f172a', '#1e40af', '#7c3aed', '#be185d', '#b45309' );
    $bg_colors = array( '#ffffff', '#f8fafc', '#f1f5f9', '#e0e7ff', '#fef3c7' );
    $color = $colors[ $depth % count( $colors ) ];
    $bg = $bg_colors[ $depth % count( $bg_colors ) ];
    
    foreach ( $cats as $cat ) {
        $indent = str_repeat( '&nbsp;&nbsp;&nbsp;&nbsp;', $depth );
        $arrow = $depth === 0 ? '📁' : ( $depth === 1 ? '📂' : '📄' );
        ?>
        <tr data-id="<?php echo esc_attr( $cat->term_id ); ?>" data-name="<?php echo esc_attr( $cat->name ); ?>" data-depth="<?php echo (int) $depth; ?>" style="background:<?php echo esc_attr( $bg ); ?>; border-bottom:1px solid #f1f5f9;">
            <td style="padding:10px; padding-right:<?php echo ( $depth * 25 ) + 10; ?>px;">
                <?php echo $indent; ?>
                <span style="font-size:14px;"><?php echo $arrow; ?></span>
                <strong class="cat-name-text" style="color:<?php echo esc_attr( $color ); ?>; font-size:13px;"><?php echo esc_html( $cat->name ); ?></strong>
                <span style="color:#94a3b8; font-size:10px; margin-right:8px;">(ID:<?php echo $cat->term_id; ?>)</span>
                <span style="background:#e2e8f0; color:#475569; font-size:10px; padding:2px 8px; border-radius:10px; margin-right:8px;"><?php echo $cat->count; ?> منتج</span>
            </td>
            <td style="text-align:center; padding:10px; white-space:nowrap;">
                <button type="button" class="button generate-single-btn" 
                    data-id="<?php echo esc_attr( $cat->term_id ); ?>" data-name="<?php echo esc_attr( $cat->name ); ?>" 
                    style="background:#3b82f6; color:#fff; border:none; padding:5px 10px; border-radius:4px; font-size:11px; cursor:pointer; margin:1px;">
                    ➕ توليد
                </button>
                <button type="button" class="button edit-cat-btn" data-id="<?php echo esc_attr( $cat->term_id ); ?>" data-name="<?php echo esc_attr( $cat->name ); ?>" 
                    style="background:#f59e0b; color:#fff; border:none; padding:5px 8px; border-radius:4px; font-size:12px; cursor:pointer; margin:1px;" title="تعديل الاسم">✏️</button>
                <button type="button" class="button move-cat-btn" data-id="<?php echo esc_attr( $cat->term_id ); ?>" data-name="<?php echo esc_attr( $cat->name ); ?>" 
                    style="background:#8b5cf6; color:#fff; border:none; padding:5px 8px; border-radius:4px; font-size:12px; cursor:pointer; margin:1px;" title="نقل إلى تصنيف آخر">📂</button>
                <button type="button" class="button delete-cat-btn" data-id="<?php echo esc_attr( $cat->term_id ); ?>" data-name="<?php echo esc_attr( $cat->name ); ?>" 
                    style="background:#ef4444; color:#fff; border:none; padding:5px 8px; border-radius:4px; font-size:12px; cursor:pointer; margin:1px;" title="حذف">🗑️</button>
            </td>
        </tr>
        <?php
        if ( ! empty( $cat->children ) ) {
            woo_ai_vision_render_cat_rows( $cat->children, $depth + 1 );
        }
    }
}

function woo_ai_vision_render_category_generator() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    
    $all_cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
    
    $tree = array();
    $branch = array();
    $main_count = 0;
    $total_count = 0;
    
    if ( ! empty( $all_cats ) && ! is_wp_error( $all_cats ) ) {
        $total_count = count( $all_cats );
        foreach ( $all_cats as $cat ) {
            $cat->children = array();
            if ( (int) $cat->parent === 0 ) {
                $tree[ $cat->term_id ] = $cat;
                $main_count++;
            } else {
                $branch[ $cat->parent ][] = $cat;
            }
        }
        
        $attach_children = function( &$nodes ) use ( &$attach_children, $branch ) {
            foreach ( $nodes as &$node ) {
                if ( isset( $branch[ $node->term_id ] ) ) {
                    $node->children = $branch[ $node->term_id ];
                    $attach_children( $node->children );
                }
            }
        };
        $attach_children( $tree );
    }
    ?>
    <div class="wrap" style="max-width:1100px; margin:30px auto; direction:rtl; text-align:right; font-family:system-ui;">
        <div style="background:linear-gradient(135deg,#1e40af,#3b82f6); color:#fff; padding:25px; border-radius:12px; margin-bottom:20px;">
            <h1 style="margin:0; color:#fff;">🌳 بناء شجرة التصنيفات بالذكاء الاصطناعي</h1>
            <p style="margin:8px 0 0; opacity:0.9;">توليد تصنيفات فرعية تلقائياً، وإدارة كاملة (تعديل/نقل/حذف)</p>
            <div style="display:flex; gap:15px; margin-top:15px; flex-wrap:wrap;">
                <span style="background:rgba(255,255,255,0.2); padding:5px 12px; border-radius:20px; font-size:12px;">📊 إجمالي التصنيفات: <strong><?php echo $total_count; ?></strong></span>
                <span style="background:rgba(255,255,255,0.2); padding:5px 12px; border-radius:20px; font-size:12px;">📁 تصنيفات رئيسية: <strong><?php echo $main_count; ?></strong></span>
            </div>
        </div>

        <div style="background:#fff; padding:20px; border-radius:12px; margin-bottom:20px; border:1px solid #e2e8f0; display:flex; gap:15px; align-items:center; flex-wrap:wrap;">
            <button type="button" id="generate-all-btn" style="background:linear-gradient(135deg,#8b5cf6,#6d28d9); color:#fff; border:none; padding:12px 25px; border-radius:8px; font-weight:bold; font-size:14px; cursor:pointer; box-shadow:0 4px 12px rgba(139,92,246,0.3);">🚀 توليد تصنيفات فرعية للكل (Auto-Pilot)</button>
            <button type="button" id="stop-all-btn" style="display:none; background:#ef4444; color:#fff; border:none; padding:12px 25px; border-radius:8px; font-weight:bold; font-size:14px; cursor:pointer;">⏹️ إيقاف</button>
            <div id="progress-container" style="display:none; flex:1; min-width:250px;">
                <div style="background:#e2e8f0; height:12px; border-radius:6px; overflow:hidden;"><div id="progress-fill" style="height:100%; background:linear-gradient(90deg,#8b5cf6,#3b82f6); width:0%; transition:width 0.3s;"></div></div>
                <div style="margin-top:5px; font-size:12px; color:#475569;"><span id="progress-text">جاري التحضير...</span></div>
            </div>
        </div>

        <div style="background:#fff; padding:20px; border-radius:12px; border:1px solid #e2e8f0;">
            <h3 style="margin-top:0;">📋 الشجرة الكاملة</h3>
            <table class="wp-list-table widefat" style="width:100%; border-collapse:collapse;">
                <thead>
                    <tr style="background:#1e293b; color:#fff;">
                        <th style="padding:10px; text-align:right;">اسم التصنيف</th>
                        <th style="width:220px; padding:10px; text-align:center;">الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( ! empty( $tree ) ) : ?>
                        <?php woo_ai_vision_render_cat_rows( $tree ); ?>
                    <?php else : ?>
                        <tr><td colspan="2" style="padding:20px; text-align:center;">لا توجد تصنيفات.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div id="gen-log" style="margin-top:15px; background:#0f172a; color:#10b981; padding:20px; border-radius:8px; font-family:monospace; display:none; font-size:12px; line-height:1.8; max-height:400px; overflow-y:auto;"></div>
    </div>

    <!-- Modal للنقل -->
    <div id="move-modal" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.5); z-index:99999; align-items:center; justify-content:center;">
        <div style="background:#fff; padding:25px; border-radius:12px; max-width:500px; width:90%;">
            <h3 style="margin-top:0;">📂 نقل التصنيف: <span id="move-cat-title" style="color:#3b82f6;"></span></h3>
            <label style="display:block; margin:15px 0 5px; font-weight:600;">اختر التصنيف الأب الجديد:</label>
            <select id="move-new-parent" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:6px; margin-bottom:15px;">
                <option value="0">— جعله تصنيفاً رئيسياً (بدون أب) —</option>
                <?php if ( ! empty( $all_cats ) && ! is_wp_error( $all_cats ) ) : ?>
                    <?php foreach ( $all_cats as $cat ) : ?>
                        <option value="<?php echo esc_attr( $cat->term_id ); ?>"><?php echo esc_html( $cat->name ); ?></option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
            <div style="display:flex; gap:10px; justify-content:flex-end;">
                <button type="button" id="move-cancel-btn" style="padding:8px 16px; border:1px solid #cbd5e1; background:#fff; border-radius:6px; cursor:pointer;">إلغاء</button>
                <button type="button" id="move-confirm-btn" style="padding:8px 16px; border:none; background:#8b5cf6; color:#fff; border-radius:6px; cursor:pointer; font-weight:bold;">نقل</button>
            </div>
        </div>
    </div>

    <script>
    jQuery(document).ready(function($) {
        var log = $('#gen-log');
        var isRunning = false;
        
        function logMsg(msg, color) {
            log.show();
            log.append($('<div>').css({ color: color || '#10b981', marginBottom: '4px' }).text('▸ ' + String(msg == null ? '' : msg)));
            log.scrollTop(log[0].scrollHeight);
        }

        function generateFor(id, name, callback) {
            return $.ajax({
                url: ajaxurl, type: 'POST', timeout: 300000,
                data: { action: 'woo_ai_generate_category_tree', parent_id: id, parent_name: name, nonce: '<?php echo wp_create_nonce("woo_ai_seo_nonce"); ?>' },
                success: function(res) {
                    if (res.success) logMsg('✅ ' + name + ': ' + res.data.message, '#10b981');
                    else logMsg('❌ ' + name + ': ' + (res.data.message || 'فشل'), '#ef4444');
                },
                error: function(xhr) { logMsg('🚨 ' + name + ': خطأ الاتصال (' + xhr.status + ')', '#ef4444'); },
                complete: callback
            });
        }

        // زر التوليد الفردي
        $(document).on('click', '.generate-single-btn', function() {
            var btn = $(this); var id = btn.data('id'); var name = btn.data('name');
            if (isRunning) return;
            btn.prop('disabled', true).text('⏳...');
            generateFor(id, name, function() { btn.prop('disabled', false).text('➕ توليد'); });
        });

        // زر التعديل
        $(document).on('click', '.edit-cat-btn', function() {
            var btn = $(this); var id = btn.data('id'); var oldName = btn.data('name');
            var newName = prompt('أدخل الاسم الجديد للتصنيف:', oldName);
            if (!newName || newName === oldName) return;
            
            btn.prop('disabled', true).text('⏳');
            $.ajax({
                url: ajaxurl, type: 'POST',
                data: { action: 'woo_ai_edit_category', term_id: id, new_name: newName, nonce: '<?php echo wp_create_nonce("woo_ai_seo_nonce"); ?>' },
                success: function(res) {
                    if (res.success) {
                        logMsg('✏️ تم تعديل: ' + oldName + ' → ' + newName, '#10b981');
                        setTimeout(function(){ location.reload(); }, 800);
                    } else {
                        alert('خطأ: ' + (res.data.message || 'فشل التعديل'));
                        btn.prop('disabled', false).text('✏️');
                    }
                },
                error: function() { alert('خطأ في الاتصال.'); btn.prop('disabled', false).text('✏️'); }
            });
        });

        // زر النقل (فتح Modal)
        $(document).on('click', '.move-cat-btn', function() {
            var id = $(this).data('id'); var name = $(this).data('name');
            $('#move-cat-title').text(name);
            $('#move-modal').css('display', 'flex').data('id', id);
            $('#move-new-parent').val('0');
        });

        $('#move-cancel-btn').on('click', function() { $('#move-modal').hide(); });

        $('#move-confirm-btn').on('click', function() {
            var modal = $('#move-modal');
            var id = modal.data('id');
            var newParent = $('#move-new-parent').val();
            var btn = $(this);
            
            btn.prop('disabled', true).text('⏳ جاري النقل...');
            $.ajax({
                url: ajaxurl, type: 'POST',
                data: { action: 'woo_ai_move_category', term_id: id, new_parent_id: newParent, nonce: '<?php echo wp_create_nonce("woo_ai_seo_nonce"); ?>' },
                success: function(res) {
                    if (res.success) {
                        logMsg('📂 تم نقل التصنيف بنجاح.', '#10b981');
                        setTimeout(function(){ location.reload(); }, 800);
                    } else {
                        alert('خطأ: ' + (res.data.message || 'فشل النقل'));
                        btn.prop('disabled', false).text('نقل');
                    }
                },
                error: function() { alert('خطأ في الاتصال.'); btn.prop('disabled', false).text('نقل'); }
            });
        });

        // زر الحذف
        $(document).on('click', '.delete-cat-btn', function() {
            var btn = $(this); var id = btn.data('id'); var name = btn.data('name');
            if (!confirm('⚠️ هل أنت متأكد من حذف التصنيف: "' + name + '"؟\n\nهذا الإجراء لا يمكن التراجع عنه، وسيتم فصل المنتجات المرتبطة به.')) return;
            
            btn.prop('disabled', true).text('⏳');
            $.ajax({
                url: ajaxurl, type: 'POST',
                data: { action: 'woo_ai_delete_category', term_id: id, nonce: '<?php echo wp_create_nonce("woo_ai_seo_nonce"); ?>' },
                success: function(res) {
                    if (res.success) {
                        logMsg('🗑️ تم حذف: ' + name, '#ef4444');
                        setTimeout(function(){ location.reload(); }, 800);
                    } else {
                        alert('خطأ: ' + (res.data.message || 'فشل الحذف'));
                        btn.prop('disabled', false).text('🗑️');
                    }
                },
                error: function() { alert('خطأ في الاتصال.'); btn.prop('disabled', false).text('🗑️'); }
            });
        });

        // زر التوليد الشامل
        $('#generate-all-btn').on('click', function() {
            if (isRunning) return;
            if (!confirm('سيتم توليد تصنيفات فرعية لجميع التصنيفات الرئيسية. قد يستغرق عدة دقائق. متابعة؟')) return;
            
            isRunning = true;
            $('#generate-all-btn').hide(); $('#stop-all-btn').show(); $('#progress-container').show();
            
            var items = [];
            $('tr[data-id][data-depth="0"]').each(function() {
                var id = $(this).data('id');
                var name = $(this).data('name');
                if (id && name) items.push({ id: id, name: name });
            });

            var current = 0; var total = items.length;

            function nextOne() {
                if (!isRunning || current >= total) {
                    isRunning = false;
                    $('#stop-all-btn').hide(); $('#generate-all-btn').show();
                    $('#progress-text').text('✅ اكتمل التوليد! جاري التحديث...');
                    setTimeout(function(){ location.reload(); }, 2500);
                    return;
                }

                var item = items[current]; current++;
                $('#progress-fill').css('width', Math.round((current / total) * 100) + '%');
                $('#progress-text').text('جاري المعالجة ' + current + ' من ' + total + ': ' + item.name);
                logMsg('⏳ (' + current + '/' + total + ') ' + item.name, '#3b82f6');

                generateFor(item.id, item.name, function() { setTimeout(nextOne, 500); });
            }
            nextOne();
        });

        $('#stop-all-btn').on('click', function() {
            isRunning = false;
            $('#progress-text').text('⏹️ تم الإيقاف يدوياً');
            $('#stop-all-btn').hide(); $('#generate-all-btn').show();
            logMsg('⏹️ تم إيقاف التوليد', '#f59e0b');
        });
    });
    </script>
    <?php
}
