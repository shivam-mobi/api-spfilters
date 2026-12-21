<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PushNotificationLog extends Model
{
    protected $fillable = [
        'api_url',
        'status_code',
        'req_payload',
        'res_payload',
        'duration',
    ];
}
