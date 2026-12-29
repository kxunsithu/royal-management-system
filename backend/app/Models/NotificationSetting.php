<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationSetting extends Model
{
    use HasUuids;

    protected $fillable = ['branch_id', 'enabled_events', 'channels', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['enabled_events' => 'array', 'channels' => 'array'];
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
}
