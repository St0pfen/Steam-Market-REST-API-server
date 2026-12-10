<?php

declare(strict_types=1);

namespace Tests\Support;

use SteamApi\SteamApi;

/**
 * SteamApi double.
 *
 * Records the options the services forward upstream and answers with canned
 * data (or throws) instead of performing real HTTP requests, so failure paths
 * can be exercised deterministically.
 *
 * @package stopfen/steam-rest-api-php
 * @author Stopfen
 */
class FakeSteamApi extends SteamApi
{
    /** @var array<int, array{app_id: int, options: array<string, mixed>}> */
    public array $searchCalls = [];

    /** @var array<int, array{app_id: int, options: array<string, mixed>}> */
    public array $pricingCalls = [];

    /** @var array<string, mixed>|null */
    public ?array $searchResponse = null;

    /** @var array<string, mixed>|null */
    public ?array $pricingResponse = null;

    public ?\Throwable $searchError = null;

    public ?\Throwable $pricingError = null;

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>|null
     */
    public function searchItems(int $appId = 730, array $options = [])
    {
        $this->searchCalls[] = ['app_id' => $appId, 'options' => $options];

        if ($this->searchError !== null) {
            throw $this->searchError;
        }

        return $this->searchResponse;
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>|null
     */
    public function getItemPricing(int $appId = 730, array $options = [])
    {
        $this->pricingCalls[] = ['app_id' => $appId, 'options' => $options];

        if ($this->pricingError !== null) {
            throw $this->pricingError;
        }

        return $this->pricingResponse;
    }
}