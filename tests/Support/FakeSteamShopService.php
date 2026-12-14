<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\SteamShopService;

/**
 * SteamShopService double for controller tests: returns canned results and
 * records the arguments the controller passed down.
 *
 * @package stopfen/steam-rest-api-php
 * @author Stopfen
 */
class FakeSteamShopService extends SteamShopService
{
    /** @var array<int, string> */
    public array $searchArgs = [];

    /** @var array<int, int> */
    public array $detailsArgs = [];

    /** @var array<string, mixed> */
    public array $searchResult = [];

    /** @var array<string, mixed> */
    public array $detailsResult = [];

    public function __construct()
    {
        // Skip the parent constructor: no SteamApi client or logger needed.
    }

    public function findAppByName(string $appName): array
    {
        $this->searchArgs[] = $appName;

        return $this->searchResult;
    }

    public function getAppDetails(int $appId): array
    {
        $this->detailsArgs[] = $appId;

        return $this->detailsResult;
    }
}
