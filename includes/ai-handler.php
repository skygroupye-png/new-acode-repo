<?php
defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Woo_AI_Vision_Handler' ) ) { return; }

class Woo_AI_Vision_Handler {

    public static function get_text_model() {
        $model = get_option( 'woo_ai_vision_text_model', 'smart-advisor' );
        $model = is_scalar( $model ) ? trim( (string) $model ) : '';
        return $model !== '' ? $model : 'smart-advisor';
    }

    public static function normalize_price( $price ) {
        if ( ! is_scalar( $price ) ) return '0.00';
        $price = preg_replace( '/[^0-9,.\-]/u', '', (string) $price );
        if ( strpos( $price, ',' ) !== false && strpos( $price, '.' ) !== false ) {
            if ( strrpos( $price, ',' ) > strrpos( $price, '.' ) ) {
                $price = str_replace( '.', '', $price );
                $price = str_replace( ',', '.', $price );
            } else {
                $price = str_replace( ',', '', $price );
            }
        } elseif ( strpos( $price, ',' ) !== false ) {
            $tail = strlen( $price ) - strrpos( $price, ',' ) - 1;
            $price = ( $tail > 0 && $tail <= 2 ) ? str_replace( ',', '.', $price ) : str_replace( ',', '', $price );
        } elseif ( strpos( $price, '.' ) !== false && strlen( $price ) - strrpos( $price, '.' ) - 1 > 2 ) {
            $price = str_replace( '.', '', $price );
        }
        return is_numeric( $price ) && (float) $price >= 0 ? number_format( (float) $price, 2, '.', '' ) : '0.00';
    }

    public static function extract_product_data( $main_image_path, $attr_image_path = '', $api_key = '' ) {
        $provider   = get_option( 'woo_ai_vision_provider', 'newapi' );
        $newapi_url = get_option( 'woo_ai_vision_newapi_url', '' );
        $newapi_key = Woo_AI_Vision_Secrets::get( 'woo_ai_vision_newapi_key' );
        $api_key    = $api_key !== '' ? $api_key : Woo_AI_Vision_Secrets::get( 'woo_ai_vision_api_key' );

        $main_bytes = self::get_image_bytes( $main_image_path );
        if ( is_wp_error( $main_bytes ) ) return array( 'error' => $main_bytes->get_error_message() );

        $main_mime = self::get_mime_type( $main_image_path );
        if ( strpos( $main_mime, 'image/' ) !== 0 ) return array( 'error' => 'نوع صورة المنتج غير مدعوم.' );

        $parts = array();
        if ( $attr_image_path !== '' ) {
            $attr_bytes = self::get_image_bytes( $attr_image_path );
            if ( ! is_wp_error( $attr_bytes ) && strlen( $attr_bytes ) <= 5 * 1024 * 1024 ) {
                $attr_mime = self::get_mime_type( $attr_image_path );
                if ( strpos( $attr_mime, 'image/' ) === 0 ) {
                    $parts[] = array( 'mime' => $attr_mime, 'bytes' => $attr_bytes );
                }
            }
        }
        $parts[] = array( 'mime' => $main_mime, 'bytes' => $main_bytes );

        $existing_cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
        $cat_list_names = array();
        if ( ! is_wp_error( $existing_cats ) && ! empty( $existing_cats ) ) {
            foreach ( $existing_cats as $c ) {
                $ancestors = get_ancestors( $c->term_id, 'product_cat', 'taxonomy' );
                $path = array();
                if ( ! empty( $ancestors ) ) {
                    foreach ( array_reverse( $ancestors ) as $anc_id ) {
                        $anc = get_term( $anc_id, 'product_cat' );
                        if ( ! is_wp_error( $anc ) ) $path[] = $anc->name;
                    }
                }
                $path[] = $c->name;
                $cat_list_names[] = implode( ' > ', $path );
            }
        }
        $cat_list = implode( "\n", $cat_list_names );

        $prompt = "أنت خبير منتجات ومحلل بيانات بصري.\nالمهمة: استخرج بيانات المنتج.\nاعتمد على الصورة أولاً. اقرأ كل النصوص الموجودة (الاسم، السعر، المقاسات).\nإذا كانت الصورة لا تحتوي على معلومات كافية، استخدم معرفتك العامة.\nيجب أن تكون النتيجة باللغة العربية.\nهيكل JSON المطلوب:\n{\n  \"name\": \"اسم المنتج بالعربية\",\n  \"description\": \"وصف شامل ودقيق للمنتج\",\n  \"price\": \"السعر المكتوب (أو 0)\",\n  \"categories\": [\"التصنيف الأول\", \"التصنيف الثاني\"],\n  \"product_type\": \"variable أو simple\",\n  \"attributes\": [{\"name\": \"المقاس\", \"values\": [\"39\", \"40\"]}]\n}";

        if ( ! empty( $cat_list ) ) {
            $prompt .= "\n\n⚠️ قاعدة إلزامية للتصنيف:\n1. حلل اسم المنتج والوصف.\n2. هذه قائمة التصنيفات (مفصولة بـ >):\n" . $cat_list . "\n3. اختر (آخر تصنيف فرعي) في المسار وليس الأب.\n4. أعد مصفوفة \"categories\" تحتوي على جميع التصنيفات المناسبة (يمكنك اختيار أكثر من تصنيف).\n5. اكتب اسم التصنيف الأخير فقط (بدون الرمز >).\n6. إذا لم يوجد تصنيف مناسب، اترك categories فارغة.";
        }

        if ( $provider === 'newapi' ) {
            $content = array( array( 'type' => 'text', 'text' => $prompt ) );
            foreach ( $parts as $part ) {
                $content[] = array( 'type' => 'image_url', 'image_url' => array( 'url' => 'data:' . $part['mime'] . ';base64,' . base64_encode( $part['bytes'] ) ) );
            }
            $payload = array( 'model' => self::get_text_model(), 'messages' => array( array( 'role' => 'user', 'content' => $content ) ), 'response_format' => array( 'type' => 'json_object' ), 'temperature' => 0.2 );
            return self::request_json_from_ai( $prompt, $api_key, $provider, $newapi_url, $newapi_key, $payload );
        }

        if ( $api_key === '' ) return array( 'error' => 'مفتاح Gemini غير مُعدّ.' );
        $gemini_parts = array();
        foreach ( $parts as $part ) { $gemini_parts[] = array( 'inlineData' => array( 'mimeType' => $part['mime'], 'data' => base64_encode( $part['bytes'] ) ) ); }
        $gemini_parts[] = array( 'text' => $prompt );
        $payload = array( 'contents' => array( array( 'parts' => $gemini_parts ) ), 'generationConfig' => array( 'responseMimeType' => 'application/json', 'temperature' => 0.2 ) );
        return self::request_json_from_ai( $prompt, $api_key, 'gemini', '', '', $payload );
    }

