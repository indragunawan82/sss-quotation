<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('part_request_items', function (Blueprint $table) {
            $table->string('unit_name')->nullable();
            $table->string('unit_type')->nullable();
        });
        DB::table('part_request_items')->orderBy('id')->chunkById(100, function ($items) {
            foreach ($items as $item) {
                $parent = DB::table('part_requests')->where('id', $item->part_request_id)->first();
                DB::table('part_request_items')->where('id', $item->id)->update([
                    'unit_name' => $parent->unit_name,
                    'unit_type' => $parent->unit_type,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('part_request_items', function (Blueprint $table) {
            $table->dropColumn(['unit_name', 'unit_type']);
        });
    }
};
