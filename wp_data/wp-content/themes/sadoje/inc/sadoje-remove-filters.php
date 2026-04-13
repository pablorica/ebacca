<?php
/*
 * WP Filters Extras
 * Add 2 PHP functions for WP Filter API, it's allow to remove filter/action on hooks for specific cases with CLASS PHP.
 * 
 * Remove filters with method name only
 * remove_filters_with_method_name( $hook_name = '', $method_name = '', $priority = 0 );
 *
 * Remove filters with class and method name
 * remove_filters_for_anonymous_class( $hook_name = '', $class_name ='', $method_name = '', $priority = 0 );
 *
 * @see https://github.com/herewithme/wp-filters-extras/
*/

/**
 * Allow to remove method for an hook when, it's a class method used and class don't have global for instanciation !
 */
function remove_filters_with_method_name( $hook_name = '', $method_name = '', $priority = 0 ) {
	global $wp_filter;

	// Take only filters on right hook name and priority
	if ( ! isset( $wp_filter[ $hook_name ][ $priority ] ) 
        || ! is_array( $wp_filter[ $hook_name ][ $priority ] ) 
    ) {
		return false;
	}

	// Loop on filters registered
	foreach ( (array) $wp_filter[ $hook_name ][ $priority ] as $unique_id => $filter_array ) {

		// Test if filter is an array ! (always for class/method)
		if ( isset( $filter_array['function'] ) 
            && is_array( $filter_array['function'] ) 
        ) {
            
			// Test if object is a class and method is equal to param !
			if ( is_object( $filter_array['function'][0] ) 
                && get_class( $filter_array['function'][0] ) 
                && $filter_array['function'][1] == $method_name 
            ) {
				// Test for WordPress >= 4.7 WP_Hook class (https://make.wordpress.org/core/2016/09/08/wp_hook-next-generation-actions-and-filters/)

				if ( is_a( $wp_filter[ $hook_name ], 'WP_Hook' ) ) {
					unset( $wp_filter[ $hook_name ]->callbacks[ $priority ][ $unique_id ] );
				} else {
					unset( $wp_filter[ $hook_name ][ $priority ][ $unique_id ] );
				}
			}
		}

	}

	return false;
}

/**
 * Allow to remove method for an hook when, it's a class method used and class don't have variable, but you know the class name :)
 */
function remove_filters_for_anonymous_class( $hook_name = '', $class_name = '', $method_name = '', $priority = 0 ) {
	global $wp_filter;

	// Take only filters on right hook name and priority
	if ( ! isset( $wp_filter[ $hook_name ][ $priority ] ) || ! is_array( $wp_filter[ $hook_name ][ $priority ] ) ) {
		return false;
	}

	// Loop on filters registered
	foreach ( (array) $wp_filter[ $hook_name ][ $priority ] as $unique_id => $filter_array ) {
		// Test if filter is an array ! (always for class/method)
		if ( isset( $filter_array['function'] ) && is_array( $filter_array['function'] ) ) {
			// Test if object is a class, class and method is equal to param !
			if ( is_object( $filter_array['function'][0] ) && get_class( $filter_array['function'][0] ) && get_class( $filter_array['function'][0] ) == $class_name && $filter_array['function'][1] == $method_name ) {
				// Test for WordPress >= 4.7 WP_Hook class (https://make.wordpress.org/core/2016/09/08/wp_hook-next-generation-actions-and-filters/)
				if ( is_a( $wp_filter[ $hook_name ], 'WP_Hook' ) ) {
					unset( $wp_filter[ $hook_name ]->callbacks[ $priority ][ $unique_id ] );
				} else {
					unset( $wp_filter[ $hook_name ][ $priority ][ $unique_id ] );
				}
			}
		}

	}

	return false;
}



/*
add_action('init', function () {

  // Remove the block editor for the product post type
  remove_filter( 
    'use_block_editor_for_post_type', 
    'cartify_enable_block_editor_product', 
    10 
  );

}, 0); // Ensure this runs early enough to remove the action
*/


/**
 * Override Agni Builder Gutenberg palette (editor only).
 */
add_action( 'enqueue_block_editor_assets', function () {

  //Check if the script we want to modify is enqueued. This enqueued script is defined in plugins/agni-builder/gutenberg-blocks/class-blocks.php
  if ( ! wp_script_is( 'agni-builder-blocks-editor-script', 'enqueued' ) ) {
      return;
  }

  // The script is enqueued, so we can grab the already-localized data (WP stores it under the hood).
  // This is the data that the Agni plugin has localized for the editor, and it includes the palette we want to modify. 
  // If we read the plugin code, we can see that the data is stored in a var called `agni_builder_blocks` and it has a property `global_color_palette` which is an array of color objects. We want to modify the color of the "Accent" item in that palette.
  $data = wp_scripts()->get_data( 'agni-builder-blocks-editor-script', 'data' );
  if ( empty( $data ) ) {
      return;
  }

  //error_log('Original localized data: ' . print_r($data, true));

  // The data exists and the colur we want to modify  it's stored in `agni_builder_blocks.global_color_palette` with name "Accent" and color '#FCDFB0'. 
  // This JS snippet modifies that palette after the original script runs. This way we can override the color without needing to change the plugin code or remove filters.
  // We’ll append a small JS assignment AFTER the existing localized var.
  $js = <<<JS
(function () {
if (!window.agni_builder_blocks) return;
if (!Array.isArray(window.agni_builder_blocks.global_color_palette)) return;

//console.log('Original palette:', window.agni_builder_blocks.global_color_palette);
window.agni_builder_blocks.global_color_palette =
  window.agni_builder_blocks.global_color_palette.map(function (item) {
    if (item && item.name === 'Accent') {
      item.color = '#6ac6da';
    }
    if (item && item.name === 'Background Lighter') {
      item.color = '#c20e7b';
    }

    return item;
  });
})();
JS;

  // Attach our assignment after the script (this is key).
  wp_add_inline_script( 'agni-builder-blocks-editor-script', $js, 'after' );
  //When you attach the inline JS to your own handle, WordPress can print it elsewhere in the page, even if it’s “enqueued”, so the plugin may have already read/locked-in the palette by the time your override runs. 
  // By attaching it directly to agni-builder-blocks-editor-script with 'after', you guarantee:
  //   it prints immediately after the plugin’s script tag
  //   it runs at the right moment in the editor bootstrap

}, 1000 );

