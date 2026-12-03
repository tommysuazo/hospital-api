<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medical_result_translations', function (Blueprint $table) {
            $table->boolean('requires_review')->default(false);
        });

        // Earlier withdrawals had no way to record a translation review.
        DB::table('medical_results')->select('id')->whereNotNull('withdrawn_at')
            ->whereExists(fn (Builder $query) => $query->selectRaw('1')
                ->from('medical_result_translations')
                ->whereColumn('medical_result_id', 'medical_results.id')
                ->where('locale', 'es'))
            ->chunkById(500, function ($results): void {
                DB::table('medical_result_translations')->whereIn('medical_result_id', $results->pluck('id'))
                    ->where('locale', '!=', 'es')
                    ->update(['requires_review' => true]);
            });
    }

    public function down(): void
    {
        Schema::table('medical_result_translations', function (Blueprint $table) {
            $table->dropColumn('requires_review');
        });
    }
};
