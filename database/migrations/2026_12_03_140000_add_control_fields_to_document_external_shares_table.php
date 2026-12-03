<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_external_shares', function (Blueprint $table) {
            if (!Schema::hasColumn('document_external_shares', 'access_pin')) {
                $table->string('access_pin')->nullable()->after('personal_note');
            }
            if (!Schema::hasColumn('document_external_shares', 'max_views')) {
                $table->unsignedInteger('max_views')->nullable()->after('access_pin');
            }
            if (!Schema::hasColumn('document_external_shares', 'view_count')) {
                $table->unsignedInteger('view_count')->default(0)->after('max_views');
            }
            if (!Schema::hasColumn('document_external_shares', 'download_count')) {
                $table->unsignedInteger('download_count')->default(0)->after('view_count');
            }
            if (!Schema::hasColumn('document_external_shares', 'last_accessed_at')) {
                $table->timestamp('last_accessed_at')->nullable()->after('download_count');
            }
            if (!Schema::hasColumn('document_external_shares', 'last_accessed_ip')) {
                $table->string('last_accessed_ip', 45)->nullable()->after('last_accessed_at');
            }
            if (!Schema::hasColumn('document_external_shares', 'revoked_at')) {
                $table->timestamp('revoked_at')->nullable()->after('expires_at');
            }
            if (!Schema::hasColumn('document_external_shares', 'revoked_by')) {
                $table->foreignId('revoked_by')->nullable()->after('revoked_at')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('document_external_shares', 'revoke_reason')) {
                $table->string('revoke_reason', 255)->nullable()->after('revoked_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('document_external_shares', function (Blueprint $table) {
            if (Schema::hasColumn('document_external_shares', 'revoked_by')) {
                $table->dropConstrainedForeignId('revoked_by');
            }

            $cols = array_filter([
                'access_pin',
                'max_views',
                'view_count',
                'download_count',
                'last_accessed_at',
                'last_accessed_ip',
                'revoked_at',
                'revoke_reason',
            ], fn (string $col) => Schema::hasColumn('document_external_shares', $col));

            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
