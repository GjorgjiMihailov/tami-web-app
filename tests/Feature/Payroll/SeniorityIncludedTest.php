<?php

namespace Tests\Feature\Payroll;

use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\PayrollMonthHours;
use App\Models\PayrollRunEmployee;
use App\Services\Payroll\PayrollRunService;
use App\Support\Payroll\LineType;
use App\Support\Payroll\MpinObvrznik;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeniorityIncludedTest extends TestCase
{
    use RefreshDatabase;

    private function juneRow(array $attributes): PayrollRunEmployee
    {
        $company = Company::factory()->create(['mpin_obvrznik_code' => MpinObvrznik::EMPLOYER]);
        $employee = Employee::factory()->for($company)->create(['employed_on' => '2016-01-01', ...$attributes]);

        EmployeeSalary::create([
            'employee_id' => $employee->id, 'effective_from' => '2024-01-01',
            'amount' => 38590, 'basis' => 'gross',
        ]);
        PayrollMonthHours::firstOrCreate(['year' => 2026, 'month' => 6], ['hours' => 176]);

        return app(PayrollRunService::class)->open($company, 2026, 6)->employees->first();
    }

    public function test_an_included_bonus_is_not_added_on_top(): void
    {
        $row = $this->juneRow(['seniority_included' => true]);

        $this->assertSame(38590.0, (float) $row->gross);
        $this->assertSame(26100, (int) round($row->net));
        $this->assertFalse($row->lines->contains('code', LineType::SENIORITY_CODE));
        $this->assertSame(10, $row->seniority_years);
    }

    public function test_without_the_flag_the_bonus_is_still_added(): void
    {
        $row = $this->juneRow([]);

        $this->assertTrue($row->lines->contains('code', LineType::SENIORITY_CODE));
        $this->assertGreaterThan(38590.0, (float) $row->gross);
    }
}
