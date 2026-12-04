<?php

namespace App\Http\Requests\Receivable;

use App\Http\Requests\Concerns\NormalizesMonetaryInputs;
use App\Models\Receivable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RepayReceivableRequest extends FormRequest
{
    use NormalizesMonetaryInputs;

    public function authorize(): bool
    {
        /** @var Receivable|null $receivable */
        $receivable = $this->route('receivable');

        return $receivable !== null && $this->user()->can('update', $receivable);
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if ($this->has('principal_amount')) {
            $merged['principal_amount'] = $this->normalizeMonetaryInput($this->input('principal_amount'));
        }

        if ($this->has('interest_amount')) {
            $merged['interest_amount'] = $this->normalizeMonetaryInput($this->input('interest_amount')) ?? 0;
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Receivable|null $receivable */
        $receivable = $this->route('receivable');
        $spaceId = $receivable?->space_id ?? app('currentSpace')?->id;

        return [
            'principal_amount' => ['required', 'numeric', 'min:1'],
            'interest_amount' => ['nullable', 'numeric', 'min:0'],
            'destination_account_id' => [
                'required',
                'integer',
                Rule::exists('accounts', 'id')
                    ->where('space_id', $spaceId)
                    ->whereNull('archived_at')
                    ->whereIn('type', ['bank', 'e-wallet', 'cash', 'investment']),
            ],
            'interest_category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('space_id', $spaceId)
                    ->where('type', 'income')
                    ->whereNull('archived_at'),
            ],
            'payment_date' => ['required', 'date'],
            'payment_time' => ['nullable', 'string', 'max:8'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'request_key' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'principal_amount.required' => 'Nominal pokok pengembalian wajib diisi.',
            'principal_amount.min' => 'Nominal pokok pengembalian minimal Rp 1.',
            'destination_account_id.required' => 'Rekening tujuan dana masuk wajib dipilih.',
            'destination_account_id.exists' => 'Rekening tujuan tidak valid, telah diarsipkan, atau bukan akun aset likuid.',
            'interest_category_id.exists' => 'Kategori pemasukan untuk kelebihan/bunga tidak valid.',
            'payment_date.required' => 'Tanggal pengembalian wajib diisi.',
        ];
    }
}
