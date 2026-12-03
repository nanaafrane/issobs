<?php

namespace Tests\Feature;

use App\Exports\EmployeeUpload\TemplateExport;
use App\Models\DataImport;
use App\Models\Department;
use App\Models\Field;
use App\Models\Role;
use App\Models\User;
use App\Support\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Employees › Bulk upload, now running on the shared import engine: same screen, same
 * routes, same result. Uses the real template the page hands out.
 */
class EmployeeBulkUploadTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['access.mode' => 'off']);
        Storage::fake('local');

        $dept = Department::create(['name' => 'HR']);
        $role = Role::forceCreate(['id' => 1, 'name' => 'Administrator', 'key' => Role::INVOICE_OFFICER]);
        // Employees approved at head office by whoever adds them (employees.create + approve_ho): Active.
        foreach (['employees.view', 'employees.create', 'employees.edit', 'employees.approve_ho'] as $key) {
            \App\Models\RolePermission::create(['role_id' => $role->id, 'department_id' => null, 'scope' => 'all',
                'permission_id' => \App\Models\Permission::firstOrCreate(['key' => $key], ['module' => 'employees', 'action' => explode('.', $key)[1], 'label' => $key])->id]);
        }
        Field::forceCreate(['id' => 1, 'name' => 'Accra']);
        $this->admin = User::create([
            'name' => 'Admin', 'email' => 'admin@example.test', 'password' => Hash::make('x'),
            'department_id' => $dept->id, 'role_id' => $role->id, 'field_id' => 1,
        ]);
    }

    /** The template from the page, filled in with these rows (from row 3). */
    private function file(array $rows): UploadedFile
    {
        $bytes = Excel::raw(new TemplateExport($this->admin), ExcelFormat::XLSX);
        $path = tempnam(sys_get_temp_dir(), 'tpl') . '.xlsx';
        file_put_contents($path, $bytes);

        $book = IOFactory::load($path);
        $sheet = $book->getSheet(1);
        $columns = [];
        foreach ($sheet->getRowIterator(2, 2)->current()->getCellIterator() as $cell) {
            $columns[rtrim((string) $cell->getValue(), ' *')] = $cell->getColumn();
        }
        foreach ($rows as $i => $row) {
            foreach ($row as $header => $value) {
                $sheet->setCellValueExplicit($columns[$header] . (3 + $i), $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
        }
        IOFactory::createWriter($book, 'Xlsx')->save($path);

        return new UploadedFile($path, 'staff.xlsx', null, null, true);
    }

    private function guard(string $name, string $phone): array
    {
        return ['Full Name' => $name, 'Gender' => 'Male', 'Phone Number' => $phone, 'Field Office' => 'Accra', 'Payment Type' => 'Cash'];
    }

    public function test_upload_preview_confirm_and_error_report(): void
    {
        $file = $this->file([
            $this->guard('Kwame Mensah', '0241234567'),
            $this->guard('Yaw Boateng', '0241234567'),          // same phone as row 3: both rows are skipped
            $this->guard('Kojo Asante', '0551112222'),
        ]);

        $preview = $this->actingAs($this->admin)->post(route('employees.import.preview'), ['file' => $file]);
        $preview->assertOk()->assertSee('Kwame Mensah')->assertSee('Preview');
        $import = DataImport::where('type', 'employees')->sole();
        $this->assertSame(3, $import->total_rows);
        $this->assertSame(0, DB::table('employees')->count(), 'nothing saved before confirm');

        $this->actingAs($this->admin)->post(route('employees.import.confirm', $import))
            ->assertRedirect(route('employees.import'))->assertSessionHas('success');

        $import->refresh();
        $this->assertTrue($import->isCompleted());
        $this->assertSame(1, $import->created_count);
        $this->assertSame(2, $import->skipped_count);
        $this->assertSame(['Kojo Asante'], DB::table('employees')->pluck('name')->all());
        $this->assertSame(['5' => DB::table('employees')->value('id')], $import->created_ids);
        $this->assertSame('Active', DB::table('employees')->value('status'));

        // Confirming again changes nothing.
        $this->actingAs($this->admin)->post(route('employees.import.confirm', $import))->assertStatus(409);
        $this->assertSame($import->created_count, DB::table('employees')->count());

        // The page lists the upload; its error report downloads.
        $this->actingAs($this->admin)->get(route('employees.import'))->assertOk()->assertSee('staff.xlsx');
        $this->actingAs($this->admin)->get(route('employees.import.errors', $import))->assertOk()
            ->assertDownload('Upload_errors_staff.xlsx');
    }

    public function test_error_messages_use_the_companys_prefix(): void
    {
        Company::save(['employee_prefix' => 'ACM', 'invoice_prefix' => 'ACMi', 'receipt_prefix' => 'ACMR']);
        $first = $this->file([$this->guard('Kwame Mensah', '0241234567')]);
        $this->actingAs($this->admin)->post(route('employees.import.preview'), ['file' => $first]);
        $this->actingAs($this->admin)->post(route('employees.import.confirm', DataImport::latest('id')->first()));
        $id = DB::table('employees')->value('id');

        $again = $this->file([$this->guard('Yaw Boateng', '0241234567')]);
        $this->actingAs($this->admin)->post(route('employees.import.preview'), ['file' => $again])
            ->assertOk()->assertSee('ACM ' . $id)->assertDontSee('FWSS ' . $id);
    }

    public function test_someone_elses_upload_cannot_be_opened(): void
    {
        $this->actingAs($this->admin)->post(route('employees.import.preview'), ['file' => $this->file([$this->guard('Kwame Mensah', '0241234567')])]);
        $import = DataImport::sole();
        $other = User::create(['name' => 'Other', 'email' => 'o@example.test', 'password' => 'x', 'department_id' => $this->admin->department_id, 'role_id' => 1, 'field_id' => 1]);

        $this->actingAs($other)->get(route('employees.import.show', $import))->assertNotFound();
        $this->actingAs($other)->post(route('employees.import.confirm', $import))->assertNotFound();
    }

    public function test_a_wrong_file_is_sent_back_with_the_reason(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'bad') . '.xlsx';
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $book->getActiveSheet()->fromArray([['Something'], ['Else']]);
        IOFactory::createWriter($book, 'Xlsx')->save($path);

        $this->actingAs($this->admin)->post(route('employees.import.preview'), ['file' => new UploadedFile($path, 'x.xlsx', null, null, true)])
            ->assertRedirect(route('employees.import'))->assertSessionHasErrors('file');
    }

    public function test_earlier_uploads_move_to_the_new_table_with_their_ids(): void
    {
        DB::table('data_imports')->delete();
        DB::table('employee_imports')->insert([
            ['id' => 41, 'user_id' => $this->admin->id, 'mode' => 'create', 'approver_id' => 9, 'original_name' => 'old.xlsx', 'stored_path' => 'employee-imports/a.xlsx', 'status' => 'completed', 'created_count' => 2, 'created_ids' => '{"3":1,"4":2}'],
            ['id' => 42, 'user_id' => $this->admin->id, 'mode' => 'update', 'approver_id' => null, 'original_name' => 'upd.xlsx', 'stored_path' => 'employee-imports/b.xlsx', 'status' => 'completed', 'created_count' => 0, 'created_ids' => null],
        ]);

        (require database_path('migrations/2026_12_02_100000_create_data_imports_table.php'))->up();

        $moved = DataImport::sole();
        $this->assertSame(41, $moved->id);
        $this->assertSame('employees', $moved->type);
        $this->assertSame(9, $moved->option('approver_id'));
        $this->assertSame(['3' => 1, '4' => 2], $moved->created_ids);
        $this->assertSame(2, DB::table('employee_imports')->count(), 'bulk update keeps its table');
    }
}
