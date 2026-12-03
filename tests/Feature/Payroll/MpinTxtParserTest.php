<?php

namespace Tests\Feature\Payroll;

use App\Support\Payroll\Mpin\MpinTxtParser;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MpinTxtParserTest extends TestCase
{
    private static function sample(string $obvrznik = '110'): string
    {
        return file_get_contents(__DIR__."/../../Fixtures/mpin/obvrznik-{$obvrznik}.txt");
    }

    public function test_reads_the_110_sample(): void
    {
        $file = MpinTxtParser::parse(self::sample());

        $this->assertSame([2026, 6, '110', '4020000000001', 176],
            [$file->year, $file->month, $file->obvrznik->value, $file->employerTaxId, $file->monthFund]);
        $this->assertCount(2, $file->rows);

        $row = $file->rows[0];
        $this->assertSame(
            ['0101990450006', 'PETROVSKI', 'PETAR', '4081', '152', 176, 38590.0, 26100.0, '0050', '1', '300000000000000'],
            [$row->embg, $row->lastName, $row->firstName, $row->healthAreaCode, $row->municipalityCode,
                $row->hours, $row->gross, $row->net, $row->insuranceTypeCode, $row->movementCode, $row->bankAccount],
        );
        $this->assertNull($row->hiredDay);
        $this->assertNull($row->terminatedDay);
    }

    public function test_reads_the_111_sample(): void
    {
        $file = MpinTxtParser::parse(self::sample('111'));

        $this->assertSame('111', $file->obvrznik->value);
        $this->assertSame('001', $file->rows[0]->exemptionCode);
        $this->assertSame(184, $file->monthFund);
    }

    public function test_reads_windows_1251_with_crlf_and_cyrillic_names(): void
    {
        $text = str_replace(['PETROVSKI', "\n"], ['ПЕТРОВСКИ', "\r\n"], self::sample());

        $file = MpinTxtParser::parse(mb_convert_encoding($text, 'Windows-1251', 'UTF-8'));

        $this->assertSame('ПЕТРОВСКИ', $file->rows[0]->lastName);
        $this->assertSame('300000000000000', $file->rows[0]->bankAccount);
    }

    /** Колоните 40–42: денот на вработување важи само со 1, на престанок само со 2. */
    public function test_reads_the_hire_and_termination_day_by_the_marker(): void
    {
        $hired = str_replace(';;;;;1;26100.00;26100.00;300000000000000;', ';;05;;1;1;26100.00;26100.00;300000000000000;', self::sample());
        $ended = str_replace(';;;;;1;26100.00;26100.00;300000000000000;', ';;;20;2;1;26100.00;26100.00;300000000000000;', self::sample());

        $this->assertSame(5, MpinTxtParser::parse($hired)->rows[0]->hiredDay);
        $this->assertSame(20, MpinTxtParser::parse($ended)->rows[0]->terminatedDay);
        $this->assertNull(MpinTxtParser::parse($ended)->rows[0]->hiredDay);
    }

    /** @return array<string, array{string}> */
    public static function wrongFiles(): array
    {
        $sample = self::sample();

        return [
            'empty' => [''],
            'xml' => ['<?xml version="1.0"?><a/>'],
            'binary' => [random_bytes(300)],
            'cut before the separator' => [substr($sample, 0, strpos($sample, '***'))],
            'a worker line with a missing column' => [str_replace(';300000000000000;', ';300000000000000', $sample)],
            'another kind of obligation' => [str_replace('06;2026;101;', '06;2026;123;', $sample)],
            'unsupported obvrznik' => [str_replace(';101;110;2;', ';101;120;2;', $sample)],
            'impossible month' => [str_replace('06;2026;101;', '13;2026;101;', $sample)],
            'no workers' => [preg_replace('/^[12];\d{13};.*\n/m', '', $sample)],
        ];
    }

    #[DataProvider('wrongFiles')]
    public function test_rejects_files_that_are_not_mpin_txt(string $bytes): void
    {
        $this->expectException(InvalidArgumentException::class);

        MpinTxtParser::parse($bytes);
    }

    /** Работната верзија на стариот софтвер: без „***“ и со празен ред на крајот. */
    public function test_a_working_version_is_named_as_such(): void
    {
        $sample = self::sample();
        $draft = substr($sample, 0, strpos($sample, '***'))."
";

        $this->expectExceptionMessage('работна верзија');

        MpinTxtParser::parse($draft);
    }

    public function test_empty_lines_among_the_workers_are_skipped(): void
    {
        $file = MpinTxtParser::parse(str_replace("
***", "

***", self::sample()));

        $this->assertCount(2, $file->rows);
    }
}
