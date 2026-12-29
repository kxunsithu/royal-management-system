<?php

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceStatus;
use Illuminate\Foundation\Http\FormRequest;

class StoreAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'uuid', 'exists:users,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'work_date' => ['required', 'date', 'before_or_equal:today'],
            'status' => ['required', 'in:' . implode(',', AttendanceStatus::values())],
            'notes' => ['nullable', 'string'],
        ];
    }
}
