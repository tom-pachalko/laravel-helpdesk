<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Only guest tickets carry a tracking token. Customer-owned tickets (created in the
     * portal or claimed from a guest ticket) have none, so public tracking can never reach them.
     */
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->string('tracking_token')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('tickets')
            ->whereNull('tracking_token')
            ->orderBy('id')
            ->each(function (object $ticket): void {
                DB::table('tickets')
                    ->where('id', $ticket->id)
                    ->update(['tracking_token' => (string) Str::uuid()]);
            });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->string('tracking_token')->nullable(false)->change();
        });
    }
};
