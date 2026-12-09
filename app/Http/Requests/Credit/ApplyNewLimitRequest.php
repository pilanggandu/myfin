<?php

namespace App\Http\Requests\Credit;

use App\Http\Requests\Concerns\NormalizesMonetaryInputs;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApplyNewLimitRequest extends FormRequest
{
    use NormalizesMonetaryInputs;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if ($this->has('new_limit')) {
            $raw = $this->input('new_limit');
            if ($raw !== null && $raw !== '') {
                $merged['new_limit'] = $this->normalizeMonetaryInput($raw) ?? $raw;
            }
        }

        if ($this->has('adjustment_amount')) {
            $raw = $this->input('adjustment_amount');
            if ($raw !== null && $raw !== '') {
                $merged['adjustment_amount'] = $this->normalizeMonetaryInput($raw) ?? $raw;
            }
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    public function rules(): array
    {
        $inputMode = (string) $this->input('input_mode', 'target');

        return [
            'action_type' => ['nullable', 'string', 'in:upgrade,downgrade,set'],
            'input_mode' => ['nullable', 'string', 'in:target,delta'],
            'new_limit' => [
                'nullable',
                'numeric',
                'min:0',
                Rule::requiredIf(fn (): bool => $inputMode !== 'delta'),
            ],
            'adjustment_amount' => [
                'nullable',
                'numeric',
                'min:0.01',
                Rule::requiredIf(fn (): bool => $inputMode === 'delta'),
            ],
            'reset_extra_limit' => ['nullable', 'boolean'],
            'effective_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'new_limit.required' => 'Nominal batas limit baru wajib diisi.',
            'new_limit.numeric' => 'Nominal batas limit baru harus berupa angka.',
            'new_limit.min' => 'Nominal batas limit baru tidak boleh negatif.',
            'adjustment_amount.required' => 'Nominal kenaikan atau penurunan limit wajib diisi.',
            'adjustment_amount.numeric' => 'Nominal kenaikan/penurunan harus berupa angka.',
            'adjustment_amount.min' => 'Nominal kenaikan/penurunan minimal Rp 0,01.',
            'effective_date.date' => 'Format tanggal berlaku tidak valid.',
        ];
    }
}
