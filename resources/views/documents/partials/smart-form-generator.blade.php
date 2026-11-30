<div id="smartFormGeneratorPane" style="display: none;">
    <form action="{{ route('documents.store') }}" method="POST" enctype="multipart/form-data" id="smartFormOnlyUploadForm">
        @csrf
        <input type="hidden" name="is_form_based_submission" value="1">

        <div class="card glass-card" style="border-radius: 14px; border: 1px solid var(--border-color); background: var(--surface-color); padding: 28px;">
            <div style="text-align: center; padding: 24px; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 12px; margin-bottom: 24px;">
                <i data-lucide="file-signature" style="width: 42px; height: 42px; color: var(--primary-color); margin-bottom: 10px;"></i>
                <h3 style="margin: 0 0 6px 0; color: var(--primary-color); font-size: 1.15rem;">{{ __('Akıllı Form ile Kurumsal PDF Belge Üretimi') }}</h3>
                <p style="font-size: 0.88rem; color: #64748b; margin-bottom: 16px;">
                    {{ __('Fiziksel dosya yüklemeden, tanımlı form şablonlarını doldurarak sistemin otomatik kurumsal PDF üretmesini sağlayabilirsiniz.') }}
                </p>
                <button type="button" id="btnAddSmartFormCard" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 20px; font-weight: 600;">
                    <i data-lucide="plus-circle" style="width: 18px;"></i> {{ __('Yeni Form Belgesi Kartı Ekle') }}
                </button>
            </div>

            <div id="smartFormCardsContainer" style="display: flex; flex-direction: column; gap: 18px; margin-bottom: 24px;"></div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 18px; margin-bottom: 20px;">
                <div>
                    <label style="font-weight: 600; font-size: 0.88rem; display: block; margin-bottom: 6px;">{{ __('Hedef Klasör') }} <span class="text-danger">*</span></label>
                    <select name="folder_id" class="form-control" required style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 7px;">
                        <option value="">{{ __('-- Klasör Seçiniz --') }}</option>
                        @foreach ($flatFolders as $id => $path)
                            <option value="{{ $id }}" {{ old('folder_id', request('folder_id')) == $id ? 'selected' : '' }}>{{ $path }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label style="font-weight: 600; font-size: 0.88rem; display: block; margin-bottom: 6px;">{{ __('Gizlilik Seviyesi') }} <span class="text-danger">*</span></label>
                    <select name="privacy_level" class="form-control" required style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 7px;">
                        @foreach ($privacyLevels as $key => $label)
                            <option value="{{ $key }}" {{ $key === 'confidential' ? 'selected' : '' }}>{{ __($label) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%; padding: 14px; font-size: 1rem; font-weight: 700; display: flex; align-items: center; justify-content: center; gap: 8px;">
                <i data-lucide="Wand2" style="width: 19px;"></i> {{ __('Form Belgelerini Üret ve Kaydet') }}
            </button>
        </div>
    </form>
</div>
