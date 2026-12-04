{{-- PIN Kodu Paylaşım Sonrası Hızlı Kopyalama Bandı --}}
@if (session('shared_pin_notice'))
    @php
        $pinNotice = session('shared_pin_notice');
        $pinValue = (string) ($pinNotice['pin'] ?? '');
        $pinEmails = (string) ($pinNotice['emails'] ?? '');
        $pinDocTitle = (string) ($pinNotice['doc_title'] ?? 'Klasör');
        $readyMsg = "Merhaba, \"{$pinDocTitle}\" paylaşımına erişim için PIN kodunuz: {$pinValue}";
    @endphp
    <div class="mb-20"
        style="background: linear-gradient(135deg, #eff6ff 0%, #f8fafc 100%); border: 1px solid #93c5fd; border-left: 5px solid #2563eb; border-radius: 10px; padding: 16px 20px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
        <div>
            <div style="font-size: 0.78rem; font-weight: 800; color: #1e40af; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px;">
                🔒 {{ __('Klasör Dış Paylaşım Erişim PIN Kodu Oluşturuldu') }}
            </div>
            <div style="font-size: 0.88rem; color: #334155;">
                {{ __('Alıcı:') }} <strong>{{ $pinEmails }}</strong> —
                {{ __('PIN Kodu:') }}
                <span style="display: inline-block; background: #1e293b; color: #fff; font-family: monospace; font-size: 1.05rem; font-weight: 800; letter-spacing: 0.16em; padding: 3px 12px; border-radius: 6px; margin-left: 4px;">{{ $pinValue }}</span>
            </div>
            <div style="font-size: 0.76rem; color: #64748b; margin-top: 4px;">
                {{ __('Bu kodu unutursanız istediğiniz zaman Dış Paylaşım Merkezi\'nden veya klasör sayfasından tekrar görüntüleyebilir / yenileyebilirsiniz.') }}
            </div>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <button type="button" class="btn btn-sm btn-primary"
                onclick="navigator.clipboard?.writeText(@js($pinValue)); this.textContent='PIN Kopyalandı!'; setTimeout(() => this.textContent='PIN Kopyala', 1600);">
                {{ __('PIN Kopyala') }}
            </button>
            <button type="button" class="btn btn-sm btn-outline-primary"
                onclick="navigator.clipboard?.writeText(@js($readyMsg)); this.textContent='Mesaj Kopyalandı!'; setTimeout(() => this.textContent='Hazır Mesajı Kopyala', 1600);">
                {{ __('Hazır Mesajı Kopyala') }}
            </button>
        </div>
    </div>
@endif

