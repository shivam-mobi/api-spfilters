<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_notification_logs', function (Blueprint $table) {
            $table->id();
            $table->string('api_url', 500);
            $table->unsignedSmallInteger('status_code')->nullable()->index();
            $table->longText('req_payload')->nullable();
            $table->longText('res_payload')->nullable();
            $table->unsignedInteger('duration')->nullable()->comment('Duration in milliseconds');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_notification_logs');
    }
};
