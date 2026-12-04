<?php

namespace App\Http\Requests\Transaction;

use App\Http\Requests\Concerns\NormalizesMonetaryInputs;
use App\Models\FinancialTransaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RefundTransactionRequest extends FormRequest
{
    use NormalizesMonetaryInputs;

    public function authorize(): bool
    {
        /** @var FinancialTransaction|null $transaction */
        $transaction = $this->route('transaction');

        return $transaction !== null && $this->user()->can('refund', $transaction);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('amount')) {
            $this->merge(['amount' => $this->normalizeMonetaryInput($this->input('amount'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var FinancialTransaction|null $transaction */
        $transaction = $this->route('transaction');
        $spaceId = $transaction?->space_id ?? app('currentSpace')?->id;

        return [
            'amount' => ['required', 'numeric', 'min:1'],
            'account_id' => [
                'required',
                'integer',
                Rule::exists('accounts', 'id')
                    ->where('space_id', $spaceId)
                    ->whereNull('archived_at'),
            ],
            'transaction_date' => ['required', 'date'],
            'transaction_time' => ['nullable', 'string', 'max:8'],
            'description' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'request_key' => ['nullable', 'string', 'max:64'],
        ];
    }
}
