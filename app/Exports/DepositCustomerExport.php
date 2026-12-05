<?php

namespace App\Exports;

use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DepositCustomerExport implements
    FromQuery,
    WithHeadings,
    WithMapping,
    WithStyles,
    WithColumnFormatting,
    ShouldAutoSize,
    WithEvents
{
    protected $entitasId;
    protected $customerId;
    protected $no = 0;

    public function __construct(
        $entitasId = null,
        $customerId = null
    ) {
        $this->entitasId = $entitasId;
        $this->customerId = $customerId;
    }

    public function query()
    {
        // Daftar akun deposito customer
        $akunDeposits = DB::table('m_akun_gl')
            ->where('kategori', 'deposito_customer')
            ->select('id');

        // Total deposito masuk
        $depositIn = DB::table('jurnal_detail as d')
            ->join('jurnal_header as h', 'h.id', '=', 'd.jurnal_id')
            ->join('m_akun_gl as a', 'a.id', '=', 'd.akun_id')
            ->join('m_entitas as e', 'e.id', '=', 'h.entitas_id')
            ->join('m_partner as p', 'p.id', '=', 'h.partner_id')
            ->select(
                'h.entitas_id',
                'h.partner_id',
                'd.akun_id',
                'a.no_akun',
                'a.nama as akun_nama',
                'e.nama as entitas_nama',
                'p.nama as customer_nama',
                DB::raw('SUM(d.kredit) as total_in')
            )
            ->whereIn('d.akun_id', $akunDeposits)
            ->where('h.status', 'posted')
            ->when(
                $this->entitasId && $this->entitasId != 'all',
                fn($q) => $q->where(
                    'h.entitas_id',
                    $this->entitasId
                )
            )
            ->when(
                $this->customerId && $this->customerId != 'all',
                fn($q) => $q->where(
                    'h.partner_id',
                    $this->customerId
                )
            )
            ->groupBy(
                'h.entitas_id',
                'h.partner_id',
                'd.akun_id',
                'a.no_akun',
                'a.nama',
                'e.nama',
                'p.nama'
            );

        // Total deposito terpakai
        $depositUsed = DB::table('pelunasan_deposit')
            ->select(
                'entitas_id',
                'partner_id',
                'akun_deposit_id as akun_id',
                DB::raw('SUM(jumlah) as total_used')
            )
            ->when(
                $this->entitasId && $this->entitasId != 'all',
                fn($q) => $q->where(
                    'entitas_id',
                    $this->entitasId
                )
            )
            ->when(
                $this->customerId && $this->customerId != 'all',
                fn($q) => $q->where(
                    'partner_id',
                    $this->customerId
                )
            )
            ->groupBy(
                'entitas_id',
                'partner_id',
                'akun_deposit_id'
            );

        // Gabungkan deposito masuk dan terpakai
        return DB::query()
            ->fromSub($depositIn, 'di')
            ->leftJoinSub($depositUsed, 'du', function ($join) {
                $join->on('di.entitas_id', '=', 'du.entitas_id')
                    ->on('di.partner_id', '=', 'du.partner_id')
                    ->on('di.akun_id', '=', 'du.akun_id');
            })
            ->select(
                'di.entitas_nama',
                'di.customer_nama',
                'di.no_akun',
                'di.akun_nama',
                'di.total_in',
                DB::raw(
                    'COALESCE(du.total_used, 0) as total_used'
                ),
                DB::raw(
                    '(di.total_in - COALESCE(du.total_used, 0)) as saldo'
                )
            )
            ->orderBy('di.entitas_nama')
            ->orderBy('di.customer_nama')
            ->orderBy('di.no_akun')
            ->orderBy('di.entitas_id')
            ->orderBy('di.partner_id')
            ->orderBy('di.akun_id');
    }

    // Header Excel
    public function headings(): array
    {
        return [
            'No',
            'Entitas',
            'Customer',
            'Akun Deposit',
            'Total Masuk',
            'Total Terpakai',
            'Saldo',
        ];
    }

    // Mapping data
    public function map($row): array
    {
        return [
            ++$this->no,
            $row->entitas_nama,
            $row->customer_nama,
            $row->no_akun . ' - ' . $row->akun_nama,
            (float) $row->total_in,
            (float) $row->total_used,
            (float) $row->saldo,
        ];
    }

    // Format angka Excel
    public function columnFormats(): array
    {
        return [
            'E' => '#,##0.00',
            'F' => '#,##0.00',
            'G' => '#,##0.00',
        ];
    }

    // Styling header
    public function styles(Worksheet $sheet)
    {
        return [
            1 => [
                'font' => [
                    'bold' => true,
                    'color' => [
                        'rgb' => 'FFFFFF'
                    ],
                ],
                'fill' => [
                    'fillType' => 'solid',
                    'startColor' => [
                        'rgb' => '198754'
                    ],
                ],
                'alignment' => [
                    'horizontal' => 'center',
                    'vertical' => 'center',
                ],
            ],
        ];
    }

    // Tambahkan total dan styling tabel
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {

                $sheet = $event->sheet->getDelegate();

                $lastRow = $sheet->getHighestRow();
                $totalRow = $lastRow + 1;

                // Total keseluruhan
                $sheet->mergeCells("A{$totalRow}:D{$totalRow}");
                $sheet->setCellValue("A{$totalRow}", 'TOTAL');

                foreach (['E', 'F', 'G'] as $column) {
                    $sheet->setCellValue(
                        "{$column}{$totalRow}",
                        $lastRow >= 2
                            ? "=SUM({$column}2:{$column}{$lastRow})"
                            : 0
                    );
                }

                // Styling total
                $sheet->getStyle("A{$totalRow}:G{$totalRow}")
                    ->applyFromArray([
                        'font' => [
                            'bold' => true,
                        ],
                        'fill' => [
                            'fillType' => 'solid',
                            'startColor' => [
                                'rgb' => 'D9EAD3'
                            ],
                        ],
                    ]);

                // Border tabel
                $sheet->getStyle("A1:G{$totalRow}")
                    ->applyFromArray([
                        'borders' => [
                            'allBorders' => [
                                'borderStyle' => 'thin',
                                'color' => [
                                    'rgb' => 'D0D0D0'
                                ],
                            ],
                        ],
                    ]);

                // Format angka
                $sheet->getStyle("E2:G{$totalRow}")
                    ->getNumberFormat()
                    ->setFormatCode('#,##0.00');

                // Posisi teks
                $sheet->getStyle("A1:A{$totalRow}")
                    ->getAlignment()
                    ->setHorizontal('center');

                $sheet->getStyle("A{$totalRow}")
                    ->getAlignment()
                    ->setHorizontal('center');

                // Tinggi header
                $sheet->getRowDimension(1)->setRowHeight(25);

                // Freeze header
                $sheet->freezePane('A2');

                // Filter Excel
                $sheet->setAutoFilter("A1:G{$lastRow}");

                // Warna saldo
                for ($i = 2; $i <= $lastRow; $i++) {

                    $saldo = $sheet->getCell("G{$i}")->getValue();

                    $sheet->getStyle("G{$i}")
                        ->getFont()
                        ->setBold(true)
                        ->getColor()
                        ->setRGB(
                            $saldo > 0 ? '198754' : 'DC3545'
                        );
                }
            },
        ];
    }
}