<?php

namespace App\Services\Payroll;

use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\PayrollParameter;
use App\Support\Embg;
use App\Support\Payroll\Mpin\MpinTxtFile;
use App\Support\Payroll\Mpin\MpinTxtRow;
use App\Support\Payroll\MpinObvrznik;
use App\Support\Payroll\SalaryCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Еднократно префрлање на вработени и плати од МПИН .txt на стариот софтвер.
 * Постоечки вработен никогаш не се менува.
 */
class MpinTxtImporter
{
    /** @return list<array<string, mixed>> по еден запис за секој ЕМБГ, по редослед од датотеката */
    public function preview(MpinTxtFile $file, Company $company): array
    {
        $existing = Employee::where('company_id', $company->id)->pluck('embg')->flip();
        $monthStart = $this->monthStart($file);

        return collect($file->rows)
            ->groupBy(fn (MpinTxtRow $row) => $row->embg)
            ->map(function ($group) use ($file, $existing, $monthStart): array {
                /** @var MpinTxtRow $row */
                $row = $group->first();
                $repeated = $group->count() > 1;
                $gross = (float) $group->sum('gross');

                $hiredDay = $group->pluck('hiredDay')->filter()->first();
                $terminatedDay = $group->pluck('terminatedDay')->filter()->first();
                $terminatedOn = $terminatedDay === null ? null : $this->dayOfMonth($monthStart, $terminatedDay);

                $notes = [];

                if ($repeated) {
                    $notes[] = 'Повеќе редови во датотеката — внесете го износот';
                } elseif ($gross <= 0) {
                    $notes[] = 'Нема износ (можеби боледување) — се увезува без плата';
                } elseif ($row->hours < $file->monthFund) {
                    $notes[] = 'Помалку часови од фондот — проверете го износот';
                }

                // Старите латинични записи ги чуваат Š, Ć, Đ, Č, Ž како вакви знаци.
                // Не се преведуваат автоматски (кирилицата во Windows-1251 ги нема
                // тие букви), туку се означуваат за рачна поправка.
                if (preg_match('/[\[\]\\^@`{|}~]/', $row->firstName.$row->lastName)) {
                    $notes[] = 'Името содржи знаци од стар запис (пр. [ ] ^) — поправете го на картичката по увозот';
                }

                if ($terminatedOn !== null) {
                    $notes[] = 'Престанок на '.CarbonImmutable::parse($terminatedOn)->format('j.n.Y');
                }

                return [
                    'embg' => $row->embg,
                    'first_name' => $row->firstName,
                    'last_name' => $row->lastName,
                    'gross' => $repeated || $gross <= 0 ? '' : $this->display($gross),
                    'file_net' => (int) round($group->sum('net')),
                    'employed_on' => $this->dayOfMonth($monthStart, $hiredDay ?? 1),
                    'terminated_on' => $terminatedOn,
                    'weekly_hours' => $this->weeklyHours($row, $file),
                    'municipality_code' => $row->municipalityCode,
                    'health_area_code' => $row->healthAreaCode,
                    'insurance_type_code' => $row->insuranceTypeCode,
                    'exemption_code' => $row->exemptionCode,
                    'movement_code' => $row->movementCode,
                    'bank_account' => $row->bankAccount,
                    'blocked' => $existing->has($row->embg) ? 'Веќе постои' : $this->blockedReason($row),
                    'notes' => $notes,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<string, array{include?: mixed, gross?: mixed, employed_on?: mixed}>  $choices
     * @return int колку вработени се создадени
     *
     * @throws ValidationException со клучеви choices.{ЕМБГ}.gross / .employed_on
     */
    public function import(MpinTxtFile $file, Company $company, array $choices): int
    {
        $monthStart = $this->monthStart($file);
        $monthEnd = $monthStart->endOfMonth()->toDateString();

        return DB::transaction(function () use ($file, $company, $choices, $monthStart, $monthEnd): int {
            $errors = [];
            $accepted = [];

            // Прегледот се гради одново: ЕМБГ додаден во меѓувреме е блокиран.
            foreach ($this->preview($file, $company) as $row) {
                $choice = $choices[$row['embg']] ?? [];

                if ($row['blocked'] !== null || ! ($choice['include'] ?? false)) {
                    continue;
                }

                $key = 'choices.'.$row['embg'];
                $gross = $this->amount((string) ($choice['gross'] ?? ''));
                $employedOn = $this->date((string) ($choice['employed_on'] ?? ''));

                if ($gross === null) {
                    $errors[$key.'.gross'] = 'Внесете износ како 38590 или 38.590 (децимали со запирка).';
                }

                if ($employedOn === null) {
                    $errors[$key.'.employed_on'] = 'Внесете датум на вработување.';
                } elseif ($employedOn > $monthEnd) {
                    $errors[$key.'.employed_on'] = 'Датумот не може да биде по месецот на датотеката.';
                } elseif ($row['terminated_on'] !== null && $employedOn > $row['terminated_on']) {
                    $errors[$key.'.employed_on'] = 'Датумот не може да биде по престанокот.';
                }

                $accepted[] = [$row, $gross, $employedOn];
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            foreach ($accepted as [$row, $gross, $employedOn]) {
                $employee = Employee::create([
                    'company_id' => $company->id,
                    'embg' => $row['embg'],
                    'first_name' => $row['first_name'],
                    'last_name' => $row['last_name'],
                    'municipality_code' => $row['municipality_code'],
                    'health_area_code' => $row['health_area_code'] ?: null,
                    'bank_account' => $row['bank_account'],
                    'insurance_type_code' => $row['insurance_type_code'],
                    'employed_on' => $employedOn,
                    'terminated_on' => $row['terminated_on'],
                    'movement_code' => $row['movement_code'] ?: null,
                    'exemption_code' => $row['exemption_code'] ?: null,
                    'weekly_hours' => $row['weekly_hours'],
                    'seniority_included' => true,
                ]);

                if ($gross > 0) {
                    EmployeeSalary::create([
                        'employee_id' => $employee->id,
                        'effective_from' => $monthStart->startOfDay(),
                        'amount' => $gross,
                        'basis' => 'gross',
                    ]);
                }
            }

            return count($accepted);
        });
    }

    /** Нетото што Тами би го пресметало за тоа бруто во месецот на датотеката. */
    public function tamiNet(string $gross, MpinTxtFile $file, Company $company): ?int
    {
        $amount = $this->amount($gross);

        if ($amount === null || $amount <= 0) {
            return null;
        }

        try {
            $parameter = PayrollParameter::forDate($this->monthStart($file)->endOfMonth()->toDateString());
        } catch (RuntimeException) {
            return null;
        }

        return (int) round(SalaryCalculator::fromGross(
            $amount,
            $parameter,
            null,
            $company->mpin_obvrznik_code ?? MpinObvrznik::EMPLOYER,
        )->net);
    }

    private function blockedReason(MpinTxtRow $row): ?string
    {
        return match (true) {
            ! Embg::isValid($row->embg) => 'Неважечки ЕМБГ',
            $row->firstName === '' || $row->lastName === '' => 'Нема име и презиме',
            $row->municipalityCode === '' => 'Нема општина',
            $row->bankAccount === '' => 'Нема трансакциска сметка',
            $row->insuranceTypeCode === '' => 'Нема шифра на стаж',
            // MySQL одбива предолга вредност со грешка што корисникот не ја разбира.
            mb_strlen($row->bankAccount) > 34
                || max(array_map('mb_strlen', [
                    $row->municipalityCode, $row->healthAreaCode, $row->insuranceTypeCode,
                    $row->movementCode, $row->exemptionCode,
                ])) > 16
                || max(mb_strlen($row->firstName), mb_strlen($row->lastName)) > 255 => 'Предолг податок',
            default => null,
        };
    }

    private function weeklyHours(MpinTxtRow $row, MpinTxtFile $file): int
    {
        // 0047 е неполно работно време; кај полно, помалку часови значи дел од месец.
        if ($row->insuranceTypeCode !== '0047' || $file->monthFund <= 0) {
            return 40;
        }

        return max(1, min(40, (int) round($row->hours / $file->monthFund * 40)));
    }

    /** '' е 0 (без плата); null е нечитлив износ. */
    private function amount(string $value): ?float
    {
        $value = str_replace([' ', "\u{00A0}"], '', $value);

        if ($value === '') {
            return 0.0;
        }

        // Точка само како разделник за илјади, запирка за децимали.
        if (! preg_match('/^(\d{1,3}(\.\d{3})+|\d+)(,\d{1,2})?$/', $value)) {
            return null;
        }

        $amount = (float) str_replace(['.', ','], ['', '.'], $value);

        return $amount < 100_000_000 ? $amount : null;
    }

    private function display(float $amount): string
    {
        return floor($amount) === $amount
            ? number_format($amount, 0, ',', '')
            : number_format($amount, 2, ',', '');
    }

    private function date(string $value): ?string
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)
            || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 1900) {
            return null;
        }

        return $value;
    }

    private function monthStart(MpinTxtFile $file): CarbonImmutable
    {
        return CarbonImmutable::create($file->year, $file->month, 1)->startOfDay();
    }

    private function dayOfMonth(CarbonImmutable $monthStart, int $day): string
    {
        return $monthStart->day(max(1, min($day, $monthStart->daysInMonth)))->toDateString();
    }
}
