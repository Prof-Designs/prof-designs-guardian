<?php
    /**
     * Plugin Name: Prof Designs Guardian Loader
     */

    if ( ! defined( 'ABSPATH' ) || ! defined( 'WPMU_PLUGIN_DIR' ) ) {
        exit;
    }

    $plugin_file = 'prof-designs-guardian/prof-designs-guardian.php';

    // Do not skip this while WP_INSTALLING is set: core's public wp-activate.php sets it and
    // still serves REST requests. Install-time database writes are skipped by the providers.
    //
    // A missing folder or a half-finished upload must not take the whole site down.
    try {
        if ( ! is_readable( WPMU_PLUGIN_DIR . '/' . $plugin_file ) ) {
            throw new RuntimeException( $plugin_file . ' is missing' );
        }

        require_once WPMU_PLUGIN_DIR . '/' . $plugin_file;
    } catch ( Throwable $e ) {
        // Line breaks in the message could forge extra log lines. The plugin's own log helper may not be loaded.
        $guardian_error = preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $e->getMessage() );
        error_log( '[Guardian] Not running: ' . $guardian_error );

        add_action( 'all_admin_notices', function () use ( $guardian_error ) {
            if ( current_user_can( 'manage_options' ) ) {
                echo '<div class="notice notice-error"><p><strong>Prof Designs Guardian is not running.</strong> Upload the <code>prof-designs-guardian</code> folder to <code>mu-plugins</code> again. Error: '
                     . esc_html( $guardian_error )
                     . '</p></div>';
            }
        } );

        return;
    }

    add_action( 'pre_current_active_plugins', function () use ( $plugin_file ) {
        global $plugins, $wp_list_table;

        // Ensure plugin.php functions are available
        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        $plugin_data = get_plugin_data( WPMU_PLUGIN_DIR . '/' . $plugin_file, false, false );

        if ( empty( $plugin_data['Name'] ) ) {
            $plugin_data['Name'] = $plugin_file;
        }

        $plugins['mustuse'][ $plugin_file ] = $plugin_data;
        $GLOBALS['totals']['mustuse']       = count( $plugins['mustuse'] );

        if ( $GLOBALS['status'] === 'mustuse' && isset( $wp_list_table ) && is_object( $wp_list_table ) ) {
            $wp_list_table->items = $plugins['mustuse'];
        }
    } );
