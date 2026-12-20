<?php
    /**
     * Privacy Service
     *
     * @package ProfDesigns\Guardian\Services
     */

    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Services;

    use ProfDesigns\Guardian\Application;

    /**
     * Class PrivacyService
     *
     * Closes the usual ways of discovering usernames and author details:
     *  - author archives (disabled by default) and `?author=N` lookups,
     *  - author name/URL in oEmbed responses,
     *  - the `comment-author-{nicename}` CSS class.
     *
     * Login, lost-password and authentication messages are left to the login security plugin (Wordfence).
     *
     * Configuration:
     *  - PROFDESIGNS_GUARDIAN_PRIVACY (bool, default true): set to false to turn the whole service off.
     *  - PROFDESIGNS_GUARDIAN_AUTHOR_ARCHIVES (bool, default false): set to true to keep author archives.
     *
     * @package ProfDesigns\Guardian\Services
     * @since   1.2.0
     */
    class PrivacyService {
        /**
         * The application instance
         *
         * @var Application
         */
        private Application $app;

        /**
         * PrivacyService constructor
         *
         * @param Application $app Application instance
         */
        public function __construct( Application $app ) {
            $this->app = $app;
        }

        /**
         * Whether the privacy service is enabled.
         *
         * @return bool
         */
        public function isEnabled(): bool {
            return ! defined( 'PROFDESIGNS_GUARDIAN_PRIVACY' ) || (bool) constant( 'PROFDESIGNS_GUARDIAN_PRIVACY' );
        }

        /**
         * Whether author archives stay available.
         *
         * @return bool
         */
        public function authorArchivesEnabled(): bool {
            return defined( 'PROFDESIGNS_GUARDIAN_AUTHOR_ARCHIVES' )
                   && (bool) constant( 'PROFDESIGNS_GUARDIAN_AUTHOR_ARCHIVES' );
        }

        /**
         * Turn author lookups into a 404 before the main query runs.
         *
         * Hooked to `request`. Setting the `error` query var to 404 makes WP_Query and
         * WP::send_headers() treat the request as not found, so the theme's 404 template
         * is used and redirect_canonical() never turns `?author=N` into `/author/{slug}/`.
         *
         *  - Author archives disabled: every author request (`author`, `author_name`, feeds) is a 404.
         *  - Author archives enabled: only numeric `?author=N` lookups are blocked, and only with
         *    pretty permalinks (with plain permalinks `?author=N` is the real archive URL).
         *    Users who can `list_users` are not affected.
         *
         * @param array $query_vars Parsed query variables.
         *
         * @return array
         */
        public function filterRequest( array $query_vars ): array {
            if ( is_admin() ) {
                return $query_vars;
            }

            $has_author_id   = isset( $query_vars['author'] ) && $query_vars['author'] !== '';
            $has_author_name = isset( $query_vars['author_name'] ) && $query_vars['author_name'] !== '';

            if ( ! $has_author_id && ! $has_author_name ) {
                return $query_vars;
            }

            if ( ! $this->authorArchivesEnabled() ) {
                return [ 'error' => '404' ];
            }

            if ( $has_author_id && get_option( 'permalink_structure' ) && ! current_user_can( 'list_users' ) ) {
                return [ 'error' => '404' ];
            }

            return $query_vars;
        }

        /**
         * Point author links to the home page when author archives are disabled.
         *
         * Hooked to `author_link`, so themes and plugins stop printing `/author/{slug}/`.
         *
         * @param string $link Author archive URL.
         *
         * @return string
         */
        public function filterAuthorLink( string $link ): string {
            return home_url( '/' );
        }

        /**
         * Remove the users provider from core XML sitemaps when author archives are disabled.
         *
         * @param mixed  $provider Sitemap provider instance.
         * @param string $name     Provider name.
         *
         * @return mixed False to remove the provider.
         */
        public function filterSitemapProvider( $provider, $name = '' ) {
            if ( $name === 'users' ) {
                return false;
            }

            return $provider;
        }

        /**
         * Remove author name and URL from oEmbed responses.
         *
         * @param mixed $data oEmbed response data.
         *
         * @return mixed
         */
        public function filterOembedResponse( $data ) {
            if ( is_array( $data ) ) {
                unset( $data['author_name'], $data['author_url'] );
            }

            return $data;
        }

        /**
         * Remove the `comment-author-{nicename}` class, which prints the user's login slug.
         *
         * @param mixed $classes Comment CSS classes.
         *
         * @return mixed
         */
        public function filterCommentClass( $classes ) {
            if ( ! is_array( $classes ) ) {
                return $classes;
            }

            return array_values( array_filter( $classes, static function ( $class ): bool {
                return ! is_string( $class ) || strpos( $class, 'comment-author-' ) !== 0;
            } ) );
        }
    }
