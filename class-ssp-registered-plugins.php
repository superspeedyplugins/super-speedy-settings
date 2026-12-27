<?php
if ( ! defined( 'ABSPATH' ) ) {
    return;
}

/** The plugins that registered with SuperSpeedySettings_1_0::init(), as every version of the core keeps them. Loaded after the core. */
abstract class SSP_Registered_Plugins extends SuperSpeedySettings {
    /** Folder slugs. */
    public static function slugs() {
        $slugs = array();
        foreach ( self::getLicenses() as $slug => $license ) {
            if ( ! empty( $license['file'] ) ) {
                $slugs[] = (string) $slug;
            }
        }
        return $slugs;
    }
}
