<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Request as RequestModel;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vessel;
use App\Services\Extraction\ExtractionService;
use App\Services\Extraction\PreviewReadFilter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Hardening dari audit kedua (7 butir).
 */
class SecurityHardeningTest extends TestCase
{
    private function pic(string $email = 'pic.a@sillo.test', string $name = 'PIC A'): User
    {
        $user = User::firstOrCreate(['email' => $email], ['name' => $name, 'password' => bcrypt('password')]);
        $user->syncRoles(['pic-purchasing']);

        return $user;
    }

    private function admin(): User
    {
        return User::where('email', 'doski@sillo.group')->firstOrFail();
    }

    private function customer(): Customer
    {
        return Customer::where('code', 'CUST-SEED-01')->firstOrFail();
    }

    private function vessel(): Vessel
    {
        return Vessel::where('code', 'VES-SEED-01')->firstOrFail();
    }

    private function makeRequest(array $overrides = []): RequestModel
    {
        return RequestModel::create(array_merge([
            'request_number'    => 'PR/TEST/' . random_int(100000, 999999),
            'customer_id'       => $this->customer()->id,
            'vessel_id'         => $this->vessel()->id,
            'pic_id'            => $this->pic()->id,
            'request_date'      => now()->toDateString(),
            'status'            => 'draft',
            'extraction_status' => 'needs_review',
            'version'           => 1,
        ], $overrides));
    }

    private function attachPdf(RequestModel $request): Attachment
    {
        $path = 'attachments/pdf_sources/' . uniqid('', true) . '.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n% test\n");

        return Attachment::create([
            'attachable_type' => RequestModel::class,
            'attachable_id'   => $request->id,
            'file_name'       => basename($path),
            'file_path'       => $path,
            'file_type'       => 'pdf',
            'kind'            => 'source',
            'original_name'   => 'source.pdf',
            'mime'            => 'application/pdf',
            'size'            => 20,
            'sha256'          => hash('sha256', 'test'),
            'is_private'      => true,
            'uploaded_by'     => $request->pic_id,
        ]);
    }

    /** 1. PIC tidak bisa membuka PDF request milik PIC lain; disk publik tidak mengekspos berkas. */
    #[Test]
    public function pic_can_view_other_pic_request_but_not_edit(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $picA = $this->pic('pic.a@sillo.test', 'PIC A');
        $picB = $this->pic('pic.b@sillo.test', 'PIC B');

        $reqA = $this->makeRequest(['pic_id' => $picA->id]);
        $attachment = $this->attachPdf($reqA);
        $itemId = $reqA->items()->first()?->id;

        // Melihat: boleh untuk semua role internal.
        $this->actingAs($picB)
            ->get(route('requests.source-pdf', $reqA))
            ->assertOk();
        $this->actingAs($picB)->get(route('requests.show', $reqA))->assertOk();
        $this->actingAs($picB)->get(route('requests.review', $reqA))->assertOk();

        // Mengubah: hanya PIC pemilik (atau admin).
        $this->actingAs($picB)
            ->patch(route('requests.header.update', $reqA), [
                'request_date' => now()->toDateString(),
                'customer_id'  => $this->customer()->id,
                'version'      => $reqA->version,
            ])
            ->assertForbidden();

        if ($itemId) {
            $this->actingAs($picB)
                ->patch(route('requests.items.update', [$reqA, $itemId]), ['quantity' => 99])
                ->assertForbidden();
        }

        $this->actingAs($picA)
            ->get(route('requests.source-pdf', $reqA))
            ->assertOk();

        $this->assertFalse(Storage::disk('public')->exists($attachment->file_path));
        $this->actingAs($picA)
            ->get('/storage/' . $attachment->file_path)
            ->assertStatus(403);
    }

    /** 2. Non-admin tidak bisa menetapkan PIC lain saat membuat request. */
    #[Test]
    public function non_admin_cannot_assign_other_pic(): void
    {
        $picA = $this->pic('pic.a@sillo.test', 'PIC A');
        $picB = $this->pic('pic.b@sillo.test', 'PIC B');

        $this->actingAs($picA)->post(route('requests.store'), [
            'customer_id'  => $this->customer()->id,
            'vessel_id'    => $this->vessel()->id,
            'request_date' => now()->toDateString(),
            'pic_id'       => $picB->id,
            'items'        => [[
                'item_id'  => Item::firstOrFail()->id,
                'quantity' => 1,
            ]],
        ])->assertRedirect();

        $created = RequestModel::latest('id')->firstOrFail();
        $this->assertSame($picA->id, $created->pic_id, 'pic_id harus tetap milik pembuat request.');
    }

    /** 3. Nomor duplikat per customer ditolak di level DB (unique index). */
    #[Test]
    public function duplicate_number_is_rejected_by_unique_index(): void
    {
        $number = 'PR/TEST/DUP/0001';
        $customer = $this->customer();
        $this->makeRequest(['request_number' => $number, 'customer_id' => $customer->id]);

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);

