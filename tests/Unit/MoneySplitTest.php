<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class MoneySplitTest extends TestCase
{
    public function testSplitEqualPreservesExactSumAfterRounding(): void
    {
        $total = Money::toMinorUnits('100000'); // 100000.00 -> 10000000 minor units
        $splits = Money::splitEqual($total, [1, 2, 3]);

        self::assertSame($total, array_sum($splits));
        self::assertSame('33333.34', Money::fromMinorUnits($splits[1]));
        self::assertSame('33333.33', Money::fromMinorUnits($splits[2]));
        self::assertSame('33333.33', Money::fromMinorUnits($splits[3]));
    }

    public function testSplitByWeightsLargestRemainderPreservesExactSum(): void
    {
        $total = Money::toMinorUnits('100.00');
        $splits = Money::splitByWeights($total, [10 => 1, 20 => 1, 30 => 1]);
        self::assertSame($total, array_sum($splits));

        $shares = Money::splitByWeights(Money::toMinorUnits('250000'), [1 => 2, 2 => 3, 3 => 2]);
        self::assertSame(Money::toMinorUnits('250000'), array_sum($shares));
    }

    public function testSplitExactRejectsMismatchedTotal(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::splitExact(Money::toMinorUnits('100000'), [1 => '50000', 2 => '40000']);
    }
}
