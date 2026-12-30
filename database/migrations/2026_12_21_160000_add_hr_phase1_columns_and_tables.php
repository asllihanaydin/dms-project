<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Belgelerde İlgili Personel (Özlük Sahibi) bağı
        // Not: MariaDB 10.4'te FULLTEXT indeksli documents tablosunun yeniden kopyalanmasını önlemek için
        // kolon tablo sonuna (INSTANT) eklenir, indeks ve FK ayrıca INPLACE uygulanır.
        if (Schema::hasTable('documents')) {
            if (!Schema::hasColumn('documents', 'subject_user_id')) {
                Schema::table('documents', function (Blueprint $table) {
                    $table->unsignedBigInteger('subject_user_id')->nullable();
                });
            }

            if (!Schema::hasIndex('documents', 'documents_subject_user_id_idx')) {
                Schema::table('documents', function (Blueprint $table) {
                    $table->index('subject_user_id', 'documents_subject_user_id_idx');
                });
            }
        }

        // 2. Dış Paydaştan Belge Talepleri — KVKK Aydınlatma Onayı & Mevcut Personel Bağı
        if (Schema::hasTable('external_document_requests')) {
            Schema::table('external_document_requests', function (Blueprint $table) {
                if (!Schema::hasColumn('external_document_requests', 'subject_user_id')) {
                    $table->foreignId('subject_user_id')
                        ->nullable()
                        ->after('related_department_id')
                        ->constrained('users')
                        ->nullOnDelete();
                }
                if (!Schema::hasColumn('external_document_requests', 'require_kvkk_consent')) {
                    $table->boolean('require_kvkk_consent')->default(false)->after('note');
                }
                if (!Schema::hasColumn('external_document_requests', 'kvkk_consent_text')) {
                    $table->text('kvkk_consent_text')->nullable()->after('require_kvkk_consent');
                }
            });
        }

        if (Schema::hasTable('external_document_request_submissions')) {
            Schema::table('external_document_request_submissions', function (Blueprint $table) {
                if (!Schema::hasColumn('external_document_request_submissions', 'kvkk_consented_at')) {
                    $table->timestamp('kvkk_consented_at')->nullable()->after('uploader_note');
                }
                if (!Schema::hasColumn('external_document_request_submissions', 'kvkk_consent_version')) {
                    $table->string('kvkk_consent_version', 64)->nullable()->after('kvkk_consented_at');
                }
            });
        }

        // 3. Gelişmiş Okudum/Anladım & Tebliğ–Tebellüğ Kampanyaları
        if (!Schema::hasTable('document_acknowledgment_campaigns')) {
            Schema::create('document_acknowledgment_campaigns', function (Blueprint $table) {
                $table->id();
                $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
                $table->foreignId('document_version_id')->constrained('document_versions')->cascadeOnDelete();
                $table->string('title', 255)->nullable();
                $table->string('target_type', 32)->default('mixed'); // all_company, departments, groups, users, mixed
                $table->json('target_config')->nullable();
                $table->text('note')->nullable();
                $table->date('due_date')->nullable();
                $table->unsignedSmallInteger('auto_remind_days')->nullable();
                $table->boolean('escalate_to_manager')->default(false);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['document_id', 'document_version_id', 'is_active'], 'doc_ack_camp_doc_ver_active_idx');
            });
        }

        // 4. Bireysel Okudum/Anladım & Tebliğ Kayıtları
        if (!Schema::hasTable('document_acknowledgments')) {
            Schema::create('document_acknowledgments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('campaign_id')
                    ->nullable()
                    ->constrained('document_acknowledgment_campaigns')
                    ->nullOnDelete();
                $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
                $table->foreignId('document_version_id')->constrained('document_versions')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('status', 20)->default('pending'); // pending, acknowledged
                $table->date('due_date')->nullable();
                $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('assigned_at')->nullable();
                $table->timestamp('acknowledged_at')->nullable();
                $table->string('acknowledgment_ip', 45)->nullable();
                $table->string('acknowledgment_user_agent', 500)->nullable();
                $table->string('acknowledgment_note', 500)->nullable();
                $table->unsignedSmallInteger('reminder_count')->default(0);
                $table->timestamp('last_reminded_at')->nullable();
                $table->timestamp('escalated_at')->nullable();
                $table->timestamps();

                $table->unique(['document_id', 'document_version_id', 'user_id'], 'doc_ack_unique_doc_ver_user');
                $table->index(['user_id', 'status', 'due_date'], 'doc_ack_user_status_idx');
                $table->index(['status', 'due_date', 'last_reminded_at'], 'doc_ack_cron_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_acknowledgments');
        Schema::dropIfExists('document_acknowledgment_campaigns');

        if (Schema::hasTable('external_document_request_submissions')) {
            Schema::table('external_document_request_submissions', function (Blueprint $table) {
                if (Schema::hasColumn('external_document_request_submissions', 'kvkk_consent_version')) {
                    $table->dropColumn('kvkk_consent_version');
                }
                if (Schema::hasColumn('external_document_request_submissions', 'kvkk_consented_at')) {
                    $table->dropColumn('kvkk_consented_at');
                }
            });
        }

        if (Schema::hasTable('external_document_requests')) {
            Schema::table('external_document_requests', function (Blueprint $table) {
                if (Schema::hasColumn('external_document_requests', 'kvkk_consent_text')) {
                    $table->dropColumn('kvkk_consent_text');
                }
                if (Schema::hasColumn('external_document_requests', 'require_kvkk_consent')) {
                    $table->dropColumn('require_kvkk_consent');
                }
                if (Schema::hasColumn('external_document_requests', 'subject_user_id')) {
                    $table->dropConstrainedForeignId('subject_user_id');
                }
            });
        }

        if (Schema::hasTable('documents')) {
            Schema::table('documents', function (Blueprint $table) {
                if (Schema::hasIndex('documents', 'documents_subject_user_id_idx')) {
                    $table->dropIndex('documents_subject_user_id_idx');
                }
                if (Schema::hasColumn('documents', 'subject_user_id')) {
                    $table->dropColumn('subject_user_id');
                }
            });
        }
    }
};
