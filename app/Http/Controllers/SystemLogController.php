<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentApproval;
use App\Models\DocumentVersion;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SystemLogController extends Controller
{
    /**
     * Filtrelenmiş AuditLog sorgusunu inşa eder (Hem liste hem CSV export için ortak).
     */
    protected function buildFilteredAuditQuery(Request $request)
    {
        $userName = $request->query('user_name');
        $docName = $request->query('document_name');
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $event = $request->query('event');
        $departmentId = $request->query('department_id');
        $ipAddress = $request->query('ip_address');

        $auditQuery = AuditLog::with([
            'user' => fn($q) => $q->withTrashed()->with('department'),
            'auditable' => function (MorphTo $morphTo) {
                // Yalnızca SoftDeletes kullanan modellerde withTrashed() çağır;
                // Task, UserDelegation, ScheduledReport gibi modellerde BadMethodCallException'ı önler.
                $morphTo->constrain([
                    Document::class         => fn($q) => $q->withTrashed(),
                    Folder::class           => fn($q) => $q->withTrashed(),
                    User::class             => fn($q) => $q->withTrashed(),
                    Department::class       => fn($q) => $q->withTrashed(),
                    DocumentVersion::class  => fn($q) => $q->withTrashed(),
                    DocumentApproval::class => fn($q) => $q->withTrashed(),
                ]);
            },
        ])->latest();

        if ($userName) {
            $auditQuery->whereHas('user', function ($q) use ($userName) {
                $q->withTrashed()->where('name', 'like', "%{$userName}%");
            });
        }

        if ($departmentId) {
            $auditQuery->whereHas('user', function ($q) use ($departmentId) {
                $q->withTrashed()->where('department_id', $departmentId);
            });
        }

        if ($event) {
            $auditQuery->where('event', $event);
        }

        if ($ipAddress) {
            $auditQuery->where('ip_address', 'like', "%{$ipAddress}%");
        }

        if ($startDate) {
            $auditQuery->whereDate('created_at', '>=', $startDate);
        }

        if ($endDate) {
            $auditQuery->whereDate('created_at', '<=', $endDate);
        }

        if ($docName) {
            $auditQuery->where(function ($q) use ($docName) {
                $q->whereHasMorph('auditable', [\App\Models\Document::class], function ($query) use ($docName) {
                    $query->withTrashed()->where(function ($dq) use ($docName) {
                        $dq->where('title', 'like', "%{$docName}%")
                            ->orWhere('document_number', 'like', "%{$docName}%");
                    });
                })
                    ->orWhereHasMorph('auditable', [\App\Models\Folder::class], function ($query) use ($docName) {
                        $query->withTrashed()->where('name', 'like', "%{$docName}%");
                    });
            });
        }

        return $auditQuery;
    }

    /**
     * Sistem "Kara Kutu" loglarını ve bildirim geçmişini getirir.
     */
    public function index(Request $request): View
    {
        $userName = $request->query('user_name');
        $docName = $request->query('document_name');
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $event = $request->query('event');
        $departmentId = $request->query('department_id');
        $ipAddress = $request->query('ip_address');

        $auditQuery = $this->buildFilteredAuditQuery($request);
        $auditLogs = $auditQuery->paginate(15, ['*'], 'audit_page')->withQueryString();

        $availableEvents = AuditLog::select('event')->distinct()->orderBy('event')->pluck('event');
        $departments = Department::orderBy('name')->get(['id', 'name']);

        // ==========================================
        // TAB 2: BİLDİRİM GEÇMİŞİ (DISPATCH LOGS)
        // ==========================================
        $dispatchQuery = DB::table('notifications')
            ->join('users', 'notifications.notifiable_id', '=', 'users.id')
            ->select('notifications.*', 'users.name as receiver_name', 'users.email as receiver_email')
            ->where('notifications.notifiable_type', 'App\Models\User')
            ->orderBy('notifications.created_at', 'desc');

        if ($userName) {
            $dispatchQuery->where('users.name', 'like', "%{$userName}%");
        }
        if ($docName) {
            $dispatchQuery->where('notifications.data', 'like', "%{$docName}%");
        }
        if ($startDate) {
            $dispatchQuery->whereDate('notifications.created_at', '>=', $startDate);
        }
        if ($endDate) {
            $dispatchQuery->whereDate('notifications.created_at', '<=', $endDate);
        }

        $dispatchLogs = $dispatchQuery->paginate(15, ['*'], 'dispatch_page')->withQueryString();

        $dispatchLogs->getCollection()->transform(function ($log) {
            $log->data = json_decode($log->data, true);
            return $log;
        });

        return view('system.logs.index', compact(
            'auditLogs',
            'dispatchLogs',
            'userName',
            'docName',
            'startDate',
            'endDate',
            'event',
            'departmentId',
            'ipAddress',
            'availableEvents',
            'departments'
        ));
    }

    /**
     * Filtrelenmiş Denetim İzi (AuditLog) kayıtlarını bellek şişirmeden (StreamedResponse + UTF-8 BOM) CSV olarak indirir.
     */
    public function export(Request $request): StreamedResponse
    {
        $auditQuery = $this->buildFilteredAuditQuery($request);
        $filename = 'koksan_dms_audit_logs_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($auditQuery) {
            $handle = fopen('php://output', 'w');

            // Excel'de Türkçe karakterlerin düzgün açılması için UTF-8 BOM
            fwrite($handle, "\xEF\xBB\xBF");

            // Başlık Satırı (Noktalı virgül ayırıcı - Türkçe Excel uyumlu)
            fputcsv($handle, [
                'Log ID',
                'Tarih / Saat',
                'Kullanıcı',
                'Departman',
                'İşlem Kodu',
                'İşlem Açıklaması',
                'Kayıt Türü',
                'Belge No / Klasör',
                'IP Adresi',
                'Tarayıcı (User-Agent)',
                'Eski Değerler',
                'Yeni Değerler',
            ], ';');

            $auditQuery->chunk(400, function ($logs) use ($handle) {
                foreach ($logs as $log) {
                    if ($log->auditable) {
                        $docNumPrefix = !empty($log->auditable->document_number) ? '[' . $log->auditable->document_number . '] ' : '';
                        $targetTitle = $docNumPrefix . ($log->auditable->title ?? $log->auditable->report_name ?? $log->auditable->name ?? ('#' . $log->auditable_id));
                    } else {
                        $targetTitle = (int) $log->auditable_id === 0
                            ? 'Toplu İşlem'
                            : ('Silinmiş Kayıt (#' . $log->auditable_id . ')');
                    }

                    fputcsv($handle, [
                        $log->id,
                        $log->created_at?->format('d.m.Y H:i:s'),
                        $log->user?->name ?? 'Sistem',
                        $log->user?->department?->name ?? '-',
                        $log->event,
                        $log->event_text,
                        class_basename($log->auditable_type),
                        $targetTitle,
                        $log->ip_address ?? '-',
                        $log->user_agent ?? '-',
                        $log->old_values ? json_encode($log->old_values, JSON_UNESCAPED_UNICODE) : '',
                        $log->new_values ? json_encode($log->new_values, JSON_UNESCAPED_UNICODE) : '',
                    ], ';');
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
