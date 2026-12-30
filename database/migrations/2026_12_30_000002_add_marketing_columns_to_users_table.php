<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('marketing_opt_in')->default(false)->index()->after('membership_tier');
            $table->timestamp('marketing_opt_in_at_utc')->nullable()->after('marketing_opt_in');
            $table->timestamp('marketing_unsubscribed_at_utc')->nullable()->after('marketing_opt_in_at_utc');
            $table->timestamp('last_login_at_utc')->nullable()->index()->after('marketing_unsubscribed_at_utc');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['marketing_opt_in']);
            $table->dropIndex(['last_login_at_utc']);
            $table->dropColumn([
                'marketing_opt_in',
                'marketing_opt_in_at_utc',
                'marketing_unsubscribed_at_utc',
                'last_login_at_utc',
            ]);
        });
    }
};