        $this->makeRequest(['request_number' => $number, 'customer_id' => $customer->id]);
    }

    /** 4. Confirm tanpa field opsional tidak 500. */
    #[Test]
    public function confirm_without_optional_fields_does_not_fail(): void
    {
        $target = $this->makeRequest(['request_number' => 'PR/TEST/OPT/0001']);

        $this->actingAs($this->admin())
            ->post(route('requests.confirm-extraction', $target), [
                'version' => 1,
                'header'  => [
                    'customer_id'  => $this->customer()->id,
                    'request_date' => now()->toDateString(),
                ],
                'items' => [[
                    'line_no'  => 1,
                    'name_raw' => 'Item tanpa spec',
                    'quantity' => 2,
                ]],
            ])
            ->assertRedirect();

        $this->assertSame('in_pricing', $target->fresh()->extraction_status);
    }

    /** 5. Dua simpan dengan versi sama: hanya satu yang berhasil. */
    #[Test]
    public function two_saves_with_same_version_only_one_wins(): void
    {
        $picA = $this->pic('pic.a@sillo.test', 'PIC A');
        $target = $this->makeRequest(['pic_id' => $picA->id]);

        $payload = ['version' => 1, 'ordered_by' => 'Tim A'];

        $this->actingAs($picA)
            ->patchJson(route('requests.header.update', $target), $payload)
            ->assertStatus(302);

        $this->actingAs($picA)
            ->patchJson(route('requests.header.update', $target), $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['version']);
    }

    /** 6. Preview spreadsheet dibatasi baris/kolom & warna disanitasi. */
    #[Test]
    public function spreadsheet_preview_is_bounded_and_sanitized(): void
    {
        $filter = new PreviewReadFilter(500, 30);

        $this->assertTrue($filter->readCell('A', 1));
        $this->assertTrue($filter->readCell('AD', 500));
        $this->assertFalse($filter->readCell('A', 501));
        $this->assertFalse($filter->readCell('AE', 1));

        $controller = app(\App\Http\Controllers\Procurement\RequestExtractionController::class);
        $method = new \ReflectionMethod($controller, 'safeCssColor');
        $method->setAccessible(true);

        $this->assertSame('#FF0000', $method->invoke($controller, 'FFFF0000'));
        $this->assertSame('#00FF00', $method->invoke($controller, '00FF00'));
        $this->assertNull($method->invoke($controller, 'red;background:url(javascript:alert(1))'));
        $this->assertNull($method->invoke($controller, '#FF0000'));
        $this->assertNull($method->invoke($controller, null));
    }

    /** 7. per_page dibatasi di semua daftar. */
    #[Test]
    public function per_page_is_clamped(): void
    {
        $user = $this->pic();

        $page = $this->actingAs($user)->get(route('requests.index', ['per_page' => 100000]));
        $page->assertOk();
        $props = $page->viewData('page')['props'];
        $this->assertSame(100, $props['items']['per_page']);

        $admin = $this->admin();
        foreach (['vessels.index', 'customers.index', 'units.index'] as $route) {
            $response = $this->actingAs($admin)->get(route($route, ['per_page' => 100000]));
            $response->assertOk();
            $data = $response->viewData('page')['props'];
            $key = explode('.', $route)[0];
            $this->assertSame(100, $data[$key]['per_page'], "per_page {$route} tidak dibatasi");
        }
    }

    /** 8. PIC lain memakai nomor/dokumen yang sama diblokir total. */
    #[Test]
    public function other_pic_cannot_reuse_same_number_or_file(): void
    {
        $picA = $this->pic();
        $picB = User::firstOrCreate(
            ['email' => 'pic.b@sillo.test'],
            ['name' => 'PIC B', 'password' => bcrypt('password')]
        );

        $service = app(ExtractionService::class);
        $path = $this->makePrPdf('PR/TEST/DUP/0001', 'PT TEST SEJAHTERA');

        $first = $service->processUploadedPdf($this->uploadedPdf($path), $picA);
        $this->assertSame('PR/TEST/DUP/0001', $first['request']->request_number);

        $requestsBefore = RequestModel::count();
        $attachmentsBefore = Attachment::count();

        try {
            $service->processUploadedPdf($this->uploadedPdf($path), $picB);
            $this->fail('Upload oleh PIC lain seharusnya diblokir.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
            $this->assertStringContainsString('PIC lain', $e->errors()['file'][0]);
        }

        $this->assertSame($requestsBefore, RequestModel::count(), 'Request baru tidak boleh dibuat saat diblokir.');
        $this->assertSame($attachmentsBefore, Attachment::count(), 'Attachment yang diblokir harus dibersihkan.');
    }

    /** 9. PIC yang sama boleh unggah ulang nomor yang sama → auto suffix. */
    #[Test]
    public function same_pic_reupload_gets_suffix(): void
    {
        $pic = $this->pic();
        $service = app(ExtractionService::class);
        $path = $this->makePrPdf('PR/TEST/DUP/0002', 'PT TEST SEJAHTERA');

        $first = $service->processUploadedPdf($this->uploadedPdf($path), $pic);
        $second = $service->processUploadedPdf($this->uploadedPdf($path), $pic);

        $this->assertSame('PR/TEST/DUP/0002', $first['request']->request_number);
        $this->assertSame('PR/TEST/DUP/0002-1', $second['request']->request_number);
        $this->assertSame($pic->id, $second['request']->pic_id);
    }

    /** 9b. manajemen-purchasing & super-admin boleh unggah nomor/dokumen milik PIC lain dengan peringatan di preview. */
    #[Test]
    public function management_and_super_admin_can_upload_duplicate_number_with_owner_warning(): void
    {
        $picA = $this->pic('pic.owner@sillo.test', 'PIC Pemilik');
        $manager = User::firstOrCreate(
            ['email' => 'manager.dup@sillo.test'],
            ['name' => 'Manajer Purchasing', 'password' => bcrypt('password')]
        );
        $manager->syncRoles(['manajemen-purchasing']);
        $superAdmin = $this->admin();

        $service = app(ExtractionService::class);
        $path = $this->makePrPdf('PR/TEST/DUP/0003', 'PT TEST SEJAHTERA');

        $first = $service->processUploadedPdf($this->uploadedPdf($path), $picA);
        $this->assertSame('PR/TEST/DUP/0003', $first['request']->request_number);

        $byManager = $service->processUploadedPdf($this->uploadedPdf($path), $manager);
        $this->assertSame($manager->id, $byManager['request']->pic_id);
        $this->assertStringContainsString('PIC Pemilik', (string) $byManager['request']->number_conflict_note);
        $this->assertStringContainsString('PR/TEST/DUP/0003', (string) $byManager['request']->number_conflict_note);

        $this->actingAs($manager)
            ->get(route('requests.review', $byManager['request']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Procurement/Requests/Review')
                ->where('extractedDuplicateOwner.request_number', 'PR/TEST/DUP/0003')
                ->where('extractedDuplicateOwner.pic_name', 'PIC Pemilik')
            );

        $byAdmin = $service->processUploadedPdf($this->uploadedPdf($path), $superAdmin);
        $this->assertSame($superAdmin->id, $byAdmin['request']->pic_id);
        $this->assertStringContainsString('PIC Pemilik', (string) $byAdmin['request']->number_conflict_note);
    }

    /** User tanpa role (mis. hasil registrasi publik) tidak boleh menyentuh master data/dokumen. */
    #[Test]
    public function roleless_user_cannot_reach_master_data_or_documents(): void
    {
        $roleless = User::create([
            'name' => 'Roleless',
            'email' => 'roleless@sillo.test',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
        ]);

        $request = $this->makeRequest();

        foreach ([
            '/customers', '/vendors', '/vessels', '/items', '/units', '/companies',
            '/quotations', '/tukar-fakturs', '/vendor-pos', '/customer-invoices',
            '/requests/master-data',
            '/print/request/' . $request->id,
        ] as $url) {
            $this->actingAs($roleless)->get($url)->assertForbidden();
        }

        $this->actingAs($roleless)->get('/requests')->assertForbidden();
    }

    /** Registrasi publik dimatikan pada ERP internal. */
    #[Test]
    public function public_registration_is_disabled(): void
    {
        $this->assertFalse(config('app.allow_registration'));
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'X', 'email' => 'x@sillo.test',
            'password' => 'password', 'password_confirmation' => 'password',
        ])->assertNotFound();
    }

    /** /dev-login tanpa token tidak boleh membuat sesi admin. */
    #[Test]
    public function dev_login_requires_configured_token(): void
    {
        $this->get('/dev-login')->assertNotFound();
        $this->get('/dev-login?token=wrong')->assertNotFound();
        $this->assertGuest();
    }

    private function makePrPdf(string $number, string $customer): string
    {
        $html = '<h2>PURCHASE REQUISITION</h2>'
            . '<p>No. PR : ' . $number . '</p>'
            . '<p>Customer : ' . $customer . '</p>'
            . '<table border="1" cellspacing="0" cellpadding="4" width="100%">'
            . '<tr><th>No</th><th>Description</th><th>Qty</th><th>Unit</th></tr>'
            . '<tr><td>1</td><td>Test Item Alpha</td><td>5</td><td>PCS</td></tr>'
            . '</table>';

        $dir = storage_path('app/private/testing');
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $path = $dir . '/' . Str::slug(str_replace('/', '-', $number)) . '.pdf';
        file_put_contents($path, Pdf::loadHTML($html)->output());

        return $path;
    }

    private function uploadedPdf(string $path): UploadedFile
    {
        return new UploadedFile($path, basename($path), 'application/pdf', null, true);
    }
}
