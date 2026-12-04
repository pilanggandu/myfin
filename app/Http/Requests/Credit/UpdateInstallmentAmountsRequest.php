<?php

namespace App\Http\Requests\Credit;

use App\Http\Requests\Concerns\NormalizesMonetaryInputs;
use Illuminate\Foundation\Http\FormRequest;

class UpdateInstallmentAmountsRequest extends FormRequest
{
    use NormalizesMonetaryInputs;

    public function authorize(): bool
    {
        $installment = $this->route('installment');

        return $installment && $this->user()->can('update', $installment->installmentPlan);
    }

    protected function prepareForValidation(): void
    {
        $merged = [];
        foreach (['principal_amount', 'interest_amount', 'fee_amount'] as $field) {
            if ($this->has($field)) {
                $merged[$field] = $this->normalizeMonetaryInput($this->input($field));
            }
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    public function rules(): array
    {
        return [
            'principal_amount' => ['required', 'numeric', 'min:0'],
            'interest_amount' => ['required', 'numeric', 'min:0'],
            'fee_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'principal_amount.required' => 'Nominal pokok cicilan wajib diisi.',
            'principal_amount.numeric' => 'Nominal pokok cicilan harus berupa angka.',
            'principal_amount.min' => 'Nominal pokok cicilan tidak boleh negatif.',
            'interest_amount.required' => 'Nominal bunga cicilan wajib diisi.',
            'interest_amount.numeric' => 'Nominal bunga cicilan harus berupa angka.',
            'interest_amount.min' => 'Nominal bunga cicilan tidak boleh negatif.',
            'fee_amount.numeric' => 'Biaya admin cicilan harus berupa angka.',
            'fee_amount.min' => 'Biaya admin cicilan tidak boleh negatif.',
        ];
    }
}
