<?php
    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Services;

    /**
     * Sends an email when a request ends with a fatal PHP error
     *
     * @package ProfDesigns\Guardian\Services
     * @since   1.0.0
     */
    class ErrorHandlerService {
        /**
         * Error types that trigger a notification, with their display names.
         *
         * E_STRICT is left out on purpose: the constant is deprecated as of PHP 8.4.
         */
        private const FATAL_ERROR_TYPES = [
            E_ERROR         => 'Fatal Error',
            E_PARSE         => 'Parse Error',
            E_CORE_ERROR    => 'Core Error',
            E_COMPILE_ERROR => 'Compile Error',
            E_USER_ERROR    => 'User Error',
        ];

        /**
         * Extra memory for sending the alert after an out-of-memory error, in bytes (32 MB)
         */
        private const ALERT_MEMORY = 33554432;

        /**
         * Mailer service instance
         *
         * @var MailerService
         */
        private MailerService $mailer;

        /**
         * ErrorHandlerService constructor
         *
         * @param MailerService $mailer Mailer service instance
         */
        public function __construct( MailerService $mailer ) {
            $this->mailer = $mailer;
        }

        /**
         * Email an alert if the request ended with a fatal error
         *
         * @return void
         */
        public function handleFatalError(): void {
            // WordPress loads the site once to test a plugin update, and looks for a fatal error only after this
            // handler. A warning raised while sending the email would hide it, and the update would not be undone.
            if ( defined( 'WP_SANDBOX_SCRAPING' ) && WP_SANDBOX_SCRAPING ) {
                return;
            }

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
                $this->makeRoomAfterMemoryError();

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
                // Line breaks in the message could forge extra log lines.
                error_log( '[Guardian] Fatal error notification failed: '
                           . preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $e->getMessage() ) );
            }
        }

        /**
         * Raise the memory limit if the request ran out of memory, so that the alert can still be sent
         *
         * @param mixed $value Value of the filter this is hooked to, returned unchanged
         *
         * @return mixed
         */
        public function makeRoomAfterMemoryError( $value = null ) {
            $error = error_get_last();

            if ( $error !== null
                 && preg_match( '/^Allowed memory size of (\d+) bytes/', $error['message'], $matches )
                 && function_exists( 'ini_set' ) ) {
                ini_set( 'memory_limit', (string) ( (int) $matches[1] + self::ALERT_MEMORY ) );
            }

            return $value;
        }

        /**
         * Send the alert email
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
         * Plugins can print a trace in their own layout (indented, or after other text on the same
         * line), so a frame is found by its "#0 file.php(12): " start, anywhere in a line.
         * A closing bracket is not required: PHP 7.4 cuts long messages off, which can happen
         * in the middle of an argument.
         *
         * @param string $message Error message, with a stack trace for uncaught exceptions
         *
         * @return string
         */
        private function removeTraceArguments( string $message ): string {
            // The lookahead skips the brackets in PHP 8.4 closure names: {closure:name():12}.
            $clean = preg_replace( '/(#\d+ (?:\[[^\]]+\]|.+?\(\d+\)): .*?)\((?!\):\d+\}).*$/m', '$1()', $message );

            // Keep only the text before the trace if the pattern fails, or if the first frame still has
            // brackets with content: then the layout is unknown, like PHP 7.4's debug_print_backtrace().
            if ( $clean === null || preg_match( '/#0 (?!.*\(\)$).*\(/m', $clean ) !== 0 ) {
                return explode( '#0 ', $message, 2 )[0];
            }

            return $clean;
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
         * Get the display name of an error type
         *
         * @param int $type Error type constant
         *
         * @return string
         */
        private function getErrorType( int $type ): string {
            return self::FATAL_ERROR_TYPES[ $type ] ?? 'Unknown Error';
        }
    }
