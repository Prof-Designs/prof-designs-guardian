<?php
    /**
     * Security Service Provider
     *
     * @package ProfDesigns\Guardian\Providers
     */

    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Providers;

    use ProfDesigns\Guardian\Services\SecurityService;

    /**
     * Class SecurityServiceProvider
     *
     * Registers and bootstraps security features
     *
     * @package ProfDesigns\Guardian\Providers
     * @since   1.0.0
     */
    class SecurityServiceProvider extends ServiceProvider {
        /**
         * Register services in the container
         *
         * @return void
         */
        public function register(): void {
            $this->app->singleton( SecurityService::class );
        }

        /**
         * Bootstrap services after registration
         *
         * @return void
         */
        public function boot(): void {
            /** @var SecurityService $security */
            $security          = $this->app->make( SecurityService::class );
            $lock_mods_enabled = $security->isLockModsEnabled();

            // Disable file editors
            $security->disableFileEditors();

            // Enforce lock mode at capability level globally (admin, REST, AJAX and direct capability checks)
            // via core's file-modification switch — same mechanism as DISALLOW_FILE_MODS, minus auto-updates.
            if ( $lock_mods_enabled ) {
                add_filter( 'file_mod_allowed', [ $security, 'filterFileModAllowed' ], 10, 2 );
            }

            // Only run admin-specific hooks in admin context
            if ( is_admin() ) {
                if ( $lock_mods_enabled ) {
                    add_action( 'admin_init', [ $security, 'blockUpdatePages' ], 1 );
                }

                // Remove editor menus
                add_action( 'admin_menu', [ $security, 'removeEditorMenus' ], 999 );

                // Hide locked UI elements
                if ( $lock_mods_enabled ) {
                    add_action( 'admin_head', [ $security, 'hideLockedUiElements' ] );
                    add_filter( 'plugin_action_links', [ $security, 'removePluginActionLinks' ], 10, 2 );
                    add_filter( 'theme_action_links', [ $security, 'removeThemeActionLinks' ], 10, 2 );
                    add_action( 'admin_bar_menu', [ $security, 'removeAdminBarUpdates' ], 999 );
                }
            }

            // File upload filtering applies everywhere: form uploads, sideloads (REST raw-body
            // uploads, URL sideloads) and raw bits (XML-RPC media uploads).
            add_filter( 'wp_handle_upload_prefilter', [ $security, 'blockSuspiciousUploads' ] );
            add_filter( 'wp_handle_sideload_prefilter', [ $security, 'blockSuspiciousUploads' ] );
            add_filter( 'wp_upload_bits', [ $security, 'blockSuspiciousUploadBits' ] );
        }
    }
