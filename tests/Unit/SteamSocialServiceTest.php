<?php
/**
 * Unit tests for SteamSocialService::resolveSteamId()
 *
 * Covers the identifier formats the API documents as valid: a bare Steam64 ID
 * and a canonical profile URL of the form /profiles/<steamid64>. Neither needs
 * a vanity lookup, so the resolution must happen before any upstream call.
 *
 * @package stopfen/steam-rest-api-php
 * @author Stopfen
 */

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\SteamSocialService;
use PHPUnit\Framework\TestCase;

class SteamSocialServiceTest extends TestCase
{
    private SteamSocialService $service;

    protected function setUp(): void
    {
        // No logger: resolution of an embedded Steam64 ID must not need one.
        $this->service = new SteamSocialService();
    }

    public function testBareSteam64IdResolvesToItself(): void
    {
        $this->assertSame('76561198037867621', $this->service->resolveSteamId('76561198037867621'));
    }

    public function testCanonicalProfilesUrlResolvesToEmbeddedSteam64Id(): void
    {
        $this->assertSame(
            '76561198037867621',
            $this->service->resolveSteamId('https://steamcommunity.com/profiles/76561198037867621')
        );
    }

    public function testCanonicalProfilesUrlWithTrailingSlashResolves(): void
    {
        $this->assertSame(
            '76561198037867621',
            $this->service->resolveSteamId('https://steamcommunity.com/profiles/76561198037867621/')
        );
    }

    public function testNonSteam64DigitsInProfilesUrlDoNotResolve(): void
    {
        // 16-digit id: not a Steam64 ID, must not be passed off as one.
        $this->assertNull($this->service->resolveSteamId('https://steamcommunity.com/profiles/7656119803786762'));
    }
}
