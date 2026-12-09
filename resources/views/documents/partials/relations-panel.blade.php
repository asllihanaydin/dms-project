<div id="tab-relations" class="tab-pane" style="display: none; opacity: 0; transition: opacity 0.3s;">
    <div class="tab-header flex-between" style="margin-bottom: 25px; flex-wrap: wrap; gap: 15px;">
        <div>
            <h2 style="font-size: 1.25rem; margin-bottom: 5px; display: flex; align-items: center; flex-wrap: wrap; gap: 8px;">
                <i data-lucide="git-branch" style="width: 22px; color: var(--primary-color);"></i>
                {{ __('İlişkili Dokümanlar ve ISO Hiyerarşisi') }}
                @include('partials.iso10013-tip', ['tip' => 'document_relations'])
            </h2>
            <p class="text-muted" style="font-size: 0.9rem; margin: 0;">
                {{ __('Bu dokümanın bağlı olduğu üst prosedürler, alt talimat/formlar ve atıf yapılan ilgili dokümanlar.') }}
            </p>
        </div>
    </div>

    {{-- YENİ İLİŞKİ EKLEME FORMU (Sadece güncelleme yetkisi olanlar için) --}}
    @can('update', $document)
        <div style="background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 10px; padding: 20px; margin-bottom: 25px;">
            <h4 style="margin: 0 0 15px 0; font-size: 0.95rem; color: var(--primary-color); display: flex; align-items: center; gap: 8px;">
                <i data-lucide="link-2" style="width: 18px;"></i>
                {{ __('Yeni Doküman İlişkisi Tanımla') }}
            </h4>

            <form action="{{ route('documents.relations.store', $document->id) }}" method="POST" id="addDocumentRelationForm">
                @csrf
                <input type="hidden" name="target_document_id" id="selectedTargetDocId" required>

                <div style="display: grid; grid-template-columns: 2fr 1.2fr 1.5fr auto; gap: 12px; align-items: start;">
                    {{-- 1. Hedef Belge Canlı Arama --}}
                    <div style="position: relative;">
                        <label style="display: block; font-size: 0.78rem; font-weight: 700; color: #475569; margin-bottom: 5px;">
                            {{ __('HEDEF DOKÜMAN ARA (KOD VEYA BAŞLIK)') }} <span class="text-danger">*</span>
                        </label>
                        <div style="position: relative;">
                            <input type="text" id="relationTargetSearchInput" class="form-control"
                                placeholder="{{ __('Örn: PR-01, Kalite El Kitabı...') }}"
                                autocomplete="off" style="height: 40px; padding-right: 32px;">
                            <button type="button" id="clearRelationTargetBtn"
                                style="display: none; position: absolute; right: 8px; top: 50%; transform: translateY(-50%); background: none; border: none; color: #dc2626; cursor: pointer; font-weight: bold;">
                                &times;
                            </button>
                        </div>
                        <div id="selectedTargetDocBadge" style="display: none; margin-top: 6px; padding: 6px 10px; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 6px; font-size: 0.8rem; color: #1e40af; font-weight: 600;"></div>

                        {{-- Sonuç Açılır Listesi --}}
                        <div id="relationSearchResultsDropdown"
                            style="display: none; position: absolute; left: 0; right: 0; top: 70px; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; box-shadow: 0 10px 25px -5px rgba(0,0,0,0.15); max-height: 260px; overflow-y: auto; z-index: 60;">
                        </div>
                    </div>

                    {{-- 2. İlişki Tipi --}}
                    <div>
                        <label style="display: block; font-size: 0.78rem; font-weight: 700; color: #475569; margin-bottom: 5px;">
                            {{ __('İLİŞKİ TİPİ') }} <span class="text-danger">*</span>
                        </label>
                        @php
                            $relationTypesMap = defined('\App\Models\DocumentRelation::RELATION_TYPES')
                                ? \App\Models\DocumentRelation::RELATION_TYPES
                                : [
                                    'parent' => 'Üst Doküman (Ana Prosedür)',
                                    'child' => 'Alt Doküman (Bağlı Talimat / Form)',
                                    'reference' => 'Atıf Yapılan / Referans Doküman',
                                    'related' => 'İlgili / İlişkili Doküman',
                                ];
                        @endphp
                        <select name="relation_type" class="form-control" style="height: 40px;" required>
                            @foreach ($relationTypesMap as $typeKey => $typeLabel)
                                <option value="{{ $typeKey }}">{{ $typeLabel }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- 3. Açıklama / Not --}}
                    <div>
                        <label style="display: block; font-size: 0.78rem; font-weight: 700; color: #475569; margin-bottom: 5px;">
                            {{ __('İLİŞKİ NOTU (OPSİYONEL)') }}
                        </label>
                        <input type="text" name="note" class="form-control" maxlength="500"
                            placeholder="{{ __('Örn: Madde 5.2 gereği ilgili form...') }}" style="height: 40px;">
                    </div>

                    {{-- 4. Kaydet Butonu --}}
                    <div style="padding-top: 23px;">
                        <button type="submit" id="submitRelationBtn" class="btn btn-primary"
                            style="height: 40px; padding: 0 18px; display: inline-flex; align-items: center; gap: 6px; white-space: nowrap;" disabled>
                            <i data-lucide="plus-circle" style="width: 16px;"></i> {{ __('İlişkilendir') }}
                        </button>
                    </div>
                </div>
            </form>
        </div>
    @endcan

    @php
        $outgoing = $document->outgoingRelations ?? collect();
        $incoming = $document->incomingRelations ?? collect();
        $hasAnyRelation = $outgoing->isNotEmpty() || $incoming->isNotEmpty();
    @endphp

    @if (!$hasAnyRelation)
        <div style="text-align: center; padding: 45px 20px; background: #f8fafc; border-radius: 12px; border: 2px dashed #cbd5e1;">
            <div style="width: 60px; height: 60px; background: #e2e8f0; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 12px;">
                <i data-lucide="git-branch" style="width: 28px; height: 28px; color: #64748b;"></i>
            </div>
            <h4 style="margin: 0 0 6px 0; color: var(--text-color);">{{ __('Henüz İlişkili Doküman Tanımlanmamış') }}</h4>
            <p style="margin: 0; color: var(--text-muted); font-size: 0.9rem;">
                {{ __('Bu dokümana bağlı üst prosedür, alt talimat/form veya çapraz referans dokümanı bulunmuyor.') }}
            </p>
        </div>
    @else
        <div style="display: flex; flex-direction: column; gap: 14px;">
            {{-- 1. Giden İlişkiler (Bu dokümandan tanımlananlar) --}}
            @foreach ($outgoing as $rel)
                @php
                    $targetDoc = $rel->targetDocument;
                    $canViewTarget = $targetDoc && auth()->user()->can('view', $targetDoc);
                    $badgeStyles = match ($rel->relation_type) {
                        'parent' => 'background: #ede9fe; color: #6d28d9; border: 1px solid #ddd6fe;',
                        'child' => 'background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd;',
                        'reference' => 'background: #fef3c7; color: #b45309; border: 1px solid #fde68a;',
                        default => 'background: #f1f5f9; color: #334155; border: 1px solid #e2e8f0;',
                    };
                @endphp
                <div style="background: #fff; border: 1px solid var(--border-color); border-left: 4px solid var(--primary-color); border-radius: 8px; padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; gap: 15px; flex-wrap: wrap;">
                    <div style="display: flex; flex-direction: column; gap: 6px;">
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <span style="font-size: 0.75rem; font-weight: 700; padding: 3px 10px; border-radius: 999px; {{ $badgeStyles }}">
                                {{ $rel->relation_type_label }}
                            </span>

                            @if ($targetDoc)
                                <span style="font-family: monospace; font-weight: 700; color: var(--primary-color); font-size: 0.95rem;">
                                    {{ $targetDoc->document_number }}
                                </span>
                                @if ($canViewTarget)
                                    <a href="{{ route('documents.show', $targetDoc->id) }}" style="font-weight: 600; color: var(--text-color); text-decoration: none; font-size: 0.95rem;">
                                        {{ $targetDoc->title }}
                                    </a>
                                @else
                                    <span style="color: #64748b; font-size: 0.9rem; display: inline-flex; align-items: center; gap: 4px;">
                                        <i data-lucide="lock" style="width: 14px;"></i> {{ $targetDoc->title }} ({{ __('Erişim Yetkiniz Yok') }})
                                    </span>
                                @endif
                                <span class="badge badge-secondary" style="font-size: 0.7rem;">
                                    v{{ $targetDoc->currentVersion?->version_number ?? '1.0' }}
                                </span>
                                <span class="badge badge-{{ $targetDoc->status_color }}" style="font-size: 0.7rem;">
                                    {{ __($targetDoc->status_text) }}
                                </span>
                            @else
                                <span class="text-muted" style="font-style: italic;">{{ __('Silinmiş veya Arşivlenmiş Doküman') }}</span>
                            @endif
                        </div>

                        @if ($rel->note)
                            <div style="font-size: 0.83rem; color: #475569; background: #f8fafc; padding: 6px 10px; border-radius: 6px; border: 1px solid #e2e8f0; display: inline-flex; align-items: center; gap: 6px;">
                                <i data-lucide="info" style="width: 14px; color: #64748b;"></i>
                                {{ $rel->note }}
                            </div>
                        @endif
                    </div>

                    <div style="display: flex; align-items: center; gap: 8px;">
                        @if ($targetDoc && $canViewTarget)
                            <a href="{{ route('documents.show', $targetDoc->id) }}" class="btn btn-sm btn-outline-primary" style="display: inline-flex; align-items: center; gap: 4px;">
                                <i data-lucide="external-link" style="width: 14px;"></i> {{ __('Dokümana Git') }}
                            </a>
                        @endif

                        @can('update', $document)
                            <form action="{{ route('documents.relations.destroy', [$document->id, $rel->id]) }}" method="POST"
                                onsubmit="return confirm('Bu doküman ilişkisini kaldırmak istediğinize emin misiniz?');" style="margin: 0;">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('İlişkiyi Kaldır') }}">
                                    <i data-lucide="unlink" style="width: 14px;"></i>
                                </button>
                            </form>
                        @endcan
                    </div>
                </div>
            @endforeach

            {{-- 2. Gelen İlişkiler (Başka dokümanlardan bu dokümana kurulanlar) --}}
            @foreach ($incoming as $rel)
                @php
                    $sourceDoc = $rel->sourceDocument;
                    $canViewSource = $sourceDoc && auth()->user()->can('view', $sourceDoc);
                @endphp
                <div style="background: #fafafa; border: 1px solid var(--border-color); border-left: 4px solid #64748b; border-radius: 8px; padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; gap: 15px; flex-wrap: wrap;">
                    <div style="display: flex; flex-direction: column; gap: 6px;">
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <span style="font-size: 0.75rem; font-weight: 700; padding: 3px 10px; border-radius: 999px; background: #e2e8f0; color: #334155;">
                                {{ $rel->inverse_relation_type_label }}
                            </span>

                            @if ($sourceDoc)
                                <span style="font-family: monospace; font-weight: 700; color: var(--primary-color); font-size: 0.95rem;">
                                    {{ $sourceDoc->document_number }}
                                </span>
                                @if ($canViewSource)
                                    <a href="{{ route('documents.show', $sourceDoc->id) }}" style="font-weight: 600; color: var(--text-color); text-decoration: none; font-size: 0.95rem;">
                                        {{ $sourceDoc->title }}
                                    </a>
                                @else
                                    <span style="color: #64748b; font-size: 0.9rem; display: inline-flex; align-items: center; gap: 4px;">
                                        <i data-lucide="lock" style="width: 14px;"></i> {{ $sourceDoc->title }} ({{ __('Erişim Yetkiniz Yok') }})
                                    </span>
                                @endif
                                <span class="badge badge-secondary" style="font-size: 0.7rem;">
                                    v{{ $sourceDoc->currentVersion?->version_number ?? '1.0' }}
                                </span>
                                <span class="badge badge-{{ $sourceDoc->status_color }}" style="font-size: 0.7rem;">
                                    {{ __($sourceDoc->status_text) }}
                                </span>
                            @else
                                <span class="text-muted" style="font-style: italic;">{{ __('Silinmiş veya Arşivlenmiş Doküman') }}</span>
                            @endif
                        </div>

                        @if ($rel->note)
                            <div style="font-size: 0.83rem; color: #475569; background: #fff; padding: 6px 10px; border-radius: 6px; border: 1px solid #e2e8f0; display: inline-flex; align-items: center; gap: 6px;">
                                <i data-lucide="info" style="width: 14px; color: #64748b;"></i>
                                {{ $rel->note }}
                            </div>
                        @endif
                    </div>

                    <div style="display: flex; align-items: center; gap: 8px;">
                        @if ($sourceDoc && $canViewSource)
                            <a href="{{ route('documents.show', $sourceDoc->id) }}" class="btn btn-sm btn-outline-primary" style="display: inline-flex; align-items: center; gap: 4px;">
                                <i data-lucide="external-link" style="width: 14px;"></i> {{ __('Dokümana Git') }}
                            </a>
                        @endif

                        @can('update', $document)
                            <form action="{{ route('documents.relations.destroy', [$document->id, $rel->id]) }}" method="POST"
                                onsubmit="return confirm('Bu doküman ilişkisini kaldırmak istediğinize emin misiniz?');" style="margin: 0;">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('İlişkiyi Kaldır') }}">
                                    <i data-lucide="unlink" style="width: 14px;"></i>
                                </button>
                            </form>
                        @endcan
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

