<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class Pelamar extends Model
{
    protected $connection = 'mongodb';
    protected $table = 'pelamar';
    protected $fillable = ['nama', 'email'];
}