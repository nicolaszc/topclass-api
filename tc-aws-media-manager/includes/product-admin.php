<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Renames WooCommerce `product` labels to the unified platform terminology.
 */
function mp_media_rename_product_post_type($args, $post_type) {
    if ($post_type !== 'product') {
        return $args;
    }

    if (!isset($args['labels']) || !is_array($args['labels'])) {
        $args['labels'] = array();
    }

    $args['labels']['name']          = 'Contenidos & Servicios';
    $args['labels']['singular_name'] = 'Contenido & Servicio';
    $args['labels']['menu_name']     = 'Contenidos & Servicios';
    $args['labels']['all_items']     = 'Todos los Contenidos & Servicios';
    $args['labels']['add_new_item']  = 'Nuevo Contenido o Servicio';
    $args['labels']['edit_item']     = 'Editar Contenido o Servicio';

    return $args;
}
add_filter('register_post_type_args', 'mp_media_rename_product_post_type', 10, 2);

/**
 * Resolves whether the current admin screen is a WooCommerce product edit screen.
 */
function mp_media_is_product_edit_screen() {
    if (!is_admin()) {
        return false;
    }

    global $pagenow, $post;
    if ($pagenow !== 'post.php' && $pagenow !== 'post-new.php') {
        return false;
    }

    if ($post instanceof WP_Post && $post->post_type === 'product') {
        return true;
    }

    if ($pagenow === 'post-new.php') {
        $type = isset($_GET['post_type']) ? sanitize_key((string) $_GET['post_type']) : '';
        return $type === 'product';
    }

    if ($pagenow === 'post.php') {
        $post_id = isset($_GET['post']) ? absint($_GET['post']) : 0;
        return $post_id > 0 && get_post_type($post_id) === 'product';
    }

    return false;
}

/**
 * Returns true when editing an auto-synced managed service product (not a content item).
 */
function mp_media_is_editing_managed_service_product() {
    global $post;
    $post_id = 0;

    if ($post instanceof WP_Post && $post->post_type === 'product') {
        $post_id = (int) $post->ID;
    } elseif (isset($_GET['post'])) {
        $post_id = absint($_GET['post']);
    }

    if ($post_id < 1) {
        return false;
    }

    return get_post_meta($post_id, '_mp_managed_service_product', true) === '1';
}

/**
 * Removes unused metaboxes from the product editor so publishing stays fast and clean.
 */
function mp_media_cleanup_product_metaboxes() {
    if (!mp_media_is_product_edit_screen() || mp_media_is_editing_managed_service_product()) {
        return;
    }

    remove_meta_box('woocommerce-product-images', 'product', 'side');
    remove_meta_box('tagsdiv-product_tag', 'product', 'side');
    remove_meta_box('commentsdiv', 'product', 'normal');
    remove_meta_box('postcustom', 'product', 'normal');

    if (!current_user_can('manage_options')) {
        remove_meta_box('slugdiv', 'product', 'normal');
        remove_meta_box('authordiv', 'product', 'normal');
    }
}
add_action('do_meta_boxes', 'mp_media_cleanup_product_metaboxes', 20);

/**
 * Injects clean CSS rules to hide unused WooCommerce clutter on content products
 * and provide mobile-friendly vendor profile layout rules.
 */
