<?php
    declare( strict_types=1 );

    namespace ProfDesigns\Guardian;

    use ProfDesigns\Guardian\Contracts\ServiceProvider;

    /**
     * Simplified Laravel-style application container with service provider support
     *
     * @package ProfDesigns\Guardian
     * @since   1.0.0
     */
    class Application {
        /**
         * The application instance
         *
         * @var Application|null
         */
        private static ?self $instance = null;

        /**
         * Container bindings
         *
         * @var array<string, mixed>
         */
        private array $bindings = [];

        /**
         * Singleton instances
         *
         * @var array<string, object>
         */
        private array $instances = [];

        /**
         * Registered service providers
         *
         * @var array<ServiceProvider>
         */
        private array $serviceProviders = [];

        /**
         * Booted service providers
         *
         * @var array<string, bool>
         */
        private array $bootedProviders = [];

        /**
         * Application constructor
         */
        private function __construct() {
            static::$instance = $this;

            // Register the container as a singleton
            $this->instance( __CLASS__, $this );
        }

        /**
         * Get the application instance
         *
         * @return Application
         */
        public static function getInstance(): self {
            if ( static::$instance === null ) {
                static::$instance = new static();
            }

            return static::$instance;
        }

        /**
         * Register a binding with the container
         *
         * @param string               $abstract Abstract type
         * @param callable|string|null $concrete Concrete implementation
         * @param bool                 $shared   Whether to share the instance
         *
         * @return void
         */
        public function bind( string $abstract, $concrete = null, bool $shared = false ): void {
            $concrete = $concrete ?? $abstract;

            $this->bindings[ $abstract ] = [
                'concrete' => $concrete,
                'shared'   => $shared,
            ];
        }

        /**
         * Register a shared binding (singleton) with the container
         *
         * @param string               $abstract Abstract type
         * @param callable|string|null $concrete Concrete implementation
         *
         * @return void
         */
        public function singleton( string $abstract, $concrete = null ): void {
            $this->bind( $abstract, $concrete, true );
        }

        /**
         * Register an existing instance as shared in the container
         *
         * @param string $abstract Abstract type
         * @param mixed  $instance Instance to register
         *
         * @return void
         */
        public function instance( string $abstract, $instance ): void {
            $this->instances[ $abstract ] = $instance;
        }

        /**
         * Resolve a type from the container
         *
         * @param string $abstract Abstract type to resolve
         *
         * @return mixed
         * @throws \ReflectionException
         */
        public function make( string $abstract ) {
            if ( isset( $this->instances[ $abstract ] ) ) {
                return $this->instances[ $abstract ];
            }

            $concrete = $this->bindings[ $abstract ]['concrete'] ?? $abstract;
            $shared   = $this->bindings[ $abstract ]['shared'] ?? false;

            $instance = $this->build( $concrete );

            if ( $shared ) {
                $this->instances[ $abstract ] = $instance;
            }

            return $instance;
        }

        /**
         * Build a concrete instance
         *
         * @param callable|string $concrete Concrete implementation
         *
         * @return mixed
         * @throws \ReflectionException
         */
        private function build( $concrete ) {
            if ( $concrete instanceof \Closure ) {
                return $concrete( $this );
            }

            if ( is_string( $concrete ) ) {
                if ( ! class_exists( $concrete ) ) {
                    throw new \RuntimeException( "Class {$concrete} does not exist" );
                }

                $ref  = new \ReflectionClass( $concrete );
                $ctor = $ref->getConstructor();
                // No constructor (or no required args) => instantiate normally.
                if ( $ctor === null || $ctor->getNumberOfRequiredParameters() === 0 ) {
                    return $ref->newInstance();
                }
                // Support the common case where the only required dependency is the Application container.
                if ( $ctor->getNumberOfRequiredParameters() === 1 ) {
                    $param = $ctor->getParameters()[0];
                    $type  = $param->getType();
                    if ( $type instanceof \ReflectionNamedType
                         && ! $type->isBuiltin()
                         && is_a( $this, $type->getName(), true ) ) {
                        return $ref->newInstance( $this );
                    }
                }
                throw new \RuntimeException( "Cannot build {$concrete}: unsupported constructor signature" );
            }

            return $concrete;
        }

        /**
         * Register a service provider
         *
         * @param ServiceProvider|string $provider Service provider instance or class name
         *
         * @return void
         */
        public function register( $provider ): void {
            if ( is_string( $provider ) ) {
                $provider = new $provider( $this );
            }

            $provider->register();

            $this->serviceProviders[] = $provider;
        }

        /**
         * Boot all registered service providers
         *
         * @return void
         */
        public function boot(): void {
            foreach ( $this->serviceProviders as $provider ) {
                $this->bootProvider( $provider );
            }
        }

        /**
         * Boot a service provider
         *
         * @param ServiceProvider $provider Service provider to boot
         *
         * @return void
         */
        private function bootProvider( ServiceProvider $provider ): void {
            $providerClass = get_class( $provider );

            if ( isset( $this->bootedProviders[ $providerClass ] ) ) {
                return;
            }

            $provider->boot();
            $this->bootedProviders[ $providerClass ] = true;
        }
    }
