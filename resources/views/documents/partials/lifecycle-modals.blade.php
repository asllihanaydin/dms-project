{{-- ==========================================================================
     FAZ 3: BELGE YAŞAM DÖNGÜSÜ MODALLARI (Modüler Partial)
     1. Yönetici Zorla Kilit Açma (Force Unlock - Zorunlu Gerekçeli)
     2. ISO 9001 Uyumlu Önceki Sürüme Geri Dönme (Rollback / Promote-as-New-Version)
     3. Belge İptal / Sistem Arşivine Kaldırma (Obsolete / Archive)
     4. Çok Adımlı Onay Akışı Başlatma (Kontrol Eden / Onaylayan + Otomatik Yayın)
     ========================================================================== --}}

{{-- 1. YÖNETİCİ ZORLA KİLİT AÇMA (FORCE UNLOCK) MODALI --}}
@can('forceUnlock', $document)
    <div id="forceUnlockModal" class="modal-overlay"
        style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55); z-index: 1050; justify-content: center; align-items: center; backdrop-filter: blur(3px);">
        <div class="modal-content"
            style="background: #fff; padding: 28px; border-radius: 12px; width: 100%; max-width: 480px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.15);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h2 style="font-size: 1.15rem; margin: 0; color: var(--danger-color); display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="unlock" style="width: 20px;"></i> {{ __('Belge Kilidini Zorla Aç') }}
                </h2>
                <button type="button" class="close-modal" onclick="document.getElementById('forceUnlockModal').style.display='none'"
                    style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>

            <div class="alert alert-warning"
                style="background: #fffbeb; border-left: 4px solid #f59e0b; color: #92400e; padding: 12px; border-radius: 6px; font-size: 0.85rem; margin-bottom: 18px;">
                <strong>{{ __('Dikkat:') }}</strong>
                {{ __('Bu belge şu anda :user tarafından kilitlenmiştir. Kilidi zorla açtığınızda kullanıcıya bildirim gönderilecek ve işlem denetim izine kaydedilecektir.', ['user' => $document->lockedBy?->name ?? __('Bilinmeyen Kullanıcı')]) }}
            </div>

            <form action="{{ route('documents.force-unlock', $document->id) }}" method="POST">
                @csrf
                <div style="margin-bottom: 20px;">
                    <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 6px; color: var(--text-color);">
                        {{ __('Kilit Açma Gerekçesi (Zorunlu)') }} <span style="color: var(--danger-color);">*</span>
                    </label>
                    <textarea name="force_unlock_reason" rows="3" required minlength="5"
                        style="width: 100%; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 6px; font-family: inherit; font-size: 0.9rem;"
                        placeholder="{{ __('Örn: İlgili personel izne ayrıldığı için acil revizyon kapsamında kilit yönetici tarafından kaldırıldı...') }}"></textarea>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 10px;">
                    <button type="button" class="btn btn-outline-secondary"
                        onclick="document.getElementById('forceUnlockModal').style.display='none'">{{ __('İptal') }}</button>
                    <button type="submit" class="btn btn-danger" style="display: inline-flex; align-items: center; gap: 6px;">
                        <i data-lucide="unlock" style="width: 16px;"></i> {{ __('Kilidi Kaldır ve Bildir') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
@endcan

{{-- 2. ISO 9001 UYUMLU ROLLBACK (ÖNCEKİ SÜRÜME GERİ DÖNME) MODALI --}}
<div id="rollbackVersionModal" class="modal-overlay"
    style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55); z-index: 1050; justify-content: center; align-items: center; backdrop-filter: blur(3px);">
    <div class="modal-content"
        style="background: #fff; padding: 28px; border-radius: 12px; width: 100%; max-width: 520px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.15);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h2 style="font-size: 1.15rem; margin: 0; color: var(--primary-color); display: flex; align-items: center; gap: 8px;">
                <i data-lucide="rotate-ccw" style="width: 20px; color: var(--accent-color);"></i>
                {{ __('ISO 9001 Sürüm Geri Yükleme') }}
            </h2>
            <button type="button" class="close-modal" onclick="closeRollbackVersionModal()"
                style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text-muted);">&times;</button>
        </div>

        <div class="alert alert-info"
            style="background: #eff6ff; border-left: 4px solid #2563eb; color: #1e40af; padding: 12px; border-radius: 6px; font-size: 0.84rem; margin-bottom: 18px; line-height: 1.45;">
            <strong>{{ __('ISO 9001 İzlenebilirlik Kuralı:') }}</strong>
            {{ __('Geçmiş versiyon kayıtları silinmez. Seçtiğiniz') }} <strong id="rollbackSourceVersionLabel">v1.0</strong>
            {{ __('sürümünün dosyası kopyalanarak yeni aktif sürüm olarak yayınlanacaktır.') }}
        </div>

        <form id="rollbackVersionForm" method="POST" action="">
            @csrf
            <div style="margin-bottom: 20px;">
                <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 6px;">
                    {{ __('Geri Dönüş Gerekçesi (Zorunlu)') }} <span style="color: var(--danger-color);">*</span>
                </label>
                <textarea name="rollback_reason" rows="3" required minlength="5"
                    style="width: 100%; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 6px; font-family: inherit; font-size: 0.9rem;"
                    placeholder="{{ __('Örn: Son revizyondaki tablo hatası nedeniyle onaylı önceki sürüme geri dönüldü...') }}"></textarea>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" class="btn btn-outline-secondary" onclick="closeRollbackVersionModal()">{{ __('Vazgeç') }}</button>
                <button type="submit" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 6px;">
                    <i data-lucide="rotate-ccw" style="width: 16px;"></i> {{ __('Bu Sürüme Geri Dön') }}
                </button>
            </div>
        </form>
    </div>
