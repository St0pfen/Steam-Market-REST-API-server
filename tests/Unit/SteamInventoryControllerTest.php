<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\SteamInventoryController;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Unit tests for the integer validation in SteamInventoryController.
 *
 * Issue #34: `app_id` and `context_id` were cast with a bare `(int)` and no
 * lower bound, so `0`/negative (and non-numeric) input was forwarded to the
 * Steam Community URLs. The controller must reject such input with 400
 * before any upstream call is attempted, so these tests exercise the guard
 * paths only and never touch the network.
 *
 * @package stopfen/steam-rest-api-php
 * @author Stopfen
 */
class SteamInventoryControllerTest extends TestCase
{
    private SteamInventoryController $controller;

    protected function setUp(): void
    {
        $this->controller = new SteamInventoryController(null);
    }

    /**
     * @param array<string, mixed> $query
     */
    private function request(array $query = []): \Psr\Http\Message\ServerRequestInterface
    {
        return (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/steam/inventory/cs2/76561198000000000')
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
        $this->assertIsArray($data, "Response is not JSON: {$raw}");

        return $data;
    }

    public function testNonPositiveQueryAppIdIsRejected(): void
    {
        $response = $this->controller->getInventory($this->request(['app_id' => '-1']), $this->response(), [
            'identifier' => '76561198000000000',
        ]);

        $this->assertSame(400, $response->getStatusCode());
        $this->assertFalse($this->payload($response)['success']);
    }

    public function testNonPositiveQueryContextIdIsRejected(): void
    {
        $response = $this->controller->getInventory($this->request(['app_id' => '730', 'context_id' => '0']), $this->response(), [
            'identifier' => '76561198000000000',
        ]);

        $this->assertSame(400, $response->getStatusCode());
    }

    public function testNonPositiveRouteAppIdIsRejected(): void
    {
        $response = $this->controller->getInventory($this->request(), $this->response(), [
            'appId' => '-5',
            'identifier' => '76561198000000000',
        ]);

        $this->assertSame(400, $response->getStatusCode());
    }

    public function testNonPositiveAppIdIsRejectedOnHighestValue(): void
    {
        $response = $this->controller->getInventoryHighestValue($this->request(['app_id' => '0']), $this->response(), [
            'identifier' => '76561198000000000',
        ]);

        $this->assertSame(400, $response->getStatusCode());
        $this->assertFalse($this->payload($response)['success']);
    }

    public function testNonPositiveContextIdIsRejectedOnHighestValue(): void
    {
        $response = $this->controller->getInventoryHighestValue($this->request(['context_id' => '-2']), $this->response(), [
            'identifier' => '76561198000000000',
        ]);

        $this->assertSame(400, $response->getStatusCode());
    }
}
