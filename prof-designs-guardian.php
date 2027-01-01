<?php
    /**
     * Plugin Name: Prof Designs Guardian
     * Plugin URI: https://profdesigns.com/
     * Description: Lightweight WordPress Maintenance & Monitoring. Provides automatic updates, error handling, and
     * health checks for your website. Version: 1.2.0-RC.1
     *
     * Author: Prof Designs
     * Author URI: https://profdesigns.com
     *
     * License: GPL3
     * License URI: https://www.gnu.org/licenses/gpl-3.0.html
     *
     * Requires at least: 5.7
     * Requires PHP: 7.4
     *
     * @package ProfDesigns\Guardian
     * @since   1.0.0
     */

    declare( strict_types=1 );

    use ProfDesigns\Guardian\Application;
    use ProfDesigns\Guardian\Providers\SetupServiceProvider;
    use ProfDesigns\Guardian\Providers\SecurityServiceProvider;
    use ProfDesigns\Guardian\Providers\AutoUpdateServiceProvider;
    use ProfDesigns\Guardian\Providers\ErrorHandlerServiceProvider;
    use ProfDesigns\Guardian\Providers\HealthCheckServiceProvider;
    use ProfDesigns\Guardian\Providers\MailerServiceProvider;

    if ( ! defined( 'ABSPATH' ) ) {
        exit;
    }

    // Load the Composer autoloader
    if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
        require_once __DIR__ . '/vendor/autoload.php';
    } else {
        // Fallback: load the classes without Composer.
        spl_autoload_register( function ( $class ) {
            $prefix   = 'ProfDesigns\\Guardian\\';
            $base_dir = __DIR__ . '/src/';

            $len = strlen( $prefix );
            if ( strncmp( $prefix, $class, $len ) !== 0 ) {
                return;
            }

            $relative_class = substr( $class, $len );
            $file           = $base_dir . str_replace( '\\', '/', $relative_class ) . '.php';

            if ( file_exists( $file ) ) {
                require $file;
            }
        } );

        // Composer would load this file by itself
        require_once __DIR__ . '/src/helpers.php';
    }

    /**
     * Bootstrap the Guardian application
     *
     * @return Application
     */
    function prof_guardian_bootstrap(): Application {
        $app = Application::getInstance();

        $providers = [
            MailerServiceProvider::class,
            SecurityServiceProvider::class,
            AutoUpdateServiceProvider::class,
            ErrorHandlerServiceProvider::class,
            HealthCheckServiceProvider::class,
            SetupServiceProvider::class,
        ];

        foreach ( $providers as $provider ) {
            $app->register( $provider );
        }

        $app->boot();

        return $app;
    }

    prof_guardian_bootstrap();
