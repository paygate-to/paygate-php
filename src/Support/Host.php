<?php

declare(strict_types=1);

namespace PayGate\Support;

use PayGate\Exception\InvalidArgumentException;

/**
 * Normalises the domains passed to the client ("https://api-shop-1a2b.paygate.to/" -> "api-shop-1a2b.paygate.to").
 *
 * @internal
 */
final class Host
{
    public static function normalise(string $value, string $label): string
    {
        $host = strtolower(trim($value));
        $host = (string) preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $host);
        $host = rtrim(explode('/', $host, 2)[0], '.');

        if ($host === '' || !preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host)) {
            throw new InvalidArgumentException(sprintf('%s "%s" is not a valid host name.', $label, $value));
        }

        return $host;
    }

    /**
     * The API host: a dedicated PayGate endpoint (api-….paygate.to) or your own API domain.
     * The shared api.paygate.to no longer accepts requests, so it (and any other PayGate address) is refused.
     */
    public static function apiDomain(string $value): string
    {
        if (trim($value) === '') {
            throw new InvalidArgumentException('api_domain is required: use your free dedicated API endpoint (api-yourshop-….paygate.to) from https://paygate.to/white-label-api-custom-domain-guide/#dedicated-endpoint, or your own API domain. The shared api.paygate.to no longer accepts requests.');
        }
        $host = self::normalise($value, 'api_domain');
        if (self::isPayGateHost($host) && !preg_match('/^api-(?:[a-z0-9]{1,34}-)?[0-9a-f]{24}\.paygate\.to$/', $host)) {
            throw new InvalidArgumentException(sprintf('api_domain "%s" is not a dedicated PayGate endpoint. Use your free dedicated API endpoint (api-yourshop-….paygate.to) or your own API domain; the shared api.paygate.to no longer accepts requests.', $value));
        }

        return $host;
    }

    /**
     * Your own checkout domain for the hosted payment pages; PayGate addresses such as checkout.paygate.to are refused.
     */
    public static function checkoutDomain(string $value): string
    {
        $host = self::normalise($value, 'checkout_domain');
        if (self::isPayGateHost($host)) {
            throw new InvalidArgumentException(sprintf('checkout_domain "%s" is a PayGate address. Use your own checkout domain (for example checkout.yourdomain.com) from https://paygate.to/white-label-api-custom-domain-guide/.', $value));
        }

        return $host;
    }

    /** PayGate's own addresses: paygate.to, paygate.sbs and their subdomains. */
    public static function isPayGateHost(string $host): bool
    {
        return $host === 'paygate.to' || $host === 'paygate.sbs' || (bool) preg_match('/\.paygate\.(to|sbs)$/', $host);
    }
}
