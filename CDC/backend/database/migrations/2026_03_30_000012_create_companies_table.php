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
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name')->index();
            $table->string('industry')->nullable();
            $table->string('sector')->nullable();
            $table->string('logo_path')->nullable(); // path on the public disk
            $table->json('head_talent_contact')->nullable();
            $table->json('primary_contact')->nullable();
            $table->json('secondary_contact')->nullable();
            $table->string('website')->nullable();
            $table->text('postal_address')->nullable();
            $table->unsignedInteger('employee_count')->nullable();
            $table->string('hr_name');
            $table->string('hr_designation')->nullable();
            $table->string('hr_email')->unique();
            $table->string('hr_phone')->nullable();
            $table->string('hr_alt_phone')->nullable();
            $table->timestamps();
            $table->string('category_org_type')->nullable()->comment('Category or Organization Type');
            $table->date('date_of_establishment')->nullable()->comment('Date of Establishment');
            $table->string('annual_turnover')->nullable()->comment('Annual Turnover (NIRF)');
            $table->text('linkedin_url')->nullable()->comment('Social Media / LinkedIn URL');
            $table->json('industry_sector_tags')->nullable()->comment('Industry Sector Tags (multi-select)');
            $table->string('mnc_hq_country_city')->nullable()->comment('If MNC — HQ Country/City');
            $table->text('nature_of_business')->nullable()->comment('Nature of Business');
            $table->longText('company_description')->nullable()->comment('Company Description (rich text)');
        });

        Schema::table('users', function (Blueprint $table) {
            // users.company_id is defined with the users table; its foreign key needs companies to exist.
            $table->foreign('company_id')->references('id')->on('companies')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['company_id']);
        });

        Schema::dropIfExists('companies');
    }
};