</div>

{{-- 3. BELGE İPTAL / ARŞİVE ALMA (OBSOLETE / ARCHIVE) MODALI --}}
@can('update', $document)
    <div id="archiveDocumentModal" class="modal-overlay"
        style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55); z-index: 1050; justify-content: center; align-items: center; backdrop-filter: blur(3px);">
        <div class="modal-content"
            style="background: #fff; padding: 28px; border-radius: 12px; width: 100%; max-width: 480px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.15);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h2 style="font-size: 1.15rem; margin: 0; color: var(--danger-color); display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="archive" style="width: 20px;"></i> {{ __('Belgeyi İptal / Arşive Al') }}
                </h2>
                <button type="button" class="close-modal" onclick="document.getElementById('archiveDocumentModal').style.display='none'"
                    style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>

            <div class="alert alert-danger"
                style="background: #fef2f2; border-left: 4px solid #dc2626; color: #991b1b; padding: 12px; border-radius: 6px; font-size: 0.84rem; margin-bottom: 18px;">
                {{ __('Arşive alınan belge yürürlükten kalkar ve salt-okunur hale gelir; üzerinde yeni revizyon yapılamaz.') }}
            </div>

            <form action="{{ route('documents.archive', $document->id) }}" method="POST">
                @csrf
                <div style="margin-bottom: 20px;">
                    <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 6px;">
                        {{ __('İptal / Arşivleme Gerekçesi (Zorunlu)') }} <span style="color: var(--danger-color);">*</span>
                    </label>
                    <textarea name="archive_reason" rows="3" required minlength="5"
                        style="width: 100%; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 6px; font-family: inherit; font-size: 0.9rem;"
                        placeholder="{{ __('Örn: Yeni prosedür yürürlüğe girdiği için bu talimat iptal edilerek arşive kaldırılmıştır...') }}"></textarea>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 10px;">
                    <button type="button" class="btn btn-outline-secondary"
                        onclick="document.getElementById('archiveDocumentModal').style.display='none'">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="btn btn-danger" style="display: inline-flex; align-items: center; gap: 6px;">
                        <i data-lucide="archive" style="width: 16px;"></i> {{ __('Arşive Kaldır') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
@endcan

{{-- 4. ÇOK ADIMLI ONAY AKIŞI BAŞLATMA MODALI (KONTROL EDEN / ONAYLAYAN & OTOMATİK YAYIN) --}}
<div id="startWorkflowModal" class="modal-overlay"
    style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center;">
    <div class="modal-content"
        style="background: #fff; padding: 28px; border-radius: 12px; width: 100%; max-width: 680px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
            <h2 style="font-size: 1.2rem; margin: 0; display: flex; align-items: center; gap: 8px; color: var(--primary-color);">
                <i data-lucide="git-merge" style="width: 20px; color: var(--accent-color);"></i>
                {{ __('Çok Adımlı Kontrol ve Onay Akışını Başlat') }}
            </h2>
            <button type="button" class="close-modal" id="closeStartWorkflowModal"
                style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text-muted);">&times;</button>
        </div>

        <form action="{{ route('documents.workflow.start', $document->id) }}" method="POST">
            @csrf
            <div style="background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; padding: 12px 15px; border-radius: 8px; margin-bottom: 14px; font-size: 0.84rem; line-height: 1.45;">
                {!! __('Her adım için <strong>"Kontrol Eden"</strong> veya <strong>"Onaylayan"</strong> rolü atayabilirsiniz. Aynı adım sırasını verdiğiniz kişiler paralel, artan sıra verdiğiniz kişiler sıralı olarak sürece dahil edilir.') !!}
            </div>

            {{-- HAZIR ONAY AKIŞI ŞABLONU SEÇİCİ (TEK TIKLA DOLDUR) --}}
            @if (!empty($approvalTemplates))
                <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 11px 14px; margin-bottom: 14px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 6px;">
                        <label for="wfTemplatePicker" style="font-size: 0.8rem; font-weight: 800; color: #1e3a8a; margin: 0;">
                            ⚡ {{ __('Hazır Onay Şablonu Seç (Tek Tıkla Doldur)') }}
                        </label>
                        @can('menu.approval_templates')
                            <a href="{{ route('admin.approval-templates.index') }}" style="font-size: 0.74rem; color: #2563eb; font-weight: 600; text-decoration: none;">
                                {{ __('Şablonları Yönet') }} →
                            </a>
                        @endcan
                    </div>
                    <select id="wfTemplatePicker" class="form-control"
                        style="width: 100%; padding: 8px 10px; border: 1px solid #93c5fd; border-radius: 6px; background: #fff; font-size: 0.84rem; font-weight: 600; color: #0f172a;">
                        <option value="">{{ __('-- Şablon seçin veya aşağıdan manuel ekleyin --') }}</option>
                        @foreach ($approvalTemplates as $wfTpl)
                            <option value="{{ $wfTpl['id'] }}">
                                {{ !empty($wfTpl['is_recommended']) ? '⭐ Önerilen: ' : '' }}{{ $wfTpl['name'] }} ({{ count($wfTpl['steps']) }} {{ __('kişi') }})
                            </option>
                        @endforeach
                    </select>
                    <div id="wfTemplateAppliedNote" style="display: none; margin-top: 6px; font-size: 0.76rem; color: #166534; font-weight: 600;"></div>
                </div>
            @endif

            <div id="approversContainer" style="display: flex; flex-direction: column; gap: 12px; max-height: 340px; overflow-y: auto; padding-right: 4px;">
                <div class="approver-row"
                    style="display: flex; gap: 10px; align-items: flex-end; background: #f8fafc; padding: 12px; border-radius: 8px; border: 1px solid #e2e8f0; flex-wrap: wrap;">
                    <div style="flex: 2; min-width: 210px;">
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 4px;">
                            1. {{ __('Personel') }} <span style="color: var(--danger-color);">*</span>
                        </label>
                        @php
                            $allUsersWf = \App\Models\User::with('roles')
                                ->where('is_active', true)
                                ->where('id', '!=', auth()->id())
                                ->orderBy('name')
                                ->get();
                        @endphp
                        <select name="approvers[0][user_id]" class="form-control"
                            style="width: 100%; padding: 9px; border: 1px solid var(--border-color); border-radius: 6px;" required>
                            <option value="">{{ __('-- Kullanıcı Seçin --') }}</option>
                            @foreach ($allUsersWf as $u)
                                <option value="{{ $u->id }}">
                                    {{ $u->name }} ({{ $u->roles->pluck('name')->first() ?? __('Personel') }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div style="flex: 1; min-width: 140px;">
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 4px;">
                            {{ __('Görev / Rol') }}
                        </label>
                        <select name="approvers[0][role_type]" class="form-control"
                            style="width: 100%; padding: 9px; border: 1px solid var(--border-color); border-radius: 6px; font-size: 0.85rem;">
                            <option value="reviewer">{{ __('Kontrol Eden') }}</option>
                            <option value="approver" selected>{{ __('Onaylayan') }}</option>
                        </select>
                    </div>
                    <div style="width: 85px;">
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 4px;">
                            {{ __('Adım') }} <span style="color: var(--danger-color);">*</span>
                        </label>
                        <input type="number" name="approvers[0][step_order]" value="1" min="1"
                            class="form-control"
                            style="width: 100%; padding: 9px; border: 1px solid var(--border-color); border-radius: 6px; text-align: center;" required>
                    </div>
                </div>
            </div>

            <button type="button" id="addApproverBtn" class="btn btn-sm btn-outline-secondary"
                style="margin-top: 12px; width: 100%; border-style: dashed; padding: 8px;">
                <i data-lucide="plus" style="width: 14px;"></i> {{ __('Yeni Kontrol Eden / Onaylayan Adımı Ekle') }}
            </button>

            <div style="margin-top: 16px; padding: 12px 14px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px;">
                <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 0.86rem; font-weight: 600; color: #166534; margin: 0;">
                    <input type="hidden" name="auto_publish_on_approval" value="0">
                    <input type="checkbox" name="auto_publish_on_approval" value="1" checked style="width: 17px; height: 17px; accent-color: #16a34a;">
                    <span>{{ __('Son onay tamamlandığında belgeyi otomatik olarak Yayına al') }}</span>
                </label>
                <small style="display: block; margin-left: 27px; margin-top: 3px; font-size: 0.76rem; color: #15803d;">
                    {{ __('İşareti kaldırırsanız son onaydan sonra belge "Onaylandı" durumunda bekler ve sizin "Yayınla" butonuna basmanızla yayına girer.') }}
                </small>
            </div>

            <div style="margin-top: 20px; text-align: right;">
                <button type="submit" class="btn btn-success" style="padding: 11px 24px; font-size: 1rem; font-weight: 600;">
                    <i data-lucide="rocket" style="width: 18px;"></i> {{ __('Akışı Başlat') }}
                </button>
            </div>
        </form>
    </div>
</div>
