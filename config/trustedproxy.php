<?php

return [
    // Load balancer or Cloudflare IPs (comma separated), or * to trust whichever proxy
    // sends the request. Their X-Forwarded-* headers then set the client IP and https.
    // Use * only when the server accepts connections from that proxy alone.
    // Read by Laravel's TrustProxies middleware on each request, so it works with config:cache.
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
