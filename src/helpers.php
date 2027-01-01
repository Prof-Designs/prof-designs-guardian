<?php
    /**
     * Helper functions for Prof Designs Guardian
     *
     * @package ProfDesigns\Guardian
     * @since   1.0.0
     */

    declare( strict_types=1 );

    if ( ! function_exists( 'prof_guardian_log' ) ) {
        /**
         * Write a line to WordPress's debug log, if both WP_DEBUG and WP_DEBUG_LOG are on
         *
         * @param string $message Log message.
         *
         * @return void
         */
        function prof_guardian_log( string $message ): void {
            if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG || ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) {
                return;
            }

            // Collapse control characters so values like error messages can't forge extra log lines.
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
