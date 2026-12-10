<?php

namespace App\Support;

// WHICH MACHINES SIT BETWEEN A VISITOR AND THE APP, so Laravel can find the visitor's
// real address ($request->ip()). Log-in limits count tries per address, so this matters.
//
// On Render a request travels:  visitor -> Cloudflare -> Render's load balancer -> a
// proxy inside the container (::1) -> Laravel. Each hop adds the address it came from
// to X-Forwarded-For: "visitor, cloudflare, render". Laravel reads that list from the
// right and skips every machine trusted here; the first one it doesn't trust is the
// visitor. A visitor who sends a fake X-Forwarded-For only adds entries to the LEFT of
// their real address, so they can't pretend to be someone else.
//
// (Trusting only the nearest proxy, as before, made Laravel take Render's internal
// address as the visitor's: everyone shared a few addresses that kept changing, so
// the log-in limits never added up.)
class TrustedProxies
{
    // On this computer: only the local machine (php artisan serve, cloudflared tunnel)
    public const LOCAL = ['127.0.0.1', '::1'];

    // On Render: the local proxy, Render's private network, and Cloudflare's published
    // address ranges (https://www.cloudflare.com/ips/)
    public const RENDER = [
        '127.0.0.1', '::1',
        '10.0.0.0/8',
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    // TRUSTED_PROXIES=render (or the older "*") on Render; nothing set locally
    public static function for(?string $setting): array
    {
        return in_array($setting, ['render', '*'], true) ? self::RENDER : self::LOCAL;
    }
}
