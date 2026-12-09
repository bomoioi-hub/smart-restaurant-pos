<?php

namespace App\Services\Reports;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pembuat file Excel (.xlsx) sederhana: setiap bagian laporan menjadi satu sheet.
 * Nilai uang ditulis sebagai angka (bukan teks) dengan format ribuan agar bisa
 * langsung dijumlahkan di Excel.
 */
class SpreadsheetExporter
{
    private Spreadsheet $book;

    public function __construct(string $title)
    {
        $this->book = new Spreadsheet;
        $this->book->getProperties()->setCreator('SMART RESTAURANT POS')->setTitle($title);
        $this->book->removeSheetByIndex(0);
    }

    /**
     * @param  array<int, string>  $headers
     * @param  iterable<array<int, mixed>>  $rows
     * @param  array<int>  $moneyColumns  indeks kolom (0-based) berformat Rupiah
     * @param  array<int, string>  $preface  baris judul/keterangan di atas tabel
     */
    public function sheet(string $name, array $headers, iterable $rows, array $moneyColumns = [], array $preface = []): self
    {
        $sheet = new Worksheet($this->book, mb_substr($name, 0, 31));
        $this->book->addSheet($sheet);
        $r = 1;
        foreach ($preface as $line) {
            $sheet->setCellValue([1, $r++], $line);
        }
        if ($preface !== []) {
            $sheet->getStyle([1, 1])->getFont()->setBold(true)->setSize(13);
            $r++;
        }
        $headerRow = $r;
        foreach (array_values($headers) as $i => $h) {
            $sheet->setCellValue([$i + 1, $r], $h);
        }
        $sheet->getStyle([1, $r, count($headers), $r])->getFont()->setBold(true);
        $sheet->getStyle([1, $r, count($headers), $r])->getFill()->setFillType('solid')->getStartColor()->setRGB('E5E7EB');
        $r++;
        foreach ($rows as $row) {
            foreach (array_values($row) as $i => $value) {
                $sheet->setCellValueExplicit([$i + 1, $r], $value, is_int($value) || is_float($value)
                    ? DataType::TYPE_NUMERIC
                    : DataType::TYPE_STRING);
            }
            $r++;
        }
        foreach ($moneyColumns as $col) {
            if ($r - 1 > $headerRow) {
                $sheet->getStyle([$col + 1, $headerRow + 1, $col + 1, $r - 1])->getNumberFormat()->setFormatCode('#,##0;-#,##0');
            }
        }
        foreach (range(1, count($headers)) as $col) {
            $sheet->getColumnDimensionByColumn($col)->setAutoSize(true);
        }
        $sheet->freezePane([1, $headerRow + 1]);

        return $this;
    }

    public function download(string $filename): StreamedResponse
    {
        $this->book->setActiveSheetIndex(0);
        $writer = new Xlsx($this->book);

        return response()->streamDownload(fn () => $writer->save('php://output'), $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** Untuk pengujian: simpan ke file sementara. */
    public function saveTo(string $path): void
    {
        (new Xlsx($this->book))->save($path);
    }
}
