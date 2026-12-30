<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('tickets')->where('priority', 'low')->update(['priority' => '1']);
        DB::table('tickets')->where('priority', 'medium')->update(['priority' => '2']);
        DB::table('tickets')->where('priority', 'high')->update(['priority' => '3']);

        Schema::table('tickets', function (Blueprint $table): void {
            $table->unsignedTinyInteger('priority')->default(2)->change();
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->string('priority')->default('medium')->change();
        });

        DB::table('tickets')->where('priority', '1')->update(['priority' => 'low']);
        DB::table('tickets')->where('priority', '2')->update(['priority' => 'medium']);
        DB::table('tickets')->where('priority', '3')->update(['priority' => 'high']);
    }
};
