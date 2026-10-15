<?php
/**
 * Sadoje overrides for Cartify theme functions.
 *
 * Overrides selected Cartify functions to provide
 * project-specific functionality while preserving
 * compatibility with the parent theme.
 *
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


/**
 * Override Cartify's header login panel.
 *
 * Changes the registration URL to the custom Gravity Forms
 * registration page (/registro/).
 *
 * Original function:
 * cartify/inc/header/header-builder-block-processor.php
 *
 * Review this function after Cartify theme updates.
 */
function cartify_header_myaccount_login_form(){

  $header_login_form = cartify_get_theme_option( 'agni_header_block_field_show_login_form', '' );

  $social_login_fb_show = cartify_get_theme_option( 'shop_settings_social_login_fb_show', '1' );
  $social_login_google_show = cartify_get_theme_option( 'shop_settings_social_login_google_show', '1' );


  if( $social_login_google_show == '1' && !is_user_logged_in() ){
      wp_enqueue_script( 'cartify_google_api' );
  }


  $myaccount_page_id = get_option( 'woocommerce_myaccount_page_id' );
  $checkout_page_id = get_option( 'woocommerce_checkout_page_id' );

  if( $header_login_form && !is_user_logged_in() && $myaccount_page_id != get_the_id() && $checkout_page_id != get_the_id() ){
      ?>
      <div class="site-header-login-panel">
          <div class="site-header-login-panel__overlay"></div>
          <div class="site-header-login-panel__container">
              <?php ?>
              <div class="site-header-login-panel__title">
                  <h3><?php echo esc_html__( 'Login/Register', 'cartify' ); ?></h3>
                  <span class="site-header-login-panel__close"><i class="lni lni-close"></i></span>
              </div>
              <?php ?>
              <div class="site-header-login-panel__contents">
                  <div class="site-header-login-panel__register">
                      <span><?php echo esc_html__('Don\'t have an account', 'cartify');?></span>
                      <a href="<?php echo esc_url( home_url( '/registro/' ) ); ?>" 
                        class="site-header-login-panel__register-btn btn btn-bold btn-block btn-lg btn-alt"
                      ><?php echo esc_html__( 'Register', 'cartify' ); ?> </a>
                  </div>
                  <div class="site-header-login-panel__login--form">
                      <?php do_action( 'agni_header_woocommerce_login_form' ); ?>
                  </div>
                  <div class="site-header-login-panel__login--social">
                      <?php if( $social_login_fb_show ){?>
                          <button id="login-btn-facbook" class="site-header-login-panel__login-btn--facbook btn btn-block btn-bold btn-lg"><?php echo esc_html__( 'Continue with Facebook', 'cartify'); ?></button>
                      <?php } ?>
                      <?php if( $social_login_google_show ){ ?>
                          <button id="login-btn-google" class="site-header-login-panel__login-btn--google btn btn-block btn-bold btn-lg"><?php echo esc_html__( 'Continue with Google', 'cartify'); ?></button>
                      <?php } ?>
                  </div>
              </div>
              <div class="site-header-login-panel__loader"><?php echo esc_html__( 'Loading', 'cartify' ); ?></div>
          </div>
      </div>
      <?php 
  }

}