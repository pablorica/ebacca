## Cartify Product Page Loop Bug + YWDPD Gallery Loop Bug — Fix Report

### Symptoms
- Product gallery repeatedly reloading on product pages when selecting a variation
- Page elements (image gallery, price) flickering/refreshing in an infinite loop
- Browser freezing or becoming sluggish on product pages
- Variation description not updating when switching variations

### Root Cause
Cartify was rendering **three instances of `form.variations_form`** on every product page:

- **Form 0** — the main product form (correct, should handle all events)
- **Form 1** — a duplicate inside `product-thumbnail` (Cartify's quick-add feature)
- **Form 2** — a duplicate inside `product-buttons` (Cartify's sticky bar)

All three forms were initializing WooCommerce's variation event handlers (`found_variation`, `show_variation`) simultaneously. This meant every variation change fired all handlers 3× simultaneously, each triggering an Ajax gallery reload, each reload re-triggering the others, creating an infinite loop.

The YITH WooCommerce Dynamic Pricing and Discounts (YWDPD) plugin amplified the problem by also listening to `found_variation` and updating prices, adding more re-triggers to the chain. However YWDPD was **not the root cause** — the same plugin works correctly with other themes like Twenty Twenty-Five and OceanWP, which don't render duplicate variation forms.

### Debugging Process
1. Identified infinite `setTimeout` loop via console interception
2. Traced loop to `wc_maybe_trigger_slide_position_reset` firing repeatedly
3. Confirmed `found_variation` firing 35+ times per single variation change
4. Ruled out multiple jQuery instances
5. Identified YWDPD as an amplifier but not root cause by switching themes
6. Found 3 duplicate variation forms in the DOM via `jQuery('form.variations_form').length`
7. Confirmed Forms 1 and 2 were inside `agni-add-to-cart` containers (Cartify's quick-add feature)

### Fix Applied
Added the following to the **child theme's `functions.php`**, which removes WooCommerce variation event handlers from the duplicate forms while leaving the main product form fully functional:


**Version 1**

```php
add_action('wp_footer', function() {
    if (is_product()) { ?>
        <script>
        jQuery(document).ready(function($) {
            // Remove duplicate variation forms that shouldn't
            // be triggering gallery/description updates
            $('form.variations_form').each(function() {
                var $parent = $(this).parent();
                if ($parent.hasClass('agni-add-to-cart')) {
                    // Unbind WooCommerce variation handlers from duplicate forms
                    $(this).off('found_variation show_variation');
                    // Stop them from initializing wc_variation_form
                    $(this).removeClass('variations_form');
                }
            });
        });
        </script>
    <?php }
}, 999);
```

**Version 2**

```php
/**
 * Fix Cartify infinite variation loop
 *
 * Root cause: agni_builder_frontend_products_ajax_pagination re-initializes
 * wc_variation_form on product pages, which is only meant for shop listings.
 */
add_action('wp_footer', function() {
  if (is_product()) { 
  //error_log('Fix Cartify infinite variation loop')?>
<script>
  (function($) {
    // FIX 1: Remove duplicate variation forms inside agni-add-to-cart
    // containers that incorrectly fire gallery/description updates
    $(document).ready(function() {
      console.log('Removing duplicate variation forms inside agni-add-to-cart containers');
      $('form.variations_form').each(function() {
        if ($(this).parent().hasClass('agni-add-to-cart')) {
          $(this).off('found_variation show_variation');
          $(this).removeClass('variations_form');
        }
      });

      // FIX 2: Kill agni_builder_frontend_products_ajax_pagination
      // entirely on product pages — it's a shop listing feature
      // that should never run here
      if ($.agni_builder_frontend_products_ajax_pagination) {
        $.agni_builder_frontend_products_ajax_pagination = function() {
          return; // no-op on product pages
        };
      }
    });

  })(jQuery);
</script>
<?php }
}, 999);
```

### Remaining Issue
Occasional minor looping still occurs rarely. This is likely due to a race condition between Cartify's `agni-additional-variation-images.js` Ajax call and the `product_gallery_slider` reinitialization firing a stray `resize` event. Monitor in production — if it becomes consistent, the next step would be adding a guard flag inside `agni-additional-variation-images.js` via a child theme override.


Add file:

`wp_data/wp-content/themes/sadoje/assets/js/agni-additional-variation-images/agni-additional-variation-images.js`

Load script:

`wp_data/wp-content/themes/sadoje/inc/sadoje-setup.php`

```php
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
````

### Environment
- **Theme:** Cartify by AgniHD (v4)
- **Plugin involved:** YITH WooCommerce Dynamic Pricing and Discounts (YWDPD)
- **WooCommerce:** active
- **Fix location:** Child theme `functions.php`

### Recommendation
Report this bug to the Cartify/AgniHD support team on ThemeForest with this report — three `variations_form` instances on a single product page is a Cartify bug that will affect any site using variation-aware plugins alongside their quick-add feature.

