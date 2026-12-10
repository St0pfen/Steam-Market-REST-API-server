<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Helpers\SteamImageHelper;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\FakeSteamApi;

require_once __DIR__ . '/../Support/FakeSteamApi.php';

/**
 * Unit tests for SteamImageHelper.
 *
 * The image lookup is best effort: an upstream failure must degrade to a
 * `null` image URL, never take the whole request down (issue #26).
 *
 * @package stopfen/steam-rest-api-php
 * @author Stopfen
 */
class SteamImageHelperTest extends TestCase
{
    public function testFailingLookupWithoutLoggerReturnsNullInsteadOfFatalError(): void
    {
        $steamApi = new FakeSteamApi();
        $steamApi->searchError = new RuntimeException('upstream exploded');

        // No logger (the constructor default) - the catch block must not
        // dereference it.
        $helper = new SteamImageHelper(null, $steamApi);

        $this->assertNull($helper->getItemImageFromMarket('AK-47 | Redline (Field-Tested)', 730));
    }

    public function testSuccessfulLookupBuildsCdnImageUrl(): void
    {
        $steamApi = new FakeSteamApi();
        $steamApi->searchResponse = [
            'response' => [
                'results' => [
                    ['asset_description' => ['icon_url' => 'abc-123']],
                ],
            ],
        ];

        $helper = new SteamImageHelper(null, $steamApi);

        $this->assertSame(
            'https://community.cloudflare.steamstatic.com/economy/image/abc-123',
            $helper->getItemImageFromMarket('AK-47 | Redline (Field-Tested)', 730)
        );
    }

    public function testEmptyResultReturnsNull(): void
    {
        $steamApi = new FakeSteamApi();
        $steamApi->searchResponse = ['response' => ['results' => []]];

        $helper = new SteamImageHelper(null, $steamApi);

        $this->assertNull($helper->getItemImageFromMarket('nonexistent', 730));
    }
}