<?php
    /**
     * XML-RPC Service Provider
     *
     * @package ProfDesigns\Guardian\Providers
     */

    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Providers;

    use ProfDesigns\Guardian\Services\XmlRpcService;

    /**
     * Class XmlRpcServiceProvider
     *
     * Registers and bootstraps XML-RPC control
     *
     * @package ProfDesigns\Guardian\Providers
     * @since   1.2.0
     */
    class XmlRpcServiceProvider extends ServiceProvider {
        /**
         * Register services in the container
         *
         * @return void
         */
        public function register(): void {
            $this->app->singleton( XmlRpcService::class );
        }

        /**
         * Bootstrap services after registration
         *
         * @return void
         */
        public function boot(): void {
            /** @var XmlRpcService $xmlRpc */
            $xmlRpc = $this->app->make( XmlRpcService::class );
            $mode   = $xmlRpc->getMode();

            if ( $mode === XmlRpcService::MODE_ENABLED ) {
                return;
            }

            // Pingbacks are off in both remaining modes, so stop advertising them.
            add_filter( 'wp_headers', [ $xmlRpc, 'removePingbackHeader' ], 999 );
            add_filter( 'bloginfo_url', [ $xmlRpc, 'filterPingbackUrl' ], 999, 2 );

            if ( $mode === XmlRpcService::MODE_RESTRICTED ) {
                add_filter( 'xmlrpc_methods', [ $xmlRpc, 'removePingbackMethods' ], 999 );

                return;
            }

            if ( $xmlRpc->isXmlRpcRequest() ) {
                $xmlRpc->denyRequest();
            }

            add_filter( 'xmlrpc_enabled', '__return_false', PHP_INT_MAX );
            add_filter( 'xmlrpc_methods', [ $xmlRpc, 'removeAllMethods' ], PHP_INT_MAX );
            remove_action( 'wp_head', 'rsd_link' );
        }
    }
