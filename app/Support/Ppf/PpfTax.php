<?php

namespace App\Support\Ppf;

/**
 * Пресметка за приказ кај исплата на физичко лице:
 *
 *   одбитоци = бруто × процент признати трошоци
 *   данок    = 10% од (бруто − одбитоци)
 *   нето     = бруто − данок
 *
 * Во XML-от до УЈП оди само брутото, па ова не го менува поднесокот. Сè е во
 * цели денари, половина нагоре, со целобројна аритметика.
 */
final class PpfTax
{
    public const RATE = 10;

    /** @return array{deductions: int, tax: int, net: int} */
    public static function fromGross(int $gross, float $percent): array
    {
        // Процентот во стотинки (25% = 2500), за да нема децимални остатоци.
        $deductions = intdiv($gross * (int) round($percent * 100) + 5000, 10000);
        $tax = intdiv(($gross - $deductions) * self::RATE + 50, 100);

        return ['deductions' => $deductions, 'tax' => $tax, 'net' => $gross - $tax];
    }

    /** Брутото во цели денари чие нето е точно договореното. */
    public static function grossFromNet(int $net, float $percent): int
    {
        $estimate = (int) round($net / (1 - self::RATE / 100 * (1 - $percent / 100)));

        // Заокружувањата ја поместуваат проценката за најмногу денар-два.
        foreach ([0, -1, 1, -2, 2, -3, 3] as $offset) {
            if (self::fromGross($estimate + $offset, $percent)['net'] === $net) {
                return $estimate + $offset;
            }
        }

        return $estimate;
    }
}
