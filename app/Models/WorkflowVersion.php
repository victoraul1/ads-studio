<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkflowVersion extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['stages' => 'array', 'input_schema' => 'array', 'output_contract' => 'array', 'published_at' => 'datetime'];
    }

    public function workflow()
    {
        return $this->belongsTo(Workflow::class);
    }

    protected static function booted(): void
    {
        static::updating(function (self $v) {
            if ($v->getOriginal('published_at')) {
                throw new \LogicException('Published versions are immutable. Create a new version.');
            }
        });
        static::deleting(function (self $v) {
            if ($v->published_at) {
                throw new \LogicException('Published versions cannot be deleted.');
            }
        });
    }
}
