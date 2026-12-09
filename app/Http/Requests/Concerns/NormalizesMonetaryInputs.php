<?php

namespace App\Http\Requests\Concerns;

use App\Services\LateInterestService;
use Illuminate\Validation\Rule;

trait NormalizesMonetaryInputs
{
    /**
     * Normalisasi input tarif bunga persentase atau nominal tetap denda keterlambatan.
     */
    protected function normalizeLateInterestRateInput(mixed $value, ?string $type): ?float
    {
        if ($type === 'fixed_amount') {
            return $this->normalizeMonetaryInput($value);
        }

        return $this->normalizeRateInput($value, 5);
    }

    /**
     * Aturan validasi standar untuk konfigurasi bunga/denda keterlambatan.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function lateInterestValidationRules(?string $type): array
    {
        $maxRate = $type === 'fixed_amount' ? 999999999999 : 100;

        return [
            'late_interest_type' => ['nullable', 'string', Rule::in(LateInterestService::VALID_TYPES)],
            'late_interest_rate' => ['nullable', 'numeric', 'min:0', "max:{$maxRate}"],
            'late_grace_days' => ['nullable', 'integer', 'min:0', 'max:365'],
        ];
    }

    /**
     * Pesan validasi standar untuk konfigurasi bunga/denda keterlambatan.
     *
     * @return array<string, string>
     */
    protected function lateInterestValidationMessages(?string $type): array
    {
        return [
            'late_interest_type.in' => 'Skema bunga atau denda keterlambatan tidak valid.',
            'late_interest_rate.numeric' => $type === 'fixed_amount'
                ? 'Nominal denda tetap harus berupa angka.'
                : 'Tarif bunga keterlambatan harus berupa angka.',
            'late_interest_rate.min' => 'Nominal atau tarif keterlambatan tidak boleh negatif.',
            'late_interest_rate.max' => $type === 'fixed_amount'
                ? 'Nominal denda tetap terlalu besar.'
                : 'Tarif bunga keterlambatan maksimal 100%.',
            'late_grace_days.integer' => 'Masa tenggang harus berupa bilangan bulat (hari).',
            'late_grace_days.min' => 'Masa tenggang minimal 0 hari.',
            'late_grace_days.max' => 'Masa tenggang maksimal 365 hari.',
        ];
    }

    protected function normalizeMonetaryInput(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return round((float) $value, 2);
        }

        if (is_string($value)) {
            $clean = trim($value);

            // Strip currency symbols and whitespace
            $clean = preg_replace('/^(rp|idr|\$)\s*/i', '', $clean);

            if (str_contains($clean, '.') && str_contains($clean, ',')) {
                $lastDot = strrpos($clean, '.');
                $lastComma = strrpos($clean, ',');
                if ($lastComma > $lastDot) {
                    // Indonesian format: 150.166,67
                    $clean = str_replace('.', '', $clean);
                    $clean = str_replace(',', '.', $clean);
                } else {
                    // US format: 150,166.67
                    $clean = str_replace(',', '', $clean);
                }
            } elseif (str_contains($clean, ',')) {
                // Comma as decimal: 150166,67 -> 150166.67
                $clean = str_replace(',', '.', $clean);
            } elseif (substr_count($clean, '.') > 1 || preg_match('/\.\d{3}(?:\.|$)/', $clean)) {
                // Indonesian format with thousand dots and no decimal comma: e.g. "25.000.000" or "25.000"
                $clean = str_replace('.', '', $clean);
            }

            return is_numeric($clean) ? round((float) $clean, 2) : null;
        }

        return round((float) $value, 2);
    }

    protected function normalizeRateInput(mixed $value, int $decimals = 5): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return round((float) $value, $decimals);
        }

        if (is_string($value)) {
            $clean = trim($value);

            // Strip percent signs, whitespace, and accidental currency symbols
            $clean = preg_replace('/[%\s]/', '', $clean);
            $clean = preg_replace('/^(rp|idr|\$)/i', '', $clean);

            if (str_contains($clean, '.') && str_contains($clean, ',')) {
                $lastDot = strrpos($clean, '.');
                $lastComma = strrpos($clean, ',');
                if ($lastComma > $lastDot) {
                    $clean = str_replace('.', '', $clean);
                    $clean = str_replace(',', '.', $clean);
                } else {
                    $clean = str_replace(',', '', $clean);
                }
            } elseif (str_contains($clean, ',')) {
                // Indonesian decimal comma: e.g. "2,45125" -> "2.45125"
                $clean = str_replace(',', '.', $clean);
            }

            return is_numeric($clean) ? round((float) $clean, $decimals) : null;
        }

        return round((float) $value, $decimals);
    }
}
