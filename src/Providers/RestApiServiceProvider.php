<?php
    /**
     * REST API Service Provider
     *
     * @package ProfDesigns\Guardian\Providers
     */

    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Providers;

    use ProfDesigns\Guardian\Services\RestApiService;

    /**
     * Class RestApiServiceProvider
     *
     * Registers and bootstraps the REST API lockdown
     *
     * @package ProfDesigns\Guardian\Providers
     * @since   1.2.0
     */
    class RestApiServiceProvider extends ServiceProvider {
        /**
         * Register services in the container
         *
         * @return void
         */
        public function register(): void {
            $this->app->singleton( RestApiService::class );
        }

        /**
         * Bootstrap services after registration
         *
         * @return void
         */
        public function boot(): void {
            /** @var RestApiService $restApi */
            $restApi = $this->app->make( RestApiService::class );

            if ( ! $restApi->isEnabled() ) {
                return;
            }

            // Late priority: a response short-circuited earlier by another plugin is still checked.
            add_filter( 'rest_pre_dispatch', [ $restApi, 'filterPreDispatch' ], 999, 3 );

            if ( $restApi->getMode() === RestApiService::MODE_PRIVATE ) {
                $restApi->removeDiscoveryLinks();
            }
        }
    }
