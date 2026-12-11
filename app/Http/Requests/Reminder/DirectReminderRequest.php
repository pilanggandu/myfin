<?php

namespace App\Http\Requests\Reminder;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DirectReminderRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'source_type' => ['required', 'string', 'in:credit_statement,installment,recurring_schedule'],
            'source_id' => ['required', 'integer', 'min:1'],
            'statement_month' => ['nullable', 'date_format:Y-m'],
            'action' => ['required', 'string', 'in:send_now,schedule_only'],
            'save_schedule' => ['nullable', 'boolean'],
            'title' => ['required', 'string', 'max:150'],
            'channel' => ['required', 'string', 'in:email,whatsapp,both'],
            'target_phone' => ['nullable', 'string', 'max:30'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'due_date' => ['nullable', 'date'],
            'reminder_time' => ['nullable', 'date_format:H:i'],
            'frequency' => ['required', 'string', 'in:once,daily,weekly,monthly'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'source_type.required' => 'Sumber pengingat wajib ditentukan.',
            'source_type.in' => 'Sumber pengingat tidak valid.',
            'source_id.required' => 'Item sumber pengingat tidak ditemukan.',
            'action.required' => 'Aksi pengingat wajib dipilih.',
            'action.in' => 'Aksi pengingat tidak valid.',
            'title.required' => 'Judul pengingat wajib diisi.',
            'title.max' => 'Judul pengingat maksimal 150 karakter.',
            'channel.required' => 'Saluran notifikasi wajib dipilih.',
            'channel.in' => 'Saluran notifikasi tidak valid.',
            'amount.numeric' => 'Nominal harus berupa angka.',
            'amount.min' => 'Nominal minimal Rp 0.',
            'due_date.date' => 'Format tanggal jatuh tempo tidak valid.',
            'reminder_time.date_format' => 'Format jam pengingat harus JJ:MM (contoh 09:00).',
            'frequency.required' => 'Frekuensi pengingat wajib dipilih.',
            'frequency.in' => 'Frekuensi pengingat tidak valid.',
        ];
    }
}
