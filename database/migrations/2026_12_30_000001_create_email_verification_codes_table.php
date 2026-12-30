<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_verification_codes', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('code_hash', 64);
            $table->timestamp('expires_at_utc');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('sent_at_utc');
            $table->timestamp('consumed_at_utc')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'consumed_at_utc'], 'email_verification_codes_user_consumed_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_verification_codes');
    }
};
