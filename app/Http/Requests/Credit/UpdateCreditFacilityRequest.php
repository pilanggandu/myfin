<?php

namespace App\Http\Requests\Credit;

use App\Http\Requests\Concerns\NormalizesMonetaryInputs;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCreditFacilityRequest extends FormRequest
{
    use NormalizesMonetaryInputs;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('total_limit')) {
            $totalLimit = $this->input('total_limit');
            if ($totalLimit !== null && $totalLimit !== '') {
                $this->merge([
                    'total_limit' => $this->normalizeMonetaryInput($totalLimit) ?? $totalLimit,
                ]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'total_limit' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama fasilitas limit kredit gabungan wajib diisi.',
            'total_limit.required' => 'Total plafon limit gabungan wajib diisi.',
            'total_limit.numeric' => 'Total plafon limit harus berupa angka.',
            'total_limit.min' => 'Total plafon limit tidak boleh negatif.',
        ];
    }
}