    public static function generate_category_seo( $category_name, $api_key, $provider, $newapi_url, $newapi_key ) {
        $category_name = sanitize_text_field( (string) $category_name );
        $prompt = "أنشئ بيانات SEO عربية دقيقة لتصنيف متجر اسمه: {$category_name}. أعد JSON فقط: {\"title\":\"عنوان SEO\",\"description\":\"وصف ميتا\",\"keyword\":\"كلمة مفتاحية\"}";
        return self::request_json_from_ai( $prompt, $api_key, $provider, $newapi_url, $newapi_key );
    }

    public static function generate_product_seo( $product_name, $api_key, $provider, $newapi_url, $newapi_key ) {
        $product_name = sanitize_text_field( (string) $product_name );
        $prompt = "أنشئ بيانات SEO عربية لمنتج اسمه: {$product_name}. اجعل العنوان أقل من 60 حرفاً. أعد JSON فقط: {\"title\":\"عنوان\",\"description\":\"وصف\",\"keyword\":\"كلمة\"}";
        return self::request_json_from_ai( $prompt, $api_key, $provider, $newapi_url, $newapi_key );
    }

    public static function generate_cosmetics_content( $product_id, $product_name, $api_key, $provider, $newapi_url, $newapi_key ) {
        $product = wc_get_product( absint( $product_id ) );
        if ( ! $product ) return array( 'error' => 'المنتج غير موجود.' );
        $product_name = sanitize_text_field( $product->get_name() );
        
        $cat_rules = '';
        $max_words = 300;
        $terms = wp_get_post_terms( $product_id, 'product_cat' );
        if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
            foreach ( $terms as $term ) {
                $tmpl = get_option( 'woo_ai_template_' . $term->term_id );
                if ( $tmpl && ! empty( $tmpl['rules'] ) ) {
                    $cat_rules .= "- " . $tmpl['rules'] . "\n";
                    if ( isset($tmpl['max_words']) && $tmpl['max_words'] > 0 ) $max_words = $tmpl['max_words'];
                    break;
                }
            }
        }
        
