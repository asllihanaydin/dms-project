<div class="dms-item-drawer-overlay" id="batchItemDrawerOverlay">
    <div class="dms-item-drawer">
        <div style="padding: 18px 22px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center;">
            <div>
                <h3 style="margin: 0; font-size: 1.05rem; color: var(--primary-color, #1e3a8a); display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="file-sliders" style="width: 19px; color: var(--accent-color, #2563eb);"></i>
                    {{ __('Belge Kartı Özelleştirme') }}
                </h3>
                <div id="drawerFilenameSubtitle" style="font-size: 0.78rem; color: #64748b; margin-top: 2px;"></div>
            </div>
            <button type="button" id="btnCloseItemDrawer" style="background: none; border: none; font-size: 1.5rem; color: #64748b; cursor: pointer; line-height: 1;">&times;</button>
        </div>

        <div style="padding: 20px 22px; overflow-y: auto; flex: 1; display: flex; flex-direction: column; gap: 15px;">
            <input type="hidden" id="drawerItemClientId" value="">

            {{-- İŞLEM MODU (Yeni Belge vs Mevcut Belgeye Revizyon) --}}
            <div>
                <label style="font-size: 0.82rem; font-weight: 700; color: #334155; display: block; margin-bottom: 6px;">
                    {{ __('Yükleme Modu') }}
                </label>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
                    <button type="button" id="drawerModeBtnNew" class="btn btn-sm btn-outline-primary" style="padding: 9px; font-weight: 600;">
                        ✨ {{ __('Yeni Belge Oluştur') }}
                    </button>
                    <button type="button" id="drawerModeBtnRev" class="btn btn-sm btn-outline-secondary" style="padding: 9px; font-weight: 600;">
                        🔄 {{ __('Mevcut Belgeye Revizyon') }}
                    </button>
                </div>
            </div>

            {{-- REVİZYON HEDEF BELGE SEÇİCİ & MAJOR/MINOR --}}
            <div id="drawerRevisionSection" style="display: none; background: #ecfdf5; border: 1px solid #a7f3d0; padding: 14px; border-radius: 10px; flex-direction: column; gap: 12px;">
                <div>
                    <label style="font-size: 0.82rem; font-weight: 700; color: #065f46; display: block; margin-bottom: 5px;">
                        {{ __('Hedef Belge (Kod veya Başlık ile Ara)') }} <span class="text-danger">*</span>
                    </label>
                    <select id="drawerTargetDocSelect" placeholder="{{ __('Örn: PR-OPX-001 veya Satınalma...') }}"></select>
                </div>

                <div id="drawerConflictWarning" style="display: none; background: #fffbeb; border: 1px solid #fcd34d; color: #92400e; padding: 10px; border-radius: 7px; font-size: 0.8rem; font-weight: 600;"></div>

                <div>
                    <label style="font-size: 0.82rem; font-weight: 700; color: #065f46; display: block; margin-bottom: 5px;">
                        {{ __('Versiyon Artış Tipi') }}
                    </label>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
                        <label style="display: flex; align-items: center; gap: 6px; background: #fff; padding: 8px 10px; border-radius: 6px; border: 1px solid #a7f3d0; cursor: pointer; font-size: 0.82rem; font-weight: 600;">
                            <input type="radio" name="drawer_revision_type" value="minor" checked>
                            <span id="drawerMinorLabel">Minor (+0.1)</span>
                        </label>
                        <label style="display: flex; align-items: center; gap: 6px; background: #fff; padding: 8px 10px; border-radius: 6px; border: 1px solid #a7f3d0; cursor: pointer; font-size: 0.82rem; font-weight: 600;">
                            <input type="radio" name="drawer_revision_type" value="major">
                            <span id="drawerMajorLabel">Major (+1.0)</span>
                        </label>
                    </div>
                </div>
            </div>

            {{-- BELGE BAŞLIĞI --}}
            <div>
                <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                    {{ __('Belge Başlığı') }} <span class="text-danger">*</span>
                </label>
                <input type="text" id="drawerTitleInput" class="form-control" style="width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.88rem;">
            </div>

            {{-- YENİ BELGE METADATA ALANLARI --}}
            <div id="drawerNewDocFields" style="display: flex; flex-direction: column; gap: 14px;">
                <div>
                    <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                        {{ __('Hedef Klasör') }} <span class="text-danger">*</span>
                    </label>
                    <select id="drawerFolderId" class="form-control" style="width: 100%; padding: 9px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.86rem;">
                        <option value="">{{ __('-- Klasör Seçiniz --') }}</option>
                        @foreach ($flatFolders as $id => $path)
                            <option value="{{ $id }}">{{ $path }}</option>
                        @endforeach
                    </select>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <div>
                        <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                            {{ __('Doküman Tipi') }} <span class="text-danger">*</span>
                        </label>
                        <select id="drawerDocumentTypeId" class="form-control" style="width: 100%; padding: 9px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.85rem;">
                            <option value="">{{ __('-- Tip Seçin --') }}</option>
                            @foreach ($documentTypes as $dt)
                                @if (!$dt->is_form_based)
                                    <option value="{{ $dt->id }}" data-req-exp="{{ $dt->requires_expiration_date ? '1' : '0' }}">
                                        {{ $dt->name }}
                                    </option>
                                @endif
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                            {{ __('İlgili Departman') }}
                        </label>
                        <select id="drawerDepartmentId" class="form-control" style="width: 100%; padding: 9px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.85rem;">
                            <option value="">{{ __('-- Klasörden Miras --') }}</option>
                            @foreach ($departments as $dept)
                                <option value="{{ $dept->id }}">{{ $dept->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                        {{ __('Gizlilik Seviyesi') }} <span class="text-danger">*</span>
                    </label>
                    <select id="drawerPrivacyLevel" class="form-control" style="width: 100%; padding: 9px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.86rem;">
                        @foreach ($privacyLevels as $key => $label)
                            <option value="{{ $key }}">{{ __($label) }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- DOKÜMAN TİPİNE ÖZEL DİNAMİK METADATA ALANLARI --}}
                <div id="drawerCustomFieldsBox" style="display: none; padding: 12px; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 8px;"></div>
            </div>

            {{-- GEÇERLİLİK BİTİŞ TARİHİ, GÖZDEN GEÇİRME TARİHİ VE AÇIKLAMA --}}
            <div>
                <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                    {{ __('Geçerlilik Bitiş Tarihi') }}
                </label>
                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 10px;">
                    <input type="date" id="drawerExpireAt" class="form-control" style="flex: 1; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.85rem;">
                    <label style="display: flex; align-items: center; gap: 5px; font-size: 0.82rem; font-weight: 600; cursor: pointer;">
                        <input type="checkbox" id="drawerIsIndefinite" style="width: 15px; height: 15px;">
                        {{ __('Süresiz') }}
                    </label>
                </div>
                <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                    {{ __('Periyodik Gözden Geçirme Tarihi (ISO 9001)') }}
                </label>
                <input type="date" id="drawerReviewAt" class="form-control" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.85rem;">
            </div>

            <div>
                <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                    {{ __('Revizyon / Yükleme Açıklaması') }}
                </label>
                <textarea id="drawerRevisionReason" class="form-control" rows="3"
                    placeholder="{{ __('Bu belge veya revizyon için özel açıklama notu...') }}"
                    style="width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.85rem;"></textarea>
            </div>
        </div>

        <div style="padding: 16px 22px; background: #f8fafc; border-top: 1px solid #e2e8f0; display: flex; justify-content: flex-end; gap: 10px;">
            <button type="button" id="btnCancelItemDrawer" class="btn btn-outline-secondary" style="padding: 9px 18px;">
                {{ __('Vazgeç') }}
            </button>
            <button type="button" id="btnSaveItemDrawer" class="btn btn-primary" style="padding: 9px 22px; font-weight: 600;">
                {{ __('Kart Bilgilerini Kaydet') }}
            </button>
        </div>
    </div>
</div>
