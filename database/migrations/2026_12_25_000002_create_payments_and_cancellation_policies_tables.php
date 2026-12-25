<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->string('type', 16); // deposit | refund
            $table->string('status', 16)->index(); // pending | succeeded | failed
            $table->unsignedInteger('amount'); // matches bookings.deposit_amount
            $table->string('provider', 32);
            $table->string('gateway_ref', 128)->nullable()->index();
            $table->string('idempotency_key', 128)->unique();
            $table->dateTime('paid_at_utc')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['booking_id', 'type', 'status'], 'payments_booking_type_status_idx');
        });

        Schema::create('cancellation_policies', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('full_refund_hours_before')->default(24);
            $table->unsignedTinyInteger('full_refund_percent')->default(100);
            $table->unsignedSmallInteger('partial_refund_hours_before')->default(6);
            $table->unsignedTinyInteger('partial_refund_percent')->default(50);
            $table->unsignedTinyInteger('late_cancel_refund_percent')->default(0);
            $table->unsignedTinyInteger('max_reschedules')->default(1);
            $table->unsignedSmallInteger('reschedule_hours_before')->default(12);
            $table->boolean('is_default')->default(true);
            $table->timestamps();

            $table->unique(['business_id', 'name'], 'cancellation_policies_business_name_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cancellation_policies');
        Schema::dropIfExists('payments');
    }
};
