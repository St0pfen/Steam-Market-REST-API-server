<?php
/**
 * Unit tests for SteamShopService.
 *
 * Issue #21: the Steam Store calls used a bare file_get_contents() with no
 * timeout, user agent or status handling, so a dead upstream was reported as
 * success:true with an empty list. These tests drive the transport seam.
 *
 * @package stopfen/steam-rest-api-php
 * @author Stopfen
 */

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\SteamShopService;
use PHPUnit\Framework\TestCase;

class SteamShopServiceTest extends TestCase
{
    /**
     * Build a service whose HTTP transport is stubbed.
     *
     * @param string|false $response Body returned by the transport
     * @param array<int, string> $requestedUrls Captured URLs
     */
    private function service(string|false $response, array &$requestedUrls = []): SteamShopService
    {
        return new class($response, $requestedUrls) extends SteamShopService {
            /** @var array<int, string> */
            public array $urls = [];

            public function __construct(private string|false $response, array &$requestedUrls)
            {
                parent::__construct(null);
                $this->urls = &$requestedUrls;
            }

            protected function httpGet(string $url): string|false
            {
                $this->urls[] = $url;

                return $this->response;
            }
        };
    }

    public function testFindAppByNameReportsUpstreamFailureWhenTransportFails(): void
    {
        $result = $this->service(false)->findAppByName('Portal');

        $this->assertFalse($result['success']);
        $this->assertSame('upstream', $result['error_type']);
        $this->assertSame([], $result['apps']);
        $this->assertSame(0, $result['count']);
    }

    public function testFindAppByNameRejectsNonJsonBodyAsUpstreamFailure(): void
    {
        $result = $this->service('<html>429 Too Many Requests</html>')->findAppByName('Portal');

        $this->assertFalse($result['success']);
        $this->assertSame('upstream', $result['error_type']);
    }

    public function testFindAppByNameParsesMatchingApps(): void
    {
        $body = json_encode([
            'items' => [
                ['type' => 'app', 'id' => 400, 'name' => 'Portal', 'tiny_image' => 'img', 'price' => ['final' => 1999]],
                ['type' => 'dlc', 'id' => 401, 'name' => 'Portal DLC'],
            ],
        ]);

        $urls = [];
        $result = $this->service($body, $urls)->findAppByName('Portal');

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['count']);
        $this->assertSame(400, $result['apps'][0]['id']);
        $this->assertStringStartsWith('https://store.steampowered.com/api/storesearch/', $urls[0]);
    }

    public function testGetAppDetailsReportsUpstreamFailureWhenTransportFails(): void
    {
        $result = $this->service(false)->getAppDetails(620);

        $this->assertFalse($result['success']);
        $this->assertSame('upstream', $result['error_type']);
        $this->assertSame(620, $result['app_id']);
    }

    public function testGetAppDetailsReturnsNotFoundForUnknownApp(): void
    {
        $body = json_encode([999 => ['success' => false]]);

        $result = $this->service($body)->getAppDetails(999);

        $this->assertFalse($result['success']);
        $this->assertSame('not_found', $result['error_type']);
    }
}
