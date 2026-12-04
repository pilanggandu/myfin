<?php

namespace App\Http\Requests\Receivable;

use App\Http\Requests\Concerns\NormalizesMonetaryInputs;
use App\Models\Member;
use App\Models\Receivable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReceivableRequest extends FormRequest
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

        if (empty(trim((string) $this->input('borrower_name', ''))) && $this->filled('member_id')) {
            /** @var Receivable|null $receivable */
            $receivable = $this->route('receivable');
            $spaceId = $receivable?->space_id ?? app('currentSpace')?->id;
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
        /** @var Receivable|null $receivable */
        $receivable = $this->route('receivable');
        $spaceId = $receivable?->space_id ?? app('currentSpace')?->id;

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
            'principal_amount' => ['nullable', 'numeric', 'min:1'],
            'lent_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:lent_date'],
            'notes' => ['nullable', 'string', 'max:1000'],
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
            'lent_date.required' => 'Tanggal pinjam wajib diisi.',
            'due_date.after_or_equal' => 'Target jatuh tempo tidak boleh lebih awal dari tanggal pinjam.',
        ];
    }
}
