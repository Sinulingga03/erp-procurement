<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Request as RequestModel;
use App\Models\User;
use App\Models\Vessel;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Super-admin boleh menghapus baris request; role lain tidak. */
class RequestDeleteTest extends TestCase
{
    private function userWithRole(string $role, string $email): User
    {
        $user = User::firstOrCreate(['email' => $email], ['name' => 'Uji ' . $role, 'password' => bcrypt('password')]);
        $user->syncRoles([$role]);

        return $user;
    }

    private function makeRequest(User $pic): RequestModel
    {
        return RequestModel::create([
            'request_number'    => 'PR/DEL/' . random_int(10000, 99999),
            'customer_id'       => Customer::where('code', 'CUST-SEED-01')->firstOrFail()->id,
            'vessel_id'         => Vessel::where('code', 'VES-SEED-01')->firstOrFail()->id,
            'pic_id'            => $pic->id,
            'request_date'      => now()->toDateString(),
            'status'            => 'draft',
            'extraction_status' => 'in_pricing',
            'version'           => 1,
        ]);
    }

    #[Test]
    public function super_admin_can_delete_request_row(): void
    {
        $pic = $this->userWithRole('pic-purchasing', 'del.pic@sillo.test');
        $request = $this->makeRequest($pic);
        $admin = $this->userWithRole('super-admin', 'del.super@sillo.test');

        $this->actingAs($admin)
            ->delete("/requests/{$request->id}", ['reason' => 'Dokumen duplikat'])
            ->assertRedirect(route('requests.index'));

        $row = DB::table('requests')->where('id', $request->id)->first();
        $this->assertNotNull($row->deleted_at, 'Request harus soft-deleted');
        $this->assertSame('cancelled', $row->extraction_status);

        $this->assertDatabaseHas('audit_logs', [
            'request_id' => $request->id,
            'action'     => 'request.deleted',
        ]);
    }

    #[Test]
    public function admin_procurement_cannot_delete_request_row(): void
    {
        $pic = $this->userWithRole('pic-purchasing', 'del.pic2@sillo.test');
        $request = $this->makeRequest($pic);
        $admin = $this->userWithRole('admin-procurement', 'del.adminproc@sillo.test');

        $this->actingAs($admin)
            ->delete("/requests/{$request->id}", ['reason' => 'Coba hapus'])
            ->assertForbidden();

        $this->assertNull(DB::table('requests')->where('id', $request->id)->value('deleted_at'));
    }

    #[Test]
    public function deleting_requires_reason(): void
    {
        $pic = $this->userWithRole('pic-purchasing', 'del.pic3@sillo.test');
        $request = $this->makeRequest($pic);
        $admin = $this->userWithRole('super-admin', 'del.super2@sillo.test');

        $this->actingAs($admin)
            ->delete("/requests/{$request->id}")
            ->assertSessionHasErrors('reason');

        $this->assertNull(DB::table('requests')->where('id', $request->id)->value('deleted_at'));
    }

    #[Test]
    public function deleted_request_disappears_from_index(): void
    {
        $pic = $this->userWithRole('pic-purchasing', 'del.pic4@sillo.test');
        $request = $this->makeRequest($pic);
        $admin = $this->userWithRole('super-admin', 'del.super3@sillo.test');

        $this->actingAs($admin)->delete("/requests/{$request->id}", ['reason' => 'Salah upload']);

        $this->actingAs($admin)
            ->get('/requests')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('items.data', fn ($rows) => ! collect($rows)->pluck('id')->contains($request->id)));
    }
}
