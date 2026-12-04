<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'submission_key' => 'required_without:expected_revision|nullable|uuid',
            'expected_revision' => 'sometimes|required|integer|min:0',
            'company' => ['required', 'string', 'max:200', 'not_regex:/[\r\n]/'], 'pic' => 'required|string|max:200',
            'address' => 'required|string|max:2000', 'request_date' => 'required|date_format:Y-m-d',
            'customer_email' => ['nullable', 'email:rfc', 'max:254', 'not_regex:/[\r\n]/'],
            'website' => 'nullable|prohibited',
            'items' => 'required|array|min:1|max:20',
            'items.*' => 'required|array:unit_name,unit_type,qty,existing_id,photo1,photo2,caption1,caption2,remove2',
            'items.*.unit_name' => 'required|string|max:200', 'items.*.unit_type' => 'required|string|max:200',
            'items.*.qty' => 'required|integer|min:1|max:999999',
            'items.*.existing_id' => 'nullable|integer',
            'items.*.photo1' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096|dimensions:max_width=6000,max_height=6000',
            'items.*.photo2' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096|dimensions:max_width=6000,max_height=6000',
            'items.*.caption1' => 'required|in:Front View,Side View,Back View',
            'items.*.caption2' => 'nullable|in:Front View,Side View,Back View',
            'items.*.remove2' => 'nullable|boolean',
        ];
    }

    public function messages(): array
    {
        return ['required' => ':attribute wajib diisi.', 'max' => ':attribute melebihi batas yang diizinkan.', 'items.min' => 'Tambahkan setidaknya satu unit.', 'items.*.array' => 'Setiap unit hanya boleh berisi data unit, Qty, dan maksimal dua foto.', 'items.*.qty.integer' => 'Qty harus bilangan bulat.'];
    }
}
