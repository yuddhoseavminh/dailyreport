<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_reports', function (Blueprint $table) {
            $table->id();
            $table->date('report_date');
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->decimal('sales_revenue', 14, 2);
            $table->string('revenue_currency', 3);
            $table->unsignedInteger('total_receipts');
            $table->unsignedInteger('online_receipts');
            $table->text('note')->nullable();
            $table->timestamps();
            $table->unique(['branch_id', 'report_date']);
            $table->index('report_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_reports');
    }
};