{{-- KLASÖR DIŞ PAYLAŞIM (BİLGİLENDİRMEDE BULUN) MODALI --}}
<div id="shareFolderExternalModal" class="modal-overlay"
    style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55); backdrop-filter: blur(3px); z-index: 2100; justify-content: center; align-items: center; padding: 16px;">
    <div class="modal-content"
        style="background: #fff; padding: 28px; border-radius: 12px; width: 100%; max-width: 560px; max-height: 92vh; overflow-y: auto; box-shadow: 0 20px 35px -5px rgba(0,0,0,0.2);">

        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <div>
                <h2 style="font-size: 1.2rem; margin: 0; display: flex; align-items: center; gap: 8px; color: var(--text-color);">
                    <i data-lucide="send" style="color: var(--primary-color); width: 20px;"></i>
                    {{ __('Klasör Bildirimi (Dış Paylaşım)') }}
                </h2>
                <div id="shareFolderModalTargetName" style="font-size: 0.82rem; font-weight: 700; color: #2563eb; margin-top: 3px;"></div>
            </div>
            <button type="button" class="close-modal folder-share-close"
                style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text-muted);">&times;</button>
        </div>

        <div class="alert alert-info"
            style="font-size: 0.84rem; margin-bottom: 18px; background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; padding: 11px 13px; border-radius: 7px;">
            <i data-lucide="info" style="width: 15px; vertical-align: middle;"></i>
            {{ __('Seçtiğiniz klasördeki tüm belgeler (ve dilerseniz alt klasör ağacının tamamı) alıcıya tek bir güvenli bağlantı üzerinden iletilecektir.') }}
        </div>

        <form id="shareFolderExternalForm" method="POST" action="">
            @csrf

            <div style="margin-bottom: 16px;">
                <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 6px;">
                    {{ __('Alıcı E-Posta Adresleri') }} <span style="color: var(--danger-color);">*</span>
                </label>
                <select id="folderExternalEmailsSelect" name="external_emails[]" multiple required
                    placeholder="{{ __('E-posta yazıp Enter\'a basın...') }}" style="width: 100%;"></select>
            </div>

            <div style="margin-bottom: 16px; padding: 11px 13px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px;">
                <label style="display: flex; align-items: flex-start; gap: 9px; cursor: pointer; margin: 0;">
                    <input type="hidden" name="include_subfolders" value="0">
                    <input type="checkbox" name="include_subfolders" value="1" checked
                        style="width: 17px; height: 17px; margin-top: 2px; accent-color: var(--primary-color); cursor: pointer;">
                    <span style="font-size: 0.84rem; color: #334155;">
                        <strong style="display: block; color: #0f172a;">{{ __('Alt klasör ağacının tamamını dahil et') }}</strong>
                        {{ __('İşaretli bırakılırsa bu klasörün altındaki tüm alt klasörler ve içindeki belgeler de paylaşım kapsamına dahil edilir.') }}
                    </span>
                </label>
            </div>

            <div style="margin-bottom: 16px;">
                <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 6px;">
                    {{ __('Erişim Geçerlilik Tarihi (Opsiyonel)') }}
                </label>
                <input type="datetime-local" name="external_expires_at" class="form-control"
                    style="width: 100%; padding: 9px 10px; border: 1px solid var(--border-color); border-radius: 6px;">
                <small style="color: var(--text-muted); font-size: 0.74rem;">{{ __('Boş bırakırsanız erişim bağlantısı süresiz geçerli olur.') }}</small>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 16px;">
                <div>
                    <label style="display: block; font-size: 0.84rem; font-weight: 600; margin-bottom: 6px;">
                        🔒 {{ __('Erişim PIN Kodu (Opsiyonel)') }}
                    </label>
                    <div style="display: flex; gap: 6px;">
                        <input type="text" id="folderExternalPinInput" name="external_pin" minlength="4" maxlength="12"
                            placeholder="{{ __('4-12 karakter') }}" class="form-control"
                            style="flex: 1; padding: 8px 10px; border: 1px solid var(--border-color); border-radius: 6px;">
                        <button type="button"
                            onclick="document.getElementById('folderExternalPinInput').value = String(Math.floor(100000 + Math.random() * 900000));"
                            class="btn btn-sm btn-outline-primary" style="white-space: nowrap; padding: 0 10px;">
                            {{ __('Üret') }}
                        </button>
                    </div>
                    <small style="color: var(--text-muted); font-size: 0.71rem;">{{ __('E-postada paylaşılmaz; alıcıya ayrı kanaldan iletin.') }}</small>
                </div>

                <div>
                    <label style="display: block; font-size: 0.84rem; font-weight: 600; margin-bottom: 6px;">
                        👁️ {{ __('Maks. Görüntüleme Limiti (Opsiyonel)') }}
                    </label>
                    <input type="number" name="external_max_views" min="1" max="1000" placeholder="{{ __('Sınırsız') }}"
                        class="form-control"
                        style="width: 100%; padding: 8px 10px; border: 1px solid var(--border-color); border-radius: 6px;">
                    <small style="color: var(--text-muted); font-size: 0.71rem;">{{ __('Boş bırakırsanız sınırsız açılabilir.') }}</small>
                </div>
            </div>

            <div style="margin-bottom: 20px;">
                <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 6px;">
                    {{ __('Ekstra Paylaşım Notu (Opsiyonel)') }}
                </label>
                <textarea name="external_note" rows="3" class="form-control"
                    style="width: 100%; padding: 9px 10px; border: 1px solid var(--border-color); border-radius: 6px; font-family: inherit;"
                    placeholder="{{ __('Alıcıya iletilmek üzere özel bir not ekleyebilirsiniz...') }}"></textarea>
            </div>

            <button type="submit" class="btn btn-primary"
                style="width: 100%; padding: 12px; justify-content: center; font-size: 0.98rem; display: flex; align-items: center; gap: 8px;">
                <i data-lucide="mail" style="width: 18px;"></i> {{ __('Bağlantıyı Gönder') }}
            </button>
        </form>
    </div>
