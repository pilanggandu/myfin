<?php

namespace App\Http\Requests\Transaction;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResolveCategorySpikeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $space = app()->bound('currentSpace') ? app('currentSpace') : null;
        $user = $this->user();

        return $user !== null && $space !== null && $space->hasMember($user);
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('reason') === '') {
            $this->merge(['reason' => null]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $spaceId = app()->bound('currentSpace') ? app('currentSpace')?->id : null;

        return [
            'category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('space_id', $spaceId)
                    ->where('type', 'expense'),
            ],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'category_id.required' => 'Kategori lonjakan wajib dipilih.',
            'category_id.exists' => 'Kategori pengeluaran tidak ditemukan pada ruang aktif.',
            'period_start.required' => 'Tanggal mulai periode wajib diisi.',
            'period_start.date' => 'Tanggal mulai periode tidak valid.',
            'period_end.required' => 'Tanggal akhir periode wajib diisi.',
            'period_end.date' => 'Tanggal akhir periode tidak valid.',
            'period_end.after_or_equal' => 'Tanggal akhir periode tidak boleh sebelum tanggal mulai.',
            'reason.max' => 'Catatan alasan maksimal 255 karakter.',
        ];
    }
}
