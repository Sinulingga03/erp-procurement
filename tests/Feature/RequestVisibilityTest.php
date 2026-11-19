<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Request as RequestModel;
use App\Models\User;
use App\Models\Vessel;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Aturan visibilitas: semua role internal boleh MELIHAT semua request,
 * tetapi hanya PIC pemilik (atau admin) yang boleh mengubah.
 */
class RequestVisibilityTest extends TestCase
{
    private function makeUser(string $role, string $email): User
    {
        $user = User::firstOrCreate(['email' => $email], ['name' => 'Uji ' . $role, 'password' => bcrypt('password')]);
        $user->syncRoles([$role]);

        return $user;
    }

    private function makeRequest(User $owner, string $number): RequestModel
    {
        return RequestModel::create([
            'request_number'    => $number,
            'customer_id'       => Customer::where('code', 'CUST-SEED-01')->firstOrFail()->id,
            'vessel_id'         => Vessel::where('code', 'VES-SEED-01')->firstOrFail()->id,
            'pic_id'            => $owner->id,
            'request_date'      => now()->toDateString(),
            'status'            => 'draft',
            'extraction_status' => 'in_pricing',
            'version'           => 1,
        ]);
    }

    #[Test]
    public function pic_sees_requests_owned_by_other_pics_in_index(): void
    {
        $picA = $this->makeUser('pic-purchasing', 'vis.pic.a@sillo.test');
        $picB = $this->makeUser('pic-purchasing', 'vis.pic.b@sillo.test');
        $owned = $this->makeRequest($picA, 'PR/VIS/' . random_int(1000, 9999));

        $this->actingAs($picB)
            ->get('/requests')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('items.data', fn ($rows) => collect($rows)->pluck('id')->contains($owned->id)));
    }

    #[Test]
    public function all_internal_roles_can_open_request_owned_by_another_user(): void
    {
        $owner = $this->makeUser('pic-purchasing', 'vis.owner@sillo.test');
        $request = $this->makeRequest($owner, 'PR/VIS/' . random_int(1000, 9999));

        foreach (['super-admin', 'admin-procurement', 'pic-purchasing', 'finance-admin', 'finance', 'logistik', 'it-admin'] as $role) {
            $viewer = $this->makeUser($role, "vis.{$role}@sillo.test");
            $this->actingAs($viewer)->get("/requests/{$request->id}")->assertOk();
            $this->actingAs($viewer)->get("/requests/{$request->id}/detail")->assertOk();
        }
    }

    #[Test]
    public function non_owner_cannot_update_but_owner_can(): void
    {
        $owner = $this->makeUser('pic-purchasing', 'edit.owner@sillo.test');
        $other = $this->makeUser('pic-purchasing', 'edit.other@sillo.test');
        $request = $this->makeRequest($owner, 'PR/EDIT/' . random_int(1000, 9999));

        $payload = [
            'request_date' => now()->toDateString(),
            'customer_id'  => $request->customer_id,
            'vessel_id'    => $request->vessel_id,
            'version'      => $request->version,
        ];

        $this->actingAs($other)->patch("/requests/{$request->id}/header", $payload)->assertForbidden();
        $this->actingAs($owner)->patch("/requests/{$request->id}/header", $payload)->assertRedirect();

        // Admin boleh mengubah milik PIC mana pun.
        $admin = $this->makeUser('admin-procurement', 'edit.admin@sillo.test');
        $this->actingAs($admin)
            ->patch("/requests/{$request->id}/header", array_merge($payload, ['version' => $request->fresh()->version]))
            ->assertRedirect();
    }

    #[Test]
    public function user_without_role_still_cannot_view_requests(): void
    {
        $owner = $this->makeUser('pic-purchasing', 'vis.owner2@sillo.test');
        $request = $this->makeRequest($owner, 'PR/VIS/' . random_int(1000, 9999));

        $roleless = User::create([
            'name' => 'Tanpa Role',
            'email' => 'vis.roleless@sillo.test',
            'password' => bcrypt('password'),
        ]);

        $this->actingAs($roleless)->get('/requests')->assertForbidden();
        $this->actingAs($roleless)->get("/requests/{$request->id}")->assertForbidden();
    }
}
