<?php
/**
 * How this library loads its own files, and what it says when one is missing or damaged.
 *
 * A file of its own, because PHP can go on running an older copy of the core from its cache for a moment after an update.
 */

if ( ! defined( 'ABSPATH' ) ) {
    return;
}

if ( ! function_exists( 'ssp_settings_load_file' ) ) {
    /**
     * Load one of this library's own files, or throw. A file can be missing for a moment while a plugin is being
     * replaced, and for good after an interrupted upload. $declares is the class or function the file exists for:
     * a file cut short can still be valid PHP. (include, because a failed require cannot be caught before PHP 8.)
     */
    function ssp_settings_load_file( $file, $declares ) {
        $path = __DIR__ . '/' . $file;
        if ( ! is_readable( $path ) || false === ( include_once $path )
            || ! ( class_exists( $declares, false ) || function_exists( $declares ) ) ) {
            throw new RuntimeException( $file . ' is missing or incomplete.' );
        }
    }

    /** Say, in the log and to administrators, what is not running in this request and which file is the reason. */
    function ssp_settings_report_load_error( $what, $error ) {
        $file    = str_replace( __DIR__ . '/', '', $error->getFile() );
        $message = $error->getMessage() . ( $error instanceof ParseError ? ' (' . $file . ' is damaged, line ' . $error->getLine() . ')' : '' );
        $plugin  = basename( dirname( __DIR__ ) );
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a real fault that would otherwise be hidden
        error_log( "Super Speedy: $what did not run in this request because a file in $plugin/" . basename( __DIR__ ) . ' could not be loaded: ' . $message );
        $notice = static function () use ( $what, $plugin, $message ) {
            if ( current_user_can( 'activate_plugins' ) ) {
                /* translators: 1: the part that is not running. 2: a plugin's folder. 3: the file and the error. */
                echo '<div class="notice notice-error"><p>' . esc_html( sprintf( __( 'Super Speedy: %1$s is not running because one of its files in the plugin %2$s could not be loaded: %3$s If this message stays after a minute, install that plugin again. Your settings are kept.', 'super-speedy-settings' ), $what, $plugin, $message ) ) . '</p></div>';
            }
        };
        add_action( 'admin_notices', $notice );
        add_action( 'network_admin_notices', $notice );
    }

    /** The update checker: its classes load by name later in the request, so load each one it uses now. */
    function ssp_settings_load_update_checker() {
        $dir = 'plugin-update-checker/';
        foreach ( array( 'load-v5p4.php', 'Puc/v5p4/Autoloader.php', 'Puc/v5p4/PucFactory.php', 'Puc/v5/PucFactory.php' ) as $file ) {
            if ( ! is_readable( __DIR__ . '/' . $dir . $file ) ) {
                throw new RuntimeException( $dir . $file . ' is missing.' );
            }
        }
        ssp_settings_load_file( $dir . 'plugin-update-checker.php', 'SuperSpeedy\\PluginUpdateChecker\\v5\\PucFactory' );
        if ( ! \SuperSpeedy\PluginUpdateChecker\v5\PucFactory::getLatestClassVersion( 'Plugin\\UpdateChecker' ) ) {
            throw new RuntimeException( $dir . 'load-v5p4.php is incomplete.' );
        }
        $classes = array( 'Utils', 'Metadata', 'Update', 'InstalledPackage', 'StateStore', 'Scheduler', 'UpgraderStatus', 'UpdateChecker', 'Plugin\\Package', 'Plugin\\Update', 'Plugin\\PluginInfo', 'Plugin\\Ui', 'Plugin\\UpdateChecker' );
        foreach ( $classes as $class ) {
            if ( ! class_exists( 'SuperSpeedy\\PluginUpdateChecker\\v5p4\\' . $class ) ) {
                throw new RuntimeException( $dir . 'Puc/v5p4/' . str_replace( '\\', '/', $class ) . '.php is missing or incomplete.' );
            }
        }
    }
}
