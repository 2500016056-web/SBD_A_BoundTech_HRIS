<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Kandidat extends Model
{
    use HasFactory;

    // @dbml-sync:table-property
    protected $table = 'kandidat';
    protected $primaryKey = 'id_kandidat';
    // @enddbml-sync:table-property

    public $incrementing = false;

    public $timestamps = false;

    // @dbml-sync:fillable
    protected $fillable = [
        'id_kandidat',
        'nama',
		'nik',
		'email',
		'telepon',
		'tanggal_anonimisasi'
    ];
    // @enddbml-sync:fillable

    // @dbml-sync:casts
    protected $casts = [
        'tanggal_anonimisasi' => 'datetime'
    ];
    // @enddbml-sync:casts

    // @dbml-sync:relations
    public function lamarans()
    {
        return $this->hasMany(Lamaran::class, 'id_kandidat', 'id_kandidat');
    }

    // @enddbml-sync:relations
}