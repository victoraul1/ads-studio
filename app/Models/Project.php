<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function workflowVersion()
    {
        return $this->belongsTo(WorkflowVersion::class);
    }

    public function runs()
    {
        return $this->hasMany(PipelineRun::class);
    }

    public function outputs()
    {
        return $this->hasMany(Output::class);
    }
}
