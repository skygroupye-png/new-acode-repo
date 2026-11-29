<?php
defined( 'ABSPATH' ) || exit;

// إضافة قائمة فرعية تحت WooCommerce → المنتجات
add_action( 'admin_menu', function() {
    add_submenu_page(
        'edit.php?post_type=product',
        '🧠 الناشر الذكي بالذكاء الاصطناعي',
        '🧠 الناشر الذكي (AI)',
        'manage_options',
        'woo-ai-vision-publisher',
        'woo_ai_vision_render_admin_settings',
        99
    );
}, 99 );
