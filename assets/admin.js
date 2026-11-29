jQuery(document).ready(function($) {
    var wooAiVision = window.wooAiVision || {};
    var extractedAttributes = [];
    var extractedProductType = 'simple';

    function escapeHtml(value) { return $('<div>').text(String(value == null ? '' : value)).html(); }

    // 1. رفع صورة المنتج الرئيسية
    $(document).on('click', '#woo-ai-vision-select-main-btn', function(e) {
        e.preventDefault();
        var frame = wp.media({ title: 'اختر صورة المنتج', button: { text: 'اعتماد' }, multiple: false });
        frame.on('select', function() {
            var att = frame.state().get('selection').first().toJSON();
            $('#woo-ai-vision-main-id').val(att.id);
            $('#woo-ai-vision-main-preview-img').attr('src', att.url);
            $('#woo-ai-vision-main-preview').show();
            $('#woo-ai-vision-select-main-btn').hide();
            $('label[for="woo-ai-vision-upload-main-input"]').hide();
        });
        frame.open();
    });

    $(document).on('change', '#woo-ai-vision-upload-main-input', function() {
        var file = this.files[0]; if (!file) return;
        var $label = $('label[for="woo-ai-vision-upload-main-input"]');
        $label.text('⏳ جاري الرفع...');
        var fd = new FormData(); fd.append('action', 'woo_ai_vision_upload_direct'); fd.append('file', file); fd.append('nonce', wooAiVision.nonce);
        $.ajax({ url: wooAiVision.ajaxurl, type: 'POST', data: fd, processData: false, contentType: false,
            success: function(res) {
                $label.text('📱 رفع من الهاتف');
                if (res.success) {
                    $('#woo-ai-vision-main-id').val(res.data.attachment_id);
                    $('#woo-ai-vision-main-preview-img').attr('src', res.data.url);
                    $('#woo-ai-vision-main-preview').show();
                    $('#woo-ai-vision-select-main-btn').hide();
                    $label.hide();
                } else { alert(res.data.message); }
            },
            error: function() { $label.text('📱 رفع من الهاتف'); alert('خطأ في الاتصال'); }
        });
    });

    // 2. رفع صورة السمات
    $(document).on('click', '#woo-ai-vision-select-attr-btn', function(e) {
        e.preventDefault();
        var frame = wp.media({ title: 'اختر صورة السمات', button: { text: 'اعتماد' }, multiple: false });
        frame.on('select', function() {
            var att = frame.state().get('selection').first().toJSON();
            $('#woo-ai-vision-attr-id').val(att.id);
            $('#woo-ai-vision-attr-preview-img').attr('src', att.url);
            $('#woo-ai-vision-attr-preview').show();
            $('#woo-ai-vision-select-attr-btn').hide();
            $('label[for="woo-ai-vision-upload-attr-input"]').hide();
        });
        frame.open();
    });

    $(document).on('change', '#woo-ai-vision-upload-attr-input', function() {
        var file = this.files[0]; if (!file) return;
        var $label = $('label[for="woo-ai-vision-upload-attr-input"]');
        $label.text('⏳ جاري الرفع...');
        var fd = new FormData(); fd.append('action', 'woo_ai_vision_upload_direct'); fd.append('file', file); fd.append('nonce', wooAiVision.nonce);
        $.ajax({ url: wooAiVision.ajaxurl, type: 'POST', data: fd, processData: false, contentType: false,
            success: function(res) {
                $label.text('📱 رفع من الهاتف');
                if (res.success) {
                    $('#woo-ai-vision-attr-id').val(res.data.attachment_id);
                    $('#woo-ai-vision-attr-preview-img').attr('src', res.data.url);
                    $('#woo-ai-vision-attr-preview').show();
                    $('#woo-ai-vision-select-attr-btn').hide();
                    $label.hide();
                } else { alert(res.data.message); }
            },
            error: function() { $label.text('📱 رفع من الهاتف'); alert('خطأ في الاتصال'); }
        });
    });

    // 3. زر التحليل
    $(document).on('click', '#woo-ai-vision-analyze-btn', function() {
        var mainId = $('#woo-ai-vision-main-id').val();
        if (!mainId) { alert('اختر صورة المنتج أولاً'); return; }
        var attrId = $('#woo-ai-vision-attr-id').val() || 0;
        var $btn = $(this); $btn.prop('disabled', true).text('⏳ جاري التحليل...');
        $('#woo-ai-vision-loading-box').slideDown(); $('#woo-ai-vision-notice-center').html('');

        $.ajax({ url: wooAiVision.ajaxurl, type: 'POST', timeout: 120000,
            data: { action: 'woo_ai_vision_analyze', attachment_id: mainId, attr_attachment_id: attrId, nonce: wooAiVision.nonce },
            success: function(response) {
                $('#woo-ai-vision-loading-box').slideUp(); $btn.prop('disabled', false).text('🔍 تحليل الصور بالذكاء الاصطناعي');
                if (response.success) {
                    var data = response.data;
                    $('#generated-product-name').val(data.name || '');
                    $('#generated-product-price').val(data.price || '0');
                    $('#generated-product-desc').val(data.description || '');
                    
                    $('#generated-product-cat').val([]);
                    if (Array.isArray(data.categories)) {
                        data.categories.forEach(function(catName) {
                            $('#generated-product-cat option').each(function() {
                                if ($(this).val() === catName || $(this).text().includes(catName)) { $(this).prop('selected', true); }
                            });
                        });
                    }

                    $('#generated-product-sku').val(data.sku || data.sku_code || '');
                    $('#generated-product-stock').val(data.stock_quantity || data.qty || 0);
                    extractedProductType = data.product_type || 'simple';
                    
                    if (Array.isArray(data.attributes)) { extractedAttributes = data.attributes; }
                    else if (typeof data.attributes === 'string') { try { extractedAttributes = JSON.parse(data.attributes); } catch(e) { extractedAttributes = []; } }
                    else { extractedAttributes = []; }

                    var productNameLower = (data.name || '').toLowerCase();
                    if (productNameLower.indexOf('حذاء') !== -1 || productNameLower.indexOf('حذية') !== -1 || productNameLower.indexOf('ملابس') !== -1) { extractedProductType = 'variable'; }
                    if (extractedProductType === 'variable' && extractedAttributes.length === 0) {
                        extractedAttributes = [ { name: 'المقاس', values: [''] }, { name: 'اللون', values: [''] } ];
                    }

                    var attrHtml = '';
                    if (extractedProductType === 'variable' && extractedAttributes.length > 0) {
                        attrHtml += '<div id="ai-extracted-attributes" style="background:#f8fafc; padding:15px; border:1px solid #e2e8f0; border-radius:8px; margin-bottom:15px;">';
                        attrHtml += '<h4 style="margin:0 0 10px; color:#1e293b;">📦 سمات المنتج المكتشفة:</h4>';
                        extractedAttributes.forEach(function(attr) {
                            attrHtml += '<div style="margin-bottom:8px; display:flex; align-items:center; gap:10px;">';
                            attrHtml += '<strong style="width:80px; font-size:13px;">' + escapeHtml(attr.name) + ':</strong>'; 
                            attrHtml += '<input type="text" class="ai-attr-input" data-attr-name="' + escapeHtml(attr.name) + '" value="' + escapeHtml((attr.values || []).join(', ')) + '" style="flex:1; padding:6px; border:1px solid #cbd5e1; border-radius:4px; background:#fff; font-size:13px;" />';
                            attrHtml += '</div>';
                        });
                        attrHtml += '</div>';
                    }
                    $('#ai-extracted-attributes').remove(); $('#woo-ai-vision-publish-btn').before(attrHtml);
                    $('#woo-ai-vision-step-2').slideDown();
                    $('html, body').animate({ scrollTop: $('#woo-ai-vision-step-2').offset().top - 50 }, 500);
                } else {
                    $('#woo-ai-vision-notice-center').html('<div style="color:red;">🚨 ' + (response.data.message || 'خطأ') + '</div>');
                }
            },
            error: function() { $('#woo-ai-vision-loading-box').slideUp(); $btn.prop('disabled', false).text('🔍 تحليل الصور بالذكاء الاصطناعي'); alert('خطأ في الاتصال'); }
        });
    });

    // 4. زر النشر الفردي (من التحليل)
    $(document).on('click', '#woo-ai-vision-publish-btn', function() {
        var mainId = $('#woo-ai-vision-main-id').val(); var name = $('#generated-product-name').val();
        if (!name) { alert('اسم المنتج مطلوب!'); return; }

        var finalAttributes = [];
        if (extractedProductType === 'variable') {
            $('.ai-attr-input').each(function() {
                var attrName = $(this).data('attr-name'); var rawVal = $(this).val();
                var values = rawVal.split(',').map(function(s){ return s.trim(); }).filter(Boolean);
                if (values.length > 0) { finalAttributes.push({ name: attrName, values: values }); }
            });
        }

        var $btn = $(this); var $notice = $('#woo-ai-vision-notice-center');
        $btn.prop('disabled', true).text('⏳ الخطوة 1/3: إنشاء المنتج...');
        
        $.ajax({ url: wooAiVision.ajaxurl, type: 'POST', timeout: 60000,
            data: { action: 'woo_ai_vision_publish', attachment_id: mainId, name: name, price: $('#generated-product-price').val(), categories: JSON.stringify($('#generated-product-cat').val() || []), description: $('#generated-product-desc').val(), sku: $('#generated-product-sku').val(), stock_quantity: $('#generated-product-stock').val(), source_url: $('#woo-ai-import-source-url').val(), product_type: extractedProductType, attributes: JSON.stringify(finalAttributes), nonce: wooAiVision.nonce },
            success: function(response) {
                if (!response.success) { $btn.prop('disabled', false).text('نشر المنتج فورا في كتالوج ووكومرس 🚀'); $notice.html('<div style="color:red;">🚨 ' + (response.data.message || '') + '</div>'); return; }
                var productId = response.data.product_id; var editUrl = response.data.edit_url || ('post.php?post=' + productId + '&action=edit');
                $btn.text('⏳ الخطوة 2/3: توليد الوصف...');
                $.ajax({ url: wooAiVision.ajaxurl, type: 'POST', timeout: 120000,
                    data: { action: 'woo_generate_desc', product_id: productId, product_name: name, nonce: wooAiVision.nonce },
                    success: function(descRes) {
                        if (!descRes.success) { $btn.prop('disabled', false).text('نشر'); $notice.html('<div style="color:red;">تم الإنشاء، لكن فشل الوصف.</div>'); return; }
                        $btn.text('⏳ الخطوة 3/3: تحسين SEO...');
                        $.ajax({ url: wooAiVision.ajaxurl, type: 'POST', timeout: 60000,
                            data: { action: 'woo_save_seo', product_id: productId, nonce: wooAiVision.seo_nonce },
                            success: function(seoRes) {
                                $btn.prop('disabled', false).text('نشر المنتج فورا في كتالوج ووكومرس 🚀');
                                $notice.html('<div style="background:#f0fdf4; border-right:4px solid #10b981; padding:20px; border-radius:10px;"><p style="color:#065f46; font-weight:bold; margin:0 0 8px;">🎉 اكتمل سير العمل!</p><a href="' + editUrl + '" class="button button-primary" target="_blank">✍️ مراجعة المنتج</a></div>');
                            },
                            error: function() { $btn.prop('disabled', false).text('نشر'); $notice.html('<div style="color:orange;">المنتج والوصف تم إنشاؤهما، لكن فشل SEO.</div>'); }
                        });
                    },
                    error: function() { $btn.prop('disabled', false).text('نشر'); $notice.html('<div style="color:red;">تم الإنشاء، لكن فشل الاتصال للوصف.</div>'); }
                });
            },
            error: function(xhr) { $btn.prop('disabled', false).text('نشر'); $notice.html('<div style="color:red;">🚨 خطأ: ' + xhr.status + '</div>'); }
        });
    });

    // ==========================================
    // 5. الاستيراد السريع المتعدد (Async/Await)
    // ==========================================
    var fastCatOriginalOptions = null;
    function initFastCatOptions() {
        var $select = $('#woo-ai-fast-cat');
        if ($select.length && !fastCatOriginalOptions) {
            fastCatOriginalOptions = $select.children('option').clone();
        }
    }
    $(function() { initFastCatOptions(); });
    
    $(document).on('input', '#woo-ai-fast-cat-search', function() {
        var search = $(this).val().toLowerCase().trim();
        var $select = $('#woo-ai-fast-cat');
        if (!$select.length) return;
        if (!fastCatOriginalOptions) fastCatOriginalOptions = $select.children('option').clone();
        var $filtered = fastCatOriginalOptions.filter(function() { return search === '' || $(this).text().toLowerCase().indexOf(search) !== -1; });
        var currentVal = $select.val();
        $select.empty().append($filtered);
        if ($filtered.filter(function(){ return $(this).val() === currentVal; }).length) { $select.val(currentVal); } else { $select.val(''); }
    });

    $(document).on('click', '#woo-ai-fast-import-btn', async function() {
        var text = $('#woo-ai-fast-urls').val().trim();
        if (!text) { alert('أدخل روابط أولاً'); return; }
        var urls = text.split('\n').map(function(u){ return u.trim(); }).filter(Boolean);
        if (urls.length === 0) return;

        var selectedCategory = $('#woo-ai-fast-cat').val() || '';
        var publishStatus = $('#woo-ai-fast-publish-status').val() || 'draft';
        var enableAiRewrite = $('#woo-ai-fast-ai-rewrite').is(':checked');
        var enableAutoCat = $('#woo-ai-fast-auto-cat').is(':checked');
        
        var $btn = $(this); $btn.prop('disabled', true).text('⏳ جاري الاستيراد...');
        var $status = $('#woo-ai-fast-status-log'); $status.text('');
        var success = 0; var failed = 0;

        for (var i = 0; i < urls.length; i++) {
            var url = urls[i];
            $status.text('⏳ جاري معالجة ' + (i + 1) + ' من ' + urls.length + '...');

            try {
                // 1. استيراد البيانات
                let res = await $.ajax({ url: wooAiVision.ajaxurl, type: 'POST', timeout: 60000, data: { action: 'woo_ai_import_url', url: url, nonce: wooAiVision.nonce } });
                if (!res.success || !res.data) { failed++; continue; }
                let d = res.data;
                let catsArr = selectedCategory ? [selectedCategory] : [];

                // 2. التصنيف التلقائي
                if (enableAutoCat) {
                    $status.text('🧠 جاري تحديد التصنيف للمنتج ' + (i + 1) + '...');
                    let catRes = await $.ajax({ url: wooAiVision.ajaxurl, type: 'POST', timeout: 60000, data: { action: 'woo_ai_auto_categorize', name: d.name, desc: d.description, nonce: wooAiVision.nonce } });
                    if (catRes.success && catRes.data.categories && catRes.data.categories.length > 0) {
                        catsArr = catRes.data.categories;
                    }
                }

                // 3. النشر
                $status.text('📤 جاري إنشاء المنتج ' + (i + 1) + '...');
                let pubRes = await $.ajax({
                    url: wooAiVision.ajaxurl, type: 'POST', timeout: 60000,
                    data: { 
                        action: 'woo_ai_vision_publish', attachment_id: d.attachment_id || 0, name: d.name, 
                        price: (d.price && parseFloat(d.price) > 0) ? d.price : '1',
                        categories: JSON.stringify(catsArr), description: d.description || '', 
                        product_type: 'simple', status: publishStatus, nonce: wooAiVision.nonce 
                    }
                });

                if (!pubRes.success) { failed++; continue; }
                let productId = pubRes.data.product_id;

                // 4. إعادة الصياغة
                if (enableAiRewrite) {
                    $status.text('✨ جاري إعادة الصياغة للمنتج ' + (i + 1) + '...');
                    await $.ajax({ url: wooAiVision.ajaxurl, type: 'POST', timeout: 120000, data: { action: 'woo_generate_desc', product_id: productId, product_name: d.name, nonce: wooAiVision.nonce } });
                }

                success++;
            } catch (error) {
                failed++;
            }
            await new Promise(r => setTimeout(r, 1000)); // تأخير ثانية
        }

        $btn.prop('disabled', false).text('🚀 بدء الاستيراد السريع');
        $status.html('🎉 اكتمل الاستيراد! نجح: <span style="color:green">' + success + '</span> | فشل: <span style="color:red">' + failed + '</span>');
    });

    // 6. استخراج الروابط من تصنيف
    $(document).on('click', '#woo-ai-extract-cat-btn', function() {
        var url = $('#woo-ai-cat-url').val().trim();
        if (!url) { alert('أدخل رابط التصنيف أولاً'); return; }
        var $btn = $(this); $btn.prop('disabled', true).text('⏳ جاري الاستخراج...');
        var $status = $('#woo-ai-fast-status-log');
        $status.text('⏳ جاري استخراج الروابط...');
        
        $.ajax({ url: wooAiVision.ajaxurl, type: 'POST', timeout: 60000,
            data: { action: 'woo_ai_extract_category_links', url: url, nonce: wooAiVision.nonce },
            success: function(res) {
                $btn.prop('disabled', false).text('🔗 استخراج الروابط');
                if (!res.success) { alert(res.data.message); $status.text('❌ فشل الاستخراج'); return; }
                var links = res.data.links;
                $status.text('✅ تم العثور على ' + links.length + ' منتج. جاري وضع الروابط...');
                $('#woo-ai-fast-urls').val(links.join('\n'));
            },
            error: function(xhr) { $btn.prop('disabled', false).text('🔗 استخراج الروابط'); alert('خطأ في الاتصال: ' + xhr.status); }
        });
    });
});
