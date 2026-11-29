# Content Templates Enhancement Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Enhance the Smart Content Templates page with hierarchical alphabetical sorting and export/import functionality for templates.

**Architecture:** Modify the existing `Woo_AI_Content_Templates` class in `includes/content-templates.php` to add hierarchical sorting, export all/single, and import all/single AJAX handlers. No new files needed.

**Tech Stack:** WordPress, PHP, jQuery, AJAX

## Global Constraints

- Must maintain backward compatibility with existing template storage format
- All AJAX actions require `manage_options` capability and nonce verification
- Arabic RTL layout must be preserved
- Sorting: parent categories first, then children sorted alphabetically within each parent
- Export format: JSON with version, timestamp, and templates object keyed by category ID

---

### Task 1: Add Hierarchical Sorting Helper Function

**Files:**
- Modify: `includes/content-templates.php:10-15` (add helper after init)

**Interfaces:**
- Produces: `Woo_AI_Content_Templates::get_sorted_categories()` - returns array of category objects with depth property

- [ ] **Step 1: Add helper function to build category tree and sort**

```php
    /**
     * Get categories sorted hierarchically with alphabetical order at each level
     * @return array Array of category objects with 'depth' property added
     */
    private static function get_sorted_categories() {
        $categories = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
        if ( empty( $categories ) || is_wp_error( $categories ) ) {
            return array();
        }

        // Build parent -> children map
        $children_map = array();
        $root_cats = array();
        foreach ( $categories as $cat ) {
            $parent_id = $cat->parent;
            if ( $parent_id === 0 ) {
                $root_cats[] = $cat;
            } else {
                $children_map[ $parent_id ][] = $cat;
            }
        }

        // Sort root categories alphabetically (Arabic)
        usort( $root_cats, function( $a, $b ) {
            return strcoll( $a->name, $b->name );
        } );

        // Sort children alphabetically at each level
        foreach ( $children_map as $parent_id => $children ) {
            usort( $children_map[ $parent_id ], function( $a, $b ) {
                return strcoll( $a->name, $b->name );
            } );
        }

        // Flatten with depth
        $result = array();
        $flatten = function( $cats, $depth ) use ( &$flatten, &$result, $children_map ) {
            foreach ( $cats as $cat ) {
                $cat->depth = $depth;
                $result[] = $cat;
                if ( isset( $children_map[ $cat->term_id ] ) ) {
                    $flatten( $children_map[ $cat->term_id ], $depth + 1 );
                }
            }
        };
        $flatten( $root_cats, 0 );

        return $result;
    }
```

- [ ] **Step 2: Update render_page() to use get_sorted_categories()**

```php
        $categories = self::get_sorted_categories();
```

- [ ] **Step 3: Add visual indentation in table row based on depth**

```php
                            <tr data-id="<?php echo esc_attr( $cat->term_id ); ?>" style="<?php echo $cat->depth > 0 ? 'background:#f8fafc;' : ''; ?>">
                                <td style="padding-right:<?php echo 20 + ( $cat->depth * 20 ); ?>px;">
                                    <strong><?php echo esc_html( $cat->name ); ?></strong>
                                    <?php if ( $cat->depth > 0 ) : ?>
                                        <span style="color:#94a3b8; font-size:12px; margin-right:8px;">↳</span>
                                    <?php endif; ?>
                                </td>
```

- [ ] **Step 4: Test and commit**

```bash
cd /workspace && git add includes/content-templates.php && git commit -m "feat: add hierarchical alphabetical sorting for content templates"
```

---

### Task 2: Add Export All Templates AJAX Handler

**Files:**
- Modify: `includes/content-templates.php:5-8` (add new AJAX action in init)
- Modify: `includes/content-templates.php` (add export_templates method)

**Interfaces:**
- Consumes: `get_sorted_categories()` from Task 1
- Produces: `Woo_AI_Content_Templates::export_templates()` AJAX handler

