<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Request as RequestModel;
use App\Models\RequestItem;
use App\Models\Unit;
use App\Models\User;
use App\Services\RequestStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardAndTukarFakturVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $roleName, string $name = 'Test User'): User
    {
        Role::findOrCreate($roleName, 'web');
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole($roleName);

        return $user;
    }

    #[Test]
    public function dashboard_shows_returned_and_unapproved_status_with_actor_and_reason(): void
    {
        $pic = $this->userWithRole('pic-purchasing', 'Budi PIC');
        $approver = $this->userWithRole('manajemen-purchasing', 'Siti Approver');
        $customer = Customer::create(['code' => 'SBM', 'name' => 'PT SBM']);

        $pr = RequestModel::create([
            'request_number' => 'PR/TEST/001',
            'customer_id' => $customer->id,
            'pic_id' => $pic->id,
            'request_date' => now()->toDateString(),
            'status' => 'submitted',
            'extraction_status' => 'submitted',
            'version' => 1,
        ]);

        // Tambah item agar submit diperbolehkan
        RequestItem::create([
            'request_id' => $pr->id,
            'name_raw' => 'Test Item',
            'quantity' => 1,
            'unit_id' => Unit::first()->id ?? Unit::factory()->create()->id,
        ]);

        $service = app(RequestStatusService::class);

        // 1. Pengajuan approval ditolak -> returned ("Dikembalikan (Revisi)")
        $service->transition($pr, 'returned', $approver, 'Harga terlalu tinggi, cek vendor B', 'return');

        // 2. PIC input harga lagi -> submit -> approve -> tolak setuju -> in_pricing
        $service->transition($pr, 'in_pricing', $pic, null, 'price');
        $service->transition($pr, 'submitted', $pic, null, 'submit');
        $service->transition($pr, 'approved', $approver, null, 'approve');
        $service->transition($pr, 'in_pricing', $approver, 'Perlu revisi qty sebelum PO', 'unapprove');

        $this->assertSame('in_pricing', $pr->fresh()->extraction_status);

        $this->actingAs($pic)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('showTukarFaktur', false)
                ->has('activities', 5)
                ->where('activities.0.status', 'unapprove')
                ->where('activities.0.pic_name', 'Budi PIC')
                ->where('activities.0.actor_name', 'Siti Approver')
                ->where('activities.0.reason', 'Perlu revisi qty sebelum PO')
                ->where('activities.4.status', 'returned')
                ->where('activities.4.pic_name', 'Budi PIC')
                ->where('activities.4.actor_name', 'Siti Approver')
                ->where('activities.4.reason', 'Harga terlalu tinggi, cek vendor B')
            );
    }

    #[Test]
    public function unsigned_do_card_is_hidden_for_non_it_admin(): void
    {
        $itAdmin = $this->userWithRole('it-admin', 'IT Admin 2');
        $financeAdmin = $this->userWithRole('finance-admin', 'Finance Admin 2');

        // Seed minimal FK for delivery_orders
        $company = Company::create(['code' => 'TST', 'name' => 'PT Test']);
        $customer = Customer::create(['code' => 'CST', 'name' => 'PT Customer']);

        DB::table('delivery_orders')->insert([
            'do_number' => 'DO/TEST/001',
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'do_date' => now()->toDateString(),
            'status' => 'printed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($itAdmin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('showTukarFaktur', true)
                ->where('stats.unsignedDOs', 1)
            );

        $this->actingAs($financeAdmin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('showTukarFaktur', false)
                ->where('stats.unsignedDOs', 0)
                ->where('stats.pendingReceipts', 0)
            );
    }

    #[Test]
    public function tukar_faktur_dashboard_visibility_and_route_only_open_to_it_admin(): void
    {
        $itAdmin = $this->userWithRole('it-admin', 'IT Admin');
        $financeAdmin = $this->userWithRole('finance-admin', 'Finance Admin');
        $finance = $this->userWithRole('finance', 'Finance Staff');
        $superAdmin = $this->userWithRole('super-admin', 'Super Admin');

        // Dashboard widget hanya muncul untuk it-admin
        $this->actingAs($itAdmin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('showTukarFaktur', true));

        foreach ([$financeAdmin, $finance, $superAdmin] as $other) {
            $this->actingAs($other)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('showTukarFaktur', false));
        }

        // Route tukar-fakturs.index hanya boleh diakses it-admin (dan super-admin)
        $this->actingAs($itAdmin)->get(route('tukar-fakturs.index'))->assertOk();
        $this->actingAs($financeAdmin)->get(route('tukar-fakturs.index'))->assertForbidden();
        $this->actingAs($finance)->get(route('tukar-fakturs.index'))->assertForbidden();
    }

    #[Test]
    public function dashboard_activities_export_returns_formatted_xlsx_and_supports_search_filter(): void
    {
        $pic = $this->userWithRole('pic-purchasing', 'Budi PIC');
        $approver = $this->userWithRole('manajemen-purchasing', 'Siti Approver');
        $customer = Customer::create(['code' => 'SBM', 'name' => 'PT SBM']);

        $pr = RequestModel::create([
            'request_number' => 'PR/EXP/001',
            'customer_id' => $customer->id,
            'pic_id' => $pic->id,
            'request_date' => now()->toDateString(),
            'status' => 'submitted',
            'extraction_status' => 'submitted',
            'version' => 1,
        ]);

        RequestItem::create([
            'request_id' => $pr->id,
            'name_raw' => 'Test Item',
            'quantity' => 1,
            'unit_id' => Unit::first()->id ?? Unit::factory()->create()->id,
        ]);

        $service = app(RequestStatusService::class);
        $service->transition($pr, 'returned', $approver, 'Harga perlu dicek ulang', 'return');

        $response = $this->actingAs($pic)->get(route('dashboard.activities.export'));
        $response->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('content-type')
        );

        $tmp = tempnam(sys_get_temp_dir(), 'dash_export_').'.xlsx';
        file_put_contents($tmp, $response->streamedContent());
        $spreadsheet = IOFactory::load($tmp);
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertSame('Log Perubahan Status', $sheet->getCell('A1')->getValue());
        $this->assertSame(['No', 'Tanggal', 'Jam', 'Dokumen', 'Kapal', 'PT/CV', 'PIC', 'Status', 'Oleh', 'Catatan'], $sheet->rangeToArray('A4:J4')[0]);
        $this->assertSame('PR/EXP/001', $sheet->getCell('D5')->getValue());
        $this->assertSame('Dikembalikan (Revisi)', $sheet->getCell('H5')->getValue());
        $this->assertSame('Harga perlu dicek ulang', $sheet->getCell('J5')->getValue());

        @unlink($tmp);

        // Filter ?q=nonexistent produces 0 data rows
        $filtered = $this->actingAs($pic)->get(route('dashboard.activities.export', ['q' => 'TIDAK_ADA']));
        $filtered->assertOk();
        $tmp2 = tempnam(sys_get_temp_dir(), 'dash_export_empty_').'.xlsx';
        file_put_contents($tmp2, $filtered->streamedContent());
        $sheet2 = IOFactory::load($tmp2)->getActiveSheet();
        $this->assertNull($sheet2->getCell('D5')->getValue());
        @unlink($tmp2);
    }
}
