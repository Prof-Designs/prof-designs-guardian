<?php
    /**
     * REST API Lockdown Service
     *
     * @package ProfDesigns\Guardian\Services
     */

    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Services;

    use ProfDesigns\Guardian\Application;

    /**
     * Class RestApiService
     *
     * Locks the WordPress REST API to authenticated users.
     *
     * Modes (PROFDESIGNS_GUARDIAN_REST_MODE):
     *  - `private` (default): every route requires an authenticated user of this site, except
     *    routes explicitly allowlisted (none by default). Unauthenticated requests get 403.
     *  - `restricted`: only user routes (/wp/v2/users*) are closed; everything else is unchanged.
     *  - `open`: Guardian does not touch the REST API.
     *
     * In every mode except `open`, user routes are limited to accounts that can author content
     * or manage users; any site user may read their own profile (/wp/v2/users/me).
     *
     * Authenticated requests (cookie + nonce, Application Passwords) are evaluated with the
     * authenticated user, so the block editor and API/MCP clients keep working.
     *
     * @package ProfDesigns\Guardian\Services
     * @since   1.2.0
     */
    class RestApiService {
        public const MODE_OPEN = 'open';
        public const MODE_RESTRICTED = 'restricted';
        public const MODE_PRIVATE = 'private';

        /**
         * Core user routes: list, single user, current user and their sub-routes.
         */
        public const USERS_ROUTE = 'wp/v2/users';

        /**
         * The current user's own profile (and its Application Passwords sub-routes).
         */
        public const USERS_SELF_ROUTE = 'wp/v2/users/me';

        /**
         * The application instance
         *
         * @var Application
         */
        private Application $app;

        /**
         * Per-request cache of the normalized allowlist.
         *
         * @var string[]|null
         */
        private ?array $allowedRoutes = null;

        /**
         * RestApiService constructor
         *
         * @param Application $app Application instance
         */
        public function __construct( Application $app ) {
            $this->app = $app;
        }

        /**
         * Configured lockdown mode.
         *
         * Unknown values fall back to `private` so a typo never opens the API.
         *
         * @return string One of the MODE_* constants.
         */
        public function getMode(): string {
            if ( ! defined( 'PROFDESIGNS_GUARDIAN_REST_MODE' ) ) {
                return self::MODE_PRIVATE;
            }

            $mode = constant( 'PROFDESIGNS_GUARDIAN_REST_MODE' );
            $mode = is_string( $mode ) ? strtolower( trim( $mode ) ) : '';

            if ( in_array( $mode, [ self::MODE_OPEN, self::MODE_RESTRICTED, self::MODE_PRIVATE ], true ) ) {
                return $mode;
            }

            return self::MODE_PRIVATE;
        }

        /**
         * Whether Guardian filters REST requests at all.
         *
         * @return bool
         */
        public function isEnabled(): bool {
            return $this->getMode() !== self::MODE_OPEN;
        }

        /**
         * Route prefixes reachable without authentication. Empty by default.
         *
         * Sources, merged:
         *  - PROFDESIGNS_GUARDIAN_REST_ALLOW constant (array, or comma-separated string)
         *  - `prof_guardian_rest_allowed_routes` filter
         *
         * Each entry is a namespace ("contact-form-7/v1") or a route prefix ("wc/store/v1/cart").
         * A prefix matches whole path segments only: "wc/store" matches "wc/store/v1/cart",
         * not "wc/storefront".
         *
         * @return string[]
         */
        public function getAllowedRoutes(): array {
            if ( $this->allowedRoutes !== null ) {
                return $this->allowedRoutes;
            }

            $configured = defined( 'PROFDESIGNS_GUARDIAN_REST_ALLOW' ) ? constant( 'PROFDESIGNS_GUARDIAN_REST_ALLOW' ) : [];

            if ( is_string( $configured ) ) {
                $configured = explode( ',', $configured );
            }

            $routes = is_array( $configured ) ? $configured : [];

            /**
             * Filters the REST route prefixes that stay reachable without authentication.
             *
             * @param string[] $routes Namespaces or route prefixes, without the leading slash.
             */
            $routes = apply_filters( 'prof_guardian_rest_allowed_routes', $routes );

            $normalized = [];
            if ( is_array( $routes ) ) {
                foreach ( $routes as $route ) {
                    if ( ! is_string( $route ) ) {
                        continue;
                    }

                    $route = $this->normalizeRoute( $route );
                    if ( $route !== '' ) {
                        $normalized[] = $route;
                    }
                }
            }

            $this->allowedRoutes = array_values( array_unique( $normalized ) );

            return $this->allowedRoutes;
        }

        /**
         * Block disallowed REST requests before they reach a handler.
         *
         * Hooked to `rest_pre_dispatch` at a late priority, so a response short-circuited by
         * another plugin cannot bypass the lockdown. Also runs for each sub-request of
         * `/batch/v1` and for `_embed` links, which core dispatches through the same filter.
         *
         * Only external REST requests (REST_REQUEST) are filtered; internal `rest_do_request()`
         * calls made while rendering a normal page are left alone.
         *
         * @param mixed            $result  Response to replace the requested one, or null.
         * @param \WP_REST_Server  $server  Server instance.
         * @param \WP_REST_Request $request Request used to generate the response.
         *
         * @return mixed
         */
        public function filterPreDispatch( $result, $server = null, $request = null ) {
            if ( ! $request instanceof \WP_REST_Request || is_wp_error( $result ) ) {
                return $result;
            }

            if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
                return $result;
            }

            $mode    = $this->getMode();
            $allowed = $this->isRequestAllowed( $request );

            /**
             * Filters whether Guardian lets a REST request through.
             *
             * @param bool             $allowed Whether the request is allowed.
             * @param \WP_REST_Request $request The request.
             * @param string           $mode    Current lockdown mode.
             */
            if ( (bool) apply_filters( 'prof_guardian_rest_allow_request', $allowed, $request, $mode ) ) {
                return $result;
            }

            prof_guardian_log( sprintf( '[Guardian] Blocked REST request (%s mode): %s %s', $mode, $request->get_method(), $request->get_route() ) );

            return new \WP_Error( 'prof_guardian_rest_forbidden', __( 'REST API access is restricted.', 'prof-designs-guardian' ), [ 'status' => 403 ] );
        }

        /**
         * Whether a REST request passes the current lockdown mode.
         *
         * @param \WP_REST_Request $request The request.
         *
         * @return bool
         */
        public function isRequestAllowed( \WP_REST_Request $request ): bool {
            $mode = $this->getMode();

            if ( $mode === self::MODE_OPEN ) {
                return true;
            }

            $route = $this->normalizeRoute( $request->get_route() );

            if ( $this->routeMatchesAny( $route, $this->getAllowedRoutes() ) ) {
                return true;
            }

            // User routes leak login slugs and display names. Own profile: any site user.
            // Listing/viewing others: only accounts that author content (the block editor's
            // author selector) or manage users — subscribers and customers are excluded.
            if ( $this->routeMatches( $route, self::USERS_ROUTE ) ) {
                if ( $this->routeMatches( $route, self::USERS_SELF_ROUTE ) ) {
                    return $this->isSiteUser();
                }

                return $this->isSiteUser()
                       && ( current_user_can( 'list_users' ) || current_user_can( 'edit_posts' ) );
            }

            if ( $mode === self::MODE_PRIVATE ) {
                return $this->isSiteUser();
            }

            return true;
        }

        /**
         * Remove REST API discovery links from the front end (private mode).
         *
         * @return void
         */
        public function removeDiscoveryLinks(): void {
            remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
            remove_action( 'template_redirect', 'rest_output_link_header', 11 );
            remove_action( 'xmlrpc_rsd_apis', 'rest_output_rsd' );
        }

        /**
         * Whether the current user is authenticated and belongs to this site.
         *
         * On multisite a network account that is not a member of the current site does not count.
         *
         * @return bool
         */
        protected function isSiteUser(): bool {
            if ( ! is_user_logged_in() ) {
                return false;
            }

            if ( ! is_multisite() ) {
                return true;
            }

            return is_super_admin() || is_user_member_of_blog();
        }

        /**
         * Normalize a route for comparison.
         *
         * Core matches routes case-insensitively, so compare lowercased; decode, collapse
         * duplicate slashes and strip the outer slashes.
         *
         * @param string $route Route, e.g. "/wp/v2/users/1".
         *
         * @return string Route without leading/trailing slash, e.g. "wp/v2/users/1".
         */
        protected function normalizeRoute( string $route ): string {
            $route = strtolower( rawurldecode( str_replace( '\\', '/', $route ) ) );
            $route = (string) preg_replace( '#/+#', '/', $route );

            return trim( $route, " \t\n\r\0\x0B/" );
        }

        /**
         * Whether a route equals a prefix or sits below it on a segment boundary.
         *
         * @param string $route  Normalized route.
         * @param string $prefix Normalized prefix.
         *
         * @return bool
         */
        protected function routeMatches( string $route, string $prefix ): bool {
            return $route === $prefix || strpos( $route, $prefix . '/' ) === 0;
        }

        /**
         * Whether a route matches any of the given prefixes.
         *
         * @param string   $route    Normalized route.
         * @param string[] $prefixes Normalized prefixes.
         *
         * @return bool
         */
        protected function routeMatchesAny( string $route, array $prefixes ): bool {
            foreach ( $prefixes as $prefix ) {
                if ( $this->routeMatches( $route, $prefix ) ) {
                    return true;
                }
            }

            return false;
        }
    }
