<?php

namespace App\Services;

use App\Models\RequestRevision;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Symfony\Component\Mime\Email;
use Symfony\Component\Process\Process;

class DocumentService
{
    public function build(RequestRevision $revision): void
    {
        $data = $revision->snapshot;
        $unitRows = ($data['schema_version'] ?? 1) >= 2;
        Storage::makeDirectory($revision->directory());
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Required Part List');
        $sheet->mergeCells('A1:F1')->setCellValue('A1', 'SUMBER SUKMA SEJAHTERA');
        $sheet->mergeCells('A2:F2')->setCellValue('A2', 'REQUIRED PART LIST');
        $sheet->getRowDimension(1)->setRowHeight(100);
        $logo = new Drawing;
        $logo->setPath(public_path('brand/logo.png'));
        $logo->setHeight(85);
        $logo->setCoordinates('A1');
        $logo->setWorksheet($sheet);
        $sheet->getStyle('A1:F2')->getFont()->setBold(true)->setSize(16);
        $fields = ['Referensi' => $data['reference'], 'Revisi' => $revision->number ? sprintf('R%02d', $revision->number) : 'Original', 'Company' => $data['company'], 'PIC' => $data['pic'], 'Destination Address' => $data['address'], 'Date' => $data['request_date'], 'Name of Unit' => $data['unit_name'], 'Unit Type / S.N' => $data['unit_type']];
        if ($unitRows) {
            unset($fields['Name of Unit'], $fields['Unit Type / S.N']);
        }
        $row = 4;
        foreach ($fields as $label => $value) {
            $sheet->setCellValue('A'.$row, $label);
            $sheet->mergeCells('B'.$row.':F'.$row);
            $sheet->setCellValueExplicit('B'.$row, (string) $value, DataType::TYPE_STRING);
            $row++;
        }
        $row++;
        $headerRow = $row;
        $sheet->fromArray($unitRows ? ['No.', 'Nama Unit', 'Tipe Unit / S.N', 'Qty', 'Picture 1', 'Picture 2'] : ['No.', 'Part ID', 'Part Name', 'Qty', 'Picture 1', 'Picture 2'], null, 'A'.$row);
        $sheet->getStyle('A'.$row.':F'.$row)->getFill()->setFillType('solid')->getStartColor()->setARGB('FF12284C');
        $sheet->getStyle('A'.$row.':F'.$row)->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        foreach ($data['items'] as $index => $item) {
            $row++;
            $sheet->setCellValue('A'.$row, $index + 1);
            $sheet->setCellValueExplicit('B'.$row, $item[$unitRows ? 'unit_name' : 'part_id'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('C'.$row, $item[$unitRows ? 'unit_type' : 'part_name'], DataType::TYPE_STRING);
            $sheet->setCellValue('D'.$row, (int) $item['qty']);
            $sheet->getRowDimension($row)->setRowHeight(145);
            foreach ($item['photos'] as $photo) {
                $col = $photo['slot'] === 1 ? 'E' : 'F';
                $sheet->setCellValue($col.$row, $photo['caption']);
                $drawing = new Drawing;
                $drawing->setPath(Storage::path($photo['thumbnail']));
                $drawing->setWidthAndHeight(150, 145);
                $drawing->setCoordinates($col.$row);
                $drawing->setOffsetX(8);
                $drawing->setOffsetY(26);
                $drawing->setWorksheet($sheet);
            }
        }
        foreach (['A' => 6, 'B' => 22, 'C' => 30, 'D' => 8, 'E' => 27, 'F' => 27] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }
        $sheet->getStyle('A3:F'.$row)->getAlignment()->setWrapText(true)->setVertical('top');
        $sheet->getStyle('A'.$headerRow.':F'.$row)->getBorders()->getAllBorders()->setBorderStyle('thin');
        $sheet->freezePane('C'.($headerRow + 1));
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($headerRow, $headerRow);
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setPrintArea('A1:F'.$row);
        (new Xlsx($book))->save(Storage::path($revision->directory().'/request.xlsx'));
        $book->disconnectWorksheets();
        $logoUri = 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('brand/logo.png')));
        foreach (array_chunk($data['items'], 4) as $page => $items) {
            foreach ($items as &$item) {
                foreach ($item['photos'] as &$photo) {
                    $photo['data_uri'] = 'data:image/jpeg;base64,'.base64_encode(Storage::get($photo['thumbnail']));
                }
            }
            unset($item,$photo);
            $html = view('documents.summary', compact('data', 'items', 'logoUri', 'revision', 'page'))->render();
            $htmlPath = $revision->directory().'/summary-'.($page + 1).'.html';
            Storage::put($htmlPath, $html);
            $process = new Process([config('sss.node_binary'), base_path('scripts/render-summary.mjs'), Storage::path($htmlPath), Storage::path($revision->directory().'/summary-'.($page + 1).'.jpg')]);
            $process->setTimeout(90);
            $process->mustRun();
            Storage::delete($htmlPath);
        }
        $size = array_sum(array_map(fn ($p) => Storage::size($p), $this->screenshots($revision)));
        if ($size > 3 * 1024 * 1024) {
            throw new RuntimeException('Screenshot ringkasan melebihi 3 MB. Perlu pemeriksaan administrator.');
        }
    }

    public function screenshots(RequestRevision $revision): array
    {
        return array_values(array_filter(Storage::files($revision->directory()), fn ($f) => preg_match('/summary-\d+\.jpg$/', $f)));
    }

    public function email(RequestRevision $revision): Email
    {
        $data = $revision->snapshot;
        $unitRows = ($data['schema_version'] ?? 1) >= 2;
        $email = (new Email)->from('SSS Service Crane <'.config('sss.sender').'>')->to(...config('sss.recipients'))
            ->subject('[SSS]'.($revision->number ? '[REVISI R'.sprintf('%02d', $revision->number).']' : '').' Permintaan Part — '.$data['reference'].' — '.$data['company']);
        $email->getHeaders()->addIdHeader('Message-ID', 'sss-'.$revision->request->uuid.'-r'.$revision->number.'@sss.local');
        $email->embedFromPath(public_path('brand/logo.png'), 'sss-logo', 'image/png');
        foreach ($data['items'] as $i => $item) {
            foreach ($item['photos'] as $photo) {
                $name = ($unitRows ? 'Unit-' : 'Part-').($i + 1).'-Picture-'.$photo['slot'];
                $email->embedFromPath(Storage::path($photo['thumbnail']), $name, 'image/jpeg');
                $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$photo['mime']];
                $email->attachFromPath(Storage::path($photo['path']), $name.'-'.str_replace(' ', '-', $photo['caption']).'.'.$ext, $photo['mime']);
            }
        }
        $screenshots = $this->screenshots($revision);
        foreach ($screenshots as $i => $path) {
            $email->embedFromPath(Storage::path($path), 'summary-'.($i + 1), 'image/jpeg');
        }
        $email->html(view('emails.request', compact('data', 'revision', 'screenshots'))->render());
        $email->text('Permintaan Part '.$data['reference'].' | '.$data['company']."\nPIC: ".$data['pic']."\nJumlah ".($unitRows ? 'baris unit' : 'part').': '.count($data['items'])."\nLihat tabel dan ringkasan pada versi HTML email ini.");

        return $email;
    }
}
