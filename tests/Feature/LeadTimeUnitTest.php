<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\PriceOption;
use App\Models\Request as RequestModel;
use App\Models\RequestItem;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vendor;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LeadTimeUnitTest extends TestCase
{
    private function admin(): User
    {
        $user = User::firstOrCreate(
            ['email' => 'leadtime-admin@sillo.test'],
            ['name' => 'LeadTime Admin', 'password' => bcrypt('password')],
        );
        $user->syncRoles(['super-admin']);

        return $user;
    }

    private function createRequestWithItem(): array
    {
        $customer = Customer::where('code', 'CUST-SEED-01')->firstOrFail();
        $item = Item::where('code', 'ITEM-SEED-01')->firstOrFail();
        $unit = Unit::where('code', 'PCS')->firstOrFail();
        $vendor = Vendor::firstOrCreate(
            ['code' => 'VEND-SEED-01'],
            ['name' => 'Vendor Test', 'is_active' => true]
        );

        $req = RequestModel::create([
            'request_number' => 'PR/LTU/'.random_int(10000, 99999),
            'customer_id' => $customer->id,
            'vessel_id' => null,
            'pic_id' => $this->admin()->id,
            'request_date' => now()->toDateString(),
            'status' => 'in_pricing',
            'extraction_status' => 'in_pricing',
            'version' => 1,
        ]);

        $reqItem = RequestItem::create([
            'request_id' => $req->id,
            'item_id' => $item->id,
            'name_raw' => 'Item Lead Time',
            'spec' => null,
            'unit_id' => $unit->id,
            'quantity' => 2,
            'line_no' => 1,
            'needs_review' => false,
            'version' => 1,
        ]);

        return [$req, $reqItem, $vendor];
    }

    #[Test]
    public function request_item_and_price_option_persist_lead_time_unit_and_render_on_rfq(): void
    {
        $admin = $this->admin();
        [$req, $reqItem, $vendor] = $this->createRequestWithItem();

        $this->actingAs($admin)
            ->patchJson("/requests/{$req->id}/items/{$reqItem->id}", [
                'availability' => 'indent',
                'lead_time' => '14',
                'lead_time_unit' => 'minggu',
                'version' => $req->version,
            ])
            ->assertOk();

        $reqItem->refresh();
        $this->assertSame('indent', $reqItem->availability);
        $this->assertSame('14', (string) $reqItem->lead_time);
        $this->assertSame('minggu', $reqItem->lead_time_unit);

        $req->refresh();
        $this->actingAs($admin)
            ->postJson("/requests/{$req->id}/items/{$reqItem->id}/price-options", [
                'kind' => 'vendor',
                'label' => 'Vendor A',
                'vendor_id' => $vendor->id,
                'cost_price' => 50000,
                'availability' => 'indent',
                'lead_time_days' => 60,
                'lead_time_unit' => 'bulan',
                'is_selected' => true,
                'version' => $req->version,
            ])
            ->assertOk();

        $option = PriceOption::where('request_item_id', $reqItem->id)->firstOrFail();
        $this->assertSame(60, $option->lead_time_days);
        $this->assertSame('bulan', $option->lead_time_unit);

        $this->actingAs($admin)
            ->get("/print/request-rfq/{$req->id}")
            ->assertOk()
            ->assertSee('2 bulan');
    }

    #[Test]
    public function invalid_lead_time_unit_is_rejected(): void
    {
        $admin = $this->admin();
        [$req, $reqItem] = $this->createRequestWithItem();

        $this->actingAs($admin)
            ->patchJson("/requests/{$req->id}/items/{$reqItem->id}", [
                'availability' => 'indent',
                'lead_time' => 10,
                'lead_time_unit' => 'tahun',
                'version' => $req->version,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('lead_time_unit');
    }
}
