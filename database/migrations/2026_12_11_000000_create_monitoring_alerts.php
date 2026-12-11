<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monitoring_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->timestamp('detected_at');
            $table->timestamp('last_received_at');
            $table->decimal('measured_percent', 5, 2)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->index(['server_id', 'resolved_at']);
        });

        Schema::create('monitoring_alert_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitoring_alert_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('skipped_at')->nullable();
            $table->unique(['monitoring_alert_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitoring_alert_deliveries');
        Schema::dropIfExists('monitoring_alerts');
    }
};
