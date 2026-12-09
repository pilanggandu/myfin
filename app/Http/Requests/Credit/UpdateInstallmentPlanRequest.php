<?php

namespace App\Http\Requests\Credit;

use App\Http\Requests\Concerns\NormalizesMonetaryInputs;
use Illuminate\Foundation\Http\FormRequest;

class UpdateInstallmentPlanRequest extends FormRequest
{
    use NormalizesMonetaryInputs;

    public function authorize(): bool
    {
        $plan = $this->route('plan');

        return $plan && $this->user()->can('update', $plan);
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if (is_string($this->input('name'))) {
            $merged['name'] = trim($this->input('name'));
        }

        if ($this->has('total_amount')) {
            $merged['total_amount'] = $this->normalizeMonetaryInput($this->input('total_amount'));
        }

        if ($this->has('admin_fee')) {
            $merged['admin_fee'] = $this->normalizeMonetaryInput($this->input('admin_fee'));
        }

        if ($this->has('interest_rate')) {
            $merged['interest_rate'] = $this->normalizeRateInput($this->input('interest_rate'), 5);
        }

        if ($this->has('member_id') && ($this->input('member_id') === '' || $this->input('member_id') === null)) {
            $merged['member_id'] = null;
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'integer'],
            'member_id' => ['nullable', 'integer'],
            'total_amount' => ['required', 'numeric', 'min:0.01'],
            'tenor' => ['required', 'integer', 'between:1,60'],
            'interest_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'admin_fee' => ['nullable', 'numeric', 'min:0'],
            'start_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama barang atau rencana cicilan wajib diisi.',
            'name.max' => 'Nama barang atau rencana cicilan maksimal 255 karakter.',
            'category_id.required' => 'Kategori pengeluaran wajib dipilih.',
            'total_amount.required' => 'Total pokok hutang wajib diisi.',
            'total_amount.numeric' => 'Total pokok hutang harus berupa angka valid.',
            'total_amount.min' => 'Total pokok hutang minimal Rp 0,01.',
            'tenor.required' => 'Tenor cicilan wajib diisi.',
            'tenor.between' => 'Tenor cicilan harus antara 1 sampai 60 bulan.',
            'interest_rate.numeric' => 'Suku bunga harus berupa angka.',
            'interest_rate.min' => 'Suku bunga tidak boleh negatif.',
            'interest_rate.max' => 'Suku bunga maksimal 100% per bulan.',
            'admin_fee.numeric' => 'Biaya admin harus berupa angka.',
            'admin_fee.min' => 'Biaya admin tidak boleh negatif.',
            'start_date.required' => 'Tanggal transaksi pembelian wajib diisi.',
            'notes.max' => 'Catatan maksimal 1000 karakter.',
        ];
    }
}
