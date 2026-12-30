<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_campaigns', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('subject', 180);
            $table->text('body');
            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->unsignedSmallInteger('inactive_days')->default(14);
            $table->string('min_tier', 20)->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->unsignedInteger('total_recipients')->default(0);
            $table->timestamp('queued_at_utc')->nullable();
            $table->timestamp('sent_at_utc')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('promo_campaign_logs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('campaign_id')->constrained('promo_campaigns')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('pending');
            $table->timestamp('sent_at_utc')->nullable();
            $table->string('error_message', 255)->nullable();
            $table->timestamps();

            $table->unique(['campaign_id', 'user_id'], 'promo_campaign_logs_campaign_user_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_campaign_logs');
        Schema::dropIfExists('promo_campaigns');
    }
};
