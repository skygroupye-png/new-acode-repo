jQuery(function ($) {
    var wooAiBulk = window.wooAiBulk || {};
    var currentJobId = null;
    var progressCheckInterval = null;
    var imageQueue = [];
    var nextQueueId = 1;
    var imageWorkflowBusy = false;

    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function ajaxRequest(data, options) {
        options = options || {};
        return new Promise(function (resolve, reject) {
            $.ajax($.extend({
                url: wooAiBulk.ajaxurl,
                type: 'POST',
                data: data,
                success: resolve,
                error: function (xhr) {
                    var message = 'تعذر الاتصال بالخادم.';
                    if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                        message = xhr.responseJSON.data.message;
                    }
                    reject(new Error(message));
                }
            }, options));
        });
    }

    function setQueueStatus(item, status, label) {
        item.status = status;
        item.statusLabel = label;
        renderQueue();
    }

    function renderQueue() {
        var $queue = $('#bulk-queue').empty();
        imageQueue.forEach(function (item) {
            var $card = $('<div>').addClass('bulk-queue-item').attr('data-id', item.id);
            $('<img>').attr('src', item.previewUrl || item.url || '').attr('alt', item.name || 'صورة المنتج').appendTo($card);
            var $overlay = $('<div>').addClass('bulk-item-overlay');
            $('<span>').addClass('bulk-badge ' + (item.status || 'ready')).text(item.statusLabel || 'جاهز').appendTo($overlay);
            if (!imageWorkflowBusy) {
                $('<button type="button">').addClass('bulk-remove-btn').attr('aria-label', 'إزالة الصورة').text('×').appendTo($overlay);
            }
            $card.append($overlay).appendTo($queue);
        });
        $('#queue-count').text(imageQueue.length);
        $('#bulk-queue-section').toggle(imageQueue.length > 0);
        $('#bulk-analyze-all-btn').prop('disabled', imageWorkflowBusy || imageQueue.length === 0);
        $('#bulk-clear-btn').prop('disabled', imageWorkflowBusy || imageQueue.length === 0);
    }

    function addImage(item) {
        if (imageQueue.length >= 50) {
            alert('يمكنك إضافة 50 صورة كحد أقصى في الدفعة الواحدة.');
            return;
        }
        item.id = nextQueueId++;
        item.status = 'ready';
        item.statusLabel = 'جاهز';
        item.data = null;
        imageQueue.push(item);
        renderQueue();
    }

    function addFiles(files) {
        Array.prototype.forEach.call(files || [], function (file) {
            if (!file || !file.type || file.type.indexOf('image/') !== 0) {
                alert('تم تجاهل ملف غير صوري.');
                return;
            }
            addImage({ file: file, name: file.name, previewUrl: URL.createObjectURL(file) });
        });
    }

    function getQueueItem(id) {
        return imageQueue.find(function (item) { return String(item.id) === String(id); });
    }

    function renderReview() {
        var $body = $('#bulk-review-body').empty();
        var reviewed = imageQueue.filter(function (item) { return item.data; });
        $('#review-count').text(reviewed.length);
        $('#bulk-review-section').toggle(reviewed.length > 0);

        reviewed.forEach(function (item) {
            var data = item.data;
            var categories = Array.isArray(data.categories) ? data.categories : [];
            var category = data.category || categories[0] || '';
            var $row = $('<tr>').attr('data-id', item.id);
            var $imageCell = $('<td>');
            $('<img>').attr('src', item.previewUrl || item.url || '').attr('alt', '').css({ width: '56px', height: '56px', objectFit: 'cover' }).appendTo($imageCell);
            $row.append($imageCell);
            $row.append($('<td>').append($('<input type="text">').addClass('bulk-review-name').val(data.name || '').attr('aria-label', 'اسم المنتج')));
            $row.append($('<td>').append($('<input type="text">').addClass('bulk-review-price').val(data.price || '').attr('aria-label', 'السعر')));
            $row.append($('<td>').append($('<input type="text">').addClass('bulk-review-category').val(category).attr('aria-label', 'التصنيف')));
            $row.append($('<td>').append($('<textarea rows="3">').addClass('bulk-review-description').val(data.description || '').attr('aria-label', 'الوصف')));
            $row.append($('<td>').append($('<span>').addClass('bulk-image-status').text(item.status === 'published' ? 'تم النشر' : (item.status === 'publish_failed' ? 'فشل النشر' : 'جاهز'))));
            var $action = $('<td>');
            $('<button type="button">').addClass('button bulk-remove-review').text('إزالة').prop('disabled', imageWorkflowBusy || item.status === 'published').appendTo($action);
            $row.append($action).appendTo($body);
        });
    }

    // Bulk image upload UI.
    $(document).on('click', '#bulk-select-files-btn', function () { $('#bulk-file-input').trigger('click'); });
    $(document).on('change', '#bulk-file-input', function () {
        addFiles(this.files);
        $(this).val('');
    });
    $(document).on('click', '#bulk-select-media-btn', function () {
        if (!window.wp || !wp.media) { alert('مكتبة الوسائط غير متاحة.'); return; }
        var frame = wp.media({ title: 'اختر صور المنتجات', button: { text: 'إضافة الصور' }, multiple: true, library: { type: 'image' } });
        frame.on('select', function () {
            frame.state().get('selection').each(function (attachment) {
                var data = attachment.toJSON();
                addImage({ attachmentId: data.id, url: data.url, previewUrl: data.sizes && data.sizes.thumbnail ? data.sizes.thumbnail.url : data.url, name: data.title || data.filename || 'صورة المنتج' });
            });
        });
        frame.open();
    });
    $(document).on('dragover dragenter', '#bulk-upload-zone', function (event) {
        event.preventDefault(); event.stopPropagation(); $(this).addClass('dragging');
    });
    $(document).on('dragleave dragend drop', '#bulk-upload-zone', function (event) {
        event.preventDefault(); event.stopPropagation(); $(this).removeClass('dragging');
        if (event.type === 'drop') addFiles(event.originalEvent.dataTransfer.files);
    });
    $(document).on('click', '#bulk-upload-zone', function (event) {
        if ($(event.target).closest('button').length === 0) $('#bulk-file-input').trigger('click');
    });
    $(document).on('click', '.bulk-remove-btn', function (event) {
        event.preventDefault(); event.stopPropagation();
        var id = $(this).closest('.bulk-queue-item').data('id');
        imageQueue = imageQueue.filter(function (item) { return item.id !== id; });
        renderQueue(); renderReview();
    });
    $(document).on('click', '#bulk-clear-btn', function () {
        imageQueue.forEach(function (item) { if (item.previewUrl && item.file) URL.revokeObjectURL(item.previewUrl); });
        imageQueue = []; renderQueue(); renderReview();
    });

    $(document).on('click', '#bulk-analyze-all-btn', async function () {
        if (imageWorkflowBusy || imageQueue.length === 0) return;
        imageWorkflowBusy = true;
        var $button = $(this).text('⏳ جاري تحليل الصور...');
        renderQueue();
        for (var i = 0; i < imageQueue.length; i++) {
            var item = imageQueue[i];
            if (item.data) continue;
            setQueueStatus(item, 'processing', 'جاري التحليل');
            try {
                if (!item.attachmentId && item.file) {
                    var formData = new FormData();
                    formData.append('action', 'woo_ai_vision_upload');
                    formData.append('nonce', wooAiBulk.nonce);
                    formData.append('file', item.file);
                    var upload = await ajaxRequest(formData, { processData: false, contentType: false });
                    if (!upload || !upload.success) throw new Error(upload && upload.data && upload.data.message ? upload.data.message : 'فشل رفع الصورة.');
                    item.attachmentId = upload.data.attachment_id;
                    item.url = upload.data.url;
                }
                var response = await ajaxRequest({ action: 'woo_ai_bulk_analyze', attachment_id: item.attachmentId, nonce: wooAiBulk.nonce }, { timeout: 120000 });
                if (!response || !response.success || !response.data) throw new Error(response && response.data && response.data.message ? response.data.message : 'فشل تحليل الصورة.');
                item.data = response.data;
                item.status = 'done'; item.statusLabel = 'تم التحليل';
            } catch (error) {
                item.status = 'failed'; item.statusLabel = 'فشل'; item.error = error.message;
            }
            renderQueue(); renderReview();
        }
        imageWorkflowBusy = false;
        $button.text('🚀 تحليل الكل');
        renderQueue(); renderReview();
        var failed = imageQueue.filter(function (item) { return item.status === 'failed'; }).length;
        $('#woo-ai-vision-bulk-notice').text(failed ? 'اكتمل التحليل مع ' + failed + ' صورة فاشلة.' : 'اكتمل تحليل الصور بنجاح.');
    });

    $(document).on('click', '.bulk-remove-review', function () {
        var id = $(this).closest('tr').data('id');
        imageQueue = imageQueue.filter(function (item) { return item.id !== id; });
        renderQueue(); renderReview();
    });

    $(document).on('click', '#bulk-publish-all-btn', async function () {
        if (imageWorkflowBusy) return;
        var items = imageQueue.filter(function (item) { return item.data && item.status !== 'published'; });
        if (!items.length) { alert('لا توجد منتجات جاهزة للنشر.'); return; }
        imageWorkflowBusy = true;
        var $button = $(this).prop('disabled', true).text('⏳ جاري النشر...');
        renderQueue(); renderReview();
        for (var i = 0; i < items.length; i++) {
            var item = items[i];
            var $row = $('#bulk-review-body tr[data-id="' + item.id + '"]');
            item.status = 'processing'; item.statusLabel = 'جاري النشر';
            $row.find('.bulk-image-status').text('جاري النشر');
            try {
                var data = item.data;
                var result = await ajaxRequest({
                    action: 'woo_ai_bulk_publish',
                    attachment_id: item.attachmentId || data.attachment_id || 0,
                    name: $row.find('.bulk-review-name').val(),
                    price: $row.find('.bulk-review-price').val(),
                    category: $row.find('.bulk-review-category').val(),
                    description: $row.find('.bulk-review-description').val(),
                    sku: data.sku || '',
                    product_type: data.product_type || 'simple',
                    attributes: JSON.stringify(Array.isArray(data.attributes) ? data.attributes : []),
                    status: $('#bulk-publish-status').val() || 'draft',
                    nonce: wooAiBulk.nonce
                });
                if (!result || !result.success) throw new Error(result && result.data && result.data.message ? result.data.message : 'فشل إنشاء المنتج.');
                item.status = 'published'; item.statusLabel = 'تم النشر'; item.productId = result.data.product_id;
                $row.find('.bulk-image-status').text('تم النشر #' + result.data.product_id);
            } catch (error) {
                item.status = 'publish_failed'; item.statusLabel = 'فشل النشر';
                $row.find('.bulk-image-status').text('فشل: ' + error.message);
            }
            renderQueue();
        }
        imageWorkflowBusy = false;
        $button.prop('disabled', false).text('✅ نشر الكل');
        renderQueue(); renderReview();
    });

    // Tabs.
    $(document).on('click', '.bulk-tab', function () {
        $('.bulk-tab').removeClass('active'); $('.bulk-content').removeClass('active');
        $(this).addClass('active'); $('#' + $(this).data('target')).addClass('active');
    });

    // Extract product links from a category page.
    $(document).on('click', '#woo-ai-extract-cat-btn', function () {
        var url = $('#woo-ai-cat-url').val().trim();
        if (!url) { alert('أدخل رابط التصنيف أولاً'); return; }
        var $button = $(this).prop('disabled', true).text('⏳...');
        $('#woo-ai-bulk-status').text('⏳ جاري الاستخراج...');
        $.ajax({ url: wooAiBulk.ajaxurl, type: 'POST', timeout: 60000,
            data: { action: 'woo_ai_extract_category_links', url: url, nonce: wooAiBulk.nonce },
            success: function (response) {
                $button.prop('disabled', false).text('🔗 استخراج الروابط');
                if (!response.success) { alert(response.data.message || 'فشل استخراج الروابط.'); $('#woo-ai-bulk-status').text('❌ فشل'); return; }
                var links = response.data.links || [];
                $('#woo-ai-bulk-status').text('✅ تم العثور على ' + links.length + ' منتج. جاري السحب...');
                $('#woo-ai-bulk-urls').val(links.join('\n'));
                $('#woo-ai-bulk-parse-btn').trigger('click');
            },
            error: function (xhr) { $button.prop('disabled', false).text('🔗 استخراج الروابط'); alert('خطأ في الاتصال: ' + xhr.status); }
        });
    });

    // Enable vendor selection only when vendor publishing is requested.
    $(document).on('change', '#woo-ai-bulk-publish-to-vendor', function () {
        var enabled = $(this).is(':checked');
        $('#woo-ai-bulk-vendor-id').prop('disabled', !enabled);
        if (!enabled) $('#woo-ai-bulk-vendor-id').val('');
    });

    // Start URL import in the background.
    $(document).on('click', '#woo-ai-bulk-parse-btn', function () {
        var urlsText = $('#woo-ai-bulk-urls').val().trim();
        if (!urlsText) { alert('أدخل روابط أولاً'); return; }
        var urls = urlsText.split('\n').map(function (url) { return url.trim(); }).filter(Boolean);
        if (!urls.length) return;
        if ($('#woo-ai-bulk-publish-to-vendor').is(':checked') && !$('#woo-ai-bulk-vendor-id').val()) {
            alert('اختر البائع قبل بدء إنشاء الدفعة.');
            return;
        }
        var $button = $(this).prop('disabled', true).text('⏳ بدء العملية...');
        $('#woo-ai-bulk-status').text('⏳ جاري بدء المعالجة في الخلفية...');
        $.ajax({ url: wooAiBulk.ajaxurl, type: 'POST', timeout: 30000,
            data: {
                action: 'woo_ai_bulk_start_import', urls: urls.join('\n'),
                category: $('#woo-ai-bulk-category').val() || '',
                status: $('#woo-ai-bulk-publish-status').val() || 'publish',
                skip_duplicates: $('#woo-ai-bulk-skip-duplicates').is(':checked') ? 'true' : 'false',
                publish_to_vendor: $('#woo-ai-bulk-publish-to-vendor').is(':checked') ? '1' : '0',
                vendor_id: $('#woo-ai-bulk-vendor-id').val() || '0',
                nonce: wooAiBulk.nonce
            },
            success: function (response) {
                $button.prop('disabled', false).text('🚀 بدء الاستيراد في الخلفية');
                if (!response.success) { alert(response.data.message || 'فشل بدء الاستيراد.'); $('#woo-ai-bulk-status').text('❌ فشل'); return; }
                currentJobId = response.data.job_id;
                $('#woo-ai-bulk-status').text('✅ ' + response.data.message);
                $('#woo-ai-bulk-cancel-btn').show();
                $('#bulk-progress-bar').show(); $('#bulk-progress-text').text('⏳ جاري المعالجة...');
                $('#bulk-progress-fill').css('width', '0%'); $('#bulk-progress-counter').text('0 / ' + urls.length);
                startProgressCheck(currentJobId);
            },
            error: function (xhr) { $button.prop('disabled', false).text('🚀 بدء الاستيراد في الخلفية'); alert('خطأ في بدء العملية: ' + xhr.status); $('#woo-ai-bulk-status').text('❌ خطأ'); }
        });
    });

    function startProgressCheck(jobId) {
        if (progressCheckInterval) clearInterval(progressCheckInterval);
        progressCheckInterval = setInterval(function () {
            $.ajax({ url: wooAiBulk.ajaxurl, type: 'POST', data: { action: 'woo_ai_bulk_get_progress', job_id: jobId, nonce: wooAiBulk.nonce },
                success: function (response) {
                    if (!response.success) return;
                    var job = response.data;
                    var percent = job.total > 0 ? Math.round((job.processed / job.total) * 100) : 0;
                    $('#bulk-progress-fill').css('width', percent + '%');
                    $('#bulk-progress-counter').text(job.processed + ' / ' + job.total);
                    var statusText = '';
                    if (job.status === 'processing') statusText = '⏳ جاري الاستيراد (' + job.processed + '/' + job.total + ') - ' + String(job.current_url || '').substring(0, 80);
                    else if (job.status === 'import_completed') statusText = '✅ اكتمل التحليل. جاري النشر... (' + job.success + ' جاهز للنشر)';
                    else if (job.status === 'publishing') statusText = '📦 ' + String(job.current_url || 'جاري النشر');
                    else if (job.status === 'completed') statusText = '🎉 اكتمل! تم نشر ' + (typeof job.published === 'number' ? job.published : job.success) + '، فشل ' + ((job.failed || 0) + (job.publish_failed || 0)) + '، تخطى ' + job.skipped;
                    else if (job.status === 'failed') statusText = '❌ فشل: ' + (job.error || 'خطأ غير معروف');
                    else if (job.status === 'cancelled') statusText = '🚫 تم الإلغاء';
                    else statusText = '⏳ في الانتظار...';
                    $('#bulk-progress-text').text(statusText);
                    if (['completed', 'failed', 'cancelled'].indexOf(job.status) !== -1) {
                        clearInterval(progressCheckInterval); progressCheckInterval = null;
                        displayResults(job); $('#woo-ai-bulk-cancel-btn').hide();
                        setTimeout(function () { $('#bulk-progress-bar').fadeOut(); }, 10000);
                    }
                }
            });
        }, 3000);
    }

    function displayResults(job) {
        var $body = $('#woo-ai-bulk-tbody').empty();
        $('#woo-ai-bulk-results').show();
        if (!job.results || !job.results.length) {
            $body.append($('<tr>').append($('<td colspan="4">').css('text-align', 'center').text('لا توجد نتائج')));
            return;
        }
        job.results.forEach(function (result) {
            var data = result.data || {};
            var $row = $('<tr>');
            var $imageCell = $('<td>');
            if (data.attachment_url) $('<img>').attr('src', data.attachment_url).attr('alt', '').css({ width: '40px', height: '40px', objectFit: 'cover' }).appendTo($imageCell);
            else $imageCell.text('لا يوجد');
            $row.append($imageCell);
            var $nameCell = $('<td>').append($('<strong>').text(data.name || result.name || '—'));
            if (result.error) $nameCell.append($('<br><small>').css('color', '#ef4444').text(result.error));
            $row.append($nameCell).append($('<td>').text(data.price || '—'));
            var labels = { ready_to_publish: 'جاهز للنشر', published: 'تم النشر', skipped: 'تخطي (مكرر)', failed: 'فشل', publish_failed: 'فشل النشر' };
            $row.append($('<td>').text(labels[result.status] || result.status || '—'));
            $body.append($row);
        });
        var published = typeof job.published === 'number' ? job.published : job.success;
        var failed = (job.failed || 0) + (job.publish_failed || 0);
        $('#woo-ai-bulk-status').text('🎉 انتهت العملية! تم نشر ' + published + '، فشل ' + failed + '، تخطى ' + job.skipped);
    }

    $(document).on('click', '#woo-ai-bulk-cancel-btn', function () {
        if (!currentJobId || !confirm('هل تريد إلغاء العملية الجارية؟')) return;
        var $button = $(this).prop('disabled', true).text('⏳...');
        $.ajax({ url: wooAiBulk.ajaxurl, type: 'POST', data: { action: 'woo_ai_bulk_cancel', job_id: currentJobId, nonce: wooAiBulk.nonce },
            success: function (response) {
                if (response.success) { $('#woo-ai-bulk-status').text('🚫 ' + response.data.message); if (progressCheckInterval) clearInterval(progressCheckInterval); }
                else alert(response.data.message || 'تعذر إلغاء المهمة.');
            },
            complete: function () { $button.prop('disabled', false).text('🚫 إلغاء'); }
        });
    });
});