@can('update', $document)
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const searchInput = document.getElementById('relationTargetSearchInput');
                const resultsDropdown = document.getElementById('relationSearchResultsDropdown');
                const hiddenIdInput = document.getElementById('selectedTargetDocId');
                const selectedBadge = document.getElementById('selectedTargetDocBadge');
                const clearBtn = document.getElementById('clearRelationTargetBtn');
                const submitBtn = document.getElementById('submitRelationBtn');
                if (!searchInput || !resultsDropdown) return;

                let debounceTimer = null;
                const searchUrl = "{{ route('documents.relations.search', $document->id) }}";

                function selectTargetDoc(doc) {
                    hiddenIdInput.value = doc.id;
                    searchInput.value = doc.document_number + ' — ' + doc.title;
                    searchInput.readOnly = true;
                    selectedBadge.textContent = 'Seçilen: ' + doc.document_number + ' (' + doc.title + ' - v' + doc.version + ')';
                    selectedBadge.style.display = 'block';
                    clearBtn.style.display = 'block';
                    resultsDropdown.style.display = 'none';
                    submitBtn.disabled = false;
                }

                clearBtn.addEventListener('click', function () {
                    hiddenIdInput.value = '';
                    searchInput.value = '';
                    searchInput.readOnly = false;
                    selectedBadge.style.display = 'none';
                    clearBtn.style.display = 'none';
                    submitBtn.disabled = true;
                    searchInput.focus();
                });

                searchInput.addEventListener('input', function () {
                    if (searchInput.readOnly) return;
                    const q = searchInput.value.trim();
                    clearTimeout(debounceTimer);

                    if (q.length < 1) {
                        resultsDropdown.style.display = 'none';
                        return;
                    }

                    debounceTimer = setTimeout(function () {
                        fetch(searchUrl + '?q=' + encodeURIComponent(q), {
                            headers: { 'X-Requested-With': 'XMLHttpRequest' }
                        })
                        .then(res => res.json())
                        .then(data => {
                            resultsDropdown.innerHTML = '';
                            const list = data.results || [];
                            if (list.length === 0) {
                                resultsDropdown.innerHTML = '<div style="padding: 12px; font-size: 0.85rem; color: #64748b; text-align: center;">Eşleşen yetkili doküman bulunamadı.</div>';
                                resultsDropdown.style.display = 'block';
                                return;
                            }

                            list.forEach(item => {
                                const row = document.createElement('div');
                                row.style.cssText = 'padding: 10px 14px; border-bottom: 1px solid #f1f5f9; cursor: pointer; display: flex; justify-content: space-between; align-items: center; gap: 10px;';
                                row.onmouseover = () => row.style.background = '#f8fafc';
                                row.onmouseout = () => row.style.background = '#fff';

                                const left = document.createElement('div');
                                const codeSpan = document.createElement('strong');
                                codeSpan.style.color = '#1e40af';
                                codeSpan.textContent = item.document_number + ' ';
                                const titleSpan = document.createElement('span');
                                titleSpan.style.color = '#1e293b';
                                titleSpan.textContent = '— ' + item.title;
                                left.appendChild(codeSpan);
                                left.appendChild(titleSpan);

                                const right = document.createElement('span');
                                right.style.cssText = 'font-size: 0.75rem; color: #64748b; white-space: nowrap;';
                                right.textContent = 'v' + item.version + ' • ' + item.type_name;

                                row.appendChild(left);
                                row.appendChild(right);
                                row.addEventListener('click', () => selectTargetDoc(item));
                                resultsDropdown.appendChild(row);
                            });

                            resultsDropdown.style.display = 'block';
                        })
                        .catch(() => {
                            resultsDropdown.style.display = 'none';
                        });
                    }, 250);
                });

                document.addEventListener('click', function (e) {
                    if (!searchInput.contains(e.target) && !resultsDropdown.contains(e.target)) {
                        resultsDropdown.style.display = 'none';
                    }
                });
            });
        </script>
    @endpush
@endcan