- [ ] **Step 1: Add AJAX action in init()**

```php
        add_action( 'wp_ajax_woo_ai_export_templates', array( __CLASS__, 'export_templates' ) );
```

- [ ] **Step 2: Add export_templates() method**

```php
    public static function export_templates() {
        check_ajax_referer( 'woo_ai_seo_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();

        $single_id = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;

        $categories = self::get_sorted_categories();
        $export_data = array(
            'version' => '1.0',
            'exported_at' => current_time( 'c' ),
            'templates' => array(),
        );

        foreach ( $categories as $cat ) {
            if ( $single_id && $cat->term_id !== $single_id ) {
                continue;
            }
            $template = get_option( 'woo_ai_template_' . $cat->term_id, array( 'rules' => '', 'max_words' => 300 ) );
            $export_data['templates'][ $cat->term_id ] = array(
                'category_id' => $cat->term_id,
                'category_name' => $cat->name,
                'parent_id' => $cat->parent,
                'rules' => $template['rules'],
                'max_words' => $template['max_words'],
            );
        }

        if ( $single_id && empty( $export_data['templates'] ) ) {
            wp_send_json_error( array( 'message' => 'التصنيف غير موجود' ) );
        }

        $filename = $single_id ? 'woo-ai-template-' . $single_id . '.json' : 'woo-ai-all-templates.json';
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        echo json_encode( $export_data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
        exit;
    }
```

- [ ] **Step 3: Test and commit**

```bash
cd /workspace && git add includes/content-templates.php && git commit -m "feat: add export templates AJAX handler (all and single)"
```

---

### Task 3: Add Import Templates AJAX Handler

**Files:**
- Modify: `includes/content-templates.php:5-8` (add new AJAX action in init)
- Modify: `includes/content-templates.php` (add import_templates method)

**Interfaces:**
- Produces: `Woo_AI_Content_Templates::import_templates()` AJAX handler

- [ ] **Step 1: Add AJAX action in init()**

```php
        add_action( 'wp_ajax_woo_ai_import_templates', array( __CLASS__, 'import_templates' ) );
```

- [ ] **Step 2: Add import_templates() method**

```php
    public static function import_templates() {
        check_ajax_referer( 'woo_ai_seo_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();

        if ( empty( $_FILES['template_file'] ) || $_FILES['template_file']['error'] !== UPLOAD_ERR_OK ) {
            wp_send_json_error( array( 'message' => 'لم يتم رفع ملف صالح' ) );
        }

        $file_content = file_get_contents( $_FILES['template_file']['tmp_name'] );
        $data = json_decode( $file_content, true );

        if ( ! $data || ! isset( $data['templates'] ) || ! is_array( $data['templates'] ) ) {
            wp_send_json_error( array( 'message' => 'ملف JSON غير صالح أو تنسيق خاطئ' ) );
        }

        $single_id = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
        $imported = 0;
        $skipped = 0;
        $errors = array();

        foreach ( $data['templates'] as $cat_id => $template ) {
            if ( $single_id && (int) $cat_id !== $single_id ) {
                continue;
            }

            // Verify category exists
            $term = get_term( $cat_id, 'product_cat' );
            if ( ! $term || is_wp_error( $term ) ) {
                $skipped++;
                $errors[] = "التصنيف #{$cat_id} غير موجود";
                continue;
            }

            // Validate template data
            $rules = isset( $template['rules'] ) ? sanitize_textarea_field( $template['rules'] ) : '';
            $max_words = isset( $template['max_words'] ) ? absint( $template['max_words'] ) : 300;

            update_option( 'woo_ai_template_' . $cat_id, array( 'rules' => $rules, 'max_words' => $max_words ) );
            $imported++;
        }

        $message = "تم استيراد {$imported} قالب";
        if ( $skipped > 0 ) {
            $message .= "، تم تخطي {$skipped} قالب غير موجود";
        }
        if ( ! empty( $errors ) ) {
            $message .= "؛ أخطاء: " . implode( '; ', $errors );
        }

        wp_send_json_success( array( 'message' => $message, 'imported' => $imported, 'skipped' => $skipped ) );
    }
```

