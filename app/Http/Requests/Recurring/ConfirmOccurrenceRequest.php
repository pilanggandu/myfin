<?php

namespace App\Http\Requests\Recurring;

use App\Http\Requests\Concerns\NormalizesMonetaryInputs;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmOccurrenceRequest extends FormRequest
{
    use NormalizesMonetaryInputs;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('recurring'));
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
            'due_date' => ['required', 'date'],
            'amount' => ['nullable', 'integer', 'min:1'],
            'late_interest_amount' => ['nullable', 'numeric', 'min:0'],
            'waive_late_interest' => ['nullable', 'boolean'],
            'transaction_date' => ['nullable', 'date'],
            'transaction_time' => ['nullable', 'string', 'max:8'],
            'source_account_id' => ['nullable', 'integer'],
            'destination_account_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'due_date.required' => 'Tanggal jatuh tempo periode wajib disertakan.',
            'amount.min' => 'Nominal transaksi minimal Rp 1.',
        ];
    }
}
