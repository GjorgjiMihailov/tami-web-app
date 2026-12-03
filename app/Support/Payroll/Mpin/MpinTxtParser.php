<?php

namespace App\Support\Payroll\Mpin;

use App\Support\Payroll\MpinObvrznik;
use InvalidArgumentException;

/**
 * Обратната насока на MpinTxtBuilder: чита МПИН .txt од стариот софтвер.
 * Распоредот на колоните е оној опишан кај градителот; тука се земаат само
 * колоните што му требаат на увозот на вработени.
 */
final class MpinTxtParser
{
    private const WORKER_COLUMNS = 47;

    public static function parse(string $bytes): MpinTxtFile
    {
        $lines = preg_split('/\r\n|\n/', self::toUtf8($bytes));

        $parameters = explode(';', $lines[0] ?? '');
        $header = explode(';', $lines[1] ?? '');
        $company = explode(';', $lines[2] ?? '');

        if (count($parameters) < 13 || count($header) < 5 || count($company) < 15) {
            throw self::unreadable();
        }

        [$month, $year, $kind, $obvrznikCode] = $header;

        if (! ctype_digit($month) || ! ctype_digit($year) || (int) $month < 1 || (int) $month > 12
            || (int) $year < 2000 || (int) $year > 2100) {
            throw self::unreadable();
        }

        if ($kind !== MpinTxtBuilder::VID_OBVRSKA) {
            throw new InvalidArgumentException(
                "Датотеката е за вид на обврска {$kind}. Се увезува само редовна месечна плата (101)."
            );
        }

        $obvrznik = MpinObvrznik::tryFrom($obvrznikCode) ?? throw new InvalidArgumentException(
            "Обврзник {$obvrznikCode} не е поддржан (само 110 и 111)."
        );

        // Прво ова: работната верзија на стариот софтвер нема „***“, а без
        // него и пресечена датотека би поминала со дел од работниците.
        if (! collect($lines)->contains(fn (string $line) => str_starts_with($line, '***'))) {
            throw new InvalidArgumentException(
                'Датотеката нема завршен дел (***): работна верзија е или е нецелосна. '.
                'Прикачете ја завршната, онаа што има и пар .crp (често со „_1“ на крајот од името).'
            );
        }

        $rows = [];

        foreach (array_slice($lines, 3) as $index => $line) {
            if (str_starts_with($line, '***')) {
                break;
            }

            if (trim($line) === '') {
                continue;
            }

            $columns = explode(';', $line);

            if (count($columns) !== self::WORKER_COLUMNS) {
                throw new InvalidArgumentException(
                    'Датотеката не може да се прочита: ред '.($index + 4).' нема 47 колони.'
                );
            }

            $rows[] = self::row($columns);
        }

        if ($rows === []) {
            throw self::unreadable();
        }

        return new MpinTxtFile(
            (int) $year,
            (int) $month,
            $obvrznik,
            trim($company[0]),
            (int) $parameters[3],
            $rows,
        );
    }

    /** @param  list<string>  $columns */
    private static function row(array $columns): MpinTxtRow
    {
        // Колоните се бројат од 1, како во логот за форматот.
        $column = fn (int $number): string => trim($columns[$number - 1]);
        $marker = $column(42);
        $day = fn (int $number, string $expected): ?int => $marker === $expected && ctype_digit($column($number))
            ? (int) $column($number)
            : null;

        return new MpinTxtRow(
            embg: $column(2),
            lastName: $column(3),
            firstName: $column(4),
            healthAreaCode: $column(6),
            municipalityCode: $column(7),
            hours: (int) $column(9),
            gross: (float) $column(17),
            net: (float) $column(12),
            insuranceTypeCode: $column(27),
            exemptionCode: $column(28),
            movementCode: $column(43),
            bankAccount: $column(46),
            hiredDay: $day(40, '1'),
            terminatedDay: $day(41, '2'),
        );
    }

    /** Вистинските датотеки се Windows-1251; рачно презачувана може да е UTF-8. */
    private static function toUtf8(string $bytes): string
    {
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        }

        // Нулти бајт нема во ниту една текстуална датотека (.crp, Excel имаат).
        if ($bytes === '' || str_contains($bytes, "\0")) {
            throw self::unreadable();
        }

        return mb_check_encoding($bytes, 'UTF-8')
            ? $bytes
            : mb_convert_encoding($bytes, 'UTF-8', 'Windows-1251');
    }

    private static function unreadable(): InvalidArgumentException
    {
        return new InvalidArgumentException(
            'Датотеката не изгледа како МПИН .txt или е нецелосна.'
        );
    }
}
