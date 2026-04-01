<?php
/**
 * Basic setup for Sadoje template
 *
 * Adds the needed template hooks.
 * php version 7.4.1
 *
 * @package    Agni Framework
 * @subpackage Sadoje
 * @author     Pablo Rica <pablo@codigo.co.uk>
 * @license    MIT
 * @version    GIT: @1.0.0@
 * @link       link
 * @since      Sadoje 1.0
 */
// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;


function sdjthm_child_enqueue_scripts() {
  // Adding parent styles
  wp_enqueue_style(
      'agni-parent-style',
      get_template_directory_uri() . '/style.css',
      array(),
      wp_get_theme()->get('Version'),
  );

  // Adding rtl support
  if( is_rtl() ){
    wp_enqueue_style(
          'agni-parent-rtl-style',
          get_template_directory_uri() . '/rtl.css' ,
          array(),
          wp_get_theme()->get('Version'),
      );
  }

  // Adding child stylesheet
  wp_enqueue_style(
      'sadoje-style',
      get_stylesheet_directory_uri() . '/style.css',
      array(),
      wp_get_theme()->get('Version'),
  );

  wp_enqueue_style(
      'sadoje-style-general',
      get_stylesheet_directory_uri() . '/assets/css/style.css',
      array(),
      wp_get_theme()->get('Version'),
  );

  // JS + CSS for video modal (only on the homepage)
  if (is_front_page()) {
    wp_enqueue_style(
      'sd-video-modal',
      get_stylesheet_directory_uri() . '/assets/css/sd-video-modal.css',
      array(),
      '1.0'
    );
  
    wp_enqueue_script(
      'sd-video-modal',
      get_stylesheet_directory_uri() . '/assets/js/sd-video-modal.js',
      array(),
      '1.0',
      true
    );
  }


    //https://developer.woocommerce.com/docs/theming/theme-development/conditional-tags
      /*
    if (is_front_page()) {
        wp_enqueue_style(
            'sadoje-home-style',
            get_stylesheet_directory_uri() . '/assets/css/home.css',
            array(),
            wp_get_theme()->get('Version'),
        );
    }
    if (is_tax('product_cat')) {
        wp_enqueue_style(
            'sadoje-product-category-style',
            get_stylesheet_directory_uri() . '/assets/css/product_category.css',
            array(),
            wp_get_theme()->get('Version'),
        );
    }
    
    if (is_product()) {
        wp_enqueue_style(
            'sadoje-product-style',
            get_stylesheet_directory_uri() . '/assets/css/product.css',
            array(),
            wp_get_theme()->get('Version'),
        );
    }
    if(is_cart() || is_checkout()) {
      wp_enqueue_style(
        'sadoje-cart-style',
        get_stylesheet_directory_uri() . '/assets/css/cart.css',
        array(),
        wp_get_theme()->get('Version'),
      );
    }
      */
    


}
add_action( 'wp_enqueue_scripts', 'sdjthm_child_enqueue_scripts', 9 );

// Add custom editor styles
function sdjthm_gutenberg_editor_styles() {;

    wp_enqueue_style(
      'sadoje-editor-style',
      get_stylesheet_directory_uri() . '/assets/css/editor-style.css',
      array(),
      wp_get_theme()->get('Version'),
      'all'
    );
}
add_action( 'enqueue_block_editor_assets', 'sdjthm_gutenberg_editor_styles' );


// Add video modal to the footer (only on the homepage)
add_action('wp_footer', function () {
  if ( ! is_front_page() ) return;
  ?>
  <div id="sd-video-modal" class="sd-video-modal" aria-hidden="true">
    <div class="sd-video-modal__backdrop" data-sd-close></div>
    <div class="sd-video-modal__dialog" role="dialog" aria-modal="true" aria-label="Video">
      <button class="sd-video-modal__close" type="button" data-sd-close aria-label="Close">×</button>
      <div class="sd-video-modal__content"></div>
    </div>
  </div>
  <?php
});


// Override the thumbnail size for category archives to 'woocommerce_single' (which is 600x600) instead of the default 'woocommerce_thumbnail' (which is 300x300). 
// This is being used in wplugins/agni-builder/gutenberg-blocks/blocks/products-categories.php l.221
add_filter('subcategory_archive_thumbnail_size', function ($size) {
  return 'woocommerce_single'; // or 'full' 
}, 999);



// override the related products args to ensure that the number of products and columns are at least 1, preventing potential issues with zero or negative values. This is being used in parent template: themes/cartify/inc/product-layout/blocks/related.php l.36
add_filter('woocommerce_output_related_products_args', 'sdjthm_child_fix_related_products_args', 999);

function sdjthm_child_fix_related_products_args($args) {
    if (isset($args['posts_per_page'])) {
        $args['posts_per_page'] = max(1, (int) $args['posts_per_page']);
    }

    if (isset($args['columns'])) {
        $args['columns'] = max(1, (int) $args['columns']);
    }

    return $args;
}



/*
  * Show product documents only to logged in users.
  * This is being used in plugins/woocommerce-product-documents/includes/class-wc-product-documents.php l. 122
  *
  * This hook is defined inside the Product Documents plugin, 
  * typically in a class that builds the document sections before rendering them on the product page.
  * 
  * Conceptually, the flow is:
  * 
  *   Plugin gathers all documents for a product
  *   Groups them into sections
  *   Applies the filter
  *   Outputs the result
  * 
  * So this filter intercepts right before rendering
  */
add_filter( 'wc_product_documents_get_sections', 'my_show_documents_only_to_logged_in_users', 10, 3 );

function my_show_documents_only_to_logged_in_users( $sections, $collection, $include_empty ) {
	if ( ! is_user_logged_in() ) {
		return array();
	}

	return $sections;
}