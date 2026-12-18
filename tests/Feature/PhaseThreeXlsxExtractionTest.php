<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Customer;
use App\Models\ExtractionRun;
use App\Models\User;
use App\Models\Vessel;
use App\Services\Extraction\ExcelRequestParser;
use App\Services\Extraction\ExtractionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PhaseThreeXlsxExtractionTest extends TestCase
{
    use DatabaseTransactions;

    protected ExcelRequestParser $parser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = app(ExcelRequestParser::class);
    }

    #[Test]
    public function parser_extracts_p1_requisition_fixture()
    {
        $path = base_path('tests/Fixtures/p1_requisition_kd_26_113_d.xlsx');
        $this->assertFileExists($path);

        $parsed = $this->parser->parse($path);

        // Header
        $this->assertEquals('spreadsheet_requisition', $parsed['doc_type']);
        $this->assertEquals('KD-26-113-D', $parsed['header']['request_number']);
        $this->assertEquals('2026-11-06', $parsed['header']['request_date']);
        $this->assertEquals('KIRANA DWITYA', $parsed['header']['vessel']);
        $this->assertEquals('C/O', $parsed['header']['ordered_by']);

        // Items — 8 items exactly
        $this->assertCount(8, $parsed['items']);

        $expectedItems = [
            ['no' => 1, 'code' => '69 13 67', 'qty' => 200, 'unit' => 'PC', 'name' => 'HEXAGON BOLT WITH NUT, STEEL, M22 X LENGTH 100mm'],
            ['no' => 2, 'code' => '69 13 35', 'qty' => 200, 'unit' => 'PC', 'name' => 'HEXAGON BOLT WITH NUT, STEEL, M20 X LENGTH 100mm'],
            ['no' => 3, 'code' => '69 12 83', 'qty' => 100, 'unit' => 'PC', 'name' => 'HEXAGON BOLT WITH NUT, STEEL, M16 X LENGTH 60mm'],
            ['no' => 4, 'code' => '69 12 22', 'qty' => 100, 'unit' => 'PC', 'name' => 'HEXAGON BOLT WITH NUT, STEEL, M12 X LENGTH 60mm'],
            ['no' => 5, 'code' => '69 11 83', 'qty' => 100, 'unit' => 'PC', 'name' => 'HEXAGON BOLT WITH NUT, STEEL, M10 X LENGTH 60mm'],
            ['no' => 6, 'code' => '69 67 16', 'qty' => 30,  'unit' => 'PC', 'name' => 'STEEL PIPE U-BOLTS, SIZE 250A'],
            ['no' => 7, 'code' => '69 67 48', 'qty' => 5,   'unit' => 'PC', 'name' => 'STEEL PIPE U-BOLTS, SIZE 350A'],
            ['no' => 8, 'code' => '69 67 49', 'qty' => 5,   'unit' => 'PC', 'name' => 'STEEL PIPE U-BOLTS, SIZE 400A'],
        ];

        foreach ($expectedItems as $i => $exp) {
            $item = $parsed['items'][$i];
            $this->assertEquals($exp['no'], $item['line_no'], "Item {$i} line_no");
            $this->assertEquals($exp['code'], $item['item_code'], "Item {$i} code");
            $this->assertEquals($exp['qty'], $item['quantity'], "Item {$i} qty");
            $this->assertEquals($exp['unit'], $item['unit'], "Item {$i} unit");
            $this->assertEquals($exp['name'], $item['name_raw'], "Item {$i} name");
            $this->assertEquals("Item No: {$exp['code']}", $item['spec'], "Item {$i} spec");
            $this->assertGreaterThanOrEqual(0.9, $item['confidence']);
        }
    }

    #[Test]
    public function parser_extracts_p1_with_multiline_remarks()
    {
        $path = base_path('tests/Fixtures/p1_requisition_kd_26_125_d.xlsx');
        $this->assertFileExists($path);

        $parsed = $this->parser->parse($path);

        $this->assertEquals('spreadsheet_requisition', $parsed['doc_type']);
        $this->assertEquals('KD-26-125-D', $parsed['header']['request_number']);
        $this->assertEquals('2026-12-12', $parsed['header']['request_date']);
        $this->assertEquals('KIRANA DWITYA', $parsed['header']['vessel']);
        $this->assertEquals('2/O', $parsed['header']['ordered_by']);

        // Single item with multi-line remark
        $this->assertCount(1, $parsed['items']);
        $item = $parsed['items'][0];
        $this->assertEquals('RADIO PORTABLE UHF - MOTOROLA / XiR P66001', $item['name_raw']);
        $this->assertEquals(6, $item['quantity']);
        $this->assertEquals('PCS', $item['unit']);

        // Remark should contain all 4 channels joined
        $this->assertStringContainsString('CH. 1 UHF FREKWENSI = 457.525 Mhz', $item['remark']);
        $this->assertStringContainsString('CH. 2 UHF FREKWENSI = 457.550 Mhz', $item['remark']);
        $this->assertStringContainsString('CH. 3 UHF FREKWENSI = 457.575 Mhz', $item['remark']);
        $this->assertStringContainsString('CH. 4 UHF FREKWENSI = 457.600 Mhz', $item['remark']);

        // Spec should also contain the remarks
        $this->assertStringContainsString('CH. 1 UHF FREKWENSI = 457.525 Mhz', $item['spec']);
        $this->assertStringContainsString('CH. 4 UHF FREKWENSI = 457.600 Mhz', $item['spec']);
    }

    #[Test]
    public function upload_xlsx_creates_request_with_items()
    {
        $user = User::firstOrCreate(
            ['email' => 'xlsx-test@sillo.test'],
            ['name' => 'XLSX Test', 'password' => bcrypt('password')]
        );
        $customer = Customer::firstOrCreate(
            ['code' => 'CUST-XLSX-01'],
            ['name' => 'Customer XLSX Test', 'is_active' => true]
        );
        $vessel = Vessel::firstOrCreate(
            ['code' => 'VES-XLSX-01'],
            ['customer_id' => $customer->id, 'name' => 'Vessel XLSX Test', 'is_active' => true]
        );

        $filePath = base_path('tests/Fixtures/p1_requisition_kd_26_113_d.xlsx');

        $uploadedFile = new UploadedFile(
            $filePath,
            'p1_requisition_kd_26_113_d.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $service = app(ExtractionService::class);
        $result = $service->processUploadedPdf($uploadedFile, $user, $customer->id, $vessel->id);

        $this->assertArrayHasKey('request', $result);
        $request = $result['request'];

        $this->assertEquals($customer->id, $request->customer_id);
        $this->assertEquals($vessel->id, $request->vessel_id);
        $this->assertEquals('2026-11-06', $request->request_date->toDateString());
        $this->assertEquals('KD-26-113-D', $request->request_number);

        // 8 items created
        $this->assertCount(8, $request->items);

        foreach ($request->items as $item) {
            $this->assertNotNull($item->line_no);
            $this->assertNotNull($item->name_raw);
            $this->assertGreaterThan(0, $item->quantity);
        }

        // ExtractionRun recorded
        $this->assertDatabaseHas('extraction_runs', [
            'request_id' => $request->id,
            'status' => 'success',
        ]);

        // Attachment linked
        $this->assertNotNull($request->sourceAttachment);
        $this->assertStringEndsWith('.xlsx', $request->sourceAttachment->original_name);
    }

    #[Test]
    public function excel_source_renders_html_preview_and_review_props_point_to_it()
    {
        $user = User::firstOrCreate(
            ['email' => 'xlsx-preview@sillo.test'],
            ['name' => 'XLSX Preview', 'password' => bcrypt('password')]
        );
        $superRole = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        if (! $user->hasRole('super-admin')) {
            $user->assignRole($superRole);
        }
        $customer = Customer::firstOrCreate(
            ['code' => 'CUST-XLSX-02'],
            ['name' => 'Customer XLSX Preview', 'is_active' => true]
        );
        $vessel = Vessel::firstOrCreate(
            ['code' => 'VES-XLSX-02'],
            ['customer_id' => $customer->id, 'name' => 'Vessel XLSX Preview', 'is_active' => true]
        );

        $uploadedFile = new UploadedFile(
            base_path('tests/Fixtures/p1_requisition_kd_26_113_d.xlsx'),
            'p1_requisition_kd_26_113_d.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $request = app(ExtractionService::class)
            ->processUploadedPdf($uploadedFile, $user, $customer->id, $vessel->id)['request'];

        // Review page props tell the UI to use the Excel HTML preview.
        $review = $this->actingAs($user)->get(route('requests.review', $request));
        $review->assertOk();
        $source = $review->viewData('page')['props']['sourcePdf'];
        $this->assertSame('excel', $source['kind']);
        $this->assertSame(route('requests.source-preview', $request), $source['preview_url']);
        $this->assertSame(route('requests.source-pdf', $request), $source['url']);

        // Preview route returns a rendered spreadsheet table, not a download.
        $preview = $this->actingAs($user)->get(route('requests.source-preview', $request));
        $preview->assertOk();
        $this->assertStringStartsWith('text/html', $preview->headers->get('Content-Type'));

        $body = $preview->getContent();
        $this->assertStringContainsString('REQ P1', $body);
        $this->assertStringContainsString('HEXAGON BOLT WITH NUT, STEEL, M22 X LENGTH 100mm', $body);
        $this->assertStringContainsString('69 13 67', $body);
        $this->assertStringContainsString('KD-26-113-D', $body);
        $this->assertStringContainsString('Preview Excel', $body);
        $this->assertGreaterThan(5000, strlen($body));
    }
}
