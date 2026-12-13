<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('chat_id', 50)->unique();
            $table->string('type', 20);
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete();
            $table->json('report_types');
            $table->boolean('send_excel')->default(true);
            $table->boolean('send_pdf')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['type', 'is_active']);
            $table->index('branch_id');
        });

        Schema::create('telegram_logs', function (Blueprint $table) {
            $table->id();
            // type|period|branch|group: guarantees a report is never delivered twice.
            $table->string('dedupe_key', 191)->unique();
            $table->foreignId('telegram_group_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('chat_id', 50);
            $table->string('notification_type', 30);
            $table->string('period', 20);
            $table->string('status', 20)->default('PENDING');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->json('message_ids')->nullable();
            $table->text('error')->nullable();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['notification_type', 'period']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('report_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->unique();
            $table->string('name', 100);
            $table->string('run_time', 5);
            $table->string('timezone', 50)->default('Asia/Phnom_Penh');
            $table->boolean('is_active')->default(true);
            $table->string('last_period', 20)->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->string('last_status', 20)->nullable();
            $table->text('last_message')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 50);
            $table->string('auditable_type', 100)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->string('description')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['auditable_type', 'auditable_id']);
            $table->index(['action', 'created_at']);
            $table->index('created_at');
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('report_schedules');
        Schema::dropIfExists('telegram_logs');
        Schema::dropIfExists('telegram_groups');
    }
};
