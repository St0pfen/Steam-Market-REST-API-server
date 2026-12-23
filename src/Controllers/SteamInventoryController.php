<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\SteamInventoryService;
use App\Services\SteamSocialService;
use App\Services\SteamMarketService;
use App\Services\LoggerService;
use App\Helpers\SteamWebApiHelper;
use App\Helpers\ResponseHelper;
use App\Helpers\RequestHelper;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * SteamInventoryController
 *
 * Handles Steam inventory-related endpoints: fetch inventory and filter for highest value items.
 * All comments and names are in English for clarity and maintainability.
 * 
 * @package stopfen/steam-rest-api-php
 * @author @St0pfen
 * @version 1.0.0
 */
class SteamInventoryController
{
    private ?LoggerService $logger = null;
    private SteamInventoryService $inventoryService;
    private SteamSocialService $socialService;
    private SteamMarketService $marketService;
    private SteamWebApiHelper $webApi;

    public function __construct(?LoggerService $logger = null)
    {
        $this->logger = $logger ?? new LoggerService();
        $this->webApi = new SteamWebApiHelper($this->logger);
        $this->inventoryService = new SteamInventoryService($this->logger, $this->webApi);
        $this->socialService = new SteamSocialService($this->logger);
        $this->marketService = new SteamMarketService($this->logger);
    }

    private function jsonError(Response $response, \Throwable $e): Response
    {
        if ($this->logger) {
            $this->logger->error('Internal server error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }
        error_log($e->getMessage() . "\n" . $e->getTraceAsString());
        return ResponseHelper::jsonResponse($response, ['success' => false], 500);
    }

    /**
     * Resolve an app/context id from a route argument or the query string.
     *
     * @param Request $request The HTTP request
     * @param string|null $routeValue Value taken from the route, if any
     * @param string $queryKey Query parameter to fall back to
     * @param int $default Fallback when neither source supplies a value
     * @return int|null The resolved id, or null when a supplied value is not a
     *                  positive integer
     */
    private function resolvePositiveId(Request $request, ?string $routeValue, string $queryKey, int $default): ?int
    {
        if ($routeValue !== null) {
            return is_numeric($routeValue) && (int)$routeValue >= 1 ? (int)$routeValue : null;
        }

        return RequestHelper::positiveInt($request, $queryKey, $default);
    }

    /**
     * 400 response for a present-but-invalid app_id / context_id.
     */
    private function idError(Response $response): Response
    {
        return ResponseHelper::jsonResponse($response, [
            'error' => 'Parameters "app_id" and "context_id" must be positive integers',
            'success' => false,
        ], 400);
    }

    /**
     * Get Steam profile inventory.
     *
     * @param Request $request HTTP request
     * @param Response $response HTTP response
     * @param array $args Route arguments
     * @return Response JSON response with inventory data or error
     */
    public function getInventory(Request $request, Response $response, array $args): Response
    {
        try {
            $identifier = $args['identifier'] ?? '';
            $appId = $this->resolvePositiveId($request, $args['appId'] ?? null, 'app_id', 730);
            $contextId = $this->resolvePositiveId($request, $args['contextId'] ?? null, 'context_id', 2);
            if ($appId === null || $contextId === null) {
                return $this->idError($response);
            }
            if (empty($identifier)) {
                return ResponseHelper::jsonResponse($response, ['error' => 'Steam ID or profile identifier is required', 'success' => false], 400);
            }
            $steamId = $this->socialService->resolveSteamId($identifier);
            if (!$steamId) {
                return ResponseHelper::jsonResponse($response, ['error' => 'Steam profile not found', 'success' => false], 404);
            }
            $inventoryData = $this->inventoryService->getInventory($steamId, $appId, $contextId);
            if (!$inventoryData) {
                return ResponseHelper::jsonResponse($response, ['error' => 'Inventory not accessible or empty', 'success' => false], 404);
            }
            return ResponseHelper::jsonResponse($response, ['inventory' => $inventoryData, 'success' => true, 'timestamp' => date('Y-m-d H:i:s')]);
        } catch (\Throwable $e) {
            return $this->jsonError($response, $e);
        }
    }

    /**
     * Get highest value (Covert) items in inventory, including market data.
     *
     * @param Request $request HTTP request
     * @param Response $response HTTP response
     * @param array $args Route arguments
     * @return Response JSON response with only Covert items and their market data
     */
    public function getInventoryHighestValue(Request $request, Response $response, array $args): Response
    {
        try {
            $identifier = $args['identifier'] ?? '';
            $appId = $this->resolvePositiveId($request, null, 'app_id', 730);
            $contextId = $this->resolvePositiveId($request, null, 'context_id', 2);
            if ($appId === null || $contextId === null) {
                return $this->idError($response);
            }
            if (empty($identifier)) {
                return ResponseHelper::jsonResponse($response, ['error' => 'Steam ID or profile identifier is required', 'success' => false], 400);
            }
            $steamId = $this->socialService->resolveSteamId($identifier);
            if (!$steamId) {
                return ResponseHelper::jsonResponse($response, ['error' => 'Steam profile not found', 'success' => false], 404);
            }
            $inventoryData = $this->inventoryService->getInventory($steamId, $appId, $contextId);
            if (!$inventoryData || !isset($inventoryData['items']) || !is_array($inventoryData['items'])) {
                return ResponseHelper::jsonResponse($response, ['error' => 'Inventory not accessible or empty', 'success' => false], 404);
            }
            $covertItems = [];
            foreach ($inventoryData['items'] as $item) {
                if (isset($item['rarity']) && $item['rarity'] === 'Covert') {
                    $item['market_data'] = $this->marketService->getItemPrice($item['market_hash_name'], $appId);
                    $covertItems[] = $item;
                }
            }
            return ResponseHelper::jsonResponse($response, ['covert_items' => $covertItems, 'success' => true, 'timestamp' => date('Y-m-d H:i:s')]);
        } catch (\Throwable $e) {
            return $this->jsonError($response, $e);
        }
    }
}