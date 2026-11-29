<?php
/**
 * Creates simple and variable WooCommerce products through the WC CRUD API.
 */
defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Woo_AI_Vision_Product_Creator' ) ) {
    return;
}

class Woo_AI_Vision_Product_Creator {
    const MAX_VARIATIONS = 100;

    public static function create_woocommerce_product( $product_data, $media_id = 0, $status = 'draft' ) {
        if ( ! function_exists( 'wc_get_product' ) || ! class_exists( 'WC_Product_Simple' ) ) {
            return new WP_Error( 'woo_ai_woocommerce_unavailable', 'WooCommerce غير متاح حالياً.' );
        }
        if ( ! is_array( $product_data ) ) {
            return new WP_Error( 'woo_ai_invalid_data', 'بيانات المنتج غير صالحة.' );
        }

        $name = isset( $product_data['name'] ) && is_scalar( $product_data['name'] ) ? trim( wp_strip_all_tags( (string) $product_data['name'] ) ) : '';
        if ( $name === '' ) {
            return new WP_Error( 'woo_ai_missing_name', 'اسم المنتج مطلوب.' );
        }

        $price = self::normalize_price( isset( $product_data['price'] ) ? $product_data['price'] : '' );
        if ( (float) $price <= 0 ) {
            return new WP_Error( 'woo_ai_invalid_price', 'السعر يجب أن يكون رقماً أكبر من صفر.' );
        }

        $allowed_statuses = array( 'draft', 'pending', 'publish', 'private' );
        $status = in_array( $status, $allowed_statuses, true ) ? $status : 'draft';
        $type = isset( $product_data['product_type'] ) ? sanitize_key( (string) $product_data['product_type'] ) : 'simple';
        if ( ! in_array( $type, array( 'simple', 'variable' ), true ) ) {
            return new WP_Error( 'woo_ai_invalid_product_type', 'نوع المنتج غير مدعوم.' );
        }

        $attribute_specs = array();
        if ( $type === 'variable' ) {
            if ( empty( $product_data['attributes'] ) || ! is_array( $product_data['attributes'] ) ) {
                return new WP_Error( 'woo_ai_missing_variation_attributes', 'المنتج المتغير يحتاج إلى سمات وقيم صالحة.' );
            }
            $attribute_specs = self::prepare_attributes( $product_data['attributes'] );
            if ( is_wp_error( $attribute_specs ) ) {
                return $attribute_specs;
            }
            if ( empty( $attribute_specs ) ) {
                return new WP_Error( 'woo_ai_empty_variation_attributes', 'لم يتم العثور على سمات صالحة.' );
            }
        }

        $combinations = array( array() );
        if ( $type === 'variable' ) {
            foreach ( $attribute_specs as $taxonomy => $spec ) {
                $next = array();
                foreach ( $combinations as $combination ) {
                    foreach ( $spec['terms'] as $term ) {
                        $candidate = $combination;
                        $candidate[ $taxonomy ] = $term->slug;
                        $next[] = $candidate;
                        if ( count( $next ) > self::MAX_VARIATIONS ) {
                            return new WP_Error( 'woo_ai_too_many_variations', 'عدد التركيبات يتجاوز الحد الآمن.' );
                        }
                    }
                }
                $combinations = $next;
            }
        }

        // --- معالجة التصنيفات (تدعم المصفوفة والفردي) ---
        $category_term_ids = array();
        if ( ! empty( $product_data['categories'] ) && is_array( $product_data['categories'] ) ) {
            foreach ( $product_data['categories'] as $cat_name ) {
                if ( empty( $cat_name ) ) continue;
                $term_id = self::find_existing_category( sanitize_text_field( (string) $cat_name ) );
                if ( $term_id > 0 ) { $category_term_ids[] = (int) $term_id; }
            }
        } elseif ( ! empty( $product_data['category'] ) ) {
            $term_id = self::find_existing_category( sanitize_text_field( (string) $product_data['category'] ) );
            if ( $term_id > 0 ) $category_term_ids[] = (int) $term_id;
        }

        $media_id = absint( $media_id );
        if ( $media_id && ( get_post_type( $media_id ) !== 'attachment' || ! wp_attachment_is_image( $media_id ) ) ) {
            return new WP_Error( 'woo_ai_invalid_image', 'معرّف صورة المنتج غير صالح.' );
        }

        $sku = isset( $product_data['sku'] ) && is_scalar( $product_data['sku'] ) ? sanitize_text_field( (string) $product_data['sku'] ) : '';
        if ( $sku !== '' && wc_get_product_id_by_sku( $sku ) ) {
            return new WP_Error( 'woo_ai_duplicate_sku', 'رمز SKU مستخدم بالفعل: ' . $sku );
        }

        $product = ( $type === 'variable' ) ? new WC_Product_Variable() : new WC_Product_Simple();
        $product->set_name( $name );
        $product->set_description( isset( $product_data['description'] ) ? wp_kses_post( (string) $product_data['description'] ) : '' );
        $product->set_status( $status );
        if ( $sku !== '' ) $product->set_sku( $sku );
        if ( $media_id ) $product->set_image_id( $media_id );

        if ( $type === 'simple' ) {
            $product->set_regular_price( $price );
            $product->set_stock_status( 'instock' );
        } else {
            $wc_attributes = array();
            $position = 0;
            foreach ( $attribute_specs as $taxonomy => $spec ) {
                $attribute = new WC_Product_Attribute();
                $attribute->set_id( (int) $spec['attribute_id'] );
                $attribute->set_name( $taxonomy );
                $attribute->set_options( array_map( 'intval', wp_list_pluck( $spec['terms'], 'term_id' ) ) );
                $attribute->set_position( $position++ );
                $attribute->set_visible( true );
                $attribute->set_variation( true );
                $wc_attributes[] = $attribute;
            }
            $product->set_attributes( $wc_attributes );
        }

        $product_id = 0;
        try {
            $product_id = (int) $product->save();
            if ( $product_id < 1 ) {
                return new WP_Error( 'woo_ai_product_save_failed', 'فشل حفظ المنتج.' );
            }

            if ( ! empty( $category_term_ids ) ) {
                wp_set_object_terms( $product_id, $category_term_ids, 'product_cat', false );
            }

            if ( $type === 'variable' ) {
                foreach ( $combinations as $combination ) {
                    $variation = new WC_Product_Variation();
                    $variation->set_parent_id( $product_id );
                    $variation->set_attributes( $combination );
                    $variation->set_regular_price( $price );
                    $variation->set_status( $status );
                    $variation->set_stock_status( 'instock' );
                    $variation_id = (int) $variation->save();
                    if ( $variation_id < 1 ) {
                        throw new RuntimeException( 'فشل حفظ أحد تنويعات المنتج.' );
                    }
                }
                WC_Product_Variable::sync( $product_id );
            }
        } catch ( Throwable $exception ) {
            if ( $product_id > 0 ) wp_delete_post( $product_id, true );
            return new WP_Error( 'woo_ai_product_creation_failed', 'تعذر إكمال إنشاء المنتج: ' . $exception->getMessage() );
        }

        return $product_id;
    }

