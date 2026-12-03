<?php

namespace Tests\Feature\Payroll;

use App\Models\Company;
use App\Models\Employee;
use App\Models\PayrollMonthHours;
use App\Services\Payroll\MpinTxtImporter;
use App\Services\Payroll\PayrollRunService;
use App\Support\Payroll\LineType;
use App\Support\Payroll\Mpin\MpinTxtFile;
use App\Support\Payroll\Mpin\MpinTxtParser;
use App\Support\Payroll\MpinObvrznik;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MpinTxtImporterTest extends TestCase
{
    use RefreshDatabase;

    private const FIRST = '0101990450006';

    private Company $company;

    private MpinTxtImporter $importer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = Company::factory()->create([
            'tax_id' => '4020000000001', 'mpin_obvrznik_code' => MpinObvrznik::EMPLOYER,
        ]);
        $this->importer = app(MpinTxtImporter::class);
    }

    /**
     * Еталонот со сменети колони кај првиот работник (бројани од 1).
     *
     * @param  array<int, string>  $columns
     */
    private function file(array $columns = [], bool $repeatFirst = false): MpinTxtFile
    {
        $lines = explode("\n", file_get_contents(base_path('tests/Fixtures/mpin/obvrznik-110.txt')));
        $worker = explode(';', $lines[3]);

        foreach ($columns as $number => $value) {
            $worker[$number - 1] = $value;
        }

        $lines[3] = implode(';', $worker);

        if ($repeatFirst) {
            array_splice($lines, 4, 0, [$lines[3]]);
        }

        return MpinTxtParser::parse(implode("\n", $lines));
    }

    /** @return array<string, array{include: bool, gross: string, employed_on: string}> */
    private function choices(MpinTxtFile $file, array $first = []): array
    {
        $choices = [];

        foreach ($this->importer->preview($file, $this->company) as $row) {
            $choices[$row['embg']] = [
                'include' => $row['blocked'] === null,
                'gross' => $row['gross'],
                'employed_on' => $row['employed_on'],
            ];
        }

        $choices[self::FIRST] = [...$choices[self::FIRST], ...$first];

        return $choices;
    }

    private function first(): Employee
    {
        return Employee::where('embg', self::FIRST)->firstOrFail();
    }

    public function test_imports_employees_with_gross_salaries(): void
    {
        $file = $this->file();

        $this->assertSame(2, $this->importer->import($file, $this->company, $this->choices($file)));

        $employee = $this->first();
        $this->assertTrue($employee->seniority_included);
        $this->assertSame(['PETAR', 'PETROVSKI', '152', '4081', '0050', '1', '300000000000000', 40],
            [$employee->first_name, $employee->last_name, $employee->municipality_code, $employee->health_area_code,
                $employee->insurance_type_code, $employee->movement_code, $employee->bank_account, $employee->weekly_hours]);
        $this->assertSame('2026-06-01', $employee->employed_on->toDateString());

        $salary = $employee->salaries()->first();
        $this->assertSame([38590.0, 'gross', '2026-06-01'],
            [$salary->amount, $salary->basis, $salary->effective_from->toDateString()]);
    }

    public function test_the_next_month_reproduces_the_salary(): void
    {
        $file = $this->file();
        $choices = $this->choices($file, ['employed_on' => '2010-03-15']);
        $this->importer->import($file, $this->company, $choices);
        PayrollMonthHours::firstOrCreate(['year' => 2026, 'month' => 7], ['hours' => 184]);

        $run = app(PayrollRunService::class)->open($this->company, 2026, 7);

        $this->assertCount(2, $run->employees);
        foreach ($run->employees as $row) {
            $this->assertSame(38590.0, (float) $row->gross);
            $this->assertSame(26100, (int) round($row->net));
            $this->assertFalse($row->lines->contains('code', LineType::SENIORITY_CODE));
        }
    }

    public function test_importing_twice_creates_nothing_new(): void
    {
        $file = $this->file();
        $choices = $this->choices($file);
        $this->importer->import($file, $this->company, $choices);

        $this->assertSame(0, $this->importer->import($file, $this->company, [
            ...$choices, self::FIRST => [...$choices[self::FIRST], 'gross' => '99999'],
        ]));
        $this->assertSame(2, Employee::count());
        $this->assertSame('Веќе постои', $this->importer->preview($file, $this->company)[0]['blocked']);
        $this->assertSame([38590.0], $this->first()->salaries()->pluck('amount')->all());
    }

    public function test_an_unticked_row_is_not_imported(): void
    {
        $file = $this->file();

        $this->assertSame(1, $this->importer->import($file, $this->company, $this->choices($file, ['include' => false])));
        $this->assertDatabaseMissing('employees', ['embg' => self::FIRST]);
    }

    /** @return array<string, array{array<int, string>, string}> */
    public static function blockedRows(): array
    {
        return [
            'bad ЕМБГ' => [[2 => '1234567890123'], 'Неважечки ЕМБГ'],
            'no municipality' => [[7 => ''], 'Нема општина'],
            'no account' => [[46 => ''], 'Нема трансакциска сметка'],
            'no insurance code' => [[27 => ''], 'Нема шифра на стаж'],
            'no name' => [[4 => ''], 'Нема име и презиме'],
            'over-long account' => [[46 => str_repeat('1', 40)], 'Предолг податок'],
        ];
    }

    #[DataProvider('blockedRows')]
    public function test_a_blocked_row_says_why_and_is_not_imported(array $columns, string $reason): void
    {
        $file = $this->file($columns);
        $row = $this->importer->preview($file, $this->company)[0];
        $this->assertSame($reason, $row['blocked']);

        $choices = [$row['embg'] => ['include' => true, 'gross' => '38590', 'employed_on' => '2026-06-01']];
        $this->assertSame(0, $this->importer->import($file, $this->company, $choices));
        $this->assertSame(0, Employee::count());
    }

    public function test_a_row_without_gross_is_imported_without_a_salary(): void
    {
        $file = $this->file([17 => '0.00', 12 => '0.00']);
        $row = $this->importer->preview($file, $this->company)[0];
        $this->assertSame('', $row['gross']);
        $this->assertContains('Нема износ (можеби боледување) — се увезува без плата', $row['notes']);

        $this->importer->import($file, $this->company, $this->choices($file));

        $this->assertSame(0, $this->first()->salaries()->count());
    }

    public function test_fewer_hours_than_the_fund_are_flagged(): void
    {
        $row = $this->importer->preview($this->file([9 => '88']), $this->company)[0];

        $this->assertContains('Помалку часови од фондот — проверете го износот', $row['notes']);
        $this->assertSame(40, $row['weekly_hours']);
    }

    public function test_part_time_weekly_hours_come_from_the_hours(): void
    {
        $row = $this->importer->preview($this->file([27 => '0047', 9 => '88']), $this->company)[0];

        $this->assertSame(20, $row['weekly_hours']);
    }

    public function test_a_repeated_embg_is_one_row_with_an_empty_amount(): void
    {
        $rows = $this->importer->preview($this->file(repeatFirst: true), $this->company);

        $this->assertCount(2, $rows);
        $this->assertSame('', $rows[0]['gross']);
        $this->assertContains('Повеќе редови во датотеката — внесете го износот', $rows[0]['notes']);
    }

    public function test_hire_and_termination_days_become_dates(): void
    {
        $this->assertSame('2026-06-05',
            $this->importer->preview($this->file([40 => '05', 42 => '1']), $this->company)[0]['employed_on']);

        $file = $this->file([41 => '20', 42 => '2']);
        $this->assertContains('Престанок на 20.6.2026', $this->importer->preview($file, $this->company)[0]['notes']);

        $this->importer->import($file, $this->company, $this->choices($file));
        $this->assertSame('2026-06-20', $this->first()->terminated_on->toDateString());
    }

    public function test_accepts_formatted_gross(): void
    {
        foreach (['38.590' => 38590.0, '38590,00' => 38590.0, ' 38 590,50 ' => 38590.5] as $typed => $expected) {
            Employee::query()->delete();
            $file = $this->file();
            $this->importer->import($file, $this->company, $this->choices($file, ['gross' => (string) $typed]));

            $this->assertSame($expected, $this->first()->salaries()->first()->amount, (string) $typed);
        }
    }

    /** @return array<string, array{string, string}> */
    public static function badInput(): array
    {
        return [
            'letters' => ['gross', 'abc'],
            'negative' => ['gross', '-5'],
            // Точката е разделник за илјади: „38590.00" би станало 3.859.000.
            'decimal point' => ['gross', '38590.00'],
            'absurdly big' => ['gross', '999999999999'],
            'no date' => ['employed_on', ''],
            'impossible date' => ['employed_on', '2026-13-01'],
            'after the month of the file' => ['employed_on', '2026-07-01'],
        ];
    }

    #[DataProvider('badInput')]
    public function test_refuses_bad_input_and_saves_nothing(string $field, string $value): void
    {
        $file = $this->file();

        try {
            $this->importer->import($file, $this->company, $this->choices($file, [$field => $value]));
            $this->fail('Очекувана грешка за '.$value);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('choices.'.self::FIRST.'.'.$field, $e->errors());
        }

        $this->assertSame(0, Employee::count());
    }

    public function test_the_net_tami_would_pay(): void
    {
        $file = $this->file();

        $this->assertSame(26100, $this->importer->tamiNet('38.590', $file, $this->company));
        $this->assertNull($this->importer->tamiNet('', $file, $this->company));
        $this->assertNull($this->importer->tamiNet('abc', $file, $this->company));
    }

    /** Стариот 7-битен запис: „[“ стои за Š, „^“ за Č и така натаму. */
    public function test_a_name_in_the_old_encoding_is_flagged(): void
    {
        $note = 'Името содржи знаци од стар запис (пр. [ ] ^) — поправете го на картичката по увозот';

        $this->assertContains($note, $this->importer->preview($this->file([3 => 'PETROV[KI']), $this->company)[0]['notes']);
        $this->assertContains($note, $this->importer->preview($this->file([4 => '~EDO']), $this->company)[0]['notes']);
        $this->assertNotContains($note, $this->importer->preview($this->file(), $this->company)[0]['notes']);
    }
}
