<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Remove plugin options
delete_option( 'woocommerce_support_options' );

// Remove the public SSR transient
delete_transient( 'woocommerce_support_public_ssr' );

// Clear scheduled cron event (deactivation hook normally handles this,
// but cover it here too in case of direct uninstall without deactivation)
wp_clear_scheduled_hook( 'woocommerce_support_cleanup_event' );

// Remove the plugin's post meta from all attachments, but leave the
// attachments themselves in the Media Library
$woocommerce_support_attachment_ids = get_posts( array(
    'post_type'      => 'attachment',
    'post_status'    => 'inherit',
    'posts_per_page' => -1,
    'fields'         => 'ids',
    'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        array(
            'key'   => '_woocommerce_support_screenshot',
            'value' => '1',
        ),
    ),
) );

foreach ( $woocommerce_support_attachment_ids as $id ) {
    delete_post_meta( $id, '_woocommerce_support_screenshot' );
}
