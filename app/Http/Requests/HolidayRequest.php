<?php

namespace App\Http\Requests;

use App\Models\Holiday;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HolidayRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return auth()->check() && auth()->user()->role === 'admin';
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $dateRule = Rule::unique('holidays', 'date');

        // Saat mengedit, abaikan baris yang sedang diedit.
        // Route model binding dapat mengembalikan instance Holiday atau id.
        $holiday = $this->route('holiday');
        if ($holiday !== null) {
            $ignoreId = $holiday instanceof Holiday ? $holiday->id : $holiday;
            $dateRule = $dateRule->ignore($ignoreId);
        }

        return [
            'date' => ['required', 'date', $dateRule],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'date' => 'tanggal libur',
            'name' => 'nama hari libur',
            'description' => 'keterangan',
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'date.required' => 'Tanggal libur wajib diisi.',
            'date.date' => 'Format tanggal tidak valid.',
            'date.unique' => 'Tanggal ini sudah ditetapkan sebagai hari libur.',
            'name.required' => 'Nama hari libur wajib diisi.',
            'name.max' => 'Nama hari libur maksimal 255 karakter.',
        ];
    }
}
