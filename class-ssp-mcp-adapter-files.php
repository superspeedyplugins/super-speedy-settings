<?php
if ( ! defined( 'ABSPATH' ) ) {
    return;
}

/** Loads the bundled MCP Adapter before anything of this library is hooked. */
class SSP_MCP_Adapter_Files {
    public static $bundled = false;

    /**
     * Load the bundled Adapter's class, unless another copy is loaded already. Hooks nothing but the class loader.
     * Throws when the file is missing or damaged.
     */
    public static function load() {
        if ( ! function_exists( 'wp_register_ability' ) || version_compare( PHP_VERSION, '7.4', '<' )
            || class_exists( '\\WP\\MCP\\Core\\McpAdapter', false ) ) {
            return; // SSP_Official_MCP_Adapter::bootstrap() deals with each of these
        }
        if ( ! ssp_mcp_register_package_loader( __DIR__ . '/vendor' ) ) {
            return;
        }
        self::$bundled = class_exists( '\\WP\\MCP\\Core\\McpAdapter' );
        if ( ! self::$bundled ) {
            throw new RuntimeException( 'vendor/wordpress/mcp-adapter/includes/Core/McpAdapter.php is missing or incomplete.' );
        }
    }
}
