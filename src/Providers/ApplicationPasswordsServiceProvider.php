<?php
    /**
     * Application Passwords Service Provider
     *
     * @package ProfDesigns\Guardian\Providers
     */

    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Providers;

    use ProfDesigns\Guardian\Services\ApplicationPasswordsService;

    /**
     * Class ApplicationPasswordsServiceProvider
     *
     * Registers and bootstraps Application Passwords control
     *
     * @package ProfDesigns\Guardian\Providers
     * @since   1.2.0
     */
    class ApplicationPasswordsServiceProvider extends ServiceProvider {
        /**
         * Register services in the container
         *
         * @return void
         */
        public function register(): void {
            $this->app->singleton( ApplicationPasswordsService::class );
        }

        /**
         * Bootstrap services after registration
         *
         * @return void
         */
        public function boot(): void {
            /** @var ApplicationPasswordsService $appPasswords */
            $appPasswords = $this->app->make( ApplicationPasswordsService::class );

            // Late priority so other plugins cannot switch them back on.
            switch ( $appPasswords->getMode() ) {
                case ApplicationPasswordsService::MODE_DISABLED:
                    add_filter( 'wp_is_application_passwords_available', [ $appPasswords, 'filterAvailable' ], 999 );
                    break;

                case ApplicationPasswordsService::MODE_USERS:
                    add_filter( 'wp_is_application_passwords_available_for_user', [
                        $appPasswords,
                        'filterAvailableForUser',
                    ], 999, 2 );
                    break;
            }
        }
    }
