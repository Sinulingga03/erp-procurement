<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\PriceOption;
use App\Models\Request as RequestModel;
use App\Models\RequestItem;
use App\Models\RequestItemRemark;
use App\Models\RequestRemarkColumn;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class VendorAutoSuggestionTest extends TestCase
{
    use RefreshDatabase;

    private function picUser(): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->syncRoles(['pic-purchasing']);

        return $user;
    }

    private function makeRequestItem(User $pic): array
    {
        $customer = Customer::create([
            'code' => 'CUST-VND-01',
            'name' => 'PT Customer Vendor Test',
            'is_active' => true,
        ]);

        $item = Item::create([
            'code' => 'ITM-TEST-001',
            'name' => 'Filter Oli',
            'unit_id' => Unit::where('code', 'PCS')->firstOrFail()->id,
            'is_active' => true,
        ]);

        $req = RequestModel::create([
            'request_number' => 'REQ-VND-001',
            'customer_id' => $customer->id,
            'pic_id' => $pic->id,
            'request_date' => now()->toDateString(),
            'status' => 'draft',
            'extraction_status' => 'in_pricing',
            'version' => 1,
        ]);

        $reqItem = RequestItem::create([
            'request_id' => $req->id,
            'line_no' => 1,
            'name_raw' => 'Filter Oli',
            'item_id' => $item->id,
            'quantity' => 2,
            'version' => 1,
        ]);

        return [$req, $reqItem];
    }

    #[Test]
    public function search_vendors_endpoint_returns_matching_active_vendors_including_normalized_dots(): void
    {
        $pic = $this->picUser();
        Vendor::create(['code' => 'VND-9001', 'name' => 'PT. Sillo Bahari', 'is_active' => true]);
        Vendor::create(['code' => 'VND-9002', 'name' => 'CV Maju Terus', 'is_active' => true]);
        Vendor::create(['code' => 'VND-9003', 'name' => 'PT Nonaktif', 'is_active' => false]);

        $res = $this->actingAs($pic)
            ->getJson(route('requests.search-vendors', ['q' => 'PT Sillo']))
            ->assertOk();

        $names = collect($res->json('data'))->pluck('name')->all();
        $this->assertContains('PT. Sillo Bahari', $names);
        $this->assertNotContains('CV Maju Terus', $names);
        $this->assertNotContains('PT Nonaktif', $names);
    }

    #[Test]
    public function storing_price_option_with_new_vendor_auto_creates_master_vendor_and_prevents_normalized_duplicates(): void
    {
        $pic = $this->picUser();
        $otherPic = $this->picUser();
        [$req, $item] = $this->makeRequestItem($pic);

        // 1. PIC A input vendor baru -> otomatis masuk master vendors
        $res1 = $this->actingAs($pic)
            ->postJson(route('requests.items.price-options.store', [$req, $item]), [
                'kind' => 'vendor',
                'label' => 'PT. Baru   Sejahtera',
                'vendor_id' => null,
                'cost_price' => 150000,
                'version' => 1,
            ])
            ->assertOk();

        $createdVendorId = $res1->json('option.vendor_id');
        $this->assertNotNull($createdVendorId);
        $vendor = Vendor::findOrFail($createdVendorId);
        $this->assertSame('PT. Baru Sejahtera', $vendor->name);
        $this->assertTrue($vendor->is_active);
        $this->assertStringStartsWith('VND-', $vendor->code);

        // 2. PIC lain mencari vendor tersebut lewat endpoint suggestion -> langsung muncul
        $searchRes = $this->actingAs($otherPic)
            ->getJson(route('requests.search-vendors', ['q' => 'Baru Sejahtera']))
            ->assertOk();
        $this->assertContains('PT. Baru Sejahtera', collect($searchRes->json('data'))->pluck('name')->all());

        // 3. Input ulang dengan variasi huruf & tanpa titik ("pt baru sejahtera") -> reuse vendor yang sama
        $countBefore = Vendor::count();
        $res2 = $this->actingAs($pic)
            ->postJson(route('requests.items.price-options.store', [$req, $item]), [
                'kind' => 'vendor',
                'label' => 'pt baru sejahtera',
                'vendor_id' => null,
                'cost_price' => 160000,
                'version' => 2,
            ])
            ->assertOk();

        $this->assertSame($createdVendorId, $res2->json('option.vendor_id'));
        $this->assertSame('PT. Baru Sejahtera', $res2->json('option.label'));
        $this->assertSame($countBefore, Vendor::count());
    }

    #[Test]
    public function updating_price_option_vendor_auto_creates_master_vendor_and_stock_kind_does_not(): void
    {
        $pic = $this->picUser();
        [$req, $item] = $this->makeRequestItem($pic);

        $stockRes = $this->actingAs($pic)
            ->postJson(route('requests.items.price-options.store', [$req, $item]), [
                'kind' => 'stock',
                'label' => 'Stok Gudang Surabaya',
                'vendor_id' => null,
                'cost_price' => 50000,
                'version' => 1,
            ])
            ->assertOk();

        $this->assertNull($stockRes->json('option.vendor_id'));
        $this->assertNull(Vendor::where('name', 'Stok Gudang Surabaya')->first());

        $vendorOpt = PriceOption::create([
            'request_item_id' => $item->id,
            'kind' => 'vendor',
            'label' => 'Harga manual',
            'vendor_id' => null,
            'cost_price' => 90000,
            'is_selected' => false,
            'source' => 'manual',
        ]);

        $updRes = $this->actingAs($pic)
            ->patchJson(route('requests.price-options.update', [$req, $vendorOpt]), [
                'vendor_id' => null,
                'label' => 'CV Sumber Makmur',
                'version' => 2,
            ])
            ->assertOk();

        $this->assertNotNull($updRes->json('option.vendor_id'));
        $this->assertDatabaseHas('vendors', ['name' => 'CV Sumber Makmur', 'is_active' => true]);
    }

    #[Test]
    public function price_suggestions_prioritize_approved_then_other_pic_options_and_exclude_cancelled(): void
    {
        $picA = $this->picUser();
        $picB = $this->picUser();
        $customer = Customer::create(['code' => 'CUST-PS-01', 'name' => 'PT PS Test', 'is_active' => true]);
        $vendorApproved = Vendor::create(['code' => 'VND-8001', 'name' => 'PT Approved Vendor', 'is_active' => true]);
        $vendorOtherPic = Vendor::create(['code' => 'VND-8002', 'name' => 'PT Other PIC Vendor', 'is_active' => true]);
        $vendorCancelled = Vendor::create(['code' => 'VND-8003', 'name' => 'PT Cancelled Vendor', 'is_active' => true]);

        // Request 1 (Approved, selected) milik PIC A
        $reqApproved = RequestModel::create([
            'request_number' => 'REQ-PS-001', 'customer_id' => $customer->id, 'pic_id' => $picA->id,
            'request_date' => now()->subDays(5)->toDateString(), 'status' => 'draft', 'extraction_status' => 'approved', 'version' => 1,
        ]);
        $itemApproved = RequestItem::create([
            'request_id' => $reqApproved->id, 'line_no' => 1, 'name_raw' => 'Filter   Oli   Mesin', 'quantity' => 1, 'version' => 1,
        ]);
        $colPrint = RequestRemarkColumn::create([
            'request_id' => $reqApproved->id, 'position' => 1, 'label' => 'Spek', 'print_on_quotation' => true,
        ]);
        $colHidden = RequestRemarkColumn::create([
            'request_id' => $reqApproved->id, 'position' => 2, 'label' => 'Internal', 'print_on_quotation' => false,
        ]);
        RequestItemRemark::create([
            'request_item_id' => $itemApproved->id, 'column_id' => $colPrint->id, 'value' => 'Part No. 123-ABC', 'print_on_quotation' => true,
        ]);
        RequestItemRemark::create([
            'request_item_id' => $itemApproved->id, 'column_id' => $colHidden->id, 'value' => 'Catatan Internal', 'print_on_quotation' => true,
        ]);
        PriceOption::create([
            'request_item_id' => $itemApproved->id, 'kind' => 'vendor', 'label' => 'PT Approved Vendor',
            'vendor_id' => $vendorApproved->id, 'cost_price' => 250000, 'is_selected' => true, 'source' => 'manual',
        ]);

        // Request 2 (in_pricing) milik PIC A (akan dilihat oleh PIC B sebagai opsi PIC lain)
        $reqOther = RequestModel::create([
            'request_number' => 'REQ-PS-002', 'customer_id' => $customer->id, 'pic_id' => $picA->id,
            'request_date' => now()->toDateString(), 'status' => 'draft', 'extraction_status' => 'in_pricing', 'version' => 1,
        ]);
        $itemOther = RequestItem::create([
            'request_id' => $reqOther->id, 'line_no' => 1, 'name_raw' => 'filter oli mesin', 'quantity' => 2, 'version' => 1,
        ]);
        PriceOption::create([
            'request_item_id' => $itemOther->id, 'kind' => 'vendor', 'label' => 'PT Other PIC Vendor',
            'vendor_id' => $vendorOtherPic->id, 'cost_price' => 260000, 'is_selected' => false, 'source' => 'manual',
        ]);

        // Request 3 (cancelled) harus diabaikan
        $reqCancelled = RequestModel::create([
            'request_number' => 'REQ-PS-003', 'customer_id' => $customer->id, 'pic_id' => $picA->id,
            'request_date' => now()->toDateString(), 'status' => 'draft', 'extraction_status' => 'cancelled', 'version' => 1,
        ]);
        $itemCancelled = RequestItem::create([
            'request_id' => $reqCancelled->id, 'line_no' => 1, 'name_raw' => 'Filter Oli Mesin', 'quantity' => 1, 'version' => 1,
        ]);
        PriceOption::create([
            'request_item_id' => $itemCancelled->id, 'kind' => 'vendor', 'label' => 'PT Cancelled Vendor',
            'vendor_id' => $vendorCancelled->id, 'cost_price' => 100000, 'is_selected' => true, 'source' => 'manual',
        ]);

        // PIC B membuka saran harga untuk item "Filter Oli Mesin"
        $res = $this->actingAs($picB)
            ->getJson(route('requests.price-suggestions', ['name_raw' => 'Filter Oli Mesin']))
            ->assertOk();

        $data = $res->json('data');
        $this->assertCount(2, $data);
        $this->assertSame('PT Approved Vendor', $data[0]['vendor_name']);
        $this->assertTrue($data[0]['is_approved']);
        $this->assertSame('Filter   Oli   Mesin', $data[0]['item_name']);
        $this->assertSame('Part No. 123-ABC', $data[0]['printed_remark']);
        $this->assertSame('PT Other PIC Vendor', $data[1]['vendor_name']);
        $this->assertFalse($data[1]['is_approved']);
        $this->assertTrue($data[1]['is_other_pic']);
    }
}