    /** دالة البحث الذكية عن التصنيفات (تتجاهل الهمزات والتشكيل) */
    private static function find_existing_category( $name ) {
        $name = trim( (string) $name );
        if ( $name === '' ) return 0;

        // 1. المحاولة العادية
        $term = term_exists( $name, 'product_cat' );
        if ( $term ) return is_array( $term ) ? absint( $term['term_id'] ) : absint( $term );

        // 2. البحث المباشر بالاسم
        $term_obj = get_term_by( 'name', $name, 'product_cat' );
        if ( $term_obj ) return (int) $term_obj->term_id;

        // 3. البحث الذكي (تطبيع الحروف العربية)
        $normalize = function( $str ) {
            $str = preg_replace( '/[\x{064B}-\x{065F}\x{0670}]/u', '', $str ); // إزالة التشكيل
            $str = str_replace( array( 'أ', 'إ', 'آ' ), 'ا', $str ); // توحيد الألف
            $str = str_replace( 'ة', 'ه', $str ); // توحيد التاء المربوطة
            $str = str_replace( 'ى', 'ي', $str ); // توحيد الألف المقصورة
            $str = preg_replace( '/\s+/u', ' ', trim( $str ) ); // إزالة المسافات الزائدة
            return function_exists( 'mb_strtolower' ) ? mb_strtolower( $str, 'UTF-8' ) : strtolower( $str );
        };

        $needle = $normalize( $name );
        $all_cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
        
        if ( ! is_wp_error( $all_cats ) && ! empty( $all_cats ) ) {
            foreach ( $all_cats as $cat ) {
                $cat_name = $normalize( $cat->name );
                if ( $cat_name === $needle ) {
                    return (int) $cat->term_id;
                }
            }
        }
        return 0;
    }

