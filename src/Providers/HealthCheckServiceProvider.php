<?php
    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Providers;

    use ProfDesigns\Guardian\Services\HealthCheckService;
    use ProfDesigns\Guardian\Services\MailerService;

    if ( ! defined( 'ABSPATH' ) ) {
        exit;
    }

    /**
     * Registers and bootstraps health check features
     *
     * @package ProfDesigns\Guardian\Providers
     * @since   1.0.0
     */
    class HealthCheckServiceProvider extends ServiceProvider {
        /**
         * Hook of the hourly health check in Action Scheduler
         */
        private const HEALTH_CHECK_AS_HOOK = 'prof_guardian_run_health_check_action';

        /**
         * Option with the time the schedule was last checked
         */
        private const SCHEDULE_RECONCILED_AT_OPTION = 'prof_guardian_health_schedule_reconciled_at';

        /**
         * Minimum time between schedule checks, in seconds (15 minutes)
         */
        private const SCHEDULE_RECONCILE_INTERVAL = 900;

        /**
         * Register services in the container
         *
         * @return void
         */
        public function register(): void {
            $this->app->singleton( HealthCheckService::class, function ( $app ) {
                return new HealthCheckService( $app->make( MailerService::class ) );
            } );
        }

        /**
         * Bootstrap services after registration
         *
         * @return void
         */
        public function boot(): void {
            /** @var HealthCheckService $healthCheck */
            $healthCheck = $this->app->make( HealthCheckService::class );

            // Same check for both schedulers
            add_action( HealthCheckService::CRON_HOOK, [ $healthCheck, 'runScheduledHealthCheck' ] );
            add_action( self::HEALTH_CHECK_AS_HOOK, [ $healthCheck, 'runScheduledHealthCheck' ] );

            // Ensure a recurring hourly health check is scheduled.
            add_action( 'init', [ $this, 'ensureScheduledHealthCheck' ], 20 );
        }

        /**
         * Ensure the recurring health check event exists.
         *
         * Runs on every request, so it must stay query-free on the common path:
         * - WP-Cron: wp_next_scheduled() reads the autoloaded `cron` option, no throttle needed.
         * - Action Scheduler: as_next_scheduled_action() queries AS tables, so it is
         *   throttled with an autoloaded timestamp option.
         *
         * @return void
         */
        public function ensureScheduledHealthCheck(): void {
            // The database may not be ready during an install or upgrade.
            if ( wp_installing() ) {
                return;
            }

            $has_action_scheduler = function_exists( 'as_next_scheduled_action' )
                                    && function_exists( 'as_schedule_recurring_action' );

            if ( ! $has_action_scheduler ) {
                if ( ! wp_next_scheduled( HealthCheckService::CRON_HOOK ) ) {
                    wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', HealthCheckService::CRON_HOOK );
                }

                return;
            }

            $last_reconciled_at = (int) get_option( self::SCHEDULE_RECONCILED_AT_OPTION, 0 );
            if ( $last_reconciled_at && ( time() - $last_reconciled_at ) < self::SCHEDULE_RECONCILE_INTERVAL ) {
                return;
            }

            // Prefer Action Scheduler so checks are visible in the Scheduled Actions list. It returns 0 when the
            // action could not be saved: then WP-Cron keeps doing the hourly check.
            $scheduled = as_next_scheduled_action( self::HEALTH_CHECK_AS_HOOK, [], 'prof-designs-guardian' )
                         || as_schedule_recurring_action( time()
                                                          + MINUTE_IN_SECONDS, HOUR_IN_SECONDS, self::HEALTH_CHECK_AS_HOOK, [], 'prof-designs-guardian' );

            // Keep only one hourly check. Single events stay: they are re-checks that Action Scheduler could
            // not take, see recordFailure().
            $cron_event = wp_get_scheduled_event( HealthCheckService::CRON_HOOK );
            if ( $scheduled && $cron_event && $cron_event->schedule ) {
                wp_unschedule_event( $cron_event->timestamp, HealthCheckService::CRON_HOOK );
            } elseif ( ! $scheduled && ! $cron_event ) {
                wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', HealthCheckService::CRON_HOOK );
            }

            update_option( self::SCHEDULE_RECONCILED_AT_OPTION, time(), true );
        }
    }
