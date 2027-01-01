<?php
    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Services;

    /**
     * Checks the site on a schedule and sends an email when it is broken
     *
     * @package ProfDesigns\Guardian\Services
     * @since   1.0.0
     */
    class HealthCheckService {
        /**
         * Mailer service instance
         *
         * @var MailerService
         */
        private MailerService $mailer;

        /**
         * Hook of the hourly WP-Cron health check, and of the re-checks after a failure.
         */
        public const CRON_HOOK = 'prof_guardian_run_health_check';

        /**
         * Consecutive failures before an alert is sent
         */
        private const MAX_FAILURES = 3;

        /**
         * Wait before checking again after a failure, in seconds (5 minutes).
         */
        private const RECHECK_DELAY = 300;

        /**
         * Option that is set while the site is known to be able to load its own front page
         */
        private const CAN_LOAD_OPTION = 'prof_guardian_health_can_load';

        /**
         * HealthCheckService constructor
         *
         * @param MailerService $mailer Mailer service instance
         */
        public function __construct( MailerService $mailer ) {
            $this->mailer = $mailer;
        }

        /**
         * Run the scheduled health check, called by WP-Cron or Action Scheduler
         *
         * @return void
         */
        public function runScheduledHealthCheck(): void {
            $started_at  = microtime( true );
            $check       = $this->checkFrontPage();
            $duration_ms = round( ( microtime( true ) - $started_at ) * 1000, 2 );

            if ( $check['status'] === 'pass' ) {
                delete_option( 'prof_guardian_health_failures' );

                return;
            }

            // No clear answer: not a failure, but no proof that the site works either. Keep the count.
            if ( $check['status'] === 'unknown' ) {
                return;
            }

            $this->recordFailure( $check['message'] );

            prof_guardian_log( sprintf( '[Guardian] Health check run: unhealthy (%.2fms) - %s', $duration_ms, $check['message'] ) );
        }

        /**
         * Check that visitors can load the front page.
         *
         * Broken means a server error (HTTP 5xx), an empty page, or a page that does not load. Except:
         * - 503 is unknown: sent on purpose by maintenance and coming-soon pages, and by Wordfence when it
         *   blocks a visitor;
         * - a page that does not load is unknown until it has loaded once: some hosts do not let a site
         *   call itself;
         * - an empty answer with another code (202, 401, 403, 429...) passes: a password, firewall or rate
         *   limit may stop the site's own request while visitors see the page.
         *
         * @return array{status: string, message: string} Status is pass, fail or unknown
         */
        private function checkFrontPage(): array {
            // The changing parameter avoids a cached copy, which would hide the problem.
            $url      = add_query_arg( 'guardian-health', time(), home_url( '/' ) );
            $response = wp_remote_get( $url, [
                'timeout'   => 15,
                // Same as core's own requests to itself; the certificate is not what is checked here.
                'sslverify' => apply_filters( 'https_local_ssl_verify', false, $url ),
            ] );

            if ( is_wp_error( $response ) ) {
                return [
                    'status'  => get_option( self::CAN_LOAD_OPTION ) ? 'fail' : 'unknown',
                    'message' => 'Front page does not load: ' . $response->get_error_message(),
                ];
            }

            update_option( self::CAN_LOAD_OPTION, '1', false );

            $code = (int) wp_remote_retrieve_response_code( $response );

            if ( $code === 503 ) {
                return [
                    'status'  => 'unknown',
                    'message' => 'Front page returned HTTP 503',
                ];
            }

            if ( $code >= 500 ) {
                return [
                    'status'  => 'fail',
                    'message' => "Front page returned HTTP {$code}",
                ];
            }

            if ( in_array( $code, [ 200, 204 ], true ) && trim( wp_remote_retrieve_body( $response ) ) === '' ) {
                return [
                    'status'  => 'fail',
                    'message' => 'Front page is blank',
                ];
            }

            return [
                'status'  => 'pass',
                'message' => "Front page returned HTTP {$code}",
            ];
        }

        /**
         * Count a failed check, then check again soon or send the alert
         *
         * @param string $error Error message
         *
         * @return void
         */
        public function recordFailure( string $error ): void {
            $failures = (int) get_option( 'prof_guardian_health_failures', 0 );
            $failures ++;

            update_option( 'prof_guardian_health_failures', $failures, false );

            prof_guardian_log( "[Guardian] Health check failure #{$failures}: {$error}" );

            // Check again soon instead of in an hour, so a broken site is reported within minutes.
            if ( $failures < self::MAX_FAILURES ) {
                $recheck_at = time() + self::RECHECK_DELAY;

                // Use Action Scheduler like the hourly check does: WP-Cron may not be running on such sites.
                // It returns 0 when the action could not be saved.
                if ( ! function_exists( 'as_schedule_single_action' )
                     || ! as_schedule_single_action( $recheck_at, self::CRON_HOOK, [], 'prof-designs-guardian' ) ) {
                    wp_schedule_single_event( $recheck_at, self::CRON_HOOK );
                }

                return;
            }

            if ( $this->sendFailureAlert( $error, $failures ) ) {
                // Reset counter only after a successful alert send.
                delete_option( 'prof_guardian_health_failures' );

                // Report a page that does not load only once, until it loads again. Otherwise a host that
                // stops letting the site call itself would cause a false alert every day.
                delete_option( self::CAN_LOAD_OPTION );
            }
        }

        /**
         * Send the alert email
         *
         * @param string $error    Error message
         * @param int    $failures Number of consecutive failures
         *
         * @return bool True if the email was sent
         */
        private function sendFailureAlert( string $error, int $failures ): bool {
            $recipient_email = $this->mailer->getRecipientEmail();
            if ( ! $recipient_email ) {
                return false;
            }

            $site_name = $this->mailer->getSiteName();
            $subject   = "[{$site_name}] Health Check Alert";

            $message = "Health check monitoring has detected {$failures} consecutive failures on {$site_name}.\n\n";
            $message .= "Website: " . home_url( '/' ) . "\n";
            $message .= "Latest Error: {$error}\n";
            $message .= "Time: " . current_time( 'mysql' ) . "\n\n";
            $message .= "Please investigate this issue as soon as possible.";

            return $this->mailer->send( $recipient_email, $subject, $message, 'health_check' );
        }
    }
