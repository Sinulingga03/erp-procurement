<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\PriceOption;
use App\Models\Request as RequestModel;
use App\Models\RequestItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PriceOptionController extends Controller
{
    public function __construct(private readonly \App\Services\AuditLogger $auditLogger) {}

    public function store(Request $request, RequestModel $procurementRequest, RequestItem $item)
    {
        $this->authorize('update', $procurementRequest);
        $this->assertEditable($procurementRequest);
        abort_unless($item->request_id === $procurementRequest->id, 404);

        $v = $request->validate([
            'kind'                => 'nullable|in:vendor,stock,other',
            'label'               => 'nullable|string|max:128',
            'vendor_id'           => 'nullable|exists:vendors,id',
            'brand'               => 'nullable|string|max:128',
            'cost_price'          => 'required|numeric|min:0',
            'price_includes_tax'  => 'boolean',
            'tax_rate_id'         => 'nullable|exists:tax_rates,id',
            'is_selected'         => 'boolean',
            'note'                => 'nullable|string|max:500',
            'version'             => 'required|integer',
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

            $createdOption = $item->priceOptions()->create([
                'kind'               => $v['kind'],
                'label'               => $v['label'] ?: 'Harga manual',
                'vendor_id'          => $v['vendor_id'] ?? null,
                'brand'              => $v['brand'] ?? null,
                'cost_price'         => $v['cost_price'],
                'price_includes_tax' => (bool) ($v['price_includes_tax'] ?? false),
                'tax_rate_id'        => $v['tax_rate_id'] ?? null,
                'is_selected'        => $isSelected,
                'note'              => $v['note'] ?? null,
                'source'             => 'manual',
            ]);

            $locked->version = $locked->version + 1;
            $locked->save();
            $procurementRequest->setRawAttributes($locked->getAttributes(), true);
        });

        $this->auditLogger->record(
            'price_option.created', $procurementRequest, $createdOption,
            ['previous_selected_id' => $oldSelected?->id],
            $createdOption?->only(['request_item_id','kind','label','vendor_id','cost_price','is_selected']), null
        );

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'version' => (int) $procurementRequest->version, 'option' => $createdOption]);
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

        $v = $request->validate([
            'label'               => 'sometimes|nullable|string|max:128',
            'vendor_id'           => 'sometimes|nullable|exists:vendors,id',
            'brand'               => 'sometimes|nullable|string|max:128',
            'cost_price'          => 'sometimes|required|numeric|min:0',
            'price_includes_tax'  => 'sometimes|boolean',
            'tax_rate_id'         => 'sometimes|nullable|exists:tax_rates,id',
            'note'                => 'sometimes|nullable|string|max:500',
            'version'             => 'required|integer',
        ]);

        $version = (int) $v['version'];
        unset($v['version']);
        $old = $option->only(['label','vendor_id','brand','cost_price','price_includes_tax','tax_rate_id','note']);

        DB::transaction(function () use ($procurementRequest, $option, $v, $version) {
            $locked = RequestModel::whereKey($procurementRequest->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->version !== $version) {
                throw ValidationException::withMessages(['version' => 'Data sudah diperbarui pengguna lain. Muat ulang halaman.']);
            }

            $option->update($v);

            $locked->version = $locked->version + 1;
            $locked->save();
            $procurementRequest->setRawAttributes($locked->getAttributes(), true);
        });

        $this->auditLogger->record(
            'price_option.updated', $procurementRequest, $option,
            $old,
            $option->fresh()->only(['label','vendor_id','brand','cost_price','price_includes_tax','tax_rate_id','note']),
            null
        );

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'version' => (int) $procurementRequest->version,
                'option' => $option->fresh(),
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

        $deletedValues = $option->only(['request_item_id','kind','label','vendor_id','cost_price','is_selected']);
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

    private function assertEditable(RequestModel $request): void
    {
        if (in_array($request->extraction_status, ['submitted', 'approved', 'sent', 'complete', 'cancelled'], true)) {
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