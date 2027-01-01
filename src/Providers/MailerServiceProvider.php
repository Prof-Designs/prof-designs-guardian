<?php
    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Providers;

    use ProfDesigns\Guardian\Services\MailerService;

    if ( ! defined( 'ABSPATH' ) ) {
        exit;
    }

    /**
     * Registers and bootstraps mailer features
     *
     * @package ProfDesigns\Guardian\Providers
     * @since   1.0.0
     */
    class MailerServiceProvider extends ServiceProvider {
        /**
         * Register services in the container
         *
         * @return void
         */
        public function register(): void {
            $this->app->singleton( MailerService::class );
        }

        /**
         * Bootstrap services after registration
         *
         * @return void
         */
        public function boot(): void {
            // Activation email, scheduled once by SetupServiceProvider
            add_action( 'guardian_send_test_email', function () {
                /** @var MailerService $mailer */
                $mailer = $this->app->make( MailerService::class );
                $mailer->sendTestEmail();
            } );
        }
    }
