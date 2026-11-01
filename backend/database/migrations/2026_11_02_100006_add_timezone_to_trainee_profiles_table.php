<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * IANA timezone identifier used for schedule day boundaries (PRODUCT_DECISIONS_R1 #1).
     * Validity is enforced by the profile update request (the list is not stable enough for a CHECK).
     * Existing profiles are backfilled from users.timezone when it is a valid, non-default ('UTC') zone.
     */
    public function up(): void
    {
        $default = (string) config('app.default_user_timezone', 'Africa/Cairo');

        Schema::table('trainee_profiles', function (Blueprint $table) use ($default) {
            $table->string('timezone', 64)->default($default)->after('user_id');
        });

        $valid = array_flip(timezone_identifiers_list());

        DB::table('trainee_profiles')
            ->join('users', 'users.id', '=', 'trainee_profiles.user_id')
            ->select(['trainee_profiles.id as profile_id', 'users.timezone as user_timezone'])
            ->chunkById(500, function ($rows) use ($valid) {
                foreach ($rows as $row) {
                    $zone = $row->user_timezone;

                    if ($zone !== null && $zone !== 'UTC' && isset($valid[$zone])) {
                        DB::table('trainee_profiles')->where('id', $row->profile_id)->update(['timezone' => $zone]);
                    }
                }
            }, 'trainee_profiles.id', 'profile_id');
    }

    public function down(): void
    {
        $default = (string) config('app.default_user_timezone', 'Africa/Cairo');

        if (DB::table('trainee_profiles')->where('timezone', '<>', $default)->exists()) {
            throw new RuntimeException('Refusing to drop trainee_profiles.timezone: profiles with a chosen timezone exist.');
        }

        Schema::table('trainee_profiles', function (Blueprint $table) {
            $table->dropColumn('timezone');
        });
    }
};
