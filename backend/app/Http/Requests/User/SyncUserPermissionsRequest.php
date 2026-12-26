<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncUserPermissionsRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'permissions' => ['present', 'array'],
            'permissions.*.permission_id' => ['required', 'uuid', 'exists:permissions,id', 'distinct'],
            'permissions.*.effect' => ['required', Rule::in(['allow', 'deny'])],
        ];
    }
}