function mp_media_render_product_admin_css() {
    $is_content_product = mp_media_is_product_edit_screen() && !mp_media_is_editing_managed_service_product();
    ?>
    <style type="text/css">
        <?php if ($is_content_product) : ?>
        /* Streamlined content product publishing UI */
        #woocommerce-product-data .product_data_tabs,
        #woocommerce-product-data #wcpv-product-vendor-tax-general-settings,
        #woocommerce-product-data .show_if_booking,
        #woocommerce-product-data .postbox-header .type_box,
        #woocommerce-product-data ._download_limit_field,
        #woocommerce-product-data ._download_expiry_field,
        .form-field._wcpv_product_commission_field,
        .woocommerce-admin-page #wp-excerpt-media-buttons,
        .woocommerce-admin-page #product_cat-adder,
        .woocommerce-admin-page #product_cat-tabs,
        #product-type,
        label[for="_virtual"],
        .woocommerce-product-type-tip,
        #channel_visibility,
        #product_branddiv,
        .wp-editor-tabs,
        .wp-media-buttons,
        .post-type-product #general_product_data .show_if_downloadable .delete,
        .post-type-product #general_product_data .downloadable_files tfoot,
        .post-type-product #general_product_data .downloadable_files .woocommerce-help-tip {
            display: none !important;
        }

        #woocommerce-product-data .show_if_downloadable,
        #postimagediv {
            display: block !important;
        }

        #woocommerce-product-data .pricing {
            border: none !important;
        }

        .woocommerce-admin-page #product_cat-all {
            border: none !important;
            padding: 0 !important;
        }

        .post-type-product #general_product_data .show_if_downloadable .sort {
            background-color: transparent;
            pointer-events: none;
            padding: 0 !important;
            width: 0;
        }

        .post-type-product #general_product_data .show_if_downloadable .sort::before {
            content: '';
            width: 0;
        }

        .post-type-product #general_product_data .show_if_downloadable .ui-sortable tr {
            display: none;
        }

        .post-type-product #general_product_data .show_if_downloadable .ui-sortable tr:first-child {
            display: table-row;
        }

        .mp-s3-mode-box {
            padding: 12px 15px;
            margin: 0 0 15px;
            max-width: 460px;
            border: 1px solid #dcdcde;
            border-radius: 6px;
            background: #f6f7f7;
            text-align: left;
        }

        .mp-s3-mode-box legend {
            font-weight: 600;
            font-size: 13px;
            color: #1d2327;
            padding: 0 6px;
        }

        .mp-s3-mode-box label {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 4px 0;
            cursor: pointer;
            font-size: 13px;
            float: none !important;
            width: auto !important;
        }
        <?php endif; ?>

        /* Clean vendor admin chrome & mobile responsiveness */
        .vendor #wpfooter {
            display: block !important;
            opacity: 1 !important;
            padding: 0;
            margin: 0;
        }

        .vendor #wpfooter strong {
            font-weight: 400;
            margin: 0 1rem;
            text-align: center;
            display: block;
        }

        form#your-profile tr.url-wrap,
        form#your-profile tr.user-facebook-wrap,
        form#your-profile tr.user-skype-wrap,
        form#your-profile tr.user-twitter-wrap,
        form#your-profile tr.user-youtube-wrap,
        form#your-profile tr.user-linkedin-wrap,
        form#your-profile tr.user-googleplus-wrap,
        form#your-profile tr.user-pinterest-wrap,
        form#your-profile tr.user-instagram-wrap,
        form#your-profile tr.user-github-wrap,
        form#your-profile tr.acf-hidden {
            display: none !important;
        }

        @media (max-width: 782px) {
            body.vendor {
                overflow-x: hidden;
                max-width: 100vw;
            }
            .vendor #wpadminbar {
                position: fixed;
                width: 100vw;
                top: 0 !important;
            }
            .vendor .wrap h1 {
                font-weight: 600;
            }
            .vendor form#your-profile .form-table {
                margin-top: 0;
            }
            .vendor form#your-profile .submit {
                position: fixed;
                bottom: .25rem;
                right: 0;
                z-index: 9;
                background: #fff;
                padding: .5rem 0 .5rem .5rem;
                border-radius: .375rem 0 0 .375rem;
                box-shadow: 0 2px 6px rgba(0, 0, 0, .25);
            }
            .vendor form#your-profile tr {
                display: block !important;
                width: 100% !important;
            }
            .vendor .form-table > tbody > .acf-field > .acf-label,
            .vendor .form-table > tbody > .acf-field > .acf-input {
                padding-left: 0 !important;
                padding-right: 0 !important;
                padding-top: .25rem;
                width: auto;
            }
            .vendor .acf-tab-group li {
                margin: 0 .25em 0 0;
            }
            .vendor .acf-tab-group li a {
                padding: 5px 6px;
            }
        }
    </style>
    <?php
}
add_action('admin_head', 'mp_media_render_product_admin_css');

/**
 * Enhances the content product editor: auto-checks Virtual + Downloadable on new
 * items, ensures 1 file upload slot exists, renames headings, and mounts the
 * Público / Privado radio selector synced with `is_private_content=1`.
 */
function mp_media_render_product_admin_js() {
    if (!mp_media_is_product_edit_screen() || mp_media_is_editing_managed_service_product()) {
        return;
    }

    global $pagenow;
    $is_new = ($pagenow === 'post-new.php');
    ?>
    <script type="text/javascript">
    jQuery(function ($) {
        var isNew = <?php echo $is_new ? 'true' : 'false'; ?>;

        if (isNew) {
            var $virtual = $('#_virtual');
            var $downloadable = $('#_downloadable');
            if ($virtual.length && !$virtual.is(':checked')) {
                $virtual.prop('checked', true).trigger('change');
            }
            if ($downloadable.length && !$downloadable.is(':checked')) {
                $downloadable.prop('checked', true).trigger('change');
            }
        }

        // Cleaner Spanish labels for content publishing
        $('#postexcerpt h2, #postexcerpt-title').text('Descripción del Contenido');
        $('.downloadable_files label').first().text('Archivo del Contenido');

        // Ensure exactly 1 downloadable file row is ready immediately
        var $rows = $('.downloadable_files tbody tr');
        if (!$rows.length) {
            $('.downloadable_files tfoot .button.insert').trigger('click');
        }

        // Public / Private S3 routing selector synced with ?is_private_content=1
        window.mpMediaSetPrivateMode = function (mode) {
            var normalized = mode === 'public' ? 'public' : 'private';
            var url = new URL(window.location.href);
            if (normalized === 'private') {
                url.searchParams.set('is_private_content', '1');
            } else {
                url.searchParams.delete('is_private_content');
            }
            window.history.replaceState({}, '', url.toString());
        };

        var $container = $('#general_product_data .show_if_downloadable').first();
        if ($container.length && !$container.find('.mp-s3-mode-box').length) {
            var $selector = $(
                '<fieldset class="mp-s3-mode-box">' +
                    '<legend>Tipo de Contenido</legend>' +
                    '<label>' +
                        '<input type="radio" name="mp_s3_upload_mode" value="private" checked />' +
                        '<span style="color:#b32d2e;"><strong>Privado</strong> (Pagado — ruta segura S3)</span>' +
                    '</label>' +
                    '<label>' +
                        '<input type="radio" name="mp_s3_upload_mode" value="public" />' +
                        '<span><strong>Público</strong> (Gratuito — watermark público)</span>' +
                    '</label>' +
                '</fieldset>'
            );

            $selector.on('change', 'input[name="mp_s3_upload_mode"]', function () {
                window.mpMediaSetPrivateMode(this.value);
            });

            $container.prepend($selector);
            window.mpMediaSetPrivateMode('private');
        }
    });
    </script>
    <?php
}
add_action('admin_footer', 'mp_media_render_product_admin_js');
