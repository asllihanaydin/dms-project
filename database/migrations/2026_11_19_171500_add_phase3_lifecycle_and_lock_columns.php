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
        Schema::table('documents', function (Blueprint $table) {
            if (!Schema::hasColumn('documents', 'locked_at')) {
                $table->timestamp('locked_at')->nullable()->after('locked_by');
            }
            if (!Schema::hasColumn('documents', 'auto_publish_on_approval')) {
                $table->boolean('auto_publish_on_approval')->default(true)->after('status');
            }
        });

        Schema::table('document_approvals', function (Blueprint $table) {
            if (!Schema::hasColumn('document_approvals', 'role_type')) {
                $table->string('role_type', 20)->default('approver')->after('step_order');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('document_approvals', function (Blueprint $table) {
            if (Schema::hasColumn('document_approvals', 'role_type')) {
                $table->dropColumn('role_type');
            }
        });

        Schema::table('documents', function (Blueprint $table) {
            if (Schema::hasColumn('documents', 'auto_publish_on_approval')) {
                $table->dropColumn('auto_publish_on_approval');
            }
            if (Schema::hasColumn('documents', 'locked_at')) {
                $table->dropColumn('locked_at');
            }
        });
    }
};
