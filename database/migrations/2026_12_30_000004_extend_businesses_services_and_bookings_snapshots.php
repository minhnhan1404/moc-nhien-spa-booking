<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('address', 255)->nullable()->after('tagline');
            $table->string('phone', 30)->nullable()->after('address');
            $table->unsignedSmallInteger('booking_advance_days')->default(14)->after('policy_text');
            $table->unsignedSmallInteger('slot_interval_minutes')->default(30)->after('booking_advance_days');
            $table->unsignedSmallInteger('hold_minutes')->default(15)->after('slot_interval_minutes');
            $table->unsignedTinyInteger('max_bookings_per_staff_slot')->default(1)->after('hold_minutes');
            $table->boolean('allow_staff_selection')->default(true)->after('max_bookings_per_staff_slot');
            $table->text('guide_before_booking')->nullable()->after('allow_staff_selection');
            $table->text('guide_after_booking')->nullable()->after('guide_before_booking');
        });

        Schema::create('service_categories', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('slug', 120);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['business_id', 'slug'], 'service_categories_business_slug_unique');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('business_id')->constrained('service_categories')->nullOnDelete();
            $table->string('code', 40)->nullable()->after('category_id');
            $table->string('short_description', 255)->nullable()->after('name');
            $table->string('image_path', 255)->nullable()->after('description');
            $table->string('status', 20)->default('active')->index()->after('image_path');
            $table->unsignedSmallInteger('sort_order')->default(0)->after('status');
            $table->unsignedInteger('surcharge_amount')->default(0)->after('price');
            $table->text('terms_note')->nullable()->after('deposit_value');
            $table->text('cancellation_note')->nullable()->after('terms_note');
            $table->boolean('allow_staff_selection')->default(true)->after('cancellation_note');

            $table->unique(['business_id', 'code'], 'services_business_code_unique');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('service_name_snapshot', 150)->nullable()->after('service_id');
            $table->unsignedSmallInteger('service_duration_snapshot')->nullable()->after('service_name_snapshot');
            $table->unsignedSmallInteger('service_buffer_before_snapshot')->nullable()->after('service_duration_snapshot');
            $table->unsignedSmallInteger('service_buffer_after_snapshot')->nullable()->after('service_buffer_before_snapshot');
            $table->unsignedInteger('service_unit_price_snapshot')->nullable()->after('service_buffer_after_snapshot');
            $table->unsignedInteger('service_deposit_snapshot')->nullable()->after('service_unit_price_snapshot');
        });

        // Sync existing services status with is_active.
        DB::table('services')->where('is_active', false)->update(['status' => 'hidden']);

        // Backfill snapshots for existing bookings without deleting data.
        $existingBookings = DB::table('bookings')
            ->join('services', 'bookings.service_id', '=', 'services.id')
            ->whereNull('bookings.service_name_snapshot')
            ->select([
                'bookings.id',
                'bookings.deposit_amount',
                'services.name as s_name',
                'services.duration_minutes as s_duration',
                'services.buffer_before_minutes as s_buf_before',
                'services.buffer_after_minutes as s_buf_after',
                'services.price as s_price',
            ])
            ->get();

        foreach ($existingBookings as $row) {
            DB::table('bookings')->where('id', $row->id)->update([
                'service_name_snapshot' => $row->s_name,
                'service_duration_snapshot' => $row->s_duration,
                'service_buffer_before_snapshot' => $row->s_buf_before,
                'service_buffer_after_snapshot' => $row->s_buf_after,
                'service_unit_price_snapshot' => $row->s_price,
                'service_deposit_snapshot' => $row->deposit_amount,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn([
                'service_name_snapshot',
                'service_duration_snapshot',
                'service_buffer_before_snapshot',
                'service_buffer_after_snapshot',
                'service_unit_price_snapshot',
                'service_deposit_snapshot',
            ]);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropUnique('services_business_code_unique');
            $table->dropConstrainedForeignId('category_id');
            $table->dropColumn([
                'code',
                'short_description',
                'image_path',
                'status',
                'sort_order',
                'surcharge_amount',
                'terms_note',
                'cancellation_note',
                'allow_staff_selection',
            ]);
        });

        Schema::dropIfExists('service_categories');

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn([
                'address',
                'phone',
                'booking_advance_days',
                'slot_interval_minutes',
                'hold_minutes',
                'max_bookings_per_staff_slot',
                'allow_staff_selection',
                'guide_before_booking',
                'guide_after_booking',
            ]);
        });
    }
};
