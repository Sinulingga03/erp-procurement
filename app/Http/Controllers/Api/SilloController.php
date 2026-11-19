<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SilloController extends Controller
{
    /**
     * Search DO & PO from trackingDO staging database (deliveryorder_dev)
     * Direct query on single denormalized delivery_orders table
     */
    public function search(Request $request)
    {
        $search = $request->query('q', '');

        if (strlen($search) < 2) {
            return response()->json([]);
        }

        $results = DB::connection('trackingdo')
            ->table('delivery_orders')
            ->whereNotNull('po_no')
            ->where(function ($query) use ($search) {
                $query->where('no_do', 'like', "%{$search}%")
                      ->orWhere('po_no', 'like', "%{$search}%")
                      ->orWhere('ship', 'like', "%{$search}%")
                      ->orWhere('company', 'like', "%{$search}%")
                      ->orWhere('pr_no', 'like', "%{$search}%");
            })
            ->select([
                'id',
                'no_do',
                'po_no',
                'pr_no',
                'ship as vessel_name',
                'company',
                'tip as company_code',
                'status',
                'item_name',
                'qty',
                'unit',
            ])
            ->limit(20)
            ->get();

        return response()->json($results->map(function ($row) {
            $doDisplay = $row->no_do ?: '(Belum ada DO)';
            return [
                'id' => $row->id,
                'do_number' => $row->no_do,
                'po_number' => $row->po_no,
                'pr_number' => $row->pr_no,
                'vessel_name' => $row->vessel_name,
                'company' => $row->company,
                'company_code' => $row->company_code,
                'status' => $row->status,
                'item_name' => $row->item_name,
                'qty' => $row->qty,
                'unit' => $row->unit,
                'display' => "PO: {$row->po_no} | DO: {$doDisplay} | Kapal: {$row->vessel_name}",
            ];
        }));
    }
}