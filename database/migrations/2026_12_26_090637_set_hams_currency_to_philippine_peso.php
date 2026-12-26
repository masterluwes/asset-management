<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The HAMS hotels are in the Philippines, but Snipe-IT starts with US dollars, so costs were labelled "USD". */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->where('default_currency', 'USD')->update(['default_currency' => 'PHP']);
    }

    /** Not undone: a currency an administrator chose since then would be lost. */
    public function down(): void {}
};
