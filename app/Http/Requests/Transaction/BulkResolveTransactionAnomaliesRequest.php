<?php

namespace App\Http\Requests\Transaction;

use App\Models\TransactionAnomalyResolution;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkResolveTransactionAnomaliesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $space = app()->bound('currentSpace') ? app('currentSpace') : null;
        $user = $this->user();

        return $user !== null && $space !== null && $space->hasMember($user);
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('anomaly_types') || $this->input('anomaly_types') === []) {
            $this->merge(['anomaly_types' => ['all']]);
        } elseif (is_string($this->input('anomaly_types')) && $this->input('anomaly_types') !== '') {
            $this->merge(['anomaly_types' => [$this->input('anomaly_types')]]);
        }

        if ($this->input('reason') === '') {
            $this->merge(['reason' => null]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'transaction_ids' => ['required', 'array', 'min:1', 'max:200'],
            'transaction_ids.*' => ['required', 'integer', 'min:1'],
            'anomaly_types' => ['required', 'array', 'min:1'],
            'anomaly_types.*' => [
                'required',
                'string',
                Rule::in([
                    'all',
                    TransactionAnomalyResolution::TYPE_DUPLICATE,
                    TransactionAnomalyResolution::TYPE_OUTLIER,
                    TransactionAnomalyResolution::TYPE_SPIKE,
                ]),
            ],
            'spike_scope' => [
                'nullable',
                Rule::in([
                    TransactionAnomalyResolution::SCOPE_TRANSACTION,
                    TransactionAnomalyResolution::SCOPE_CATEGORY_PERIOD,
                ]),
            ],
            'period_start' => ['nullable', 'date'],
            'period_end' => ['nullable', 'date', 'after_or_equal:period_start'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'transaction_ids.required' => 'Pilih minimal satu transaksi untuk diselesaikan anomalinya.',
            'transaction_ids.min' => 'Pilih minimal satu transaksi untuk diselesaikan anomalinya.',
            'transaction_ids.max' => 'Maksimal 200 transaksi dapat diproses sekaligus.',
            'anomaly_types.*.in' => 'Jenis anomali yang dipilih tidak valid.',
            'spike_scope.in' => 'Cakupan penyelesaian lonjakan kategori tidak valid.',
            'period_end.after_or_equal' => 'Tanggal akhir periode tidak boleh sebelum tanggal mulai.',
            'reason.max' => 'Catatan alasan maksimal 255 karakter.',
        ];
    }
}
