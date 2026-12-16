<?php

namespace App\Observers;

use App\Models\Document;
use App\Models\Folder;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;

class DocumentObserver
{
    /**
     * @var Request
     */
    protected Request $request;

    /**
     * Bağımlılık Enjeksiyonu (Dependency Injection)
     * Laravel'in IoC Container'ı Request nesnesini otomatik çözümleyerek buraya enjekte eder.
     * Bu sayede Cron, Job veya CLI üzerinden tetiklenmelerde sistem çökmez.
     */
    public function __construct(Request $request)
    {
        $this->request = $request;
    }

    /**
     * Belge veritabanına KAYDEDİLMEDEN HEMEN ÖNCE çalışır.
     * İlgili departmanı akıllı ve güvenli kurallarla (DocumentDepartmentResolver) çözer:
     * - Tek departmanlı izole klasörlerde o departmanı korur.
     * - Çoklu departmanlı klasörlerde asla rastgele ilk departmanı atamaz; yükleyenin/seçilenin departmanını kullanır.
     * - Global klasörlerde standart kullanıcılar için kullanıcının kendi departmanını otomatik atar.
     */
    public function saving(Document $document): void
    {
        $resolver = app(\App\Services\DocumentDepartmentResolver::class);
        $document->related_department_id = $resolver->resolveForDocument($document);
    }

    /**
     * Handle the Document "created" event.
     */
    public function created(Document $document): void
    {
        //
    }

    /**
     * Belge güncellendiğinde tetiklenir.
     * Not: Alan bazlı AuditLog kaydı Document modelindeki Auditable trait tarafından
     * tekil ve standart JSON dizi (cast) olarak tutulmaktadır. Mükerrer ve çift JSON-encoded
     * log oluşmaması için burada ikinci bir AuditLog kaydı oluşturulmaz.
     */
    public function updated(Document $document): void
    {
        // Auditable trait tarafından yönetilir.
    }

    /**
     * Handle the Document "deleted" event.
     */
    public function deleted(Document $document): void
    {
        //
    }

    /**
     * Handle the Document "restored" event.
     */
    public function restored(Document $document): void
    {
        //
    }

    /**
     * Handle the Document "force deleted" event.
     */
    public function forceDeleted(Document $document): void
    {
        //
    }
}
