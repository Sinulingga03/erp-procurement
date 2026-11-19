<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Request as RequestModel;
use App\Models\User;
use App\Models\Vessel;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Role "manajemen-purchasing": hanya menyetujui (approve) harga yang diajukan PIC.
 * Tidak boleh membuat request, upload, mengubah header/item, atau input harga.
 */
class PurchaseApprovalRoleTest extends TestCase
{
    private function userWithRole(string $role, string $email): User
    {
        $user = User::firstOrCreate(['email' => $email], ['name' => 'Uji ' . $role, 'password' => bcrypt('password')]);
        $user->syncRoles([$role]);

        return $user;
    }

    private function submittedRequest(User $pic): RequestModel
    {
        return RequestModel::create([
            'request_number'    => 'PR/APP/' . random_int(10000, 99999),
            'customer_id'       => Customer::where('code', 'CUST-SEED-01')->firstOrFail()->id,
            'vessel_id'         => Vessel::where('code', 'VES-SEED-01')->firstOrFail()->id,
            'pic_id'            => $pic->id,
            'request_date'      => now()->toDateString(),
            'status'            => 'submitted',
            'extraction_status' => 'submitted',
            'version'           => 1,
        ]);
    }

    #[Test]
    public function approver_can_open_dashboard_after_login(): void
    {
        $approver = $this->userWithRole('manajemen-purchasing', 'app.manager0@sillo.test');

        $this->actingAs($approver)->get('/dashboard')->assertOk();
        $this->actingAs($approver)->get('/profile')->assertOk();
    }

    #[Test]
    public function approver_can_list_and_open_requests(): void
    {
        $pic = $this->userWithRole('pic-purchasing', 'app.pic@sillo.test');
        $request = $this->submittedRequest($pic);
        $approver = $this->userWithRole('manajemen-purchasing', 'app.manager@sillo.test');

        $this->actingAs($approver)->get('/requests')->assertOk();
        $this->actingAs($approver)->get("/requests/{$request->id}")->assertOk();
        $this->actingAs($approver)->get("/requests/{$request->id}/detail")->assertOk();
    }

    #[Test]
    public function approver_can_approve_submitted_price(): void
    {
        $pic = $this->userWithRole('pic-purchasing', 'app.pic2@sillo.test');
        $request = $this->submittedRequest($pic);
        $approver = $this->userWithRole('manajemen-purchasing', 'app.manager2@sillo.test');

        $this->actingAs($approver)
            ->post("/requests/{$request->id}/transition", ['action' => 'approve'])
            ->assertRedirect();

        $this->assertSame('approved', $request->fresh()->extraction_status);
    }

    #[Test]
    public function approver_cannot_input_price_or_edit_request(): void
    {
        $pic = $this->userWithRole('pic-purchasing', 'app.pic3@sillo.test');
        $request = $this->submittedRequest($pic);
        $approver = $this->userWithRole('manajemen-purchasing', 'app.manager3@sillo.test');

        $this->actingAs($approver)
            ->patch("/requests/{$request->id}/header", [
                'request_date' => now()->toDateString(),
                'customer_id'  => $request->customer_id,
                'version'      => $request->version,
            ])
            ->assertForbidden();

        $this->actingAs($approver)
            ->post("/requests/{$request->id}/items", ['name_raw' => 'X', 'quantity' => 1])
            ->assertForbidden();

        $this->actingAs($approver)
            ->post("/requests/{$request->id}/confirm-extraction", [])
            ->assertForbidden();
    }

    #[Test]
    public function approver_can_read_master_data_but_cannot_write_it(): void
    {
        $approver = $this->userWithRole('manajemen-purchasing', 'app.manager4@sillo.test');

        foreach (['/customers', '/vendors', '/items', '/vessels'] as $url) {
            $this->actingAs($approver)->get($url)->assertOk();
        }

        // Tulis master data tetap milik admin.
        $this->actingAs($approver)->post('/customers', [])->assertForbidden();
        $this->actingAs($approver)->post('/vendors', [])->assertForbidden();

        // Modul dokumen boleh dilihat, kelola user tetap tertutup.
        $this->actingAs($approver)->get('/quotations')->assertOk();
        $this->actingAs($approver)->get('/users')->assertForbidden();
    }

