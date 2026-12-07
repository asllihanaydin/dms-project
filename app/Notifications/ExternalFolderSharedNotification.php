<?php

namespace App\Notifications;

use App\Models\Document;
use App\Models\DocumentExternalShare;
use App\Models\Folder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ExternalFolderSharedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected Folder $folder;
    protected string $token;
    protected ?string $note;
    protected bool $hasPin;
    protected bool $includeSubfolders;

    public function __construct(
        Folder $folder,
        string $token,
        ?string $note = null,
        bool $hasPin = false,
        bool $includeSubfolders = true
    ) {
        $this->folder = $folder;
        $this->token = $token;
        $this->note = $note;
        $this->hasPin = $hasPin;
        $this->includeSubfolders = $includeSubfolders;
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $share = DocumentExternalShare::with('creator')->where('token', $this->token)->first();
        $sharedByName = $share?->creator?->name ?? __('KÖKSAN DMS Yetkilisi');

        $folderIds = $this->includeSubfolders
            ? ($share?->creator
                ? $this->folder->getVisibleSubtreeFolderIds($share->creator, true)
                : [$this->folder->id])
            : [$this->folder->id];

        $subfolderCount = max(0, count($folderIds) - 1);
        $docQuery = Document::whereIn('folder_id', $folderIds)
            ->whereNotIn('status', ['rejected'])
            ->where(fn ($q) => $q->where('requires_vault', false)->orWhereNull('requires_vault'))
            ->whereHas('currentVersion');
        if ($share?->creator) {
            $docQuery->authorizedForUser($share->creator);
        }
        $documentCount = $docQuery->count();

        $breadcrumbPath = $this->folder->getBreadcrumbs()->pluck('name')->implode(' > ');
        $expiresText = $share?->expires_at
            ? $share->expires_at->format('d.m.Y H:i') . ' tarihine kadar'
            : 'Süresiz';
        $maxViews = $share?->max_views;
        $hasPin = $this->hasPin || ($share?->hasPin() ?? false);
        $shareUrl = route('shared.folder.show', $this->token);

        return (new MailMessage)
            ->subject('KÖKSAN DMS | Klasör Paylaşımı: ' . $this->folder->name)
            ->markdown('emails.external-folder-shared', [
                'folder' => $this->folder,
                'breadcrumbPath' => $breadcrumbPath,
                'sharedByName' => $sharedByName,
                'includeSubfolders' => $this->includeSubfolders,
                'subfolderCount' => $subfolderCount,
                'documentCount' => $documentCount,
                'expiresText' => $expiresText,
                'maxViews' => $maxViews,
                'hasPin' => $hasPin,
                'note' => $this->note,
                'shareUrl' => $shareUrl,
            ]);
    }
}
