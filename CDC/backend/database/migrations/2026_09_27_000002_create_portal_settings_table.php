<?php

use App\Services\SettingsService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Setting groups stored with their defaults from the start (values live in SettingsService::DEFAULTS). */
    private const GROUPS = ['reminders.', 'mail.pool_strategy', 'rules.', 'login_logs.', 'mis.api.'];

    /**
     * Run the migrations: the table, then a row for every setting in GROUPS that has a default, so the Settings
     * page and the scheduled commands read real rows.
     */
    public function up(): void
    {
        Schema::create('portal_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value');
            $table->timestamps();
        });

        $now = now();
        foreach ($this->defaults() as $key => $value) {
            DB::table('portal_settings')->insert([
                'key' => $key,
                'value' => json_encode($value),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('portal_settings');
    }

    /** @return array<string, mixed> key => default, without the keys whose default is "not set" (null) */
    private function defaults(): array
    {
        return array_filter(
            SettingsService::DEFAULTS,
            fn (mixed $value, string $key) => $value !== null
                && collect(self::GROUPS)->contains(fn (string $group) => str_starts_with($key, $group)),
            ARRAY_FILTER_USE_BOTH
        );
    }
};
