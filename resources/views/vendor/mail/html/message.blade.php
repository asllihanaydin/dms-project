<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
KÖKSAN DMS
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{{ $slot }}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{{ $subcopy }}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
**KÖKSAN — Kurumsal Doküman Yönetim Sistemi (DMS)**

Bu e-posta sistem tarafından otomatik olarak oluşturulmuştur. Lütfen bu adrese doğrudan yanıt vermeyiniz.

© {{ date('Y') }} KÖKSAN. Tüm hakları saklıdır.
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
