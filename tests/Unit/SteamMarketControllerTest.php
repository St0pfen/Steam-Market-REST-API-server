<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\SteamMarketController;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tests\Support\FakeSteamMarketService;

require_once __DIR__ . '/../Support/FakeSteamMarketService.php';

/**
 * Unit tests for SteamMarketController.
 *
 * Issue #23: a failed price lookup answered 200 and echoed internal exception
 * text, while the sibling endpoints mapped failures to 5xx.
 *
 * @package stopfen/steam-rest-api-php
 * @author Stopfen
 */
class SteamMarketControllerTest extends TestCase
{
    private FakeSteamMarketService $service;

    private SteamMarketController $controller;

    protected function setUp(): void
    {
        $this->service = new FakeSteamMarketService();
        $this->controller = new SteamMarketController(null, $this->service);
    }

    /**
     * @param array<string, mixed> $query
     */
    private function request(array $query = []): \Psr\Http\Message\ServerRequestInterface
    {
        return (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/steam/market/item/test')
            ->withQueryParams($query);
    }

    private function response(): ResponseInterface
    {
        return (new ResponseFactory())->createResponse();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ResponseInterface $response): array
    {
        $raw = (string)$response->getBody();
        $data = json_decode($raw, true);
        $this->assertIsArray($data, "Antwort ist kein JSON: {$raw}");

        return $data;
    }

    public function testMissingPriceDataAnswers404(): void
    {
        $this->service->priceResult = [
            'error' => 'No data received from Steam API',
            'error_type' => 'not_found',
            'item_name' => 'Test Item',
            'app_id' => 730,
            'success' => false,
        ];

        $response = $this->controller->getItemPrice($this->request(), $this->response(), ['itemName' => 'Test%20Item']);

        $this->assertSame(404, $response->getStatusCode());
        $data = $this->payload($response);
        $this->assertFalse($data['success']);
        $this->assertSame('Item price not available', $data['error']);
        $this->assertSame('Test Item', $data['item_name']);
    }

    public function testUpstreamFailureAnswers502WithoutInternalDetails(): void
    {
        $this->service->priceResult = [
            'error' => 'cURL error 28: Operation timed out for https://steamcommunity.com',
            'error_type' => 'upstream',
            'item_name' => 'Test Item',
            'app_id' => 730,
            'success' => false,
        ];

        $response = $this->controller->getItemPrice($this->request(), $this->response(), ['itemName' => 'Test%20Item']);

        $this->assertSame(502, $response->getStatusCode());
        $raw = (string)$response->getBody();
        $this->assertStringNotContainsString('cURL', $raw);
        $this->assertStringNotContainsString('steamcommunity.com', $raw);
        $this->assertFalse($this->payload($response)['success']);
    }

    public function testSuccessfulPriceLookupKeeps200AndPayload(): void
    {
        $this->service->priceResult = [
            'item_name' => 'Test Item',
            'lowest_price' => '24.56',
            'app_id' => 730,
            'success' => true,
        ];

        $response = $this->controller->getItemPrice($this->request(), $this->response(), ['itemName' => 'Test%20Item']);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('24.56', $this->payload($response)['lowest_price']);
    }

    public function testSearchCountIsClampedToLowerBound(): void
    {
        $this->service->searchResult = ['items' => [], 'success' => true];

        $this->controller->searchItems($this->request(['count' => '-1']), $this->response(), ['itemName' => 'AK-47']);

        $this->assertSame(1, $this->service->searchArgs[0]['count']);
    }

    public function testSearchCountIsClampedToUpperBound(): void
    {
        $this->service->searchResult = ['items' => [], 'success' => true];

        $this->controller->searchItems($this->request(['count' => '999']), $this->response(), ['itemName' => 'AK-47']);

        $this->assertSame(50, $this->service->searchArgs[0]['count']);
    }

    public function testSearchCountDefaultsToTen(): void
    {
        $this->service->searchResult = ['items' => [], 'success' => true];

        $this->controller->searchItems($this->request(), $this->response(), ['itemName' => 'AK-47']);

        $this->assertSame(10, $this->service->searchArgs[0]['count']);
    }

    public function testSearchUpstreamFailureAnswers502WithoutInternalDetails(): void
    {
        $this->service->searchResult = [
            'error' => 'Steam API request failed',
            'error_type' => 'upstream',
            'query' => 'AK-47',
            'app_id' => 730,
            'success' => false,
        ];

        $response = $this->controller->searchItems($this->request(), $this->response(), ['itemName' => 'AK-47']);

        $this->assertSame(502, $response->getStatusCode());
        $this->assertStringNotContainsString('steamcommunity.com', (string)$response->getBody());
        $this->assertFalse($this->payload($response)['success']);
    }

    public function testNonPositiveAppIdIsRejectedBeforeTheServiceIsCalled(): void
    {
        $response = $this->controller->getItemPrice($this->request(['app_id' => '-1']), $this->response(), ['itemName' => 'Test%20Item']);

        $this->assertSame(400, $response->getStatusCode());
        $this->assertFalse($this->payload($response)['success']);
        $this->assertSame([], $this->service->priceArgs, 'An invalid app_id must never reach the service');
    }

    public function testZeroAppIdIsRejectedInSearch(): void
    {
        $response = $this->controller->searchItems($this->request(['app_id' => '0']), $this->response(), ['itemName' => 'AK-47']);

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame([], $this->service->searchArgs);
    }

    public function testNonNumericAppIdIsRejectedInPopularItems(): void
    {
        $response = $this->controller->getPopularItems($this->request(['app_id' => 'abc']), $this->response());

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame([], $this->service->popularArgs);
    }

    public function testMissingAppIdStillDefaultsTo730(): void
    {
        $this->service->priceResult = ['item_name' => 'Test Item', 'success' => true];

        $this->controller->getItemPrice($this->request(), $this->response(), ['itemName' => 'Test%20Item']);

        $this->assertSame(730, $this->service->priceArgs[0]['app_id']);
    }

    public function testValidAppIdIsForwardedUnchanged(): void
    {
        $this->service->priceResult = ['item_name' => 'Test Item', 'success' => true];

        $this->controller->getItemPrice($this->request(['app_id' => '570']), $this->response(), ['itemName' => 'Test%20Item']);

        $this->assertSame(570, $this->service->priceArgs[0]['app_id']);
    }
}