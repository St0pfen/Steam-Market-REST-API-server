<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\SteamMarketService;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\FakeSteamApi;

require_once __DIR__ . '/../Support/FakeSteamApi.php';

/**
 * Unit tests for SteamMarketService.
 *
 * Covers the failure contract (issue #23: no exception text may reach the
 * client, failures must be classifiable) and the count clamp (issue #25).
 *
 * @package stopfen/steam-rest-api-php
 * @author Stopfen
 */
class SteamMarketServiceTest extends TestCase
{
    private FakeSteamApi $steamApi;

    private SteamMarketService $service;

    protected function setUp(): void
    {
        $this->steamApi = new FakeSteamApi();
        $this->service = new SteamMarketService(null, $this->steamApi);
    }

    public function testEmptyUpstreamPricingResponseIsClassifiedAsNotFound(): void
    {
        $this->steamApi->pricingResponse = null;

        $result = $this->service->getItemPrice('Does Not Exist', 730);

        $this->assertFalse($result['success']);
        $this->assertSame('not_found', $result['error_type']);
        $this->assertArrayNotHasKey('lowest_price', $result);
    }

    public function testUpstreamExceptionIsClassifiedAndItsMessageIsNotPropagated(): void
    {
        $this->steamApi->pricingError = new RuntimeException('cURL error 28: Operation timed out for https://steamcommunity.com');

        $result = $this->service->getItemPrice('AK-47 | Redline (Field-Tested)', 730);

        $this->assertFalse($result['success']);
        $this->assertSame('upstream', $result['error_type']);
        $this->assertStringNotContainsString('cURL', json_encode($result, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('timed out', json_encode($result, JSON_THROW_ON_ERROR));
    }

    public function testSearchExceptionMessageIsNotPropagated(): void
    {
        $this->steamApi->searchError = new RuntimeException('cURL error 28: Operation timed out');

        $result = $this->service->searchItems('AK-47', 730, 5);

        $this->assertFalse($result['success']);
        $this->assertStringNotContainsString('cURL', json_encode($result, JSON_THROW_ON_ERROR));
    }

    public function testPopularItemsExceptionMessageIsNotPropagated(): void
    {
        $this->steamApi->searchError = new RuntimeException('cURL error 28: Operation timed out');

        $result = $this->service->getPopularItems(730);

        $this->assertFalse($result['success']);
        $this->assertStringNotContainsString('cURL', json_encode($result, JSON_THROW_ON_ERROR));
    }

    public function testSearchCountIsClampedToAtLeastOneUpstream(): void
    {
        $this->service->searchItems('AK-47', 730, -5);

        $this->assertSame(1, $this->steamApi->searchCalls[0]['options']['count']);
    }

    public function testSearchCountIsClampedToAtMostOneHundredUpstream(): void
    {
        $this->service->searchItems('AK-47', 730, 500);

        $this->assertSame(100, $this->steamApi->searchCalls[0]['options']['count']);
    }

    /**
     * Measured 2026-12-10: steamcommunity.com/market/search/render answers
     * HTTP 404 with `"response": false`; the service still reported success
     * with an empty item list.
     */
    public function testSearchWithFailedUpstreamResponseIsNotSuccess(): void
    {
        $this->steamApi->searchResponse = ['code' => 404, 'message' => 'Not Found', 'response' => false];

        $result = $this->service->searchItems('AK-47', 730, 5);

        $this->assertFalse($result['success']);
        $this->assertSame('upstream', $result['error_type']);
        $this->assertArrayNotHasKey('items', $result);
    }

    public function testPopularItemsWithFailedUpstreamResponseIsNotSuccess(): void
    {
        $this->steamApi->searchResponse = ['code' => 404, 'message' => 'Not Found', 'response' => false];

        $result = $this->service->getPopularItems(730);

        $this->assertFalse($result['success']);
        $this->assertSame('upstream', $result['error_type']);
    }

    /**
     * Measured 2026-12-10: for an unknown market_hash_name stealth priceoverview
     * answers `{"success":false}`, which the vendor client flattens into an
     * all-zero payload - previously reported as success:true.
     */
    public function testPricingPayloadWithOnlyZerosIsClassifiedAsNotFound(): void
    {
        $this->steamApi->pricingResponse = [
            'response' => [
                'volume' => 0,
                'lowest_price' => 0,
                'lowest_price_str' => 0,
                'median_price' => 0,
                'median_price_str' => 0,
            ],
        ];

        $result = $this->service->getItemPrice('Definitely Not An Item Xyz', 730);

        $this->assertFalse($result['success']);
        $this->assertSame('not_found', $result['error_type']);
    }
}