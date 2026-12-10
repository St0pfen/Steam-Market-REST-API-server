<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\SteamMarketService;

/**
 * SteamMarketService double for controller tests: returns canned results and
 * records the arguments the controller passed down.
 *
 * @package stopfen/steam-rest-api-php
 * @author Stopfen
 */
class FakeSteamMarketService extends SteamMarketService
{
    /** @var array<int, array{item_name: string, app_id: int}> */
    public array $priceArgs = [];

    /** @var array<int, array{query: string, app_id: int, count: int}> */
    public array $searchArgs = [];

    /** @var array<int, array{app_id: int}> */
    public array $popularArgs = [];

    /** @var array<string, mixed> */
    public array $priceResult = [];

    /** @var array<string, mixed> */
    public array $searchResult = [];

    /** @var array<string, mixed> */
    public array $popularResult = [];

    public function getItemPrice(string $itemName, int $appId = 730): array
    {
        $this->priceArgs[] = ['item_name' => $itemName, 'app_id' => $appId];

        return $this->priceResult;
    }

    public function searchItems(string $query, int $appId = 730, int $count = 10): array
    {
        $this->searchArgs[] = ['query' => $query, 'app_id' => $appId, 'count' => $count];

        return $this->searchResult;
    }

    public function getPopularItems(int $appId = 730): array
    {
        $this->popularArgs[] = ['app_id' => $appId];

        return $this->popularResult;
    }
}