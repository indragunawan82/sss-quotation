<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PartRequest extends Model
{
    protected $guarded = [];

    protected $casts = ['request_date' => 'date'];

    public function items()
    {
        return $this->hasMany(PartRequestItem::class)->orderBy('position');
    }

    public function revisions()
    {
        return $this->hasMany(RequestRevision::class)->orderBy('number');
    }
}
