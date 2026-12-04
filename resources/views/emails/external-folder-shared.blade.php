<x-mail::message>
# Merhaba,

Sizinle **KÖKSAN Doküman Yönetim Sistemi (DMS)** üzerinden güvenli bir **klasör paylaşım bağlantısı** paylaşıldı.

@if (!empty($note))
<x-mail::panel>
**Göndericinin Notu:**<br>
{{ $note }}
</x-mail::panel>
@endif

@if ($hasPin)
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" style="margin: 18px 0; border-left: 4px solid #2563eb; background-color: #eff6ff; border-top: 1px solid #bfdbfe; border-right: 1px solid #bfdbfe; border-bottom: 1px solid #bfdbfe; border-radius: 0 8px 8px 0;">
<tr>
<td style="padding: 13px 16px; color: #1e3a8a; font-size: 13px; line-height: 1.55;">
<strong>PIN Korumalı Erişim:</strong> Bu klasör paylaşımı ek güvenlik amacıyla PIN kodu ile korunmaktadır. Bağlantıyı açtığınızda kullanacağınız erişim kodunu paylaşımı yapan yetkili kişiden temin edebilirsiniz.
</td>
</tr>
</table>
@endif

<table width="100%" cellpadding="0" cellspacing="0" role="presentation" style="margin: 20px 0; border: 1px solid #e2e8f0; border-collapse: collapse; border-radius: 8px; overflow: hidden;">
<tr>
<td colspan="2" style="background-color: #f8fafc; padding: 11px 14px; border-bottom: 1px solid #e2e8f0; color: #0f172a; font-size: 12px; font-weight: 700; letter-spacing: 0.5px; text-transform: uppercase;">
Paylaşılan Klasör Bilgileri
</td>
</tr>
<tr>
<td width="38%" style="padding: 10px 14px; border-bottom: 1px solid #f1f5f9; color: #64748b; font-size: 13px; font-weight: 600;">Klasör Adı</td>
<td style="padding: 10px 14px; border-bottom: 1px solid #f1f5f9; color: #0f172a; font-size: 13px; font-weight: 700;">{{ $folder->name }}</td>
</tr>
<tr>
<td style="padding: 10px 14px; border-bottom: 1px solid #f1f5f9; color: #64748b; font-size: 13px; font-weight: 600;">Dizin Yolu</td>
<td style="padding: 10px 14px; border-bottom: 1px solid #f1f5f9; color: #334155; font-size: 13px;">{{ $breadcrumbPath }}</td>
</tr>
<tr>
<td style="padding: 10px 14px; border-bottom: 1px solid #f1f5f9; color: #64748b; font-size: 13px; font-weight: 600;">Paylaşım Kapsamı</td>
<td style="padding: 10px 14px; border-bottom: 1px solid #f1f5f9; color: #334155; font-size: 13px;">
{{ $includeSubfolders ? 'Klasör ve tüm alt klasörler dahil' : 'Yalnızca bu klasör' }}
({{ $documentCount }} belge@if ($includeSubfolders && $subfolderCount > 0), {{ $subfolderCount }} alt klasör@endif)
</td>
</tr>
<tr>
<td style="padding: 10px 14px; border-bottom: 1px solid #f1f5f9; color: #64748b; font-size: 13px; font-weight: 600;">Paylaşan Yetkili</td>
<td style="padding: 10px 14px; border-bottom: 1px solid #f1f5f9; color: #334155; font-size: 13px;">{{ $sharedByName }}</td>
</tr>
<tr>
<td style="padding: 10px 14px; color: #64748b; font-size: 13px; font-weight: 600;">Erişim Geçerliliği</td>
<td style="padding: 10px 14px; color: #334155; font-size: 13px;">
{{ $expiresText }}
@if ($maxViews)
· Maksimum {{ $maxViews }} görüntüleme
@endif
</td>
</tr>
</table>

<x-mail::button :url="$shareUrl" color="primary">
Klasörü Güvenle Görüntüle
</x-mail::button>

<p style="font-size: 12.5px; color: #64748b; margin-top: 8px;">
Bağlantı üzerinden klasör içindeki tüm belgeleri tarayıcınızda canlı önizleyebilir, tek tek indirebilir veya tek tıkla ZIP arşivi olarak bilgisayarınıza alabilirsiniz. Tüm erişimler güvenlik amacıyla kayıt altına alınmaktadır.
</p>

Saygılarımızla,<br>
**KÖKSAN Doküman Yönetim Sistemi (DMS)**

<x-slot:subcopy>
"Klasörü Güvenle Görüntüle" butonuna tıklamakta sorun yaşıyorsanız, aşağıdaki bağlantıyı kopyalayıp web tarayıcınızın adres çubuğuna yapıştırabilirsiniz:

<span class="break-all">[{{ $shareUrl }}]({{ $shareUrl }})</span>
</x-slot:subcopy>
</x-mail::message>
