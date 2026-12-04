<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('part_request_items', function (Blueprint $table) {
            $table->string('procurement_type', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('part_request_items', function (Blueprint $table) {
            $table->dropColumn('procurement_type');
        });
    }
};
