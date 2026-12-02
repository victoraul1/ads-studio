<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PipelineRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['input_snapshot' => 'array', 'workflow_snapshot' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function stages()
    {
        return $this->hasMany(StageRun::class)->orderBy('position');
    }
}
