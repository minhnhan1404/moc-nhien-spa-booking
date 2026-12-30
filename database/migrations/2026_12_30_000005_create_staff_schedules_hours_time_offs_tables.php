<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_profiles', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->after('role_title');
            $table->text('bio')->nullable()->after('phone');
            $table->unsignedSmallInteger('sort_order')->default(0)->after('initials');
            $table->unique(['business_id', 'user_id'], 'staff_profiles_business_user_unique');
        });

        Schema::create('staff_service', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->foreignId('staff_profile_id')->constrained('staff_profiles')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->primary(['staff_profile_id', 'service_id']);
        });

        Schema::create('business_hours', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 0=Sun ... 6=Sat
            $table->boolean('is_open')->default(true);
            $table->time('open_time')->nullable();
            $table->time('close_time')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'day_of_week'], 'business_hours_business_dow_unique');
        });

        Schema::create('staff_schedules', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('staff_profile_id')->constrained('staff_profiles')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 0=Sun ... 6=Sat
            $table->boolean('is_working')->default(true);
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->time('break_start_time')->nullable();
            $table->time('break_end_time')->nullable();
            $table->timestamps();

            $table->unique(['staff_profile_id', 'day_of_week'], 'staff_schedules_staff_dow_unique');
        });

        Schema::create('time_offs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_profile_id')->nullable()->constrained('staff_profiles')->cascadeOnDelete();
            $table->dateTime('start_at_utc');
            $table->dateTime('end_at_utc');
            $table->string('reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'start_at_utc', 'end_at_utc'], 'time_offs_business_range_idx');
            $table->index(['staff_profile_id', 'start_at_utc', 'end_at_utc'], 'time_offs_staff_range_idx');
        });

        // Backfill existing data so current slots keep working immediately after migrate.
        $now = now('UTC');
        $businesses = DB::table('businesses')->get(['id']);
        foreach ($businesses as $business) {
            for ($dow = 0; $dow <= 6; $dow++) {
                DB::table('business_hours')->insertOrIgnore([
                    'business_id' => $business->id,
                    'day_of_week' => $dow,
                    'is_open' => true,
                    'open_time' => '08:30:00',
                    'close_time' => '21:00:00',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $staffIds = DB::table('staff_profiles')->where('business_id', $business->id)->pluck('id');
            $serviceIds = DB::table('services')->where('business_id', $business->id)->pluck('id');

            foreach ($staffIds as $staffId) {
                for ($dow = 0; $dow <= 6; $dow++) {
                    DB::table('staff_schedules')->insertOrIgnore([
                        'staff_profile_id' => $staffId,
                        'day_of_week' => $dow,
                        'is_working' => true,
                        'start_time' => '08:30:00',
                        'end_time' => '21:00:00',
                        'break_start_time' => null,
                        'break_end_time' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                foreach ($serviceIds as $serviceId) {
                    DB::table('staff_service')->insertOrIgnore([
                        'staff_profile_id' => $staffId,
                        'service_id' => $serviceId,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('time_offs');
        Schema::dropIfExists('staff_schedules');
        Schema::dropIfExists('business_hours');
        Schema::dropIfExists('staff_service');

        Schema::table('staff_profiles', function (Blueprint $table) {
            $table->dropUnique('staff_profiles_business_user_unique');
            $table->dropColumn(['phone', 'bio', 'sort_order']);
        });
    }
};
