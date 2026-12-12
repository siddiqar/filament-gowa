<x-filament-panels::page>
    {{ $this->content }}

    {{-- The panel skips its modal outlet on pages that implement HasTable and
         leaves it to the table. This page's only table is embedded in a section
         that hides before a number exists, so page header actions such as the
         QR modal would have nowhere to render. The outlet is idempotent. --}}
    <x-filament-actions::modals />
</x-filament-panels::page>
