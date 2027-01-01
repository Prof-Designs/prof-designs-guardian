<?php
    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Contracts;

    /**
     * Contract for all service providers.
     *
     * @package ProfDesigns\Guardian\Contracts
     * @since   1.0.0
     */
    interface ServiceProvider {
        /**
         * Register services in the container
         *
         * @return void
         */
        public function register(): void;

        /**
         * Bootstrap services after registration
         *
         * @return void
         */
        public function boot(): void;
    }
