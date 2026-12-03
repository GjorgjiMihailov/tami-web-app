# MPIN .txt Employee Import Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** One-time import of a company's employees and gross salaries from a МПИН `.txt` file, so the next payroll run in Tami reproduces the previous salaries.

**Architecture:** A pure parser reads the file into value objects; an importer service turns them into preview rows and saves employees + salaries; a Livewire screen under „Вработени" shows the preview and confirms. A new per-employee flag stops the run calculator from adding минат труд on top of an imported amount.

**Tech Stack:** Laravel, Livewire (`WithFileUploads`, `#[Locked]`), PHPUnit; SQLite locally, MySQL in CI.

**Spec:** `docs/superpowers/specs/2026-12-03-mpin-txt-import-design.md`

## Global Constraints

- All user-facing text is standard Macedonian (say „датотека", never „фајл").
- Accepted files: vid obvrska `101`, obvrznik `110` or `111`; Windows-1251 or UTF-8; CRLF or LF.
- Salary is stored with `basis = 'gross'`, `effective_from` = first day of the file's month.
- The uploaded file is never written to permanent storage; real client data never enters the repo (tests use `tests/Fixtures/mpin/` and synthetic variations of them).
- Existing employees (same ЕМБГ in the company) are never modified.
- Company data is never changed by an import.
- Livewire action names must not shadow browser/Livewire methods (`upload`, `get`, `set`, `call`…).
- Tables follow the 28px density (`py-1 px-3`, `hover:bg-orange-50`).
- While working run only the touched test files. Full suite once before merge, and ask the user first.

## Review Focus

1. A real file is Windows-1251 + CRLF with Cyrillic names: names must arrive intact (Task 2).
2. A wrong or cut-off file (МПИН XML, `.crp` binary, empty, no `***` line): a Macedonian message, never a 500 (Task 2).
3. „Увези" clicked twice, or the employee added meanwhile: no duplicates, no crash (Task 3).
4. Gross typed as `38.590` or `38590,00` is read as 38590; text or a negative number is refused with a message (Task 3).
5. „Вработен од" left empty, invalid, or after the end of the file's month: refused with a message, nothing saved (Task 3).

---

### Task 1: „Минат труд е веќе вклучен во платата"

