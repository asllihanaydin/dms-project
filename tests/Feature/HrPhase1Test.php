<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentAcknowledgment;
use App\Models\DocumentAcknowledgmentCampaign;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\ExternalDocumentRequest;
use App\Models\Folder;
use App\Models\User;
use App\Models\UserGroup;
use App\Notifications\DocumentAcknowledgmentEscalationNotification;
use App\Notifications\DocumentAcknowledgeReminderNotification;
use App\Services\DocumentAcknowledgmentService;
use App\Services\PdfGeneratorService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HrPhase1Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSqliteTestSchema();
    }

    /**
     * SQLite :memory: için Faz 1 testlerinin ihtiyaç duyduğu çekirdek şemayı oluşturur
     * (Bazı eski MySQL-spesifik SHOW INDEX migrasyonları SQLite'ta çalışmadığından izole şema kurulur).
     */
    private function buildSqliteTestSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('system_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->json('value')->nullable();
            $t->string('description')->nullable();
            $t->timestamps();
        });

        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('unit')->nullable();
            $t->boolean('requires_approval_on_upload')->default(false);
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('tc_no')->nullable();
            $t->string('registration_no')->nullable();
            $t->string('password');
            $t->string('vault_password')->nullable();
            $t->unsignedBigInteger('department_id')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('can_manage_acl')->default(false);
            $t->string('locale')->nullable();
            $t->json('notification_preferences')->nullable();
            $t->timestamp('last_login_at')->nullable();
            $t->rememberToken();
            $t->softDeletes();
            $t->timestamps();
        });

        // Spatie permission tabloları
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name');
            $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name');
            $t->integer('hierarchy_level')->default(10);
            $t->timestamps();
        });
        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
        });
        Schema::create('role_category_permissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('role_id');
            $t->string('category');
            $t->boolean('can_view')->default(false);
            $t->boolean('can_edit')->default(false);
            $t->boolean('can_delete')->default(false);
            $t->timestamps();
        });

        Schema::create('user_delegations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('delegator_id');
            $t->unsignedBigInteger('proxy_id');
            $t->timestamp('start_date')->nullable();
            $t->timestamp('end_date')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('reason')->nullable();
            $t->boolean('include_strictly_confidential')->default(false);
            $t->timestamps();
        });

        Schema::create('user_groups', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('user_group_members', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_group_id');
            $t->unsignedBigInteger('user_id');
            $t->string('role')->default('member');
            $t->timestamps();
        });

        Schema::create('folders', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->string('prefix')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('department_folder', function (Blueprint $t) {
            $t->unsignedBigInteger('department_id');
            $t->unsignedBigInteger('folder_id');
        });
        Schema::create('folder_role_permissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('folder_id');
            $t->unsignedBigInteger('role_id');
            $t->boolean('can_view')->default(false);
            $t->boolean('can_upload')->default(false);
            $t->timestamps();
        });
        Schema::create('folder_user_permissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('folder_id');
            $t->unsignedBigInteger('user_id');
            $t->string('access_level')->default('view');
            $t->timestamps();
        });

        Schema::create('document_types', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('department_id')->nullable();
            $t->string('name');
            $t->string('slug')->nullable();
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->json('custom_fields')->nullable();
            $t->boolean('requires_expiration_date')->default(false);
            $t->boolean('is_form_based')->default(false);
            $t->boolean('skip_iso_stamp')->default(false);
            $t->unsignedBigInteger('expiry_notify_group_id')->nullable();
            $t->timestamps();
        });

        Schema::create('documents', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('folder_id')->nullable();
            $t->string('title');
            $t->string('document_number')->nullable();
            $t->string('privacy_level')->default('confidential');
            $t->boolean('is_locked')->default(false);
            $t->unsignedBigInteger('locked_by')->nullable();
            $t->timestamp('locked_at')->nullable();
            $t->string('status')->default('draft');
            $t->boolean('auto_publish_on_approval')->default(true);
            $t->unsignedBigInteger('document_type_id')->nullable();
            $t->unsignedBigInteger('related_department_id')->nullable();
            $t->integer('department_retention_years')->default(0);
            $t->integer('archive_retention_years')->default(0);
            $t->json('metadata')->nullable();
            $t->date('expire_at')->nullable();
            $t->date('review_at')->nullable();
            $t->integer('review_period_months')->nullable();
            $t->timestamp('last_review_reminded_at')->nullable();
            $t->text('validity_description')->nullable();
            $t->longText('ocr_text')->nullable();
            $t->string('physical_location')->nullable();
            $t->json('physical_route')->nullable();
            $t->unsignedBigInteger('delivered_to_user_id')->nullable();
            $t->string('physical_receipt_status')->nullable();
            $t->string('contract_party')->nullable();
            $t->string('contract_amount')->nullable();
            $t->string('contract_duration')->nullable();
            $t->string('system_article_no')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('document_versions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('document_id');
            $t->string('version_number')->default('1.0');
            $t->string('original_file_name')->nullable();
            $t->string('file_path')->nullable();
            $t->string('mime_type')->nullable();
            $t->unsignedBigInteger('file_size')->default(0);
            $t->string('file_hash', 64)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->boolean('is_current')->default(true);
            $t->text('revision_reason')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('document_approvals', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('document_id');
            $t->unsignedBigInteger('user_id');
            $t->integer('step_order')->default(1);
            $t->string('role_type')->default('approver');
            $t->string('status')->default('pending');
            $t->timestamp('action_date')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('document_user_permissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('document_id');
            $t->unsignedBigInteger('user_id');
            $t->string('access_level')->default('view');
            $t->timestamps();
        });

        Schema::create('document_read_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('document_id');
            $t->unsignedBigInteger('user_id');
            $t->integer('duration_seconds')->default(0);
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('event');
            $t->string('auditable_type')->nullable();
            $t->unsignedBigInteger('auditable_id')->nullable();
            $t->json('old_values')->nullable();
            $t->json('new_values')->nullable();
            $t->string('ip_address')->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamps();
        });

        Schema::create('external_document_requests', function (Blueprint $t) {
            $t->id();
            $t->string('token', 64)->unique();
            $t->string('title');
            $t->unsignedBigInteger('folder_id');
            $t->unsignedBigInteger('document_type_id')->nullable();
            $t->unsignedBigInteger('related_department_id')->nullable();
            $t->string('privacy_level', 64)->default('confidential');
            $t->string('recipient_name')->nullable();
            $t->string('recipient_email');
            $t->text('note')->nullable();
            $t->json('requested_items')->nullable();
            $t->string('access_pin')->nullable();
            $t->text('access_pin_encrypted')->nullable();
            $t->unsignedInteger('max_files')->default(20);
            $t->unsignedInteger('uploaded_count')->default(0);
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->unsignedBigInteger('revoked_by')->nullable();
            $t->string('revoke_reason')->nullable();
            $t->timestamp('last_accessed_at')->nullable();
            $t->string('last_accessed_ip', 45)->nullable();
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
        });

        Schema::create('external_document_request_submissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('request_id');
            $t->unsignedBigInteger('document_id');
            $t->string('requested_item_label')->nullable();
            $t->string('original_file_name');
            $t->string('uploader_name')->nullable();
            $t->text('uploader_note')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->string('user_agent', 500)->nullable();
            $t->timestamps();
        });

        // Faz 1 migrasyonunu birebir çalıştır!
        $migration = require base_path('database/migrations/2026_12_21_160000_add_hr_phase1_columns_and_tables.php');
        $migration->up();

        // SQLite ortamında DocumentNumberService içindeki MySQL SUBSTRING_INDEX fonksiyonunu destekle
        $pdo = \Illuminate\Support\Facades\DB::connection()->getPdo();
        if (method_exists($pdo, 'sqliteCreateFunction')) {
            $pdo->sqliteCreateFunction('SUBSTRING_INDEX', function (?string $str, string $delim, int $count): string {
                if ($str === null) {
                    return '';
                }
                $parts = explode($delim, $str);
                if ($count > 0) {
                    return implode($delim, array_slice($parts, 0, $count));
                }
                return implode($delim, array_slice($parts, $count));
            }, 3);
        }

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_subject_user_and_dynamic_select_user_fields_work_end_to_end(): void
    {
        $hrDept = Department::create(['name' => 'İnsan Kaynakları']);
        $adminRole = Role::create(['name' => 'Admin', 'guard_name' => 'web', 'hierarchy_level' => 100]);
        Permission::create(['name' => 'menu.settings', 'guard_name' => 'web']);
        $adminRole->givePermissionTo('menu.settings');

        $admin = User::create([
            'name' => 'İK Yönetici',
            'email' => 'ik@koksan.test',
            'password' => bcrypt('secret'),
            'department_id' => $hrDept->id,
            'is_active' => true,
        ]);
        $admin->assignRole($adminRole);

        $employee = User::create([
            'name' => 'Ahmet Yılmaz',
            'email' => 'ahmet@koksan.test',
            'registration_no' => '10452',
            'password' => bcrypt('secret'),
            'department_id' => $hrDept->id,
            'is_active' => true,
        ]);

        // 1. Admin DocumentTypeController üzerinden select & user özel alanlı tip oluştur
        $resp = $this->actingAs($admin)->post(route('admin.document-types.store'), [
            'name' => 'İş Sözleşmesi',
            'department_id' => $hrDept->id,
            'is_form_based' => 1,
            'custom_fields' => [
                [
                    'label' => 'Sözleşme Türü',
                    'name' => 'sozlesme_turu',
                    'type' => 'select',
                    'options_text' => 'Belirsiz Süreli, Belirli Süreli, Stajyer',
                    'required' => 1,
                ],
                [
                    'label' => 'Onaylayan Yönetici',
                    'name' => 'onaylayan_yonetici',
                    'type' => 'user',
                    'required' => 0,
                ],
            ],
        ]);
        $resp->assertRedirect();

        $docType = DocumentType::where('name', 'İş Sözleşmesi')->firstOrFail();
        $this->assertCount(2, $docType->custom_fields);
        $this->assertSame('select', $docType->custom_fields[0]['type']);
        $this->assertSame(['Belirsiz Süreli', 'Belirli Süreli', 'Stajyer'], $docType->custom_fields[0]['options']);
        $this->assertSame('user', $docType->custom_fields[1]['type']);

        // 2. Belgeye subject_user_id ve user metadata bağla, mapped_metadata & PDF çıktısını doğrula
        $folder = Folder::create(['name' => 'İK Özlük', 'prefix' => 'IK']);
        $doc = Document::create([
            'folder_id' => $folder->id,
            'title' => 'Ahmet Yılmaz İş Sözleşmesi',
            'document_number' => 'IK-001',
            'document_type_id' => $docType->id,
            'related_department_id' => $hrDept->id,
            'subject_user_id' => $employee->id,
            'privacy_level' => 'confidential',
            'status' => 'published',
            'metadata' => [
                'sozlesme_turu' => 'Belirsiz Süreli',
                'onaylayan_yonetici' => (string) $employee->id,
            ],
        ]);

        $doc->load('subjectUser.department', 'documentType');
        $this->assertSame($employee->id, $doc->subjectUser->id);
        $mapped = collect($doc->mapped_metadata)->keyBy('label');
        $this->assertSame('Belirsiz Süreli', $mapped['Sözleşme Türü']['value']);
        $this->assertStringContainsString('Ahmet Yılmaz', $mapped['Onaylayan Yönetici']['value']);
        $this->assertStringContainsString('10452', $mapped['Onaylayan Yönetici']['value']);

        // Smart Form PDF çıktısı personel adını hatasız render etmeli
        $pdfBinary = app(PdfGeneratorService::class)->generateHtmlDocument(
            $doc->title,
            $doc->metadata,
            $docType->custom_fields
        );
        $this->assertStringStartsWith('%PDF-', $pdfBinary);

        // 3. Employee Search API doğrulaması
        $searchResp = $this->actingAs($admin)->getJson(route('api.employees.search', ['q' => '10452']));
        $searchResp->assertOk();
        $searchResp->assertJsonPath('items.0.id', $employee->id);
        $searchResp->assertJsonPath('items.0.registration_no', '10452');
    }

    public function test_external_request_enforces_kvkk_consent_and_links_subject_user(): void
    {
        Notification::fake();
        Storage::fake('local');

        $hrDept = Department::create(['name' => 'İnsan Kaynakları']);
        $hrUser = User::create([
            'name' => 'İK Uzmanı',
            'email' => 'ikuzman@koksan.test',
            'password' => bcrypt('secret'),
            'department_id' => $hrDept->id,
            'is_active' => true,
        ]);
        $employee = User::create([
            'name' => 'Mehmet Demir',
            'email' => 'mehmet@koksan.test',
            'registration_no' => '20015',
            'password' => bcrypt('secret'),
            'department_id' => $hrDept->id,
            'is_active' => true,
        ]);
        $folder = Folder::create(['name' => 'İK İşe Giriş', 'prefix' => 'IKG']);
        $docType = DocumentType::create(['name' => 'Özlük Evrakı', 'is_active' => true]);

        $req = ExternalDocumentRequest::create([
            'token' => str_repeat('a', 64),
            'title' => 'Mehmet Demir İşe Giriş Paketi',
            'folder_id' => $folder->id,
            'document_type_id' => $docType->id,
            'related_department_id' => $hrDept->id,
            'subject_user_id' => $employee->id,
            'privacy_level' => 'confidential',
            'recipient_name' => 'Mehmet Demir',
            'recipient_email' => 'mehmet@example.com',
            'require_kvkk_consent' => true,
            'kvkk_consent_text' => ExternalDocumentRequest::DEFAULT_KVKK_TEXT,
            'requested_items' => ['İşe Giriş Sağlık Raporu'],
            'max_files' => 10,
            'expires_at' => now()->addDays(7),
            'created_by' => $hrUser->id,
        ]);

        // Geçerli minimal PDF içeriği (%PDF- magic byte ile)
        $fakePdf = UploadedFile::fake()->createWithContent('saglik_raporu.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

        // 1. KVKK onay kutusu işaretli değilse reddetmeli
        $failResp = $this->post(route('external-upload.upload', $req->token), [
            'files' => [$fakePdf],
            'requested_item_label' => 'İşe Giriş Sağlık Raporu',
        ]);
        $failResp->assertSessionHasErrors('kvkk_accepted');
        $this->assertSame(0, Document::count());

        // 2. KVKK onay kutusu işaretliyse kabul etmeli, KVKK kanıtını ve subject_user_id'yi kaydetmeli
        $fakePdf2 = UploadedFile::fake()->createWithContent('saglik_raporu.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $okResp = $this->post(route('external-upload.upload', $req->token), [
            'files' => [$fakePdf2],
            'requested_item_label' => 'İşe Giriş Sağlık Raporu',
            'kvkk_accepted' => '1',
        ]);
        $okResp->assertRedirect(route('external-upload.show', $req->token));
        $okResp->assertSessionHas('success');

        $createdDoc = Document::firstOrFail();
        $this->assertSame($employee->id, $createdDoc->subject_user_id);
        $this->assertSame('pending_approval', $createdDoc->status);
        $this->assertNotEmpty($createdDoc->metadata['kvkk_onay_tarihi'] ?? null);
        $this->assertSame($req->kvkk_consent_version_hash, $createdDoc->metadata['kvkk_metin_kodu'] ?? null);

        $sub = $req->submissions()->firstOrFail();
        $this->assertNotNull($sub->kvkk_consented_at);
        $this->assertSame($req->kvkk_consent_version_hash, $sub->kvkk_consent_version);
    }

    public function test_multi_target_acknowledgment_campaign_policy_pdf_and_escalation(): void
    {
        Notification::fake();

        $hrDept = Department::create(['name' => 'İnsan Kaynakları']);
        $prodDept = Department::create(['name' => 'Üretim']);
        $otherDept = Department::create(['name' => 'Satış']);

        $staffRole = Role::create(['name' => 'Standart Kullanıcı', 'guard_name' => 'web', 'hierarchy_level' => 10]);
        $mgrRole = Role::create(['name' => 'Müdür', 'guard_name' => 'web', 'hierarchy_level' => 70]);
        $adminRole = Role::create(['name' => 'Admin', 'guard_name' => 'web', 'hierarchy_level' => 100]);

        $hrAdmin = User::create([
            'name' => 'İK Müdürü',
            'email' => 'ikmudur@koksan.test',
            'password' => bcrypt('secret'),
            'department_id' => $hrDept->id,
            'is_active' => true,
        ]);
        $hrAdmin->assignRole($adminRole);

        $prodMgr = User::create([
            'name' => 'Üretim Müdürü',
            'email' => 'uretimmudur@koksan.test',
            'password' => bcrypt('secret'),
            'department_id' => $prodDept->id,
            'is_active' => true,
        ]);
        $prodMgr->assignRole($mgrRole);

        $prodEmp = User::create([
            'name' => 'Ali Kaya',
            'email' => 'ali@koksan.test',
            'registration_no' => '30001',
            'password' => bcrypt('secret'),
            'department_id' => $prodDept->id,
            'is_active' => true,
        ]);
        $prodEmp->assignRole($staffRole);

        $groupEmp = User::create([
            'name' => 'Ayşe Çelik',
            'email' => 'ayse@koksan.test',
            'registration_no' => '30002',
            'password' => bcrypt('secret'),
            'department_id' => $otherDept->id,
            'is_active' => true,
        ]);
        $groupEmp->assignRole($staffRole);

        $unassignedEmp = User::create([
            'name' => 'Yetkisiz Kişi',
            'email' => 'yetkisiz@koksan.test',
            'password' => bcrypt('secret'),
            'department_id' => $otherDept->id,
            'is_active' => true,
        ]);
        $unassignedEmp->assignRole($staffRole);

        $isgGroup = UserGroup::create(['name' => 'İSG Kurul Üyeleri', 'is_active' => true]);
        $isgGroup->members()->attach($groupEmp->id, ['role' => 'member']);

        $hrFolder = Folder::create(['name' => 'İK Politikaları', 'prefix' => 'IKP']);
        $hrFolder->departments()->attach($hrDept->id);

        $doc = Document::create([
            'folder_id' => $hrFolder->id,
            'title' => '2026 Disiplin ve Etik Yönetmeliği',
            'document_number' => 'IKP-001',
            'related_department_id' => $hrDept->id,
            'privacy_level' => 'confidential',
            'status' => 'published',
        ]);
        $ver = DocumentVersion::create([
            'document_id' => $doc->id,
            'version_number' => '1.0',
            'created_by' => $hrAdmin->id,
            'is_current' => true,
        ]);

        // 1. Çoklu hedef kampanyası oluştur (Üretim departmanı + İSG Grubu)
        $ackService = app(DocumentAcknowledgmentService::class);
        $res = $ackService->saveCampaign($doc, [
            'title' => '2026 Etik Tebliği',
            'department_ids' => [$prodDept->id],
            'group_ids' => [$isgGroup->id],
            'due_date' => now()->addDays(5)->toDateString(),
            'auto_remind_days' => 3,
            'escalate_to_manager' => true,
            'note' => 'Lütfen 5 gün içinde onaylayınız.',
            'send_notification' => true,
        ], $hrAdmin, '127.0.0.1', 'PHPUnit');

        // Hedefler: prodMgr + prodEmp + groupEmp = 3 kişi
        $this->assertSame(3, $res['total_targets']);
        $this->assertSame(3, $res['notified_count']);
        Notification::assertSentTo($prodEmp, DocumentAcknowledgeReminderNotification::class);
        Notification::assertSentTo($groupEmp, DocumentAcknowledgeReminderNotification::class);

        // 2. Policy & Scope Senkronizasyonu: Hedef personel confidential İK belgesini görebilmeli, hedefte olmayan GÖREMEMELİ!
        $this->assertTrue($prodEmp->can('view', $doc));
        $this->assertTrue($groupEmp->can('view', $doc));
        $this->assertFalse($unassignedEmp->can('view', $doc));

        $this->assertTrue(Document::authorizedForUser($prodEmp)->where('id', $doc->id)->exists());
        $this->assertFalse(Document::authorizedForUser($unassignedEmp)->where('id', $doc->id)->exists());

        // 3. Dashboard bekleyen listesinde görünmeli, onaylayınca düşmeli
        $this->assertSame(1, $ackService->getPendingCountForUser($prodEmp->id));
        $ackService->acknowledge($doc, $prodEmp, 'Okudum, anladım.', '10.0.0.5', 'PHPUnit');
        $this->assertSame(0, $ackService->getPendingCountForUser($prodEmp->id));

        $summary = $ackService->buildSummary($doc, $prodEmp);
        $this->assertTrue($summary['user_acknowledged']);
        $this->assertSame(3, $summary['target_total']);
        $this->assertSame(1, $summary['dept_acknowledged']);
        $this->assertSame(33, $summary['rate']);

        // 4. Resmi Kanıt PDF üretimi doğrulaması
        $pdf = $ackService->buildProofPdfBinary($doc, $hrAdmin);
        $this->assertStringStartsWith('%PDF-', $pdf);

        // 5. Otomatik hatırlatma + son tarih geçince yönetici eskalasyonu doğrulaması
        $campaign = DocumentAcknowledgmentCampaign::firstOrFail();
        $campaign->update(['due_date' => now()->subDays(2)->toDateString()]);
        DocumentAcknowledgment::where('campaign_id', $campaign->id)
            ->where('status', 'pending')
            ->update([
                'due_date' => now()->subDays(2)->toDateString(),
                'assigned_at' => now()->subDays(5),
            ]);

        Notification::fake();
        $cronStats = $ackService->processScheduledRemindersAndEscalations();
        $this->assertGreaterThanOrEqual(2, $cronStats['reminders_sent']);
        $this->assertGreaterThanOrEqual(1, $cronStats['escalations_sent']);
        Notification::assertSentTo($prodMgr, DocumentAcknowledgmentEscalationNotification::class);
    }
}
