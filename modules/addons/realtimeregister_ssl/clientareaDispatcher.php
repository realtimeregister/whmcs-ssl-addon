<?php

/**
 * Shared client area entry point for the addon and the server (provisioning) module.
 *
 * WHMCS calls `realtimeregister_ssl_clientarea($vars)` for the addon module page (index.php?m=realtimeregister_ssl)
 * and `realtimeregister_ssl_ClientArea($params)` for the product details page of a service. PHP function names are
 * case-insensitive, so both modules cannot declare their own function. This file is required by both module files
 * and dispatches based on the context: server module params always contain a serviceid, addon vars never do.
 */

use AddonModule\RealtimeRegisterSsl\Addon;
use AddonModule\RealtimeRegisterSsl\Server;

if (!function_exists('realtimeregister_ssl_clientarea')) {
    function realtimeregister_ssl_clientarea(array $params = [])
    {
        if (isset($params['serviceid'])) {
            if (!empty($_REQUEST['json'])) {
                header('Content-Type: text/plain');
                echo Server::getJSONClientAreaPage($params, $_REQUEST);
                die();
            }

            return Server::getHTMLClientAreaPage($params, $_REQUEST);
        }

        // The driver instance is shared between Addon and Server, make sure the addon one is active
        Addon::I(true);

        if (!empty($_REQUEST['json'])) {
            ob_clean();
            header('Content-Type: text/plain');
            echo Addon::getJSONClientAreaPage($_REQUEST);
            die();
        }

        return Addon::getHTMLClientAreaPage($_REQUEST);
    }
}
