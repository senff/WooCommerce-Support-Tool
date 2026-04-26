<?php
/**
 * Plugins primary file, in charge of including all other dependencies.
 *
 * @package WooCommerce Support
 *
 * @wordpress-plugin
 * Plugin Name: WooCommerce Support
 * Description: Proof of concept for support tool helper. 
 * Author: Senff
 * Version: 0.9
 * Author URI: https://www.senff.com/
 * Text Domain: woocommerce-support
 * License: GPLv3
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 *
 */

defined('ABSPATH') or die('INSERT COIN');


/* --- ADD THE .CSS AND .JS TO ADMIN AREA -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_styles')) {
    function woocommerce_support_styles() {
        wp_register_style('wooCommerceSupportStyle', plugins_url('/assets/css/woocommerce-support.css', __FILE__),'', '0.9' );
        wp_enqueue_style('wooCommerceSupportStyle');

        wp_register_script('woocommerce-support-library', plugin_dir_url( __FILE__ ) . 'assets/js/html2canvas.min.js', array( 'jquery' ), '0.9', true );
        wp_enqueue_script('woocommerce-support-library');

        wp_register_script('woocommerce-support-script', plugin_dir_url( __FILE__ ) . 'assets/js/woocommerce-support.js', array( 'jquery' ), '0.9', true );
        wp_enqueue_script('woocommerce-support-script');
        wp_localize_script( 'woocommerce-support-script', 'wooCommerceSupport', array(
            'creating'        => __( 'Creating screenshot...', 'woocommerce-support' ),
            'success'         => __( 'Success!', 'woocommerce-support' ),
            /* translators: %s is the screenshot ID number. */
            'screenshotSaved' => __( '<strong>Screenshot %s</strong> was saved in your Media Library and can be accessed directly at:', 'woocommerce-support' ),
            'close'           => __( 'CLOSE', 'woocommerce-support' ),
            'closeAndCopy'    => __( 'CLOSE & COPY URL', 'woocommerce-support' ),
            'screenshotPage'  => __( 'SCREENSHOT THIS PAGE', 'woocommerce-support' ),
            'saveFailed'      => __( 'Screenshot could not be saved.', 'woocommerce-support' ),
            'nonce'           => wp_create_nonce( 'woocommerce_support_nonce' ),
        ) );
    }
}
add_action('admin_enqueue_scripts', 'woocommerce_support_styles' );


/* --- ADD THE SCREENSHOT BUTTON TO THE TOOLBAR -------------------------------------------------------------- */

if (!function_exists('woocommerce_support_toolbar_button')) {
    function woocommerce_support_toolbar_button() {
        if ( !is_admin() || !current_user_can( 'manage_options' ) ) {
            return;
        }

        global $wp_admin_bar;

        $args = array(
            'id' => 'woocommerce-support-button',
            'title' => __( 'SCREENSHOT THIS PAGE', 'woocommerce-support' ),
            'href' => '#'
        );
        $wp_admin_bar->add_node($args);
    }
}
add_action('admin_bar_menu', 'woocommerce_support_toolbar_button', 999);



