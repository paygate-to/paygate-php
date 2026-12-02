<?php

declare(strict_types=1);

namespace PayGate;

use PayGate\Callback\CallbackVerifier;
use PayGate\Card\CardApi;
use PayGate\Crypto\CryptoApi;
use PayGate\Exception\InvalidArgumentException;
use PayGate\Http\ApiRequester;
use PayGate\Http\CurlHttpClient;
use PayGate\Http\HttpClientInterface;
use PayGate\Support\Host;

/**
 * Entry point of the PayGate.to PHP SDK.
 *
 *     $paygate = new PayGate\Client([
 *         'api_domain'      => 'api-myshop-1a2b3c4d5e6f7a8b9c0d1e2f.paygate.to', // required: your dedicated endpoint or own API domain
 *         'checkout_domain' => 'checkout.myshop.com',                             // your own domain, for hosted payment pages
 *     ]);
 *
 *     $paygate->card();    // card payments (Visa, Mastercard, Apple Pay, Google Pay...), payouts in USDC
 *     $paygate->crypto();  // crypto payments with a QR code on your site, or the hosted multi-coin page
 *     $paygate->callbacks(); // verify PayGate.to's signature on payment confirmations
 */
final class Client
{
    public const VERSION = '2.0.0';

    /** @var ApiRequester */
    private $requester;

    /** @var string */
    private $checkoutHost;

    /** @var CardApi|null */
    private $card;

    /** @var CryptoApi|null */
    private $crypto;

    /** @var CallbackVerifier|null */
    private $callbacks;

    /**
     * @param array{
     *     api_domain?: string,
     *     checkout_domain?: string,
     *     timeout?: float|int,
     *     connect_timeout?: float|int,
     *     retries?: int,
     *     http_client?: HttpClientInterface,
     *     user_agent?: string
     * } $options
     *
     * api_domain      Required. Host for API calls: your free dedicated endpoint (api-….paygate.to) or your own API domain.
     *                 The shared api.paygate.to no longer accepts requests.
     * checkout_domain Your own domain for the hosted payment pages (required to build hosted payment URLs).
     *                 PayGate addresses such as checkout.paygate.to are not accepted.
     * timeout         Seconds before a request is abandoned (default 30).
     * connect_timeout Seconds allowed to connect (default 10).
     * retries         Extra attempts for GET requests that fail at the network level (default 1). POST is never retried.
     * http_client     Your own HttpClientInterface implementation.
     * user_agent      Overrides the User-Agent header.
     */
    public function __construct(array $options = [])
    {
        $known = ['api_domain', 'checkout_domain', 'timeout', 'connect_timeout', 'retries', 'http_client', 'user_agent'];
        $unknown = array_diff(array_keys($options), $known);
        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown option(s): ' . implode(', ', $unknown) . '. Known options: ' . implode(', ', $known) . '.');
        }

        $apiHost = Host::apiDomain(isset($options['api_domain']) ? (string) $options['api_domain'] : '');
        $this->checkoutHost = isset($options['checkout_domain']) && $options['checkout_domain'] !== '' ? Host::checkoutDomain((string) $options['checkout_domain']) : '';

        $http = $options['http_client'] ?? null;
        if ($http !== null && !$http instanceof HttpClientInterface) {
            throw new InvalidArgumentException('http_client must implement ' . HttpClientInterface::class . '.');
        }
        if ($http === null) {
            $http = new CurlHttpClient((float) ($options['timeout'] ?? 30), (float) ($options['connect_timeout'] ?? 10));
        }

        $userAgent = isset($options['user_agent']) && $options['user_agent'] !== '' ? (string) $options['user_agent'] : 'paygate-php/' . self::VERSION;
        $this->requester = new ApiRequester($http, $apiHost, $userAgent, (int) ($options['retries'] ?? 1));
    }

    /** Card payments: wallets, hosted payment links, providers, conversion, status. */
    public function card(): CardApi
    {
        if ($this->card === null) {
            $this->card = new CardApi($this->requester, $this->checkoutHost);
        }

        return $this->card;
    }

    /** Crypto payments: coin list, per-coin wallets and QR codes, hosted multi-coin page, status. */
    public function crypto(): CryptoApi
    {
        if ($this->crypto === null) {
            $this->crypto = new CryptoApi($this->requester, $this->checkoutHost);
        }

        return $this->crypto;
    }

    /** Verifier for PayGate.to's signature on payment confirmations, with the published key bundled. */
    public function callbacks(): CallbackVerifier
    {
        if ($this->callbacks === null) {
            $this->callbacks = new CallbackVerifier();
        }

        return $this->callbacks;
    }

    /** The API host in use (for example api-myshop-1a2b3c4d5e6f7a8b9c0d1e2f.paygate.to). */
    public function getApiDomain(): string
    {
        return $this->requester->apiHost();
    }

    /** Your checkout host for hosted payment pages ('' when none was given). */
    public function getCheckoutDomain(): string
    {
        return $this->checkoutHost;
    }
}
