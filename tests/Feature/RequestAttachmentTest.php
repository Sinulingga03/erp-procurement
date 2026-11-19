<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Request as RequestModel;
use App\Models\User;
use App\Models\Vessel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RequestAttachmentTest extends TestCase
{
    private function makeUser(string $role, string $email): User
    {
        $user = User::firstOrCreate(['email' => $email], [
            'name' => 'Test ' . $role,
            'password' => bcrypt('password'),
        ]);
        $user->syncRoles([$role]);

        return $user;
    }

    private function makeRequest(User $pic, string $suffix): RequestModel
    {
        return RequestModel::create([
            'request_number' => 'PR/ATT/' . $suffix,
            'customer_id' => Customer::where('code', 'CUST-SEED-01')->firstOrFail()->id,
            'vessel_id' => Vessel::where('code', 'VES-SEED-01')->firstOrFail()->id,
            'pic_id' => $pic->id,
            'request_date' => now()->toDateString(),
            'status' => 'draft',
            'extraction_status' => 'in_pricing',
            'version' => 1,
        ]);
    }

    #[Test]
    public function request_owner_can_upload_and_download_private_attachments(): void
    {
        Storage::fake('local');
        $owner = $this->makeUser('pic-purchasing', 'request.attach.owner@sillo.test');
        $request = $this->makeRequest($owner, (string) random_int(10000, 99999));

        $response = $this->actingAs($owner)->post(route('requests.attachments.store', $request), [
            'files' => [UploadedFile::fake()->create('quotation.pdf', 12, 'application/pdf')],
        ]);
        $response->assertRedirect();

        $attachment = Attachment::where('attachable_type', RequestModel::class)
            ->where('attachable_id', $request->id)
            ->where('kind', 'user_attachment')
            ->firstOrFail();

        $this->assertTrue($attachment->is_private);
        Storage::disk('local')->assertExists($attachment->file_path);

        $this->actingAs($owner)
            ->get(route('requests.attachments.show', [$request, $attachment]))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    #[Test]
    public function unsupported_file_type_is_rejected(): void
    {
        Storage::fake('local');
        $owner = $this->makeUser('pic-purchasing', 'request.attach.invalid@sillo.test');
        $request = $this->makeRequest($owner, (string) random_int(10000, 99999));

        $this->actingAs($owner)
            ->from('/requests/' . $request->id)
            ->post(route('requests.attachments.store', $request), [
                'files' => [UploadedFile::fake()->create('script.php', 2, 'text/x-php')],
            ])
            ->assertSessionHasErrors('files.0');

        $this->assertDatabaseMissing('attachments', [
            'attachable_type' => RequestModel::class,
            'attachable_id' => $request->id,
            'kind' => 'user_attachment',
        ]);
    }

    #[Test]
    public function attachment_cannot_be_downloaded_through_another_request(): void
    {
        Storage::fake('local');
        $owner = $this->makeUser('pic-purchasing', 'request.attach.cross@sillo.test');
        $request = $this->makeRequest($owner, (string) random_int(10000, 99999));
        $otherRequest = $this->makeRequest($owner, (string) random_int(10000, 99999));
        $attachment = $request->attachments()->create([
            'file_name' => 'private.pdf',
            'file_path' => 'request-attachments/' . $request->id . '/private.pdf',
            'file_type' => 'pdf',
            'kind' => 'user_attachment',
            'original_name' => 'private.pdf',
            'mime' => 'application/pdf',
            'size' => 4,
            'sha256' => hash('sha256', 'test'),
            'is_private' => true,
            'uploaded_by' => $owner->id,
        ]);
        Storage::disk('local')->put($attachment->file_path, 'test');

        $this->actingAs($owner)
            ->get(route('requests.attachments.show', [$otherRequest, $attachment]))
            ->assertNotFound();
    }
}
