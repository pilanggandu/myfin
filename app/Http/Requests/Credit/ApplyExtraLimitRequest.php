<?php

namespace App\Http\Requests\Credit;

use App\Http\Requests\Concerns\NormalizesMonetaryInputs;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApplyExtraLimitRequest extends FormRequest
{
    use NormalizesMonetaryInputs;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if ($this->has('extra_limit_amount')) {
            $raw = $this->input('extra_limit_amount');
            if ($raw !== null && $raw !== '') {
                $merged['extra_limit_amount'] = $this->normalizeMonetaryInput($raw) ?? $raw;
            }
        }

        if ($this->has('target_total_limit')) {
            $raw = $this->input('target_total_limit');
            if ($raw !== null && $raw !== '') {
                $merged['target_total_limit'] = $this->normalizeMonetaryInput($raw) ?? $raw;
            }
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    public function rules(): array
    {
        $inputMode = (string) $this->input('input_mode', 'delta');

        return [
            'input_mode' => ['nullable', 'string', 'in:delta,total'],
            'extra_limit_amount' => [
                'nullable',
                'numeric',
                'min:0.01',
                Rule::requiredIf(fn (): bool => $inputMode !== 'total'),
            ],
            'target_total_limit' => [
                'nullable',
                'numeric',
                'min:0.01',
                Rule::requiredIf(fn (): bool => $inputMode === 'total'),
            ],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => $this->filled('starts_at')
                ? ['nullable', 'date', 'after_or_equal:starts_at']
                : ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'extra_limit_amount.required' => 'Nominal tambahan Extra Limit wajib diisi.',
            'extra_limit_amount.numeric' => 'Nominal Extra Limit harus berupa angka.',
            'extra_limit_amount.min' => 'Nominal Extra Limit minimal Rp 0,01.',
            'target_total_limit.required' => 'Target total limit sementara wajib diisi.',
            'target_total_limit.numeric' => 'Target total limit sementara harus berupa angka.',
            'target_total_limit.min' => 'Target total limit sementara minimal Rp 0,01.',
            'starts_at.date' => 'Format tanggal mulai tidak valid.',
            'expires_at.date' => 'Format tanggal berakhir tidak valid.',
            'expires_at.after_or_equal' => 'Tanggal berakhir harus sama dengan atau setelah tanggal mulai.',
        ];
    }
}
