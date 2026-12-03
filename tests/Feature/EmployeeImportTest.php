<?php

namespace Tests\Feature;

use App\Livewire\EmployeeImport;
use App\Livewire\EmployeeIndex;
use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use App\Support\Payroll\MpinObvrznik;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmployeeImportTest extends TestCase
{
    use RefreshDatabase;

    private const FIRST = '0101990450006';

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin');
        Role::findOrCreate('internal_client');

        $this->company = Company::factory()->create([
            'tax_id' => '4020000000001', 'mpin_obvrznik_code' => MpinObvrznik::EMPLOYER,
        ]);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
    }

    private function sample(string $name = '110'): string
    {
        return file_get_contents(base_path("tests/Fixtures/mpin/obvrznik-{$name}.txt"));
    }

    private function read(string $content)
    {
        return Livewire::test(EmployeeImport::class, ['company' => $this->company])
            ->set('importFile', UploadedFile::fake()->createWithContent('MPI3.txt', $content))
            ->call('readFile');
    }

    public function test_the_index_links_to_the_import_and_the_page_opens(): void
    {
        Livewire::test(EmployeeIndex::class, ['company' => $this->company])
            ->assertSee('Увези од МПИН .txt')
            ->assertSee(route('employees.import', $this->company));

        $this->get(route('employees.import', $this->company))
            ->assertOk()
            ->assertSee('Увоз од МПИН .txt');
    }

    public function test_preview_then_confirm_creates_the_employees(): void
    {
        $component = $this->read($this->sample())
            ->assertHasNoErrors()
            ->assertSee('PETROVSKI')
            ->assertSee('26.100')
            ->assertDontSee('Разлика во нето')
            ->assertDontSee('Датотеката е за обврзник');

        $this->assertSame(0, Employee::count());

        $component->call('confirmImport')->assertRedirect(route('employees.index', $this->company));

        $this->assertSame(2, Employee::count());
        $this->assertSame('Увезени се 2 вработени.', session('status'));
    }

    public function test_the_net_follows_an_edited_gross(): void
    {
        $this->read($this->sample())
            ->set('choices.'.self::FIRST.'.gross', '40000')
            ->assertSee('Разлика во нето');
    }

    public function test_a_file_of_another_company_is_refused(): void
    {
        $this->company->update(['tax_id' => '4999999999999']);

        $this->read($this->sample())
            ->assertHasErrors('importFile')
            ->assertSee('Датотеката е за ЕДБ 4020000000001, а оваа фирма има ЕДБ 4999999999999.')
            ->assertDontSee('PETROVSKI');
    }

    public function test_a_different_obvrznik_is_only_a_warning(): void
    {
        $this->company->update(['mpin_obvrznik_code' => MpinObvrznik::SELF_EMPLOYED]);

        $this->read($this->sample())
            ->assertHasNoErrors()
            ->assertSee('Датотеката е за обврзник 110, а кај фирмата е поставен 111.');

        $this->assertSame(MpinObvrznik::SELF_EMPLOYED, $this->company->fresh()->mpin_obvrznik_code);
    }

    public function test_a_wrong_file_shows_a_message(): void
    {
        $this->read('abc')->assertHasErrors('importFile')->assertSee('не изгледа како МПИН .txt');
    }

    public function test_nothing_ticked_creates_nothing_and_says_so(): void
    {
        $this->read($this->sample())
            ->set('choices.'.self::FIRST.'.include', false)
            ->set('choices.1503880410003.include', false)
            ->call('confirmImport')
            ->assertHasErrors('confirm')
            ->assertNoRedirect();

        $this->assertSame(0, Employee::count());
    }

    public function test_validation_errors_are_shown_on_the_row(): void
    {
        $this->read($this->sample())
            ->set('choices.'.self::FIRST.'.gross', 'abc')
            ->call('confirmImport')
            ->assertHasErrors('choices.'.self::FIRST.'.gross')
            ->assertSee('Внесете износ');

        $this->assertSame(0, Employee::count());
    }

    public function test_a_user_without_access_to_the_company_gets_403(): void
    {
        $stranger = User::factory()->create();
        $stranger->assignRole('internal_client');
        $this->actingAs($stranger);

        Livewire::test(EmployeeImport::class, ['company' => $this->company])->assertForbidden();
    }
}
