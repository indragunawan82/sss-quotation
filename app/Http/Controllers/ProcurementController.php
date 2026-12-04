<?php

namespace App\Http\Controllers;

use App\Models\PartRequest;
use App\Services\GoogleService;
use App\Services\ProcurementWorkbook;
use App\Services\VendorDraft;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProcurementController extends Controller
{
    public function save(Request $input, PartRequest $entry)
    {
        $data = $input->validate([
            'vendor_name' => 'nullable|string|max:200',
            'vendor_email' => ['nullable', 'email:rfc', 'max:254', 'not_regex:/[\r\n]/'],
            'expected_revision' => 'required|integer|min:0',
            'quote_freight' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'quote_tax_rate' => ['nullable', 'numeric', 'between:0,100', 'decimal:0,2'],
            'items' => 'required|array|min:1|max:20',
            'items.*' => 'required|array:procurement_name,procurement_type,procurement_qty,customer_unit_price',
            'items.*.procurement_name' => 'required|string|max:200',
            'items.*.procurement_type' => 'required|string|max:200',
            'items.*.procurement_qty' => 'required|integer|min:1|max:999999',
            'items.*.customer_unit_price' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
        ]);

        return $this->run($entry, function (PartRequest $current) use ($data) {
            DB::transaction(function () use ($current, $data) {
                $current = PartRequest::lockForUpdate()->findOrFail($current->id);
                $items = $current->items()->get();
                if ($current->revision !== (int) $data['expected_revision'] ||
                    array_diff($items->modelKeys(), array_keys($data['items'])) ||
                    count($data['items']) !== $items->count()) {
                    throw ValidationException::withMessages(['procurement' => 'Daftar unit berubah. Muat ulang halaman sebelum menyimpan.']);
                }
                $current->update([
                    'vendor_name' => $data['vendor_name'] ?? null,
                    'vendor_email' => $data['vendor_email'] ?? null,
                    'quote_freight' => $data['quote_freight'] ?? null,
                    'quote_tax_rate' => $data['quote_tax_rate'] ?? null,
                ]);
                foreach ($items as $item) {
                    $item->update($data['items'][$item->id] + ['customer_unit_price' => null]);
                }
            });
        }, 'Persiapan pengadaan disimpan.');
    }

    public function workbook(Request $input, PartRequest $entry, ProcurementWorkbook $workbook, GoogleService $google)
    {
        $action = $input->validate(['action' => 'required|in:publish,import'])['action'];

        return $this->run($entry, function (PartRequest $current) use ($workbook, $google, $action) {
            $workbook->sync($current, $google, $action === 'import');
            $current->update(['procurement_error' => null]);
        }, $action === 'import' ? 'Harga dari Drive disimpan di dashboard.' : 'Penawaran diperbarui di Drive.');
    }

    public function draft(PartRequest $entry, VendorDraft $draft, GoogleService $google)
    {
        return $this->run($entry, function (PartRequest $current) use ($draft, $google) {
            $this->requireVendor($current);
            $draft->save($current, $google);
        }, 'Permintaan penawaran disimpan di Drafts Gmail.');
    }

    public function pdf(PartRequest $entry, VendorDraft $draft)
    {
        abort_unless($entry->status !== 'Baru', 404);
        $this->requireVendor($entry);

        return response($draft->pdf($entry), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="Permintaan-Penawaran-Harga.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function requireVendor(PartRequest $entry): void
    {
        if (! $entry->vendor_name || ! $entry->vendor_email) {
            throw ValidationException::withMessages(['procurement' => 'Simpan nama dan alamat email vendor terlebih dahulu.']);
        }
    }

    private function run(PartRequest $entry, callable $action, string $message)
    {
        try {
            Cache::lock('laravel-queue-overlap:request-'.$entry->id, 650)->block(3, function () use ($entry, $action) {
                $current = $entry->fresh();
                abort_unless($current->status !== 'Baru', 404);
                $action($current);
            });
        } catch (LockTimeoutException) {
            return back()->withErrors(['procurement' => 'Permintaan sedang disinkronkan. Coba kembali setelah selesai.']);
        } catch (\RuntimeException|\PhpOffice\PhpSpreadsheet\Exception) {
            return back()->withErrors(['procurement' => 'Operasi tidak selesai. Periksa koneksi Google atau layanan PDF dan coba kembali.']);
        }

        return back()->with('notice', $message);
    }
}
