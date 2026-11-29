jQuery(document).ready(function($) {
    var wooAiVision = window.wooAiVision || {};
    var mediaUploader;

    function setStatus(message, color) {
        $('#woo-ai-mb-status').empty().append(
            $('<div>').css({ color: color || '#2563eb', fontSize: '12px' }).text(message)
        );
    }

    function getPostId() {
        var postId = $('#post_ID').val();
        if (!postId && typeof wp !== 'undefined' && wp.data && wp.data.select) {
            try { postId = wp.data.select('core/editor').getCurrentPostId(); } catch(err) {}
        }
        return postId;
    }

    function getTitle() {
        var title = $('#title').val();
        if (!title && typeof wp !== 'undefined' && wp.data && wp.data.select) {
            try { title = wp.data.select('core/editor').getEditedPostAttribute('title'); } catch(err) {}
        }
        return title;
    }

    // 1. زر "اختر من مكتبة الوسائط"
    $(document).on('click', '#woo-ai-mb-select-btn', function(e) {
        e.preventDefault();
        if (typeof wp === 'undefined' || typeof wp.media === 'undefined') {
            alert('❌ مكتبة الوسائط غير محمّلة، يرجى تحديث الصفحة.');
            return;
        }
        if (mediaUploader) {
            mediaUploader.open();
            return;
        }
        mediaUploader = wp.media({
            title: 'اختر صورة المنتج',
            button: { text: 'اعتماد الصورة' },
            multiple: false,
            library: { type: 'image' }
        });
        mediaUploader.on('select', function() {
            var attachment = mediaUploader.state().get('selection').first().toJSON();
            $('#woo-ai-mb-attachment-id').val(attachment.id);
            $('#woo-ai-mb-preview-img').attr('src', attachment.url);
            $('#woo-ai-mb-upload-area').hide();
            $('#woo-ai-mb-preview-area').show();
                    $('#woo-ai-mb-status').empty().append($('<div>').css({ color: '#10b981', fontSize: '12px' }).text('الصورة جاهزة للتحليل'));
        });
        mediaUploader.open();
    });

    // 2. زر "رفع من الهاتف"
    $(document).on('click', '#woo-ai-mb-direct-upload-btn', function(e) {
        e.preventDefault();
        $('#woo-ai-mb-file-input').click();
    });

    // 3. معالجة رفع الملف
    $(document).on('change', '#woo-ai-mb-file-input', function() {
        var file = this.files[0];
        if (!file) return;

        var reader = new FileReader();
        reader.onload = function(ev) { $('#woo-ai-mb-preview-img').attr('src', ev.target.result); };
        reader.readAsDataURL(file);

        setStatus('جاري رفع الصورة...', '#2563eb');
        $('#woo-ai-mb-upload-area').hide();
        $('#woo-ai-mb-preview-area').show();

        var fd = new FormData();
        fd.append('action', 'woo_ai_vision_upload');
        fd.append('file', file);
        fd.append('nonce', wooAiVision.nonce);

        $.ajax({
            url: wooAiVision.ajaxurl,
            type: 'POST',
            data: fd,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success && response.data.attachment_id) {
                    $('#woo-ai-mb-attachment-id').val(response.data.attachment_id);
                    setStatus('تم رفع الصورة', '#10b981');
                } else {
                    $('#woo-ai-mb-status').text('🚨 ' + ((response.data && response.data.message) || 'فشل الرفع')).css({color:'#ef4444',fontSize:'12px'});
                }
            },
            error: function(xhr) {
                $('#woo-ai-mb-status').text('🚨 خطأ في الاتصال: ' + xhr.status).css({color:'#ef4444',fontSize:'12px'});
            }
        });
    });

    // 4. زر إزالة الصورة
    $(document).on('click', '#woo-ai-mb-remove-btn', function() {
        $('#woo-ai-mb-attachment-id').val('');
        $('#woo-ai-mb-preview-img').attr('src', '');
        $('#woo-ai-mb-preview-area').hide();
        $('#woo-ai-mb-upload-area').show();
        $('#woo-ai-mb-status').empty();
        $('#woo-ai-mb-file-input').val('');
    });

    // 5. زر تحليل الصورة بالذكاء الاصطناعي
    $(document).on('click', '#woo-ai-mb-analyze-btn', function() {
        var attachmentId = $('#woo-ai-mb-attachment-id').val();
        if (!attachmentId) { alert('اختر صورة أولاً'); return; }

        var btn = $(this);
        btn.prop('disabled', true).text('جاري التحليل...');
        setStatus('يتصل بالذكاء الاصطناعي...', '#2563eb');

        $.ajax({
            url: wooAiVision.ajaxurl,
            type: 'POST',
            timeout: 120000,
            data: { action: 'woo_ai_vision_analyze', attachment_id: attachmentId, nonce: wooAiVision.nonce },
            success: function(response) {
                btn.prop('disabled', false).text('🧠 تحليل بالذكاء الاصطناعي');
                if (response.success && response.data) {
                    var data = response.data;
                    if (window.wp && wp.data && wp.data.dispatch) {
                        try { wp.data.dispatch('core/editor').editPost({ title: data.name || '' }); } catch(err) {}
                    }
                    if ($('#title').length) { $('#title').val(data.name || '').trigger('input').trigger('change'); }
                    setStatus('تم التعبئة', '#10b981');
                } else {
                    $('#woo-ai-mb-status').text('🚨 ' + ((response.data && response.data.message) || 'فشل التحليل')).css({color:'#ef4444',fontSize:'12px'});
                }
            },
            error: function(xhr) {
                btn.prop('disabled', false).text('🧠 تحليل بالذكاء الاصطناعي');
                $('#woo-ai-mb-status').text('🚨 خطأ في الاتصال: ' + xhr.status).css({color:'#ef4444',fontSize:'12px'});
            }
        });
    });

    // 6. زر توليد الوصف
    $(document).on('click', '#woo-ai-mb-desc-btn', function(e) {
        e.preventDefault();
        var btn = $(this);
        var postId = getPostId();
        var title = getTitle();
        if (!postId || !title) { alert('يرجى كتابة اسم المنتج وحفظ المسودة أولاً.'); return; }

        btn.prop('disabled', true).text('⏳ جاري الكتابة (قد يستغرق 15 ثانية)...');
        setStatus('الذكاء الاصطناعي يكتب الوصف...', '#8b5cf6');

        $.ajax({
            url: wooAiVision.ajaxurl,
            type: 'POST',
            timeout: 120000,
            data: { action: 'woo_generate_desc', product_id: postId, product_name: title, nonce: wooAiVision.nonce },
            success: function(res) {
                btn.prop('disabled', false).text('✨ توليد الوصف التلقائي (للتجميل)');
                if (res.success) {
                    if (window.wp && wp.data && wp.data.dispatch) {
                        try { wp.data.dispatch('core/editor').editPost({ content: res.data.long_description, excerpt: res.data.short_description || '' }); } catch(err) {}
                    }
                    if (typeof tinymce !== 'undefined' && tinymce.get('content')) { tinymce.get('content').setContent(res.data.long_description); }
                    if ($('#content').length) { $('#content').val(res.data.long_description).trigger('input').trigger('change'); }
                    if ($('#excerpt').length) { $('#excerpt').val(res.data.short_description || '').trigger('input').trigger('change'); }
                    setStatus('تم توليد الوصف', '#10b981');
                } else {
                    $('#woo-ai-mb-status').text('🚨 ' + ((res.data && res.data.message) || 'فشل التوليد')).css({color:'#ef4444',fontSize:'12px'});
                }
            },
            error: function(xhr) {
                btn.prop('disabled', false).text('✨ توليد الوصف التلقائي (للتجميل)');
                $('#woo-ai-mb-status').text('🚨 خطأ: ' + xhr.status).css({color:'#ef4444',fontSize:'12px'});
            }
        });
    });

    // 7. زر تحسين SEO
    $(document).on('click', '#woo-ai-mb-seo-btn', function(e) {
        e.preventDefault();
        var btn = $(this);
        var postId = getPostId();
        if (!postId) { alert('يرجى حفظ المنتج كمسودة أولاً.'); return; }

        btn.prop('disabled', true).text('جاري التوليد...');
        setStatus('يتصل بالذكاء الاصطناعي...', '#2563eb');

        $.ajax({
            url: wooAiVision.ajaxurl,
            type: 'POST',
            data: { action: 'woo_save_seo', product_id: postId, nonce: wooAiVision.seo_nonce },
            success: function(res) {
                btn.prop('disabled', false).text('🚀 تحسين SEO بالذكاء الاصطناعي');
                if (res.success) {
                    setStatus('تم حفظ SEO', '#10b981');
                } else {
                    $('#woo-ai-mb-status').text('🚨 ' + ((res.data && res.data.message) || 'فشل التوليد')).css({color:'#ef4444',fontSize:'12px'});
                }
            },
            error: function(xhr) {
                btn.prop('disabled', false).text('🚀 تحسين SEO بالذكاء الاصطناعي');
                $('#woo-ai-mb-status').text('🚨 خطأ: ' + xhr.status).css({color:'#ef4444',fontSize:'12px'});
            }
        });
    });

    // 8. زر استعادة الوصف
    $(document).on('click', '#woo-ai-mb-restore-btn', function(e) {
        e.preventDefault();
        var btn = $(this);
        var postId = getPostId();
        if (!postId) { alert('احفظ المنتج أولاً ثم أعد المحاولة.'); return; }
        if (!window.confirm('هل تريد استعادة الوصف المحفوظ قبل أول توليد؟')) return;

        btn.prop('disabled', true).text('⏳ جاري الاستعادة...');
        $.ajax({
            url: wooAiVision.ajaxurl,
            type: 'POST',
            timeout: 30000,
            data: { action: 'woo_ai_restore_desc', product_id: postId, nonce: wooAiVision.nonce },
            success: function(res) {
                if (!res.success) { alert((res.data && res.data.message) || 'تعذرت الاستعادة.'); return; }
                var content = res.data.long_description || '';
                var excerpt = res.data.short_description || '';
                if (window.wp && wp.data && wp.data.dispatch) {
                    try { wp.data.dispatch('core/editor').editPost({ content: content, excerpt: excerpt }); } catch(err) {}
                }
                if (typeof tinymce !== 'undefined' && tinymce.get('content')) tinymce.get('content').setContent(content);
                if ($('#content').length) { $('#content').val(content).trigger('input').trigger('change'); }
                if ($('#excerpt').length) { $('#excerpt').val(excerpt).trigger('input').trigger('change'); }
                $('#woo-ai-mb-status').text('تمت استعادة الوصف السابق.').css('color', '#10b981');
            },
            error: function(xhr) {
                var message = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
                    ? xhr.responseJSON.data.message : 'خطأ في الاتصال (' + xhr.status + ').';
                alert(message);
            },
            complete: function() {
                btn.prop('disabled', false).text('↩️ استعادة الوصف السابق');
            }
        });
    });
});
