<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePartRequest;
use App\Models\PartRequest;
use App\Models\PartRequestPhoto;
use App\Services\RequestService;
use Illuminate\Support\Facades\Storage;

class PartRequestController extends Controller
{
    public function create()
    {
        return view('requests.form', ['entry' => null]);
    }

    public function store(StorePartRequest $input, RequestService $service)
    {
        $entry = $service->save($input->validated());
        session()->put('submitted.'.$entry->uuid, true);

        return redirect()->route('requests.success', $entry->uuid);
    }

    public function success(string $uuid)
    {
        abort_unless(session('submitted.'.$uuid), 404);

        return view('requests.success', ['entry' => PartRequest::where('uuid', $uuid)->firstOrFail()]);
    }

    public function photo(PartRequestPhoto $photo)
    {
        return response()->file(Storage::path(request()->boolean('original') ? $photo->path : $photo->thumbnail), ['Cache-Control' => 'private, no-store']);
    }
}
