<?php

namespace App\Http\Requests\Credit;

use App\Http\Requests\Concerns\NormalizesMonetaryInputs;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCreditAccountRequest extends FormRequest
{
    use NormalizesMonetaryInputs;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if ($this->has('credit_limit')) {
            $creditLimit = $this->input('credit_limit');
            if ($creditLimit !== null && $creditLimit !== '') {
                $merged['credit_limit'] = $this->normalizeMonetaryInput($creditLimit) ?? $creditLimit;
            }
        }

        if ($this->has('sub_limit')) {
            $subLimit = $this->input('sub_limit');
            if ($subLimit !== null && $subLimit !== '') {
                $merged['sub_limit'] = $this->normalizeMonetaryInput($subLimit) ?? $subLimit;
            }
        }

        if ($this->has('temporary_limit')) {
            $merged['temporary_limit'] = $this->normalizeMonetaryInput($this->input('temporary_limit')) ?? 0;
        }

        if ($this->has('late_interest_rate')) {
            $merged['late_interest_rate'] = $this->normalizeLateInterestRateInput(
                $this->input('late_interest_rate'),
                $this->input('late_interest_type')
            );
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    public function rules(): array
    {
        $type = (string) $this->input('type', 'credit_card');
        $hasLimit = $type !== 'loan' || $this->boolean('has_limit');

        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:credit_card,paylater,loan'],
            'has_limit' => ['nullable', 'boolean'],
            'credit_facility_id' => ['nullable', 'integer'],
            'credit_limit' => [
                'nullable',
                'numeric',
                'min:0',
                Rule::requiredIf(fn (): bool => $hasLimit && empty($this->input('credit_facility_id'))),
            ],
            'sub_limit' => ['nullable', 'numeric', 'min:0'],
            'temporary_limit' => ['nullable', 'numeric', 'min:0'],
            'temporary_limit_starts_at' => ['nullable', 'date'],
            'temporary_limit_expires_at' => ['nullable', 'date'],
            'temporary_limit_notes' => ['nullable', 'string', 'max:500'],
            'billing_cycle_day' => ['nullable', 'integer', 'between:1,31'],
            'due_day' => ['nullable', 'integer', 'between:1,31'],
            ...$this->lateInterestValidationRules($this->input('late_interest_type')),
        ];
    }

    public function messages(): array
    {
        return [
            ...$this->lateInterestValidationMessages($this->input('late_interest_type')),
            'name.required' => 'Nama kartu atau paylater wajib diisi.',
            'type.required' => 'Tipe kredit wajib dipilih.',
            'type.in' => 'Tipe kredit harus berupa Kartu Kredit, PayLater, atau Pinjaman.',
            'credit_limit.required' => 'Batas limit kredit wajib diisi.',
            'credit_limit.required_without' => 'Batas limit kredit wajib diisi jika tidak menggunakan fasilitas limit gabungan.',
            'credit_limit.numeric' => 'Batas limit kredit harus berupa angka.',
            'credit_limit.min' => 'Batas limit kredit tidak boleh negatif.',
            'sub_limit.numeric' => 'Sub-limit kredit harus berupa angka.',
            'sub_limit.min' => 'Sub-limit kredit tidak boleh negatif.',
            'billing_cycle_day.between' => 'Tanggal cetak tagihan harus antara 1 sampai 31.',
            'due_day.between' => 'Tanggal jatuh tempo harus antara 1 sampai 31.',
        ];
    }
}
