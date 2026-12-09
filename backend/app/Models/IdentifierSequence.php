<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IdentifierSequence extends Model
{
    protected $fillable = [
        'sequence_key',
        'prefix',
        'next_number',
        'pad_length',
    ];
}
