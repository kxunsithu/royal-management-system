<?php

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceStatus;
use Illuminate\Foundation\Http\FormRequest;

class CheckInAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'uuid', 'exists:users,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'duty_session_id' => ['nullable', 'uuid', 'exists:duty_sessions,id'],
            'work_date' => ['nullable', 'date', 'before_or_equal:today'],
            'status' => ['nullable', 'in:' . implode(',', AttendanceStatus::values())],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
