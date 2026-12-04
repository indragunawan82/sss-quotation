<?php

namespace App\Services;

use App\Models\PartRequest;
use App\Models\RequestRevision;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ProcurementWorkbook
{
    private const COST = 'Rincian Harga Part';
    private const QUOTE = 'Penawaran IDR';

    public function sync(PartRequest $entry, GoogleService $google, bool $import = false, ?RequestRevision $archiving = null): void
    {
        $entry->load('items');
        $revision = $archiving ?? $entry->revisions()->reorder('number', 'desc')->firstOrFail();
        $base = $revision->directory().'/request.xlsx';
        if (! $entry->drive_file_id || ! Storage::exists($base) ||
            (! $import && ! $archiving && $revision->delivery->drive_status !== 'sent')) {
            $this->fail('Selesaikan arsip pengajuan ke Drive sebelum menyinkronkan penawaran.');
        }

        $temp = $revision->directory().'/quote-'.bin2hex(random_bytes(8)).'.xlsx';
        try {
            Storage::put($temp, $google->download($entry->drive_file_id));
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $reader->setLoadSheetsOnly(self::COST);
            $remote = in_array(self::COST, $reader->listWorksheetNames(Storage::path($temp)), true)
                ? $reader->load(Storage::path($temp))
                : null;
            $sheet = $remote?->getSheetByName(self::COST);
            $prices = [];
            $settings = ['quote_freight' => null, 'quote_tax_rate' => null];
            if ($sheet) {
                for ($row = 6; $row < 26; $row++) {
                    $id = $sheet->getCell('G'.$row)->getValue();
                    if ($id === null) {
                        continue;
                    }
                    if (! ctype_digit((string) $id) || array_key_exists($id, $prices)) {
                        $this->fail('Identitas baris pada Excel tidak valid.');
                    }
                    $prices[$id] = $this->number($sheet->getCell('D'.$row));
                }
                $settings['quote_freight'] = $this->number($sheet->getCell('D28'));
                $settings['quote_tax_rate'] = $this->number($sheet->getCell('D29'));
                if ((float) $settings['quote_tax_rate'] > 100) {
                    $this->fail('Tarif PPN pada Excel harus antara 0 dan 100 persen.');
                }
            }
            $remote?->disconnectWorksheets();
            if ($import) {
                if (! $sheet) {
                    $this->fail('Sheet Rincian Harga Part belum tersedia di Drive.');
                }
                \Illuminate\Support\Facades\DB::transaction(function () use ($entry, $prices, $settings) {
                    foreach ($entry->items as $item) {
                        $id = $item->quote_line_id ?? $item->id;
                        if (array_key_exists($id, $prices)) {
                            $item->update(['customer_unit_price' => $prices[$id]]);
                        }
                    }
                    $entry->update($settings + ['quote_price_hash' => $this->hash($prices, $settings)]);
                });

                return;
            }

            if ($sheet && $entry->quote_price_hash !== $this->hash($prices, $settings)) {
                $this->fail('Harga di Drive berubah. Impor harga dari Drive sebelum memublikasikan ulang.');
            }

            $book = IOFactory::load(Storage::path($base));
            $published = [];
            foreach ([self::COST, self::QUOTE] as $title) {
                $tab = $book->createSheet($title === self::COST ? 0 : null)->setTitle($title);
                $tab->mergeCells('A1:F1')->setCellValue('A1', 'SUMBER SUKMA SEJAHTERA | '.strtoupper($title));
                $tab->setCellValueExplicit('A2', $entry->reference.' | '.$entry->company, DataType::TYPE_STRING);
                $tab->fromArray(['No.', 'Nama Part', 'Qty', 'Harga Jual / Pcs (IDR)', 'Total (IDR)', 'Tipe / S.N.'], null, 'A5');
                foreach (['A' => 8, 'B' => 40, 'C' => 10, 'D' => 26, 'E' => 25, 'F' => 28] as $col => $width) {
                    $tab->getColumnDimension($col)->setWidth($width);
                }
                foreach ($entry->items as $index => $item) {
                    $row = $index + 6;
                    $tab->setCellValue('A'.$row, $index + 1);
                    $tab->setCellValueExplicit('B'.$row, $item->procurement_name ?? $item->unit_name, DataType::TYPE_STRING);
                    $tab->setCellValue('C'.$row, $item->procurement_qty ?? $item->qty);
                    $tab->setCellValueExplicit('F'.$row, $item->procurement_type ?? $item->unit_type, DataType::TYPE_STRING);
                    if ($title === self::COST) {
                        $price = $item->customer_unit_price;
                        $id = $item->quote_line_id ?? $item->id;
                        $published[$id] = $price === null ? null : number_format((float) $price, 2, '.', '');
                        $tab->setCellValue('G'.$row, $id);
                        if ($price !== null) {
                            $tab->setCellValue('D'.$row, (float) $price);
                        }
                    } else {
                        $source = "'".self::COST."'!D".$row;
                        $tab->setCellValue('D'.$row, '=IF(ISNUMBER('.$source.'),'.$source.',"")');
                    }
                    $tab->setCellValue('E'.$row, '=IF(ISNUMBER(D'.$row.'),C'.$row.'*D'.$row.',"")');
                }
                $last = 5 + $entry->items->count();
                $tab->setCellValue('B27', 'Subtotal')
                    ->setCellValue('E27', '=IF(COUNT(E6:E'.$last.')=ROWS(E6:E'.$last.'),SUM(E6:E'.$last.'),"")')
                    ->setCellValue('B28', 'Packing & Freight (IDR)')
                    ->setCellValue('B29', 'PPN (%)')
                    ->setCellValue('B30', 'Grand Total (IDR)')
                    ->setCellValue('E28', '=IF(ISNUMBER(D28),D28,"")')
                    ->setCellValue('E29', '=IF(ISNUMBER(E27),(E27+N(E28))*N(D29)/100,"")')
                    ->setCellValue('E30', '=IF(ISNUMBER(E27),SUM(E27:E29),"")');
                foreach ([28 => 'quote_freight', 29 => 'quote_tax_rate'] as $row => $field) {
                    if ($title === self::COST && $entry->$field !== null) {
                        $tab->setCellValue('D'.$row, (float) $entry->$field);
                    } elseif ($title === self::QUOTE) {
                        $source = "'".self::COST."'!D".$row;
                        $tab->setCellValue('D'.$row, '=IF(ISNUMBER('.$source.'),'.$source.',"")');
                    }
                }
                $tab->getStyle('A1:F1')->getFont()->setBold(true)->setSize(16);
                $tab->getStyle('A5:F5')->getFill()->setFillType('solid')->getStartColor()->setRGB('12284C');
                $tab->getStyle('A5:F5')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
                $tab->getStyle('D6:E30')->getNumberFormat()->setFormatCode('#,##0.00');
                $tab->getColumnDimension('G')->setVisible(false);
                $tab->freezePane('C6');
                $tab->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)
                    ->setFitToHeight(0)->setPrintArea('A1:F30');
            }
            $book->setActiveSheetIndex(0);
            (new Xlsx($book))->save(Storage::path($temp));
            $book->disconnectWorksheets();
            $google->replaceWorkbook($entry->drive_file_id, Storage::get($temp));
            foreach ($settings as $field => $value) {
                $settings[$field] = $entry->$field === null ? null : number_format((float) $entry->$field, 2, '.', '');
            }
            $entry->update(['quote_price_hash' => $this->hash($published, $settings)]);
        } finally {
            Storage::delete($temp);
        }
    }

    private function number(\PhpOffice\PhpSpreadsheet\Cell\Cell $cell): ?string
    {
        $value = $cell->getValue();
        if ($value === null) {
            return null;
        }
        if ($cell->getDataType() !== DataType::TYPE_NUMERIC || ! preg_match('/^\d{1,12}(\.\d{1,2})?$/', (string) $value)) {
            $this->fail('Harga, ongkir, dan PPN di Excel harus berupa angka, maksimal dua desimal.');
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function hash(array $prices, array $settings): string
    {
        ksort($prices);

        return hash('sha256', json_encode([$prices, $settings], JSON_THROW_ON_ERROR));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['procurement' => $message]);
    }
}
