<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_external_shares', function (Blueprint $table) {
            if (!Schema::hasColumn('document_external_shares', 'access_pin_encrypted')) {
                $table->text('access_pin_encrypted')->nullable()->after('access_pin');
            }
        });
    }

    public function down(): void
    {
        Schema::table('document_external_shares', function (Blueprint $table) {
            if (Schema::hasColumn('document_external_shares', 'access_pin_encrypted')) {
                $table->dropColumn('access_pin_encrypted');
            }
        });
    }
};
