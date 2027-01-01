<?php
    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Services;

    /**
     * Disables the file editors and, in lock mode, manual plugin and theme changes
     *
     * Unlike with DISALLOW_FILE_MODS, automatic updates keep working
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
         * Disable the WordPress file editors
         *
         * @return void
         */
        public function disableFileEditors(): void {
            if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
                define( 'DISALLOW_FILE_EDIT', true );
            }
        }

        /**
         * Remove the menu items of the file editors and, in lock mode, of the install and update pages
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
         * Remove plugin and theme capabilities from the Editor role
         *
         * On purpose: before Guardian takes over a site, a role plugin may have given them to editors,
         * who don't need them.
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
         * Block the install, update and editor pages while lock mode is active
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
         * Hide install and update buttons that other plugins print on their own screens.
         *
         * WordPress hides its own ones, because nobody has the capabilities while lock mode is active.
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
         * Block the file editors, and enforce lock mode, through WordPress core's own file-modification switch.
         *
         * The theme and plugin editors (`capability_edit_themes` context) are denied with or without
         * lock mode, because wp-config.php can set DISALLOW_FILE_EDIT to false.
         *
         * Hooked to `file_mod_allowed`. Core's map_meta_cap() asks
         * wp_is_file_mod_allowed( 'capability_update_core' ) for every capability in
         * LOCK_BLOCKED_CAPS and adds `do_not_allow` when it is false, exactly how
         * DISALLOW_FILE_MODS works. Unlike a `user_has_cap` filter this:
         * - also binds multisite super admins (they honour `do_not_allow`);
         * - leaves Site Health intact (`view_site_health_checks`, `update_https`);
         * - leaves automatic updates intact (they use the `automatic_updater` context).
         *
         * The `install_plugins` context is used by the Connectors screen (WP 7.0+)
         * to hide plugin installation UI.
         *
         * @param mixed  $allowed Whether file modifications are allowed.
         * @param string $context The usage context.
         *
         * @return mixed
         */
        public function filterFileModAllowed( $allowed, string $context = '' ) {
            if ( $context === 'capability_edit_themes' ) {
                return false;
            }

            if ( $this->isLockModsEnabled()
                 && in_array( $context, [ 'capability_update_core', 'install_plugins' ], true ) ) {
                return false;
            }

            return $allowed;
        }

        /**
         * Check if lock mode is enabled
         *
         * @return bool
         */
        public function isLockModsEnabled(): bool {
            return ! defined( 'PROFDESIGNS_GUARDIAN_LOCK_MODS' ) || (bool) constant( 'PROFDESIGNS_GUARDIAN_LOCK_MODS' );
        }
    }
