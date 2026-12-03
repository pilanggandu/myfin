<?php

namespace App\Http\Requests\Credit;

use App\Http\Requests\Concerns\NormalizesMonetaryInputs;
use Illuminate\Foundation\Http\FormRequest;

class PayoffPlanRequest extends FormRequest
{
    use NormalizesMonetaryInputs;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('late_interest_amount')) {
            $this->merge([
                'late_interest_amount' => $this->normalizeMonetaryInput($this->input('late_interest_amount')),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'source_account_id' => ['required', 'exists:accounts,id'],
            'late_interest_amount' => ['nullable', 'numeric', 'min:0'],
            'waive_late_interest' => ['nullable', 'boolean'],
            'payment_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'source_account_id.required' => 'Pilih rekening sumber dana untuk pelunasan sekaligus.',
            'source_account_id.exists' => 'Rekening sumber dana tidak valid.',
            'payment_date.required' => 'Tanggal pelunasan wajib diisi.',
            'payment_date.date' => 'Format tanggal pelunasan tidak valid.',
        ];
    }
}
