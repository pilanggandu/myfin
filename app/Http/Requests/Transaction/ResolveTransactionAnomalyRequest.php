<?php

namespace App\Http\Requests\Transaction;

use App\Models\TransactionAnomalyResolution;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResolveTransactionAnomalyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $types = $this->input('anomaly_types');
        if (is_string($types) && $types !== '') {
            $this->merge(['anomaly_types' => [$types]]);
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
            'peer_transaction_ids' => ['nullable', 'array'],
            'peer_transaction_ids.*' => ['integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'anomaly_types.required' => 'Pilih minimal satu jenis anomali yang ingin ditandai selesai.',
            'anomaly_types.min' => 'Pilih minimal satu jenis anomali yang ingin ditandai selesai.',
            'anomaly_types.*.in' => 'Jenis anomali yang dipilih tidak valid.',
            'spike_scope.in' => 'Cakupan penyelesaian lonjakan kategori tidak valid.',
            'period_start.date' => 'Tanggal mulai periode tidak valid.',
            'period_end.date' => 'Tanggal akhir periode tidak valid.',
            'period_end.after_or_equal' => 'Tanggal akhir periode tidak boleh sebelum tanggal mulai.',
            'reason.max' => 'Catatan alasan maksimal 255 karakter.',
        ];
    }
}
