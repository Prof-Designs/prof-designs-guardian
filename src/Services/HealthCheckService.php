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
        protected const MAX_FAILURES = 3;

        /**
         * Wait before checking again after a failure, in seconds (5 minutes).
         */
        protected const RECHECK_DELAY = 300;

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
            $status      = $this->getHealthStatus();
            $duration_ms = round( ( microtime( true ) - $started_at ) * 1000, 2 );

            if ( $status['status'] === 'healthy' ) {
                delete_option( 'prof_guardian_health_failures' );

                return;
            }

            $error_message = 'Health check reported unhealthy status';
            foreach ( $status['checks'] as $name => $check ) {
                if ( isset( $check['status'] ) && $check['status'] !== 'pass' ) {
                    $check_message = isset( $check['message'] )
                                     && is_string( $check['message'] ) ? $check['message'] : 'Unknown check failure';
                    $error_message = sprintf( '%s: %s', (string) $name, $check_message );
                    break;
                }
            }

            $this->recordFailure( $error_message );

            prof_guardian_log( sprintf( '[Guardian] Health check run: unhealthy (%.2fms) - %s', $duration_ms, $error_message ) );
        }

        /**
         * Run all checks and get the overall status
         *
         * @return array
         */
        protected function getHealthStatus(): array {
            global $wpdb;

            $status = [
                'status' => 'healthy',
                'checks' => [],
            ];

            $status['checks']['front_page']  = $this->checkFrontPage();
            $status['checks']['database']    = $this->checkDatabase( $wpdb );
            $status['checks']['core_files']  = $this->checkCoreFiles();
            $status['checks']['memory']      = $this->checkMemory();
            $status['checks']['php_version'] = $this->checkPhpVersion();

            foreach ( $status['checks'] as $check ) {
                if ( $check['status'] !== 'pass' ) {
                    $status['status'] = 'unhealthy';
                    break;
                }
            }

            return $status;
        }

        /**
         * Check that visitors can load the front page.
         *
         * Broken means a server error (HTTP 5xx) or an empty page. These pass:
         * - 503: sent on purpose by maintenance and coming-soon pages, and by Wordfence when it blocks a visitor;
         * - an empty answer with another code (202, 401, 403, 429...): a password, firewall or rate limit
         *   may stop the site's own request while visitors see the page;
         * - a request that cannot be made at all: some hosts do not let a site call itself.
         *
         * @return array
         */
        protected function checkFrontPage(): array {
            // The changing parameter avoids a cached copy, which would hide the problem.
            $url      = add_query_arg( 'guardian-health', time(), home_url( '/' ) );
            $response = wp_remote_get( $url, [
                'timeout'   => 15,
                // Same as core's own requests to itself; the certificate is not what is checked here.
                'sslverify' => apply_filters( 'https_local_ssl_verify', false, $url ),
            ] );

            if ( is_wp_error( $response ) ) {
                return [
                    'status'  => 'pass',
                    'message' => 'Front page could not be requested from the server',
                ];
            }

            $code = (int) wp_remote_retrieve_response_code( $response );

            if ( $code >= 500 && $code !== 503 ) {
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
         * Check that the database answers
         *
         * @param \wpdb $wpdb WordPress database object
         *
         * @return array
         */
        protected function checkDatabase( \wpdb $wpdb ): array {
            try {
                $result = (int) $wpdb->get_var( 'SELECT 1' );

                return [
                    'status'  => $result === 1 ? 'pass' : 'fail',
                    'message' => $result === 1 ? 'Database connected' : 'Database connection failed',
                ];
            } catch ( \Exception $e ) {
                prof_guardian_log( '[Guardian] Database health check error: ' . $e->getMessage() );

                return [
                    'status'  => 'fail',
                    'message' => 'Database connection failed',
                ];
            }
        }

        /**
         * Check that the main WordPress files exist
         *
         * @return array
         */
        protected function checkCoreFiles(): array {
            $wp_config_paths = [
                ABSPATH . 'wp-config.php',
                dirname( ABSPATH ) . '/wp-config.php',
            ];
            $core_files      = [
                ABSPATH . 'wp-load.php',
                ABSPATH . 'wp-settings.php',
            ];

            $wp_config_exists = false;
            foreach ( $wp_config_paths as $path ) {
                if ( file_exists( $path ) ) {
                    $wp_config_exists = true;
                    break;
                }
            }
            if ( ! $wp_config_exists ) {
                return [
                    'status'  => 'fail',
                    'message' => 'Missing core file: wp-config.php',
                ];
            }

            foreach ( $core_files as $file ) {
                if ( ! file_exists( $file ) ) {
                    return [
                        'status'  => 'fail',
                        'message' => 'Missing core file: ' . basename( $file ),
                    ];
                }
            }

            return [
                'status'  => 'pass',
                'message' => 'Core files intact',
            ];
        }

        /**
         * Check that this request uses less than 90% of the PHP memory limit
         *
         * @return array
         */
        protected function checkMemory(): array {
            $memory_limit_raw   = ini_get( 'memory_limit' );
            $memory_limit       = is_string( $memory_limit_raw ) ? trim( $memory_limit_raw ) : '';
            $memory_usage_bytes = memory_get_usage( true );
            $memory_limit_bytes = $this->parseMemoryLimitToBytes( $memory_limit );

            if ( $memory_limit_bytes === null || $memory_limit_bytes <= 0 ) {
                return [
                    'status'  => 'pass',
                    'message' => 'Memory limit not enforced',
                ];
            }

            $is_high = $memory_usage_bytes / $memory_limit_bytes >= 0.90;

            return [
                'status'  => $is_high ? 'fail' : 'pass',
                'message' => $is_high ? 'Memory usage is high' : 'Memory usage normal',
            ];
        }

        /**
         * Parse an ini memory-limit string into bytes.
         *
         * @param string $memory_limit Ini memory limit value.
         *
         * @return int|null Null for unparseable values; -1 for unlimited.
         */
        protected function parseMemoryLimitToBytes( string $memory_limit ): ?int {
            if ( $memory_limit === '' ) {
                return null;
            }

            if ( $memory_limit === '-1' ) {
                return - 1;
            }

            if ( ! preg_match( '/^([0-9]+)([KMG]?)$/i', $memory_limit, $matches ) ) {
                return null;
            }

            $value = (int) $matches[1];
            $unit  = strtoupper( $matches[2] );

            if ( $unit === 'G' ) {
                return $value * 1024 * 1024 * 1024;
            }

            if ( $unit === 'M' ) {
                return $value * 1024 * 1024;
            }

            if ( $unit === 'K' ) {
                return $value * 1024;
            }

            return $value;
        }

        /**
         * Check that the PHP version is supported
         *
         * @return array
         */
        protected function checkPhpVersion(): array {
            $php_version = PHP_VERSION;
            $min_version = '7.4';

            return [
                'status'  => version_compare( $php_version, $min_version, '>=' ) ? 'pass' : 'fail',
                'message' => "PHP version: {$php_version}",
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
        protected function sendFailureAlert( string $error, int $failures ): bool {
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
