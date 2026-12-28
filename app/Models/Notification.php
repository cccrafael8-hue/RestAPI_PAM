<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    protected $guarded = [];

    const UPDATED_AT = null;

    protected $casts = ["is_read" => "boolean"];
}
