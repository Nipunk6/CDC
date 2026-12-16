<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Upgrade 3.9: the portal menus, per role, filled from config/menus.php. Super admins turn items on or off; the
 * portal shows only items that are on, and the API refuses a turned-off page's own endpoints.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->string('role', 20);
            $table->string('key', 60);
            $table->string('section', 60);
            $table->string('label', 80);
            $table->string('href', 120);
            $table->string('icon', 40);
            $table->string('permission', 40)->nullable();
            $table->boolean('exact')->default(false);
            $table->boolean('locked')->default(false);
            $table->json('api')->nullable();
            $table->unsignedSmallInteger('sort');
            $table->boolean('enabled')->default(true);
            $table->timestamps();

            $table->unique(['role', 'key']);
            $table->index(['role', 'enabled', 'sort']);
        });

        $now = now();
        $rows = [];
        foreach (config('menus.roles') as $role => $sections) {
            $sort = 0;
            foreach ($sections as $section => $items) {
                foreach ($items as $item) {
                    $rows[] = ['role' => $role, 'section' => $section, 'sort' => $sort += 10, 'enabled' => true,
                        'api' => json_encode($item['api']), 'created_at' => $now, 'updated_at' => $now] + $item;
                }
            }
        }
        DB::table('menu_items')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
