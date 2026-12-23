<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('company_id');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->foreignId('company_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        DB::table('tickets')
            ->whereNotNull('customer_id')
            ->orderBy('id')
            ->each(function (object $ticket): void {
                $companyId = DB::table('customers')
                    ->where('id', $ticket->customer_id)
                    ->value('company_id');

                if ($companyId !== null) {
                    DB::table('tickets')
                        ->where('id', $ticket->id)
                        ->update(['company_id' => $companyId]);
                }
            });
    }
};
