<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudioRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['input' => 'array', 'result' => 'array'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function directory(): string
    {
        return storage_path('app/private/studio-runs/'.$this->token);
    }
}
