<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bookings', 'internal_note')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->text('internal_note')->nullable()->after('deposit_amount');
            });
        }

        if (! Schema::hasTable('admin_notifications')) {
            Schema::create('admin_notifications', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->id();
                $table->foreignId('business_id')->constrained()->cascadeOnDelete();
                $table->string('type', 50)->index();
                $table->string('title', 150);
                $table->string('body', 500);
                $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
                $table->string('target_url', 255)->nullable();
                $table->string('dedupe_key', 120)->nullable()->unique();
                $table->dateTime('read_at_utc')->nullable()->index();
                $table->foreignId('read_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['business_id', 'read_at_utc', 'created_at'], 'admin_notif_business_read_created_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_notifications');

        if (Schema::hasColumn('bookings', 'internal_note')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->dropColumn('internal_note');
            });
        }
    }
};
