<?php

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceStatus;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'in:' . implode(',', AttendanceStatus::values())],
            'duty_session_id' => ['nullable', 'uuid', 'exists:duty_sessions,id'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