- [ ] **Step 3: Test and commit**

```bash
cd /workspace && git add includes/content-templates.php && git commit -m "feat: add import templates AJAX handler (all and single)"
```

---

### Task 4: Add Export/Import UI Buttons and JavaScript

**Files:**
- Modify: `includes/content-templates.php:10-72` (render_page method - add UI and JS)

**Interfaces:**
- Consumes: `export_templates` and `import_templates` AJAX handlers from Tasks 2-3

- [ ] **Step 1: Add Export All and Import All buttons above table**

```php
            <div style="margin-bottom:15px; display:flex; gap:10px; flex-wrap:wrap;">
                <button type="button" class="button" id="btn-export-all" style="background:#6366f1; color:#fff; border:none;">📤 تصدير جميع القوالب</button>
                <div style="position:relative; display:inline-block;">
                    <button type="button" class="button" id="btn-import-all" style="background:#059669; color:#fff; border:none;">📥 استيراد قوالب</button>
                    <input type="file" id="import-all-file" accept=".json" style="opacity:0; position:absolute; z-index:-1; width:1px; height:1px;" />
                </div>
            </div>
```

- [ ] **Step 2: Add Export and Import buttons per row (in actions column)**

```php
                                    <td>
                                        <button type="button" class="button btn-gen-tmpl" data-id="<?php echo esc_attr( $cat->term_id ); ?>" data-name="<?php echo esc_attr( $cat->name ); ?>" style="background:#8b5cf6; color:#fff; border:none; margin-bottom:5px;">✨ توليد بالذكاء</button><br>
                                        <button type="button" class="button btn-save-tmpl" data-id="<?php echo esc_attr( $cat->term_id ); ?>" style="background:#10b981; color:#fff; border:none;">💾 حفظ</button><br>
                                        <button type="button" class="button btn-export-tmpl" data-id="<?php echo esc_attr( $cat->term_id ); ?>" style="background:#6366f1; color:#fff; border:none; margin-top:5px; font-size:12px; padding:4px 8px;">📤 تصدير</button>
                                        <div style="position:relative; display:inline-block; margin-top:5px;">
                                            <button type="button" class="button btn-import-tmpl" data-id="<?php echo esc_attr( $cat->term_id ); ?>" style="background:#059669; color:#fff; border:none; font-size:12px; padding:4px 8px;">📥 استيراد</button>
                                            <input type="file" class="import-tmpl-file" data-id="<?php echo esc_attr( $cat->term_id ); ?>" accept=".json" style="opacity:0; position:absolute; z-index:-1; width:1px; height:1px;" />
                                        </div>
                                    </td>
```

- [ ] **Step 3: Add JavaScript handlers for export/import**

