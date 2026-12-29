<?php

namespace App\Http\Requests\Notification;

use App\Enums\NotificationChannel;
use App\Models\NotificationEvent;
use Illuminate\Foundation\Http\FormRequest;

class NotificationSettingUpsertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'enabled_events' => ['sometimes', 'array'],
            'enabled_events.*' => ['boolean'],
            'channels' => ['sometimes', 'array'],
            'channels.database' => ['sometimes', 'boolean'],
            'channels.broadcast' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            foreach (array_keys((array) $this->input('enabled_events', [])) as $key) {
                if (! NotificationEvent::query()->where('key', $key)->exists()) {
                    $validator->errors()->add('enabled_events.' . $key, 'Unknown notification event.');
                }
            }
            foreach (array_keys((array) $this->input('channels', [])) as $channel) {
                if (! in_array($channel, NotificationChannel::values(), true)) {
                    $validator->errors()->add('channels.' . $channel, 'Unsupported notification channel.');
                }
            }
        });
    }
}
