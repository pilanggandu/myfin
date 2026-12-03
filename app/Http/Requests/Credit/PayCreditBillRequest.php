<?php

namespace App\Http\Requests\Credit;

use App\Http\Requests\Concerns\NormalizesMonetaryInputs;
use Illuminate\Foundation\Http\FormRequest;

class PayCreditBillRequest extends FormRequest
{
    use NormalizesMonetaryInputs;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];
        if ($this->has('amount')) {
            $merged['amount'] = $this->normalizeMonetaryInput($this->input('amount'));
        }
        if ($this->has('late_interest_amount')) {
            $merged['late_interest_amount'] = $this->normalizeMonetaryInput($this->input('late_interest_amount'));
        }
        if (! empty($merged)) {
            $this->merge($merged);
        }
    }

    public function rules(): array
    {
        return [
            'source_account_id' => ['required', 'exists:accounts,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'late_interest_amount' => ['nullable', 'numeric', 'min:0'],
            'waive_late_interest' => ['nullable', 'boolean'],
            'payment_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'installment_ids' => ['nullable', 'array'],
            'installment_ids.*' => ['integer', 'exists:installments,id'],
            'redirect_to' => ['nullable', 'string', 'in:accounts,statement'],
            'month' => ['nullable', 'string', 'max:7'],
        ];
    }

    public function messages(): array
    {
        return [
            'source_account_id.required' => 'Pilih rekening sumber pembayaran.',
            'source_account_id.exists' => 'Rekening sumber tidak valid.',
            'amount.required' => 'Nominal pembayaran tagihan wajib diisi.',
            'amount.numeric' => 'Nominal pembayaran tagihan harus berupa angka valid.',
            'amount.min' => 'Nominal pembayaran minimal Rp 0,01.',
            'payment_date.required' => 'Tanggal pembayaran wajib diisi.',
            'payment_date.date' => 'Format tanggal pembayaran tidak valid.',
        ];
    }
}
