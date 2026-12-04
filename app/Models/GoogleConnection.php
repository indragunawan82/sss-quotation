<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoogleConnection extends Model
{
    protected $primaryKey = 'purpose';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['refresh_token'];

    protected $casts = ['refresh_token' => 'encrypted'];
}
