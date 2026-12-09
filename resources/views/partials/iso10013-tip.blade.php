@php
    $tipKey = $tip ?? null;
    $tipConfig = $tipKey ? config("iso10013.tips.{$tipKey}") : null;
@endphp
@if (is_array($tipConfig))
    <button type="button"
        class="iso10013-tip-trigger"
        data-iso-clause="ISO 10013:2021 · {{ $tipConfig['clause'] }}"
        data-iso-title="{{ $tipConfig['title'] }}"
        data-iso-body="{{ $tipConfig['body'] }}"
        aria-label="ISO 10013 {{ $tipConfig['clause'] }}: {{ $tipConfig['title'] }}"
        title="ISO 10013:2021 {{ $tipConfig['clause'] }} — İpucu için tıklayın">
        <span class="iso10013-tip-dot">i</span>
        <span>ISO 10013 · {{ $tipConfig['clause'] }}</span>
    </button>
@endif
