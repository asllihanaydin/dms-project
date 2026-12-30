<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentApproval;
use App\Models\DocumentVersion;
use App\Models\Folder;
use App\Models\User;
use App\Models\UserDelegation;
use App\Services\DashboardService;
use App\Services\DocumentApprovalService;
use App\Services\VaultService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DelegationVaultSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSqliteSchema();
    }

    private function buildSqliteSchema(): void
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
            $t->string('password');
            $t->string('vault_password')->nullable();
            $t->unsignedBigInteger('department_id')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('can_manage_acl')->default(false);
            $t->string('locale')->nullable();
            $t->json('notification_preferences')->nullable();
            $t->rememberToken();
            $t->softDeletes();
            $t->timestamps();
        });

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
        Schema::create('folder_user_permissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('folder_id');
            $t->unsignedBigInteger('user_id');
            $t->string('access_level')->default('view');
            $t->timestamps();
        });
        Schema::create('folder_role_permissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('folder_id');
            $t->unsignedBigInteger('role_id');
            $t->boolean('can_view')->default(false);
            $t->boolean('can_upload')->default(false);
            $t->boolean('can_create_subfolder')->default(false);
            $t->boolean('can_manage')->default(false);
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

        Schema::create('process_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->unsignedBigInteger('department_id')->nullable();
            $t->unsignedBigInteger('mandatory_user_group_id')->nullable();
            $t->boolean('allow_ad_hoc_members')->default(true);
            $t->boolean('requires_document_on_closure')->default(false);
            $t->json('fields')->nullable();
            $t->timestamps();
        });
        Schema::create('process_stages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('process_template_id');
            $t->string('name');
            $t->integer('sort_order')->default(1);
            $t->string('color')->nullable();
            $t->timestamps();
        });
        Schema::create('tasks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('process_template_id');
            $t->unsignedBigInteger('current_stage_id')->nullable();
            $t->unsignedBigInteger('creator_id');
            $t->string('title');
            $t->json('custom_data')->nullable();
            $t->string('status')->default('active');
            $t->text('closure_note')->nullable();
            $t->string('closure_document_path')->nullable();
            $t->timestamps();
        });
        Schema::create('task_user', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('task_id');
            $t->unsignedBigInteger('user_id');
            $t->string('role')->default('member');
            $t->timestamps();
        });
        Schema::create('task_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('task_id');
            $t->unsignedBigInteger('user_id');
            $t->string('action');
            $t->text('description')->nullable();
            $t->json('old_data')->nullable();
            $t->json('new_data')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        Schema::create('document_types', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->nullable();
            $t->unsignedBigInteger('department_id')->nullable();
            $t->timestamps();
        });

        Schema::create('documents', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('folder_id')->nullable();
            $t->string('title');
            $t->string('document_number')->nullable();
            $t->unsignedBigInteger('document_type_id')->nullable();
            $t->unsignedBigInteger('related_department_id')->nullable();
            $t->string('privacy_level')->default('public');
            $t->string('status')->default('published');
            $t->boolean('is_locked')->default(false);
            $t->unsignedBigInteger('locked_by')->nullable();
            $t->timestamp('locked_at')->nullable();
            $t->boolean('auto_publish_on_approval')->default(false);
            $t->longText('ocr_text')->nullable();
            $t->json('metadata')->nullable();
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
            $t->unsignedBigInteger('created_by')->nullable();
            $t->boolean('is_current')->default(true);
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
            $t->text('comment')->nullable();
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

        Schema::create('document_acknowledgments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('document_id');
            $t->unsignedBigInteger('user_id');
            $t->string('status')->default('pending');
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
            $t->text('user_agent')->nullable();
            $t->timestamps();
        });

        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_standard_delegation_blocks_strictly_confidential_docs_and_approvals_even_from_super_admin(): void
    {
        Notification::fake();

        $deptA = Department::create(['name' => 'Yönetim']);
        $deptB = Department::create(['name' => 'Operasyon']);

        $superAdminRole = Role::create(['name' => 'Super Admin', 'guard_name' => 'web']);
        $staffRole = Role::create(['name' => 'Personel', 'guard_name' => 'web']);
        Permission::create(['name' => 'document.view_strictly_confidential', 'guard_name' => 'web']);

        // ID 1 olmasın diye önce dummy kayıt veya normal ID ile oluşturuyoruz; rol Super Admin
        $director = User::create([
            'name' => 'Genel Müdür',
            'email' => 'mudur@koksan.test',
            'password' => Hash::make('director-pass'),
            'vault_password' => Hash::make('director-vault'),
            'department_id' => $deptA->id,
            'is_active' => true,
        ]);
        $director->assignRole($superAdminRole);

        $proxy = User::create([
            'name' => 'Vekil Personel',
            'email' => 'vekil@koksan.test',
            'password' => Hash::make('proxy-pass'),
            'vault_password' => Hash::make('proxy-vault'),
            'department_id' => $deptB->id,
            'is_active' => true,
        ]);
        $proxy->assignRole($staffRole);

        $folder = Folder::create(['name' => 'Yönetim Belgeleri', 'prefix' => 'YNT']);
        $folder->departments()->attach($deptA->id);

        // 1. Normal departmana özel belge (kasa dışı)
        $confDoc = Document::create([
            'folder_id' => $folder->id,
            'title' => 'Yönetim Toplantı Özeti',
            'document_number' => 'YNT-001',
            'related_department_id' => $deptA->id,
            'privacy_level' => 'confidential',
            'status' => 'pending_approval',
        ]);
        DocumentVersion::create(['document_id' => $confDoc->id, 'version_number' => '1.0', 'created_by' => $director->id, 'is_current' => true]);
        DocumentApproval::create(['document_id' => $confDoc->id, 'user_id' => $director->id, 'step_order' => 1, 'status' => 'pending']);

        // 2. Çok Gizli (Kasa Korumalı) belge
        $secretDoc = Document::create([
            'folder_id' => $folder->id,
            'title' => 'Yönetim Kurulu Gizli Maaş Tablosu',
            'document_number' => 'YNT-999',
            'related_department_id' => $deptA->id,
            'privacy_level' => 'strictly_confidential',
            'status' => 'pending_approval',
        ]);
        DocumentVersion::create(['document_id' => $secretDoc->id, 'version_number' => '1.0', 'created_by' => $director->id, 'is_current' => true]);
        DocumentApproval::create(['document_id' => $secretDoc->id, 'user_id' => $director->id, 'step_order' => 1, 'status' => 'pending']);

        // 3. Vekilin KENDİ oluşturduğu Çok Gizli belge (kendi hakkı bozulmamalı!)
        $proxyOwnSecret = Document::create([
            'folder_id' => $folder->id,
            'title' => 'Vekilin Kendi Gizli Belgesi',
            'document_number' => 'OPR-777',
            'related_department_id' => $deptB->id,
            'privacy_level' => 'strictly_confidential',
            'status' => 'published',
        ]);
        DocumentVersion::create(['document_id' => $proxyOwnSecret->id, 'version_number' => '1.0', 'created_by' => $proxy->id, 'is_current' => true]);

        // STANDART VEKALET (include_strictly_confidential = false -> varsayılan)
        $delegation = UserDelegation::create([
            'delegator_id' => $director->id,
            'proxy_id' => $proxy->id,
            'start_date' => now()->subHour(),
            'end_date' => now()->addDays(3),
            'reason' => 'Yıllık İzin',
            'is_active' => true,
            'include_strictly_confidential' => false,
        ]);

        // A) Normal/Departmana Özel belgeyi VEKİL GÖREBİLİR ve LİSTEDE GÖRÜR
        $this->assertTrue($proxy->can('view', $confDoc));
        $this->assertTrue(Document::authorizedForUser($proxy)->where('id', $confDoc->id)->exists());

        // B) Müdürün ÇOK GİZLİ belgesini VEKİL GÖREMEZ (ne Policy ne Scope!)
        $this->assertFalse($proxy->can('view', $secretDoc));
        $this->assertFalse(Document::authorizedForUser($proxy)->where('id', $secretDoc->id)->exists());

        // C) Vekilin KENDİ Çok Gizli belgesi etkilenmez, görmeye devam eder
        $this->assertTrue($proxy->can('view', $proxyOwnSecret));
        $this->assertTrue(Document::authorizedForUser($proxy)->where('id', $proxyOwnSecret->id)->exists());

        // D) Dashboard onay sayacı ve listesi sadece kasa-dışı vekalet onayını göstermeli (1 adet)
        $dashService = app(DashboardService::class);
        $this->assertSame(1, $dashService->getActionablePendingApprovalCount($proxy));
        $pending = $dashService->getPendingApprovals([$proxy->id, $director->id], $proxy);
        $this->assertCount(1, $pending);
        $this->assertSame($confDoc->id, $pending->first()->document_id);

        // E) Vekil Çok Gizli belgeyi vekaleten onaylayamaz (exception fırlatır)
        $approvalService = app(DocumentApprovalService::class);
        try {
            $approvalService->approveDocument($secretDoc, $proxy->id, '127.0.0.1', 'PHPUnit');
            $this->fail('Kasa hariç vekaletle Çok Gizli belge onaylanmamalıydı.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('onay göreviniz', $e->getMessage());
        }

        // F) Şimdi vekalette include_strictly_confidential = true açılınca erişim ve onay AÇILMALI
        $delegation->update(['include_strictly_confidential' => true]);

        $this->assertTrue($proxy->can('view', $secretDoc));
        $this->assertTrue(Document::authorizedForUser($proxy)->where('id', $secretDoc->id)->exists());
        $this->assertSame(2, $dashService->getActionablePendingApprovalCount($proxy));

        // Kasa açılırken müdürün değil vekilin KENDİ şifresi geçerli olmalı
        $vaultService = app(VaultService::class);
        $this->assertFalse($vaultService->unlockVault($proxy, 'director-vault'));
        $this->assertTrue($vaultService->unlockVault($proxy, 'proxy-vault'));

        // Onay da artık vekaleten başarılı olmalı
        $approvalService->approveDocument($secretDoc, $proxy->id, '127.0.0.1', 'PHPUnit');
        $this->assertSame('approved', DocumentApproval::where('document_id', $secretDoc->id)->first()->status);
    }

    public function test_vault_password_update_requires_current_vault_password_once_set_and_clears_session(): void
    {
        $user = User::create([
            'name' => 'Aslıhan Test',
            'email' => 'aslihan@koksan.test',
            'password' => Hash::make('login-pass-123'),
            'vault_password' => null,
            'is_active' => true,
        ]);

        // 1. İlk kez kasa şifresi tanımlarken mevcut kasa şifresi istenmez (SSO uyumluluğu)
        $resCreate = $this->actingAs($user)
            ->put(route('profile.vault-password.update'), [
                'vault_password' => 'ilk-kasa-2026',
                'vault_password_confirmation' => 'ilk-kasa-2026',
            ]);
        $resCreate->assertSessionHasNoErrors()->assertSessionHas('success');
        $user->refresh();
        $this->assertTrue(Hash::check('ilk-kasa-2026', (string) $user->vault_password));
        $this->assertTrue(AuditLog::where('user_id', $user->id)->where('event', 'vault_password_created')->exists());

        // 2. Zaten kasa şifresi varken mevcut şifreyi GÖNDERMEDEN değiştirmeye çalış -> REDDEDİLMELİ
        $resMissing = $this->actingAs($user)
            ->put(route('profile.vault-password.update'), [
                'vault_password' => 'saldirgan-sifre',
                'vault_password_confirmation' => 'saldirgan-sifre',
            ]);
        $resMissing->assertSessionHasErrors('current_vault_password');
        $user->refresh();
        $this->assertTrue(Hash::check('ilk-kasa-2026', (string) $user->vault_password));

        // 3. YANLIŞ mevcut kasa şifresiyle değiştirmeye çalış -> REDDEDİLMELİ
        $resWrong = $this->actingAs($user)
            ->put(route('profile.vault-password.update'), [
                'current_vault_password' => 'yanlis-sifre',
                'vault_password' => 'saldirgan-sifre',
                'vault_password_confirmation' => 'saldirgan-sifre',
            ]);
        $resWrong->assertSessionHasErrors('current_vault_password');
        $user->refresh();
        $this->assertTrue(Hash::check('ilk-kasa-2026', (string) $user->vault_password));

        // 4. DOĞRU mevcut kasa şifresiyle değiştir -> KABUL EDİLMELİ ve açık kasa oturumu kilitlenmeli
        session(['vault_unlocked_until' => now()->addMinutes(15)]);
        $resOk = $this->actingAs($user)
            ->put(route('profile.vault-password.update'), [
                'current_vault_password' => 'ilk-kasa-2026',
                'vault_password' => 'yeni-kasa-2027',
                'vault_password_confirmation' => 'yeni-kasa-2027',
            ]);
        $resOk->assertSessionHasNoErrors()->assertSessionHas('success');
        $user->refresh();
        $this->assertTrue(Hash::check('yeni-kasa-2027', (string) $user->vault_password));
        $this->assertFalse(app(VaultService::class)->isVaultUnlocked());
        $this->assertTrue(AuditLog::where('user_id', $user->id)->where('event', 'vault_password_updated')->exists());
    }

    public function test_delegation_controller_defaults_vault_scope_to_false_and_persists_opt_in(): void
    {
        Notification::fake();

        $delegator = User::create([
            'name' => 'Devreden Yönetici',
            'email' => 'devreden@koksan.test',
            'password' => Hash::make('pass'),
            'is_active' => true,
        ]);
        $proxy1 = User::create([
            'name' => 'Vekil Bir',
            'email' => 'vekil1@koksan.test',
            'password' => Hash::make('pass'),
            'is_active' => true,
        ]);
        $proxy2 = User::create([
            'name' => 'Vekil İki',
            'email' => 'vekil2@koksan.test',
            'password' => Hash::make('pass'),
            'is_active' => true,
        ]);

        // 1. Checkbox işaretlenmezse varsayılan false kaydedilmeli
        $resDefault = $this->actingAs($delegator)->post(route('profile.delegations.store'), [
            'proxy_id' => $proxy1->id,
            'start_date' => now()->addHour()->format('Y-m-d H:i:s'),
            'end_date' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'reason' => 'Standart İzin',
        ]);
        $resDefault->assertSessionHasNoErrors()->assertSessionHas('success');
        $del1 = UserDelegation::where('proxy_id', $proxy1->id)->firstOrFail();
        $this->assertFalse((bool) $del1->include_strictly_confidential);

        // 2. Çakışmayan ileri tarihte checkbox işaretlenirse true kaydedilmeli
        $resVault = $this->actingAs($delegator)->post(route('profile.delegations.store'), [
            'proxy_id' => $proxy2->id,
            'start_date' => now()->addDays(5)->format('Y-m-d H:i:s'),
            'end_date' => now()->addDays(7)->format('Y-m-d H:i:s'),
            'reason' => 'Tam Kapsamlı İzin',
            'include_strictly_confidential' => '1',
        ]);
        $resVault->assertSessionHasNoErrors()->assertSessionHas('success');
        $del2 = UserDelegation::where('proxy_id', $proxy2->id)->firstOrFail();
        $this->assertTrue((bool) $del2->include_strictly_confidential);
    }

    public function test_vault_password_email_otp_reset_flow_and_single_use_protection(): void
    {
        Notification::fake();

        $user = User::create([
            'name' => 'SSO Kullanıcısı',
            'email' => 'sso.user@koksan.com',
            'password' => Hash::make('bilinmeyen-random-sso-sifre'),
            'vault_password' => Hash::make('unutulan-kasa-2025'),
            'is_active' => true,
        ]);

        // 1. E-posta doğrulama kodu iste
        $capturedCode = null;
        $resSend = $this->actingAs($user)->post(route('profile.vault-password.send-code'));
        $resSend->assertSessionHas('success')->assertSessionHas('vault_otp_sent', true);

        Notification::assertSentTo($user, \App\Notifications\VaultPasswordResetCodeNotification::class, function ($notification) use (&$capturedCode) {
            $capturedCode = $notification->code;
            return preg_match('/^\d{6}$/', $notification->code) === 1;
        });
        $this->assertNotNull($capturedCode);
        $this->assertTrue(AuditLog::where('user_id', $user->id)->where('event', 'vault_password_reset_code_sent')->exists());

        // 2. 60 sn bekleme süresi (spam koruması) aktif olmalı
        $resCooldown = $this->actingAs($user)->post(route('profile.vault-password.send-code'));
        $resCooldown->assertSessionHas('warning');

        // 3. Yanlış 6 haneli kod reddedilmeli ve şifre değişmemeli
        $wrongCode = $capturedCode === '000000' ? '111111' : '000000';
        $resWrong = $this->actingAs($user)->post(route('profile.vault-password.reset-with-code'), [
            'otp_code' => $wrongCode,
            'new_vault_password' => 'yeni-kasa-999',
            'new_vault_password_confirmation' => 'yeni-kasa-999',
        ]);
        $resWrong->assertSessionHasErrors('otp_code');
        $user->refresh();
        $this->assertTrue(Hash::check('unutulan-kasa-2025', (string) $user->vault_password));

        // 4. Doğru kodla şifre yenilenmeli, kasa oturumu kapanmalı ve AuditLog yazılmalı
        session(['vault_unlocked_until' => now()->addMinutes(15)]);
        $resOk = $this->actingAs($user)->post(route('profile.vault-password.reset-with-code'), [
            'otp_code' => $capturedCode,
            'new_vault_password' => 'yeni-kasa-2026',
            'new_vault_password_confirmation' => 'yeni-kasa-2026',
        ]);
        $resOk->assertSessionHasNoErrors()->assertSessionHas('success');
        $user->refresh();
        $this->assertTrue(Hash::check('yeni-kasa-2026', (string) $user->vault_password));
        $this->assertFalse(app(VaultService::class)->isVaultUnlocked());
        $this->assertTrue(AuditLog::where('user_id', $user->id)->where('event', 'vault_password_reset_via_otp')->exists());

        // 5. Aynı kod ikinci kez kullanılamamalı (tek kullanımlık kuralı)
        $resReuse = $this->actingAs($user)->post(route('profile.vault-password.reset-with-code'), [
            'otp_code' => $capturedCode,
            'new_vault_password' => 'tekrar-deneme',
            'new_vault_password_confirmation' => 'tekrar-deneme',
        ]);
        $resReuse->assertSessionHasErrors('otp_code');
    }

    public function test_admin_vault_password_reset_enforces_hierarchy_and_logs_audit(): void
    {
        $permManage = Permission::create(['name' => 'user.manage', 'guard_name' => 'web']);
        $permMenu = Permission::create(['name' => 'menu.users', 'guard_name' => 'web']);

        $superRole = Role::create(['name' => 'Super Admin', 'guard_name' => 'web']);
        $adminRole = Role::create(['name' => 'Admin', 'guard_name' => 'web']);
        $staffRole = Role::create(['name' => 'Personel', 'guard_name' => 'web']);
        $superRole->givePermissionTo([$permManage, $permMenu]);
        $adminRole->givePermissionTo([$permManage, $permMenu]);

        $superAdmin = User::create([
            'name' => 'Süper Yönetici',
            'email' => 'super@koksan.test',
            'password' => Hash::make('pass'),
            'vault_password' => Hash::make('super-vault'),
            'is_active' => true,
        ]);
        $superAdmin->assignRole($superRole);

        $normalAdmin = User::create([
            'name' => 'Normal Admin',
            'email' => 'admin@koksan.test',
            'password' => Hash::make('pass'),
            'is_active' => true,
        ]);
        $normalAdmin->assignRole($adminRole);

        $staff = User::create([
            'name' => 'Saha Personeli',
            'email' => '12345678901@koksan.local',
            'password' => Hash::make('pass'),
            'vault_password' => Hash::make('unutulan-sifre'),
            'is_active' => true,
        ]);
        $staff->assignRole($staffRole);

        // 1. Normal personel sıfırlayamaz (403)
        $this->actingAs($staff)
            ->delete(route('users.vault-password.reset', $superAdmin->id))
            ->assertStatus(403);

        // 2. Normal Admin, Super Admin'in kasa şifresini sıfırlayamaz (403)
        $this->actingAs($normalAdmin)
            ->delete(route('users.vault-password.reset', $superAdmin->id))
            ->assertStatus(403);
        $superAdmin->refresh();
        $this->assertNotNull($superAdmin->vault_password);

        // 3. Normal Admin veya Super Admin standart personelin kasa şifresini sıfırlayabilir
        $resReset = $this->actingAs($normalAdmin)
            ->delete(route('users.vault-password.reset', $staff->id));
        $resReset->assertSessionHas('success');
        $staff->refresh();
        $this->assertNull($staff->vault_password);
        $this->assertTrue(AuditLog::where('user_id', $normalAdmin->id)->where('event', 'vault_password_reset_by_admin')->where('auditable_id', $staff->id)->exists());

        // 4. Sıfırlanan personel artık mevcut şifre sorulmadan yeni kasa şifresini oluşturabilir
        $resRecreate = $this->actingAs($staff)
            ->put(route('profile.vault-password.update'), [
                'vault_password' => 'sifirdan-yeni-2026',
                'vault_password_confirmation' => 'sifirdan-yeni-2026',
            ]);
        $resRecreate->assertSessionHasNoErrors()->assertSessionHas('success');
        $staff->refresh();
        $this->assertTrue(Hash::check('sifirdan-yeni-2026', (string) $staff->vault_password));
    }

    public function test_same_person_can_approve_own_step1_then_delegated_step2_with_proxy_notifications_and_audit(): void
    {
        Notification::fake();

        $director = User::create([
            'name' => 'Direktör A',
            'email' => 'direktor.a@koksan.test',
            'password' => Hash::make('pass'),
            'is_active' => true,
        ]);
        $manager = User::create([
            'name' => 'Müdür B',
            'email' => 'mudur.b@koksan.test',
            'password' => Hash::make('pass'),
            'is_active' => true,
        ]);
        $author = User::create([
            'name' => 'Yazar C',
            'email' => 'yazar.c@koksan.test',
            'password' => Hash::make('pass'),
            'is_active' => true,
        ]);

        // Direktör A izne çıkıp Müdür B'ye vekalet veriyor
        UserDelegation::create([
            'delegator_id' => $director->id,
            'proxy_id' => $manager->id,
            'start_date' => now()->subHour(),
            'end_date' => now()->addDays(2),
            'reason' => 'Yıllık İzin',
            'is_active' => true,
            'include_strictly_confidential' => false,
        ]);

        $doc = Document::create([
            'title' => 'İki Kademeli Onay Belgesi',
            'document_number' => 'PR-200',
            'privacy_level' => 'public',
            'status' => 'draft',
            'auto_publish_on_approval' => true,
        ]);
        DocumentVersion::create([
            'document_id' => $doc->id,
            'version_number' => '1.0',
            'created_by' => $author->id,
            'is_current' => true,
        ]);

        // Bilinçli olarak Step 2'yi (Direktör) DB'ye ÖNCE ekleyerek eski sıralama hatasını test et!
        $approvalService = app(DocumentApprovalService::class);
        $approvalService->startWorkflow($doc, [
            ['user_id' => $director->id, 'step_order' => 2, 'role_type' => 'approver'],
            ['user_id' => $manager->id, 'step_order' => 1, 'role_type' => 'reviewer'],
        ], $author->id, '127.0.0.1', 'PHPUnit');

        // 1. Müdür B önce kendi Adım 1 onayını hatasız verebilmeli (eski bug burada kilitleniyordu!)
        $approvalService->approveDocument($doc, $manager->id, '127.0.0.1', 'PHPUnit');

        $step1 = DocumentApproval::where('document_id', $doc->id)->where('step_order', 1)->firstOrFail();
        $this->assertSame('approved', $step1->status);
        $this->assertNull($step1->comment);

        $audit1 = AuditLog::where('event', 'document_approved')->where('auditable_id', $doc->id)->orderBy('id', 'asc')->firstOrFail();
        $this->assertFalse($audit1->new_values['is_delegated']);

        // Adım 2'ye geçildiğinde HEM Direktör A'ya HEM aktif vekili Müdür B'ye bildirim gitmeli!
        Notification::assertSentTo($director, \App\Notifications\WorkflowActionRequired::class);
        Notification::assertSentTo($manager, \App\Notifications\WorkflowActionRequired::class);

        // 2. Ardından Müdür B, Direktör A adına Adım 2 onayını vekaleten verebilmeli ve belge yayınlanmalı!
        $approvalService->approveDocument($doc, $manager->id, '127.0.0.1', 'PHPUnit');

        $doc->refresh();
        $this->assertSame('published', $doc->status);

        $step2 = DocumentApproval::where('document_id', $doc->id)->where('step_order', 2)->firstOrFail();
        $this->assertSame('approved', $step2->status);
        $this->assertStringContainsString('[VEKALETEN ONAY]', (string) $step2->comment);

        $audit2 = AuditLog::where('event', 'document_approved')->where('auditable_id', $doc->id)->orderBy('id', 'desc')->firstOrFail();
        $this->assertTrue($audit2->new_values['is_delegated']);
        $this->assertSame($director->id, $audit2->new_values['delegated_for_user_id']);
        $this->assertSame('Direktör A', $audit2->new_values['delegated_for_user_name']);
    }

    public function test_chained_delegation_is_blocked_and_early_cancellation_notifies_proxy(): void
    {
        Notification::fake();

        $userA = User::create(['name' => 'A Kişisi', 'email' => 'a@koksan.test', 'password' => Hash::make('pass'), 'is_active' => true]);
        $userB = User::create(['name' => 'B Kişisi', 'email' => 'b@koksan.test', 'password' => Hash::make('pass'), 'is_active' => true]);
        $userC = User::create(['name' => 'C Kişisi', 'email' => 'c@koksan.test', 'password' => Hash::make('pass'), 'is_active' => true]);

        // 1. A -> B vekalet tanımlar
        $this->actingAs($userA)->post(route('profile.delegations.store'), [
            'proxy_id' => $userB->id,
            'start_date' => now()->addHours(1)->format('Y-m-d H:i:s'),
            'end_date' => now()->addDays(5)->format('Y-m-d H:i:s'),
            'reason' => 'Yıllık İzin',
        ])->assertSessionHas('success');

        $delAB = UserDelegation::where('delegator_id', $userA->id)->firstOrFail();

        // 2. B, çakışan tarihlerde C'ye vekalet vermeye çalışırsa ZİNCİRLEME VEKALET ENGELİ devreye girmeli
        $this->actingAs($userB)->post(route('profile.delegations.store'), [
            'proxy_id' => $userC->id,
            'start_date' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'end_date' => now()->addDays(4)->format('Y-m-d H:i:s'),
            'reason' => 'Rapor',
        ])->assertSessionHas('error');

        $this->assertDatabaseCount('user_delegations', 1);

        // 3. A vekaleti erken iptal edince B'ye DelegationCancelled bildirimi gitmeli
        $this->actingAs($userA)->delete(route('profile.delegations.destroy', $delAB->id))
            ->assertSessionHas('success');

        Notification::assertSentTo($userB, \App\Notifications\DelegationCancelled::class);
    }

    public function test_folder_policy_blocks_admin_delegated_folder_delete_and_supports_granular_acl_proxy(): void
    {
        $deptA = Department::create(['name' => 'Kalite']);
        $deptB = Department::create(['name' => 'Lojistik']);

        $superRole = Role::create(['name' => 'Super Admin', 'guard_name' => 'web']);
        $staffRole = Role::create(['name' => 'Personel', 'guard_name' => 'web']);

        $admin = User::create(['name' => 'Sistem Admin', 'email' => 'sa@koksan.test', 'password' => Hash::make('pass'), 'department_id' => $deptA->id, 'is_active' => true]);
        $admin->assignRole($superRole);

        $manager = User::create(['name' => 'Özel İzinli Yönetici', 'email' => 'mgr@koksan.test', 'password' => Hash::make('pass'), 'department_id' => $deptB->id, 'is_active' => true]);
        $manager->assignRole($staffRole);

        $proxy1 = User::create(['name' => 'Admin Vekili', 'email' => 'p1@koksan.test', 'password' => Hash::make('pass'), 'department_id' => $deptB->id, 'is_active' => true]);
        $proxy1->assignRole($staffRole);

        $proxy2 = User::create(['name' => 'ACL Vekili', 'email' => 'p2@koksan.test', 'password' => Hash::make('pass'), 'department_id' => $deptB->id, 'is_active' => true]);
        $proxy2->assignRole($staffRole);

        $folder = Folder::create(['name' => 'Kalite Klasörü', 'prefix' => 'KLT']);
        $folder->departments()->attach($deptA->id);
        $folder->specificUsers()->attach($manager->id, ['access_level' => 'read']);

        UserDelegation::create([
            'delegator_id' => $admin->id,
            'proxy_id' => $proxy1->id,
            'start_date' => now()->subHour(),
            'end_date' => now()->addDays(2),
            'reason' => 'İzin',
            'is_active' => true,
        ]);

        UserDelegation::create([
            'delegator_id' => $manager->id,
            'proxy_id' => $proxy2->id,
            'start_date' => now()->subHour(),
            'end_date' => now()->addDays(2),
            'reason' => 'İzin',
            'is_active' => true,
        ]);

        // Admin vekili klasörü görebilir ve yükleme yapabilir ama SİLEMEZ / DÜZENLEYEMEZ!
        $this->assertTrue($proxy1->can('view', $folder));
        $this->assertTrue($proxy1->can('uploadDocument', $folder));
        $this->assertFalse($proxy1->can('update', $folder));
        $this->assertFalse($proxy1->can('delete', $folder));

        // Özel klasör ACL'si olan yöneticinin vekili de klasörü görebilir (ama yönetemez)
        $this->assertTrue($proxy2->can('view', $folder));
        $this->assertFalse($proxy2->can('delete', $folder));
    }

    public function test_bpm_tasks_visibility_and_closure_approval_support_delegation(): void
    {
        Notification::fake();

        $deptA = Department::create(['name' => 'Üretim']);
        $deptB = Department::create(['name' => 'Planlama']);
        $menuTasksPerm = Permission::create(['name' => 'menu.tasks', 'guard_name' => 'web']);

        $staffRole = Role::create(['name' => 'Personel', 'guard_name' => 'web']);
        $staffRole->givePermissionTo($menuTasksPerm);

        $manager = User::create(['name' => 'Proje Yöneticisi', 'email' => 'pm@koksan.test', 'password' => Hash::make('pass'), 'department_id' => $deptA->id, 'is_active' => true]);
        $manager->assignRole($staffRole);

        $proxy = User::create(['name' => 'Yönetici Vekili', 'email' => 'pm.vekil@koksan.test', 'password' => Hash::make('pass'), 'department_id' => $deptB->id, 'is_active' => true]);
        $proxy->assignRole($staffRole);

        $template = \App\Models\ProcessTemplate::create([
            'name' => 'Bakım Süreci',
            'department_id' => $deptA->id,
            'allow_ad_hoc_members' => true,
            'requires_document_on_closure' => false,
        ]);
        $stage1 = \App\Models\ProcessStage::create(['process_template_id' => $template->id, 'name' => 'Açık', 'sort_order' => 1]);
        $stage2 = \App\Models\ProcessStage::create(['process_template_id' => $template->id, 'name' => 'Tamamlandı', 'sort_order' => 2]);

        $task = \App\Models\Task::create([
            'process_template_id' => $template->id,
            'current_stage_id' => $stage1->id,
            'creator_id' => $manager->id,
            'title' => 'Hat 3 Periyodik Bakım',
            'status' => 'pending_closure_approval',
        ]);
        $task->users()->attach($manager->id, ['role' => 'manager']);

        // Vekalet yokken proxy görevi göremez ve yönetici değildir
        $this->assertFalse($proxy->can('view', $task));
        $this->assertFalse(\App\Models\Task::visibleTo($proxy)->where('id', $task->id)->exists());
        $this->assertFalse($task->isManagedBy($proxy));

        // Vekalet tanımlanınca proxy görevi görür, yönetici sayılır ve kapatma onayını verebilir
        UserDelegation::create([
            'delegator_id' => $manager->id,
            'proxy_id' => $proxy->id,
            'start_date' => now()->subHour(),
            'end_date' => now()->addDays(2),
            'reason' => 'Saha Görevi',
            'is_active' => true,
        ]);

        $this->assertTrue($proxy->can('view', $task));
        $this->assertTrue(\App\Models\Task::visibleTo($proxy)->where('id', $task->id)->exists());
        $this->assertTrue($task->isManagedBy($proxy));

        $resApprove = $this->actingAs($proxy)->post(route('tasks.approve-closure', $task->id));
        $resApprove->assertSessionHas('success');

        $task->refresh();
        $this->assertSame('completed', $task->status);
        $this->assertSame($stage2->id, $task->current_stage_id);
        $this->assertTrue(\App\Models\TaskLog::where('task_id', $task->id)->where('action', 'closure_approved_delegated')->exists());
    }

    public function test_strictly_confidential_approval_and_bulk_approve_require_unlocked_vault(): void
    {
        Notification::fake();

        $approver = User::create([
            'name' => 'Onaycı Müdür',
            'email' => 'onayci@koksan.test',
            'password' => Hash::make('pass'),
            'vault_password' => Hash::make('kasa-2026'),
            'is_active' => true,
        ]);

        $secretDoc = Document::create([
            'title' => 'Gizli İhale Dosyası',
            'document_number' => 'GZL-500',
            'privacy_level' => 'strictly_confidential',
            'status' => 'pending_approval',
            'auto_publish_on_approval' => true,
        ]);
        DocumentVersion::create([
            'document_id' => $secretDoc->id,
            'version_number' => '1.0',
            'created_by' => $approver->id,
            'is_current' => true,
        ]);
        DocumentApproval::create([
            'document_id' => $secretDoc->id,
            'user_id' => $approver->id,
            'step_order' => 1,
            'status' => 'pending',
        ]);

        // 1. Kasa kilitliyken tekil onay -> kasa ekranına yönlendirmeli, onaylanmamalı!
        $resSingleLocked = $this->actingAs($approver)->post(route('documents.approve', $secretDoc->id));
        $resSingleLocked->assertRedirect(route('documents.vault', $secretDoc->id));
        $this->assertSame('pending', DocumentApproval::where('document_id', $secretDoc->id)->first()->status);

        // 2. Kasa kilitliyken toplu onay -> reddedilmeli (error), onaylanmamalı!
        $resBulkLocked = $this->actingAs($approver)->post(route('approvals.bulk-approve'), [
            'document_ids' => [$secretDoc->id],
        ]);
        $resBulkLocked->assertSessionHas('error');
        $this->assertSame('pending', DocumentApproval::where('document_id', $secretDoc->id)->first()->status);

        // 3. Kasa açıldıktan sonra onay başarılı olmalı!
        $resBulkUnlocked = $this->actingAs($approver)
            ->withSession(['vault_unlocked_until' => now()->addMinutes(15)])
            ->post(route('approvals.bulk-approve'), [
                'document_ids' => [$secretDoc->id],
            ]);
        $resBulkUnlocked->assertSessionHas('success');
        $this->assertSame('approved', DocumentApproval::where('document_id', $secretDoc->id)->first()->status);
    }

    public function test_delegation_date_bounds_admin_hierarchy_and_admin_proxy_document_types(): void
    {
        Notification::fake();

        $deptA = Department::create(['name' => 'Finans']);
        $deptB = Department::create(['name' => 'İK']);

        $superRole = Role::create(['name' => 'Super Admin', 'guard_name' => 'web']);
        $adminRole = Role::create(['name' => 'Admin', 'guard_name' => 'web']);
        $staffRole = Role::create(['name' => 'Personel', 'guard_name' => 'web']);

        $superAdmin = User::create(['name' => 'Süper', 'email' => 's@koksan.test', 'password' => Hash::make('pass'), 'department_id' => $deptA->id, 'is_active' => true]);
        $superAdmin->assignRole($superRole);

        $normalAdmin = User::create(['name' => 'Admin', 'email' => 'ad@koksan.test', 'password' => Hash::make('pass'), 'department_id' => $deptA->id, 'is_active' => true]);
        $normalAdmin->assignRole($adminRole);

        $staff = User::create(['name' => 'Personel', 'email' => 'st@koksan.test', 'password' => Hash::make('pass'), 'department_id' => $deptB->id, 'is_active' => true]);
        $staff->assignRole($staffRole);

        // 1. 1 saatten eski geçmiş başlangıç tarihi reddedilmeli
        $this->actingAs($superAdmin)->post(route('profile.delegations.store'), [
            'proxy_id' => $staff->id,
            'start_date' => now()->subDays(2)->format('Y-m-d H:i:s'),
            'end_date' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'reason' => 'Geçmiş tarih testi',
        ])->assertSessionHasErrors('start_date');

        // 2. 180 günden uzun vekalet reddedilmeli
        $this->actingAs($superAdmin)->post(route('profile.delegations.store'), [
            'proxy_id' => $staff->id,
            'start_date' => now()->addMinute()->format('Y-m-d H:i:s'),
            'end_date' => now()->addDays(250)->format('Y-m-d H:i:s'),
            'reason' => 'Çok uzun izin',
        ])->assertSessionHasErrors('end_date');

        // 3. Normal Admin, Super Admin'in vekaletini sonlandıramaz (403)
        $saDel = UserDelegation::create([
            'delegator_id' => $superAdmin->id,
            'proxy_id' => $staff->id,
            'start_date' => now()->subMinutes(10),
            'end_date' => now()->addDays(3),
            'reason' => 'Yönetici İzni',
            'is_active' => true,
        ]);

        $this->actingAs($normalAdmin)
            ->delete(route('profile.delegations.destroy', $saDel->id))
            ->assertStatus(403);
        $this->assertTrue($saDel->fresh()->is_active);

        // 4. Super Admin'in vekili diğer departmanların doküman şablonlarını görebilmeli
        $finType = \App\Models\DocumentType::create(['name' => 'Finans Sözleşmesi', 'department_id' => $deptA->id]);
        $this->assertTrue(\App\Models\DocumentType::visibleToUser($staff)->where('id', $finType->id)->exists());
    }
}