        $extra_rules = $cat_rules ? "\n⚠️ يجب عليك التزام القواعد التالية حرفياً عند كتابة المحتوى:\n" . $cat_rules . "\n" : '';
        $extra_rules .= "\n⚠️ الحد الأقصى لعدد كلمات الوصف الطويل هو: " . $max_words . " كلمة.";

        $prompt = "أنت كاتب محتوى تسويقي دقيق. المنتج هو: '{$product_name}'.\nاكتب محتوى عربياً مفيداً مدعوماً بالحقائق، بدون حشو وبدون اختراع روابط.\n{$extra_rules}\n\nالقواعد:\n1. \"focus_keyword\": كلمة مفتاحية واحدة دقيقة.\n2. \"seo_title\": عنوان SEO لا يتجاوز 55 حرفاً ويحتوي على الكلمة المفتاحية.\n3. \"seo_description\": وصف ميتا لا يتجاوز 155 حرفاً ويحتوي على الكلمة المفتاحية.\n4. \"image_alt\": نص بديل للصورة يحتوي على الكلمة المفتاحية.\n5. \"short_description\": وصف قصير من جملتين.\n6. \"long_description\": محتوى HTML مفيد بعناوين h3 وفقرات وقوائم فقط.\n\nأعد JSON فقط بهذه المفاتيح:\n{\n  \"focus_keyword\": \"الكلمة المفتاحية\",\n  \"seo_title\": \"عنوان SEO\",\n  \"seo_description\": \"وصف ميتا\",\n  \"image_alt\": \"النص البديل للصورة\",\n  \"short_description\": \"وصف قصير\",\n  \"long_description\": \"<h3>...</h3><p>...</p>\"\n}";

        $result = self::request_json_from_ai( $prompt, $api_key, $provider, $newapi_url, $newapi_key );
        
        if ( isset( $result['error'] ) ) return $result;
        if ( empty( $result['long_description'] ) ) return array( 'error' => 'فشل توليد المحتوى.' );

