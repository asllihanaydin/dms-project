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
        // 1. Periyodik Gözden Geçirme (Review Date) Alanları
        Schema::table('documents', function (Blueprint $table) {
            if (!Schema::hasColumn('documents', 'review_at')) {
                $table->date('review_at')->nullable()->after('expire_at');
            }
            if (!Schema::hasColumn('documents', 'review_period_months')) {
                $table->unsignedSmallInteger('review_period_months')->nullable()->after('review_at');
            }
            if (!Schema::hasColumn('documents', 'last_review_reminded_at')) {
                $table->timestamp('last_review_reminded_at')->nullable()->after('review_period_months');
            }
            if (!Schema::hasIndex('documents', 'documents_review_at_idx')) {
                $table->index('review_at', 'documents_review_at_idx');
            }
        });

        // 2. Doküman İlişkileri (Üst/Alt Belge, Referans, İlgili Belge) Tablosu
        if (!Schema::hasTable('document_relations')) {
            Schema::create('document_relations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('source_document_id')->constrained('documents')->cascadeOnDelete();
                $table->foreignId('target_document_id')->constrained('documents')->cascadeOnDelete();
                $table->string('relation_type', 30)->default('related'); // parent, child, reference, related
                $table->string('note', 500)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['source_document_id', 'target_document_id', 'relation_type'], 'doc_relations_unique_idx');
            });
        }

        // 3. Kayıtlı Arama Filtreleri (Saved Filters) Tablosu
        if (!Schema::hasTable('saved_filters')) {
            Schema::create('saved_filters', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('name', 120);
                $table->string('module', 40)->default('documents');
                $table->json('filters');
                $table->timestamps();

                $table->index(['user_id', 'module'], 'saved_filters_user_module_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('saved_filters');
        Schema::dropIfExists('document_relations');

        Schema::table('documents', function (Blueprint $table) {
            if (Schema::hasIndex('documents', 'documents_review_at_idx')) {
                $table->dropIndex('documents_review_at_idx');
            }
            if (Schema::hasColumn('documents', 'last_review_reminded_at')) {
                $table->dropColumn('last_review_reminded_at');
            }
            if (Schema::hasColumn('documents', 'review_period_months')) {
                $table->dropColumn('review_period_months');
            }
            if (Schema::hasColumn('documents', 'review_at')) {
                $table->dropColumn('review_at');
            }
        });
    }
};
