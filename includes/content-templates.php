<?php
defined( 'ABSPATH' ) || exit;

class Woo_AI_Content_Templates {
    public static function init() {
        add_action( 'wp_ajax_woo_ai_save_template', array( __CLASS__, 'save_template' ) );
        add_action( 'wp_ajax_woo_ai_generate_template', array( __CLASS__, 'generate_template' ) );
    }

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

    public static function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $categories = self::get_sorted_categories();
        ?>
        <div class="wrap" style="max-width:1000px; margin:30px auto; direction:rtl; text-align:right;">
            <h1>📝 قوالب المحتوى الذكية (Smart Templates)</h1>
            <p style="color:#64748b;">قم بتخصيص طريقة كتابة الذكاء الاصطناعي لكل تصنيف. يمكنك توليد قواعد بالذكاء الاصطناعي أو كتابتها يدوياً.</p>
            
            <div style="margin-bottom:15px; display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                <div style="margin-right:auto; display:flex; align-items:center; gap:8px;">
                    <label for="cat-search" style="font-weight:600; color:#334155;">🔍 بحث:</label>
                    <input type="text" id="cat-search" placeholder="اكتب للبحث في التصنيفات..." style="padding:8px 12px; border:1px solid #cbd5e1; border-radius:6px; width:250px; direction:rtl;" />
                </div>
            </div>
            
            <table class="wp-list-table widefat fixed striped" style="margin-top:20px;">
                <thead>
                    <tr>
                        <th style="width:20%;">التصنيف</th>
                        <th style="width:15%;">الحد الأقصى (كلمة)</th>
                        <th style="width:45%;">قواعد الكتابة (Prompt)</th>
                        <th style="width:20%;">الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( ! empty( $categories ) && ! is_wp_error( $categories ) ) : ?>
                        <?php foreach ( $categories as $cat ) : 
                            $template = get_option( 'woo_ai_template_' . $cat->term_id, array( 'rules' => '', 'max_words' => 300 ) );
                        ?>
                            <tr data-id="<?php echo esc_attr( $cat->term_id ); ?>" style="<?php echo $cat->depth > 0 ? 'background:#f8fafc;' : ''; ?>">
                                <td style="padding-right:<?php echo 20 + ( $cat->depth * 20 ); ?>px;">
                                    <strong><?php echo esc_html( $cat->name ); ?></strong>
                                    <?php if ( $cat->depth > 0 ) : ?>
                                        <span style="color:#94a3b8; font-size:12px; margin-right:8px;">↳</span>
                                    <?php endif; ?>
                                </td>
                                <td><input type="number" class="tmpl-max-words" value="<?php echo esc_attr( $template['max_words'] ); ?>" style="width:100%;" /></td>
                                <td><textarea class="tmpl-rules" rows="4" style="width:100%;"><?php echo esc_textarea( $template['rules'] ); ?></textarea></td>
                                <td>
                                    <button type="button" class="button btn-gen-tmpl" data-id="<?php echo esc_attr( $cat->term_id ); ?>" data-name="<?php echo esc_attr( $cat->name ); ?>" style="background:#8b5cf6; color:#fff; border:none; margin-bottom:5px;">✨ توليد بالذكاء</button><br>
                                    <button type="button" class="button btn-save-tmpl" data-id="<?php echo esc_attr( $cat->term_id ); ?>" style="background:#10b981; color:#fff; border:none;">💾 حفظ</button><br>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <script>
        jQuery(document).ready(function($) {
            $('.btn-save-tmpl').on('click', function() {
                var $row = $(this).closest('tr');
                var id = $row.data('id');
                var rules = $row.find('.tmpl-rules').val();
                var max_words = $row.find('.tmpl-max-words').val();
                var $btn = $(this); $btn.text('⏳...');
                $.post(ajaxurl, { action: 'woo_ai_save_template', id: id, rules: rules, max_words: max_words, nonce: '<?php echo wp_create_nonce("woo_ai_seo_nonce"); ?>' }, function(res) {
                    $btn.text('✅ تم');
                    setTimeout(function(){ $btn.text('💾 حفظ'); }, 2000);
                });
            });
            $('.btn-gen-tmpl').on('click', function() {
                var $row = $(this).closest('tr');
                var id = $row.data('id');
                var name = $row.data('name');
                var $btn = $(this); $btn.text('⏳ جاري التوليد...');
                $.post(ajaxurl, { action: 'woo_ai_generate_template', id: id, name: name, nonce: '<?php echo wp_create_nonce("woo_ai_seo_nonce"); ?>' }, function(res) {
                    $btn.text('✨ توليد بالذكاء');
                    if (res.success) { $row.find('.tmpl-rules').val(res.data.rules); } 
                    else { alert(res.data.message || 'خطأ'); }
                });
            });

            // Category search/filter
            $('#cat-search').on('keyup', function() {
                var search = $(this).val().toLowerCase().trim();
                $('tbody tr').each(function() {
                    var $row = $(this);
                    var catName = $row.find('td:first strong').text().toLowerCase();
                    if (search === '' || catName.indexOf(search) !== -1) {
                        $row.show();
                    } else {
                        $row.hide();
                    }
                });
                
                // Also filter the select dropdown if exists
                var $catSelect = $('#woo-ai-bulk-category');
                if ($catSelect.length) {
                    var $originalOptions = $catSelect.data('original-options');
                    if (!$originalOptions) {
                        $originalOptions = $catSelect.children('option').clone();
                        $catSelect.data('original-options', $originalOptions);
                    }
                    
                    var $optionsToShow = $originalOptions.filter(function() {
                        var text = $(this).text().toLowerCase();
                        return search === '' || text.indexOf(search) !== -1;
                    });
                    
                    $catSelect.empty().append($optionsToShow);
                }
            });
        });
        </script>
        <?php
    }

    public static function save_template() {
        check_ajax_referer( 'woo_ai_seo_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();
        $id = absint( $_POST['id'] );
        $rules = sanitize_textarea_field( wp_unslash( $_POST['rules'] ) );
        $max_words = absint( $_POST['max_words'] );
        update_option( 'woo_ai_template_' . $id, array( 'rules' => $rules, 'max_words' => $max_words ) );
        wp_send_json_success();
    }

    public static function generate_template() {
        check_ajax_referer( 'woo_ai_seo_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();
        $name = isset($_POST['name']) ? sanitize_text_field( $_POST['name'] ) : '';
        
        $provider = get_option( 'woo_ai_vision_provider', 'newapi' );
        $api_key = Woo_AI_Vision_Secrets::get( 'woo_ai_vision_api_key' );
        $newapi_url = get_option( 'woo_ai_vision_newapi_url', '' );
        $newapi_key = Woo_AI_Vision_Secrets::get( 'woo_ai_vision_newapi_key' );

        $prompt = "أنت خبير تسويق إلكتروني. اكتب تعليمات (Prompt) مختصرة جداً من 3 نقاط فقط، لكتابة وصف تسويقي لمنتجات تصنيف '{$name}'. يجب أن تركز التعليمات على ما يجب ذكره (مثل: المكونات، المقاسات، الخامات). اكتب النتيجة بصيغة JSON باللغة العربية دون مقدمات.";
        
        $result = Woo_AI_Vision_Handler::request_json_from_ai( $prompt, $api_key, $provider, $newapi_url, $newapi_key );
        
        if (isset($result['error'])) { wp_send_json_error(['message' => $result['error']]); }
        
        $text = is_string($result) ? $result : json_encode($result, JSON_UNESCAPED_UNICODE);
        
        wp_send_json_success( array( 'rules' => $text ) );
    }


}
Woo_AI_Content_Templates::init();
