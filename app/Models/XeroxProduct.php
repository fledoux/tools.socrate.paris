<?php

namespace App\Models;

use Database\Factories\XeroxProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['reference', 'name'])]
class XeroxProduct extends Model
{
    /** @use HasFactory<XeroxProductFactory> */
    use HasFactory;
}
