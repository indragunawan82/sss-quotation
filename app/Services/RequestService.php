<?php

namespace App\Services;

use App\Jobs\DeliverRequest;
use App\Models\PartRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RequestService
{
    public function save(array $data, ?PartRequest $existing = null): PartRequest
    {
        $createdPaths = [];
        try {
            return DB::transaction(function () use ($data, $existing, &$createdPaths) {
                if ($existing) {
                    $request = PartRequest::lockForUpdate()->findOrFail($existing->id);
                    if ($request->revision !== (int) $data['expected_revision']) {
                        throw ValidationException::withMessages(['form' => 'Data telah dikoreksi admin lain. Muat ulang halaman sebelum menyimpan.']);
                    }
                    $request->revision++;
                } else {
                    $previous = PartRequest::where('submission_key', $data['submission_key'])->first();
                    if ($previous) {
                        return $previous;
                    }
                    $period = now()->format('Y-m');
                    DB::table('reference_sequences')->insertOrIgnore(['period' => $period, 'number' => 0]);
                    $sequence = DB::table('reference_sequences')->where('period', $period)->lockForUpdate()->first();
                    $previous = PartRequest::where('submission_key', $data['submission_key'])->first();
                    if ($previous) {
                        return $previous;
                    }
                    $number = $sequence->number + 1;
                    DB::table('reference_sequences')->where('period', $period)->update(['number' => $number]);
                    $roman = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][(int) now()->format('n')];
                    $request = new PartRequest(['revision' => 0, 'uuid' => (string) Str::uuid(), 'submission_key' => $data['submission_key'], 'reference' => sprintf('%03d/SSS-SRV/%s/%s', $number, $roman, now()->year)]);
                }
                $oldItems = $request->exists ? $request->items()->with('photos')->get()->keyBy('id') : collect();
                $request->fill(collect($data)->only(['company', 'pic', 'address', 'request_date', 'customer_email'])->all());
                // Keep legacy header columns populated for older records and integrations.
                $request->unit_name = $data['items'][0]['unit_name'];
                $request->unit_type = $data['items'][0]['unit_type'];
                $request->save();
                $total = 0;
                $newItems = [];
                foreach ($data['items'] as $position => $row) {
                    $old = $oldItems->get($row['existing_id'] ?? 0);
                    $item = $request->items()->create(collect($row)->only(['unit_name', 'unit_type', 'qty'])->all() + [
                        'position' => $position + 1,
                        'part_id' => $old?->part_id ?? '',
                        'part_name' => $old?->part_name ?? '',
                        'procurement_name' => $old?->procurement_name,
                        'procurement_type' => $old?->procurement_type,
                        'procurement_qty' => $old?->procurement_qty,
                        'customer_unit_price' => $old?->customer_unit_price,
                        'quote_line_id' => $old?->quote_line_id ?? $old?->id,
                    ]);
                    for ($slot = 1; $slot <= 2; $slot++) {
                        $upload = $row['photo'.$slot] ?? null;
                        $photo = $old ? $old->photos->firstWhere('slot', $slot) : null;
                        if (! empty($row['remove'.$slot])) {
                            $photo = null;
                        }
                        if ($upload) {
                            $path = $upload->store('private/requests/'.$request->uuid.'/originals');
                            $createdPaths[] = $path;
                            $thumbnail = 'private/requests/'.$request->uuid.'/thumbnails/'.Str::uuid().'.jpg';
                            $dimensions = getimagesize(Storage::path($path));
                            if (! $dimensions || $dimensions[0] * $dimensions[1] > 24000000) {
                                throw ValidationException::withMessages(['items' => 'Resolusi foto maksimal 24 megapixel.']);
                            }
                            $image = imagecreatefromstring(file_get_contents(Storage::path($path)));
                            $width = imagesx($image);
                            $height = imagesy($image);
                            if ($width * $height > 24000000) {
                                imagedestroy($image);
                                throw ValidationException::withMessages(['items' => 'Resolusi foto maksimal 24 megapixel.']);
                            }
                            $ratio = min(1, 450 / max($width, $height));
                            $thumb = imagecreatetruecolor(max(1, (int) ($width * $ratio)), max(1, (int) ($height * $ratio)));
                            $white = imagecolorallocate($thumb, 255, 255, 255);
                            imagefill($thumb, 0, 0, $white);
                            imagecopyresampled($thumb, $image, 0, 0, 0, 0, imagesx($thumb), imagesy($thumb), $width, $height);
                            $quality = 75;
                            do {
                                ob_start();
                                imagejpeg($thumb, null, $quality);
                                $bytes = ob_get_clean();
                                $quality -= 10;
                            } while (strlen($bytes) > 50000 && $quality >= 15);
                            if (strlen($bytes) > 50000) {
                                throw ValidationException::withMessages(['items' => 'Foto ini terlalu kompleks untuk pratinjau email. Gunakan foto dengan resolusi lebih kecil.']);
                            }
                            Storage::put($thumbnail, $bytes);
                            $createdPaths[] = $thumbnail;
                            imagedestroy($thumb);
                            imagedestroy($image);
                            $attrs = ['path' => $path, 'thumbnail' => $thumbnail, 'mime' => $upload->getMimeType(), 'size' => $upload->getSize()];
                        } elseif ($photo) {
                            $attrs = collect($photo->getAttributes())->only(['path', 'thumbnail', 'mime', 'size'])->all();
                        } else {
                            if ($slot === 1) {
                                throw ValidationException::withMessages(['items' => 'Foto pertama wajib untuk setiap unit.']);
                            }

                            continue;
                        }
                        $total += $attrs['size'];
                        $caption = $row['caption'.$slot] ?? null;
                        if (! in_array($caption, ['Front View', 'Side View', 'Back View'], true)) {
                            throw ValidationException::withMessages(['items' => 'Pilih sudut untuk setiap foto.']);
                        }
                        $item->photos()->create($attrs + ['slot' => $slot, 'caption' => $caption]);
                    }
                    $newItems[] = $item->id;
                }
                if ($total > 10 * 1024 * 1024) {
                    throw ValidationException::withMessages(['items' => 'Total foto maksimal 10 MB.']);
                }
                $request->items()->whereNotIn('id', $newItems)->delete();
                $snapshot = $request->fresh()->load('items.photos')->toArray();
                $snapshot['request_date'] = $request->request_date->format('Y-m-d');
                $snapshot['schema_version'] = 2;
                $revision = $request->revisions()->create(['number' => $request->revision, 'user_id' => auth()->id(), 'snapshot' => $snapshot]);
                $revision->delivery()->create([]);
                // Database queue inserts on the same connection inside this transaction.
                // A failed enqueue therefore rolls back both the request and its files.
                DeliverRequest::dispatch($revision->id)->onConnection('database');

                return $request;
            }, 5);
        } catch (\Throwable $e) {
            Storage::delete($createdPaths);
            throw $e;
        }
    }
}