/* --- THE FUNCTION THAT CREATES A CANVAS AND SAVES IT AS AN IMAGE -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_save_canvas')) {

    function woocommerce_support_save_canvas() {

        check_ajax_referer( 'woocommerce_support_nonce', 'nonce' );

        if ( ! current_user_can( 'upload_files' ) ) {
            wp_die( esc_html__( 'You do not have permission to upload files.', 'woocommerce-support' ) );
        }

        if ( ! function_exists( 'request_filesystem_credentials' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        $credentials = request_filesystem_credentials( site_url() );

        if ( ! WP_Filesystem( $credentials ) ) {
            wp_die( esc_html(__( 'Could not initialize filesystem API', 'woocommerce-support' ) ) );
        }

        global $wp_filesystem;

        if ( isset( $_POST['image'] ) ) {

            $upload_dir     = wp_upload_dir();
            $upload_path    = $upload_dir['basedir'] . '/woocommerce-support';
            $upload_dir_url = $upload_dir['baseurl'] . '/woocommerce-support';

            if (!file_exists($upload_path)) {
                wp_mkdir_p($upload_path);
            }

            $image_data   = wp_unslash( $_POST['image'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitization is done via getimagesizefromstring() after decode
            $image_binary = base64_decode( str_replace( 'data:image/png;base64,', '', $image_data ) );

            if ( $image_binary === false ) {
                wp_die( esc_html__( 'Invalid image data.', 'woocommerce-support' ) );
            }

            $image_info = getimagesizefromstring( $image_binary );
            if ( $image_info === false || $image_info['mime'] !== 'image/png' ) {
                wp_die( esc_html__( 'Invalid image: data is not a valid PNG.', 'woocommerce-support' ) );
            }

            $timestamp = time();
            $img       = $timestamp . '.png';
            $file      = $upload_path . '/' . $img;
            $success   = $wp_filesystem->put_contents( $file, $image_binary, FS_CHMOD_FILE );
            if ( $success ) {
                $wp_filetype = wp_check_filetype( $img, null );
                $attachment = array(
                    'post_mime_type' => $wp_filetype['type'],
                    'post_title' => 'Screenshot '.$timestamp.' (by WooCommerce Support Plugin)',
                    'post_content' => '',
                    'post_status' => 'inherit'
                );
                $attachment_id = wp_insert_attachment( $attachment, $file );
                require_once( ABSPATH . 'wp-admin/includes/image.php' );
                $attachment_data = wp_generate_attachment_metadata( $attachment_id, $file );
                wp_update_attachment_metadata( $attachment_id, $attachment_data );
                add_post_meta( $attachment_id, '_woocommerce_support_screenshot', '1', true );
                echo esc_attr($upload_dir_url) . ',' . esc_attr($timestamp);  // Sending this to the JS function in screenshotThis()
            } else {
                esc_html_e('Failed to save image.','woocommerce-support');
            }
        }
        wp_die();
    }
}

add_action( 'wp_ajax_save_canvas', 'woocommerce_support_save_canvas' );


/* --- REGISTER SETTINGS -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_register_settings')) {
    function woocommerce_support_register_settings() {
        register_setting(
            'woocommerce_support_settings',
            'woocommerce_support_options',
            array( 'sanitize_callback' => 'woocommerce_support_sanitize_options' )
        );
    }
}
add_action( 'admin_init', 'woocommerce_support_register_settings' );

if (!function_exists('woocommerce_support_sanitize_options')) {
    function woocommerce_support_sanitize_options( $input ) {
        $output = array();
        $output['auto_delete']      = !empty( $input['auto_delete'] ) ? 1 : 0;
        $output['auto_delete_days'] = isset( $input['auto_delete_days'] ) ? absint( $input['auto_delete_days'] ) : 7;
        if ( $output['auto_delete_days'] < 1 ) {
            $output['auto_delete_days'] = 1;
        }
        return $output;
    }
}


/* --- CHECK IF A SLUG IS ALREADY IN USE -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_slug_exists')) {
    function woocommerce_support_slug_exists( $slug ) {
        $posts = get_posts( array(
            'name'           => $slug,
            'post_type'      => 'any',
            'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
            'posts_per_page' => 1,
            'no_found_rows'  => true,
        ) );
        return !empty( $posts );
    }
}



/* --- REGISTER THE SETTINGS PAGE -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_register_settings_page')) {
    function woocommerce_support_register_settings_page() {
        add_options_page(
            __( 'WooCommerce Support Settings', 'woocommerce-support' ),
            __( 'WooCommerce Support', 'woocommerce-support' ),
            'manage_options',
            'woocommerce-support',
            'woocommerce_support_render_settings_page'
        );
    }
}
add_action( 'admin_menu', 'woocommerce_support_register_settings_page' );


/* --- RENDER THE SETTINGS PAGE -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_render_settings_page')) {
    function woocommerce_support_render_settings_page() {
        if ( !current_user_can( 'manage_options' ) ) {
            wp_die( esc_html( __( 'You do not have sufficient permissions to access this page.', 'woocommerce-support' ) ) );
        }
        $options          = get_option( 'woocommerce_support_options', array() );
        $auto_delete      = !empty( $options['auto_delete'] ) ? 1 : 0;
        $auto_delete_days = isset( $options['auto_delete_days'] ) ? absint( $options['auto_delete_days'] ) : 7;

        $active_ssr     = get_transient( 'woocommerce_support_public_ssr' );
        $ssr_is_active  = !empty( $active_ssr );
        $ssr_active_url = $ssr_is_active ? trailingslashit( get_site_url() ) . $active_ssr['path'] : '';
        $ssr_expires    = $ssr_is_active ? (int) $active_ssr['expires'] : 0;

        $suggested_path = 'ssr-support';
        $path_index     = 2;
        while ( woocommerce_support_slug_exists( $suggested_path ) ) {
            $suggested_path = 'ssr-support-' . $path_index;
            $path_index++;
        }

        $woo_email    = 'woologin@woocommerce.com';
        $woo_user     = get_user_by( 'email', $woo_email );
        $woo_is_admin = $woo_user && in_array( 'administrator', (array) $woo_user->roles );
        ?>
        <div class="wrap">
            <h1><?php echo esc_html( __( 'WooCommerce Support Settings', 'woocommerce-support' ) ); ?></h1>

            <?php if ( isset( $_GET['wcs_deleted'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
                <?php $deleted_count = absint( $_GET['wcs_deleted'] ); // phpcs:ignore WordPress.Security.NonceVerification ?>
                <div class="notice notice-success is-dismissible"><p>
                    <?php if ( $deleted_count === 0 ) : ?>
                        <?php echo esc_html( __( 'No screenshots were found to delete.', 'woocommerce-support' ) ); ?>
                    <?php else : ?>
                        <?php
                        /* translators: %d is the number of deleted screenshots */
                        echo esc_html( sprintf( __( '%d screenshot(s) deleted successfully.', 'woocommerce-support' ), $deleted_count ) );
                        ?>
                    <?php endif; ?>
                </p></div>
            <?php endif; ?>

            <?php if ( isset( $_GET['wcs_account'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
                <?php $account_action = sanitize_key( wp_unslash( $_GET['wcs_account'] ) ); // phpcs:ignore WordPress.Security.NonceVerification ?>
                <div class="notice notice-success is-dismissible"><p>
                    <?php if ( $account_action === 'created' ) : ?>
                        <?php esc_html_e( 'The Woo support account has been created successfully.', 'woocommerce-support' ); ?>
                    <?php elseif ( $account_action === 'upgraded' ) : ?>
                        <?php esc_html_e( 'The Woo support account has been upgraded to administrator.', 'woocommerce-support' ); ?>
                    <?php elseif ( $account_action === 'deleted' ) : ?>
                        <?php esc_html_e( 'The Woo support account has been deleted.', 'woocommerce-support' ); ?>
                    <?php endif; ?>
                </p></div>
            <?php endif; ?>

            <form method="post" action="options.php" id="wcs-settings-form">
                <?php settings_fields( 'woocommerce_support_settings' ); ?>

                <h2><?php echo esc_html( __( 'Screenshots', 'woocommerce-support' ) ); ?></h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php echo esc_html( __( 'Auto-delete', 'woocommerce-support' ) ); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="woocommerce_support_options[auto_delete]" value="1" <?php checked( $auto_delete, 1 ); ?> />
                                <?php echo esc_html( __( 'Automatically delete screenshots after', 'woocommerce-support' ) ); ?>
                                <input type="number" name="woocommerce_support_options[auto_delete_days]" value="<?php echo esc_attr( $auto_delete_days ); ?>" min="1" style="width: 60px;" />
                                <?php echo esc_html( __( 'days', 'woocommerce-support' ) ); ?>
                            </label>
                            <br />
                            <?php submit_button( __( 'Save Changes', 'woocommerce-support' ), 'primary', 'submit', false ); ?>
                        </td>
                    </tr>
                </table>
            </form>

            <script>
            document.getElementById( 'wcs-settings-form' ).addEventListener( 'submit', function() {
                var referer = this.querySelector( 'input[name="_wp_http_referer"]' );
                if ( referer ) {
                    var url = new URL( referer.value, location.origin );
                    url.searchParams.delete( 'wcs_deleted' );
                    url.searchParams.delete( 'wcs_account' );
                    referer.value = url.pathname + ( url.search || '' );
                }
            } );

            function woocommerceSupportConfirmDelete( form ) {
                var days = parseInt( form.querySelector( 'input[name="delete_days"]' ).value, 10 );
                var message;
                if ( days === 0 ) {
                    message = '<?php echo esc_js( __( 'This will delete all screenshots that were made with this tool. Are you sure?', 'woocommerce-support' ) ); ?>';
                } else {
                    message = '<?php echo esc_js( __( 'This will delete all screenshots that were made', 'woocommerce-support' ) ); ?> ' + days + ' <?php echo esc_js( __( 'days ago and before. Are you sure?', 'woocommerce-support' ) ); ?>';
                }
                return confirm( message );
            }
            </script>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return woocommerceSupportConfirmDelete( this );">
                <?php wp_nonce_field( 'woocommerce_support_manual_delete', 'woocommerce_support_manual_delete_nonce' ); ?>
                <input type="hidden" name="action" value="woocommerce_support_delete_screenshots" />
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php echo esc_html( __( 'Manual delete', 'woocommerce-support' ) ); ?></th>
                        <td>
                            <label>
                                <?php echo esc_html( __( 'Delete all screenshots that are older than', 'woocommerce-support' ) ); ?>
                                <input type="number" name="delete_days" value="7" min="0" style="width: 60px;" />
                                <?php echo esc_html( __( 'days (set to 0 to delete all screenshots)', 'woocommerce-support' ) ); ?>
                            </label>
                            <br />
                            <?php submit_button( __( 'Delete Screenshots', 'woocommerce-support' ), 'primary', 'submit_manual_delete', false ); ?>
                        </td>
                    </tr>
                </table>
            </form>

            <?php if ( class_exists( 'WooCommerce' ) ) : ?>
            <hr style="margin-top: 50px;" />
            <h2><?php echo esc_html( __( 'System Status Report', 'woocommerce-support' ) ); ?></h2>
            <p><?php echo esc_html( __( 'Your site\'s System Status Report (SSR), is a summary of your site\'s key settings and configuration -- things like your WordPress version, active plugins, PHP version, and WooCommerce settings. To share your site\'s SSR, choose from the options below.', 'woocommerce-support' ) ); ?></p>

            <script>
            var wooCommerceSupportFilename = '<?php
                $ssr_host = wp_parse_url( get_site_url(), PHP_URL_HOST );
                $ssr_slug = strtolower( preg_replace( '/[^a-zA-Z0-9]+/', '-', $ssr_host ) );
                echo esc_js( trim( $ssr_slug, '-' ) . '-system-status-report.txt' );
            ?>';
            var wcsSSRRestUrl  = '<?php echo esc_js( get_rest_url( null, 'wc/v3/system_status' ) ); ?>';
            var wcsSSRRestNonce = '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>';
            var wcsSSRPublicNonce = '<?php echo esc_js( wp_create_nonce( 'woocommerce_support_public_ssr_nonce' ) ); ?>';
            var wcsSSRCountdown   = null;

            function woocommerceSupportFetchSSR( callback ) {
                jQuery.ajax({
                    url:    wcsSSRRestUrl,
                    method: 'GET',
                    beforeSend: function( xhr ) {
                        xhr.setRequestHeader( 'X-WP-Nonce', wcsSSRRestNonce );
                    },
                    success: function( data ) {
                        callback( woocommerceSupportFormatSSR( data ) );
                    }
                });
            }

            function woocommerceSupportFormatSSR( s ) {
                var r = '';
                var env  = s.environment         || {};
                var db   = s.database            || {};
                var sec  = s.security            || {};
                var thm  = s.theme               || {};
                var set  = s.settings            || {};
                var pg   = s.pages               || [];
                var ap   = s.active_plugins      || [];
                var ip   = s.inactive_plugins    || [];
                var dmu  = s.dropins_mu_plugins  || {};
                var ptc  = s.post_type_counts    || [];

                // WordPress Environment
                r += '\n### WordPress Environment ###\n\n';
                r += 'WordPress address (URL): '    + ( env.site_url || '' )                                    + '\n';
                r += 'Site address (URL): '         + ( env.home_url || '' )                                    + '\n';
                r += 'WC Version: '                 + ( env.version || '' )                                     + '\n';
                r += 'REST API Version: '           + ( env.rest_api_version || '' )                            + '\n';
                r += 'WC Blocks Version: '          + ( env.wc_blocks_version || '' )                           + '\n';
                r += 'Action Scheduler Version: '   + ( env.action_scheduler_version || '' )                    + '\n';
                r += 'Log Directory Writable: '     + ( env.log_directory_writable ? 'Yes' : '– No' )          + '\n';
                r += 'WP Version: '                 + ( env.wp_version || '' )                                  + '\n';
                r += 'WP Multisite: '               + ( env.wp_multisite ? 'Yes' : '– No' )                    + '\n';
                r += 'WP Memory Limit: '            + ( env.wp_memory_limit || '' )                             + '\n';
                r += 'WP Debug Mode: '              + ( env.wp_debug_mode ? '– Enabled' : '' )                  + '\n';
                r += 'WP Cron: '                    + ( env.wp_cron ? '' : '– Disabled' )                      + '\n';
                r += 'Language: '                   + ( env.language || '' )                                    + '\n';
                r += 'External object cache: '      + ( env.external_object_cache ? 'Yes' : '– No' )           + '\n';

                // Server Environment
                r += '\n### Server Environment ###\n\n';
                r += 'Server Info: '                + ( env.server_info || '' )                                 + '\n';
                r += 'PHP Version: '                + ( env.php_version || '' )                                 + '\n';
                r += 'PHP Post Max Size: '          + ( env.php_post_max_size || '' )                           + '\n';
                r += 'PHP Time Limit: '             + ( env.php_max_execution_time || '' )                      + '\n';
                r += 'PHP Max Input Vars: '         + ( env.php_max_input_vars || '' )                          + '\n';
                r += 'cURL Version: '               + ( env.curl_version || '' )                                + '\n';
                r += 'SUHOSIN Installed: '          + ( env.suhosin_installed ? 'Yes' : '– No' )               + '\n';
                r += 'MySQL Version: '              + ( env.mysql_version_string || env.mysql_version || '' )   + '\n';
                r += 'Max Upload Size: '            + ( env.max_upload_size || '' )                             + '\n';
                r += 'Default Timezone is UTC: '    + ( env.default_timezone === 'UTC' ? 'Yes' : '– No' )      + '\n';
                r += 'fsockopen/cURL: '             + ( env.fsockopen_or_curl_enabled ? 'Yes' : '– No' )       + '\n';
                r += 'SoapClient: '                 + ( env.soapclient_enabled ? 'Yes' : '– No' )              + '\n';
                r += 'DOMDocument: '                + ( env.domdocument_enabled ? 'Yes' : '– No' )             + '\n';
                r += 'GZip: '                       + ( env.gzip_enabled ? 'Yes' : '– No' )                    + '\n';
                r += 'Multibyte String: '           + ( env.mbstring_enabled ? 'Yes' : '– No' )                + '\n';
                r += 'Remote Post: '                + ( env.remote_post_successful ? 'Yes' : ( env.remote_post_response || '– No' ) ) + '\n';
                r += 'Remote Get: '                 + ( env.remote_get_successful  ? 'Yes' : ( env.remote_get_response  || '– No' ) ) + '\n';

                // Database
                r += '\n### Database ###\n\n';
                r += 'WC Database Version: '        + ( db.wc_database_version || '' ) + '\n';
                r += 'WC Database Prefix: '         + ( db.database_prefix || '' )     + '\n';
                if ( db.database_size ) {
                    var total = ( ( parseFloat( db.database_size.data ) || 0 ) + ( parseFloat( db.database_size.index ) || 0 ) ).toFixed(2);
                    r += 'Total Database Size: '    + total + 'MB\n';
                    r += 'Database Data Size: '     + ( db.database_size.data  || '' ) + 'MB\n';
                    r += 'Database Index Size: '    + ( db.database_size.index || '' ) + 'MB\n';
                }
                if ( db.database_tables ) {
                    jQuery.each( db.database_tables, function( group, tables ) {
                        jQuery.each( tables, function( table, data ) {
                            r += table + ': Data: ' + ( data.data || '' ) + 'MB + Index: ' + ( data.index || '' ) + 'MB\n';
                        });
                    });
                }

                // Security
                r += '\n### Security ###\n\n';
                r += 'Secure connection (HTTPS): ' + ( sec.secure_connection ? 'Yes' : '– No' )  + '\n';
                r += 'Hide errors from visitors: ' + ( sec.hide_errors ? 'Yes' : '– No, set WP_DEBUG_DISPLAY to false' ) + '\n';

                // Active Plugins
                r += '\n### Active Plugins (' + ap.length + ') ###\n\n';
                jQuery.each( ap, function( i, p ) {
                    r += ( p.name || p.plugin ) + ': by ' + ( p.author_name || '' ) + ' \u2013 ' + ( p.version || '' );
                    if ( p.version_latest && p.version !== p.version_latest ) {
                        r += ' (update to version ' + p.version_latest + ' is available)';
                    }
                    r += '\n';
                });

                // Inactive Plugins
                if ( ip.length > 0 ) {
                    r += '\n### Inactive Plugins (' + ip.length + ') ###\n\n';
                    jQuery.each( ip, function( i, p ) {
                        r += ( p.name || p.plugin ) + ': by ' + ( p.author_name || '' ) + ' \u2013 ' + ( p.version || '' ) + '\n';
                    });
                }

                // Dropins & Must Use Plugins
                if ( dmu.dropin && dmu.dropin.length > 0 ) {
                    r += '\n### Dropins ###\n\n';
                    jQuery.each( dmu.dropin, function( i, d ) {
                        r += ( d.plugin || '' ) + ': ' + ( d.name || '' ) + '\n';
                    });
                }
                if ( dmu.mu_plugin && dmu.mu_plugin.length > 0 ) {
                    r += '\n### Must Use Plugins ###\n\n';
                    jQuery.each( dmu.mu_plugin, function( i, p ) {
                        r += ( p.name || '' ) + ': by ' + ( p.author_name || '' ) + ' \u2013 ' + ( p.version || '' ) + '\n';
                    });
                }

                // Settings
                r += '\n### Settings ###\n\n';
                r += 'API Enabled: '         + ( set.api_enabled ? 'Yes' : 'No' )   + '\n';
                r += 'Force SSL: '           + ( set.force_ssl ? 'Yes' : 'No' )     + '\n';
                r += 'Currency: '            + ( set.currency || '' ) + ' (' + ( set.currency_symbol || '' ) + ')' + '\n';
                r += 'Currency Position: '   + ( set.currency_position || '' )      + '\n';
                r += 'Thousand Separator: '  + ( set.thousand_separator || '' )     + '\n';
                r += 'Decimal Separator: '   + ( set.decimal_separator || '' )      + '\n';
                r += 'Number of Decimals: '  + ( set.number_of_decimals || '' )     + '\n';
                if ( set.taxonomies ) {
                    var pt = jQuery.map( set.taxonomies.product_types      || {}, function( v ) { return v; } );
                    var pv = jQuery.map( set.taxonomies.product_visibility || {}, function( v ) { return v; } );
                    r += 'Taxonomies: Product Types: '      + pt.join( ', ' ) + '\n';
                    r += 'Taxonomies: Product Visibility: ' + pv.join( ', ' ) + '\n';
                }
                r += 'Connected to WooCommerce.com: ' + ( set.woocommerce_com_connected === 'yes' ? 'Yes' : 'No' ) + '\n';

                // WC Pages
                r += '\n### WC Pages ###\n\n';
                jQuery.each( pg, function( i, page ) {
                    var val = '';
                    if ( page.page_set && page.page_exists ) {
                        val = '#' + page.page_id + ' - ' + page.page_url;
                        if ( !page.page_visible ) { val += ' (!, Not visible)'; }
                    } else if ( !page.page_set ) {
                        val = 'Page not set';
                    } else {
                        val = 'Page ID set, but the page does not exist';
                    }
                    r += ( page.page_name || '' ) + ': ' + val + '\n';
                });

                // Post Type Counts
                if ( ptc.length > 0 ) {
                    r += '\n### Post Type Counts ###\n\n';
                    jQuery.each( ptc, function( i, pt ) {
                        r += ( pt.type || '' ) + ': ' + ( pt.count || 0 ) + '\n';
                    });
                }

                // Theme
                r += '\n### Theme ###\n\n';
                r += 'Name: '                + ( thm.name || '' )       + '\n';
                r += 'Version: '             + ( thm.version || '' );
                if ( thm.version_latest && thm.version !== thm.version_latest ) {
                    r += ' (update to version ' + thm.version_latest + ' is available)';
                }
                r += '\n';
                r += 'Author URL: '          + ( thm.author_url || '' ) + '\n';
                r += 'Child Theme: '         + ( thm.is_child_theme ? 'Yes' : '– No' )             + '\n';
                r += 'WooCommerce Support: ' + ( thm.has_woocommerce_support ? 'Yes' : '– No' )    + '\n';
                if ( thm.overrides && thm.overrides.length > 0 ) {
                    r += '\n### Template Overrides ###\n\n';
                    jQuery.each( thm.overrides, function( i, o ) { r += ( o.file || '' ) + '\n'; });
                }

                r += '\n### Status report information ###\n\n';
                r += 'Generated at: ' + new Date().toUTCString() + '\n';

                return r;
            }

            function woocommerceSupportCopySSR( button ) {
                var originalText = button.innerText;
                button.disabled  = true;
                button.innerText = '<?php echo esc_js( __( 'Loading...', 'woocommerce-support' ) ); ?>';
                woocommerceSupportFetchSSR( function( ssr ) {
                    var el = document.createElement( 'textarea' );
                    el.value = ssr;
                    document.body.appendChild( el );
                    el.select();
                    document.execCommand( 'copy' );
                    document.body.removeChild( el );
                    button.disabled  = false;
                    button.innerText = '<?php echo esc_js( __( 'Copied!', 'woocommerce-support' ) ); ?>';
                    setTimeout( function() { button.innerText = originalText; }, 3000 );
                });
            }

            function woocommerceSupportDownloadSSR( button ) {
                var originalText = button.innerText;
                button.disabled  = true;
                button.innerText = '<?php echo esc_js( __( 'Loading...', 'woocommerce-support' ) ); ?>';
                woocommerceSupportFetchSSR( function( ssr ) {
                    var blob = new Blob( [ssr], { type: 'text/plain' } );
                    var url  = URL.createObjectURL( blob );
                    var a    = document.createElement( 'a' );
                    a.href   = url;
                    a.download = wooCommerceSupportFilename;
                    document.body.appendChild( a );
                    a.click();
                    document.body.removeChild( a );
                    URL.revokeObjectURL( url );
                    button.disabled  = false;
                    button.innerText = '<?php echo esc_js( __( 'Saved!', 'woocommerce-support' ) ); ?>';
                    setTimeout( function() { button.innerText = originalText; }, 3000 );
                });
            }

            function woocommerceSupportActivateSSR( button ) {
                var pathEl  = document.getElementById( 'wcs-ssr-path' );
                if ( pathEl.value.trim() === '' ) {
                    pathEl.value = 'ssr-support';
                }
                var path    = pathEl.value;
                var minutes = parseInt( document.getElementById( 'wcs-ssr-minutes' ).value, 10 );
                button.disabled  = true;
                button.innerText = '<?php echo esc_js( __( 'Loading...', 'woocommerce-support' ) ); ?>';
                woocommerceSupportFetchSSR( function( ssr ) {
                    jQuery.post( ajaxurl, {
                        action:   'woocommerce_support_activate_public_ssr',
                        nonce:    wcsSSRPublicNonce,
                        path:     path,
                        minutes:  minutes,
                        content:  ssr
                    }, function( response ) {
                        button.disabled  = false;
                        button.innerText = '<?php echo esc_js( __( 'Publish', 'woocommerce-support' ) ); ?>';
                        var errorEl = document.getElementById( 'wcs-ssr-error' );
                        if ( response.success ) {
                            errorEl.style.display = 'none';
                            woocommerceSupportShowSSRActive( response.data.url, response.data.expires );
                        } else if ( response.data && response.data.type === 'slug_taken' ) {
                            errorEl.innerHTML     = '<?php echo esc_js( __( 'ERROR! There is already a page at', 'woocommerce-support' ) ); ?> <strong><a href="' + response.data.url + '" target="_blank">' + response.data.url + '</a></strong>. <?php echo esc_js( __( 'Choose a different location.', 'woocommerce-support' ) ); ?>';
                            errorEl.style.display = 'block';
                        }
                    });
                });
            }

            function woocommerceSupportDeactivateSSR( button ) {
                button.disabled  = true;
                button.innerText = '<?php echo esc_js( __( 'Loading...', 'woocommerce-support' ) ); ?>';
                jQuery.post( ajaxurl, {
                    action: 'woocommerce_support_deactivate_public_ssr',
                    nonce:  wcsSSRPublicNonce
                }, function( response ) {
                    button.disabled  = false;
                    button.innerText = '<?php echo esc_js( __( 'Deactivate', 'woocommerce-support' ) ); ?>';
                    if ( response.success ) {
                        clearInterval( wcsSSRCountdown );
                        document.getElementById( 'wcs-ssr-active' ).style.display = 'none';
                        document.getElementById( 'wcs-ssr-form' ).style.display   = '';
                    }
                });
            }

            function woocommerceSupportShowSSRActive( url, expires ) {
                document.getElementById( 'wcs-ssr-form' ).style.display  = 'none';
                document.getElementById( 'wcs-ssr-active' ).style.display = '';
                document.getElementById( 'wcs-ssr-active-url' ).href      = url;
                document.getElementById( 'wcs-ssr-active-url' ).innerText = url;
                clearInterval( wcsSSRCountdown );
                wcsSSRCountdown = setInterval( function() {
                    var remaining = expires - Math.floor( Date.now() / 1000 );
                    if ( remaining <= 0 ) {
                        clearInterval( wcsSSRCountdown );
                        document.getElementById( 'wcs-ssr-active' ).style.display = 'none';
                        document.getElementById( 'wcs-ssr-form' ).style.display   = '';
                    } else {
                        var mins = Math.floor( remaining / 60 );
                        var secs = remaining % 60;
                        document.getElementById( 'wcs-ssr-countdown' ).innerText = mins + 'm ' + ( secs < 10 ? '0' : '' ) + secs + 's remaining.';
                    }
                }, 1000 );
            }

            <?php if ( $ssr_is_active ) : ?>
            woocommerceSupportShowSSRActive( '<?php echo esc_js( $ssr_active_url ); ?>', <?php echo (int) $ssr_expires; ?> );
            <?php endif; ?>
            </script>

            <button type="button" class="button button-primary" onclick="woocommerceSupportCopySSR(this)"><?php echo esc_html( __( 'Copy SSR to clipboard', 'woocommerce-support' ) ); ?></button>
            <button type="button" class="button button-primary" onclick="woocommerceSupportDownloadSSR(this)"><?php echo esc_html( __( 'Download SSR as .TXT file', 'woocommerce-support' ) ); ?></button>

            <p id="wcs-ssr-form"<?php echo $ssr_is_active ? ' style="display:none;"' : ''; ?>>
                <?php echo esc_html( __( 'Make the SSR public at', 'woocommerce-support' ) ); ?>
                <strong><?php echo esc_html( trailingslashit( get_site_url() ) ); ?></strong><input type="text" id="wcs-ssr-path" value="<?php echo esc_attr( $suggested_path ); ?>" style="width:150px;" />
                <?php echo esc_html( __( 'for', 'woocommerce-support' ) ); ?>
                <input type="number" id="wcs-ssr-minutes" value="5" min="1" style="width:60px;" />
                <?php echo esc_html( __( 'minutes.', 'woocommerce-support' ) ); ?>
                <button type="button" class="button button-primary" onclick="woocommerceSupportActivateSSR(this)"><?php echo esc_html( __( 'Publish', 'woocommerce-support' ) ); ?></button>
                <span id="wcs-ssr-error" style="color:red;display:none;margin-top:5px;"></span>
            </p>
            <p id="wcs-ssr-active" style="display:none;">
                <?php echo esc_html( __( 'SSR is currently public at', 'woocommerce-support' ) ); ?>
                <a href="" id="wcs-ssr-active-url" target="_blank"></a>.
                <span id="wcs-ssr-countdown"></span>
                <button type="button" class="button button-primary" onclick="woocommerceSupportDeactivateSSR(this)"><?php echo esc_html( __( 'Deactivate', 'woocommerce-support' ) ); ?></button>
            </p>
            <?php endif; ?>

            <?php if ( class_exists( 'WooCommerce' ) ) : ?>
            <hr style="margin-top: 50px;" />
            <h2><?php echo esc_html( __( 'Shipping Zones and Methods', 'woocommerce-support' ) ); ?></h2>

            <script>
            var wcsShippingNonce    = '<?php echo esc_js( wp_create_nonce( 'woocommerce_support_shipping_nonce' ) ); ?>';
            var wcsShippingFilename = '<?php
                $shipping_host = wp_parse_url( get_site_url(), PHP_URL_HOST );
                $shipping_slug = strtolower( preg_replace( '/[^a-zA-Z0-9]+/', '-', $shipping_host ) );
                echo esc_js( trim( $shipping_slug, '-' ) . '-shipping-zones.txt' );
            ?>';
            var wcsShippingCsvFilename = '<?php echo esc_js( trim( $shipping_slug, '-' ) . '-shipping-zones.csv' ); ?>';

            function woocommerceSupportFetchShipping( callback ) {
                jQuery.post( ajaxurl, {
                    action: 'woocommerce_support_get_shipping',
                    nonce:  wcsShippingNonce
                }, function( response ) {
                    if ( response.success ) {
                        callback( response.data );
                    }
                });
            }

            function woocommerceSupportCopyShipping( button ) {
                var originalText = button.innerText;
                button.disabled  = true;
                button.innerText = '<?php echo esc_js( __( 'Loading...', 'woocommerce-support' ) ); ?>';
                woocommerceSupportFetchShipping( function( text ) {
                    var el = document.createElement( 'textarea' );
                    el.value = text;
                    document.body.appendChild( el );
                    el.select();
                    document.execCommand( 'copy' );
                    document.body.removeChild( el );
                    button.disabled  = false;
                    button.innerText = '<?php echo esc_js( __( 'Copied!', 'woocommerce-support' ) ); ?>';
                    setTimeout( function() { button.innerText = originalText; }, 3000 );
                });
            }

            function woocommerceSupportDownloadShipping( button ) {
                var originalText = button.innerText;
                button.disabled  = true;
                button.innerText = '<?php echo esc_js( __( 'Loading...', 'woocommerce-support' ) ); ?>';
                woocommerceSupportFetchShipping( function( text ) {
                    var blob = new Blob( [text], { type: 'text/plain' } );
                    var url  = URL.createObjectURL( blob );
                    var a    = document.createElement( 'a' );
                    a.href     = url;
                    a.download = wcsShippingFilename;
                    document.body.appendChild( a );
                    a.click();
                    document.body.removeChild( a );
                    URL.revokeObjectURL( url );
                    button.disabled  = false;
                    button.innerText = '<?php echo esc_js( __( 'Saved!', 'woocommerce-support' ) ); ?>';
                    setTimeout( function() { button.innerText = originalText; }, 3000 );
                });
            }

            function woocommerceSupportDownloadShippingCSV( button ) {
                var originalText = button.innerText;
                button.disabled  = true;
                button.innerText = '<?php echo esc_js( __( 'Loading...', 'woocommerce-support' ) ); ?>';
                jQuery.post( ajaxurl, {
                    action: 'woocommerce_support_get_shipping_csv',
                    nonce:  wcsShippingNonce
                }, function( response ) {
                    if ( response.success ) {
                        var blob = new Blob( [response.data], { type: 'text/csv;charset=utf-8;' } );
                        var url  = URL.createObjectURL( blob );
                        var a    = document.createElement( 'a' );
                        a.href     = url;
                        a.download = wcsShippingCsvFilename;
                        document.body.appendChild( a );
                        a.click();
                        document.body.removeChild( a );
                        URL.revokeObjectURL( url );
                        button.disabled  = false;
                        button.innerText = '<?php echo esc_js( __( 'Saved!', 'woocommerce-support' ) ); ?>';
                        setTimeout( function() { button.innerText = originalText; }, 3000 );
                    }
                });
            }
            </script>

            <?php
            $shipping_zones = WC_Shipping_Zones::get_zones();
            $zone_0         = new WC_Shipping_Zone( 0 );
            ?>
            <table class="wp-list-table widefat fixed striped" style="margin-bottom: 1em; display: none;">
                <thead>
                    <tr>
                        <th style="width:25%;"><?php esc_html_e( 'Zone', 'woocommerce-support' ); ?></th>
                        <th style="width:30%;"><?php esc_html_e( 'Locations', 'woocommerce-support' ); ?></th>
                        <th><?php esc_html_e( 'Methods', 'woocommerce-support' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $shipping_zones as $zone_data ) :
                        $z_id      = $zone_data['zone_id'];
                        $z_name    = $zone_data['zone_name'];
                        $z_loc     = !empty( $zone_data['formatted_zone_location'] ) ? $zone_data['formatted_zone_location'] : '-';
                        $z_url     = admin_url( 'admin.php?page=wc-settings&tab=shipping&zone_id=' . $z_id );
                        $z_methods = $zone_data['shipping_methods'];
                    ?>
                    <tr>
                        <td><a href="<?php echo esc_url( $z_url ); ?>"><?php echo esc_html( $z_name ); ?> [<?php echo esc_html( $z_id ); ?>]</a></td>
                        <td><?php echo esc_html( $z_loc ); ?></td>
                        <td>
                            <?php
                            $method_parts = array();
                            foreach ( $z_methods as $method ) {
                                $m_url      = admin_url( 'admin.php?page=wc-settings&tab=shipping&instance_id=' . $method->instance_id );
                                $m_type     = !empty( $method->method_title ) ? $method->method_title : $method->id;
                                $m_label    = strcasecmp( $method->title, $m_type ) === 0
                                    ? esc_html( $method->title ) . ' [' . esc_html( $method->instance_id ) . ']'
                                    : esc_html( $method->title ) . ' (' . esc_html( $m_type ) . ') [' . esc_html( $method->instance_id ) . ']';
                                $m_disabled = ( 'yes' !== $method->enabled );
                                $m_style    = $m_disabled ? ' style="color:#999;"' : '';
                                $m_suffix   = $m_disabled ? '*' : '';
                                $method_parts[] = '<a href="' . esc_url( $m_url ) . '"' . $m_style . '>' . $m_label . '</a>' . $m_suffix;
                            }
                            echo implode( ', ', $method_parts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- all parts are escaped above
                            ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php
                    // Zone 0 (Rest of the World)
                    $z0_url     = admin_url( 'admin.php?page=wc-settings&tab=shipping&zone_id=0' );
                    $z0_methods = $zone_0->get_shipping_methods();
                    ?>
                    <tr>
                        <td><a href="<?php echo esc_url( $z0_url ); ?>"><?php echo esc_html( $zone_0->get_zone_name() ); ?> [0]</a></td>
                        <td>-</td>
                        <td>
                            <?php
                            $method_parts = array();
                            foreach ( $z0_methods as $method ) {
                                $m_url      = admin_url( 'admin.php?page=wc-settings&tab=shipping&instance_id=' . $method->instance_id );
                                $m_type     = !empty( $method->method_title ) ? $method->method_title : $method->id;
                                $m_label    = strcasecmp( $method->title, $m_type ) === 0
                                    ? esc_html( $method->title ) . ' [' . esc_html( $method->instance_id ) . ']'
                                    : esc_html( $method->title ) . ' (' . esc_html( $m_type ) . ') [' . esc_html( $method->instance_id ) . ']';
                                $m_disabled = ( 'yes' !== $method->enabled );
                                $m_style    = $m_disabled ? ' style="color:#999;"' : '';
                                $m_suffix   = $m_disabled ? '*' : '';
                                $method_parts[] = '<a href="' . esc_url( $m_url ) . '"' . $m_style . '>' . $m_label . '</a>' . $m_suffix;
                            }
                            echo implode( ', ', $method_parts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- all parts are escaped above
                            ?>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p style="display:none;"><small><?php esc_html_e( '* Methods marked with an asterisk are disabled.', 'woocommerce-support' ); ?></small></p>

            <button type="button" class="button button-primary" onclick="woocommerceSupportCopyShipping(this)"><?php echo esc_html( __( 'Copy Shipping Settings', 'woocommerce-support' ) ); ?></button>
            <button type="button" class="button button-primary" onclick="woocommerceSupportDownloadShippingCSV(this)"><?php echo esc_html( __( 'Download Shipping Settings as .CSV file', 'woocommerce-support' ) ); ?></button>

            <?php endif; ?>

            <hr style="margin-top: 50px;" />

            <h2><?php echo esc_html( __( 'Support Account', 'woocommerce-support' ) ); ?></h2>

            <script>
            function woocommerceSupportAccountReload( action ) {
                var url = new URL( location.href );
                url.searchParams.delete( 'wcs_deleted' );
                url.searchParams.delete( 'wcs_account' );
                url.searchParams.set( 'wcs_account', action );
                url.hash = '';
                location.href = url.toString();
            }
            </script>

            <?php if ( $woo_user && $woo_is_admin ) : ?>
                <p>
                    <?php esc_html_e( 'This site already has an administrator account with the', 'woocommerce-support' ); ?>
                    <strong>woologin@woocommerce.com</strong>
                    <?php esc_html_e( 'email address, with username', 'woocommerce-support' ); ?>
                    <strong><a href="<?php echo esc_url( admin_url( 'user-edit.php?user_id=' . $woo_user->ID ) ); ?>"><?php echo esc_html( $woo_user->user_login ); ?></a></strong>.
                </p>
                <button type="button" class="button button-primary" onclick="woocommerceSupportDeleteAccount(this)"><?php esc_html_e( 'Delete account', 'woocommerce-support' ); ?></button>
                <script>
                function woocommerceSupportDeleteAccount( button ) {
                    if ( !confirm( '<?php echo esc_js( __( 'Are you sure you want to delete this account? This cannot be undone.', 'woocommerce-support' ) ); ?>' ) ) {
                        return;
                    }
                    var originalText = button.innerText;
                    button.disabled  = true;
                    button.innerText = '<?php echo esc_js( __( 'Loading...', 'woocommerce-support' ) ); ?>';
                    jQuery.post( ajaxurl, {
                        action: 'woocommerce_support_delete_woo_account',
                        nonce:  '<?php echo esc_js( wp_create_nonce( 'woocommerce_support_delete_account_nonce' ) ); ?>'
                    }, function( response ) {
                        if ( response.success ) {
                            woocommerceSupportAccountReload( 'deleted' );
                        } else {
                            button.disabled  = false;
                            button.innerText = originalText;
                        }
                    });
                }
                </script>
            <?php elseif ( $woo_user ) : ?>
                <p>
                    <?php esc_html_e( 'This site already has an account with the email address', 'woocommerce-support' ); ?>
                    <strong>woologin@woocommerce.com</strong>,
                    <?php esc_html_e( 'but it does not have administrator privileges.', 'woocommerce-support' ); ?>
                    <br />
                    <?php esc_html_e( 'To allow our support agents to access your site\'s admin Dashboard, upgrade the account to an Administrator.', 'woocommerce-support' ); ?>
                </p>
                <button type="button" class="button button-primary" onclick="woocommerceSupportUpgradeAccount(this)"><?php esc_html_e( 'Upgrade Account', 'woocommerce-support' ); ?></button>
                <button type="button" class="button button-primary" onclick="woocommerceSupportDeleteAccount(this)"><?php esc_html_e( 'Delete Account', 'woocommerce-support' ); ?></button>
                <script>
                function woocommerceSupportUpgradeAccount( button ) {
                    var originalText = button.innerText;
                    button.disabled  = true;
                    button.innerText = '<?php echo esc_js( __( 'Loading...', 'woocommerce-support' ) ); ?>';
                    jQuery.post( ajaxurl, {
                        action: 'woocommerce_support_upgrade_account',
                        nonce:  '<?php echo esc_js( wp_create_nonce( 'woocommerce_support_upgrade_account_nonce' ) ); ?>'
                    }, function( response ) {
                        if ( response.success ) {
                            woocommerceSupportAccountReload( 'upgraded' );
                        } else {
                            button.disabled  = false;
                            button.innerText = originalText;
                        }
                    });
                }
                function woocommerceSupportDeleteAccount( button ) {
                    if ( !confirm( '<?php echo esc_js( __( 'Are you sure you want to delete this account? This cannot be undone.', 'woocommerce-support' ) ); ?>' ) ) {
                        return;
                    }
                    var originalText = button.innerText;
                    button.disabled  = true;
                    button.innerText = '<?php echo esc_js( __( 'Loading...', 'woocommerce-support' ) ); ?>';
                    jQuery.post( ajaxurl, {
                        action: 'woocommerce_support_delete_woo_account',
                        nonce:  '<?php echo esc_js( wp_create_nonce( 'woocommerce_support_delete_account_nonce' ) ); ?>'
                    }, function( response ) {
                        if ( response.success ) {
                            woocommerceSupportAccountReload( 'deleted' );
                        } else {
                            button.disabled  = false;
                            button.innerText = originalText;
                        }
                    });
                }
                </script>
            <?php else : ?>
                <p>
                    <?php esc_html_e( 'To allow our support agents to access your admin Dashboard for investigation or troubleshooting, create a new account by selecting the button below. It will create an account with username', 'woocommerce-support' ); ?>
                    <strong>woosupport</strong>
                    <?php esc_html_e( 'and email address', 'woocommerce-support' ); ?>
                    <strong>woologin@woocommerce.com</strong>
                    <?php esc_html_e( 'and automatically send us the required password.', 'woocommerce-support' ); ?>
                </p>
                <p><?php esc_html_e( 'Rest assured that we will not make any changes to your site without your explicit permission -- we will only use our access to look around.', 'woocommerce-support' ); ?></p>
                <button type="button" class="button button-primary" onclick="woocommerceSupportCreateAccount(this)"><?php esc_html_e( 'Create Woo support account', 'woocommerce-support' ); ?></button>
                <script>
                function woocommerceSupportCreateAccount( button ) {
                    var originalText = button.innerText;
                    button.disabled  = true;
                    button.innerText = '<?php echo esc_js( __( 'Loading...', 'woocommerce-support' ) ); ?>';
                    jQuery.post( ajaxurl, {
                        action: 'woocommerce_support_create_woo_account',
                        nonce:  '<?php echo esc_js( wp_create_nonce( 'woocommerce_support_create_account_nonce' ) ); ?>'
                    }, function( response ) {
                        if ( response.success ) {
                            woocommerceSupportAccountReload( 'created' );
                        } else {
                            button.disabled  = false;
                            button.innerText = originalText;
                            alert( response.data || '<?php echo esc_js( __( 'An error occurred. Please try again.', 'woocommerce-support' ) ); ?>' );
                        }
                    });
                }
                </script>
            <?php endif; ?>
        </div>
        <?php
    }
}


/* --- ADD SETTINGS LINK ON PLUGINS PAGE -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_plugin_action_links')) {
    function woocommerce_support_plugin_action_links( $links ) {
        $settings_link = '<a href="' . esc_url( admin_url( 'options-general.php?page=woocommerce-support' ) ) . '">' . esc_html( __( 'Settings', 'woocommerce-support' ) ) . '</a>';
        array_unshift( $links, $settings_link );
        return $links;
    }
}
add_filter( 'plugin_action_links_woocommerce-support/woocommerce-support.php', 'woocommerce_support_plugin_action_links' );


/* --- ENQUEUE MEDIA LIBRARY FILTER SCRIPT -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_media_filter_scripts')) {
    function woocommerce_support_media_filter_scripts( $hook ) {
        if ( 'upload.php' !== $hook ) {
            return;
        }
        wp_register_script( 'woocommerce-support-media', plugin_dir_url( __FILE__ ) . 'assets/js/woocommerce-support-media.js', array( 'jquery', 'media-views' ), '1.0', true );
        wp_localize_script( 'woocommerce-support-media', 'wooCommerceSupportMedia', array(
            'filterLabel' => __( 'WooCommerce Support Screenshots', 'woocommerce-support' ),
        ) );
        wp_enqueue_script( 'woocommerce-support-media' );
    }
}
add_action( 'admin_enqueue_scripts', 'woocommerce_support_media_filter_scripts' );


/* --- FILTER MEDIA LIBRARY AJAX QUERY -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_filter_ajax_query')) {
    function woocommerce_support_filter_ajax_query( $query ) {
        if ( isset( $_REQUEST['query']['woocommerce_support'] ) && '1' === sanitize_text_field( wp_unslash( $_REQUEST['query']['woocommerce_support'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified by WordPress core in the media AJAX handler
            $query['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- intentional, filtering by plugin-specific meta
                array(
                    'key'   => '_woocommerce_support_screenshot',
                    'value' => '1',
                )
            );
        }
        return $query;
    }
}
add_filter( 'ajax_query_attachments_args', 'woocommerce_support_filter_ajax_query' );


/* --- ACTIVATION / DEACTIVATION -------------------------------------------------------------- */
register_activation_hook( __FILE__, 'woocommerce_support_activate' );
register_deactivation_hook( __FILE__, 'woocommerce_support_deactivate' );

if (!function_exists('woocommerce_support_activate')) {
    function woocommerce_support_activate() {
        if ( !wp_next_scheduled( 'woocommerce_support_cleanup_event' ) ) {
            wp_schedule_event( time(), 'daily', 'woocommerce_support_cleanup_event' );
        }
    }
}

if (!function_exists('woocommerce_support_deactivate')) {
    function woocommerce_support_deactivate() {
        wp_clear_scheduled_hook( 'woocommerce_support_cleanup_event' );
    }
}


/* --- SCHEDULED CLEANUP OF OLD SCREENSHOTS -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_delete_old_screenshots')) {
    function woocommerce_support_delete_old_screenshots() {
        $options = get_option( 'woocommerce_support_options', array() );

        if ( empty( $options['auto_delete'] ) ) {
            return;
        }

        $days = isset( $options['auto_delete_days'] ) ? absint( $options['auto_delete_days'] ) : 7;
        if ( $days < 1 ) {
            return;
        }

        $attachments = get_posts( array(
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'posts_per_page' => -1,
            'date_query'     => array(
                array(
                    'before'    => gmdate( 'Y-m-d H:i:s', strtotime( '-' . $days . ' days' ) ),
                    'inclusive' => false,
                ),
            ),
            'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- intentional, filtering by plugin-specific meta
                array(
                    'key'   => '_woocommerce_support_screenshot',
                    'value' => '1',
                ),
            ),
        ) );

        foreach ( $attachments as $attachment ) {
            wp_delete_attachment( $attachment->ID, true );
        }
    }
}
add_action( 'woocommerce_support_cleanup_event', 'woocommerce_support_delete_old_screenshots' );


/* --- MANUAL DELETE HANDLER -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_handle_manual_delete')) {
    function woocommerce_support_handle_manual_delete() {
        if ( !current_user_can( 'manage_options' ) ) {
            wp_die( esc_html( __( 'You do not have sufficient permissions to perform this action.', 'woocommerce-support' ) ) );
        }

        check_admin_referer( 'woocommerce_support_manual_delete', 'woocommerce_support_manual_delete_nonce' );

        $days = isset( $_POST['delete_days'] ) ? absint( $_POST['delete_days'] ) : 0;

        $query_args = array(
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'posts_per_page' => -1,
            'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- intentional, filtering by plugin-specific meta
                array(
                    'key'   => '_woocommerce_support_screenshot',
                    'value' => '1',
                ),
            ),
        );

        if ( $days > 0 ) {
            $query_args['date_query'] = array(
                array(
                    'before'    => gmdate( 'Y-m-d H:i:s', strtotime( '-' . $days . ' days' ) ),
                    'inclusive' => true,
                ),
            );
        }

        $attachments = get_posts( $query_args );

        $count = 0;
        foreach ( $attachments as $attachment ) {
            if ( wp_delete_attachment( $attachment->ID, true ) ) {
                $count++;
            }
        }

        wp_safe_redirect( add_query_arg(
            array( 'page' => 'woocommerce-support', 'wcs_deleted' => $count ),
            admin_url( 'options-general.php' )
        ) );
        exit;
    }
}
add_action( 'admin_post_woocommerce_support_delete_screenshots', 'woocommerce_support_handle_manual_delete' );



/* --- SERVE PUBLIC SSR VIA TEMPLATE REDIRECT -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_serve_public_ssr')) {
    function woocommerce_support_serve_public_ssr() {
        $public_ssr = get_transient( 'woocommerce_support_public_ssr' );
        if ( empty( $public_ssr['path'] ) || empty( $public_ssr['content'] ) ) {
            return;
        }

        $request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
        $request_path = trim( wp_parse_url( $request_uri, PHP_URL_PATH ), '/' );

        if ( $request_path !== $public_ssr['path'] ) {
            return;
        }

        header( 'Content-Type: text/plain; charset=utf-8' );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text output, not HTML
        echo $public_ssr['content'];
        exit;
    }
}
add_action( 'template_redirect', 'woocommerce_support_serve_public_ssr' );


/* --- AJAX: ACTIVATE PUBLIC SSR -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_activate_public_ssr')) {
    function woocommerce_support_activate_public_ssr() {
        check_ajax_referer( 'woocommerce_support_public_ssr_nonce', 'nonce' );

        if ( !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Insufficient permissions.', 'woocommerce-support' ) );
        }

        $path    = isset( $_POST['path'] ) ? sanitize_title( wp_unslash( $_POST['path'] ) ) : 'ssr-support';
        $minutes = isset( $_POST['minutes'] ) ? absint( $_POST['minutes'] ) : 5;

        if ( empty( $path ) ) {
            $path = 'ssr-support';
        }
        if ( $minutes < 1 ) {
            $minutes = 1;
        }

        if ( woocommerce_support_slug_exists( $path ) ) {
            wp_send_json_error( array(
                'type' => 'slug_taken',
                'url'  => trailingslashit( get_site_url() ) . $path,
            ) );
        }

        $content = isset( $_POST['content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['content'] ) ) : '';

        $data = array(
            'path'    => $path,
            'content' => $content,
            'expires' => time() + ( $minutes * 60 ),
        );

        set_transient( 'woocommerce_support_public_ssr', $data, $minutes * 60 );

        wp_send_json_success( array(
            'url'     => trailingslashit( get_site_url() ) . $path,
            'expires' => $data['expires'],
        ) );
    }
}
add_action( 'wp_ajax_woocommerce_support_activate_public_ssr', 'woocommerce_support_activate_public_ssr' );


/* --- AJAX: DEACTIVATE PUBLIC SSR -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_deactivate_public_ssr')) {
    function woocommerce_support_deactivate_public_ssr() {
        check_ajax_referer( 'woocommerce_support_public_ssr_nonce', 'nonce' );

        if ( !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Insufficient permissions.', 'woocommerce-support' ) );
        }

        delete_transient( 'woocommerce_support_public_ssr' );
        wp_send_json_success();
    }
}
add_action( 'wp_ajax_woocommerce_support_deactivate_public_ssr', 'woocommerce_support_deactivate_public_ssr' );


/* --- AJAX: UPGRADE ACCOUNT TO ADMINISTRATOR -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_upgrade_account')) {
    function woocommerce_support_upgrade_account() {
        check_ajax_referer( 'woocommerce_support_upgrade_account_nonce', 'nonce' );

        if ( !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Insufficient permissions.', 'woocommerce-support' ) );
        }

        $user = get_user_by( 'email', 'woologin@woocommerce.com' );

        if ( !$user ) {
            wp_send_json_error( __( 'Account not found.', 'woocommerce-support' ) );
        }

        $user->set_role( 'administrator' );
        wp_send_json_success();
    }
}
add_action( 'wp_ajax_woocommerce_support_upgrade_account', 'woocommerce_support_upgrade_account' );


/* --- TEXT WRAP HELPER FOR SHIPPING OUTPUT -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_wrap')) {
    function woocommerce_support_wrap( $text, $width, $indent_len ) {
        $words   = explode( ' ', $text );
        $lines   = array();
        $current = '';
        foreach ( $words as $word ) {
            if ( $current === '' ) {
                $current = $word;
            } elseif ( strlen( $current ) + 1 + strlen( $word ) <= $width ) {
                $current .= ' ' . $word;
            } else {
                $lines[]  = $current;
                $current  = $word;
            }
        }
        if ( $current !== '' ) {
            $lines[] = $current;
        }
        return implode( "\n" . str_repeat( ' ', $indent_len ), $lines );
    }
}


/* --- AJAX: GET SHIPPING ZONES AND METHODS -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_get_shipping')) {
    function woocommerce_support_get_shipping() {
        check_ajax_referer( 'woocommerce_support_shipping_nonce', 'nonce' );

        if ( !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Insufficient permissions.', 'woocommerce-support' ) );
        }

        if ( !class_exists( 'WC_Shipping_Zones' ) ) {
            wp_send_json_error( __( 'WooCommerce is not available.', 'woocommerce-support' ) );
        }

        $zones = WC_Shipping_Zones::get_zones();
        $rows  = array();

        foreach ( $zones as $zone_data ) {
            $zone_id   = $zone_data['zone_id'];
            $zone_name = strtoupper( $zone_data['zone_name'] ) . ' [' . $zone_id . ']';
            $location  = !empty( $zone_data['formatted_zone_location'] ) ? $zone_data['formatted_zone_location'] : '-';

            $methods = array();
            foreach ( $zone_data['shipping_methods'] as $method ) {
                $title      = !empty( $method->title ) ? $method->title : $method->id;
                $method_type = !empty( $method->method_title ) ? $method->method_title : $method->id;
                $method_str  = strcasecmp( $title, $method_type ) === 0
                    ? $title . ' [' . $method->instance_id . ']'
                    : $title . ' (' . $method_type . ') [' . $method->instance_id . ']';
                if ( 'yes' !== $method->enabled ) {
                    $method_str .= '*';
                }
                $methods[] = $method_str;
            }

            $rows[] = array(
                $zone_name,
                $location,
                !empty( $methods ) ? implode( ', ', $methods ) : '-',
            );
        }

        // Add Zone 0 (Rest of the World)
        $zone_0    = new WC_Shipping_Zone( 0 );
        $methods_0 = array();
        foreach ( $zone_0->get_shipping_methods() as $method ) {
            $title      = !empty( $method->title ) ? $method->title : $method->id;
            $method_type = !empty( $method->method_title ) ? $method->method_title : $method->id;
            $method_str  = strcasecmp( $title, $method_type ) === 0
                ? $title . ' [' . $method->instance_id . ']'
                : $title . ' (' . $method_type . ') [' . $method->instance_id . ']';
            if ( 'yes' !== $method->enabled ) {
                $method_str .= '*';
            }
            $methods_0[] = $method_str;
        }
        $rows[] = array(
            strtoupper( $zone_0->get_zone_name() ) . ' [0]',
            '-',
            !empty( $methods_0 ) ? implode( ', ', $methods_0 ) : '-',
        );

        // Format as indented blocks with word-wrap at 90 characters
        $indent     = '  ';
        $label_loc  = 'Locations: ';
        $label_mth  = 'Methods:   ';
        $prefix_len = strlen( $indent . $label_loc ); // 13 chars
        $val_width  = 90 - $prefix_len;               // 77 chars for values

        $output = '';
        foreach ( $rows as $row ) {
            $output .= $row[0] . "\n";
            $output .= $indent . $label_loc . woocommerce_support_wrap( $row[1], $val_width, $prefix_len ) . "\n";
            $output .= $indent . $label_mth . woocommerce_support_wrap( $row[2], $val_width, $prefix_len ) . "\n";
            $output .= "\n";
        }

        // Example links and legend
        $base_url = admin_url( 'admin.php?page=wc-settings&tab=shipping' );
        $output  .= "\n";
        $output  .= 'Shipping zone:   ' . $base_url . '&zone_id=X' . "\n";
        $output  .= 'Shipping method: ' . $base_url . '&instance_id=Y' . "\n";
        $output  .= "\n* Methods marked with an asterisk are disabled.\n";

        wp_send_json_success( $output );
    }
}
add_action( 'wp_ajax_woocommerce_support_get_shipping', 'woocommerce_support_get_shipping' );


/* --- AJAX: GET SHIPPING ZONES AS CSV -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_get_shipping_csv')) {
    function woocommerce_support_get_shipping_csv() {
        check_ajax_referer( 'woocommerce_support_shipping_nonce', 'nonce' );

        if ( !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Insufficient permissions.', 'woocommerce-support' ) );
        }

        if ( !class_exists( 'WC_Shipping_Zones' ) ) {
            wp_send_json_error( __( 'WooCommerce is not available.', 'woocommerce-support' ) );
        }

        $csv_field = function( $value ) {
            return '"' . str_replace( '"', '""', $value ) . '"';
        };

        $csv   = $csv_field( 'ZONE' ) . ',' . $csv_field( 'LOCATIONS' ) . ',' . $csv_field( 'METHODS' ) . "\n";
        $zones = WC_Shipping_Zones::get_zones();

        foreach ( $zones as $zone_data ) {
            $zone_id   = $zone_data['zone_id'];
            $zone_name = strtoupper( $zone_data['zone_name'] ) . ' [' . $zone_id . ']';
            $location  = !empty( $zone_data['formatted_zone_location'] ) ? $zone_data['formatted_zone_location'] : '-';

            $methods = array();
            foreach ( $zone_data['shipping_methods'] as $method ) {
                $title      = !empty( $method->title ) ? $method->title : $method->id;
                $method_type = !empty( $method->method_title ) ? $method->method_title : $method->id;
                $method_str  = strcasecmp( $title, $method_type ) === 0
                    ? $title . ' [' . $method->instance_id . ']'
                    : $title . ' (' . $method_type . ') [' . $method->instance_id . ']';
                if ( 'yes' !== $method->enabled ) {
                    $method_str .= '*';
                }
                $methods[] = $method_str;
            }
            $methods_str = !empty( $methods ) ? implode( ', ', $methods ) : '-';

            $csv .= $csv_field( $zone_name ) . ',' . $csv_field( $location ) . ',' . $csv_field( $methods_str ) . "\n";
        }

        // Zone 0 (Rest of the World)
        $zone_0    = new WC_Shipping_Zone( 0 );
        $zone_name = strtoupper( $zone_0->get_zone_name() ) . ' [0]';
        $methods_0 = array();
        foreach ( $zone_0->get_shipping_methods() as $method ) {
            $title      = !empty( $method->title ) ? $method->title : $method->id;
            $method_type = !empty( $method->method_title ) ? $method->method_title : $method->id;
            $method_str  = strcasecmp( $title, $method_type ) === 0
                ? $title . ' [' . $method->instance_id . ']'
                : $title . ' (' . $method_type . ') [' . $method->instance_id . ']';
            if ( 'yes' !== $method->enabled ) {
                $method_str .= '*';
            }
            $methods_0[] = $method_str;
        }
        $methods_str = !empty( $methods_0 ) ? implode( ', ', $methods_0 ) : '-';

        $csv .= $csv_field( $zone_name ) . ',' . $csv_field( '-' ) . ',' . $csv_field( $methods_str ) . "\n";
        $csv .= "\n" . $csv_field( '* Methods marked with an asterisk are disabled.' ) . "\n";

        wp_send_json_success( $csv );
    }
}
add_action( 'wp_ajax_woocommerce_support_get_shipping_csv', 'woocommerce_support_get_shipping_csv' );


/* --- AJAX: CREATE WOO ACCOUNT -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_create_woo_account')) {
    function woocommerce_support_create_woo_account() {
        check_ajax_referer( 'woocommerce_support_create_account_nonce', 'nonce' );

        if ( !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Insufficient permissions.', 'woocommerce-support' ) );
        }

        $email    = 'woologin@woocommerce.com';
        $username = 'woosupport';

        if ( get_user_by( 'email', $email ) ) {
            wp_send_json_error( __( 'An account with this email address already exists.', 'woocommerce-support' ) );
        }

        if ( username_exists( $username ) ) {
            wp_send_json_error( __( 'An account with this username already exists.', 'woocommerce-support' ) );
        }

        $password = wp_generate_password( 24, true, true );
        $user_id  = wp_create_user( $username, $password, $email );

        if ( is_wp_error( $user_id ) ) {
            wp_send_json_error( $user_id->get_error_message() );
        }

        $user = new WP_User( $user_id );
        $user->set_role( 'administrator' );

        wp_new_user_notification( $user_id, null, 'both' );

        wp_send_json_success();
    }
}
add_action( 'wp_ajax_woocommerce_support_create_woo_account', 'woocommerce_support_create_woo_account' );


/* --- AJAX: DELETE WOO ACCOUNT -------------------------------------------------------------- */
if (!function_exists('woocommerce_support_delete_woo_account')) {
    function woocommerce_support_delete_woo_account() {
        check_ajax_referer( 'woocommerce_support_delete_account_nonce', 'nonce' );

        if ( !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Insufficient permissions.', 'woocommerce-support' ) );
        }

        $user = get_user_by( 'email', 'woologin@woocommerce.com' );

        if ( !$user ) {
            wp_send_json_error( __( 'Account not found.', 'woocommerce-support' ) );
        }

        if ( !function_exists( 'wp_delete_user' ) ) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }

        wp_delete_user( $user->ID );
        wp_send_json_success();
    }
}
add_action( 'wp_ajax_woocommerce_support_delete_woo_account', 'woocommerce_support_delete_woo_account' );
