<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BaseVehicle extends Model
{
    use HasFactory;
    public $table = "basevehicle";
    protected $connection = 'vcdb';
}