    private static function prepare_attributes( $attributes ) {
        // ... (نفس الكود القديم)
        if ( ! function_exists( 'wc_create_attribute' ) ) return new WP_Error( 'woo_ai_attribute_api_missing', 'API السمات غير متوفر.' );
        $prepared = array();
        foreach ( $attributes as $item ) {
            if ( ! is_array( $item ) || empty( $item['name'] ) || empty( $item['values'] ) ) continue;
            $label = sanitize_text_field( $item['name'] );
            $slug = sanitize_title( $label );
            if ( $slug === '' ) $slug = 'attr-' . substr( md5( $label ), 0, 10 );
            
            $taxonomy = wc_attribute_taxonomy_name( $slug );
            $attribute_id = (int) wc_attribute_taxonomy_id_by_name( $slug );
            
            if ( ! $attribute_id ) {
                $created = wc_create_attribute( array( 'name' => $label, 'slug' => $slug, 'type' => 'select', 'order_by' => 'menu_order', 'has_archives' => false ) );
                if ( is_wp_error( $created ) ) {
                    $attribute_id = (int) wc_attribute_taxonomy_id_by_name( $slug );
                } else {
                    $attribute_id = (int) $created;
                }
            }
            if ( ! taxonomy_exists( $taxonomy ) ) {
                register_taxonomy( $taxonomy, array( 'product' ), array( 'hierarchical' => false, 'show_ui' => false, 'public' => false ) );
            }
            $terms = array();
            foreach ( $item['values'] as $raw_value ) {
                $value = sanitize_text_field( trim( $raw_value ) );
                if ( $value === '' ) continue;
                $term_slug = sanitize_title( $value );
                $term = term_exists( $term_slug, $taxonomy );
                if ( ! $term ) $term = wp_insert_term( $value, $taxonomy, array( 'slug' => $term_slug ) );
                if ( is_wp_error( $term ) ) $term = term_exists( $term_slug, $taxonomy );
                if ( $term && ! is_wp_error( $term ) ) {
                    $term_id = is_array( $term ) ? absint( $term['term_id'] ) : absint( $term );
                    $term_obj = get_term( $term_id, $taxonomy );
                    if ( $term_obj && ! is_wp_error( $term_obj ) ) $terms[ $term_obj->slug ] = $term_obj;
                }
            }
            if ( ! empty( $terms ) ) {
                $prepared[ $taxonomy ] = array( 'attribute_id' => $attribute_id, 'label' => $label, 'terms' => $terms );
            }
        }
        return $prepared;
    }

    private static function normalize_price( $price ) {
        if ( ! is_scalar( $price ) ) return '0.00';
        $price = preg_replace( '/[^0-9,.\-]/u', '', (string) $price );
        if ( strpos( $price, ',' ) !== false && strpos( $price, '.' ) !== false ) {
            if ( strrpos( $price, ',' ) > strrpos( $price, '.' ) ) {
                $price = str_replace( '.', '', $price ); $price = str_replace( ',', '.', $price );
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
}
