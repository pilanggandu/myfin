<?php

namespace App\Http\Requests\Receivable;

use App\Http\Requests\Concerns\NormalizesMonetaryInputs;
use App\Models\Receivable;
use Illuminate\Foundation\Http\FormRequest;

class WriteOffReceivableRequest extends FormRequest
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
        if ($this->has('amount')) {
            $this->merge([
                'amount' => $this->normalizeMonetaryInput($this->input('amount')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1'],
            'write_off_date' => ['required', 'date'],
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
            'amount.required' => 'Nominal yang dihapusbukukan wajib diisi.',
            'amount.min' => 'Nominal hapus buku minimal Rp 1.',
            'write_off_date.required' => 'Tanggal hapus buku wajib diisi.',
        ];
    }
}