**Files:**
- Create: `database/migrations/2026_12_03_100000_add_seniority_included_to_employees_table.php`
- Modify: `app/Models/Employee.php`, `app/Services/Payroll/PayrollRunService.php` (the `seniorityYears:` argument in `recalculate()`), `app/Livewire/EmployeeForm.php`, `resources/views/livewire/employee-form.blade.php` (under „Претходен стаж")
- Test: `tests/Feature/Payroll/SeniorityIncludedTest.php`, `tests/Feature/EmployeeFormTest.php`

**Interfaces:**
- Produces: column `employees.seniority_included` boolean NOT NULL default false; `Employee` fillable + `boolean` cast + `protected $attributes = ['seniority_included' => false]` (a DB default does not fill an in-memory model); `EmployeeForm::$seniorityIncluded` (bool).

- [ ] **Step 1: Write the failing tests**

`SeniorityIncludedTest` (employee: `employed_on` 2016-01-01, gross salary 38590, company obvrznik 110, month hours 2026/6 = 176, run opened with `PayrollRunService::open`):

```php
// test_an_included_bonus_is_not_added_on_top  (seniority_included => true)
$this->assertSame(38590.0, (float) $row->gross);
$this->assertSame(26100, (int) round($row->net));
$this->assertFalse($row->lines->contains('code', LineType::SENIORITY_CODE));
$this->assertSame(10, $row->seniority_years);

// test_without_the_flag_the_bonus_is_still_added
$this->assertTrue($row->lines->contains('code', LineType::SENIORITY_CODE));
$this->assertGreaterThan(38590.0, (float) $row->gross);
```

`EmployeeFormTest::test_the_included_bonus_checkbox_is_saved_and_reloaded`: save with `->set('seniorityIncluded', true)`, assert the column is true, then `Livewire::test` on that employee `->assertSet('seniorityIncluded', true)`.

- [ ] **Step 2: Run** `php artisan test tests/Feature/Payroll/SeniorityIncludedTest.php` — Expected: FAIL (unknown column).
- [ ] **Step 3: Implement.** In `recalculate()` pass `seniorityYears: $employee->seniority_included ? 0 : $employee->seniorityYearsOn($asOf)`; the stored `seniority_years` column keeps the real years. Checkbox label exactly `Минат труд е веќе вклучен во платата`, validation `boolean`.
- [ ] **Step 4: Run** both test files — Expected: PASS.
- [ ] **Step 5: Commit** `feat(payroll): employee flag for seniority already included in salary`

---

### Task 2: Parser

**Files:**
- Create: `app/Support/Payroll/Mpin/MpinTxtParser.php`, `MpinTxtFile.php`, `MpinTxtRow.php`
- Test: `tests/Feature/Payroll/MpinTxtParserTest.php`

**Interfaces:**
- Produces:
  - `MpinTxtParser::parse(string $bytes): MpinTxtFile` — throws `InvalidArgumentException` with a Macedonian message.
  - `final readonly class MpinTxtFile { int $year; int $month; MpinObvrznik $obvrznik; string $employerTaxId; int $monthFund; array $rows /* list<MpinTxtRow> */ }`
  - `final readonly class MpinTxtRow { string $embg, $lastName, $firstName, $healthAreaCode, $municipalityCode; int $hours; float $gross, $net; string $insuranceTypeCode, $exemptionCode, $movementCode, $bankAccount; ?int $hiredDay; ?int $terminatedDay }`

Column map (1-based, `;`): line 1 col 4 = month fund. Line 2: month, year, `101`, obvrznik. Line 3 col 1 = employer ЕДБ. Worker lines (exactly 47 columns, until the line starting `***`): 2 ЕМБГ, 3 презиме, 4 име, 6 здравствена, 7 општина, 9 часови, 12 нето, 17 бруто, 27 стаж, 28 ослободување, 40 ден вработување (only when col 42 is `1`), 41 ден престанок (only when col 42 is `2`), 43 движење, 46 сметка. Empty amounts are 0.

Encoding: strip a BOM; if the bytes are not valid UTF-8, convert from Windows-1251.

- [ ] **Step 1: Write the failing tests**

```php
// test_reads_the_110_sample
$file = MpinTxtParser::parse(file_get_contents(base_path('tests/Fixtures/mpin/obvrznik-110.txt')));
$this->assertSame([2026, 6, '110', '4020000000001', 176],
    [$file->year, $file->month, $file->obvrznik->value, $file->employerTaxId, $file->monthFund]);
$this->assertCount(2, $file->rows);
$row = $file->rows[0];
$this->assertSame(['0101990450006', 'PETROVSKI', 'PETAR', '4081', '152', 176, 38590.0, 26100.0, '0050', '1', '300000000000000'],
    [$row->embg, $row->lastName, $row->firstName, $row->healthAreaCode, $row->municipalityCode,
     $row->hours, $row->gross, $row->net, $row->insuranceTypeCode, $row->movementCode, $row->bankAccount]);

// test_reads_the_111_sample: obvrznik '111', exemption '001'
// test_reads_windows_1251_with_crlf_and_cyrillic_names: take the 110 sample, replace
//   PETROVSKI→ПЕТРОВСКИ, LF→CRLF, convert to Windows-1251; assert 'ПЕТРОВСКИ'
// test_rejects_files_that_are_not_mpin_txt (data provider): '', '<?xml version="1.0"?><a/>',
//   random_bytes(300), the sample cut before '***', a worker line with 46 columns,
//   header vid '123', header obvrznik '120' → each expects InvalidArgumentException
```

- [ ] **Step 2: Run** the file — Expected: FAIL (class not found).
- [ ] **Step 3: Implement** the three classes.
- [ ] **Step 4: Run** — Expected: PASS.
- [ ] **Step 5: Commit** `feat(payroll): parse MPIN .txt files`

---

### Task 3: Importer service

**Files:**
- Create: `app/Services/Payroll/MpinTxtImporter.php`
- Test: `tests/Feature/Payroll/MpinTxtImporterTest.php`

**Interfaces:**
- Consumes: Task 1 column, Task 2 classes.
- Produces:
  - `preview(MpinTxtFile $file, Company $company): array` — one array per ЕМБГ, in file order: `embg, first_name, last_name, gross (string, '' when none), file_net (int), employed_on (Y-m-d), terminated_on (?string), weekly_hours (int), blocked (?string reason), notes (list<string>)`, plus the codes and bank account.
  - `import(MpinTxtFile $file, Company $company, array $choices): int` — `$choices[embg] = ['include' => bool, 'gross' => string, 'employed_on' => string]`; returns the number created; throws `Illuminate\Validation\ValidationException` keyed `choices.{embg}.gross` / `choices.{embg}.employed_on`; all in one transaction.
  - `tamiNet(string $gross, MpinTxtFile $file, Company $company): ?int` — `SalaryCalculator::fromGross` with `PayrollParameter::forDate(end of file month)` and `$company->mpin_obvrznik_code ?? MpinObvrznik::EMPLOYER`; null when gross is empty/unreadable or there are no parameters.

Rules (spec table). `blocked` reasons: `Веќе постои` (ЕМБГ in this company), `Неважечки ЕМБГ`, `Нема општина`, `Нема трансакциска сметка`. Notes: gross 0 → `Нема износ (можеби боледување) — се увезува без плата`; hours < fund → `Помалку часови од фондот — проверете го износот`; repeated ЕМБГ → gross `''`, `Повеќе редови во датотеката — внесете го износот`; terminated day → `Престанок на д.м.г`. `employed_on` = hired day in the file month, else the 1st. `weekly_hours` = 40, or for code `0047` `max(1, min(40, round(hours / fund * 40)))`.

Gross input: spaces and thousands dots removed, decimal comma → point (same convention as `EmployeeForm::parseAmount`), then it must be numeric and ≥ 0; `''` or 0 = no salary row. `employed_on` must be a valid date not after the last day of the file month. Import sets `seniority_included = true`. Rows that are blocked or not included are skipped silently — this includes ЕМБГ that appeared since the preview.

- [ ] **Step 1: Write the failing tests** (company `tax_id` `4020000000001`; `$file` from the 110 sample; variations by editing the sample text)

```php
// test_imports_employees_with_gross_salaries
$this->assertSame(2, $importer->import($file, $company, $choices));
$e = Employee::where('embg', '0101990450006')->firstOrFail();
$this->assertTrue($e->seniority_included);
$this->assertSame('2026-06-01', $e->employed_on->toDateString());
$s = $e->salaries()->first();
$this->assertSame([38590.0, 'gross', '2026-06-01'], [$s->amount, $s->basis, $s->effective_from->toDateString()]);

// test_the_next_month_reproduces_the_salary: import with employed_on '2010-03-15',
//   open 2026/7 (hours 184) → each row gross 38590.0, net 26100, no code 037
// test_importing_twice_creates_nothing_new: second call returns 0, count stays 2,
//   preview()[0]['blocked'] === 'Веќе постои' and the first salary is unchanged
// test_blocked_and_note_cases: one assertion per rule above (bad ЕМБГ, empty
//   municipality, empty account, gross 0 → employee without salary, hours 88,
//   duplicated row, col 42 = '2' sets terminated_on, col 42 = '1' sets the day,
//   0047 with 88 of 176 hours → weekly_hours 20)
// test_accepts_formatted_gross: '38.590' and '38590,00' → 38590.0
// test_refuses_bad_input_and_saves_nothing: gross 'abc', gross '-5',
//   employed_on '', '2026-13-01', '2026-07-01' → ValidationException, Employee::count() === 0
```

- [ ] **Step 2: Run** — Expected: FAIL (class not found).
- [ ] **Step 3: Implement** `MpinTxtImporter`.
- [ ] **Step 4: Run** — Expected: PASS.
- [ ] **Step 5: Commit** `feat(payroll): import employees and salaries from MPIN .txt`

---

### Task 4: Screen, route, button

**Files:**
- Create: `app/Livewire/EmployeeImport.php`, `resources/views/livewire/employee-import.blade.php`
- Modify: `routes/web.php` (employees group: `GET /employees/import`, name `import`, array-callable form like its neighbours), `resources/views/livewire/employee-index.blade.php`
- Test: `tests/Feature/EmployeeImportTest.php`

**Interfaces:**
- Consumes: `MpinTxtParser::parse`, `MpinTxtImporter::{preview,import,tamiNet}`.
- Produces: `EmployeeImport` with `public $importFile`, `#[Locked] public string $contents` (the file as UTF-8; re-parsed on every use), `public array $choices`; actions `readFile()` and `confirmImport()`.

Behaviour: `mount` and both actions authorize `view` on the company and `create` on `Employee`. `readFile` validates `required|file|max:1024`; parser errors go to `importFile`. If `employerTaxId !== $company->tax_id` the file is refused: `Датотеката е за ЕДБ {x}, а оваа фирма има ЕДБ {y}.` If the file's obvrznik differs from the company's, show a warning and continue. Preview columns: штикла, Име и презиме, ЕМБГ, Бруто (input), Нето од датотеката, Нето во Тами (live), Вработен од (date input), Забелешка; blocked rows have a disabled, unticked box. When both nets exist and differ, the note says `Разлика во нето: N ден.` Success redirects to `employees.index` with a flash message `Увезени се N вработени.` shown on that screen. Index button text `Увези од МПИН .txt`, shown under the same `@can('create', …)` as „Нов вработен".

- [ ] **Step 1: Write the failing tests** (upload with `UploadedFile::fake()->createWithContent('MPI3.txt', …)`)

```php
// test_the_index_links_to_the_import: assertSee('Увези од МПИН .txt'), assertSee(route('employees.import', $company))
// test_preview_then_confirm_creates_the_employees: readFile → assertSee('PETROVSKI'), assertSee('26.100');
//   Employee::count() === 0; confirmImport → count 2, assertRedirect(route('employees.index', $company))
// test_a_file_of_another_company_is_refused: assertHasErrors('importFile'), assertSee('Датотеката е за ЕДБ')
// test_a_wrong_file_shows_a_message: content 'abc' → assertHasErrors('importFile')
// test_a_user_without_access_to_the_company_gets_403
// test_validation_errors_are_shown_on_the_row: set choices.0101990450006.gross 'abc',
//   confirmImport → assertHasErrors('choices.0101990450006.gross')
```

- [ ] **Step 2: Run** — Expected: FAIL.
- [ ] **Step 3: Implement** the component, view, route and button, following `SalesInvoiceBulkImport` for the upload/preview shape.
- [ ] **Step 4: Run** `php artisan test tests/Feature/EmployeeImportTest.php tests/Feature/EmployeeIndexTest.php tests/Feature/TableDensityTest.php` and the existing Livewire reserved-action guard test — Expected: PASS.
- [ ] **Step 5: Run** `npm run build` (new Tailwind classes), look at the screen once in the browser pane with the 110 sample.
- [ ] **Step 6: Commit** `feat(payroll): MPIN .txt import screen`
