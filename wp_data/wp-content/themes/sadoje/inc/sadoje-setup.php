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

  // Override the additional variation images script on the product page to fix the infinite loop issue. This is being used in the parent template in themes/cartify/woocommerce/single-product/additional-variation-images.php l.10
  if (is_product()) {
    wp_deregister_script('agni-additional-variation-images');
    wp_enqueue_script(
        'agni-additional-variation-images',
        get_stylesheet_directory_uri() . '/assets/js/agni-additional-variation-images/agni-additional-variation-images.js',
        ['jquery'],
        '1.0.1',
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


/*
  * Add a custom message after the price on the product page.
  * This is being used in the parent template in themes/cartify/woocommerce/single-product/price.php l.10
  *
  * The 'woocommerce_get_price_html' filter is applied to the HTML output of the product price, allowing us to modify it before it's displayed on the product page.
  * 
  * The flow is:
  * 
  *   WooCommerce generates the price HTML for a product
  *   Applies the 'woocommerce_get_price_html' filter to that HTML
  *   Outputs the modified HTML on the product page
  * 
  * So this function adds a custom message right after the price.
  */
function custom_price_message( $price ) {
  global $post;
  $product_id = $post->ID;
  $textafter = ' (precio según cantidad seleccionada)'; //content to be added
  return  $price . $textafter .'<span class="textafter">' . '</span>'; 
}
//add_filter( 'woocommerce_get_price_html', 'custom_price_message' );


/*
  * Add a custom message to the availability text on the product page when the product is out of stock.
  * This is being used in the parent template in themes/cartify/woocommerce/single-product/stock.php l.10
  *
  * The 'woocommerce_get_availability' filter is applied to the availability information of a product, allowing us to modify it before it's displayed on the product page.
  * 
  * The flow is:
  * 
  *   WooCommerce checks the stock status of a product
  *   Applies the 'woocommerce_get_availability' filter to the availability information
  *   Outputs the modified availability text on the product page
  * 
  * So this function replaces the default "Out of Stock" message with a custom message that includes a link for customers to inquire about restock dates.
  */
function availability_filter_func($availability)
{
  $availability['availability'] = str_ireplace(
    'Agotado', 
    '<a href="mailto:info@ebacca.com?Subject=Consulta%20de%20llegada%20de%20stock">Agotado · Haz CLIC AQUÍ para conocer la fecha prevista de stock.</a>', $availability['availability']
  );
  return $availability;
}
add_filter('woocommerce_get_availability', 'availability_filter_func');


/** Create a new shortcode for the registration form: [wc_reg_form_ped]
  * This is being used in the parent template in themes/cartify/woocommerce/myaccount/form-login.php l.10
  *
  * The 'wc_reg_form_ped' shortcode can be used to display the WooCommerce registration form on any page or post. 
  * The function generates the HTML for the registration form, which is based on the default WooCommerce registration form template.
  * 
  * The flow is:
  * 
  *   User adds the [wc_reg_form_ped] shortcode to a page or post
  *   When that page is rendered, WordPress processes the shortcode and calls the ped_separate_registration_form() function
  *   The function generates the registration form HTML and returns it
  *   The form is displayed on the page where the shortcode was placed
  * 
  * This allows us to have a separate registration form that can be placed anywhere on the site, independent of the default WooCommerce login/registration page.
  */ 
function ped_separate_registration_form() {
   if ( is_admin() ) return;
   if ( is_user_logged_in() ) return;
   ob_start();
   
   // NOTE: THE FOLLOWING <FORM></FORM> IS COPIED FROM woocommerce\templates\myaccount\form-login.php
   // IF WOOCOMMERCE RELEASES AN UPDATE TO THAT TEMPLATE, YOU MUST CHANGE THIS ACCORDINGLY
    
   ?>
 
      <form method="post" class="woocommerce-form woocommerce-form-register register" <?php do_action( 'woocommerce_register_form_tag' ); ?> >
 
         <?php do_action( 'woocommerce_register_form_start' ); ?>
 
         <?php if ( 'no' === get_option( 'woocommerce_registration_generate_username' ) ) : ?>
 
            <p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
               <label for="reg_username"><?php esc_html_e( 'Username', 'woocommerce' ); ?>&nbsp;<span class="required">*</span></label>
               <input type="text" class="woocommerce-Input woocommerce-Input--text input-text" name="username" id="reg_username" autocomplete="username" value="<?php echo ( ! empty( $_POST['username'] ) ) ? esc_attr( wp_unslash( $_POST['username'] ) ) : ''; ?>" /><?php // @codingStandardsIgnoreLine ?>
            </p>
 
         <?php endif; ?>
 
         <p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
            <label for="reg_email"><?php esc_html_e( 'Email address', 'woocommerce' ); ?>&nbsp;<span class="required">*</span></label>
            <input type="email" class="woocommerce-Input woocommerce-Input--text input-text" name="email" id="reg_email" autocomplete="email" value="<?php echo ( ! empty( $_POST['email'] ) ) ? esc_attr( wp_unslash( $_POST['email'] ) ) : ''; ?>" /><?php // @codingStandardsIgnoreLine ?>
         </p>
 
         <?php if ( 'no' === get_option( 'woocommerce_registration_generate_password' ) ) : ?>
 
            <p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
               <label for="reg_password"><?php esc_html_e( 'Password', 'woocommerce' ); ?>&nbsp;<span class="required">*</span></label>
               <input type="password" class="woocommerce-Input woocommerce-Input--text input-text" name="password" id="reg_password" autocomplete="new-password" />
            </p>
 
         <?php else : ?>
 
            <p><?php esc_html_e( 'A password will be sent to your email address.', 'woocommerce' ); ?></p>
 
         <?php endif; ?>
 
         <?php do_action( 'woocommerce_register_form' ); ?>
 
         <p class="woocommerce-FormRow form-row">
            <?php wp_nonce_field( 'woocommerce-register', 'woocommerce-register-nonce' ); ?>
            <button type="submit" class="woocommerce-Button button" name="register" value="<?php esc_attr_e( 'Register', 'woocommerce' ); ?>"><?php esc_html_e( 'Register', 'woocommerce' ); ?></button>
         </p>
 
         <?php do_action( 'woocommerce_register_form_end' ); ?>
 
      </form>
 
    
   <?php
     
   return ob_get_clean();
}
add_shortcode( 'wc_reg_form_ped', 'ped_separate_registration_form' );


/**
 * Fix Cartify infinite variation loop
 * 
 * Root cause: agni-builder's scripts.js runs agni_builder_frontend_products_ajax_pagination
 * on product pages, which calls wc_variation_form() in its Ajax success callback,
 * re-initializing the variation form and creating an infinite loop.
 * This script is only needed on shop/archive pages, not product pages.
 */
add_action('wp_enqueue_scripts', function() {
  if (is_product()) {
    //error_log('Dequeueing agni-builder-frontend-scripts on product page to fix infinite variation loop');
    wp_dequeue_script('agni-builder-frontend-scripts');
    wp_deregister_script('agni-builder-frontend-scripts');
  }
}, 999);

// Also remove duplicate variation forms on product pages
add_action('wp_footer', function() {
  if (is_product()) { ?>
<script>
  jQuery(document).ready(function($) {
    console.log('Fix Cartify infinite variation loop');
    $('form.variations_form').each(function() {
      if ($(this).parent().hasClass('agni-add-to-cart')) {
        $(this).off('found_variation show_variation');
        $(this).removeClass('variations_form');
      }
    });
  });
</script>
  <?php }
}, 999);


/**
 * Prefill the CF7 "muestrario" form with WooCommerce customer data.
 */
add_filter( 'wpcf7_form_tag', function ( $tag ) {

  if ( is_admin() || ! is_user_logged_in() || ! class_exists( 'WC_Customer' ) ) {
      return $tag;
  }

  $form = wpcf7_get_current_contact_form();
  if ( ! $form || 1869 !== (int) $form->id() ) { // form ID
      return $tag;
  }

  static $data = null;

  if ( null === $data ) {
      $user_id  = get_current_user_id();
      $customer = new WC_Customer( $user_id );

      $countries = array(
          'ES' => 'España',
          'PT' => 'Portugal',
          'FR' => 'Francia',
          'IT' => 'Italia',
          'GB' => 'Reino Unido',
      );

      $country_label = function ( $code ) use ( $countries ) {
          if ( '' === $code ) {
              return '';
          }
          return $countries[ $code ] ?? 'Otro';
      };

      // WooCommerce stores state codes (e.g. "PO"); convert to the name ("Pontevedra").
      $state_name = function ( $country, $state ) {
          $states = WC()->countries->get_states( $country );
          return $states[ $state ] ?? $state;
      };

      $name = trim( $customer->get_billing_first_name() . ' ' . $customer->get_billing_last_name() );

      $data = array(
          'your-name'         => $name ?: $customer->get_display_name(),
          'your-email'        => $customer->get_billing_email() ?: $customer->get_email(),
          'your-phone'        => $customer->get_billing_phone(),
          'your-company'      => $customer->get_billing_company(),
          'your-company-cif'  => get_user_meta( $user_id, 'afreg_additional_1249', true ),

          'billing-address1'  => $customer->get_billing_address_1(),
          'billing-address2'  => $customer->get_billing_address_2(),
          'billing-city'      => $customer->get_billing_city(),
          'billing-county'    => $state_name( $customer->get_billing_country(), $customer->get_billing_state() ),
          'billing-postcode'  => $customer->get_billing_postcode(),
          'billing-country'   => $country_label( $customer->get_billing_country() ),

          'shipping-address1' => $customer->get_shipping_address_1(),
          'shipping-address2' => $customer->get_shipping_address_2(),
          'shipping-city'     => $customer->get_shipping_city(),
          'shipping-county'   => $state_name( $customer->get_shipping_country(), $customer->get_shipping_state() ),
          'shipping-postcode' => $customer->get_shipping_postcode(),
          'shipping-country'  => $country_label( $customer->get_shipping_country() ),
      );
  }

  $name = $tag['name'] ?? '';
  if ( empty( $data[ $name ] ) ) {
      return $tag;
  }

  if ( 'select' === $tag['basetype'] ) {
      // Selects are preselected via a 1-based "default:N" option.
      $index = array_search( $data[ $name ], $tag['values'], true );
      if ( false !== $index ) {
          $tag['options'][] = 'default:' . ( $index + 1 );
      }
  } else {
      $tag['values'] = array( $data[ $name ] );
  }

  return $tag;
} );

/**
 * Keep the duplicated CIF/NIF user metas in sync.
 */
function ebacca_sync_cif_meta( $meta_id, $user_id, $meta_key, $meta_value ) {
  static $syncing = false;
  static $winner  = array(); // first new value seen per user in this request

  $keys = array( 'afreg_additional_1249', 'billing_nif', '_wc_billing/apg/nif' );

  if ( $syncing || ! in_array( $meta_key, $keys, true ) ) {
      return;
  }

  if ( ! isset( $winner[ $user_id ] ) ) {
      if ( ! is_string( $meta_value ) || '' === trim( $meta_value ) ) {
          return; // never let an empty value wipe the others
      }
      $winner[ $user_id ] = $meta_value;
  }

  $syncing = true;
  foreach ( $keys as $key ) {
      update_user_meta( $user_id, $key, wp_slash( $winner[ $user_id ] ) );
  }
  $syncing = false;
}
add_action( 'updated_user_meta', 'ebacca_sync_cif_meta', 10, 4 );
add_action( 'added_user_meta', 'ebacca_sync_cif_meta', 10, 4 );


/**
 * Add a registration link to the WooCommerce login form.
 *
 * Registration is handled through a custom Gravity Forms
 * page instead of the default WooCommerce registration.
 */
add_action( 'woocommerce_login_form_end', 'sadoje_login_registration_link' );

function sadoje_login_registration_link() {
    ?>
    <p class="woocommerce-login-register-link">
        <?php esc_html_e( 'Don\'t have an account yet?', 'sadoje' ); ?>
        <a href="<?php echo esc_url( home_url( '/registro/' ) ); ?>">
            <?php esc_html_e( 'Register here.', 'sadoje' ); ?>
        </a>
    </p>
    <?php
}

/**
 * Display only the actual unit price in the Cartify floating cart.
 *
 * Removes the minimum quantity-discount price displayed by
 * YITH Dynamic Pricing and shows the price currently applied
 * to the cart item.
 */
add_filter( 'woocommerce_cart_item_price', 'sadoje_sidecart_actual_price', 999, 3 );

function sadoje_sidecart_actual_price( $price_html, $cart_item, $cart_item_key ) {

    // Only modify the Cartify floating cart.
    if ( ! doing_action( 'agni_ajax_sidecart_contents' ) ) {
        return $price_html;
    }

    if ( empty( $cart_item['data'] ) ) {
        return $price_html;
    }

    $product = $cart_item['data'];

    // Use the price currently applied to this cart item.
    return WC()->cart->get_product_price( $product );
}