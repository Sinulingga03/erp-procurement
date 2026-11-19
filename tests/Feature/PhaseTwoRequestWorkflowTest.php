<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\PriceOption;
use App\Models\Request as RequestModel;
use App\Models\RequestItem;
use App\Models\RequestRemarkColumn;
use App\Models\StatusHistory;
use App\Models\User;
use App\Models\Vessel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PhaseTwoRequestWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;
    private User $picA;
    private User $picB;
    private Customer $customer;
    private Vessel $vessel;
    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::where('email', 'admin@sillo.test')->first();
        $this->picA = User::where('email', 'purchasing@sillo.test')->first();

        // Ensure picB exists
        $this->picB = User::firstOrCreate(
            ['email' => 'pic.budi2@sillo.test'],
            ['name' => 'Budi Kedua', 'password' => bcrypt('password')]
        );
        if (! $this->picB->hasRole('pic-purchasing')) {
            $this->picB->assignRole('pic-purchasing');
        }

        $this->customer = Customer::first();
        $this->vessel = Vessel::first();
        $this->item = Item::first();
    }

    private function makeRequest(User $pic, array $attributes = []): RequestModel
    {
        return RequestModel::create(array_merge([
            'request_number'    => 'REQ-TEST-' . uniqid(),
            'customer_id'       => $this->customer->id,
            'vessel_id'         => $this->vessel->id,
            'pic_id'            => $pic->id,
            'request_date'      => now()->toDateString(),
            'status'            => 'draft',
            'extraction_status' => 'in_pricing',
            'version'           => 1,
            'notes'             => 'Test request',
        ], $attributes));
    }

    #[Test]
    public function pic_sees_all_requests_and_can_filter_to_own(): void
    {
        $reqA = $this->makeRequest($this->picA);
        $reqB = $this->makeRequest($this->picB);

        // Default: semua request terlihat (view-only untuk milik PIC lain).
        $all = $this->actingAs($this->picA)->get(route('requests.index'));
        $all->assertOk();
        $allIds = collect($all->viewData('page')['props']['items']['data'])->pluck('id')->all();
        $this->assertContains($reqA->id, $allIds);
        $this->assertContains($reqB->id, $allIds);

        // Filter owner=mine tetap tersedia.
        $mine = $this->actingAs($this->picA)->get(route('requests.index', ['owner' => 'mine']));
        $mine->assertOk();
        $minePicIds = collect($mine->viewData('page')['props']['items']['data'])->pluck('pic_id')->unique()->values()->all();
        $this->assertEquals([$this->picA->id], $minePicIds, 'owner=mine hanya menampilkan request milik sendiri');
    }

    #[Test]
    public function admin_can_view_all_requests(): void
    {
        $reqA = $this->makeRequest($this->picA);
        $reqB = $this->makeRequest($this->picB);

        $response = $this->actingAs($this->admin)->get(route('requests.index', ['owner' => 'all']));
        $response->assertOk();
        $items = $response->viewData('page')['props']['items']['data'];
        $ids = collect($items)->pluck('id')->all();

        $this->assertContains($reqA->id, $ids);
        $this->assertContains($reqB->id, $ids);
    }

    #[Test]
    public function pic_cannot_edit_another_pics_request(): void
    {
        $reqB = $this->makeRequest($this->picB);

        // PIC A tries to update header
        $this->actingAs($this->picA)
            ->patch(route('requests.header.update', $reqB), [
                'notes'   => 'Hacked by PIC A',
                'version' => $reqB->version,
            ])
            ->assertForbidden();

        // PIC A tries to update request via resource update
        $this->actingAs($this->picA)
            ->put(route('requests.update', $reqB), [
                'customer_id'  => $this->customer->id,
                'pic_id'       => $this->picA->id,
                'request_date' => now()->toDateString(),
            ])
            ->assertForbidden();
    }

    #[Test]
    public function admin_can_edit_any_request(): void
    {
        $reqB = $this->makeRequest($this->picB);

        $this->actingAs($this->admin)
            ->patch(route('requests.header.update', $reqB), [
                'notes'   => 'Updated by Admin',
                'version' => $reqB->version,
            ])
            ->assertSessionHas('success');

        $this->assertEquals('Updated by Admin', $reqB->fresh()->notes);
    }

    #[Test]
    public function optimistic_locking_prevents_clobbering_header(): void
    {
        $req = $this->makeRequest($this->picA, ['version' => 3]);

        // Client sends stale version 2
        $response = $this->actingAs($this->picA)
            ->patch(route('requests.header.update', $req), [
                'notes'   => 'Stale update',
                'version' => 2,
            ]);

        $response->assertSessionHasErrors('version');
        $this->assertEquals(3, $req->fresh()->version);

        // Client sends current version 3
        $this->actingAs($this->picA)
            ->patch(route('requests.header.update', $req), [
                'notes'   => 'Fresh update',
                'version' => 3,
            ])
            ->assertSessionHas('success');

        $this->assertEquals(4, $req->fresh()->version, 'Version must increment on successful save');
    }

    #[Test]
    public function adding_updating_and_deleting_items_bumps_request_version(): void
    {
        $req = $this->makeRequest($this->picA, ['version' => 1]);

        // Add item
        $this->actingAs($this->picA)
            ->post(route('requests.items.store', $req), [
                'item_id'  => $this->item->id,
                'quantity' => 10,
                'version'  => 1,
            ])
            ->assertSessionHas('success');

        $this->assertEquals(2, $req->fresh()->version);
        $item = $req->fresh()->items->first();
        $this->assertNotNull($item);
        $this->assertEquals(10, (float) $item->quantity);

        // Update item with current version
        $this->actingAs($this->picA)
            ->patch(route('requests.items.update', [$req, $item]), [
                'quantity' => 15,
                'version'  => 2,
            ])
            ->assertSessionHas('success');

        $this->assertEquals(3, $req->fresh()->version);
        $this->assertEquals(15, (float) $item->fresh()->quantity);

        // Delete item with stale version fails
        $this->actingAs($this->picA)
            ->delete(route('requests.items.destroy', [$req, $item]), [
                'version' => 2, // stale!
                'reason'  => 'Test stale version delete',
            ])
            ->assertSessionHasErrors('version');

        // Delete item with fresh version succeeds
        $this->actingAs($this->picA)
            ->delete(route('requests.items.destroy', [$req, $item]), [
                'version' => 3,
                'reason'  => 'Hapus item saat pengujian',
            ])
            ->assertSessionHas('success');

        $this->assertEquals(4, $req->fresh()->version);
        $this->assertEquals(0, $req->fresh()->items()->count());
    }

    #[Test]
    public function status_transitions_follow_prd_matrix_and_log_history(): void
    {
        $req = $this->makeRequest($this->picA, ['extraction_status' => 'in_pricing']);
        $req->items()->create([
            'item_id'      => $this->item->id,
            'quantity'     => 5,
            'needs_review' => false,
            'line_no'      => 1,
        ]);

        // PIC submits
        $this->actingAs($this->picA)
            ->post(route('requests.transition', $req), ['action' => 'submit'])
            ->assertSessionHas('success');

        $this->assertEquals('submitted', $req->fresh()->extraction_status);

        // PIC cannot approve (only admin)
        $this->actingAs($this->picA)
            ->post(route('requests.transition', $req), ['action' => 'approve'])
            ->assertForbidden();

        // Admin returns with reason
        $this->actingAs($this->admin)
            ->post(route('requests.transition', $req), [
                'action' => 'return',
                'reason' => 'Harga vendor belum lengkap',
            ])
            ->assertSessionHas('success');

        $this->assertEquals('returned', $req->fresh()->extraction_status);

        // Verify status_histories
        $histories = StatusHistory::where('model_type', RequestModel::class)
            ->where('model_id', $req->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $histories);
        $this->assertEquals('in_pricing', $histories[0]->from_status);
        $this->assertEquals('submitted', $histories[0]->to_status);
        $this->assertEquals($this->picA->id, $histories[0]->changed_by);

        $this->assertEquals('submitted', $histories[1]->from_status);
        $this->assertEquals('returned', $histories[1]->to_status);
        $this->assertEquals($this->admin->id, $histories[1]->changed_by);
        $this->assertEquals('Harga vendor belum lengkap', $histories[1]->reason);
    }

    #[Test]
    public function dynamic_remark_columns_and_values_work(): void
    {
        $req = $this->makeRequest($this->picA, ['version' => 1]);
        $item = $req->items()->create([
            'item_id'      => $this->item->id,
            'quantity'     => 2,
            'needs_review' => false,
            'line_no'      => 1,
        ]);

        // Add custom remark column
        $this->actingAs($this->picA)
            ->post(route('requests.remark-columns.store', $req), [
                'column_name' => 'Drawing No',
                'version'     => 1,
            ])
            ->assertSessionHas('success');

        $this->assertEquals(2, $req->fresh()->version);
        $col = $req->fresh()->remarkColumns->first();
        $this->assertEquals('Drawing No', $col->label);

        // Update item remark
        $this->actingAs($this->picA)
            ->post(route('requests.items.remarks.update', [$req, $item]), [
                'column_id' => $col->id,
                'value'     => 'DWG-9981-A',
            ])
            ->assertSessionHas('success');

        $this->assertEquals('DWG-9981-A', $item->fresh()->remarks->first()->value);

        // Leaf remark values are idempotent: saving must not bump the request version,
        // otherwise editing several columns in a row triggers a stale-version conflict.
        $this->assertEquals(2, $req->fresh()->version);

        // Toggle print_on_quotation boolean
        $this->actingAs($this->picA)
            ->patch(route('requests.remark-columns.update', [$req, $col]), [
                'print_on_quotation' => false,
                'version'            => 2,
            ])
            ->assertSessionHas('success');

        $this->assertFalse((bool) $col->fresh()->print_on_quotation);
        $this->assertEquals(3, $req->fresh()->version);

        // Toggle back to true
        $this->actingAs($this->picA)
            ->patch(route('requests.remark-columns.update', [$req, $col]), [
                'print_on_quotation' => true,
                'version'            => 3,
            ])
            ->assertSessionHas('success');

        $this->assertTrue((bool) $col->fresh()->print_on_quotation);
        $this->assertEquals(4, $req->fresh()->version);
    }

    #[Test]
    public function multi_vendor_price_options_and_selection(): void
    {
        $req = $this->makeRequest($this->picA, ['version' => 1]);
        $item = $req->items()->create([
            'item_id'      => $this->item->id,
            'quantity'     => 2,
            'needs_review' => false,
            'line_no'      => 1,
        ]);

        // Add option A (first option auto-selected)
        $this->actingAs($this->picA)
            ->post(route('requests.items.price-options.store', [$req, $item]), [
                'kind'       => 'vendor',
                'label'      => 'Vendor Alpha',
                'brand'      => 'Merk X',
                'cost_price' => 1250000,
                'version'    => 1,
            ])
            ->assertSessionHas('success');

        $this->assertEquals(2, $req->fresh()->version);
        $optA = $item->fresh()->priceOptions->first();
        $this->assertTrue((bool) $optA->is_selected);

        // Add option B
        $this->actingAs($this->picA)
            ->post(route('requests.items.price-options.store', [$req, $item]), [
                'kind'       => 'vendor',
                'label'      => 'Vendor Beta',
                'brand'      => 'Merk Y',
                'cost_price' => 1200000,
                'is_selected'=> false,
                'version'    => 2,
            ])
            ->assertSessionHas('success');

        $this->assertEquals(3, $req->fresh()->version);
        $optB = $item->fresh()->priceOptions->where('label', 'Vendor Beta')->first();
        $this->assertFalse((bool) $optB->is_selected);

        // Select option B -> option A must become unselected
        $this->actingAs($this->picA)
            ->patch(route('requests.price-options.select', [$req, $optB]), [
                'version' => 3,
            ])
            ->assertSessionHas('success');

        $this->assertEquals(4, $req->fresh()->version);
        $this->assertTrue((bool) $optB->fresh()->is_selected);
        $this->assertFalse((bool) $optA->fresh()->is_selected);
    }

    #[Test]
    public function admin_can_reassign_pic_but_pic_cannot(): void
    {
        $req = $this->makeRequest($this->picA);

        // PIC A tries to reassign to PIC B
        $this->actingAs($this->picA)
            ->patch(route('requests.owner.update', $req), [
                'pic_id' => $this->picB->id,
            ])
            ->assertForbidden();

        // Admin reassigns to PIC B
        $this->actingAs($this->admin)
            ->patch(route('requests.owner.update', $req), [
                'pic_id' => $this->picB->id,
            ])
            ->assertSessionHas('success');

        $this->assertEquals($this->picB->id, $req->fresh()->pic_id);
    }
}