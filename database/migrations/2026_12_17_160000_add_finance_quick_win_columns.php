<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('document_types')) {
            Schema::table('document_types', function (Blueprint $table) {
                if (!Schema::hasColumn('document_types', 'skip_iso_stamp')) {
                    $table->boolean('skip_iso_stamp')->default(false)->after('is_form_based');
                }
                if (!Schema::hasColumn('document_types', 'expiry_notify_group_id')) {
                    $table->foreignId('expiry_notify_group_id')
                        ->nullable()
                        ->after('skip_iso_stamp')
                        ->constrained('user_groups')
                        ->nullOnDelete();
                }
            });
        }

        if (Schema::hasTable('document_versions')) {
            Schema::table('document_versions', function (Blueprint $table) {
                if (!Schema::hasColumn('document_versions', 'file_hash')) {
                    $table->string('file_hash', 64)->nullable()->index()->after('file_size');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('document_types')) {
            Schema::table('document_types', function (Blueprint $table) {
                if (Schema::hasColumn('document_types', 'expiry_notify_group_id')) {
                    $table->dropConstrainedForeignId('expiry_notify_group_id');
                }
                if (Schema::hasColumn('document_types', 'skip_iso_stamp')) {
                    $table->dropColumn('skip_iso_stamp');
                }
            });
        }

        if (Schema::hasTable('document_versions')) {
            Schema::table('document_versions', function (Blueprint $table) {
                if (Schema::hasColumn('document_versions', 'file_hash')) {
                    $table->dropIndex(['file_hash']);
                    $table->dropColumn('file_hash');
                }
            });
        }
    }
};
