<?php

namespace App\Http\Requests\Profile;

use App\Models\Space;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CleanDataRequest extends FormRequest
{
    public function authorize(): bool
    {
        $space = Space::find($this->input('space_id'));
        if (! $space) {
            return false;
        }

        return (int) $space->owner_id === (int) $this->user()->id;
    }

    public function rules(): array
    {
        $requiresPassword = ($this->user()?->has_password ?? true) !== false;
        $space = Space::find($this->input('space_id'));

        $rules = [
            'space_id' => ['required', 'integer', 'exists:spaces,id'],
            'password' => $requiresPassword
                ? ['required', 'string', 'current_password']
                : ['nullable', 'string'],
            'confirm_space_name' => $requiresPassword
                ? ['nullable', 'string']
                : ['required', 'string', $space ? Rule::in([$space->name]) : 'string'],
            'all' => ['nullable', 'boolean'],
            'transactions' => ['nullable', 'boolean'],
            'budgets' => ['nullable', 'boolean'],
            'recurring' => ['nullable', 'boolean'],
            'members' => ['nullable', 'boolean'],
            'accounts' => ['nullable', 'boolean'],
            'credit' => ['nullable', 'boolean'],
            'goals' => ['nullable', 'boolean'],
            'short_plans' => ['nullable', 'boolean'],
            'planned_incomes' => ['nullable', 'boolean'],
            'receivables' => ['nullable', 'boolean'],
            'simulations' => ['nullable', 'boolean'],
            'transaction_rules' => ['nullable', 'boolean'],
            'reminders' => ['nullable', 'boolean'],
            'activity_logs' => ['nullable', 'boolean'],
            'reset_account_balances' => ['nullable', 'boolean'],
            'reset_categories' => ['nullable', 'boolean'],
        ];

        return $rules;
    }

    public function messages(): array
    {
        $space = Space::find($this->input('space_id'));
        $spaceLabel = $space?->name ?: 'ruang yang dipilih';

        return [
            'space_id.required' => 'Pilih ruang keuangan yang ingin dibersihkan.',
            'space_id.exists' => 'Ruang keuangan tidak ditemukan.',
            'password.required' => 'Konfirmasi kata sandi Anda diperlukan untuk melanjutkan tindakan ini.',
            'password.current_password' => 'Kata sandi yang Anda masukkan salah.',
            'confirm_space_name.required' => "Ketik nama ruang \"{$spaceLabel}\" untuk mengonfirmasi pembersihan data.",
            'confirm_space_name.in' => "Nama ruang tidak cocok. Ketik persis \"{$spaceLabel}\" untuk melanjutkan.",
        ];
    }
}
