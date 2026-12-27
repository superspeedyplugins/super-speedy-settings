<?php
/**
 * Load the official WordPress MCP Adapter, preferring any copy already loaded.
 *
 * The selected settings core owns one small PSR-4 loader for the two official
 * WordPress package namespaces. This avoids loading a physical Composer or
 * Jetpack autoloader from every plugin that bundles these shared settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'SSP_Official_MCP_Adapter' ) ) {
    class SSP_Official_MCP_Adapter {
        const VERSION = '0.5.0';

        // What the bundled Adapter loads by name while it starts its server on a REST request, what others build on first.
        // tests/test-missing-files.sh fails if a new Adapter version loads a file that is not listed.
        const SERVER_CLASSES = array(
            'WP\\McpSchema\\Common\\AbstractDataTransferObject',
            'WP\\McpSchema\\Common\\Traits\\ValidatesRequiredFields',
            'WP\\McpSchema\\Common\\Protocol\\DTO\\BaseMetadata',
            'WP\\McpSchema\\Server\\Tools\\DTO\\ToolAnnotations',
            'WP\\McpSchema\\Server\\Tools\\DTO\\ToolInputSchema',
            'WP\\McpSchema\\Server\\Tools\\DTO\\ToolOutputSchema',
            'WP\\McpSchema\\Server\\Tools\\DTO\\Tool',
            'WP\\MCP\\Infrastructure\\ErrorHandling\\Contracts\\McpErrorHandlerInterface',
            'WP\\MCP\\Infrastructure\\ErrorHandling\\ErrorLogMcpErrorHandler',
            'WP\\MCP\\Infrastructure\\Observability\\Contracts\\McpObservabilityHandlerInterface',
            'WP\\MCP\\Infrastructure\\Observability\\NullMcpObservabilityHandler',
            'WP\\MCP\\Domain\\Contracts\\McpComponentInterface',
            'WP\\MCP\\Domain\\Utils\\McpAnnotationMapper',
            'WP\\MCP\\Domain\\Utils\\McpNameSanitizer',
            'WP\\MCP\\Domain\\Utils\\McpValidator',
            'WP\\MCP\\Domain\\Utils\\SchemaTransformer',
            'WP\\MCP\\Domain\\Tools\\McpTool',
            'WP\\MCP\\Domain\\Tools\\RegisterAbilityAsMcpTool',
            'WP\\MCP\\Abilities\\McpAbilityHelperTrait',
            'WP\\MCP\\Abilities\\DiscoverAbilitiesAbility',
            'WP\\MCP\\Abilities\\ExecuteAbilityAbility',
            'WP\\MCP\\Abilities\\GetAbilityInfoAbility',
            'WP\\MCP\\Handlers\\HandlerHelperTrait',
            'WP\\MCP\\Handlers\\Initialize\\InitializeHandler',
            'WP\\MCP\\Handlers\\Prompts\\PromptsHandler',
            'WP\\MCP\\Handlers\\Resources\\ResourcesHandler',
            'WP\\MCP\\Handlers\\System\\SystemHandler',
            'WP\\MCP\\Handlers\\Tools\\ToolsHandler',
            'WP\\MCP\\Transport\\Contracts\\McpTransportInterface',
            'WP\\MCP\\Transport\\Contracts\\McpRestTransportInterface',
            'WP\\MCP\\Transport\\Infrastructure\\McpTransportHelperTrait',
            'WP\\MCP\\Transport\\Infrastructure\\McpTransportContext',
            'WP\\MCP\\Transport\\Infrastructure\\HttpRequestHandler',
            'WP\\MCP\\Transport\\Infrastructure\\RequestRouter',
            'WP\\MCP\\Transport\\HttpTransport',
            'WP\\MCP\\Core\\McpComponentRegistry',
            'WP\\MCP\\Core\\McpTransportFactory',
            'WP\\MCP\\Core\\McpServer',
            'WP\\MCP\\Servers\\DefaultServerFactory',
        );

        private static $status = array(
            'available' => false,
            'provider'  => 'unavailable',
            'provider_name' => '',
            'version'   => '',
            'message'   => '',
        );
        private static $bundled = false;

        /**
         * Load the bundled Adapter's class, unless another copy is loaded already. Hooks nothing but the class loader.
         * Throws when the file is missing or damaged.
         */
        public static function load() {
            if ( ! function_exists( 'wp_register_ability' ) || version_compare( PHP_VERSION, '7.4', '<' )
                || class_exists( '\\WP\\MCP\\Core\\McpAdapter', false ) ) {
                return; // bootstrap() deals with each of these
            }
            if ( ! ssp_mcp_register_package_loader( __DIR__ . '/vendor' ) ) {
                return;
            }
            self::$bundled = class_exists( '\\WP\\MCP\\Core\\McpAdapter' );
            if ( ! self::$bundled ) {
                throw new RuntimeException( 'vendor/wordpress/mcp-adapter/includes/Core/McpAdapter.php is missing or incomplete.' );
            }
        }

        /** Initialise the official adapter once WordPress has loaded every plugin. */
        public static function bootstrap() {
            if ( ! function_exists( 'wp_register_ability' ) ) {
                self::$status['message'] = __( 'WordPress 6.9 or newer is required for MCP.', 'super-speedy-settings' );
                return;
            }

            if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
                self::$status['message'] = __( 'PHP 7.4 or newer is required for MCP.', 'super-speedy-settings' );
                return;
            }

            $adapter_class = '\\WP\\MCP\\Core\\McpAdapter';

            // A standalone Adapter plugin loads before plugins_loaded. Avoid
            // triggering another package autoloader until that case is checked.
            if ( ! self::$bundled && class_exists( $adapter_class, false ) ) {
                $provider = array(
                    'provider'      => defined( 'WP_MCP_DIR' ) ? 'official-plugin' : 'external-composer',
                    'provider_name' => '',
                );
                try {
                    $reflection = new ReflectionClass( $adapter_class );
                    $provider = self::identify_provider(
                        (string) $reflection->getFileName(),
                        __DIR__ . '/vendor',
                        WP_PLUGIN_DIR,
                        null,
                        defined( 'WP_MCP_DIR' )
                    );
                } catch ( ReflectionException $exception ) {
                    // Provider labelling is informational; the class is usable.
                }
                self::start( $adapter_class, $provider['provider'], $provider['provider_name'] );
                return;
            }

            if ( ! self::$bundled ) { // load() found no vendor folder.
                self::$status['message'] = __( 'The bundled MCP Adapter dependencies could not be registered.', 'super-speedy-settings' );
                return;
            }

            self::start( $adapter_class, 'bundled' );
            // The Adapter starts its server at priority 15 of every REST request, the block cart's included.
            add_action( 'rest_api_init', array( __CLASS__, 'load_server' ), 14 );
            // So that an administrator is told, but not on every screen: it is about 40 files.
            $screen = $GLOBALS['pagenow'] ?? '';
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen is asked for, nothing is changed
            if ( is_admin() && ( 'plugins.php' === $screen || ( 'admin.php' === $screen && 'superspeedy' === ( $_GET['page'] ?? '' ) ) ) ) {
                add_action( 'admin_init', array( __CLASS__, 'load_server' ) );
            }
        }

        /** Load every class the Adapter's server start uses, or keep the server from starting. */
        public static function load_server() {
            try {
                foreach ( self::SERVER_CLASSES as $class ) {
                    if ( ! class_exists( $class ) && ! interface_exists( $class, false ) && ! trait_exists( $class, false ) ) {
                        throw new RuntimeException( str_replace( array( 'WP\\MCP\\', 'WP\\McpSchema\\', '\\' ), array( 'vendor/wordpress/mcp-adapter/includes/', 'vendor/wordpress/php-mcp-schema/src/', '/' ), $class ) . '.php is missing or incomplete.' );
                    }
                }
            } catch ( Throwable $error ) {
                remove_action( 'rest_api_init', array( \WP\MCP\Core\McpAdapter::instance(), 'init' ), 15 );
                ssp_settings_report_load_error( __( 'the MCP connection', 'super-speedy-settings' ), $error );
            }
        }

        /** Identify the plugin or package which loaded an existing Adapter class. */
        public static function identify_provider( $class_file, $bundle_dir, $plugin_dir, $plugins = null, $official_plugin_loaded = false ) {
            if ( $official_plugin_loaded ) {
                return array( 'provider' => 'official-plugin', 'provider_name' => '' );
            }

            $class_file = wp_normalize_path( (string) $class_file );
            $bundle_dir = trailingslashit( wp_normalize_path( (string) $bundle_dir ) );
            $plugin_dir = trailingslashit( wp_normalize_path( (string) $plugin_dir ) );

            if ( strpos( $class_file, $bundle_dir ) === 0 ) {
                return array( 'provider' => 'bundled', 'provider_name' => '' );
            }

            if ( strpos( $class_file, $plugin_dir ) === 0 ) {
                $relative = ltrim( substr( $class_file, strlen( $plugin_dir ) ), '/' );
                $slug     = strtok( $relative, '/' );
                if ( null === $plugins ) {
                    if ( ! function_exists( 'get_plugins' ) ) {
                        require_once ABSPATH . 'wp-admin/includes/plugin.php';
                    }
                    $plugins = get_plugins();
                }
                foreach ( (array) $plugins as $plugin_file => $headers ) {
                    if ( strpos( wp_normalize_path( $plugin_file ), $slug . '/' ) === 0 ) {
                        $name = ! empty( $headers['Name'] ) ? $headers['Name'] : $slug;
                        return array( 'provider' => 'plugin-bundle', 'provider_name' => $name );
                    }
                }
                return array( 'provider' => 'plugin-bundle', 'provider_name' => $slug );
            }

            return array( 'provider' => 'external-composer', 'provider_name' => '' );
        }

        private static function start( $adapter_class, $provider, $provider_name = '' ) {
            $adapter_class::instance();

            self::$status = array(
                'available' => true,
                'provider'  => $provider,
                'provider_name' => $provider_name,
                'version'   => defined( $adapter_class . '::VERSION' ) ? constant( $adapter_class . '::VERSION' ) : self::VERSION,
                'message'   => '',
            );
        }

        public static function status() {
            return self::$status;
        }
    }
}
