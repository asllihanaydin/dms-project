<div class="dms-item-drawer-overlay" id="batchItemDrawerOverlay">
    <div class="dms-item-drawer">
        <div style="padding: 18px 22px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center;">
            <div>
                <h3 style="margin: 0; font-size: 1.05rem; color: var(--primary-color, #1e3a8a); display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="file-sliders" style="width: 19px; color: var(--accent-color, #2563eb);"></i>
                    {{ __('Belge Bilgilerini Özelleştir') }}
                </h3>
                <div id="drawerFilenameSubtitle" style="font-size: 0.78rem; color: #64748b; margin-top: 2px;"></div>
            </div>
            <button type="button" id="btnCloseItemDrawer" style="background: none; border: none; font-size: 1.5rem; color: #64748b; cursor: pointer; line-height: 1;">&times;</button>
        </div>

        <div style="padding: 20px 22px; overflow-y: auto; flex: 1; display: flex; flex-direction: column; gap: 15px;">
            <input type="hidden" id="drawerItemClientId" value="">

            {{-- BELGE BAŞLIĞI --}}
            <div>
                <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                    {{ __('Belge Başlığı') }} <span class="text-danger">*</span>
                </label>
                <input type="text" id="drawerTitleInput" class="form-control" style="width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.88rem;">
            </div>

            {{-- BELGE METADATA ALANLARI --}}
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
                            {{ __('Belge Türü') }} <span class="text-danger">*</span>
                        </label>
                        <select id="drawerDocumentTypeId" class="form-control" style="width: 100%; padding: 9px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.85rem;">
                            <option value="">{{ __('-- Belge Türü Seçin --') }}</option>
                            @foreach ($documentTypes as $dt)
                                <option value="{{ $dt->id }}" data-req-exp="{{ $dt->requires_expiration_date ? '1' : '0' }}">
                                    {{ $dt->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                            {{ __('İlgili Departman') }}
                        </label>
                        @if (!empty($canSelectAnyDepartment))
                            <select id="drawerDepartmentId" class="form-control" style="width: 100%; padding: 9px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.85rem;">
                                <option value="">{{ __('-- Otomatik (Klasör / Yükleyen Departman) --') }}</option>
                                @foreach ($departments as $dept)
                                    <option value="{{ $dept->id }}">{{ $dept->name }}</option>
                                @endforeach
                            </select>
                        @elseif ($departments->count() > 1)
                            <select id="drawerDepartmentId" class="form-control" style="width: 100%; padding: 9px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.85rem;">
                                <option value="">{{ __('Otomatik') }} ({{ auth()->user()->department?->name ?? __('Kendi Departmanınız') }})</option>
                                @foreach ($departments as $dept)
                                    <option value="{{ $dept->id }}">{{ $dept->name }}</option>
                                @endforeach
                            </select>
                        @else
                            <input type="hidden" id="drawerDepartmentId" value="{{ auth()->user()->department_id ?? '' }}">
                            <div style="width: 100%; padding: 9px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.84rem; background: #f8fafc; color: #334155; display: flex; align-items: center; gap: 6px;">
                                <i data-lucide="building-2" style="width: 14px; color: #2563eb; flex-shrink: 0;"></i>
                                <span>{{ auth()->user()->department?->name ?? __('Klasörden Otomatik') }}</span>
                            </div>
                        @endif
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

                <div>
                    <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                        👤 {{ __('İlgili Personel / Özlük Sahibi (Opsiyonel)') }}
                    </label>
                    <select id="drawerSubjectUserId" class="form-control" style="width: 100%; padding: 9px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.85rem;">
                        <option value="">{{ __('-- Personel Bağlı Değil --') }}</option>
                        @foreach ($allEmployees ?? [] as $emp)
                            <option value="{{ $emp->id }}">{{ $emp->display_label }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- DOKÜMAN TİPİNE ÖZEL DİNAMİK METADATA ALANLARI --}}
                <div id="drawerCustomFieldsBox" style="display: none; padding: 12px; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 8px;"></div>
            </div>

            {{-- GEÇERLİLİK BİTİŞ TARİHİ, GÖZDEN GEÇİRME TARİHİ VE AÇIKLAMA --}}
            <div>
                <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                    {{ __('Geçerlilik Bitiş Tarihi (Opsiyonel)') }}
                </label>
                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 10px;">
                    <input type="date" id="drawerExpireAt" class="form-control" style="flex: 1; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.85rem;">
                    <label style="display: flex; align-items: center; gap: 5px; font-size: 0.82rem; font-weight: 600; cursor: pointer;">
                        <input type="checkbox" id="drawerIsIndefinite" style="width: 15px; height: 15px;">
                        {{ __('Süresiz') }}
                    </label>
                </div>
                <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                    {{ __('Periyodik Gözden Geçirme Tarihi (Opsiyonel)') }} @include('partials.iso10013-tip', ['tip' => 'periodic_review'])
                </label>
                <input type="date" id="drawerReviewAt" class="form-control" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.85rem;">

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 10px;">
                    <div>
                        <label style="font-size: 0.78rem; font-weight: 600; color: #334155; display: block; margin-bottom: 4px;">
                            {{ __('Bölüm Saklama (Yıl)') }}
                        </label>
                        <input type="number" id="drawerDeptRetention" min="0" max="100" placeholder="Örn: 3"
                            class="form-control" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.84rem;">
                    </div>
                    <div>
                        <label style="font-size: 0.78rem; font-weight: 600; color: #334155; display: block; margin-bottom: 4px;">
                            {{ __('Arşiv Saklama (Yıl)') }}
                        </label>
                        <input type="number" id="drawerArchRetention" min="0" max="100" placeholder="Örn: 5"
                            class="form-control" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.84rem;">
                    </div>
                </div>

                <div style="margin-top: 10px;">
                    <label style="font-size: 0.78rem; font-weight: 600; color: #334155; display: block; margin-bottom: 4px;">
                        {{ __('Doküman Kaynağı') }} @include('partials.iso10013-tip', ['tip' => 'external_origin'])
                    </label>
                    <select id="drawerIsoOrigin" class="form-control"
                        onchange="document.getElementById('drawerIsoExternalSourceWrap').style.display = this.value === 'external' ? 'block' : 'none';"
                        style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.84rem;">
                        <option value="internal">{{ __('İç Kaynaklı') }}</option>
                        <option value="external">{{ __('Dış Kaynaklı (Mevzuat/Standart/Müşteri)') }}</option>
                    </select>
                    <div id="drawerIsoExternalSourceWrap" style="display: none; margin-top: 8px;">
                        <input type="text" id="drawerIsoExternalSource" placeholder="{{ __('Dış kaynak kurum/standart adı...') }}"
                            class="form-control" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.84rem;">
                    </div>
                </div>

                @if (!empty($isoStandards))
                    <div style="margin-top: 10px; padding-top: 10px; border-top: 1px dashed #cbd5e1;">
                        <label style="font-size: 0.78rem; font-weight: 700; color: #1e40af; display: block; margin-bottom: 6px;">
                            {{ __('Bu Belgeye Özel Ek ISO Standartları (Opsiyonel)') }}
                        </label>
                        <div style="display: flex; flex-wrap: wrap; gap: 6px;">
                            @foreach ($isoStandards as $isoStd)
                                @php $clr = $isoStd['badge_color'] ?? '#1d4ed8'; @endphp
                                <label style="display: inline-flex; align-items: center; gap: 5px; background: #fff; border: 1px solid #cbd5e1; border-radius: 7px; padding: 4px 8px; font-size: 0.75rem; cursor: pointer;"
                                    title="{{ $isoStd['name'] }}">
                                    <input type="checkbox" class="drawer-iso-std-cb" value="{{ $isoStd['id'] }}">
                                    <span style="font-weight: 700; color: {{ $clr }};">{{ $isoStd['code'] }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            <div>
                <label style="font-size: 0.82rem; font-weight: 600; color: #334155; display: block; margin-bottom: 5px;">
                    {{ __('Yükleme Açıklaması / Not (Opsiyonel)') }}
                </label>
                <textarea id="drawerRevisionReason" class="form-control" rows="3"
                    placeholder="{{ __('Bu belge için özel açıklama notu...') }}"
                    style="width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.85rem;"></textarea>
            </div>
        </div>

        <div style="padding: 16px 22px; background: #f8fafc; border-top: 1px solid #e2e8f0; display: flex; justify-content: flex-end; gap: 10px;">
            <button type="button" id="btnCancelItemDrawer" class="btn btn-outline-secondary" style="padding: 9px 18px;">
                {{ __('Vazgeç') }}
            </button>
            <button type="button" id="btnSaveItemDrawer" class="btn btn-primary" style="padding: 9px 22px; font-weight: 600;">
                {{ __('Kaydet') }}
            </button>
        </div>
    </div>
</div>
