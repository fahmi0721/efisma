<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Exports\JurnalPendapatanExport;
use App\Exports\DepositCustomerExport;
use Maatwebsite\Excel\Facades\Excel;
use Validator;
class ExportJurnalController extends Controller
{
    public function index(Request $request, $jenis = null)
    {
        $rules = [
            'from' => 'required|date',
            'to'   => 'required|date|after_or_equal:from',
        ];

        $messages = [
            'from.required'     => 'Tanggal awal wajib diisi.',
            'from.date'         => 'Format tanggal awal tidak valid.',
            'to.required'       => 'Tanggal akhir wajib diisi.',
            'to.date'           => 'Format tanggal akhir tidak valid.',
            'to.after_or_equal' => 'Tanggal akhir tidak boleh lebih kecil dari tanggal awal.',        
        ];
        $validation = Validator::make($request->all(), $rules,$messages);
        if ($validation->fails()) {
            return response()->json([
                'status' => 'warning',
                'message' => $validation->errors()->first(),
            ], 422);
        }
        $from = $request->from;
        $to = $request->to;
        $entitas_id = "all";
        if ($request->entitas_scope) {
            $entitas_id = $request->entitas_scope;
            abort_if(empty($entitas_id), 403, 'Entitas tidak tersedia.');
        }elseif($request->filled('entitas_id')){
             $entitas_id = $request->entitas_id;
        }

        $filename = "Jurnal_Pendapatan_{$from}_{$to}.xlsx";
        return Excel::download(
            new JurnalPendapatanExport(
                $from,
                $to,
                $entitas_id
            ),
            $filename
        );
    }

    public function deposit(Request $request){
        $entitasId = $request->input('entitas_id') ?: null;
        $customerId = $request->input('partner_id') ?: null;

        // Pembatasan akses entitas
        if (auth()->user()->level == 'entitas') {
            $entitasId = $request->entitas_scope;
            abort_if(
                empty($entitasId) || $entitasId == 'all',
                403,
                'Entitas tidak tersedia.'
            );

        } elseif ($request->entitas_scope) {

            $entitasId = $request->entitas_scope;

        }

        $filename = 'Deposito_Customer_'
            . now()->format('Ymd_His')
            . '.xlsx';

        return Excel::download(
            new DepositCustomerExport(
                $entitasId,
                $customerId
            ),
            $filename
        );

    }

    


}
