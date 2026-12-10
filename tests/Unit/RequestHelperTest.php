<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Helpers\RequestHelper;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Unit tests for RequestHelper::clampedInt().
 *
 * `min()` was an upper clamp only, so `count=0` and negative counts reached
 * the upstream Steam API verbatim (issue #25).
 *
 * @package stopfen/steam-rest-api-php
 * @author Stopfen
 */
class RequestHelperTest extends TestCase
{
    /**
     * @param array<string, mixed> $params
     */
    private function requestWith(array $params): \Psr\Http\Message\ServerRequestInterface
    {
        return (new ServerRequestFactory())
            ->createServerRequest('GET', '/api/v1/test')
            ->withQueryParams($params);
    }

    public function testNegativeValueClampsToMinimum(): void
    {
        $this->assertSame(1, RequestHelper::clampedInt($this->requestWith(['count' => '-1']), 'count', 10, 1, 50));
    }

    public function testZeroClampsToMinimum(): void
    {
        $this->assertSame(1, RequestHelper::clampedInt($this->requestWith(['count' => '0']), 'count', 10, 1, 50));
    }

    public function testValueAboveMaximumClampsToMaximum(): void
    {
        $this->assertSame(50, RequestHelper::clampedInt($this->requestWith(['count' => '999']), 'count', 10, 1, 50));
    }

    public function testValueInsideRangeIsPreserved(): void
    {
        $this->assertSame(25, RequestHelper::clampedInt($this->requestWith(['count' => '25']), 'count', 10, 1, 50));
    }

    public function testMissingParameterUsesDefault(): void
    {
        $this->assertSame(10, RequestHelper::clampedInt($this->requestWith([]), 'count', 10, 1, 50));
    }

    public function testNonNumericParameterUsesDefault(): void
    {
        $this->assertSame(10, RequestHelper::clampedInt($this->requestWith(['count' => 'abc']), 'count', 10, 1, 50));
    }
}