<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RequestRevision extends Model
{
    protected $guarded = [];

    protected $casts = ['snapshot' => 'array'];

    public function request()
    {
        return $this->belongsTo(PartRequest::class, 'part_request_id');
    }

    public function delivery()
    {
        return $this->hasOne(IntegrationDelivery::class);
    }

    public function directory(): string
    {
        return 'private/requests/'.$this->request->uuid.'/revisions/'.$this->number;
    }
}
