<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Request as RequestModel;
use App\Models\RequestItem;
use App\Models\RequestItemRemark;
use App\Models\RequestRemarkColumn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RequestRemarkColumnController extends Controller
{
    public function store(Request $request, RequestModel $procurementRequest)
    {
        $this->authorize('update', $procurementRequest);
        $this->assertEditable($procurementRequest);

        $v = $request->validate([
            'label'       => 'nullable|string|max:128',
            'column_name' => 'nullable|string|max:128',
            'print_on_quotation' => 'boolean',
            'version'     => 'required|integer',
        ]);

        $label = $v['label'] ?? $v['column_name'] ?? null;
        if (empty($label)) {
            $label = 'Remark / Deskripsi';
        }

        $this->assertVersion($procurementRequest, (int) $v['version']);

        $column = DB::transaction(function () use ($procurementRequest, $label, $v) {
            // Lock baris request supaya dua penambahan bersamaan tidak mendapat
            // posisi & versi yang sama (dua baris bertumpuk di posisi identik).
            $locked = RequestModel::whereKey($procurementRequest->id)->lockForUpdate()->firstOrFail();

            if ((int) $locked->version !== (int) $v['version']) {
                throw ValidationException::withMessages([
                    'version' => 'Data sudah diperbarui pengguna lain. Muat ulang halaman.',
                ]);
            }

            $nextPos = (int) $locked->remarkColumns()->max('position') + 1;

            $created = $locked->remarkColumns()->create([
                'label'              => $label,
                'position'           => $nextPos,
                'print_on_quotation' => (bool) ($v['print_on_quotation'] ?? true),
            ]);

            $locked->version = $locked->version + 1;
            $locked->save();
            $procurementRequest->setRawAttributes($locked->getAttributes(), true);

            return $created;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'version' => (int) $procurementRequest->version,
                'column' => $column->only(['id', 'label', 'position', 'print_on_quotation']),
            ]);
        }

        return back()->with('success', "Kolom '{$column->label}' ditambahkan.");
    }

    public function destroy(Request $request, RequestModel $procurementRequest, RequestRemarkColumn $column)
    {
        $this->authorize('update', $procurementRequest);
        $this->assertEditable($procurementRequest);
        abort_unless($column->request_id === $procurementRequest->id, 404);

        $v = $request->validate(['version' => 'required|integer']);

        $name = DB::transaction(function () use ($procurementRequest, $column, $v) {
            $locked = RequestModel::whereKey($procurementRequest->id)->lockForUpdate()->firstOrFail();

            if ((int) $locked->version !== (int) $v['version']) {
                throw ValidationException::withMessages([
                    'version' => 'Data sudah diperbarui pengguna lain. Muat ulang halaman.',
                ]);
            }

            // Hapus remark item yang merujuk kolom ini (orphan removal).
            RequestItemRemark::where('column_id', $column->id)->delete();

            $label = $column->label;
            $column->delete();

            $locked->version = $locked->version + 1;
            $locked->save();
            $procurementRequest->setRawAttributes($locked->getAttributes(), true);

            return $label;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'version' => (int) $procurementRequest->version,
                'id' => $column->id,
            ]);
        }

        return back()->with('success', "Kolom '{$name}' dihapus.");
    }

    public function update(Request $request, RequestModel $procurementRequest, RequestRemarkColumn $column)
    {
        $this->authorize('update', $procurementRequest);
        // Hanya flag print_on_quotation yang boleh diubah pada status non-editable
        // (draft, needs_review, in_pricing, returned). Untuk label tetap pakai lock.
        $onlyPrintFlag = $request->has('print_on_quotation') && !$request->has('label');
        if (!$onlyPrintFlag) {
            $this->assertEditable($procurementRequest);
        }
        abort_unless($column->request_id === $procurementRequest->id, 404);

        $v = $request->validate([
            'label'               => 'sometimes|string|max:128',
            'print_on_quotation'  => 'sometimes|boolean',
            'version'             => 'required|integer',
        ]);

        $label = DB::transaction(function () use ($request, $procurementRequest, $column, $v) {
            $locked = RequestModel::whereKey($procurementRequest->id)->lockForUpdate()->firstOrFail();

            if ((int) $locked->version !== (int) $v['version']) {
                throw ValidationException::withMessages([
                    'version' => 'Data sudah diperbarui pengguna lain. Muat ulang halaman.',
                ]);
            }

            $data = [];
            if ($request->has('label')) {
                $data['label'] = $v['label'];
            }
            if ($request->has('print_on_quotation')) {
                $data['print_on_quotation'] = (bool) ($v['print_on_quotation'] ?? true);
            }

            if ($data) {
                $column->update($data);
            }

            $locked->version = $locked->version + 1;
            $locked->save();
            $procurementRequest->setRawAttributes($locked->getAttributes(), true);

            return $column->label;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'version' => (int) $procurementRequest->version,
                'column' => $column->only(['id', 'label', 'position', 'print_on_quotation']),
            ]);
        }

        return back()->with('success', "Kolom '{$label}' diperbarui.");
    }

    public function updateItemRemark(Request $request, RequestModel $procurementRequest, RequestItem $item)
    {
        $this->authorize('update', $procurementRequest);
        // Sama seperti toggle kolom: flag cetak boleh diubah pada status non-editable,
        // karena hanya memengaruhi tampilan penawaran (bukan isi dokumen).
        $onlyPrintFlag = $request->has('print_on_quotation') && !$request->has('value');
        if (!$onlyPrintFlag) {
            $this->assertEditable($procurementRequest);
        }
        abort_unless($item->request_id === $procurementRequest->id, 404);

        $v = $request->validate([
            'column_id'          => 'nullable|integer',
            'value'              => 'nullable|string|max:500',
            'print_on_quotation' => 'sometimes|boolean',
        ]);

        $column = null;

        if (!empty($v['column_id'])) {
            // Kolom yang dikirim klien WAJIB milik request ini. Dulu kolom asing
            // / kolom yang baru dihapus diam-diam dialihkan ke kolom pertama,
            // sehingga teks tersimpan di baris yang salah.
            $column = RequestRemarkColumn::where('id', $v['column_id'])
                ->where('request_id', $procurementRequest->id)
                ->first();

            if (!$column) {
                throw ValidationException::withMessages([
                    'column_id' => 'Baris remark sudah tidak ada. Muat ulang halaman.',
                ]);
            }
        } else {
            // Tanpa column_id: pakai baris pertama (posisi terkecil) sebagai default.
            $column = $procurementRequest->remarkColumns()->first();

            if (!$column) {
                $column = $procurementRequest->remarkColumns()->create([
                    'label'              => 'Remark / Deskripsi',
                    'position'           => 1,
                    'print_on_quotation' => true,
                ]);
            }
        }

        // Remarks are idempotent leaf values; no optimistic lock needed.
        // Kirim hanya print_on_quotation (tanpa value) harus TIDAK mengosongkan teks.
        $payload = [];
        if ($request->has('value')) {
            $payload['value'] = $v['value'] ?? null;
        }
        if ($request->has('print_on_quotation')) {
            $payload['print_on_quotation'] = (bool) $v['print_on_quotation'];
        }

        $remark = $item->remarks()->firstOrNew(['column_id' => $column->id]);
        $remark->fill($payload + ['request_item_id' => $item->id]);
        $remark->save();

        if ($request->expectsJson()) {
            return response()->json([
                'ok'                 => true,
                'column_id'          => $column->id,
                'value'              => $remark->value,
                'print_on_quotation' => (bool) $remark->print_on_quotation,
            ]);
        }

        return back()->with('success', 'Catatan item diperbarui.');
    }

    private function assertEditable(RequestModel $request): void
    {
        $user = auth()->user();
        // Super-admin: akses penuh tanpa batasan status.
        if ($user && $user->hasRole('super-admin')) {
            return;
        }
        $isManagement = $user && $user->hasAnyRole(['admin-procurement', 'manajemen-purchasing']);
        if (!$isManagement && in_array($request->extraction_status, ['submitted', 'approved', 'sent', 'complete', 'cancelled'], true)) {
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