    #[Test]
    public function approver_can_create_own_request(): void
    {
        $approver = $this->userWithRole('manajemen-purchasing', 'app.manager7@sillo.test');
        $item = \App\Models\Item::where('code', 'ITEM-SEED-01')->firstOrFail();
        $unit = \App\Models\Unit::where('code', 'PCS')->firstOrFail();

        $this->actingAs($approver)->get('/requests/create')->assertOk();

        $this->actingAs($approver)->post('/requests', [
            'customer_id'  => Customer::where('code', 'CUST-SEED-01')->firstOrFail()->id,
            'vessel_id'    => Vessel::where('code', 'VES-SEED-01')->firstOrFail()->id,
            'request_date' => now()->toDateString(),
            'items'        => [
                ['item_id' => $item->id, 'quantity' => 2, 'unit_id' => $unit->id],
            ],
        ])->assertRedirect();

        $this->assertSame(1, RequestModel::where('pic_id', $approver->id)->count());
    }

    #[Test]
    public function approver_cannot_price_or_edit_other_pic_request(): void
    {
        $pic = $this->userWithRole('pic-purchasing', 'app.pic6@sillo.test');
        $request = $this->submittedRequest($pic);
        $approver = $this->userWithRole('manajemen-purchasing', 'app.manager8@sillo.test');

        $this->actingAs($approver)
            ->patch("/requests/{$request->id}/header", [
                'request_date' => now()->toDateString(),
                'customer_id'  => $request->customer_id,
                'version'      => $request->version,
            ])
            ->assertForbidden();

        $this->actingAs($approver)
            ->post("/requests/{$request->id}/items", ['name_raw' => 'X', 'quantity' => 1])
            ->assertForbidden();

        $this->actingAs($approver)
            ->post("/requests/{$request->id}/transition", ['action' => 'price'])
            ->assertForbidden();
    }

    #[Test]
    public function approver_can_manage_own_request_as_pic(): void
    {
        $approver = $this->userWithRole('manajemen-purchasing', 'app.manager9@sillo.test');

        $own = RequestModel::create([
            'request_number'    => 'PR/APP/OWN-' . random_int(10000, 99999),
            'customer_id'       => Customer::where('code', 'CUST-SEED-01')->firstOrFail()->id,
            'vessel_id'         => Vessel::where('code', 'VES-SEED-01')->firstOrFail()->id,
            'pic_id'            => $approver->id,
            'request_date'      => now()->toDateString(),
            'status'            => 'needs_review',
            'extraction_status' => 'needs_review',
            'version'           => 1,
        ]);

        $this->actingAs($approver)
            ->patch("/requests/{$own->id}/header", [
                'request_date' => now()->toDateString(),
                'customer_id'  => $own->customer_id,
                'vessel_id'    => $own->vessel_id,
                'version'      => $own->version,
            ])
            ->assertRedirect();

        // Tetap tidak boleh menyetujui request miliknya sendiri.
        $own->update(['status' => 'submitted', 'extraction_status' => 'submitted']);
        $this->actingAs($approver)
            ->post("/requests/{$own->id}/transition", ['action' => 'approve'])
            ->assertForbidden();
    }

    #[Test]
    public function approver_can_reject_price_with_reason_but_cannot_send(): void
    {
        $pic = $this->userWithRole('pic-purchasing', 'app.pic5@sillo.test');
        $request = $this->submittedRequest($pic);
        $approver = $this->userWithRole('manajemen-purchasing', 'app.manager5@sillo.test');

        // Tanpa alasan: ditolak validasi.
        $this->actingAs($approver)
            ->post("/requests/{$request->id}/transition", ['action' => 'return'])
            ->assertSessionHasErrors('reason');

        // Dengan alasan: status kembali ke PIC.
        $this->actingAs($approver)
            ->post("/requests/{$request->id}/transition", ['action' => 'return', 'reason' => 'Harga terlalu tinggi'])
            ->assertRedirect();
        $this->assertSame('returned', $request->fresh()->extraction_status);

        // Kirim tetap bukan wewenang approver.
        $this->actingAs($approver)
            ->post("/requests/{$request->id}/transition", ['action' => 'send'])
            ->assertForbidden();
    }
}
