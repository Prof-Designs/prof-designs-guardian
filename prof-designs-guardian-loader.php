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
    require_once WPMU_PLUGIN_DIR . '/' . $plugin_file;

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
