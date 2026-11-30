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
     * Klasörden Departman Kalıtımını (Inheritance) Pivot tablodan çekerek zorunlu kılar.
     */
    public function saving(Document $document): void
    {
        if ($document->folder_id) {
            // Klasörü, pivot tablosundaki departmanlarıyla birlikte çek
            $folder = Folder::with('departments')->find($document->folder_id);

            // Klasöre atanmış en az 1 departman varsa, ilkini alıp belgenin meta verisine kalıtımla aktar
            if ($folder && $folder->departments->isNotEmpty()) {
                $firstDepartment = $folder->departments->first();
                $document->related_department_id = $firstDepartment->id;
            } else {
                // Eğer "Departmansız Ana Klasör" ise belge de departmansız (Tüm şirkete açık) kalsın
                $document->related_department_id = null;
            }
        }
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
