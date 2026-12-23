<?php
    /**
     * XML-RPC Service
     *
     * @package ProfDesigns\Guardian\Services
     */

    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Services;

    use ProfDesigns\Guardian\Application;

    /**
     * Class XmlRpcService
     *
     * Controls the XML-RPC API (xmlrpc.php).
     *
     * PROFDESIGNS_GUARDIAN_XMLRPC:
     *  - not defined / false (default): disabled. xmlrpc.php answers 403.
     *  - 'restricted': available, but without pingbacks (abused for DDoS and port scanning).
     *  - true: WordPress default behaviour.
     *
     * Login protection over XML-RPC is left to the login security plugin (Wordfence).
     *
     * @package ProfDesigns\Guardian\Services
     * @since   1.2.0
     */
    class XmlRpcService {
        public const MODE_DISABLED   = 'disabled';
        public const MODE_RESTRICTED = 'restricted';
        public const MODE_ENABLED    = 'enabled';

        /**
         * The application instance
         *
         * @var Application
         */
        protected Application $app;

        /**
         * XmlRpcService constructor
         *
         * @param Application $app Application instance
         */
        public function __construct( Application $app ) {
            $this->app = $app;
        }

        /**
         * Configured mode.
         *
         * Unknown values fall back to `disabled` so a typo never opens XML-RPC.
         *
         * @return string One of the MODE_* constants.
         */
        public function getMode(): string {
            $value = defined( 'PROFDESIGNS_GUARDIAN_XMLRPC' ) ? constant( 'PROFDESIGNS_GUARDIAN_XMLRPC' ) : false;

            if ( $value === true ) {
                return self::MODE_ENABLED;
            }

            if ( is_string( $value ) && strtolower( trim( $value ) ) === self::MODE_RESTRICTED ) {
                return self::MODE_RESTRICTED;
            }

            return self::MODE_DISABLED;
        }

        /**
         * Whether the current request is for xmlrpc.php.
         *
         * Core defines XMLRPC_REQUEST before loading WordPress, so this is reliable at mu-plugin load.
         *
         * @return bool
         */
        public function isXmlRpcRequest(): bool {
            return defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST;
        }

        /**
         * Answer an XML-RPC request with 403 and stop, before regular plugins load.
         *
         * The user agent is logged (debug log only) to show which client still needs XML-RPC.
         *
         * @return void
         */
        public function denyRequest(): void {
            $agent = isset( $_SERVER['HTTP_USER_AGENT'] ) && is_string( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : '-';
            prof_guardian_log( '[Guardian] Blocked XML-RPC request, user agent: ' . substr( $agent, 0, 200 ) );

            status_header( 403 );
            nocache_headers();
            header( 'Content-Type: text/plain; charset=utf-8' );
            echo 'XML-RPC is disabled on this site.';
            exit;
        }

        /**
         * Remove every XML-RPC method.
         *
         * Covers plugins that run the XML-RPC server through a URL other than xmlrpc.php.
         *
         * @param mixed $methods XML-RPC methods.
         *
         * @return array
         */
        public function removeAllMethods( $methods ): array {
            return [];
        }

        /**
         * Remove pingback methods.
         *
         * @param mixed $methods XML-RPC methods.
         *
         * @return mixed
         */
        public function removePingbackMethods( $methods ) {
            if ( is_array( $methods ) ) {
                unset( $methods['pingback.ping'], $methods['pingback.extensions.getPingbacks'] );
            }

            return $methods;
        }

        /**
         * Remove the X-Pingback response header.
         *
         * @param mixed $headers Response headers.
         *
         * @return mixed
         */
        public function removePingbackHeader( $headers ) {
            if ( is_array( $headers ) ) {
                unset( $headers['X-Pingback'] );
            }

            return $headers;
        }

        /**
         * Empty the pingback URL that themes print in <link rel="pingback">.
         *
         * @param mixed  $url  URL returned by get_bloginfo().
         * @param string $show Requested value.
         *
         * @return mixed
         */
        public function filterPingbackUrl( $url, $show = '' ) {
            return $show === 'pingback_url' ? '' : $url;
        }
    }
