<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\PriceOption;
use App\Models\Request as RequestModel;
use App\Models\RequestItem;
use App\Models\Unit;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ItemPriceListTest extends TestCase
{
    private function admin(): User
    {
        $user = User::firstOrCreate(
            ['email' => 'item-prices-admin@sillo.test'],
            ['name' => 'Item Price Admin', 'password' => bcrypt('password')],
        );
        $user->syncRoles(['super-admin']);

        return $user;
    }

    private function addOption(string $status, float $price, bool $selected): array
    {
        $admin = $this->admin();
        $item = Item::where('code', 'ITEM-SEED-01')->firstOrFail();
        $request = RequestModel::create([
            'request_number' => 'PR/IPL/'.random_int(10000, 99999),
            'customer_id' => Customer::where('code', 'CUST-SEED-01')->firstOrFail()->id,
            'vessel_id' => null,
            'pic_id' => $admin->id,
            'request_date' => now()->toDateString(),
            'status' => $status,
            'extraction_status' => $status,
            'version' => 1,
        ]);
        $requestItem = RequestItem::create([
            'request_id' => $request->id,
            'item_id' => $item->id,
            'name_raw' => $item->name,
            'unit_id' => Unit::where('code', 'PCS')->firstOrFail()->id,
            'quantity' => 1,
            'line_no' => 1,
            'needs_review' => false,
            'version' => 1,
        ]);
        $option = PriceOption::create([
            'request_item_id' => $requestItem->id,
            'kind' => 'vendor',
            'label' => 'Vendor Reference',
            'cost_price' => $price,
            'is_selected' => $selected,
            'source' => 'manual',
        ]);

        return [$item, $request, $option];
    }

    #[Test]
    public function item_price_list_page_and_modal_data_show_approval_status(): void
    {
        $admin = $this->admin();
        [$item, $approvedRequest, $approvedOption] = $this->addOption('approved', 100000, true);
        [, $pendingRequest, $pendingOption] = $this->addOption('submitted', 90000, false);

        $this->actingAs($admin)
            ->get('/item-prices')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Procurement/ItemPrices/Index')
                ->where('items.data.0.id', $item->id)
                ->where('items.data.0.approved_count', 1)
                ->where('items.data.0.latest_approved_price', 100000));

        $this->actingAs($admin)
            ->getJson("/item-prices/options?item_id={$item->id}")
            ->assertOk()
            ->assertJsonFragment([
                'id' => $approvedOption->id,
                'extraction_status' => 'approved',
                'is_approved' => true,
            ])
            ->assertJsonFragment([
                'id' => $pendingOption->id,
                'extraction_status' => 'submitted',
                'is_approved' => false,
            ]);

        $this->actingAs($admin)
            ->getJson("/item-prices/options?item_id={$item->id}&status=approved")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.request_id', $approvedRequest->id);

        $this->assertNotSame($approvedRequest->id, $pendingRequest->id);
    }

    #[Test]
    public function item_price_export_contains_each_reference_and_status(): void
    {
        $admin = $this->admin();
        [$item] = $this->addOption('approved', 100000, true);
        $this->addOption('submitted', 90000, false);

        $response = $this->actingAs($admin)->get('/item-prices/export');
        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $content = $response->streamedContent();
        $this->assertStringStartsWith("PK\x03\x04", $content);

        $path = tempnam(sys_get_temp_dir(), 'item-prices-').'.xlsx';
        file_put_contents($path, $content);
        try {
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
            $this->assertSame('Daftar Referensi Harga per Item', $sheet->getCell('A1')->getValue());
            $this->assertSame($item->code, $sheet->getCell('B5')->getValue());
            $this->assertSame('Disetujui', $sheet->getCell('N5')->getValue());
            $this->assertSame('Menunggu Approval', $sheet->getCell('N6')->getValue());
            $this->assertSame('Vendor Reference', $sheet->getCell('F5')->getValue());
            $this->assertSame('Rp 90.000,00', $sheet->getCell('H6')->getValue());
        } finally {
            @unlink($path);
        }
    }
}
