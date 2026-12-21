<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\PriceOption;
use App\Models\Request as RequestModel;
use App\Models\RequestItem;
use App\Models\Vendor;
use App\Services\AuditLogger;
use App\Services\VendorAutoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PriceOptionController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly VendorAutoService $vendorAutoService
    ) {}

    public function store(Request $request, RequestModel $procurementRequest, RequestItem $item)
    {
        $this->authorize('update', $procurementRequest);
        $this->assertEditable($procurementRequest);
        abort_unless($item->request_id === $procurementRequest->id, 404);

        if ($item->item_id === null) {
            throw ValidationException::withMessages([
                'item_id' => 'Item belum di-map ke master. Silakan link item terlebih dahulu sebelum input harga.',
            ]);
        }

        $v = $request->validate([
            'kind' => 'nullable|in:vendor,stock,other',
            'label' => 'nullable|string|max:128',
            'vendor_id' => 'nullable|exists:vendors,id',
            'brand' => 'nullable|string|max:128',
            'availability' => 'nullable|string|in:ready,indent',
            'lead_time_days' => 'nullable|integer|min:0|max:3650',
            'lead_time_unit' => 'nullable|string|in:hari,minggu,bulan',
            'cost_price' => 'required|numeric|min:0',
            'currency_code' => 'nullable|string|exists:currencies,code',
            'exchange_rate' => 'nullable|numeric|gt:0',
            'foreign_price' => 'nullable|numeric|min:0',
            'price_includes_tax' => 'boolean',
            'tax_rate_id' => 'nullable|exists:tax_rates,id',
            'discount_pct' => 'nullable|numeric|min:0|max:100',
            'is_selected' => 'boolean',
            'note' => 'nullable|string|max:500',
            'version' => 'required|integer',
        ]);

        $oldSelected = null;
        $createdOption = null;
        DB::transaction(function () use ($procurementRequest, $item, $v, &$createdOption, &$oldSelected) {
            $locked = RequestModel::whereKey($procurementRequest->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->version !== (int) $v['version']) {
                throw ValidationException::withMessages(['version' => 'Data sudah diperbarui pengguna lain. Muat ulang halaman.']);
            }
            $oldSelected = $item->priceOptions()->where('is_selected', true)->first();
            $isSelected = (bool) ($v['is_selected'] ?? false);

            if ($isSelected) {
                $item->priceOptions()->update(['is_selected' => false]);
            }

            // If it's the very first option and is_selected wasn't explicitly false, make it selected
            if (! $isSelected && $item->priceOptions()->count() === 0) {
                $isSelected = true;
            }

            $kind = $v['kind'] ?? 'vendor';
            $vendorId = $v['vendor_id'] ?? null;
            $label = trim((string) ($v['label'] ?? ''));

            if ($kind === 'vendor') {
                if (! $vendorId && $label !== '' && $label !== 'Harga manual') {
                    $resolvedVendor = $this->vendorAutoService->resolveOrCreate($label);
                    $vendorId = $resolvedVendor->id;
                    $label = $resolvedVendor->name;
                } elseif ($vendorId && $label === '') {
                    $label = (string) (Vendor::whereKey($vendorId)->value('name') ?? '');
                }
            }

            $currencyCode = strtoupper((string) ($v['currency_code'] ?? 'IDR'));
            $exchangeRate = $currencyCode === 'IDR' ? 1.0 : (float) ($v['exchange_rate'] ?? 0);
            if ($currencyCode !== 'IDR' && $exchangeRate <= 0) {
                throw ValidationException::withMessages(['exchange_rate' => 'Kurs wajib lebih besar dari 0 untuk mata uang asing.']);
            }
            $foreignPrice = $currencyCode === 'IDR'
                ? null
                : (float) ($v['foreign_price'] ?? $v['cost_price']);
            $idrCostPrice = $currencyCode === 'IDR'
                ? (float) $v['cost_price']
                : round($foreignPrice * $exchangeRate, 2);

            $createdOption = $item->priceOptions()->create([
                'kind' => $kind,
                'label' => $label !== '' ? $label : 'Harga manual',
                'vendor_id' => $vendorId,
                'brand' => $v['brand'] ?? null,
                'availability' => $v['availability'] ?? null,
                'lead_time_days' => ($v['availability'] ?? null) === 'indent' ? ($v['lead_time_days'] ?? null) : null,
                'lead_time_unit' => ($v['availability'] ?? null) === 'indent' ? ($v['lead_time_unit'] ?? 'hari') : 'hari',
                'cost_price' => $idrCostPrice,
                'currency_code' => $currencyCode,
                'exchange_rate' => $exchangeRate,
                'foreign_price' => $foreignPrice,
                'price_includes_tax' => (bool) ($v['price_includes_tax'] ?? false),
                'tax_rate_id' => $v['tax_rate_id'] ?? null,
                'discount_pct' => $v['discount_pct'] ?? 0,
                'is_selected' => $isSelected,
                'note' => $v['note'] ?? null,
                'source' => 'manual',
            ]);

            $locked->version = $locked->version + 1;
            $locked->save();
            $procurementRequest->setRawAttributes($locked->getAttributes(), true);
        });

        $this->auditLogger->record(
            'price_option.created', $procurementRequest, $createdOption,
            ['previous_selected_id' => $oldSelected?->id],
            $createdOption?->only(['request_item_id', 'kind', 'label', 'vendor_id', 'cost_price', 'is_selected']), null
        );

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'version' => (int) $procurementRequest->version, 'option' => $createdOption?->load('vendor:id,name')]);
        }

        return back()->with('success', 'Opsi harga ditambahkan.');
    }

    public function select(Request $request, RequestModel $procurementRequest, PriceOption $option)
    {
        $this->authorize('update', $procurementRequest);
        $this->assertEditable($procurementRequest);

        $item = $option->requestItem;
        abort_unless($item && $item->request_id === $procurementRequest->id, 404);

        $v = $request->validate(['version' => 'required|integer']);

        $oldSelected = null;
        DB::transaction(function () use ($procurementRequest, $item, $option, $v, &$oldSelected) {
            $locked = RequestModel::whereKey($procurementRequest->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->version !== (int) $v['version']) {
                throw ValidationException::withMessages(['version' => 'Data sudah diperbarui pengguna lain. Muat ulang halaman.']);
            }
            $oldSelected = $item->priceOptions()->where('is_selected', true)->first();
            $item->priceOptions()->update(['is_selected' => false]);
            $option->update(['is_selected' => true]);

            $locked->version = $locked->version + 1;
            $locked->save();
            $procurementRequest->setRawAttributes($locked->getAttributes(), true);
        });

        $this->auditLogger->record(
            'price_option.selected', $procurementRequest, $option,
            ['selected_id' => $oldSelected?->id], ['selected_id' => $option->id], null
        );

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'version' => (int) $procurementRequest->version]);
        }

        return back()->with('success', 'Opsi harga dipilih.');
    }

    public function update(Request $request, RequestModel $procurementRequest, PriceOption $option)
    {
        $this->authorize('update', $procurementRequest);
        $this->assertEditable($procurementRequest);

        $item = $option->requestItem;
        abort_unless($item && $item->request_id === $procurementRequest->id, 404);
        if ($item->item_id === null) {
            throw ValidationException::withMessages([
                'item_id' => 'Item belum di-map ke master. Silakan link item terlebih dahulu sebelum mengubah harga.',
            ]);
        }

        $v = $request->validate([
            'kind' => 'sometimes|in:vendor,stock,other',
            'label' => 'sometimes|nullable|string|max:128',
            'vendor_id' => 'sometimes|nullable|exists:vendors,id',
            'brand' => 'sometimes|nullable|string|max:128',
            'availability' => 'sometimes|nullable|string|in:ready,indent',
            'lead_time_days' => 'sometimes|nullable|integer|min:0|max:3650',
            'lead_time_unit' => 'sometimes|nullable|string|in:hari,minggu,bulan',
            'cost_price' => 'sometimes|required|numeric|min:0',
            'currency_code' => 'sometimes|nullable|string|exists:currencies,code',
            'exchange_rate' => 'sometimes|nullable|numeric|gt:0',
            'foreign_price' => 'sometimes|nullable|numeric|min:0',
            'price_includes_tax' => 'sometimes|boolean',
            'tax_rate_id' => 'sometimes|nullable|exists:tax_rates,id',
            'discount_pct' => 'sometimes|nullable|numeric|min:0|max:100',
            'note' => 'sometimes|nullable|string|max:500',
            'version' => 'required|integer',
        ]);

        $version = (int) $v['version'];
        unset($v['version']);
        $old = $option->only(['kind', 'label', 'vendor_id', 'brand', 'availability', 'lead_time_days', 'lead_time_unit', 'cost_price', 'currency_code', 'exchange_rate', 'foreign_price', 'price_includes_tax', 'tax_rate_id', 'discount_pct', 'note']);

        DB::transaction(function () use ($procurementRequest, $option, &$v, $version) {
            $locked = RequestModel::whereKey($procurementRequest->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->version !== $version) {
                throw ValidationException::withMessages(['version' => 'Data sudah diperbarui pengguna lain. Muat ulang halaman.']);
            }

            $effectiveKind = $v['kind'] ?? $option->kind;
            if ($effectiveKind !== 'vendor') {
                $v['vendor_id'] = null;
            } elseif (array_key_exists('vendor_id', $v) && empty($v['vendor_id'])) {
                $rawLabel = trim((string) ($v['label'] ?? ''));
                if ($rawLabel !== '' && $rawLabel !== 'Harga manual') {
                    $resolvedVendor = $this->vendorAutoService->resolveOrCreate($rawLabel);
                    $v['vendor_id'] = $resolvedVendor->id;
                    $v['label'] = $resolvedVendor->name;
                }
            }

            if (array_key_exists('label', $v)) {
                $trimmedLabel = trim((string) ($v['label'] ?? ''));
                $v['label'] = $trimmedLabel !== '' ? $trimmedLabel : 'Harga manual';
            }

            $effectiveAvailability = $v['availability'] ?? $option->availability;
            if ($effectiveAvailability !== 'indent') {
                $v['lead_time_days'] = null;
                $v['lead_time_unit'] = 'hari';
            }

            if (array_key_exists('discount_pct', $v) && $v['discount_pct'] === null) {
                $v['discount_pct'] = 0;
            }

            $hasCurrencyInput = array_key_exists('currency_code', $v)
                || array_key_exists('exchange_rate', $v)
                || array_key_exists('foreign_price', $v)
                || array_key_exists('cost_price', $v);

            if ($hasCurrencyInput) {
                $currencyCode = strtoupper((string) ($v['currency_code'] ?? $option->currency_code ?? 'IDR'));
                $v['currency_code'] = $currencyCode;
                if ($currencyCode === 'IDR') {
                    $v['exchange_rate'] = 1.0;
                    $v['foreign_price'] = null;
                } else {
                    $rate = (float) ($v['exchange_rate'] ?? $option->exchange_rate ?? 0);
                    if ($rate <= 0) {
                        throw ValidationException::withMessages(['exchange_rate' => 'Kurs wajib lebih besar dari 0 untuk mata uang asing.']);
                    }
                    $foreignPrice = (float) ($v['foreign_price'] ?? $v['cost_price'] ?? $option->foreign_price ?? 0);
                    $v['exchange_rate'] = $rate;
                    $v['foreign_price'] = $foreignPrice;
                    $v['cost_price'] = round($foreignPrice * $rate, 2);
                }
            }

            $option->update($v);

            $locked->version = $locked->version + 1;
            $locked->save();
            $procurementRequest->setRawAttributes($locked->getAttributes(), true);
        });

        $this->auditLogger->record(
            'price_option.updated', $procurementRequest, $option,
            $old,
            $option->fresh()->only(['kind', 'label', 'vendor_id', 'brand', 'availability', 'lead_time_days', 'lead_time_unit', 'cost_price', 'currency_code', 'exchange_rate', 'foreign_price', 'price_includes_tax', 'tax_rate_id', 'discount_pct', 'note']),
            null
        );

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'version' => (int) $procurementRequest->version,
                'option' => $option->fresh('vendor:id,name'),
            ]);
        }

        return back()->with('success', 'Opsi harga diperbarui.');
    }

    public function destroy(Request $request, RequestModel $procurementRequest, PriceOption $option)
    {
        $this->authorize('update', $procurementRequest);
        $this->assertEditable($procurementRequest);

        $item = $option->requestItem;
        abort_unless($item && $item->request_id === $procurementRequest->id, 404);

        $v = $request->validate(['version' => 'required|integer']);

        $deletedValues = $option->only(['request_item_id', 'kind', 'label', 'vendor_id', 'cost_price', 'is_selected']);
        $wasSelected = false;
        DB::transaction(function () use ($procurementRequest, $item, $option, $v, &$wasSelected) {
            $locked = RequestModel::whereKey($procurementRequest->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->version !== (int) $v['version']) {
                throw ValidationException::withMessages(['version' => 'Data sudah diperbarui pengguna lain. Muat ulang halaman.']);
            }
            $wasSelected = $option->is_selected;
            $option->delete();

            if ($wasSelected) {
                $first = $item->priceOptions()->first();
                if ($first) {
                    $first->update(['is_selected' => true]);
                }
            }

            $locked->version = $locked->version + 1;
            $locked->save();
            $procurementRequest->setRawAttributes($locked->getAttributes(), true);
        });

        $this->auditLogger->record(
            'price_option.deleted', $procurementRequest, $option,
            $deletedValues, [], 'Dihapus melalui UI'
        );

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'version' => (int) $procurementRequest->version]);
        }

        return back()->with('success', 'Opsi harga dihapus.');
    }

    public function storeAttachment(Request $request, RequestModel $procurementRequest, PriceOption $option)
    {
        $this->authorize('update', $procurementRequest);
        $this->assertEditable($procurementRequest);
        $this->assertOptionBelongsToRequest($procurementRequest, $option);

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimes:pdf,xls,xlsx,jpg,jpeg'],
        ]);

        $file = $validated['file'];
        $disk = 'local';
        $dir = 'price-option-attachments/'.$procurementRequest->id.'/'.$option->id;

        // Satu opsi harga = satu lampiran: hapus lampiran lama beserta berkasnya.
        foreach ($option->attachments()->get() as $old) {
            Storage::disk($old->resolvedDisk() ?: $disk)->delete($old->file_path);
            $old->delete();
        }

        $path = $file->store($dir, $disk);

        $attachment = $option->attachments()->create([
            'file_name' => basename($path),
            'file_path' => $path,
            'file_type' => strtolower($file->getClientOriginalExtension()),
            'kind' => 'price_option_attachment',
            'original_name' => $file->getClientOriginalName(),
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
            'is_private' => true,
            'uploaded_by' => $request->user()->id,
        ]);

        $this->auditLogger->record(
            'price_option.attachment_uploaded', $procurementRequest, $option,
            [], ['attachment' => $attachment->only(['id', 'original_name', 'size', 'file_type'])], null
        );

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'attachment' => $this->attachmentPayload($procurementRequest, $option, $attachment),
            ]);
        }

        return back()->with('success', 'Lampiran opsi harga diunggah.');
    }

    public function destroyAttachment(Request $request, RequestModel $procurementRequest, PriceOption $option, Attachment $attachment)
    {
        $this->authorize('update', $procurementRequest);
        $this->assertEditable($procurementRequest);
        $this->assertOptionBelongsToRequest($procurementRequest, $option);
        $this->assertAttachmentBelongsToOption($option, $attachment);

        Storage::disk($attachment->resolvedDisk() ?: 'local')->delete($attachment->file_path);
        $attachment->delete();

        $this->auditLogger->record(
            'price_option.attachment_deleted', $procurementRequest, $option,
            ['attachment' => $attachment->only(['id', 'original_name'])], [], null
        );

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', 'Lampiran opsi harga dihapus.');
    }

    public function showAttachment(RequestModel $procurementRequest, PriceOption $option, Attachment $attachment)
    {
        $this->authorize('view', $procurementRequest);
        $this->assertOptionBelongsToRequest($procurementRequest, $option);
        $this->assertAttachmentBelongsToOption($option, $attachment);

        $path = $attachment->absolutePath();
        abort_unless($path && is_file($path), 404, 'File tidak ditemukan.');

        $safeName = preg_replace('/[^\pL\pN\-_. ]+/u', '_', (string) $attachment->original_name) ?: 'lampiran';
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        if (in_array($attachment->file_type, ['jpg', 'jpeg'], true)) {
            return response()->file($path, $headers + ['Content-Type' => $attachment->mime ?: 'image/jpeg']);
        }

        return response()->download($path, substr($safeName, 0, 150), $headers);
    }

    /** Payload ringkas untuk dikirim ke Vue / dipakai preview & cetak. */
    public function attachmentPayload(RequestModel $procurementRequest, PriceOption $option, Attachment $attachment): array
    {
        return [
            'id' => $attachment->id,
            'name' => $attachment->original_name,
            'extension' => strtolower((string) $attachment->file_type),
            'size' => (int) $attachment->size,
            'mime' => $attachment->mime,
            'is_image' => in_array(strtolower((string) $attachment->file_type), ['jpg', 'jpeg'], true),
            'url' => route('requests.price-options.attachments.show', [
                'procurementRequest' => $procurementRequest->id,
                'option' => $option->id,
                'attachment' => $attachment->id,
            ]),
            'delete_url' => route('requests.price-options.attachments.destroy', [
                'procurementRequest' => $procurementRequest->id,
                'option' => $option->id,
                'attachment' => $attachment->id,
            ]),
        ];
    }

    private function assertOptionBelongsToRequest(RequestModel $request, PriceOption $option): void
    {
        $item = $option->requestItem;
        abort_unless($item && (int) $item->request_id === (int) $request->id, 404);
    }

    private function assertAttachmentBelongsToOption(PriceOption $option, Attachment $attachment): void
    {
        abort_unless(
            $attachment->attachable_type === PriceOption::class
            && (int) $attachment->attachable_id === (int) $option->id
            && $attachment->kind === 'price_option_attachment',
            404
        );
    }

    private function assertEditable(RequestModel $request): void
    {
        $user = auth()->user();
        // Super-admin: akses penuh tanpa batasan status.
        if ($user && $user->hasRole('super-admin')) {
            return;
        }
        $isManagement = $user && $user->hasAnyRole(['admin-procurement', 'manajemen-purchasing']);
        if (! $isManagement && in_array($request->extraction_status, ['submitted', 'approved', 'sent', 'complete', 'cancelled'], true)) {
            throw ValidationException::withMessages([
                'status' => 'Request pada status ini tidak dapat diubah.',
            ]);
        }
    }

    private function assertVersion(RequestModel $request, int $clientVersion): void
    {
        if ($request->version !== $clientVersion) {
            throw ValidationException::withMessages([
                'version' => 'Data sudah diperbarui pengguna lain. Muat ulang halaman.',
            ]);
        }
    }
}
