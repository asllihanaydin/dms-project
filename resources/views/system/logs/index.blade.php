@extends('layouts.app')

@section('content')
    <div class="page-header flex-between"
        style="background: var(--surface-color); padding: 22px 24px; border-radius: var(--border-radius); border: 1px solid var(--border-color); box-shadow: var(--card-shadow); margin-bottom: 22px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 15px;">
        <div style="display: flex; align-items: center; gap: 15px;">
            <div style="background: #fef2f2; color: var(--danger-color); padding: 14px; border-radius: 12px;">
                <i data-lucide="shield-alert" style="width: 30px; height: 30px;"></i>
            </div>
            <div>
                <h1 class="page-title" style="margin: 0 0 4px 0; font-size: 1.5rem; color: var(--danger-color);">
                    {{ __('Global Kanıt ve Log Merkezi') }}
                </h1>
                <p class="text-muted" style="margin: 0; font-size: 0.9rem;">
                    {{ __('ISO 27001 / ISO 9001 uyumlu değiştirilemez ve silinemez denetim izleri.') }}
                </p>
            </div>
        </div>
        <a href="{{ route('system.logs.export', request()->query()) }}" class="btn btn-success"
            style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 18px; font-weight: 700; text-decoration: none;">
            <i data-lucide="download" style="width: 17px;"></i> {{ __('Filtrelenen Logları CSV İndir') }}
        </a>
    </div>

    {{-- FİLTRELEME BARI --}}
    <div class="card"
        style="margin-bottom: 22px; border-radius: var(--border-radius); border: 1px solid var(--border-color); background: var(--surface-color); padding: 18px 20px;">
        <form action="{{ route('system.logs.index') }}" method="GET"
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap: 12px; align-items: flex-end;">
            <div>
                <label style="font-size: 0.8rem; font-weight: 700; margin-bottom: 5px; display: block; color: #334155;">{{ __('Kullanıcı Adı') }}</label>
                <input type="text" name="user_name" value="{{ $userName }}" class="form-control"
                    placeholder="{{ __('Örn: Aslıhan') }}"
                    style="width: 100%; padding: 9px; border-radius: 6px; border: 1px solid var(--border-color);">
            </div>
            <div>
                <label style="font-size: 0.8rem; font-weight: 700; margin-bottom: 5px; display: block; color: #334155;">{{ __('Belge Kod / Başlık / Klasör') }}</label>
                <input type="text" name="document_name" value="{{ $docName }}" class="form-control"
                    placeholder="{{ __('Örn: PR-OPX-001 veya Bütçe') }}"
                    style="width: 100%; padding: 9px; border-radius: 6px; border: 1px solid var(--border-color);">
            </div>
            <div>
                <label style="font-size: 0.8rem; font-weight: 700; margin-bottom: 5px; display: block; color: #334155;">{{ __('İşlem Tipi') }}</label>
                <select name="event" class="form-control" style="width: 100%; padding: 9px; border-radius: 6px; border: 1px solid var(--border-color); background: #fff;">
                    <option value="">{{ __('Tüm İşlemler') }}</option>
                    @foreach ($availableEvents ?? [] as $evKey => $evLabel)
                        <option value="{{ $evKey }}" {{ ($event ?? '') === $evKey ? 'selected' : '' }}>{{ $evLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="font-size: 0.8rem; font-weight: 700; margin-bottom: 5px; display: block; color: #334155;">{{ __('Departman') }}</label>
                <select name="department_id" class="form-control" style="width: 100%; padding: 9px; border-radius: 6px; border: 1px solid var(--border-color); background: #fff;">
                    <option value="">{{ __('Tüm Departmanlar') }}</option>
                    @foreach ($departments ?? [] as $dept)
                        <option value="{{ $dept->id }}" {{ (string) ($departmentId ?? '') === (string) $dept->id ? 'selected' : '' }}>{{ $dept->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="font-size: 0.8rem; font-weight: 700; margin-bottom: 5px; display: block; color: #334155;">{{ __('IP Adresi') }}</label>
                <input type="text" name="ip_address" value="{{ $ipAddress ?? '' }}" class="form-control"
                    placeholder="Örn: 127.0.0.1"
                    style="width: 100%; padding: 9px; border-radius: 6px; border: 1px solid var(--border-color);">
            </div>
            <div>
                <label style="font-size: 0.8rem; font-weight: 700; margin-bottom: 5px; display: block; color: #334155;">{{ __('Başlangıç Tarihi') }}</label>
                <input type="date" name="start_date" value="{{ $startDate }}" class="form-control"
                    style="width: 100%; padding: 9px; border-radius: 6px; border: 1px solid var(--border-color);">
            </div>
            <div>
                <label style="font-size: 0.8rem; font-weight: 700; margin-bottom: 5px; display: block; color: #334155;">{{ __('Bitiş Tarihi') }}</label>
                <input type="date" name="end_date" value="{{ $endDate }}" class="form-control"
                    style="width: 100%; padding: 9px; border-radius: 6px; border: 1px solid var(--border-color);">
            </div>
            <div style="display: flex; gap: 8px;">
                <button type="submit" class="btn btn-primary"
                    style="padding: 9px 16px; height: 40px; display: inline-flex; align-items: center; gap: 6px; flex: 1; justify-content: center; font-weight: 700;">
                    <i data-lucide="filter" style="width: 15px;"></i> {{ __('Filtrele') }}
                </button>
                @if (request()->hasAny(['user_name', 'document_name', 'start_date', 'end_date', 'event', 'department_id', 'ip_address']))
                    <a href="{{ route('system.logs.index') }}" class="btn btn-outline-secondary"
                        style="padding: 9px 14px; height: 40px; display: inline-flex; align-items: center; text-decoration: none;">{{ __('Temizle') }}</a>
                @endif
            </div>
        </form>
    </div>

    {{-- TAB MENÜSÜ --}}
    <div class="tabs-wrapper"
        style="margin-bottom: 18px; display: flex; gap: 8px; border-bottom: 2px solid var(--border-color); overflow-x: auto;">
        <button type="button" class="sys-tab-btn active" data-target="audit-logs"
            style="padding: 12px 22px; background: none; border: none; font-weight: 700; color: var(--primary-color); border-bottom: 3px solid var(--primary-color); cursor: pointer; font-size: 0.98rem; display: inline-flex; align-items: center; gap: 8px; white-space: nowrap;">
            <i data-lucide="fingerprint" style="width: 18px;"></i>
            <span>{{ __('Belge ve Sistem İşlem İzleri') }}</span>
            <span style="background: #eff6ff; color: #1d4ed8; font-size: 0.76rem; padding: 2px 8px; border-radius: 999px;">
                {{ number_format($auditLogs->total(), 0, ',', '.') }}
            </span>
        </button>
        <button type="button" class="sys-tab-btn" data-target="dispatch-logs"
            style="padding: 12px 22px; background: none; border: none; font-weight: 700; color: var(--text-muted); border-bottom: 3px solid transparent; cursor: pointer; font-size: 0.98rem; display: inline-flex; align-items: center; gap: 8px; white-space: nowrap;">
            <i data-lucide="send" style="width: 18px;"></i>
            <span>{{ __('Sistem Bildirim Geçmişi') }}</span>
            <span style="background: #f1f5f9; color: #475569; font-size: 0.76rem; padding: 2px 8px; border-radius: 999px;">
                {{ number_format($dispatchLogs->total(), 0, ',', '.') }}
            </span>
        </button>
    </div>

    <div class="sys-tab-contents">
        {{-- TAB 1: AUDIT LOGS --}}
        <div id="audit-logs" class="sys-tab-pane" style="display: block;">
            <div class="card"
                style="border-radius: var(--border-radius); border: 1px solid var(--border-color); background: #fff; overflow: hidden;">
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9rem;">
                        <thead style="background: #f8fafc; border-bottom: 1px solid var(--border-color); color: #475569;">
                            <tr>
                                <th style="padding: 14px 16px; width: 165px;">{{ __('Tarih') }}</th>
                                <th style="padding: 14px 16px;">{{ __('Kullanıcı') }}</th>
                                <th style="padding: 14px 16px;">{{ __('İşlem Tipi') }}</th>
                                <th style="padding: 14px 16px;">{{ __('İlgili Kayıt') }}</th>
                                <th style="padding: 14px 16px; width: 130px;">{{ __('IP Adresi') }}</th>
                                <th style="padding: 14px 16px; text-align: right; width: 140px;">{{ __('Kanıt Merkezi') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($auditLogs as $log)
                                @php
                                    $proofPayload = [
                                        'kind' => 'audit',
                                        'id' => $log->id,
                                        'user' => $log->user ? $log->user->name : 'Sistem / Silinmiş Kullanıcı',
                                        'department' => $log->user?->department?->name ?? '-',
                                        'date' => $log->created_at?->format('d.m.Y H:i:s') ?? '-',
                                        'ip' => $log->ip_address ?: 'Sistem İçi',
                                        'user_agent' => $log->user_agent ?: '-',
                                        'target' => $log->target_label,
                                        'record_type' => $log->auditable_type ? class_basename($log->auditable_type) : 'Sistem',
                                        'event_code' => $log->event,
                                        'event' => $log->event_text,
                                        'old_values' => $log->old_values,
                                        'new_values' => $log->new_values,
                                        'hash' => $log->proof_hash,
                                    ];
                                @endphp
                                <tr style="border-bottom: 1px solid #f1f5f9;">
                                    <td style="padding: 13px 16px; color: var(--text-muted); font-size: 0.84rem; white-space: nowrap;">
                                        {{ $log->created_at?->format('d.m.Y H:i:s') }}
                                    </td>
                                    <td style="padding: 13px 16px;">
                                        <div style="font-weight: 600; color: var(--text-color);">
                                            {{ $log->user ? $log->user->name : 'Sistem / Silinmiş Kullanıcı' }}
                                        </div>
                                        @if ($log->user?->department)
                                            <div style="font-size: 0.75rem; color: #64748b;">{{ $log->user->department->name }}</div>
                                        @endif
                                    </td>
                                    <td style="padding: 13px 16px;">
                                        <span class="badge"
                                            style="background: {{ $log->event_theme['bg'] }}; color: {{ $log->event_theme['text'] }}; border: 1px solid {{ $log->event_theme['border'] }}; padding: 4px 10px; border-radius: 6px; font-weight: 600; font-size: 0.78rem; display: inline-block;">
                                            {{ $log->event_text }}
                                        </span>
                                    </td>
                                    <td style="padding: 13px 16px; font-weight: 500; color: #0f172a; max-width: 280px;">
                                        <div style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="{{ $log->target_label }}">
                                            {{ $log->target_label }}
                                        </div>
                                    </td>
                                    <td style="padding: 13px 16px; font-family: monospace; color: var(--text-muted); font-size: 0.83rem;">
                                        {{ $log->ip_address ?: '-' }}
                                    </td>
                                    <td style="padding: 13px 16px; text-align: right;">
                                        <button type="button" class="btn btn-sm btn-outline-danger"
                                            onclick='openSystemProofModal(@json($proofPayload))'
                                            style="padding: 6px 11px; font-size: 0.79rem; display: inline-flex; align-items: center; gap: 5px;">
                                            <i data-lucide="file-search" style="width: 14px;"></i> {{ __('Kanıt') }}
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" style="padding: 34px; text-align: center; color: var(--text-muted);">
                                        {{ __('Kriterlere uygun denetim kaydı bulunamadı.') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div style="padding: 14px 20px; background: #f8fafc; border-top: 1px solid var(--border-color); display: flex; justify-content: flex-end;">
                    {{ $auditLogs->links() }}
                </div>
            </div>
        </div>

        {{-- TAB 2: DISPATCH LOGS --}}
        <div id="dispatch-logs" class="sys-tab-pane" style="display: none;">
            <div class="card"
                style="border-radius: var(--border-radius); border: 1px solid var(--border-color); background: #fff; overflow: hidden;">
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9rem;">
                        <thead style="background: #f8fafc; border-bottom: 1px solid var(--border-color); color: #475569;">
                            <tr>
                                <th style="padding: 14px 16px; width: 165px;">{{ __('Gönderim Tarihi') }}</th>
                                <th style="padding: 14px 16px;">{{ __('Alıcı Kullanıcı') }}</th>
                                <th style="padding: 14px 16px;">{{ __('İletilen Mesaj / İçerik') }}</th>
                                <th style="padding: 14px 16px; width: 170px;">{{ __('Okunma Durumu') }}</th>
                                <th style="padding: 14px 16px; text-align: right; width: 130px;">{{ __('Makbuz') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($dispatchLogs as $notify)
                                @php
                                    $notifyData = is_array($notify->data) ? $notify->data : [];
                                    $notifyMsg = (string) ($notifyData['message'] ?? $notifyData['title'] ?? 'Bildirim içeriği');
                                    $notifyDoc = (string) ($notifyData['title'] ?? $notifyData['document_title'] ?? $notifyData['folder_name'] ?? 'Sistem Bildirimi');
                                    $receiptHash = strtoupper(substr(hash_hmac('sha256', $notify->id . '|' . $notify->notifiable_id . '|' . $notify->created_at, (string) config('app.key')), 0, 24));
                                    $receiptPayload = [
                                        'kind' => 'receipt',
                                        'id' => $notify->id,
                                        'receiver' => $notify->receiver_name,
                                        'receiver_email' => $notify->receiver_email,
                                        'date' => \Carbon\Carbon::parse($notify->created_at)->format('d.m.Y H:i:s'),
                                        'doc' => $notifyDoc,
                                        'message' => $notifyMsg,
                                        'status' => $notify->read_at
                                            ? 'Okundu (' . \Carbon\Carbon::parse($notify->read_at)->format('d.m.Y H:i:s') . ')'
                                            : 'İletildi (Henüz Okunmadı)',
                                        'hash' => $receiptHash,
                                    ];
                                @endphp
                                <tr style="border-bottom: 1px solid #f1f5f9;">
                                    <td style="padding: 13px 16px; color: var(--text-muted); font-size: 0.84rem; white-space: nowrap;">
                                        {{ \Carbon\Carbon::parse($notify->created_at)->format('d.m.Y H:i:s') }}
                                    </td>
                                    <td style="padding: 13px 16px;">
                                        <div style="font-weight: 600; color: var(--text-color);">{{ $notify->receiver_name }}</div>
                                        <div style="font-size: 0.75rem; color: var(--text-muted);">{{ $notify->receiver_email }}</div>
                                    </td>
                                    <td style="padding: 13px 16px;">
                                        <div style="max-width: 340px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"
                                            title="{{ $notifyMsg }}">
                                            {{ $notifyMsg }}
                                        </div>
                                    </td>
                                    <td style="padding: 13px 16px;">
                                        @if ($notify->read_at)
                                            <span class="badge"
                                                style="background: #f0fdf4; color: #16a34a; border: 1px solid #bbf7d0; padding: 4px 9px; border-radius: 6px; font-size: 0.78rem; display: inline-flex; align-items: center; gap: 4px;">
                                                <i data-lucide="check-check" style="width: 14px;"></i>
                                                {{ \Carbon\Carbon::parse($notify->read_at)->format('d.m.Y H:i') }}
                                            </span>
                                        @else
                                            <span class="badge"
                                                style="background: #fffbeb; color: #d97706; border: 1px solid #fcd34d; padding: 4px 9px; border-radius: 6px; font-size: 0.78rem; display: inline-flex; align-items: center; gap: 4px;">
                                                <i data-lucide="clock" style="width: 14px;"></i> {{ __('Okunmadı') }}
                                            </span>
                                        @endif
                                    </td>
                                    <td style="padding: 13px 16px; text-align: right;">
                                        <button type="button" class="btn btn-sm btn-outline-primary"
                                            onclick='openSystemProofModal(@json($receiptPayload))'
                                            style="padding: 6px 11px; font-size: 0.79rem; display: inline-flex; align-items: center; gap: 5px;">
                                            <i data-lucide="receipt" style="width: 14px;"></i> {{ __('Makbuz') }}
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" style="padding: 34px; text-align: center; color: var(--text-muted);">
                                        {{ __('Kriterlere uygun bildirim kaydı bulunamadı.') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div style="padding: 14px 20px; background: #f8fafc; border-top: 1px solid var(--border-color); display: flex; justify-content: flex-end;">
                    {{ $dispatchLogs->links() }}
                </div>
            </div>
        </div>
    </div>

    {{-- KANIT VE MAKBUZ MODALI --}}
    <div id="proofModal"
        style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.6); z-index: 1050; justify-content: center; align-items: center; padding: 16px; backdrop-filter: blur(3px);"
        onclick="if (event.target === this) closeSystemProofModal();">
        <div style="background: #fff; border-radius: 12px; width: 100%; max-width: 600px; max-height: 90vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.3);">
            <div style="background: #f8fafc; border-bottom: 1px solid var(--border-color); padding: 16px 22px; display: flex; justify-content: space-between; align-items: center;">
                <h2 id="proofModalTitle" style="font-size: 1.1rem; color: #0f172a; margin: 0; display: flex; align-items: center; gap: 8px; font-weight: 700;">
                    <i data-lucide="stamp" style="color: var(--danger-color); width: 20px;"></i>
                    <span>{{ __('Dijital Sistem Kanıtı') }}</span>
                </h2>
                <button type="button" onclick="closeSystemProofModal()"
                    style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: #64748b; line-height: 1;">&times;</button>
            </div>
            <div style="padding: 22px 24px; overflow-y: auto; line-height: 1.55;">
                <div id="proof-text"
                    style="font-size: 0.92rem; color: #0f172a; background: #f8fafc; padding: 16px 18px; border-radius: 8px; border: 1px solid #e2e8f0; border-left: 4px solid var(--danger-color);">
                </div>

                <div id="proof-diff-box" style="display: none; margin-top: 14px;">
                    <div style="font-size: 0.78rem; font-weight: 700; color: #475569; margin-bottom: 6px; text-transform: uppercase;">
                        {{ __('Değişiklik Detayları (Eski / Yeni Değerler)') }}
                    </div>
                    <pre id="proof-diff-pre"
                        style="margin: 0; background: #0f172a; color: #e2e8f0; padding: 12px; border-radius: 8px; font-size: 0.76rem; max-height: 200px; overflow: auto; white-space: pre-wrap; word-break: break-word;"></pre>
                </div>

                <div style="margin-top: 18px; padding-top: 14px; border-top: 1px dashed #cbd5e1; text-align: center;">
                    <div id="proof-meta-stamp" style="font-size: 0.75rem; color: #64748b; font-family: monospace; line-height: 1.6;"></div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            function escapeHtml(val) {
                return String(val ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            window.openSystemProofModal = function (payload) {
                const modal = document.getElementById('proofModal');
                const proofText = document.getElementById('proof-text');
                const diffBox = document.getElementById('proof-diff-box');
                const diffPre = document.getElementById('proof-diff-pre');
                const metaStamp = document.getElementById('proof-meta-stamp');
                const titleSpan = document.querySelector('#proofModalTitle span');

                if (!modal || !proofText || !payload) return;

                if (payload.kind === 'receipt') {
                    if (titleSpan) titleSpan.textContent = @json(__('Dijital Bildirim İletim Makbuzu'));
                    proofText.innerHTML =
                        `<strong>${escapeHtml(payload.receiver)}</strong> (${escapeHtml(payload.receiver_email)}) adlı kullanıcıya, ` +
                        `<strong>${escapeHtml(payload.date)}</strong> tarihinde <strong>${escapeHtml(payload.doc)}</strong> ile ilgili sistem bildirimi iletilmiştir.` +
                        `<div style="margin-top:10px; padding:10px 12px; background:#fff; border:1px solid #e2e8f0; border-radius:6px; font-size:0.86rem;">${escapeHtml(payload.message)}</div>` +
                        `<div style="margin-top:10px;">İletim Durumu: <strong style="color:var(--primary-color);">${escapeHtml(payload.status)}</strong></div>`;
                    if (diffBox) diffBox.style.display = 'none';
                    if (metaStamp) {
                        metaStamp.innerHTML = `Bildirim ID: ${escapeHtml(payload.id)}<br>Doğrulama Özeti (HMAC-SHA256): <strong>${escapeHtml(payload.hash)}</strong>`;
                    }
                } else {
                    if (titleSpan) titleSpan.textContent = @json(__('Dijital Denetim Kanıtı'));
                    proofText.innerHTML =
                        `<strong>${escapeHtml(payload.user)}</strong> (${escapeHtml(payload.department)}) adlı personel, ` +
                        `<strong>${escapeHtml(payload.date)}</strong> tarihinde <strong>${escapeHtml(payload.ip)}</strong> IP adresi üzerinden ` +
                        `<strong>${escapeHtml(payload.target)}</strong> (${escapeHtml(payload.record_type)}) kaydında ` +
                        `<strong>[${escapeHtml(payload.event)}]</strong> işlemini gerçekleştirmiştir.` +
                        `<div style="margin-top:10px; font-size:0.8rem; color:#64748b;">İstemci / Tarayıcı: ${escapeHtml(payload.user_agent)}</div>` +
                        `<div style="margin-top:10px; color:#15803d; font-size:0.83rem; font-weight:600;">✓ Sistem tarafından doğrulanmış, değiştirilemez ISO 27001 denetim kaydıdır.</div>`;

                    const hasOld = payload.old_values && Object.keys(payload.old_values).length > 0;
                    const hasNew = payload.new_values && Object.keys(payload.new_values).length > 0;
                    if (diffBox && diffPre && (hasOld || hasNew)) {
                        const combined = {};
                        if (hasOld) combined.eski_degerler = payload.old_values;
                        if (hasNew) combined.yeni_degerler = payload.new_values;
                        diffPre.textContent = JSON.stringify(combined, null, 2);
                        diffBox.style.display = 'block';
                    } else if (diffBox) {
                        diffBox.style.display = 'none';
                    }

                    if (metaStamp) {
                        metaStamp.innerHTML = `Kayıt No: #${escapeHtml(payload.id)} · İşlem Kodu: ${escapeHtml(payload.event_code)}<br>Bütünlük Özeti (HMAC-SHA256): <strong>${escapeHtml(payload.hash)}</strong>`;
                    }
                }

                modal.style.display = 'flex';
            };

            window.closeSystemProofModal = function () {
                const modal = document.getElementById('proofModal');
                if (modal) modal.style.display = 'none';
            };

            document.addEventListener('DOMContentLoaded', function () {
                if (window.lucide) lucide.createIcons();

                const tabBtns = document.querySelectorAll('.sys-tab-btn');
                const tabPanes = document.querySelectorAll('.sys-tab-pane');

                let activeTab = localStorage.getItem('activeAuditTab') || 'audit-logs';
                const params = new URLSearchParams(window.location.search);
                if (params.has('dispatch_page') && !params.has('audit_page')) {
                    activeTab = 'dispatch-logs';
                } else if (params.has('audit_page') && !params.has('dispatch_page')) {
                    activeTab = 'audit-logs';
                }

                function activateTab(targetId) {
                    tabBtns.forEach(b => {
                        const isTarget = b.getAttribute('data-target') === targetId;
                        b.classList.toggle('active', isTarget);
                        b.style.color = isTarget ? 'var(--primary-color)' : 'var(--text-muted)';
                        b.style.borderBottomColor = isTarget ? 'var(--primary-color)' : 'transparent';
                    });
                    tabPanes.forEach(p => {
                        p.style.display = p.id === targetId ? 'block' : 'none';
                    });
                    localStorage.setItem('activeAuditTab', targetId);
                }

                activateTab(activeTab);
                tabBtns.forEach(btn => {
                    btn.addEventListener('click', () => activateTab(btn.getAttribute('data-target')));
                });
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') window.closeSystemProofModal();
            });
        })();
    </script>
@endpush
