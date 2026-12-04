<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reference_sequences', function (Blueprint $t) {
            $t->string('period', 7)->primary();
            $t->unsignedInteger('number')->default(0);
        });
        Schema::create('part_requests', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('submission_key', 64)->unique();
            $t->string('reference')->unique();
            $t->string('company');
            $t->string('pic');
            $t->text('address');
            $t->date('request_date');
            $t->string('unit_name');
            $t->string('unit_type');
            $t->string('status')->default('Baru');
            $t->unsignedInteger('revision')->default(0);
            $t->string('drive_file_id')->nullable();
            $t->timestamps();
        });
        Schema::create('part_request_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('part_request_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('position');
            $t->string('part_id');
            $t->string('part_name');
            $t->unsignedInteger('qty');
        });
        Schema::create('part_request_photos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('part_request_item_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('slot');
            $t->string('path');
            $t->string('thumbnail');
            $t->string('caption');
            $t->string('mime');
            $t->unsignedInteger('size');
        });
        Schema::create('request_revisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('part_request_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('number');
            $t->foreignId('user_id')->nullable()->constrained();
            $t->json('snapshot');
            $t->timestamps();
            $t->unique(['part_request_id', 'number']);
        });
        Schema::create('integration_deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('request_revision_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('document_status')->default('pending');
            $t->string('email_status')->default('pending');
            $t->string('drive_status')->default('pending');
            $t->string('message_id')->nullable();
            $t->text('error')->nullable();
            $t->timestamps();
        });
        Schema::create('google_connections', function (Blueprint $t) {
            $t->string('purpose')->primary();
            $t->text('refresh_token');
            $t->string('email');
            $t->string('folder_id')->nullable();
            $t->timestamps();
        });
        Schema::create('jobs', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->string('queue')->index();
            $t->longText('payload');
            $t->unsignedTinyInteger('attempts');
            $t->unsignedInteger('reserved_at')->nullable();
            $t->unsignedInteger('available_at');
            $t->unsignedInteger('created_at');
        });
    }

    public function down(): void
    {
        foreach (['jobs', 'google_connections', 'integration_deliveries', 'request_revisions', 'part_request_photos', 'part_request_items', 'part_requests', 'reference_sequences'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
