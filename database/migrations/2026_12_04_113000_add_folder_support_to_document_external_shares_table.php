<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_external_shares', function (Blueprint $table) {
            $table->unsignedBigInteger('document_id')->nullable()->change();

            if (!Schema::hasColumn('document_external_shares', 'folder_id')) {
                $table->foreignId('folder_id')
                    ->nullable()
                    ->after('document_id')
                    ->constrained('folders')
                    ->cascadeOnDelete();
            }

            if (!Schema::hasColumn('document_external_shares', 'include_subfolders')) {
                $table->boolean('include_subfolders')
                    ->default(true)
                    ->after('folder_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('document_external_shares', function (Blueprint $table) {
            if (Schema::hasColumn('document_external_shares', 'folder_id')) {
                $table->dropConstrainedForeignId('folder_id');
            }
            if (Schema::hasColumn('document_external_shares', 'include_subfolders')) {
                $table->dropColumn('include_subfolders');
            }
        });
    }
};
