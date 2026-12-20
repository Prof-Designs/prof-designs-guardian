<?php
    /**
     * Privacy Service Provider
     *
     * @package ProfDesigns\Guardian\Providers
     */

    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Providers;

    use ProfDesigns\Guardian\Services\PrivacyService;

    /**
     * Class PrivacyServiceProvider
     *
     * Registers and bootstraps privacy / user-enumeration protection
     *
     * @package ProfDesigns\Guardian\Providers
     * @since   1.2.0
     */
    class PrivacyServiceProvider extends ServiceProvider {
        /**
         * Register services in the container
         *
         * @return void
         */
        public function register(): void {
            $this->app->singleton( PrivacyService::class );
        }

        /**
         * Bootstrap services after registration
         *
         * @return void
         */
        public function boot(): void {
            /** @var PrivacyService $privacy */
            $privacy = $this->app->make( PrivacyService::class );

            if ( ! $privacy->isEnabled() ) {
                return;
            }

            // Author archives and ?author=N lookups.
            add_filter( 'request', [ $privacy, 'filterRequest' ], 999 );

            if ( ! $privacy->authorArchivesEnabled() ) {
                add_filter( 'author_link', [ $privacy, 'filterAuthorLink' ], 999 );
                add_filter( 'wp_sitemaps_add_provider', [ $privacy, 'filterSitemapProvider' ], 10, 2 );
            }

            // Author details printed in public output.
            add_filter( 'oembed_response_data', [ $privacy, 'filterOembedResponse' ], 999 );
            add_filter( 'comment_class', [ $privacy, 'filterCommentClass' ], 999 );
        }
    }
