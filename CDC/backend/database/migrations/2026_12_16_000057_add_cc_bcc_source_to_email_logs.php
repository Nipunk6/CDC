<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Upgrade 2.5: the email log records every recipient and what triggered the mail. `source` is the code that sent it
 * ("Class::method", or a name the caller gave); the super-admin Mail Log screen filters on it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_logs', function (Blueprint $table) {
            $table->json('cc')->nullable()->after('recipient_email');
            $table->json('bcc')->nullable()->after('cc');
            $table->string('source', 120)->nullable()->after('kind')->index();
        });
    }

    public function down(): void
    {
        Schema::table('email_logs', function (Blueprint $table) {
            $table->dropIndex(['source']);
            $table->dropColumn(['cc', 'bcc', 'source']);
        });
    }
};
