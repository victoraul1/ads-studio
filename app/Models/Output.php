<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Output extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['structured' => 'array'];
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }
}
