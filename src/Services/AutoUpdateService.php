<?php
    /**
     * Auto Updates Service
     *
     * @package ProfDesigns\Guardian\Services
     */

    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Services;

    use ProfDesigns\Guardian\Application;

    /**
     * Class AutoUpdateService
     *
     * Enables automatic updates for WordPress core, plugins, and themes.
     * Can be disabled via PROFDESIGNS_GUARDIAN_AUTO_UPDATES constant.
     *
     * @package ProfDesigns\Guardian\Services
     * @since   1.0.0
     */
    class AutoUpdateService {
        /**
         * The application instance
         *
         * @var Application
         */
        protected Application $app;

        /**
         * Identifies the pending auto-update suppression email.
         * Set by filterPluginThemeUpdateEmail(), consumed and cleared by suppressNextMail().
         *
         * @var array{to: string|array, subject: string}|null
         */
        private ?array $pendingSuppress = null;

        /**
         * AutoUpdateService constructor
         *
         * @param Application $app Application instance
         */
        public function __construct( Application $app ) {
            $this->app = $app;
        }

        /**
         * Check if auto-updates are enabled
         *
         * @return bool
         */
        public function isEnabled(): bool {
            // Keep semantics consistent with other Guardian feature flags.
            return ! ( defined( 'PROFDESIGNS_GUARDIAN_AUTO_UPDATES' )
                       && constant( 'PROFDESIGNS_GUARDIAN_AUTO_UPDATES' ) === false );
        }

        /**
         * Enable automatic plugin updates.
         *
         * Runs at priority 999 to ensure it fires after any plugin that opts out via
         * its own `auto_update_plugin` filter (e.g. Wordfence at priority 10 or 99).
         * Returns true — Guardian's purpose is to keep everything updated — except for
         * plugins explicitly excluded via getExcludedPlugins() and releases flagged as not
         * safe to auto-update, which always get false.
         *
         * @param mixed $update Whether to update (null = no decision yet, false = opted out).
         * @param mixed $item   Plugin update data object from the updates transient.
         *
         * @return bool
         */
        public function enablePluginUpdates( $update, $item = null ): bool {
            return ! $this->isReleaseStopped( $item ) && ! $this->isPluginExcluded( $item );
        }

        /**
         * Whether the update offer itself says it must not be installed automatically.
         *
         * Core turns `disable_autoupdate` into $update = false *before* the auto_update_*
         * filters run, so a priority-999 `true` would silently override it.
         *
         * @param mixed $item Update data object.
         *
         * @return bool
         */
        private function isReleaseStopped( $item ): bool {
            return is_object( $item ) && ! empty( $item->disable_autoupdate );
        }

        /**
         * Whether an earlier failure forbids this automatic core update.
         *
         * Same rules as Core_Upgrader::should_update_to_version(): never after a critical
         * failure (files may be half-copied), no `.1.next.minor` offer while still on the version
         * that failed to update, and not the same update again unless the failure was temporary.
         * Core clears the record after the next successful core update.
         *
         * @param mixed $item Core update offer object.
         *
         * @return bool
         */
        private function isCoreUpdateBlockedByFailure( $item ): bool {
            $failure = get_site_option( 'auto_core_update_failed' );
            if ( ! is_array( $failure ) ) {
                return false;
            }

            if ( ! empty( $failure['critical'] ) ) {
                return true;
            }

            // The remaining rules only apply while the site is still on the version that failed to update.
            if ( ! is_object( $item )
                 || ! isset( $item->current, $failure['current'] )
                 || get_bloginfo( 'version' ) !== $failure['current'] ) {
                return false;
            }

            // Placeholder minor offer: core refuses it whatever was attempted, even when a retry is allowed.
            if ( strpos( (string) $item->current, '.1.next.minor' ) !== false ) {
                return true;
            }

            return empty( $failure['retry'] )
                   && isset( $failure['attempted'] )
                   && $item->current === $failure['attempted'];
        }

        /**
         * Plugins excluded from automatic updates.
         *
         * Sources, merged:
         *  - PROFDESIGNS_GUARDIAN_AUTO_UPDATE_EXCLUDE constant (array, or comma-separated string)
         *  - `prof_guardian_auto_update_excluded_plugins` filter
         *
         * Each entry is a plugin basename ("woocommerce/woocommerce.php", "hello.php")
         * or a plugin folder name ("woocommerce").
         *
         * @return string[]
         */
        public function getExcludedPlugins(): array {
            $excluded = defined( 'PROFDESIGNS_GUARDIAN_AUTO_UPDATE_EXCLUDE' ) ? constant( 'PROFDESIGNS_GUARDIAN_AUTO_UPDATE_EXCLUDE' ) : [];

            if ( is_string( $excluded ) ) {
                $excluded = explode( ',', $excluded );
            }

            /**
             * Filters the plugins excluded from Guardian's forced automatic updates.
             *
             * @param string[] $excluded Plugin basenames ("dir/file.php") or folder names ("dir").
             */
            $excluded = apply_filters( 'prof_guardian_auto_update_excluded_plugins', is_array( $excluded ) ? $excluded : [] );

            if ( ! is_array( $excluded ) ) {
                return [];
            }

            $normalized = [];
            foreach ( $excluded as $entry ) {
                if ( ! is_string( $entry ) ) {
                    continue;
                }

                $entry = trim( str_replace( '\\', '/', $entry ), " \t\n\r\0\x0B/" );
                if ( $entry !== '' ) {
                    $normalized[] = $entry;
                }
            }

            return array_values( array_unique( $normalized ) );
        }

        /**
         * Whether a plugin update item is excluded from automatic updates.
         *
         * Matches primarily on $item->plugin (the basename, plus its folder), which core
         * sets both during the update run and on the Plugins screen. $item->slug is also
         * matched as a fallback for third-party updaters that omit `plugin`; it is empty
         * on the Plugins screen for plugins not hosted on WordPress.org.
         *
         * @param mixed $item Plugin update data object.
         *
         * @return bool
         */
        protected function isPluginExcluded( $item ): bool {
            if ( ! is_object( $item ) ) {
                return false;
            }

            $candidates = [];

            if ( ! empty( $item->plugin ) && is_string( $item->plugin ) ) {
                $candidates[] = $item->plugin;
                if ( strpos( $item->plugin, '/' ) !== false ) {
                    $candidates[] = dirname( $item->plugin );
                }
            }

            if ( ! empty( $item->slug ) && is_string( $item->slug ) ) {
                $candidates[] = $item->slug;
            }

            if ( empty( $candidates ) ) {
                return false;
            }

            return (bool) array_intersect( $candidates, $this->getExcludedPlugins() );
        }

        /**
         * Enable automatic theme updates.
         *
         * Runs at priority 999 to override any theme opt-outs.
         * Returns true, except for releases flagged as not safe to auto-update.
         *
         * @param mixed $update Whether to update (null = no decision yet, false = opted out).
         * @param mixed $item   Theme update data object from the updates transient.
         *
         * @return bool
         */
        public function enableThemeUpdates( $update, $item = null ): bool {
            return ! $this->isReleaseStopped( $item );
        }

        /**
         * Enable automatic core updates.
         *
         * Returns true (all core updates, including major) unless the site owner set
         * WP_AUTO_UPDATE_CORE explicitly in wp-config.php. Core converts that constant into
         * $update *before* this filter runs, so a priority-999 `true` would silently
         * override it; when the constant is defined, core's own decision is kept.
         * Releases flagged as not safe to auto-update and updates blocked by an earlier
         * failure are never forced.
         * AUTOMATIC_UPDATER_DISABLED is honoured by core before the filter is reached.
         *
         * @param mixed $update Whether to update (null = no decision yet, false = opted out).
         * @param mixed $item   Core update offer object from the updates transient.
         *
         * @return bool
         */
        public function enableCoreUpdates( $update, $item = null ): bool {
            if ( defined( 'WP_AUTO_UPDATE_CORE' ) ) {
                return (bool) $update;
            }

            return ! $this->isReleaseStopped( $item ) && ! $this->isCoreUpdateBlockedByFailure( $item );
        }

        /**
         * Log failed items from an automatic update run.
         *
         * Hooked to `automatic_updates_complete`. Silent on a clean run;
         * writes one `[Guardian][AutoUpdate] FAILED` line per failed item.
         * Each result object contains:
         *   $result->name   — human-readable package name
         *   $result->item   — update data (new_version, slug, …)
         *   $result->result — true on success, WP_Error or false on failure
         *
         * @param array $results Keyed by type ('plugin','theme','core','translation').
         *
         * @return void
         */
        public function logAutoUpdateResults( array $results ): void {
            $labels = [ 'plugin' => 'Plugin', 'theme' => 'Theme', 'core' => 'Core', 'translation' => 'Translation' ];
            $failed = [];

            foreach ( $labels as $type => $label ) {
                if ( empty( $results[ $type ] ) ) {
                    continue;
                }
                foreach ( $results[ $type ] as $result ) {
                    if ( is_wp_error( $result->result ) || $result->result === false ) {
                        $version  = isset( $result->item->new_version ) ? ' v' . $result->item->new_version : '';
                        $failed[] = sprintf( '%s: %s%s', $label, $result->name, $version );
                    }
                }
            }

            foreach ( $failed as $entry ) {
                prof_guardian_log( '[Guardian][AutoUpdate] FAILED ' . $entry );
            }
        }

        /**
         * Filter core auto-update emails
         *
         * Preserve emails for failures and critical updates, suppress success emails
         *
         * @param bool   $send        Whether to send the email
         * @param string $type        The type of email being sent
         * @param object $core_update The update offer that was attempted
         * @param mixed  $result      The update result
         *
         * @return bool
         */
        public function filterCoreUpdateEmail( bool $send, string $type, $core_update, $result ): bool {
            // Always send failure and critical update emails
            if ( $type === 'fail' || $type === 'critical' ) {
                return true;
            }

            // Send if update resulted in error
            if ( is_wp_error( $result ) || $result === false ) {
                return true;
            }

            // Suppress success emails
            return false;
        }

        /**
         * Filter plugin/theme auto-update emails from the shared core filter.
         *
         * WordPress fires `auto_plugin_theme_update_email` with the email array as the
         * first argument (since WP 5.5). $type is 'success', 'fail', or 'mixed'.
         * Suppress success-only emails; preserve notifications when any update fails.
         *
         * Note: $email is untyped because an earlier filter callback may have returned
         * false to disable the email; passing that through a strict array hint would
         * throw a TypeError.
         *
         * @param mixed  $email              Email data passed to wp_mail() {to, subject, body, headers}, or false.
         * @param string $type               Update outcome: 'success', 'fail', or 'mixed'.
         * @param array  $successful_updates Successful update result items.
         * @param array  $failed_updates     Failed update result items.
         *
         * @return mixed
         */
        public function filterPluginThemeUpdateEmail( $email, string $type, array $successful_updates, array $failed_updates ) {
            // Only suppress when we have an actual email array and the run was success-only.
            // Uses pre_wp_mail to short-circuit wp_mail() before PHPMailer runs,
            // avoiding spurious wp_mail_failed triggers.
            if ( $type === 'success' && is_array( $email ) && isset( $email['to'], $email['subject'] ) ) {
                $this->pendingSuppress = [
                    'to'      => $email['to'],
                    'subject' => $email['subject'],
                ];
                add_filter( 'pre_wp_mail', [ $this, 'suppressNextMail' ], 1, 2 );
            }

            return $email;
        }

        /**
         * Short-circuit the next wp_mail() call and immediately self-remove.
         *
         * Registered at priority 1 by filterPluginThemeUpdateEmail() when a
         * success-only auto-update email should be suppressed. The call is matched
         * against the to/subject captured when the filter was registered; if the
         * email does not match, the filter stays registered and passes $return
         * through unchanged so the next wp_mail() call is checked.
         *
         * Returns $return ?? true on a match: preserves any existing non-null
         * $return set by a prior pre_wp_mail callback rather than overriding it.
         *
         * @param mixed $return Current pre-emption value (null = not yet intercepted).
         * @param array $atts   wp_mail() arguments {to, subject, message, headers, attachments}.
         *
         * @return mixed True when we suppress; original $return otherwise.
         */
        public function suppressNextMail( $return, array $atts ) {
            if ( $this->pendingSuppress === null ) {
                remove_filter( 'pre_wp_mail', [ $this, 'suppressNextMail' ], 1 );

                return $return;
            }

            // Only suppress if this is the exact email we targeted.
            // Normalize 'to' via wp_parse_list() on both sides: wp_mail() accepts a
            // string or array and may reformat the value between filter and send.
            $pending_to = array_map( 'trim', wp_parse_list( $this->pendingSuppress['to'] ) );
            $atts_to    = array_map( 'trim', wp_parse_list( $atts['to'] ?? '' ) );

            if ( $atts_to !== $pending_to
                 || (string) ( $atts['subject'] ?? '' ) !== (string) $this->pendingSuppress['subject'] ) {
                // Not our email — leave filter registered so the next wp_mail() is checked.
                return $return;
            }

            // Matched — suppress and clean up.
            remove_filter( 'pre_wp_mail', [ $this, 'suppressNextMail' ], 1 );
            $this->pendingSuppress = null;

            return $return ?? true;
        }
    }