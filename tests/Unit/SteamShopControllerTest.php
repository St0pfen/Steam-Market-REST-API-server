<?php
/**
 * Unit tests for SteamShopController.
 *
 * Issue #21: a failed Steam Store fetch answered HTTP 200 with success:true.
 * The controller must surface upstream outages as 502 instead.
 *
 * @package stopfen/steam-rest-api-php
 * @author Stopfen
 */

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\SteamShopController;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tests\Support\FakeSteamShopService;

require_once __DIR__ . '/../Support/FakeSteamShopService.php';

class SteamShopControllerTest extends TestCase
{
    private FakeSteamShopService $service;

    private SteamShopController $controller;

    protected function setUp(): void
    {
        $this->service = new FakeSteamShopService();
        $this->controller = new SteamShopController(null, $this->service);
    }

    private function request(): ServerRequestInterface
    {
        return (new ServerRequestFactory())->createServerRequest('GET', '/api/v1/steam/find-app/Portal');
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
        $data = json_decode((string) $response->getBody(), true);
        $this->assertIsArray($data);

        return $data;
    }

    public function testFindAppByNameMapsUpstreamFailureTo502(): void
    {
        $this->service->searchResult = [
            'error' => 'Steam Store API unreachable',
            'error_type' => 'upstream',
            'search_term' => 'Portal',
            'success' => false,
        ];

        $response = $this->controller->findAppByName($this->request(), $this->response(), ['app-name' => 'Portal']);

        $this->assertSame(502, $response->getStatusCode());
        $this->assertFalse($this->payload($response)['success']);
    }

    public function testFindAppByNameKeeps200OnSuccess(): void
    {
        $this->service->searchResult = ['apps' => [], 'count' => 0, 'success' => true];

        $response = $this->controller->findAppByName($this->request(), $this->response(), ['app-name' => 'Portal']);

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testGetAppDetailsMapsUpstreamFailureTo502(): void
    {
        $this->service->detailsResult = [
            'error' => 'Steam Store API unreachable',
            'error_type' => 'upstream',
            'app_id' => 620,
            'success' => false,
        ];

        $response = $this->controller->getAppDetails($this->request(), $this->response(), ['appId' => '620']);

        $this->assertSame(502, $response->getStatusCode());
        $this->assertFalse($this->payload($response)['success']);
    }

    public function testGetAppDetailsMapsNotFoundTo404(): void
    {
        $this->service->detailsResult = [
            'error' => 'App not found or not available',
            'error_type' => 'not_found',
            'app_id' => 999,
            'success' => false,
        ];

        $response = $this->controller->getAppDetails($this->request(), $this->response(), ['appId' => '999']);

        $this->assertSame(404, $response->getStatusCode());
    }
}
