<?php

return [

    // The proxy in front of Aether that ends HTTPS. Its headers tell Aether the visitor's address and that
    // the visitor used HTTPS. "*" trusts whoever connects directly, so use it only where visitors cannot
    // reach the application except through the proxy. Otherwise list addresses or ranges, separated by
    // commas. Empty trusts nobody, which is right without a proxy.
    'proxies' => env('TRUSTED_PROXIES'),

];
