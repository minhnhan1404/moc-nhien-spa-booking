<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_point_logs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->string('event_type', 40); // booking_completed | manual_adjust
            $table->integer('points_delta');
            $table->unsignedInteger('balance_after');
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at_utc');
            $table->timestamps();

            $table->unique(['booking_id', 'event_type'], 'loyalty_point_logs_booking_event_unique');
            $table->index(['user_id', 'created_at_utc'], 'loyalty_point_logs_user_created_idx');
        });

        Schema::create('vouchers', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('discount_type', 20); // fixed | percent
            $table->unsignedBigInteger('discount_value');
            $table->unsignedBigInteger('max_discount_amount')->nullable();
            $table->unsignedBigInteger('min_order_amount')->default(0);
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('per_user_limit')->nullable()->default(1);
            $table->string('min_tier', 20)->nullable();
            $table->timestamp('starts_at_utc')->nullable();
            $table->timestamp('expires_at_utc')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['business_id', 'is_active', 'expires_at_utc'], 'vouchers_active_lookup_idx');
        });

        Schema::create('voucher_redemptions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('voucher_id')->constrained('vouchers')->restrictOnDelete();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_phone_normalized', 20)->nullable()->index();
            $table->unsignedBigInteger('discount_amount');
            $table->string('status', 20); // reserved | confirmed | released
            $table->timestamp('redeemed_at_utc');
            $table->timestamp('released_at_utc')->nullable();
            $table->timestamps();

            $table->unique('booking_id', 'voucher_redemptions_booking_unique');
            $table->index(['voucher_id', 'status'], 'voucher_redemptions_voucher_status_idx');
            $table->index(['voucher_id', 'user_id', 'status'], 'voucher_redemptions_voucher_user_status_idx');
            $table->index(['voucher_id', 'customer_phone_normalized', 'status'], 'voucher_redemptions_voucher_phone_status_idx');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedBigInteger('subtotal_amount')->nullable()->after('hold_expires_at');
            $table->unsignedBigInteger('discount_amount')->default(0)->after('subtotal_amount');
            $table->foreignId('voucher_id')->nullable()->after('discount_amount')->constrained('vouchers')->nullOnDelete();
            $table->string('voucher_code', 40)->nullable()->after('voucher_id');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voucher_id');
            $table->dropColumn(['subtotal_amount', 'discount_amount', 'voucher_code']);
        });

        Schema::dropIfExists('voucher_redemptions');
        Schema::dropIfExists('vouchers');
        Schema::dropIfExists('loyalty_point_logs');
    }
};
