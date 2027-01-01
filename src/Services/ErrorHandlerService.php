<?php
    /**
     * Error Handler Service
     *
     * @package ProfDesigns\Guardian\Services
     */

    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Services;

    use ProfDesigns\Guardian\Application;

    /**
     * Class ErrorHandlerService
     *
     * Monitors and handles PHP fatal errors with email notifications
     *
     * @package ProfDesigns\Guardian\Services
     * @since   1.0.0
     */
    class ErrorHandlerService {
        /**
         * Error types that trigger a notification, with their display names.
         * (E_STRICT is intentionally absent: the constant is deprecated as of PHP 8.4.)
         */
        protected const FATAL_ERROR_TYPES = [
            E_ERROR         => 'Fatal Error',
            E_PARSE         => 'Parse Error',
            E_CORE_ERROR    => 'Core Error',
            E_COMPILE_ERROR => 'Compile Error',
            E_USER_ERROR    => 'User Error',
        ];

        /**
         * The application instance
         *
         * @var Application
         */
        private Application $app;

        /**
         * Mailer service instance
         *
         * @var MailerService
         */
        private MailerService $mailer;

        /**
         * ErrorHandlerService constructor
         *
         * @param Application   $app    Application instance
         * @param MailerService $mailer Mailer service instance
         */
        public function __construct( Application $app, MailerService $mailer ) {
            $this->app    = $app;
            $this->mailer = $mailer;
        }

        /**
         * Handle fatal errors
         *
         * @return void
         */
        public function handleFatalError(): void {
            $error = error_get_last();

            if ( $error === null ) {
                return;
            }

            if ( ! isset( self::FATAL_ERROR_TYPES[ $error['type'] ] ) ) {
                return;
            }

            // Skip recovery mode errors (already handled by WordPress)
            if ( isset( $error['message'] ) && strpos( $error['message'], 'recovery mode' ) !== false ) {
                return;
            }

            // Never let the shutdown handler itself fatal: that would hide the original error.
            try {
                prof_guardian_log( '[Guardian] Fatal error detected: ' . $error['message'] );

                // A fatal while plugins are loading happens before pluggable.php is required
                // (wp-settings.php), so wp_mail() may not exist yet. Core's recovery mode
                // loads it on demand the same way.
                if ( ! function_exists( 'wp_mail' ) && defined( 'ABSPATH' ) && defined( 'WPINC' ) ) {
                    require_once ABSPATH . WPINC . '/pluggable.php';
                }

                // If the error interrupted a database transaction, MySQL undoes everything in it
                // when the request ends. End it now, or the email throttle is undone as well and
                // its row stays locked for other requests while the email is being sent.
                global $wpdb;
                $wpdb->query( 'ROLLBACK' );

                $this->sendErrorNotification( $error );
            } catch ( \Throwable $e ) {
                error_log( '[Guardian] Fatal error notification failed: ' . $e->getMessage() );
            }
        }

        /**
         * Send error notification email
         *
         * @param array $error Error information
         *
         * @return void
         */
        private function sendErrorNotification( array $error ): void {
            $recipient_email = $this->mailer->getRecipientEmail();
            if ( ! $recipient_email ) {
                return;
            }

            // Arguments and the URL's query string can contain passwords and reset keys.
            $error['message'] = $this->removeTraceArguments( $error['message'] );

            $site_name = $this->mailer->getSiteName();
            $subject   = "[{$site_name}] Fatal Error Detected";

            $message = "A fatal error was detected on {$site_name}:\n\n";
            $message .= "Error Type: " . $this->getErrorType( $error['type'] ) . "\n";
            $message .= "Message: {$error['message']}\n";
            $message .= "File: {$error['file']}\n";
            $message .= "Line: {$error['line']}\n";
            $message .= "\nTime: " . current_time( 'mysql' ) . "\n";
            $message .= "URL: "
                        . ( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( explode( '?', wp_unslash( $_SERVER['REQUEST_URI'] ), 2 )[0] ) : 'N/A' );

            $this->mailer->send( $recipient_email, $subject, $message, 'fatal_error_' . $this->getErrorKey( $error ) );
        }

        /**
         * Remove the argument values from the stack trace in an error message.
         *
         * A closing bracket is not required: PHP 7.4 cuts long messages off, which can happen
         * in the middle of an argument.
         *
         * @param string $message Error message, with a stack trace for uncaught exceptions
         *
         * @return string
         */
        private function removeTraceArguments( string $message ): string {
            // The lookahead skips the brackets in PHP 8.4 closure names: {closure:name():12}.
            $clean = preg_replace( '/^(#\d+ .*?: .*?)\((?!\):\d+\}).*$/m', '$1()', $message );

            // If the pattern fails, keep only the first line, which is before the trace.
            return $clean ?? explode( "\n", $message, 2 )[0];
        }

        /**
         * Build a stable throttle key for an error.
         *
         * Digit runs are collapsed so messages that differ only by changing numbers
         * (e.g. "Allowed memory size of 268435456 bytes exhausted (tried to allocate 20480 bytes)")
         * are throttled as one error instead of mailing once per variant.
         *
         * @param array $error Error information from error_get_last()
         *
         * @return string
         */
        private function getErrorKey( array $error ): string {
            $message = preg_replace( '/\d+/', 'N', (string) ( $error['message'] ?? '' ) );

            return md5( $message . ( $error['file'] ?? '' ) . ( $error['line'] ?? '' ) );
        }

        /**
         * Get human-readable error type name
         *
         * @param int $type Error type constant
         *
         * @return string
         */
        private function getErrorType( int $type ): string {
            return self::FATAL_ERROR_TYPES[ $type ] ?? 'Unknown Error';
        }
    }
