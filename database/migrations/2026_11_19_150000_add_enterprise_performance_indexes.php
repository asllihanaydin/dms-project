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
            if (!Schema::hasIndex('documents', 'documents_status_privacy_dept_idx')) {
                $table->index(['status', 'privacy_level', 'related_department_id'], 'documents_status_privacy_dept_idx');
            }
            if (!Schema::hasIndex('documents', 'documents_folder_status_deleted_idx')) {
                $table->index(['folder_id', 'status', 'deleted_at'], 'documents_folder_status_deleted_idx');
            }
            if (!Schema::hasIndex('documents', 'documents_expire_at_idx')) {
                $table->index('expire_at', 'documents_expire_at_idx');
            }
            if (!Schema::hasIndex('documents', 'documents_title_idx')) {
                $table->index('title', 'documents_title_idx');
            }
            if (!Schema::hasIndex('documents', 'documents_ocr_text_fulltext')) {
                $table->fullText('ocr_text', 'documents_ocr_text_fulltext');
            }
        });

        Schema::table('document_versions', function (Blueprint $table) {
            if (!Schema::hasIndex('document_versions', 'doc_versions_doc_current_idx')) {
                $table->index(['document_id', 'is_current'], 'doc_versions_doc_current_idx');
            }
        });

        Schema::table('document_approvals', function (Blueprint $table) {
            if (!Schema::hasIndex('document_approvals', 'doc_approvals_doc_status_step_idx')) {
                $table->index(['document_id', 'status', 'step_order'], 'doc_approvals_doc_status_step_idx');
            }
            if (!Schema::hasIndex('document_approvals', 'doc_approvals_user_status_idx')) {
                $table->index(['user_id', 'status'], 'doc_approvals_user_status_idx');
            }
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            if (!Schema::hasIndex('audit_logs', 'audit_logs_event_created_idx')) {
                $table->index(['event', 'created_at'], 'audit_logs_event_created_idx');
            }
            if (!Schema::hasIndex('audit_logs', 'audit_logs_user_created_idx')) {
                $table->index(['user_id', 'created_at'], 'audit_logs_user_created_idx');
            }
        });

        Schema::table('tasks', function (Blueprint $table) {
            if (!Schema::hasIndex('tasks', 'tasks_template_status_stage_idx')) {
                $table->index(['process_template_id', 'status', 'current_stage_id'], 'tasks_template_status_stage_idx');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            if (Schema::hasIndex('documents', 'documents_ocr_text_fulltext')) {
                $table->dropFullText('documents_ocr_text_fulltext');
            }
            if (Schema::hasIndex('documents', 'documents_title_idx')) {
                $table->dropIndex('documents_title_idx');
            }
            if (Schema::hasIndex('documents', 'documents_expire_at_idx')) {
                $table->dropIndex('documents_expire_at_idx');
            }
            if (Schema::hasIndex('documents', 'documents_folder_status_deleted_idx')) {
                $table->dropIndex('documents_folder_status_deleted_idx');
            }
            if (Schema::hasIndex('documents', 'documents_status_privacy_dept_idx')) {
                $table->dropIndex('documents_status_privacy_dept_idx');
            }
        });

        Schema::table('document_versions', function (Blueprint $table) {
            if (Schema::hasIndex('document_versions', 'doc_versions_doc_current_idx')) {
                $table->dropIndex('doc_versions_doc_current_idx');
            }
        });

        Schema::table('document_approvals', function (Blueprint $table) {
            if (Schema::hasIndex('document_approvals', 'doc_approvals_user_status_idx')) {
                $table->dropIndex('doc_approvals_user_status_idx');
            }
            if (Schema::hasIndex('document_approvals', 'doc_approvals_doc_status_step_idx')) {
                $table->dropIndex('doc_approvals_doc_status_step_idx');
            }
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            if (Schema::hasIndex('audit_logs', 'audit_logs_user_created_idx')) {
                $table->dropIndex('audit_logs_user_created_idx');
            }
            if (Schema::hasIndex('audit_logs', 'audit_logs_event_created_idx')) {
                $table->dropIndex('audit_logs_event_created_idx');
            }
        });

        Schema::table('tasks', function (Blueprint $table) {
            if (Schema::hasIndex('tasks', 'tasks_template_status_stage_idx')) {
                $table->dropIndex('tasks_template_status_stage_idx');
            }
        });
    }
};
