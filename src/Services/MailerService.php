<?php
    /**
     * Mailer Service
     *
     * @package ProfDesigns\Guardian\Services
     */

    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Services;

    use PHPMailer\PHPMailer\PHPMailer;
    use ProfDesigns\Guardian\Application;

    /**
     * Class MailerService
     *
     * Handles email notifications with rate limiting
     *
     * @package ProfDesigns\Guardian\Services
     * @since   1.0.0
     */
    class MailerService {
        /**
         * The application instance
         *
         * @var Application
         */
        private Application $app;

        /**
         * Throttle window in seconds (24 hours)
         */
        private const THROTTLE_WINDOW = 86400;

        /**
         * Prefix for fatal-error throttle types.
         */
        private const FATAL_ERROR_THROTTLE_PREFIX = 'fatal_error_';

        /**
         * Option key storing fatal-error throttle timestamps keyed by hash.
         */
        private const FATAL_ERROR_THROTTLE_OPTION = 'prof_guardian_email_last_fatal_errors';

        /**
         * Maximum distinct fatal-error emails per throttle window (global anti-flood cap).
         */
        private const FATAL_ERROR_MAX_PER_WINDOW = 25;

        /**
         * Option key storing the timestamp until which no other request may send an email.
         */
        private const BLOCKED_UNTIL_OPTION = 'prof_guardian_email_blocked_until';

        /**
         * Pause for all Guardian emails after a failed send, in seconds (15 minutes).
         */
        private const FAILURE_PAUSE = 900;

        /**
         * Longest wait for an SMTP server to answer, in seconds (PHPMailer's default is 300).
         */
        private const SMTP_TIMEOUT = 15;

        /**
         * MailerService constructor
         *
         * @param Application $app Application instance
         */
        public function __construct( Application $app ) {
            $this->app = $app;
        }

        /**
         * Check if emails are enabled
         *
         * @return bool
         */
        public function isEnabled(): bool {
            // Allow disabling emails by setting PROFDESIGNS_GUARDIAN_EMAIL to false.
            return ! ( defined( 'PROFDESIGNS_GUARDIAN_EMAIL' ) && constant( 'PROFDESIGNS_GUARDIAN_EMAIL' ) === false );
        }

        /**
         * Resolve notification recipient email.
         *
         * - If PROFDESIGNS_GUARDIAN_EMAIL is a valid non-empty string, use it.
         * - Otherwise fall back to admin_email.
         *
         * @return string|null
         */
        public function getRecipientEmail(): ?string {
            $configured_email = defined( 'PROFDESIGNS_GUARDIAN_EMAIL' ) ? constant( 'PROFDESIGNS_GUARDIAN_EMAIL' ) : null;

            if ( is_string( $configured_email )
                 && $configured_email !== ''
                 && is_email( $configured_email ) ) {
                return $configured_email;
            }

            $admin_email = get_option( 'admin_email' );
            if ( is_string( $admin_email ) && $admin_email !== '' && is_email( $admin_email ) ) {
                return $admin_email;
            }

            return null;
        }

        /**
         * Site name as plain text for email subjects and bodies.
         *
         * get_bloginfo( 'name' ) is HTML-escaped (e.g. "&amp;"); emails are plain text,
         * so decode it the same way WordPress core does for its own notifications.
         *
         * @return string
         */
        public function getSiteName(): string {
            return wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
        }

        /**
         * Send email with throttling
         *
         * During an outage every request can fail and want to send an alert, so only one
         * request at a time may talk to the mail server, and a failed send pauses all emails.
         *
         * @param string $to      Recipient email address
         * @param string $subject Email subject
         * @param string $message Email message
         * @param string $type    Email type for throttling
         *
         * @return bool
         */
        public function send( string $to, string $subject, string $message, string $type = 'general' ): bool {
            if ( ! $this->isEnabled() ) {
                prof_guardian_log( '[Guardian] Email notifications disabled' );

                return false;
            }

            // Check throttle
            if ( $this->isThrottled( $type ) ) {
                prof_guardian_log( "[Guardian] Email throttled: {$type}" );

                return false;
            }

            if ( ! $this->claimSending() ) {
                prof_guardian_log( "[Guardian] Email skipped, another one is being sent or the last one failed: {$type}" );

                return false;
            }

            // Another request may have sent the same alert since the check above.
            wp_cache_delete( $this->getThrottleOption( $type ), 'options' );
            wp_cache_delete( 'notoptions', 'options' );
            if ( $this->isThrottled( $type ) ) {
                $this->releaseSending();
                prof_guardian_log( "[Guardian] Email throttled: {$type}" );

                return false;
            }

            // Sanitize inputs (defense-in-depth against header injection / log injection).
            $safe_subject = str_replace( [ "\r", "\n" ], '', $subject );
            $safe_to      = str_replace( [ "\r", "\n" ], '', $to );

            // Send email. If it fails or the request dies here, the claim stays as the pause.
            $result = $this->mailWithShortTimeout( $safe_to, $safe_subject, $message );

            if ( $result ) {
                $this->updateThrottle( $type );
                $this->releaseSending();
                prof_guardian_log( "[Guardian] Email sent: {$safe_subject} (to: {$safe_to})" );
            } else {
                // Always log mail failures (even when WP_DEBUG is off) since alerts won't reach admins.
                error_log( "[Guardian] CRITICAL: Failed to send email: {$safe_subject} (to: {$safe_to})" );

                prof_guardian_log( "[Guardian] Failed to send email: {$safe_subject} (to: {$safe_to})" );
            }

            return $result;
        }

        /**
         * Claim the right to send, so that only one request at a time does.
         *
         * Uses direct queries because get_option() / update_option() cannot tell which of
         * several simultaneous requests came first. If the claim cannot be saved, nothing is
         * sent: without it every failing request would send.
         *
         * @return bool True if this request may send.
         */
        private function claimSending(): bool {
            global $wpdb;

            $now           = time();
            $claim_until   = $now + self::FAILURE_PAUSE;
            $blocked_until = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::BLOCKED_UNTIL_OPTION ) );

            if ( $blocked_until === null ) {
                return (bool) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::BLOCKED_UNTIL_OPTION, $claim_until ) );
            }

            if ( (int) $blocked_until > $now ) {
                return false;
            }

            // Matches only while the value is still the one read above.
            return (bool) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $claim_until, self::BLOCKED_UNTIL_OPTION, $blocked_until ) );
        }

        /**
         * Let other requests send again.
         *
         * @return void
         */
        private function releaseSending(): void {
            global $wpdb;

            $wpdb->update( $wpdb->options, [ 'option_value' => '0' ], [ 'option_name' => self::BLOCKED_UNTIL_OPTION ] );
        }

        /**
         * Call wp_mail() with a short SMTP timeout, so a dead mail server cannot hold a PHP
         * worker for minutes. Other emails sent in the same request keep their own timeout.
         *
         * @param string $to      Recipient email address
         * @param string $subject Email subject
         * @param string $message Email message
         *
         * @return bool
         */
        private function mailWithShortTimeout( string $to, string $subject, string $message ): bool {
            $restore = null;
            $shorten = static function ( $phpmailer ) use ( &$restore ): void {
                if ( ! $phpmailer instanceof PHPMailer ) {
                    return;
                }

                // Timeout covers connecting, Timelimit covers a server that connects but never answers.
                $smtp      = $phpmailer->getSMTPInstance();
                $timeout   = $phpmailer->Timeout;
                $timelimit = $smtp->Timelimit;
                $restore   = static function () use ( $phpmailer, $smtp, $timeout, $timelimit ): void {
                    $phpmailer->Timeout = $timeout;
                    $smtp->Timelimit    = $timelimit;
                };

                $phpmailer->Timeout = min( $timeout, self::SMTP_TIMEOUT );
                $smtp->Timelimit    = min( $timelimit, self::SMTP_TIMEOUT );
            };

            // Last, so it also applies to settings made by SMTP plugins.
            add_action( 'phpmailer_init', $shorten, PHP_INT_MAX );

            try {
                return (bool) wp_mail( $to, $subject, $message );
            } finally {
                remove_action( 'phpmailer_init', $shorten, PHP_INT_MAX );
                if ( $restore !== null ) {
                    $restore();
                }
            }
        }

        /**
         * Send the activation email. Lists only what is switched on for this site.
         *
         * @return bool
         */
        public function sendTestEmail(): bool {
            $to = $this->getRecipientEmail();

            if ( ! $to ) {
                prof_guardian_log( '[Guardian] No admin email configured' );

                return false;
            }

            $site_name = $this->getSiteName();
            $subject   = "[{$site_name}] Guardian Plugin Activated";
            $message   = "Prof Designs Guardian is now active on {$site_name} (" . home_url( '/' ) . ").\n\n";
            $message   .= "Active on this site:\n";

            if ( $this->app->make( AutoUpdateService::class )->isEnabled() ) {
                // With WP_AUTO_UPDATE_CORE defined, WordPress's own setting decides about core updates.
                $message .= defined( 'WP_AUTO_UPDATE_CORE' ) ? "• Automatic updates for plugins and themes\n" : "• Automatic updates for WordPress, plugins and themes\n";
            }

            if ( $this->app->make( SecurityService::class )->isLockModsEnabled() ) {
                $message .= "• Plugins and themes cannot be installed, updated or deleted by hand\n";
            }

            $message .= "• Theme and plugin file editors are turned off\n";
            $message .= "• Email alerts for fatal errors\n";
            $message .= "• Hourly check that the front page works, with an email alert if it does not\n\n";
            $message .= "Alerts are sent to this address. WordPress sends emails about failed updates to the site's admin address.";

            return $this->send( $to, $subject, $message, 'activation' );
        }

        /**
         * Check if email type is throttled
         *
         * @param string $type Email type
         *
         * @return bool
         */
        private function isThrottled( string $type ): bool {
            $type = sanitize_key( $type ) ?: 'general';

            if ( strpos( $type, self::FATAL_ERROR_THROTTLE_PREFIX ) === 0 ) {
                $error_hash = substr( $type, strlen( self::FATAL_ERROR_THROTTLE_PREFIX ) );
                if ( $error_hash === '' ) {
                    return false;
                }

                $throttle_map = $this->getPrunedFatalErrorThrottleMap();

                // Same error already mailed in this window, or too many distinct errors mailed.
                return isset( $throttle_map[ $error_hash ] )
                       || count( $throttle_map ) >= self::FATAL_ERROR_MAX_PER_WINDOW;
            }

            $last_sent = (int) get_option( $this->getThrottleOption( $type ), 0 );

            return ( time() - $last_sent ) < self::THROTTLE_WINDOW;
        }

        /**
         * Get the option key that stores the throttle for an email type
         *
         * @param string $type Email type
         *
         * @return string
         */
        private function getThrottleOption( string $type ): string {
            $type = sanitize_key( $type ) ?: 'general';

            if ( strpos( $type, self::FATAL_ERROR_THROTTLE_PREFIX ) === 0 ) {
                return self::FATAL_ERROR_THROTTLE_OPTION;
            }

            return "prof_guardian_email_last_{$type}";
        }

        /**
         * Update throttle timestamp
         *
         * @param string $type Email type
         *
         * @return void
         */
        private function updateThrottle( string $type ): void {
            $type = sanitize_key( $type ) ?: 'general';

            if ( strpos( $type, self::FATAL_ERROR_THROTTLE_PREFIX ) === 0 ) {
                $error_hash = substr( $type, strlen( self::FATAL_ERROR_THROTTLE_PREFIX ) );
                if ( $error_hash === '' ) {
                    return;
                }

                $throttle_map                = $this->getPrunedFatalErrorThrottleMap();
                $throttle_map[ $error_hash ] = time();
                update_option( self::FATAL_ERROR_THROTTLE_OPTION, $throttle_map, false );

                return;
            }

            update_option( $this->getThrottleOption( $type ), time(), false );
        }

        /**
         * Load fatal-error throttle timestamps without the expired ones.
         *
         * Never writes: only the request that claimed sending may save the map, otherwise an
         * older copy could overwrite an entry that was just added.
         *
         * @return array<string,int>
         */
        private function getPrunedFatalErrorThrottleMap(): array {
            $raw_map = get_option( self::FATAL_ERROR_THROTTLE_OPTION, [] );
            $map     = is_array( $raw_map ) ? $raw_map : [];
            $now     = time();
            $pruned  = [];

            foreach ( $map as $hash => $timestamp ) {
                if ( ! is_string( $hash ) || $hash === '' ) {
                    continue;
                }

                $timestamp = (int) $timestamp;
                if ( $timestamp > 0 && ( $now - $timestamp ) < self::THROTTLE_WINDOW ) {
                    $pruned[ $hash ] = $timestamp;
                }
            }

            return $pruned;
        }
    }
