<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // The issuer is kept beside the subject: a subject only means something at the
            // provider that issued it, so pointing the install at another provider leaves old
            // links unmatched instead of handing them to whoever holds that subject there.
            $table->text('oidc_issuer')->nullable();
            $table->text('oidc_sub')->nullable();
            $table->unique(['oidc_issuer', 'oidc_sub']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['oidc_issuer', 'oidc_sub']);
            $table->dropColumn(['oidc_issuer', 'oidc_sub']);
        });
    }
};
