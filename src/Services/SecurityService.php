<?php
    /**
     * Security Service
     *
     * @package ProfDesigns\Guardian\Services
     */

    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Services;

    use ProfDesigns\Guardian\Application;

    /**
     * Class SecurityService
     *
     * Provides security hardening by disabling file editors while still allowing
     * automatic updates. This is a safer alternative to DISALLOW_FILE_MODS which
     * blocks both editing AND updates.
     *
     * @package ProfDesigns\Guardian\Services
     * @since   1.0.0
     */
    class SecurityService {
        /**
         * Capabilities denied while lock mode is active.
         */
        public const LOCK_BLOCKED_CAPS = [
            // Intentionally keep activate_plugins allowed so admins can open Plugins list
            // and deactivate problematic plugins while install/update/delete remain locked.
            'install_plugins',
            'upload_plugins',
            'update_plugins',
            'delete_plugins',
            'install_themes',
            'upload_themes',
            'update_themes',
            'delete_themes',
            'update_core',
        ];

        /**
         * The application instance
         *
         * @var Application
         */
        protected Application $app;

        /**
         * SecurityService constructor
         *
         * @param Application $app Application instance
         */
        public function __construct( Application $app ) {
            $this->app = $app;
        }

        /**
         * Disable WordPress file editors
         *
         * @return void
         */
        public function disableFileEditors(): void {
            if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
                define( 'DISALLOW_FILE_EDIT', true );
            }
        }

        /**
         * Remove admin menu items for file editors
         *
         * @return void
         */
        public function removeEditorMenus(): void {
            remove_submenu_page( 'themes.php', 'theme-editor.php' );
            remove_submenu_page( 'plugins.php', 'plugin-editor.php' );

            if ( $this->isLockModsEnabled() ) {
                remove_submenu_page( 'index.php', 'update-core.php' );
                remove_submenu_page( 'plugins.php', 'plugin-install.php' );
                remove_submenu_page( 'themes.php', 'theme-install.php' );
            }
        }

        /**
         * Remove plugin installation/management capabilities from editor role
         *
         * @return void
         */
        public function removeEditorCapabilities(): void {
            $editor = get_role( 'editor' );
            if ( $editor ) {
                $editor->remove_cap( 'install_plugins' );
                $editor->remove_cap( 'activate_plugins' );
                $editor->remove_cap( 'update_plugins' );
                $editor->remove_cap( 'delete_plugins' );
                $editor->remove_cap( 'install_themes' );
                $editor->remove_cap( 'update_themes' );
                $editor->remove_cap( 'delete_themes' );
                prof_guardian_log( '[Guardian] Editor capabilities removed' );
            }
        }

        /**
         * Block access to update pages when modifications are locked
         *
         * @return void
         */
        public function blockUpdatePages(): void {
            if ( ! $this->isLockModsEnabled() ) {
                return;
            }

            global $pagenow;

            $blocked_pages = [
                'update-core.php',
                'plugin-install.php',
                'plugin-editor.php',
                'theme-install.php',
                'theme-editor.php',
                'update.php',
            ];

            if ( in_array( $pagenow, $blocked_pages, true ) ) {
                wp_die( esc_html__( 'Plugin and theme modifications are currently locked.', 'prof-designs-guardian' ), esc_html__( 'Access Denied', 'prof-designs-guardian' ), [ 'response' => 403 ] );
            }
        }

        /**
         * Hide locked UI elements when modifications are locked
         *
         * @return void
         */
        public function hideLockedUiElements(): void {
            if ( ! $this->isLockModsEnabled() ) {
                return;
            }

            echo '<style>
            .plugin-card-top .install-now,
            .plugin-action-buttons .button,
            #plugin_update_from_iframe,
            .update-link { display: none !important; }
        </style>';
        }

        /**
         * Remove plugin action links when modifications are locked
         *
         * @param array  $actions     Plugin action links
         * @param string $plugin_file Plugin file path
         *
         * @return array
         */
        public function removePluginActionLinks( array $actions, string $plugin_file ): array {
            if ( $this->isLockModsEnabled() ) {
                unset( $actions['delete'], $actions['edit'] );
            }

            return $actions;
        }

        /**
         * Remove theme action links when modifications are locked
         *
         * @param array $actions Theme action links
         * @param mixed $theme   Theme context passed by WordPress filter
         *
         * @return array
         */
        public function removeThemeActionLinks( array $actions, $theme = null ): array {
            if ( $this->isLockModsEnabled() ) {
                unset( $actions['delete'] );
            }

            return $actions;
        }

        /**
         * Remove updates menu from admin bar
         *
         * @param \WP_Admin_Bar $wp_admin_bar WordPress admin bar instance
         *
         * @return void
         */
        public function removeAdminBarUpdates( \WP_Admin_Bar $wp_admin_bar ): void {
            if ( $this->isLockModsEnabled() ) {
                $wp_admin_bar->remove_node( 'updates' );
            }
        }

        /**
         * Enforce lock mode through WordPress core's own file-modification switch.
         *
         * Hooked to `file_mod_allowed`. Core's map_meta_cap() asks
         * wp_is_file_mod_allowed( 'capability_update_core' ) for every capability in
         * LOCK_BLOCKED_CAPS and adds `do_not_allow` when it is false — exactly how
         * DISALLOW_FILE_MODS works. Unlike a `user_has_cap` filter this:
         *  - also binds multisite super admins (they honour `do_not_allow`);
         *  - leaves Site Health intact (`view_site_health_checks`, `update_https`);
         *  - leaves automatic updates intact (they use the `automatic_updater` context).
         *
         * The `install_plugins` context is used by the Connectors screen (WP 7.0+)
         * to hide plugin installation UI.
         *
         * @param mixed  $allowed Whether file modifications are allowed.
         * @param string $context The usage context.
         *
         * @return mixed
         */
        public function filterFileModAllowed( $allowed, $context = '' ) {
            if ( $this->isLockModsEnabled()
                 && in_array( $context, [ 'capability_update_core', 'install_plugins' ], true ) ) {
                return false;
            }

            return $allowed;
        }

        /**
         * Check if modifications lock is enabled
         *
         * @return bool
         */
        public function isLockModsEnabled(): bool {
            return ! defined( 'PROFDESIGNS_GUARDIAN_LOCK_MODS' ) || (bool) constant( 'PROFDESIGNS_GUARDIAN_LOCK_MODS' );
        }
    }
