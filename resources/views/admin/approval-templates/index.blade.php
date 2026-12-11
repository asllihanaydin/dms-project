@extends('layouts.app')

@section('content')
    <div class="page-header flex-between" style="margin-bottom: 24px; flex-wrap: wrap; gap: 14px;">
        <div>
            <h1 class="page-title" style="display: flex; align-items: center; gap: 10px;">
                <i data-lucide="git-merge" style="width: 26px; color: var(--primary-color);"></i>
                {{ __('Hazır Onay Akışı Şablonları') }}
            </h1>
            <p class="text-muted" style="margin: 4px 0 0 0;">
                {{ __('Sık kullanılan sıralı ve paralel onay rotalarını tanımlayın; kullanıcılar belge yüklerken veya onay başlatırken tek tıkla doldursun.') }}
            </p>
        </div>
        <button type="button" class="btn btn-primary" onclick="openApprovalTemplateModal(null)"
            style="display: inline-flex; align-items: center; gap: 7px; font-weight: 700;">
            <i data-lucide="plus-circle" style="width: 17px;"></i> {{ __('Yeni Onay Şablonu Ekle') }}
        </button>
    </div>

    @if (session('success'))
        <div class="alert alert-success" style="background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; padding: 14px 18px; border-radius: 8px; margin-bottom: 18px;">
            <strong>{{ __('Başarılı:') }}</strong> {{ session('success') }}
        </div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: 14px 18px; border-radius: 8px; margin-bottom: 18px;">
            <strong>{{ __('Hata:') }}</strong> {{ session('error') }}
        </div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: 14px 18px; border-radius: 8px; margin-bottom: 18px;">
            <ul style="margin: 0; padding-left: 18px;">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-left: 4px solid #2563eb; border-radius: 10px; padding: 14px 18px; margin-bottom: 22px; font-size: 0.85rem; color: #1e3a8a; line-height: 1.55;">
        <strong>{{ __('Nasıl Çalışır?') }}</strong>
        {{ __('Burada tanımladığınız şablonlar hem "Belge Yükle" ekranındaki Onay Akışı bölümünde hem de belge detayındaki "Onay Akışını Başlat" penceresinde tek tıkla seçilebilir. Aynı adım numarasını verdiğiniz kişiler paralel, artan adım numaraları ise sırayla onay verir. Departman veya belge türü seçerseniz ilgili belgelerde "Önerilen" olarak en üstte çıkar.') }}
    </div>

    @if (empty($templates))
        <div class="card" style="background: #fff; border: 1px dashed #cbd5e1; border-radius: 12px; padding: 48px 24px; text-align: center;">
            <i data-lucide="git-merge" style="width: 44px; height: 44px; color: #94a3b8; margin-bottom: 10px;"></i>
            <h3 style="margin: 0 0 6px 0; color: #0f172a;">{{ __('Henüz Onay Akışı Şablonu Tanımlanmamış') }}</h3>
            <p style="margin: 0 0 18px 0; color: #64748b; font-size: 0.9rem;">
                {{ __('Örn: "Kalite Prosedürü Onayı", "Ticari Sözleşme Onayı (Hukuk → Finans → GMY)" veya "İSG Talimat Onayı" gibi hazır rotalar oluşturabilirsiniz.') }}
            </p>
            <button type="button" class="btn btn-primary" onclick="openApprovalTemplateModal(null)" style="font-weight: 700;">
                + {{ __('İlk Şablonu Oluştur') }}
            </button>
        </div>
    @else
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(430px, 1fr)); gap: 18px;">
            @foreach ($templates as $tpl)
                @php
                    $isActive = !empty($tpl['is_active']);
                    $deptIds = (array) ($tpl['department_ids'] ?? []);
                    $typeIds = (array) ($tpl['document_type_ids'] ?? []);
                    $steps = (array) ($tpl['steps'] ?? []);
                    $groupedSteps = [];
                    foreach ($steps as $st) {
                        $ord = (int) ($st['step_order'] ?? 1);
                        $groupedSteps[$ord][] = $st;
                    }
                    ksort($groupedSteps);
                @endphp
                <div class="card" style="background: var(--surface-color); border: 1px solid var(--border-color); border-top: 4px solid {{ $isActive ? '#2563eb' : '#94a3b8' }}; border-radius: 12px; padding: 18px 20px; opacity: {{ $isActive ? '1' : '0.68' }}; display: flex; flex-direction: column; justify-content: space-between; gap: 14px;">
                    <div>
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-bottom: 6px;">
                            <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                @if ($isActive)
                                    <span style="background: #dcfce7; color: #166534; font-weight: 700; font-size: 0.7rem; padding: 2px 8px; border-radius: 999px;">{{ __('AKTİF') }}</span>
                                @else
                                    <span style="background: #f1f5f9; color: #64748b; font-weight: 700; font-size: 0.7rem; padding: 2px 8px; border-radius: 999px;">{{ __('PASİF') }}</span>
                                @endif
                                <span style="background: #eff6ff; color: #1d4ed8; font-weight: 700; font-size: 0.7rem; padding: 2px 8px; border-radius: 999px;">
                                    {{ count($steps) }} {{ __('Kişi') }} · {{ count($groupedSteps) }} {{ __('Adım') }}
                                </span>
                                @if (!empty($tpl['auto_publish_on_approval']))
                                    <span style="background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; font-weight: 700; font-size: 0.68rem; padding: 2px 7px; border-radius: 999px;">
                                        🚀 {{ __('Otomatik Yayın') }}
                                    </span>
                                @endif
                            </div>
                        </div>

                        <h3 style="margin: 6px 0 4px 0; font-size: 1.04rem; color: var(--text-color);">{{ $tpl['name'] }}</h3>
                        @if (!empty($tpl['description']))
                            <p style="margin: 0 0 10px 0; font-size: 0.8rem; color: var(--text-muted); line-height: 1.45;">{{ $tpl['description'] }}</p>
                        @endif

                        {{-- Görsel Onay Akışı Şeması --}}
                        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 12px; margin-top: 8px;">
                            <div style="font-size: 0.74rem; font-weight: 700; color: #475569; margin-bottom: 8px;">
                                {{ __('Onay Rotası:') }}
                            </div>
                            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 6px;">
                                @foreach ($groupedSteps as $stepNo => $stepUsers)
                                    @if (!$loop->first)
                                        <span style="color: #94a3b8; font-weight: 800; font-size: 0.85rem;">→</span>
                                    @endif
                                    <div style="background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; padding: 5px 9px; font-size: 0.75rem;">
                                        <div style="font-size: 0.66rem; font-weight: 800; color: #2563eb; margin-bottom: 2px;">
                                            {{ $stepNo }}. {{ __('Adım') }} {{ count($stepUsers) > 1 ? '(' . __('Paralel') . ')' : '' }}
                                        </div>
                                        @foreach ($stepUsers as $su)
                                            @php
                                                $uName = $userMap[$su['user_id']] ?? ('Pasif Kullanıcı #' . $su['user_id']);
                                                $isRev = ($su['role_type'] ?? 'approver') === 'reviewer';
                                            @endphp
                                            <div style="display: flex; align-items: center; gap: 4px; line-height: 1.4;">
                                                <span style="font-size: 0.66rem; font-weight: 700; padding: 0 5px; border-radius: 4px; background: {{ $isRev ? '#fef3c7' : '#dcfce7' }}; color: {{ $isRev ? '#92400e' : '#166534' }};">
                                                    {{ $isRev ? __('Kontrol') : __('Onay') }}
                                                </span>
                                                <span style="font-weight: 600; color: #0f172a;">{{ $uName }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- Kapsam Bilgisi --}}
                        <div style="margin-top: 10px; font-size: 0.75rem; color: #475569;">
                            @if (empty($deptIds) && empty($typeIds))
                                <span style="display: inline-block; background: #eff6ff; color: #1d4ed8; padding: 2px 8px; border-radius: 6px; font-weight: 600;">
                                    🌐 {{ __('Tüm Departmanlara ve Belge Türlerine Açık') }}
                                </span>
                            @else
                                @if (!empty($deptIds))
                                    <div style="margin-bottom: 4px;">
                                        <strong>{{ __('Departmanlar:') }}</strong>
                                        @foreach (array_slice($deptIds, 0, 4) as $dId)
                                            <span style="display: inline-block; background: #f1f5f9; border: 1px solid #cbd5e1; padding: 1px 6px; border-radius: 5px; margin: 1px 2px 0 0; font-size: 0.71rem;">
                                                {{ $departmentMap[$dId] ?? ('#' . $dId) }}
                                            </span>
                                        @endforeach
                                        @if (count($deptIds) > 4)
                                            <span style="color: #64748b;">+{{ count($deptIds) - 4 }}</span>
                                        @endif
                                    </div>
                                @endif
                                @if (!empty($typeIds))
                                    <div>
                                        <strong>{{ __('Belge Türleri:') }}</strong>
                                        @foreach ($typeIds as $tId)
                                            <span style="display: inline-block; background: #f1f5f9; border: 1px solid #cbd5e1; padding: 1px 6px; border-radius: 5px; margin: 1px 2px 0 0; font-size: 0.71rem;">
                                                {{ $docTypeMap[$tId] ?? ('#' . $tId) }}
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            @endif
                        </div>
                    </div>

                    <div style="display: flex; justify-content: flex-end; gap: 8px; border-top: 1px solid #f1f5f9; padding-top: 12px; flex-wrap: wrap;">
                        <button type="button" class="btn btn-sm btn-outline-primary"
                            onclick='openApprovalTemplateModal(@json($tpl))'
                            style="display: inline-flex; align-items: center; gap: 5px;">
                            <i data-lucide="edit-3" style="width: 14px;"></i> {{ __('Düzenle') }}
                        </button>
                        <form action="{{ route('admin.approval-templates.toggle', $tpl['id']) }}" method="POST" style="margin: 0;">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="btn btn-sm {{ $isActive ? 'btn-outline-secondary' : 'btn-success' }}">
                                {{ $isActive ? __('Pasife Al') : __('Aktif Et') }}
                            </button>
                        </form>
                        <form action="{{ route('admin.approval-templates.destroy', $tpl['id']) }}" method="POST" style="margin: 0;"
                            onsubmit="return confirm('{{ __('Bu onay akışı şablonunu silmek istediğinize emin misiniz?') }}');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger">{{ __('Sil') }}</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- OLUŞTURMA / DÜZENLEME MODALI --}}
    <div id="approvalTemplateModal"
        style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.65); z-index: 10050; justify-content: center; align-items: center; padding: 18px; backdrop-filter: blur(3px);"
        onclick="if (event.target === this) this.style.display='none';">
        <div style="background: #fff; border-radius: 14px; width: 100%; max-width: 880px; max-height: 92vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 25px 60px rgba(0,0,0,0.3);">
            <div style="padding: 16px 22px; background: linear-gradient(135deg, #1e3a8a, #2563eb); color: #fff; display: flex; align-items: center; justify-content: space-between;">
                <div style="font-weight: 800; font-size: 1.05rem;" id="wfTplModalTitle">
                    {{ __('Yeni Onay Akışı Şablonu Ekle') }}
                </div>
                <button type="button" onclick="document.getElementById('approvalTemplateModal').style.display='none'"
                    style="background: rgba(255,255,255,0.18); border: none; color: #fff; width: 32px; height: 32px; border-radius: 8px; font-size: 1.3rem; cursor: pointer;">&times;</button>
            </div>

            <form id="approvalTemplateForm" method="POST" action="{{ route('admin.approval-templates.store') }}"
                style="display: flex; flex-direction: column; overflow: hidden; flex: 1;"
                onsubmit="return serializeApprovalStepsBeforeSubmit()">
                @csrf
                <input type="hidden" name="_method" id="wfTplFormMethod" value="POST">
                <input type="hidden" name="steps_json" id="wfTplStepsJsonInput" value="[]">

                <div style="padding: 20px 24px; overflow-y: auto; flex: 1; background: #f8fafc;">
                    {{-- 1. Şablon Bilgileri --}}
                    <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; margin-bottom: 16px;">
                        <div style="font-weight: 800; font-size: 0.88rem; color: #1e3a8a; margin-bottom: 10px;">
                            1. {{ __('Şablon Bilgileri') }}
                        </div>
                        <div style="display: grid; grid-template-columns: 1.2fr 1.8fr; gap: 12px; margin-bottom: 12px;">
                            <div>
                                <label style="display: block; font-size: 0.78rem; font-weight: 700; margin-bottom: 4px;">{{ __('Şablon Adı *') }}</label>
                                <input type="text" name="name" id="wfTplName" class="form-control" placeholder="Örn: Ticari Sözleşme Onayı" required>
                            </div>
                            <div>
                                <label style="display: block; font-size: 0.78rem; font-weight: 700; margin-bottom: 4px;">{{ __('Kısa Açıklama') }}</label>
                                <input type="text" name="description" id="wfTplDesc" class="form-control" placeholder="Örn: Hukuk kontrolü sonrası Finans ve GMY onayı">
                            </div>
                        </div>
                        <div style="display: flex; gap: 22px; flex-wrap: wrap;">
                            <label style="display: inline-flex; align-items: center; gap: 7px; font-size: 0.82rem; font-weight: 600; cursor: pointer;">
                                <input type="checkbox" name="is_active" id="wfTplActive" value="1" checked>
                                {{ __('Şablon Aktif') }}
                            </label>
                            <label style="display: inline-flex; align-items: center; gap: 7px; font-size: 0.82rem; font-weight: 600; cursor: pointer;">
                                <input type="checkbox" name="auto_publish_on_approval" id="wfTplAutoPublish" value="1" checked>
                                {{ __('Son onay tamamlandığında belgeyi otomatik yayına al') }}
                            </label>
                        </div>
                    </div>

                    {{-- 2. Onay Adımları Oluşturucu --}}
                    <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; margin-bottom: 16px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; gap: 10px; flex-wrap: wrap;">
                            <div>
                                <div style="font-weight: 800; font-size: 0.88rem; color: #1e3a8a;">
                                    2. {{ __('Sıralı / Paralel Onay Adımları *') }}
                                </div>
                                <div style="font-size: 0.75rem; color: #64748b;">
                                    {{ __('Aynı adım numarası verilen kişiler paralel, artan adım numaraları ise sırayla onaylar.') }}
                                </div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="addApprovalTplStepRow()"
                                style="font-weight: 700;">
                                + {{ __('Adım Ekle') }}
                            </button>
                        </div>

                        <div id="wfTplStepsContainer" style="display: flex; flex-direction: column; gap: 8px;"></div>
                    </div>

                    {{-- 3. Kapsam (Opsiyonel) --}}
                    <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px;">
                        <div style="font-weight: 800; font-size: 0.88rem; color: #1e3a8a; margin-bottom: 4px;">
                            3. {{ __('Önerilen Departman ve Belge Türleri (Opsiyonel)') }}
                        </div>
                        <p style="margin: 0 0 10px 0; font-size: 0.75rem; color: #64748b;">
                            {{ __('Hiçbir departman seçmezseniz şablon tüm şirkete açık olur. Departman veya belge türü seçerseniz o belgelerde en üstte önerilir.') }}
                        </p>

                        <div style="display: grid; grid-template-columns: 1.4fr 1fr; gap: 14px;">
                            <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px;">
                                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px;">
                                    <label style="font-size: 0.78rem; font-weight: 700; margin: 0;">{{ __('Departmanlar') }}</label>
                                    <input type="text" id="wfTplDeptSearch" placeholder="Departman ara..."
                                        oninput="filterWfTplDepts(this.value)"
                                        style="font-size: 0.74rem; padding: 3px 8px; border: 1px solid #cbd5e1; border-radius: 5px; width: 165px;">
                                </div>
                                <div id="wfTplDeptList" style="max-height: 145px; overflow-y: auto; display: flex; flex-direction: column; gap: 4px; font-size: 0.78rem;">
                                    @foreach ($departments as $dept)
                                        <label class="wf-tpl-dept-row" data-name="{{ mb_strtolower($dept->name) }}"
                                            style="display: flex; align-items: center; gap: 7px; padding: 2px 4px; cursor: pointer;">
                                            <input type="checkbox" name="department_ids[]" value="{{ $dept->id }}" class="wf-tpl-dept-cb">
                                            <span>{{ $dept->name }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>

                            <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px;">
                                <label style="display: block; font-size: 0.78rem; font-weight: 700; margin-bottom: 6px;">
                                    {{ __('Belge Türleri') }}
                                </label>
                                <div style="display: flex; flex-direction: column; gap: 6px; font-size: 0.78rem;">
                                    @foreach ($documentTypes as $dt)
                                        <label style="display: flex; align-items: center; gap: 7px; cursor: pointer;">
                                            <input type="checkbox" name="document_type_ids[]" value="{{ $dt->id }}" class="wf-tpl-type-cb">
                                            <span>{{ $dt->name }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div style="padding: 14px 22px; background: #fff; border-top: 1px solid #e2e8f0; display: flex; justify-content: flex-end; gap: 10px;">
                    <button type="button" class="btn btn-outline-secondary"
                        onclick="document.getElementById('approvalTemplateModal').style.display='none'">{{ __('İptal') }}</button>
                    <button type="submit" class="btn btn-primary" style="font-weight: 700;">{{ __('Şablonu Kaydet') }}</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        (function () {
            const USERS_LIST = @json($usersForJs);
            const STORE_URL = @json(route('admin.approval-templates.store'));
            const UPDATE_BASE_URL = @json(url('/admin/approval-templates'));
            let currentSteps = [];

            function escapeHtml(val) {
                return String(val ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            window.filterWfTplDepts = function (q) {
                const needle = String(q || '').trim().toLocaleLowerCase('tr');
                document.querySelectorAll('#wfTplDeptList .wf-tpl-dept-row').forEach(function (row) {
                    const name = (row.getAttribute('data-name') || '').toLocaleLowerCase('tr');
                    row.style.display = (!needle || name.indexOf(needle) !== -1) ? 'flex' : 'none';
                });
            };

            function renderStepsList() {
                const container = document.getElementById('wfTplStepsContainer');
                if (!container) return;

                if (currentSteps.length === 0) {
                    container.innerHTML = '<div style="text-align:center; padding:16px; color:#94a3b8; font-size:0.8rem; border:1px dashed #cbd5e1; border-radius:8px;">En az 1 onay/kontrol adımı eklemelisiniz.</div>';
                    return;
                }

                const buildUserOptions = function (selectedId) {
                    let html = '<option value="">-- Personel Seçin --</option>';
                    USERS_LIST.forEach(function (u) {
                        const label = u.name + (u.department ? (' — ' + u.department) : '') + ' (' + u.role + ')';
                        html += `<option value="${Number(u.id)}" ${Number(u.id) === Number(selectedId) ? 'selected' : ''}>${escapeHtml(label)}</option>`;
                    });
                    return html;
                };

                container.innerHTML = currentSteps.map(function (st, idx) {
                    return `
                        <div style="display:grid; grid-template-columns: 82px 150px 1fr 34px; gap:8px; align-items:center; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:8px 10px;">
                            <div>
                                <div style="font-size:0.68rem; font-weight:700; color:#64748b; margin-bottom:2px;">ADIM NO</div>
                                <input type="number" min="1" max="20" value="${Number(st.step_order || 1)}"
                                    onchange="updateApprovalTplStep(${idx}, 'step_order', Math.max(1, Number(this.value) || 1))"
                                    style="width:100%; padding:6px; border:1px solid #cbd5e1; border-radius:6px; font-size:0.8rem; font-weight:700; text-align:center; background:#fff;">
                            </div>
                            <div>
                                <div style="font-size:0.68rem; font-weight:700; color:#64748b; margin-bottom:2px;">GÖREV</div>
                                <select onchange="updateApprovalTplStep(${idx}, 'role_type', this.value)"
                                    style="width:100%; padding:6px 8px; border:1px solid #cbd5e1; border-radius:6px; font-size:0.8rem; background:#fff;">
                                    <option value="reviewer" ${st.role_type === 'reviewer' ? 'selected' : ''}>Kontrol Eden</option>
                                    <option value="approver" ${st.role_type !== 'reviewer' ? 'selected' : ''}>Onaylayan</option>
                                </select>
                            </div>
                            <div>
                                <div style="font-size:0.68rem; font-weight:700; color:#64748b; margin-bottom:2px;">PERSONEL</div>
                                <select onchange="updateApprovalTplStep(${idx}, 'user_id', Number(this.value) || 0)"
                                    style="width:100%; padding:6px 8px; border:1px solid #cbd5e1; border-radius:6px; font-size:0.8rem; background:#fff;">
                                    ${buildUserOptions(st.user_id)}
                                </select>
                            </div>
                            <button type="button" onclick="removeApprovalTplStep(${idx})" title="Adımı Kaldır"
                                style="align-self:end; background:#fee2e2; color:#b91c1c; border:1px solid #fecaca; border-radius:6px; height:32px; cursor:pointer; font-weight:700;">&times;</button>
                        </div>
                    `;
                }).join('');
            }

            window.addApprovalTplStepRow = function () {
                const maxOrder = currentSteps.reduce((m, s) => Math.max(m, Number(s.step_order || 1)), 0);
                currentSteps.push({
                    step_order: maxOrder + 1,
                    role_type: 'approver',
                    user_id: 0
                });
                renderStepsList();
            };

            window.removeApprovalTplStep = function (idx) {
                currentSteps.splice(idx, 1);
                renderStepsList();
            };

            window.updateApprovalTplStep = function (idx, field, val) {
                if (currentSteps[idx]) currentSteps[idx][field] = val;
            };

            window.serializeApprovalStepsBeforeSubmit = function () {
                const valid = currentSteps.filter(s => Number(s.user_id) > 0);
                if (valid.length === 0) {
                    alert('Lütfen en az 1 geçerli personel seçin.');
                    return false;
                }
                document.getElementById('wfTplStepsJsonInput').value = JSON.stringify(valid);
                return true;
            };

            window.openApprovalTemplateModal = function (tpl) {
                const modal = document.getElementById('approvalTemplateModal');
                const form = document.getElementById('approvalTemplateForm');
                const methodInput = document.getElementById('wfTplFormMethod');
                const titleEl = document.getElementById('wfTplModalTitle');

                document.getElementById('wfTplDeptSearch').value = '';
                filterWfTplDepts('');
                document.querySelectorAll('.wf-tpl-dept-cb, .wf-tpl-type-cb').forEach(cb => { cb.checked = false; });

                if (tpl) {
                    titleEl.textContent = 'Onay Şablonunu Düzenle — ' + tpl.name;
                    form.action = UPDATE_BASE_URL + '/' + encodeURIComponent(tpl.id);
                    methodInput.value = 'PUT';
                    document.getElementById('wfTplName').value = tpl.name || '';
                    document.getElementById('wfTplDesc').value = tpl.description || '';
                    document.getElementById('wfTplActive').checked = !!tpl.is_active;
                    document.getElementById('wfTplAutoPublish').checked = !!tpl.auto_publish_on_approval;

                    const dSet = new Set((tpl.department_ids || []).map(Number));
                    const tSet = new Set((tpl.document_type_ids || []).map(Number));
                    document.querySelectorAll('.wf-tpl-dept-cb').forEach(cb => { cb.checked = dSet.has(Number(cb.value)); });
                    document.querySelectorAll('.wf-tpl-type-cb').forEach(cb => { cb.checked = tSet.has(Number(cb.value)); });

                    currentSteps = JSON.parse(JSON.stringify(tpl.steps || []));
                } else {
                    titleEl.textContent = 'Yeni Onay Akışı Şablonu Ekle';
                    form.action = STORE_URL;
                    methodInput.value = 'POST';
                    document.getElementById('wfTplName').value = '';
                    document.getElementById('wfTplDesc').value = '';
                    document.getElementById('wfTplActive').checked = true;
                    document.getElementById('wfTplAutoPublish').checked = true;
                    currentSteps = [{ step_order: 1, role_type: 'reviewer', user_id: 0 }, { step_order: 2, role_type: 'approver', user_id: 0 }];
                }

                renderStepsList();
                modal.style.display = 'flex';
            };
        })();
    </script>
@endsection
