<?php
    /**
     * Application Passwords Service
     *
     * @package ProfDesigns\Guardian\Services
     */

    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Services;

    use ProfDesigns\Guardian\Application;

    /**
     * Class ApplicationPasswordsService
     *
     * Controls WordPress Application Passwords (Basic auth for the REST API and XML-RPC).
     *
     * PROFDESIGNS_GUARDIAN_APP_PASSWORDS:
     *  - not defined / false (default): disabled for everyone. Logging in with them fails, the
     *    profile section, REST endpoints and authorize-application.php are unavailable.
     *  - true: WordPress default behaviour.
     *  - array or comma-separated string of user IDs / logins: only those users can create and
     *    use them (e.g. a dedicated MCP or integration account).
     *
     * Existing passwords are kept in user meta and work again once re-enabled.
     *
     * @package ProfDesigns\Guardian\Services
     * @since   1.2.0
     */
    class ApplicationPasswordsService {
        public const MODE_DISABLED = 'disabled';
        public const MODE_ENABLED = 'enabled';
        public const MODE_USERS = 'users';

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
        private ?array $allowedUsers = null;

        /**
         * ApplicationPasswordsService constructor
         *
         * @param Application $app Application instance
         */
        public function __construct( Application $app ) {
            $this->app = $app;
        }

        /**
         * Configured mode.
         *
         * @return string One of the MODE_* constants.
         */
        public function getMode(): string {
            if ( ! defined( 'PROFDESIGNS_GUARDIAN_APP_PASSWORDS' ) ) {
                return self::MODE_DISABLED;
            }

            $value = constant( 'PROFDESIGNS_GUARDIAN_APP_PASSWORDS' );

            if ( $value === true ) {
                return self::MODE_ENABLED;
            }

            // Decided from the constant alone: this runs at mu-plugin load, before regular
            // plugins can add `prof_guardian_app_passwords_allowed_users` callbacks.
            if ( $this->normalizeUsers( $this->configuredUsers() ) !== [] ) {
                return self::MODE_USERS;
            }

            return self::MODE_DISABLED;
        }

        /**
         * Users allowed to use Application Passwords in `users` mode.
         *
         * Sources, merged:
         *  - PROFDESIGNS_GUARDIAN_APP_PASSWORDS constant (array, or comma-separated string)
         *  - `prof_guardian_app_passwords_allowed_users` filter
         *
         * Each entry is a user ID ("5", 5) or a user login ("mcp-bot"), compared case-insensitively.
         *
         * @return string[]
         */
        public function getAllowedUsers(): array {
            if ( $this->allowedUsers !== null ) {
                return $this->allowedUsers;
            }

            /**
             * Filters the users allowed to use Application Passwords.
             *
             * Only applies when PROFDESIGNS_GUARDIAN_APP_PASSWORDS is an array or string.
             *
             * @param array $users User IDs or logins.
             */
            $users = apply_filters( 'prof_guardian_app_passwords_allowed_users', $this->configuredUsers() );

            $this->allowedUsers = $this->normalizeUsers( is_array( $users ) ? $users : [] );

            return $this->allowedUsers;
        }

        /**
         * Users listed in the constant (array, or comma-separated string).
         *
         * @return array
         */
        private function configuredUsers(): array {
            $configured = defined( 'PROFDESIGNS_GUARDIAN_APP_PASSWORDS' ) ? constant( 'PROFDESIGNS_GUARDIAN_APP_PASSWORDS' ) : [];

            if ( is_string( $configured ) ) {
                $configured = explode( ',', $configured );
            }

            if ( is_array( $configured ) ) {
                return $configured;
            }

            return [];
        }

        /**
         * Normalize user entries to lowercase strings (IDs or logins), dropping empty/invalid ones.
         *
         * @param array $users Raw entries.
         *
         * @return string[]
         */
        private function normalizeUsers( array $users ): array {
            $normalized = [];
            foreach ( $users as $user ) {
                if ( is_int( $user ) ) {
                    $user = (string) $user;
                }

                if ( ! is_string( $user ) ) {
                    continue;
                }

                $user = strtolower( trim( $user ) );
                if ( $user !== '' ) {
                    $normalized[] = $user;
                }
            }

            return array_values( array_unique( $normalized ) );
        }

        /**
         * Turn Application Passwords off site-wide.
         *
         * Hooked to `wp_is_application_passwords_available` in `disabled` mode.
         *
         * @param mixed $available Whether Application Passwords are available.
         *
         * @return bool
         */
        public function filterAvailable( $available ): bool {
            return false;
        }

        /**
         * Limit Application Passwords to allowlisted users.
         *
         * Hooked to `wp_is_application_passwords_available_for_user` in `users` mode.
         *
         * @param mixed $available Whether Application Passwords are available for the user.
         * @param mixed $user      WP_User being checked.
         *
         * @return bool
         */
        public function filterAvailableForUser( $available, $user = null ): bool {
            if ( ! $available || ! $user instanceof \WP_User ) {
                return false;
            }

            return $this->isUserAllowed( $user );
        }

        /**
         * Whether a user is on the allowlist.
         *
         * @param \WP_User $user User.
         *
         * @return bool
         */
        public function isUserAllowed( \WP_User $user ): bool {
            $allowed = $this->getAllowedUsers();

            return in_array( (string) $user->ID, $allowed, true )
                   || in_array( strtolower( (string) $user->user_login ), $allowed, true );
        }
    }
