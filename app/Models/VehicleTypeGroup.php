<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VehicleTypeGroup extends Model
{
    use HasFactory;
    public $table = "vehicletypegroup";
    protected $connection = 'vcdb';
}
