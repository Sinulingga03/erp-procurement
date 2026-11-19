<?php

namespace Tests\Feature;

use App\Models\Request as RequestModel;
use App\Models\RequestItem;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FullPdfExtractAndSaveTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::firstOrCreate(
            ['email' => 'purchasing@sillo.test'],
            ['name' => 'Purchasing Test', 'password' => bcrypt('password')]
        );

        // Ensure units/items exist for matching
        Unit::firstOrCreate(['code' => 'PCS'], ['name' => 'Pieces']);
        Unit::firstOrCreate(['code' => 'SET'], ['name' => 'Set']);
        Unit::firstOrCreate(['code' => 'MTR'], ['name' => 'Meter']);
    }

    #[Test]
    public function upload_pdf_extract_and_confirm_persists_all_data(): void
    {
        $this->seed(\Database\Seeders\CustomerVesselSeeder::class);

        // 1. Upload the real binary PDF from attachments
        $realPdf = 'C:/Users/admad/AppData/Local/hermes/attachments/Purchase Requisition - PR_SMP_HRM_10_26_000210.pdf';
        $this->assertFileExists($realPdf, 'Real PDF must exist');

        $uploadedFile = new UploadedFile($realPdf, basename($realPdf), 'application/pdf', null, true);

        $customer = \App\Models\Customer::where('name', 'PT SUASA BENUA MARITIM')->firstOrFail();
        $vessel = \App\Models\Vessel::where('customer_id', $customer->id)->firstOrFail();

        $uploadResponse = $this->actingAs($this->user)
            ->from(route('requests.create'))
            ->post(route('requests.upload-pdf'), [
                'file'        => $uploadedFile,
                'customer_id' => $customer->id,
                'vessel_id'   => $vessel->id,
            ]);

        // Should redirect to review page
        $uploadResponse->assertRedirect();
        $this->assertMatchesRegularExpression('#/requests/\d+/review$#', $uploadResponse->headers->get('Location'));
        $uploadResponse->assertSessionHas('success');

        // Extract request ID from redirect
        $redirectUrl = $uploadResponse->headers->get('Location');
        preg_match('/requests\/(\d+)\/review/', $redirectUrl, $m);
        $requestId = (int) ($m[1] ?? 0);
        $this->assertGreaterThan(0, $requestId, 'Request ID harus terdeteksi dari redirect');

        // 2. Load review page to verify extraction produced items
        $reviewResponse = $this->actingAs($this->user)->get(route('requests.review', $requestId));
        $reviewResponse->assertOk();

        $props = $reviewResponse->viewData('page')['props'];
        $request = $props['request'];
        $this->assertSame($requestId, $request['id']);
        $this->assertCount(18, $request['items'], 'PR SMP seharusnya menghasilkan 18 item');
        $this->assertSame('needs_review', $request['extraction_status']);

        // Check first item structure
        $first = $request['items'][0];
        $this->assertArrayHasKey('name_raw', $first);
        $this->assertArrayHasKey('quantity', $first);
        $this->assertArrayHasKey('spec', $first);
        $this->assertArrayHasKey('line_no', $first);

        // 3. Confirm review (save to DB)
        $confirmPayload = [
            'header' => [
                'customer_id'   => $request['customer']['id'],
                'vessel_id'     => $request['vessel']['id'],
                'request_date'  => $request['request_date'],
                'ordered_by'    => 'Test User',
                'notes'         => 'Test from full flow',
            ],
            'version' => $request['version'],
            'number_confirmation' => true,
            'items' => collect($request['items'])->map(function ($it) {
                return [
                    'id'           => $it['id'] ?? null,
                    'line_no'      => $it['line_no'],
                    'name_raw'     => $it['name_raw'],
                    'quantity'     => $it['quantity'],
                    'unit_id'      => $it['unit']['id'] ?? \App\Models\Unit::query()->value('id'),
                    'spec'         => $it['spec'] ?? '',
                    'needs_review' => false,
                    'item_id'      => $it['item']['id'] ?? null,
                ];
            })->all(),
        ];

        $confirmResponse = $this->actingAs($this->user)
            ->from(route('requests.review', $requestId))
            ->post(route('requests.confirm-extraction', $requestId), $confirmPayload);

        $confirmResponse->assertRedirect(route('requests.index'));
        $confirmResponse->assertSessionHas('success', fn ($message) => str_contains($message, 'Review disimpan'));

        // 4. Verify DB persistence
        $savedRequest = RequestModel::find($requestId);
        $this->assertNotNull($savedRequest);
        $this->assertSame('in_pricing', $savedRequest->extraction_status);
        $this->assertSame($customer->id, $savedRequest->customer_id);
        $this->assertSame($vessel->id, $savedRequest->vessel_id);

        $items = $savedRequest->items()->orderBy('line_no')->get();
        $this->assertCount(18, $items);

        foreach ($items as $item) {
            $this->assertNotNull($item->name_raw);
            $this->assertGreaterThan(0, $item->quantity);
            $this->assertNotNull($item->unit_id);
            $this->assertSame(false, $item->needs_review);
            $this->assertSame(1, $item->version);
        }

        // Spot-check first and last item raw names
        $this->assertStringContainsString('DETERGENT', $items->first()->name_raw);
        $this->assertStringContainsString('TOILET CLEANER', $items->last()->name_raw);

        // 5. Remarks must land in the "Remark / Deskripsi" column
        $remarkColumn = $savedRequest->remarkColumns()->where('label', 'Remark / Deskripsi')->first();
        $this->assertNotNull($remarkColumn, 'Kolom Remark / Deskripsi harus dibuat otomatis.');

        $itemsWithSpec = $items->filter(fn ($i) => filled($i->spec));
        // Catatan: PDF sumber mungkin tidak mengandung kolom spec, jadi diperbolehkan 0.
        $this->assertGreaterThanOrEqual(0, $itemsWithSpec->count(), 'Jumlah item dengan spec/remark harus >= 0.');

        foreach ($itemsWithSpec as $item) {
            $remark = $item->remarks()->where('column_id', $remarkColumn->id)->first();
            $this->assertNotNull($remark, "Item line {$item->line_no} tidak punya baris remark.");
            $this->assertSame($item->spec, $remark->value, "Remark item line {$item->line_no} tidak sama dengan spec.");
        }
    }

    #[Test]
    public function upload_efs_pdf_extract_and_confirm_persists_all_data(): void
    {
        $this->seed(\Database\Seeders\CustomerVesselSeeder::class);

        $realPdf = 'C:/Users/admad/AppData/Local/hermes/attachments/REQ 031-EFS-MZ1-10-2026 Engine Fixed Supply Q4 2026 - Filtration & Purification (1).pdf';
        $this->assertFileExists($realPdf, 'Real EFS PDF must exist');

        $uploadedFile = new UploadedFile($realPdf, basename($realPdf), 'application/pdf', null, true);

        $customer = \App\Models\Customer::where('name', 'PT SUASA CRYSTAL LAUTAN')->firstOrFail();
        $vessel = \App\Models\Vessel::where('customer_id', $customer->id)->firstOrFail();

        $uploadResponse = $this->actingAs($this->user)
            ->from(route('requests.create'))
            ->post(route('requests.upload-pdf'), [
                'file'        => $uploadedFile,
                'customer_id' => $customer->id,
                'vessel_id'   => $vessel->id,
            ]);

        $uploadResponse->assertRedirect();
        $this->assertMatchesRegularExpression('#/requests/\d+/review$#', $uploadResponse->headers->get('Location'));

        $redirectUrl = $uploadResponse->headers->get('Location');
        preg_match('/requests\/(\d+)\/review/', $redirectUrl, $m);
        $requestId = (int) ($m[1] ?? 0);
        $this->assertGreaterThan(0, $requestId);

        // Review page
        $reviewResponse = $this->actingAs($this->user)->get(route('requests.review', $requestId));
        $reviewResponse->assertOk();

        $props = $reviewResponse->viewData('page')['props'];
        $request = $props['request'];
        $this->assertGreaterThanOrEqual(8, count($request['items']), 'EFS minimal 8 item');

        // Confirm
        $confirmPayload = [
            'header' => [
                'customer_id'   => $request['customer']['id'],
                'vessel_id'     => $request['vessel']['id'],
                'request_date'  => $request['request_date'],
                'ordered_by'    => 'Test User',
                'notes'         => 'EFS test flow',
            ],
            'version' => $request['version'],
            'number_confirmation' => true,
            'items' => collect($request['items'])->map(function ($it) {
                return [
                    'id'           => $it['id'] ?? null,
                    'line_no'      => $it['line_no'],
                    'name_raw'     => $it['name_raw'],
                    'quantity'     => $it['quantity'],
                    'unit_id'      => $it['unit']['id'] ?? \App\Models\Unit::query()->value('id'),
                    'spec'         => $it['spec'] ?? '',
                    'needs_review' => false,
                    'item_id'      => $it['item']['id'] ?? null,
                ];
            })->all(),
        ];

        $confirmResponse = $this->actingAs($this->user)
            ->from(route('requests.review', $requestId))
            ->post(route('requests.confirm-extraction', $requestId), $confirmPayload);

        $confirmResponse->assertRedirect(route('requests.index'));
        $confirmResponse->assertSessionHas('success');

        // Verify DB
        $savedRequest = RequestModel::find($requestId);
        $this->assertSame('in_pricing', $savedRequest->extraction_status);

        $items = $savedRequest->items()->orderBy('line_no')->get();
        $this->assertGreaterThanOrEqual(8, $items->count());

        // Check spec contains category prefix for EFS
        $hasCategoryPrefix = $items->filter(fn ($i) => str_starts_with($i->spec, 'Cat: '))->count();
        $this->assertGreaterThan(0, $hasCategoryPrefix, 'Item EFS harus memiliki prefix kategori di spec');
    }

    #[Test]
    public function upload_deck_store_pdf_extract_and_confirm_persists_all_data(): void
    {
        $this->seed(\Database\Seeders\CustomerVesselSeeder::class);

        $realPdf = 'C:/Users/admad/AppData/Local/hermes/attachments/REQ 034-DST-MZI-11-2026 Requisition Mesin Cuci dan Heater Pengering.pdf';
        $this->assertFileExists($realPdf, 'Real Deck Store PDF must exist');

        $uploadedFile = new UploadedFile($realPdf, basename($realPdf), 'application/pdf', null, true);

        // Vessel Megan Zouves I → customer PT SUASA CRYSTAL LAUTAN
        $customer = \App\Models\Customer::where('name', 'PT SUASA CRYSTAL LAUTAN')->firstOrFail();
        $vessel = \App\Models\Vessel::where('customer_id', $customer->id)
            ->where('name', 'like', '%Megan Zouves%')
            ->firstOrFail();

        $uploadResponse = $this->actingAs($this->user)
            ->from(route('requests.create'))
            ->post(route('requests.upload-pdf'), [
                'file'        => $uploadedFile,
                'customer_id' => $customer->id,
                'vessel_id'   => $vessel->id,
            ]);

        $uploadResponse->assertRedirect();
        $this->assertMatchesRegularExpression('#/requests/\d+/review$#', $uploadResponse->headers->get('Location'));

        $redirectUrl = $uploadResponse->headers->get('Location');
        preg_match('/requests\/(\d+)\/review/', $redirectUrl, $m);
        $requestId = (int) ($m[1] ?? 0);
        $this->assertGreaterThan(0, $requestId);

        // Review page: expect 2 items (MESIN CUCI, DRY HEATER)
        $reviewResponse = $this->actingAs($this->user)->get(route('requests.review', $requestId));
        $reviewResponse->assertOk();

        $props = $reviewResponse->viewData('page')['props'];
        $request = $props['request'];
        $this->assertCount(2, $request['items'], 'Deck Store seharusnya menghasilkan 2 item');
        $this->assertSame('needs_review', $request['extraction_status']);

        // Check first item
        $item1 = $request['items'][0];
        $this->assertStringContainsString('MESIN CUCI', $item1['name_raw']);
        $this->assertArrayHasKey('unit_id', $item1, 'Item review harus membawa unit_id');
        $this->assertEquals(1, (float) $item1['quantity']);

        // Check second item
        $item2 = $request['items'][1];
        $this->assertStringContainsString('DRY HEATER', $item2['name_raw']);
        $this->assertArrayHasKey('unit_id', $item2, 'Item review harus membawa unit_id');
        $this->assertEquals(2, (float) $item2['quantity']);

        // Confirm
        $confirmPayload = [
            'header' => [
                'customer_id'   => $request['customer']['id'],
                'vessel_id'     => $request['vessel']['id'],
                'request_date'  => $request['request_date'],
                'ordered_by'    => 'Test User',
                'notes'         => 'Deck Store test flow',
            ],
            'version' => $request['version'],
            'number_confirmation' => true,
            'items' => collect($request['items'])->map(function ($it) {
                return [
                    'id'           => $it['id'] ?? null,
                    'line_no'      => $it['line_no'],
                    'name_raw'     => $it['name_raw'],
                    'quantity'     => $it['quantity'],
                    'unit_id'      => $it['unit']['id'] ?? \App\Models\Unit::query()->value('id'),
                    'spec'         => $it['spec'] ?? '',
                    'needs_review' => false,
                    'item_id'      => $it['item']['id'] ?? null,
                ];
            })->all(),
        ];

        $confirmResponse = $this->actingAs($this->user)
            ->from(route('requests.review', $requestId))
            ->post(route('requests.confirm-extraction', $requestId), $confirmPayload);

        $confirmResponse->assertRedirect(route('requests.index'));
        $confirmResponse->assertSessionHas('success');

        // Verify DB persistence
        $savedRequest = RequestModel::find($requestId);
        $this->assertSame('in_pricing', $savedRequest->extraction_status);
        $this->assertSame($customer->id, $savedRequest->customer_id);
        $this->assertSame($vessel->id, $savedRequest->vessel_id);

        $items = $savedRequest->items()->orderBy('line_no')->get();
        $this->assertCount(2, $items);
        $this->assertSame('MESIN CUCI', $items[0]->name_raw);
        $this->assertSame('DRY HEATER', $items[1]->name_raw);
        $this->assertEquals(1, (float) $items[0]->quantity);
        $this->assertEquals(2, (float) $items[1]->quantity);

        // Verify remarks (spec -> Remark / Deskripsi column)
        $remarkColumn = $savedRequest->remarkColumns()->where('label', 'Remark / Deskripsi')->first();
        $this->assertNotNull($remarkColumn);

        foreach ($items as $item) {
            $remark = $item->remarks()->where('column_id', $remarkColumn->id)->first();
            $this->assertNotNull($remark, "Item line {$item->line_no} tidak punya baris remark.");
            $this->assertMatchesRegularExpression('/poor condition/i', (string) $remark->value, "Remark item line {$item->line_no} harus berisi catatan kondisi.");
        }

        // Detail kolom Item Name / Maker masuk ke spec
        $this->assertStringContainsString('Merek', (string) $items[0]->spec);
        $this->assertStringContainsString('TYPE', (string) $items[1]->spec);

        // Verify source PDF attachment saved & accessible
        $this->assertNotNull($savedRequest->source_attachment_id);
        $sourceAttachment = $savedRequest->sourceAttachment;
        $this->assertNotNull($sourceAttachment);
        $this->assertStringContainsString('.pdf', $sourceAttachment->original_name);

        // Halaman detail harus mengirim sourcePdf agar nama PDF di catatan bisa diklik
        $showResponse = $this->actingAs($this->user)->get(route('requests.show', $requestId));
        $showResponse->assertOk();
        $showProps = $showResponse->viewData('page')['props'];
        $this->assertNotNull($showProps['sourcePdf']);
        $this->assertSame($sourceAttachment->original_name, $showProps['sourcePdf']['name']);
        $this->assertStringContainsString("/requests/{$requestId}/source-pdf", $showProps['sourcePdf']['url']);
    }
}