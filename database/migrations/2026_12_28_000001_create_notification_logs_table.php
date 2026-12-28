<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32); // receipt | reminder_24h | reminder_2h
            $table->string('channel', 16)->default('mail');
            $table->string('recipient')->nullable();
            $table->dateTime('sent_at_utc');
            $table->timestamps();

            $table->unique(['booking_id', 'type'], 'notification_logs_booking_type_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
    }
};
