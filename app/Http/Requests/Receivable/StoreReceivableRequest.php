<?php

namespace App\Http\Requests\Receivable;

use App\Http\Requests\Concerns\NormalizesMonetaryInputs;
use App\Models\Member;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReceivableRequest extends FormRequest
{
    use NormalizesMonetaryInputs;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if ($this->has('principal_amount')) {
            $merged['principal_amount'] = $this->normalizeMonetaryInput($this->input('principal_amount'));
        }

        if ($this->has('personal_expense_amount')) {
            $merged['personal_expense_amount'] = $this->normalizeMonetaryInput($this->input('personal_expense_amount')) ?? 0;
        }

        if (empty(trim((string) $this->input('borrower_name', ''))) && $this->filled('member_id')) {
            $spaceId = app('currentSpace')?->id;
            $member = Member::where('space_id', $spaceId)->find((int) $this->input('member_id'));
            if ($member) {
                $merged['borrower_name'] = $member->name;
            }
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
        $spaceId = app('currentSpace')?->id;
        $deductFromAccount = $this->boolean('deduct_from_account', true);
        $hasPersonalShare = (float) ($this->input('personal_expense_amount') ?? 0) > 0;

        return [
            'member_id' => [
                'nullable',
                'integer',
                Rule::exists('members', 'id')
                    ->where('space_id', $spaceId)
                    ->whereNull('archived_at'),
            ],
            'borrower_name' => ['required', 'string', 'max:255'],
            'borrower_contact' => ['nullable', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'principal_amount' => ['required', 'numeric', 'min:1'],
            'deduct_from_account' => ['nullable', 'boolean'],
            'source_account_id' => [
                Rule::requiredIf($deductFromAccount || $hasPersonalShare),
                'nullable',
                'integer',
                Rule::exists('accounts', 'id')
                    ->where('space_id', $spaceId)
                    ->whereNull('archived_at')
                    ->whereIn('type', ['bank', 'e-wallet', 'cash', 'investment', 'credit_card', 'paylater']),
            ],
            'personal_expense_amount' => ['nullable', 'numeric', 'min:0'],
            'expense_category_id' => [
                Rule::requiredIf($hasPersonalShare),
                'nullable',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('space_id', $spaceId)
                    ->where('type', 'expense')
                    ->whereNull('archived_at'),
            ],
            'lent_date' => ['required', 'date'],
            'lent_time' => ['nullable', 'string', 'max:8'],
            'due_date' => ['nullable', 'date', 'after_or_equal:lent_date'],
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
            'borrower_name.required' => 'Nama peminjam wajib diisi.',
            'title.required' => 'Keperluan atau judul piutang wajib diisi.',
            'principal_amount.required' => 'Nominal yang dipinjamkan wajib diisi.',
            'principal_amount.min' => 'Nominal yang dipinjamkan minimal Rp 1.',
            'source_account_id.required' => 'Rekening sumber dana wajib dipilih saat memotong saldo rekening.',
            'source_account_id.exists' => 'Rekening sumber dana tidak valid atau telah diarsipkan.',
            'expense_category_id.required' => 'Kategori pengeluaran wajib dipilih untuk porsi beban pribadi.',
            'expense_category_id.exists' => 'Kategori pengeluaran tidak valid atau telah diarsipkan.',
            'lent_date.required' => 'Tanggal pinjam wajib diisi.',
            'due_date.after_or_equal' => 'Target jatuh tempo tidak boleh lebih awal dari tanggal pinjam.',
        ];
    }
}
