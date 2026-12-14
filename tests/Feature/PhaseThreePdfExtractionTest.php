<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\ExtractionRun;
use App\Models\Item;
use App\Models\Request as RequestModel;
use App\Models\RequestItem;
use App\Models\User;
use App\Models\Unit;
use App\Models\Vessel;
use App\Services\Extraction\RequestPdfParser;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PhaseThreePdfExtractionTest extends TestCase
{
    use DatabaseTransactions;

    private User $pic;
    private Customer $customer;
    private Vessel $vessel;
    private Item $item;
    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pic = User::firstOrCreate(
            ['email' => 'purchasing@sillo.test'],
            ['name' => 'Purchasing Test', 'password' => bcrypt('password')]
        );

        // Test DB di-migrate fresh: pastikan role PIC ada sebelum dipakai policy.
        $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'pic-purchasing', 'guard_name' => 'web']);
        $this->pic->syncRoles([$role]);

        $this->customer = Customer::firstOrCreate(
            ['code' => 'CUST-TEST-01'],
            ['name' => 'PT Pertamina Trans Kontinental', 'is_active' => true]
        );

        $this->vessel = Vessel::firstOrCreate(
            ['code' => 'VES-TEST-01'],
            ['customer_id' => $this->customer->id, 'name' => 'KM Sillo Express 01', 'is_active' => true]
        );

        $this->unit = Unit::firstOrCreate(
            ['code' => 'PCS'],
            ['name' => 'Piece', 'is_active' => true]
        );

        $this->item = Item::firstOrCreate(
            ['code' => 'ITEM-TEST-01'],
            ['name' => 'Safety Helmet Petzl Vertex Best', 'unit_id' => $this->unit->id, 'is_active' => true]
        );
    }

    #[Test]
    public function parser_extracts_header_and_items_from_raw_text(): void
    {
        $rawText = <<<TXT
PURCHASE REQUEST
Customer : PT Pertamina Trans Kontinental
Kapal    : KM Sillo Express 01
Order By : Capt. Suryo
Tanggal  : 15/11/2026
Catatan  : Kebutuhan urgent pelayaran Surabaya

No  Nama Barang                     Qty  Satuan
1   Safety Helmet Petzl Vertex Best  10  PCS
2   Marine Wire Rope 12mm            2   ROLL
3   Gloves Heavy Duty Leather        5   SET
TXT;

        $parser = new RequestPdfParser();
        $result = $parser->parse($rawText);

        $this->assertEquals('PT Pertamina Trans Kontinental', $result['header']['customer']);
        $this->assertEquals('KM Sillo Express 01', $result['header']['vessel']);
        $this->assertEquals('Capt. Suryo', $result['header']['ordered_by']);
        $this->assertEquals('2026-11-15', $result['header']['request_date']);
        $this->assertCount(3, $result['items']);

        $this->assertEquals('Safety Helmet Petzl Vertex Best', $result['items'][0]['name_raw']);
        $this->assertEquals(10, $result['items'][0]['quantity']);
        $this->assertEquals('Pcs', $result['items'][0]['unit']);
    }

    #[Test]
    public function upload_pdf_endpoint_requires_pdf_file(): void
    {
        $response = $this->actingAs($this->pic)->post(
            route('requests.upload-pdf'),
            ['file' => UploadedFile::fake()->create('document.txt', 100, 'text/plain')]
        );

        $response->assertSessionHasErrors('file');
    }

    #[Test]
    public function review_page_renders_successfully(): void
    {
        $request = RequestModel::create([
            'request_number'    => 'REQ-TEST-REV-01',
            'customer_id'       => $this->customer->id,
            'vessel_id'         => $this->vessel->id,
            'pic_id'            => $this->pic->id,
            'request_date'      => now()->toDateString(),
            'status'            => 'draft',
            'extraction_status' => 'needs_review',
            'version'           => 1,
        ]);

        $item = $this->item;
        RequestItem::create([
            'request_id'   => $request->id,
            'line_no'      => 1,
            'name_raw'     => $item->name,
            'item_id'      => $item->id,
            'quantity'     => 5,
            'unit_id'      => $item->unit_id,
            'needs_review' => false,
            'version'      => 1,
        ]);

        $response = $this->actingAs($this->pic)->get(route('requests.review', $request));
        $response->assertOk();
    }

    #[Test]
    public function confirm_extraction_transitions_to_in_pricing_and_syncs_items(): void
    {
        $request = RequestModel::create([
            'request_number'    => 'REQ-TEST-CONF-01',
            'customer_id'       => $this->customer->id,
            'vessel_id'         => $this->vessel->id,
            'pic_id'            => $this->pic->id,
            'request_date'      => now()->toDateString(),
            'status'            => 'draft',
            'extraction_status' => 'needs_review',
            'version'           => 1,
        ]);

        $item = $this->item;

        $payload = [
            'header' => [
                'customer_id'  => $this->customer->id,
                'vessel_id'    => $this->vessel->id,
                'request_date' => now()->toDateString(),
                'ordered_by'   => 'Chief Officer',
                'notes'        => 'Sudah diverifikasi spesifikasi teknis',
            ],
            'items' => [
                [
                    'line_no'      => 1,
                    'name_raw'     => $item->name,
                    'item_id'      => $item->id,
                    'quantity'     => 12,
                    'unit_id'      => $item->unit_id,
                    'spec'         => 'Warna Kuning Standar',
                    'needs_review' => false,
                ],
            ],
            'version' => 1,
        ];

        $response = $this->actingAs($this->pic)->post(route('requests.confirm-extraction', $request), $payload);
        $response->assertRedirect(route('requests.index'));

        $request->refresh();
        $this->assertEquals('in_pricing', $request->extraction_status);
        $this->assertEquals('Chief Officer', $request->ordered_by);
        $this->assertCount(1, $request->items);
        $this->assertEquals(12, (float) $request->items[0]->quantity);
        $this->assertEquals('Warna Kuning Standar', $request->items[0]->spec);
    }

    #[Test]
    public function parser_extracts_real_smp_and_efs_sample_pdfs(): void
    {
        $parser = new RequestPdfParser();

        $pr1 = file_get_contents(base_path('tests/Fixtures/pr_smp_10_26_000210.txt'));
        $res1 = $parser->parse($pr1);
        $this->assertEquals('PR/SMP/HRM/10/26/000210', $res1['header']['request_number']);
        $this->assertEquals('S Hermes', $res1['header']['ordered_by']);
        $this->assertCount(18, $res1['items']);
        $this->assertEquals(30, (float) $res1['items'][0]['quantity']);
        $this->assertEquals('Pcs', $res1['items'][0]['unit']);
        $this->assertEquals('00091509', $res1['items'][0]['item_code']);

        $pr2 = file_get_contents(base_path('tests/Fixtures/req_efs_mz1_10_2026.txt'));
        $res2 = $parser->parse($pr2);
        $this->assertEquals('031/EFS/MZ1/10-2026', $res2['header']['request_number']);
        $this->assertEquals('MEGAN ZOUVES 1', $res2['header']['vessel']);
        $this->assertEquals('Debiyanto', $res2['header']['ordered_by']);
        $this->assertEquals('2026-10-26', $res2['header']['request_date']);
        $this->assertCount(9, $res2['items']);
        $this->assertEquals('Lube Filter', $res2['items'][0]['name_raw']);
        $this->assertEquals('Weichai', $res2['items'][0]['maker']);
        $this->assertEquals('13055724', $res2['items'][0]['part_number']);
        $this->assertEquals(30, (float) $res2['items'][0]['quantity']);
        $this->assertEquals('Pcs', $res2['items'][0]['unit']);
        $this->assertEquals(7, (float) $res2['items'][0]['rob_qty']);
        $this->assertEquals(30, (float) $res2['items'][0]['app_qty']);
    }

    #[Test]
    public function parser_extracts_headerless_sbs_calibration_fixture(): void
    {
        $parser = new RequestPdfParser();
        $text = file_get_contents(base_path('tests/Fixtures/pr_sbs_111_11_26_000080.txt'));
        $result = $parser->parse($text);

        $this->assertSame('PR/SBS/111/11/26/000080', $result['header']['request_number']);
        $this->assertNull($result['header']['request_date']);
        $this->assertSame('Naufal Yudha', $result['header']['ordered_by']);
        $this->assertCount(4, $result['items']);
        $this->assertSame(['00510347', '00510348', '00510349', '00523410'], array_column($result['items'], 'item_code'));
        $this->assertSame([2.0, 1.0, 1.0, 4.0], array_map(fn ($item) => (float) $item['quantity'], $result['items']));
        $this->assertSame(['Lot', 'Lot', 'Lot', 'Unit'], array_column($result['items'], 'unit'));
        $this->assertStringContainsString('S/N: 126310', $result['items'][0]['spec']);
        $this->assertStringContainsString('EXPIRY DATE: 26 Nov 2026', $result['items'][3]['spec']);
    }

    #[Test]
    public function parser_extracts_deck_store_requisition_fixture(): void
    {
        $parser = new RequestPdfParser();
        $text = file_get_contents(base_path('tests/Fixtures/req_dst_034.txt'));
        $res = $parser->parse($text);

        $this->assertEquals('deck_store_requisition', $res['doc_type']);
        $this->assertEquals('034/DST/MZI/11-2026', $res['header']['request_number']);
        $this->assertEquals('2026-11-04', $res['header']['request_date']);
        $this->assertEquals('Megan Zouves 1', $res['header']['vessel']);
        $this->assertEquals('Suryono', $res['header']['ordered_by']);
        $this->assertCount(2, $res['items']);

        // Item 1
        $this->assertEquals('MESIN CUCI', $res['items'][0]['name_raw']);
        $this->assertEquals(1, (float) $res['items'][0]['quantity']);
        $this->assertEquals('Unit', $res['items'][0]['unit']);
        $this->assertStringContainsString('Merek: SHARP', $res['items'][0]['spec']);
        $this->assertStringContainsString('Poor condition', $res['items'][0]['remark']);

        // Item 2
        $this->assertEquals('DRY HEATER', $res['items'][1]['name_raw']);
        $this->assertEquals(2, (float) $res['items'][1]['quantity']);
        $this->assertEquals('Unit', $res['items'][1]['unit']);
        $this->assertStringContainsString('TYPE: DY-961', $res['items'][1]['spec']);
        $this->assertStringContainsString('Poor Condition', $res['items'][1]['remark']);
    }

    #[Test]
    public function parser_extracts_sbs_ho_fixture_separates_name_and_spec(): void
    {
        $parser = new RequestPdfParser();
        $text = file_get_contents(base_path('tests/Fixtures/pr_sbs_ho_11_26_000033.txt'));
        $res = $parser->parse($text);

        $this->assertEquals('PR/SBS/HO/11/26/000033', $res['header']['request_number']);
        $this->assertEquals('Benny', $res['header']['ordered_by']);
        $this->assertCount(1, $res['items']);

        $item = $res['items'][0];
        $this->assertEquals('00523386', $item['item_code']);
        $this->assertEquals('[HO] CORDLESS DRILL', $item['name_raw']);
        $this->assertEquals(1, (float) $item['quantity']);
        $this->assertEquals('Unit', $item['unit']);
        $this->assertStringContainsString('MAKlTA Impact Wrench Cordless 1090V', $item['spec']);
        $this->assertStringContainsString('950N.M Impact Baterai Mesin Bor Set', $item['spec']);
    }

    #[Test]
    public function parser_extracts_all_pages_of_multi_page_pr_fixture(): void
    {
        $parser = new RequestPdfParser();
        $text = file_get_contents(base_path('tests/Fixtures/pr_stl_gr_12_26_000221.txt'));
        $res = $parser->parse($text);

        $this->assertEquals('PR/STL/GR/12/26/000221', $res['header']['request_number']);
        $this->assertEquals('Naufal Yudha', $res['header']['ordered_by']);

        // Dokumen 3 halaman — baris item adalah 39 (bukan 19 halaman pertama).
        $this->assertCount(39, $res['items']);

        // Item halaman 1 (pertama & terakhir halaman)
        $this->assertEquals('00381397', $res['items'][0]['item_code']);
        $this->assertEquals('00492279', $res['items'][18]['item_code']);

        // Item halaman 2 (mulai baris #20) — dulu hilang karena parser berhenti di footer
        $this->assertEquals(20, $res['items'][19]['line_no']);
        $this->assertEquals('00519365', $res['items'][19]['item_code']);
        $this->assertEquals('[OPEX] CORDOBOND STRONG-BACK RESIN & ACTIVATOR 454GR Maker: CORDOBOND IMPA: 812301', $res['items'][19]['name_raw']);
        $this->assertEquals(7, (float) $res['items'][19]['quantity']);
        $this->assertEquals('Set', $res['items'][19]['unit']);
        $this->assertEquals('00492303', $res['items'][20]['item_code']);

        // Item halaman 3 (baris #38-39)
        $this->assertEquals(38, $res['items'][37]['line_no']);
        $this->assertEquals('00091037', $res['items'][37]['item_code']);
        $this->assertEquals(4, (float) $res['items'][37]['quantity']);
        $this->assertEquals('Pcs', $res['items'][37]['unit']);
        $this->assertEquals('00048107', $res['items'][38]['item_code']);

        // Item #38 punya kolom Remark multi-baris yang harus terekstrak terpisah dari name_raw
        $i38 = $res['items'][37];
        $this->assertStringContainsString('HARNESS S\'GL D-RING VEST STYLE, MSA', $i38['name_raw']);
        $this->assertStringNotContainsString('Fall Protection', $i38['name_raw']);
        $this->assertNotNull($i38['remark']);
        $this->assertStringContainsString('WORKMAN LIGHT M 10115527', $i38['remark']);
        $this->assertStringContainsString('Fall Protection personal protective equipment', $i38['remark']);
        $this->assertStringContainsString('single D-ring SIZE M', $i38['remark']);
        $this->assertSame($i38['remark'], $i38['spec']);

        // Pastikan seluruh 39 item terekstrak berurutan tanpa loncat
        $this->assertSame(range(1, 39), array_column($res['items'], 'line_no'));

        // Footer halaman tidak boleh bocor ke nama item mana pun
        foreach ($res['items'] as $item) {
            $this->assertStringNotContainsString('Sea Transport Line', $item['name_raw']);
            $this->assertStringNotContainsString('Menara MTH', $item['name_raw']);
            $this->assertStringNotContainsString('Page:', $item['name_raw']);
        }

        // Cek qty/unit konsisten di item terakhir tercatat
        $last = $res['items'][38];
        $this->assertEquals(24, (float) $last['quantity']);
        $this->assertEquals('Pcs', $last['unit']);
    }
}
