<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('part_request_items', function (Blueprint $table) {
            $table->string('procurement_name', 200)->nullable();
            $table->unsignedInteger('procurement_qty')->nullable();
            $table->decimal('customer_unit_price', 16, 2)->nullable();
            $table->unsignedBigInteger('quote_line_id')->nullable();
        });
        Schema::table('part_requests', function (Blueprint $table) {
            $table->string('vendor_draft_id')->nullable();
            $table->string('vendor_name', 200)->nullable();
            $table->string('vendor_email')->nullable();
            $table->string('customer_email')->nullable();
            $table->string('processing_mail_status')->nullable();
            $table->text('procurement_error')->nullable();
            $table->string('quote_price_hash', 64)->nullable();
            $table->decimal('quote_freight', 16, 2)->nullable();
            $table->decimal('quote_tax_rate', 5, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('part_request_items', function (Blueprint $table) {
            $table->dropColumn(['procurement_name', 'procurement_qty', 'customer_unit_price', 'quote_line_id']);
        });
        Schema::table('part_requests', function (Blueprint $table) {
            $table->dropColumn(['vendor_draft_id', 'vendor_name', 'vendor_email', 'customer_email',
                'processing_mail_status', 'procurement_error', 'quote_price_hash', 'quote_freight', 'quote_tax_rate']);
        });
    }
};
