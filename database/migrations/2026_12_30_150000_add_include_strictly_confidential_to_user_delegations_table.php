<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_delegations') && !Schema::hasColumn('user_delegations', 'include_strictly_confidential')) {
            Schema::table('user_delegations', function (Blueprint $table) {
                $table->boolean('include_strictly_confidential')
                    ->default(false)
                    ->after('reason')
                    ->comment('Vekil kişinin Çok Gizli / Kasa Korumalı belgelere erişim ve onay yetkisi dahil mi?');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('user_delegations') && Schema::hasColumn('user_delegations', 'include_strictly_confidential')) {
            Schema::table('user_delegations', function (Blueprint $table) {
                $table->dropColumn('include_strictly_confidential');
            });
        }
    }
};
