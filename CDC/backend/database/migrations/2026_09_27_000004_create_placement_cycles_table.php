<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('placement_cycles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('type', ['fulltime', 'internship']);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->enum('status', ['open', 'closed'])->default('open')->index();
            // A draft placement is hidden from students and takes no job profiles until published.
            $table->boolean('is_draft')->default(false);
            $table->json('allowed_programmes');
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('placement_cycles');
    }
};
