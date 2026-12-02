<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StageRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['checkpoint' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function run()
    {
        return $this->belongsTo(PipelineRun::class, 'pipeline_run_id');
    }

    public function usage()
    {
        return $this->hasMany(UsageRecord::class);
    }
}
