<?php
if ( ! defined( 'ABSPATH' ) ) {
    return;
}

/** What the agent user may do, whether or not MCP is on. */
class SSP_MCP_Agent_Caps {
    /**
     * Until 1.19.1 the agent user was given install_plugins and activate_plugins to keep. Take them back once. This runs
     * whether or not MCP is switched on, because the account and its password outlive that switch.
     */
    public static function withdraw() {
        if ( get_option( 'ssp_mcp_agent_caps_withdrawn' ) ) {
            return;
        }
        $agent = get_user_by( 'id', (int) get_option( 'ssp_mcp_agent_user_id', 0 ) );
        if ( $agent ) {
            $agent->remove_cap( 'install_plugins' );
            $agent->remove_cap( 'activate_plugins' );
        }
        update_option( 'ssp_mcp_agent_caps_withdrawn', '1', true );
    }
}
