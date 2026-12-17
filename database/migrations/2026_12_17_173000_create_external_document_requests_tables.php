<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('external_document_requests')) {
            Schema::create('external_document_requests', function (Blueprint $table) {
                $table->id();
                $table->string('token', 64)->unique();
                $table->string('title');
                $table->foreignId('folder_id')->constrained('folders')->cascadeOnDelete();
                $table->foreignId('document_type_id')->nullable()->constrained('document_types')->nullOnDelete();
                $table->foreignId('related_department_id')->nullable()->constrained('departments')->nullOnDelete();
                $table->string('privacy_level', 64)->default('confidential');
                $table->string('recipient_name')->nullable();
                $table->string('recipient_email');
                $table->text('note')->nullable();
                $table->json('requested_items')->nullable();
                $table->string('access_pin')->nullable();
                $table->text('access_pin_encrypted')->nullable();
                $table->unsignedInteger('max_files')->default(20);
                $table->unsignedInteger('uploaded_count')->default(0);
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('revoke_reason')->nullable();
                $table->timestamp('last_accessed_at')->nullable();
                $table->string('last_accessed_ip', 45)->nullable();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->index(['created_by', 'created_at'], 'ext_doc_req_creator_created_idx');
                $table->index(['folder_id', 'revoked_at'], 'ext_doc_req_folder_revoked_idx');
            });
        }

        if (!Schema::hasTable('external_document_request_submissions')) {
            Schema::create('external_document_request_submissions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('request_id')->constrained('external_document_requests')->cascadeOnDelete();
                $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
                $table->string('requested_item_label')->nullable();
                $table->string('original_file_name');
                $table->string('uploader_name')->nullable();
                $table->text('uploader_note')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 500)->nullable();
                $table->timestamps();

                $table->index(['request_id', 'created_at'], 'ext_doc_req_sub_req_created_idx');
            });
        } else {
            Schema::table('external_document_request_submissions', function (Blueprint $table) {
                $existing = \Illuminate\Support\Facades\DB::select("SHOW INDEX FROM external_document_request_submissions WHERE Key_name = 'ext_doc_req_sub_req_created_idx'");
                if (empty($existing)) {
                    $table->index(['request_id', 'created_at'], 'ext_doc_req_sub_req_created_idx');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('external_document_request_submissions');
        Schema::dropIfExists('external_document_requests');
    }
};
