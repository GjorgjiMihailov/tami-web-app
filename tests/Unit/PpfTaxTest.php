<?php

namespace Tests\Unit;

use App\Support\Ppf\PpfTax;
use PHPUnit\Framework\TestCase;

class PpfTaxTest extends TestCase
{
    public function test_tax_is_ten_percent_of_gross_without_deductions(): void
    {
        $this->assertSame(['deductions' => 0, 'tax' => 1000, 'net' => 9000], PpfTax::fromGross(10000, 0));
    }

    public function test_deductions_lower_the_tax_base_but_not_the_net(): void
    {
        $this->assertSame(['deductions' => 2500, 'tax' => 750, 'net' => 9250], PpfTax::fromGross(10000, 25));
    }

    public function test_the_gross_is_found_from_the_net(): void
    {
        $this->assertSame(10000, PpfTax::grossFromNet(9000, 0));
        $this->assertSame(10000, PpfTax::grossFromNet(9250, 25));
        $this->assertSame(5000, PpfTax::grossFromNet(5000, 100));
    }

    /** Секое договорено нето мора да се добие точно, до денар. */
    public function test_every_net_comes_out_exactly(): void
    {
        foreach ([0.0, 25.0, 33.33, 60.0] as $percent) {
            for ($net = 1; $net <= 3000; $net++) {
                $gross = PpfTax::grossFromNet($net, $percent);
                $this->assertSame($net, PpfTax::fromGross($gross, $percent)['net'], "{$net} / {$percent}%");
            }
        }
    }
}