</div>

@php
    $folderShareFrequentEmails = array_values($frequentEmails ?? []);
@endphp

@push('scripts')
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.default.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
    <script>
        (function() {
            if (window.__folderShareModalReady) return;
            window.__folderShareModalReady = true;

            let folderEmailSelectInstance = null;
            const frequentEmails = @json($folderShareFrequentEmails);

            document.addEventListener('DOMContentLoaded', function() {
                const modal = document.getElementById('shareFolderExternalModal');
                const selectEl = document.getElementById('folderExternalEmailsSelect');

                if (selectEl && typeof TomSelect !== 'undefined') {
                    folderEmailSelectInstance = new TomSelect(selectEl, {
                        plugins: ['remove_button'],
                        options: frequentEmails.map(email => ({ value: email, text: email })),
                        valueField: 'value',
                        labelField: 'text',
                        searchField: ['text', 'value'],
                        openOnFocus: true,
                        maxOptions: 100,
                        selectOnTab: true,
                        createFilter: /^[^\s@]+@[^\s@]+\.[^\s@]+$/,
                        create: function(input) {
                            const trimmed = input.trim();
                            if (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmed)) {
                                return { value: trimmed, text: trimmed };
                            }
                            return false;
                        },
                        createOnBlur: true,
                        persist: false,
                        placeholder: "E-posta yazın veya daha önce kullandıklarınızdan seçin...",
                        render: {
                            option: function(data, escape) {
                                return `
                                    <div style="display: flex; align-items: center; gap: 8px; padding: 8px 12px;">
                                        <i data-lucide="history" style="width: 14px; color: #64748b; flex-shrink: 0;"></i>
                                        <span>${escape(data.text)}</span>
                                    </div>`;
                            },
                            option_create: function(data, escape) {
                                return `<div class="create" style="padding: 8px 12px;">+ Yeni e-posta ekle: <strong>${escape(data.input)}</strong></div>`;
                            },
                            no_results: function() {
                                return `<div class="no-results" style="padding: 8px 12px; color: #64748b; font-size: 0.82rem;">Geçerli bir e-posta adresi yazıp Enter'a basın...</div>`;
                            }
                        },
                        onDropdownOpen: function() {
                            if (typeof lucide !== 'undefined') lucide.createIcons();
                        }
                    });
                }

                document.querySelectorAll('.folder-share-close').forEach(btn => {
                    btn.addEventListener('click', () => { if (modal) modal.style.display = 'none'; });
                });

                if (modal) {
                    modal.addEventListener('click', function(e) {
                        if (e.target === modal) modal.style.display = 'none';
                    });
                }
            });

            window.openFolderShareModal = function(folderName, actionUrl) {
                const modal = document.getElementById('shareFolderExternalModal');
                const form = document.getElementById('shareFolderExternalForm');
                const nameEl = document.getElementById('shareFolderModalTargetName');
                const pinInput = document.getElementById('folderExternalPinInput');

                if (!modal || !form) return;
                form.action = actionUrl;
                if (nameEl) nameEl.textContent = '📁 ' + folderName;
                if (pinInput) pinInput.value = '';
                if (folderEmailSelectInstance) folderEmailSelectInstance.clear();

                modal.style.display = 'flex';
                if (typeof lucide !== 'undefined') lucide.createIcons();
            };
        })();
    </script>
@endpush