```javascript
            // Export All
            $('#btn-export-all').on('click', function() {
                var $btn = $(this); $btn.text('⏳...');
                var form = $('<form method="post" style="display:none;"></form>');
                form.append('<input name="action" value="woo_ai_export_templates">');
                form.append('<input name="nonce" value="<?php echo wp_create_nonce("woo_ai_seo_nonce"); ?>">');
                $('body').append(form);
                form.submit();
                setTimeout(function(){ $btn.text('📤 تصدير جميع القوالب'); form.remove(); }, 1000);
            });

            // Import All - trigger file input
            $('#btn-import-all').on('click', function() {
                $('#import-all-file').click();
            });

            $('#import-all-file').on('change', function() {
                var file = this.files[0];
                if ( ! file ) return;
                var $btn = $('#btn-import-all'); $btn.text('⏳...');
                var formData = new FormData();
                formData.append('action', 'woo_ai_import_templates');
                formData.append('nonce', '<?php echo wp_create_nonce("woo_ai_seo_nonce"); ?>');
                formData.append('template_file', file);
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: function(res) {
                        $btn.text('📥 استيراد قوالب');
                        $('#import-all-file').val('');
                        if ( res.success ) { alert( res.data.message ); location.reload(); }
                        else { alert( res.data.message || 'خطأ في الاستيراد' ); }
                    },
                    error: function() {
                        $btn.text('📥 استيراد قوالب');
                        $('#import-all-file').val('');
                        alert( 'خطأ في الاتصال' );
                    }
                });
            });

            // Export Single
            $('.btn-export-tmpl').on('click', function() {
                var $btn = $(this); var id = $btn.data('id');
                $btn.text('⏳...');
                var form = $('<form method="post" style="display:none;"></form>');
                form.append('<input name="action" value="woo_ai_export_templates">');
                form.append('<input name="nonce" value="<?php echo wp_create_nonce("woo_ai_seo_nonce"); ?>">');
                form.append('<input name="category_id" value="' + id + '">');
                $('body').append(form);
                form.submit();
                setTimeout(function(){ $btn.text('📤 تصدير'); form.remove(); }, 1000);
            });

            // Import Single - trigger file input
            $('.btn-import-tmpl').on('click', function() {
                var id = $(this).data('id');
                $('.import-tmpl-file[data-id="' + id + '"]').click();
            });

            $('.import-tmpl-file').on('change', function() {
                var file = this.files[0];
                if ( ! file ) return;
                var id = $(this).data('id');
                var $btn = $('.btn-import-tmpl[data-id="' + id + '"]'); $btn.text('⏳...');
                var formData = new FormData();
                formData.append('action', 'woo_ai_import_templates');
                formData.append('nonce', '<?php echo wp_create_nonce("woo_ai_seo_nonce"); ?>');
                formData.append('category_id', id);
                formData.append('template_file', file);
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: function(res) {
                        $btn.text('📥 استيراد');
                        $('.import-tmpl-file[data-id="' + id + '"]').val('');
                        if ( res.success ) { alert( res.data.message ); location.reload(); }
                        else { alert( res.data.message || 'خطأ في الاستيراد' ); }
                    },
                    error: function() {
                        $btn.text('📥 استيراد');
                        $('.import-tmpl-file[data-id="' + id + '"]').val('');
                        alert( 'خطأ في الاتصال' );
                    }
                });
            });
```

- [ ] **Step 4: Test and commit**

```bash
cd /workspace && git add includes/content-templates.php && git commit -m "feat: add export/import UI buttons and JavaScript handlers"
```

---

### Task 5: Verify and Test Complete Feature

**Files:**
- Test: Manual testing in WordPress admin

- [ ] **Step 1: Verify hierarchical sorting works**

- Navigate to WooCommerce > الناشر الذكي > قوالب المحتوى
- Verify categories show parent first, then children indented
- Verify alphabetical order at each level (Arabic)

- [ ] **Step 2: Test Export All**

- Click "تصدير جميع القوالب"
- Verify JSON file downloads with all templates
- Verify JSON structure matches spec

- [ ] **Step 3: Test Export Single**

- Click "📤 تصدير" on a row
- Verify JSON file downloads with only that category's template

- [ ] **Step 4: Test Import All**

- Create a test JSON file
- Click "📥 استيراد قوالب" and select file
- Verify success message and templates updated
- Verify page reloads with new data

- [ ] **Step 5: Test Import Single**

- Click "📥 استيراد" on a row and select file
- Verify only that category's template is updated

- [ ] **Step 6: Test error handling**

- Import invalid JSON
- Import for non-existent category
- Verify appropriate error messages

- [ ] **Step 7: Final commit**

```bash
cd /workspace && git add -A && git commit -m "feat: complete content templates enhancement with hierarchical sorting and export/import"
```