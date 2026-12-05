<?php
namespace App\Exports;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class JurnalPendapatanExport implements
    FromQuery,
    WithHeadings,
    WithMapping,
    WithStyles,
    WithColumnFormatting,
    ShouldAutoSize
{
    protected $from;
    protected $to;
    protected $entitas_id;

    public function __construct($from, $to, $entitas_id = null)
    {
        $this->from = $from;
        $this->to = $to;
        $this->entitas_id = $entitas_id;
    }

    public function query()
    {
            return DB::table('jurnal_header as j')
            ->leftJoin('m_entitas as e', 'j.entitas_id', '=', 'e.id')
            ->leftJoin('m_partner as p', 'j.partner_id', '=', 'p.id')
            ->leftJoin('m_cabang as c', 'j.cabang_id', '=', 'c.id') // join cabang
            ->select(
                'j.id',
                'j.no_resi',
                'j.is_multi_cabang',
                'j.kode_jurnal',
                'j.jenis',
                'j.tanggal',
                'j.keterangan',
                'j.no_invoice',
                'e.nama as entitas',
                'p.nama as partner',
                'c.nama as cabang',       // ambil nama cabang
                'j.total_debit',
                'j.total_kredit',
                'j.status'
            )
            ->where('j.jenis', "JP")
            ->where('j.status', 'posted')
            ->whereBetween('j.tanggal', [
                $this->from,
                $this->to
            ])
            ->when($this->entitas_id != 'all', function ($query) {
                $query->where('j.entitas_id', $this->entitas_id);
            })
            ->orderByRaw("CASE WHEN j.status = 'draft' THEN 0 ELSE 1 END")
            ->orderByDesc('j.tanggal');
    }

    public function headings(): array
    {
        return [
            'Kode Jurnal',
            'Nomor Invoice',
            'Tanggal',
            'Entitas',
            'Partner',
            'Cabang',
            'Resi Pengiriman',
            'Keterangan',
            'Status',
            'Total',
        ];
    }

    public function map($row): array
    {
        return [
            $row->kode_jurnal,
            $row->no_invoice,
            $row->tanggal,
            $row->entitas,
            $row->partner,
            $row->cabang,
            $row->no_resi,
            $row->keterangan,
            $row->status,
            $row->total_kredit,
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => [
                'font' => [
                    'bold' => true,
                ],
                'fill' => [
                    'fillType' => 'solid',
                    'startColor' => [
                        'rgb' => 'D9E2F3'
                    ]
                ]
            ]
        ];
    }

    public function columnFormats(): array
    {
        return [
            'A' => '@',
            'B' => '@',
        ];
    }
}