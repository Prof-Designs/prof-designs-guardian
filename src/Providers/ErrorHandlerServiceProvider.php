<?php
    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Providers;

    use ProfDesigns\Guardian\Services\ErrorHandlerService;
    use ProfDesigns\Guardian\Services\MailerService;

    if ( ! defined( 'ABSPATH' ) ) {
        exit;
    }

    /**
     * Registers and bootstraps error handling features
     *
     * @package ProfDesigns\Guardian\Providers
     * @since   1.0.0
     */
    class ErrorHandlerServiceProvider extends ServiceProvider {
        /**
         * Register services in the container
         *
         * @return void
         */
        public function register(): void {
            $this->app->singleton( ErrorHandlerService::class, function ( $app ) {
                return new ErrorHandlerService( $app->make( MailerService::class ) );
            } );
        }

        /**
         * Bootstrap services after registration
         *
         * @return void
         */
        public function boot(): void {
            /** @var ErrorHandlerService $errorHandler */
            $errorHandler = $this->app->make( ErrorHandlerService::class );

            // Register shutdown handler for fatal errors only.
            register_shutdown_function( [ $errorHandler, 'handleFatalError' ] );

            // WordPress's own handler runs first. If it runs out of memory as well, PHP skips this one.
            add_filter( 'recovery_mode_email_rate_limit', [ $errorHandler, 'makeRoomAfterMemoryError' ] );
            add_filter( 'wp_php_error_args', [ $errorHandler, 'makeRoomAfterMemoryError' ] );
        }
    }
