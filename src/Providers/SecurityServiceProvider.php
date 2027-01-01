<?php
    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Providers;

    use ProfDesigns\Guardian\Services\SecurityService;

    /**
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

            $security->disableFileEditors();

            // Enforce lock mode at capability level globally (admin, REST, AJAX and direct capability checks)
            // via core's file-modification switch: same mechanism as DISALLOW_FILE_MODS, without stopping auto-updates.
            if ( $lock_mods_enabled ) {
                add_filter( 'file_mod_allowed', [ $security, 'filterFileModAllowed' ], 10, 2 );
            }

            if ( is_admin() ) {
                if ( $lock_mods_enabled ) {
                    add_action( 'admin_init', [ $security, 'blockUpdatePages' ], 1 );
                }

                add_action( 'admin_menu', [ $security, 'removeEditorMenus' ], 999 );

                if ( $lock_mods_enabled ) {
                    add_action( 'admin_head', [ $security, 'hideLockedUiElements' ] );
                }
            }
        }
    }
