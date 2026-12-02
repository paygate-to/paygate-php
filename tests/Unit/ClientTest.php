<?php

declare(strict_types=1);

namespace PayGate\Tests\Unit;

use PayGate\Callback\CallbackVerifier;
use PayGate\Client;
use PayGate\Exception\ApiException;
use PayGate\Exception\InvalidArgumentException;
use PayGate\Exception\TransportException;
use PayGate\Tests\FakeHttpClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    public function testApiDomainIsRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('api_domain is required');
        new Client(['http_client' => new FakeHttpClient()]);
    }

    #[DataProvider('sharedHosts')]
    public function testRejectsSharedPayGateApiHosts(string $host): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Client(['api_domain' => $host, 'http_client' => new FakeHttpClient()]);
    }

    /** @return array<string, array{string}> */
    public static function sharedHosts(): array
    {
        return ['api.paygate.to' => ['api.paygate.to'], 'https sbs' => ['https://api.paygate.sbs/'], 'checkout' => ['checkout.paygate.to'], 'not a lane' => ['api-foo.paygate.to']];
    }

    public function testRejectsPayGateCheckoutDomain(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('checkout_domain');
        new Client(['api_domain' => 'api.example8585859.com', 'checkout_domain' => 'checkout.paygate.sbs', 'http_client' => new FakeHttpClient()]);
    }

    public function testHostedUrlNeedsCheckoutDomain(): void
    {
        $client = new Client(['api_domain' => 'api.example8585859.com', 'http_client' => new FakeHttpClient()]);
        self::assertSame('', $client->getCheckoutDomain());
        self::assertInstanceOf(CallbackVerifier::class, $client->callbacks());
        self::assertSame($client->card(), $client->card());
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('checkout_domain is required');
        $client->card()->paymentUrl('addr', '10', 'buyer@example8585859.com', 'USD');
    }

    public function testDedicatedDomainIsNormalised(): void
    {
        $client = new Client(['api_domain' => 'https://API-MyShop-0123456789ABCDEF01234567.paygate.to/', 'checkout_domain' => 'pay.example8585859.com', 'http_client' => new FakeHttpClient()]);
        self::assertSame('api-myshop-0123456789abcdef01234567.paygate.to', $client->getApiDomain());
        self::assertSame('pay.example8585859.com', $client->getCheckoutDomain());
    }

    public function testOwnApiDomainIsAccepted(): void
    {
        $client = new Client(['api_domain' => 'api.example8585859.com', 'http_client' => new FakeHttpClient()]);
        self::assertSame('api.example8585859.com', $client->getApiDomain());
    }

    public function testRejectsUnknownOption(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('apiDomain');
        new Client(['apiDomain' => 'x']);
    }

    public function testRejectsBadHost(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Client(['api_domain' => 'not a host']);
    }

    public function testRejectsBadHttpClient(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Client(['api_domain' => 'api-test8585859-0123456789abcdef01234567.paygate.to', 'http_client' => new \stdClass()]);
    }

    public function testRequestsUseHttpsAndUserAgent(): void
    {
        $http = (new FakeHttpClient())->queue(['coin' => 'Bitcoin', 'minimum' => '0.0001', 'prices' => ['USD' => '60000']]);
        (new Client(['api_domain' => 'api-test8585859-0123456789abcdef01234567.paygate.to', 'http_client' => $http]))->crypto()->info('btc');
        $req = $http->last();
        self::assertSame('GET', $req['method']);
        self::assertSame('https://api-test8585859-0123456789abcdef01234567.paygate.to/crypto/btc/info.php', $req['url']);
        self::assertStringStartsWith('paygate-php/', $req['headers']['User-Agent']);
    }

    public function testGetIsRetriedOnceOnNetworkFailure(): void
    {
        $http = (new FakeHttpClient())->queueFailure()->queue(['coin' => 'Bitcoin', 'minimum' => '0.0001', 'prices' => []]);
        $info = (new Client(['api_domain' => 'api-test8585859-0123456789abcdef01234567.paygate.to', 'http_client' => $http]))->crypto()->info('btc');
        self::assertSame('Bitcoin', $info['coin']);
        self::assertCount(2, $http->requests);
    }

    public function testRetriesCanBeDisabled(): void
    {
        $http = (new FakeHttpClient())->queueFailure();
        $this->expectException(TransportException::class);
        (new Client(['api_domain' => 'api-test8585859-0123456789abcdef01234567.paygate.to', 'http_client' => $http, 'retries' => 0]))->crypto()->info('btc');
    }

    public function testPostIsNeverRetried(): void
    {
        $http = (new FakeHttpClient())->queueFailure();
        try {
            (new Client(['api_domain' => 'api-test8585859-0123456789abcdef01234567.paygate.to', 'http_client' => $http]))->crypto()->createHostedWallet(['btc' => 'bc1qexample'], 10, 'USD', 'https://shop.example/cb?order=1');
            self::fail('Expected TransportException');
        } catch (TransportException $e) {
            self::assertCount(1, $http->requests);
        }
    }

    /**
     * @dataProvider errorResponses
     */
    #[DataProvider('errorResponses')]
    public function testErrorResponsesThrowApiException(string $body, int $status): void
    {
        $http = (new FakeHttpClient())->queue($body, $status);
        try {
            (new Client(['api_domain' => 'api-test8585859-0123456789abcdef01234567.paygate.to', 'http_client' => $http]))->crypto()->info('btc');
            self::fail('Expected ApiException');
        } catch (ApiException $e) {
            self::assertSame($status, $e->getStatusCode());
            self::assertSame($body, $e->getResponseBody());
        }
    }

    /** @return array<string,array{string,int}> */
    public static function errorResponses(): array
    {
        return [
            'http 500' => ['{"status":"error","message":"down"}', 500],
            'status error' => ['{"status":"error","message":"invalid wallet"}', 200],
            'not json' => ['<html>Bad gateway</html>', 200],
            'http 404' => ['{"status":"error","message":"not found"}', 404],
        ];
    }

    public function testApiErrorMessageIsSurfaced(): void
    {
        $http = (new FakeHttpClient())->queue(['status' => 'error', 'message' => 'Invalid payout wallet']);
        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('Invalid payout wallet');
        (new Client(['api_domain' => 'api-test8585859-0123456789abcdef01234567.paygate.to', 'http_client' => $http]))->card()->createWallet('0xabc', 'https://shop.example/cb?order=1');
    }
}
