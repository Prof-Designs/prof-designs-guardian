<?php
    /**
     * Helper functions for Prof Designs Guardian
     *
     * @package ProfDesigns\Guardian
     */

    declare( strict_types=1 );

    if ( ! function_exists( 'prof_guardian_log' ) ) {
        /**
         * Safe error logging that won't cause output
         *
         * @param string $message Log message
         *
         * @return void
         */
        function prof_guardian_log( string $message ): void {
            if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG || ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) {
                return;
            }

            // Collapse control characters so values like upload filenames can't forge extra log lines.
            error_log( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $message ) );
        }
    }

    if ( ! function_exists( 'guardian' ) ) {
        /**
         * Get the Guardian application instance
         *
         * @return \ProfDesigns\Guardian\Application
         */
        function guardian(): \ProfDesigns\Guardian\Application {
            return \ProfDesigns\Guardian\Application::getInstance();
        }
    }
