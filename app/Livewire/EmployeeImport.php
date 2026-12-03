<?php

namespace App\Livewire;

use App\Models\Company;
use App\Models\Employee;
use App\Services\Payroll\MpinTxtImporter;
use App\Support\Payroll\Mpin\MpinTxtFile;
use App\Support\Payroll\Mpin\MpinTxtParser;
use App\Support\Payroll\MpinObvrznik;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Увоз на вработени и плати од МПИН .txt на стариот софтвер: преглед, па
 * потврда. Датотеката не се зачувува.
 */
#[Layout('layouts.app')]
class EmployeeImport extends Component
{
    use WithFileUploads;

    public Company $company;

    public $importFile = null;

    /** Прочитаната датотека како UTF-8; повторно се чита при секоја употреба. */
    #[Locked]
    public string $contents = '';

    /** @var array<string, array{include: bool, gross: string, employed_on: string}> по ЕМБГ */
    public array $choices = [];

    public function mount(Company $company): void
    {
        $this->company = $company;
        $this->authorizeImport();
    }

    public function readFile(MpinTxtImporter $importer): void
    {
        $this->authorizeImport();
        $this->reset('contents', 'choices');
        $this->resetErrorBag();
        $this->validate(['importFile' => 'required|file|max:1024'], attributes: ['importFile' => 'датотека']);

        $bytes = (string) file_get_contents($this->importFile->getRealPath());
        $this->importFile->delete();
        $this->importFile = null;

        try {
            $file = MpinTxtParser::parse($bytes);
        } catch (InvalidArgumentException $e) {
            $this->addError('importFile', $e->getMessage());

            return;
        }

        if ($file->employerTaxId !== (string) $this->company->tax_id) {
            $this->addError('importFile', "Датотеката е за ЕДБ {$file->employerTaxId}, а оваа фирма има ЕДБ {$this->company->tax_id}.");

            return;
        }

        $this->contents = mb_check_encoding($bytes, 'UTF-8') ? $bytes : mb_convert_encoding($bytes, 'UTF-8', 'Windows-1251');

        foreach ($importer->preview($file, $this->company) as $row) {
            if ($row['blocked'] === null) {
                $this->choices[$row['embg']] = [
                    'include' => true,
                    'gross' => $row['gross'],
                    'employed_on' => $row['employed_on'],
                ];
            }
        }
    }

    public function confirmImport(MpinTxtImporter $importer): mixed
    {
        $this->authorizeImport();
        $this->resetErrorBag();

        if ($this->contents === '') {
            return null;
        }

        if (! collect($this->choices)->contains(fn (array $choice) => $choice['include'] ?? false)) {
            $this->addError('confirm', 'Не е избран ниту еден вработен.');

            return null;
        }

        $created = $importer->import($this->file(), $this->company, $this->choices);

        session()->flash('status', "Увезени се {$created} вработени.");

        return $this->redirectRoute('employees.index', $this->company);
    }

    public function render(MpinTxtImporter $importer)
    {
        $file = $this->contents === '' ? null : $this->file();
        $rows = [];

        if ($file !== null) {
            foreach ($importer->preview($file, $this->company) as $row) {
                $choice = $this->choices[$row['embg']] ?? null;
                $tamiNet = $importer->tamiNet((string) ($choice['gross'] ?? $row['gross']), $file, $this->company);

                if ($tamiNet !== null && $row['file_net'] > 0 && $tamiNet !== $row['file_net']) {
                    $row['notes'][] = 'Разлика во нето: '.abs($tamiNet - $row['file_net']).' ден.';
                }

                $rows[] = $row + ['tami_net' => $tamiNet, 'editable' => $row['blocked'] === null && $choice !== null];
            }
        }

        $companyObvrznik = $this->company->mpin_obvrznik_code ?? MpinObvrznik::EMPLOYER;

        return view('livewire.employee-import', [
            'file' => $file,
            'rows' => $rows,
            'obvrznikWarning' => $file !== null && $file->obvrznik !== $companyObvrznik
                ? "Датотеката е за обврзник {$file->obvrznik->value}, а кај фирмата е поставен {$companyObvrznik->value}. Проверете го профилот на фирмата пред пресметката."
                : null,
        ]);
    }

    private function file(): MpinTxtFile
    {
        return MpinTxtParser::parse($this->contents);
    }

    private function authorizeImport(): void
    {
        Gate::authorize('view', $this->company);
        Gate::authorize('create', Employee::class);
    }
}
