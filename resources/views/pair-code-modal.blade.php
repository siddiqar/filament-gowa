<div class="fg-pair-code-modal">
    @if ($alreadyConnected)
        <p class="fg-pair-code-modal__success">
            Perangkat WhatsApp sudah terhubung{{ filled($phone) ? ' sebagai '.$phone : '' }}.
        </p>
    @elseif (filled($pairCode))
        <p class="fg-pair-code-modal__text">
            Buka WhatsApp di ponsel, pilih Perangkat Tertaut, lalu masukkan kode berikut:
        </p>

        <p class="fg-pair-code-modal__code">{{ $pairCode }}</p>

        <p class="fg-pair-code-modal__hint">
            Halaman ini akan menutup sendiri setelah nomor terhubung.
        </p>

        <div wire:poll.3s="checkPairing"></div>
    @endif
</div>