        $related_links = array();
        $terms = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'ids' ) );
        if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
            $related = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 3, 'post__not_in' => array( absint( $product_id ) ), 'ignore_sticky_posts' => true, 'no_found_rows' => true, 'tax_query' => array( array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => array_map( 'absint', $terms ) ) ) ) );
            foreach ( $related as $rp ) { $url = get_permalink( $rp->ID ); if ( $url ) $related_links[] = array( 'name' => get_the_title( $rp->ID ), 'url' => esc_url_raw( $url ) ); }
        }

        $allowed_html = array( 'h3' => array(), 'h4' => array(), 'p' => array(), 'ul' => array(), 'ol' => array(), 'li' => array(), 'strong' => array(), 'em' => array(), 'br' => array() );
        $result['long_description'] = wp_kses( (string) $result['long_description'], $allowed_html );
        $result['short_description'] = isset( $result['short_description'] ) ? wp_strip_all_tags( (string) $result['short_description'] ) : '';

        if ( ! empty( $related_links ) ) {
            $links_html = '<h3>منتجات قد تهمك</h3><ul>';
            foreach ( $related_links as $link ) { $links_html .= '<li><a href="' . esc_url( $link['url'] ) . '">' . esc_html( $link['name'] ) . '</a></li>'; }
            $links_html .= '</ul>';
            $result['long_description'] .= $links_html;
        }
        return $result;
    }

    public static function request_json_from_ai( $prompt, $api_key, $provider, $newapi_url, $newapi_key, $custom_payload = null ) {
        $provider = ( $provider === 'gemini' ) ? 'gemini' : 'newapi';
        if ( $provider === 'newapi' ) {
            $base = trim( (string) $newapi_url ); $token = trim( (string) $newapi_key );
            if ( $base === '' || $token === '' ) return array( 'error' => 'يرجى ضبط البوابة.' );
            $url = rtrim( $base, '/' );
            if ( ! preg_match( '#/chat/completions$#', $url ) ) $url .= '/chat/completions';
            $payload = is_array( $custom_payload ) ? $custom_payload : array( 'model' => self::get_text_model(), 'messages' => array( array( 'role' => 'user', 'content' => $prompt ) ), 'response_format' => array( 'type' => 'json_object' ), 'temperature' => 0.4 );
            $response = wp_remote_post( $url, array( 'headers' => array( 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $token ), 'body' => wp_json_encode( $payload ), 'timeout' => 120 ) );
        } else {
            $key = trim( (string) $api_key );
            if ( $key === '' ) return array( 'error' => 'مفتاح Gemini غير مُعدّ.' );
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash-latest:generateContent?key=' . rawurlencode( $key );
            $payload = is_array( $custom_payload ) ? $custom_payload : array( 'contents' => array( array( 'parts' => array( array( 'text' => $prompt ) ) ) ), 'generationConfig' => array( 'responseMimeType' => 'application/json', 'temperature' => 0.4 ) );
            $response = wp_remote_post( $url, array( 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( $payload ), 'timeout' => 120 ) );
        }
        if ( is_wp_error( $response ) ) return array( 'error' => 'تعذر الاتصال: ' . $response->get_error_message() );
        $status = (int) wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );
        
        if ( $status < 200 || $status >= 300 ) {
            $api_message = '';
            if ( is_array( $data ) ) {
                if ( ! empty( $data['error']['message'] ) && is_scalar( $data['error']['message'] ) ) $api_message = (string) $data['error']['message'];
                elseif ( ! empty( $data['error'] ) && is_scalar( $data['error'] ) ) $api_message = (string) $data['error'];
            }
            $status_hint = ( 401 === $status || 403 === $status ) ? 'تحقق من مفتاح API.' : ( 429 === $status ? 'تم تجاوز حد الطلبات.' : ( $status >= 500 ? 'الخدمة غير متاحة.' : 'فشل الطلب.' ) );
            return array( 'error' => $status_hint . ' (HTTP ' . $status . ')' . ( $api_message !== '' ? ': ' . sanitize_text_field( $api_message ) : '' ) );
        }
        if ( ! is_array( $data ) ) return array( 'error' => 'استجابة غير مفهومة.' );
        
        if ( $provider === 'newapi' ) $json_text = $data['choices'][0]['message']['content'] ?? '';
        else $json_text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
        
        if ( ! is_string( $json_text ) || trim( $json_text ) === '' ) return array( 'error' => 'لم تُرجع الخدمة محتوى.' );
        $json_text = trim( $json_text );
        if ( preg_match( '/^\s*```(?:json)?\s*(.*?)\s*```\s*$/is', $json_text, $matches ) ) $json_text = trim( $matches[1] );
        $result = json_decode( $json_text, true );
        if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $result ) ) return array( 'error' => 'تعذر قراءة JSON.' );
        return $result;
    }

    private static function get_image_bytes( $path ) {
        if ( ! is_string( $path ) || $path === '' || ! is_file( $path ) || ! is_readable( $path ) ) return new WP_Error( 'image_error', 'ملف الصورة غير موجود.' );
        $content = file_get_contents( $path );
        return ( $content !== false && $content !== '' ) ? $content : new WP_Error( 'image_error', 'تعذر قراءة الصورة.' );
    }

    private static function get_mime_type( $path ) {
        if ( function_exists( 'mime_content_type' ) && is_file( $path ) ) { $mime = mime_content_type( $path ); if ( $mime ) return $mime; }
        return 'image/jpeg';
    }

    public static function generate_category_hierarchy( $main_cat_name, $api_key, $provider, $newapi_url, $newapi_key ) {
        $main_cat_name = sanitize_text_field( (string) $main_cat_name );
        $prompt = "أنت خبير في هيكلة المتاجر الإلكترونية.\nالتصنيف الرئيسي هو: '{$main_cat_name}'.\nاقترح هيكلاً شجرياً من مستويين من التصنيفات الفرعية باللغة العربية.\nقم بتوليد ما بين 4 إلى 6 تصنيفات فرعية (Level 2)، وكل تصنيف يحتوي على 2 إلى 4 تصنيفات دقيقة (Level 3).\n\nأعد النتيجة بصيغة JSON فقط (مصفوفة):\n[\n  {\n    \"name\": \"اسم التصنيف الفرعي\",\n    \"children\": [ {\"name\": \"التصنيف الدقيق 1\"} ]\n  }\n]";
        $result = self::request_json_from_ai( $prompt, $api_key, $provider, $newapi_url, $newapi_key );
        if ( is_array( $result ) && isset( $result['error'] ) ) return $result;
        if ( ! is_array( $result ) ) return array( 'error' => 'فشل في قراءة استجابة الذكاء الاصطناعي.' );
        if ( is_array( $result ) ) {
            foreach ( array( 'categories', 'subcategories', 'data', 'tree', 'items' ) as $key ) {
                if ( isset( $result[ $key ] ) && is_array( $result[ $key ] ) ) { $result = $result[ $key ]; break; }
            }
        }
        return $result;
    }
}
