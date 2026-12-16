<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('application_categories')->insertOrIgnore(['name' => 'Recherche et navigation']);
    }
};
