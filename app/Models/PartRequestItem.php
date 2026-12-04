<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PartRequestItem extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function photos()
    {
        return $this->hasMany(PartRequestPhoto::class)->orderBy('slot');
    }
}
