<div class="fg-qr-modal">
    @if (filled($error))
        <p class="fg-qr-modal__error">{{ $error }}</p>
    @elseif ($alreadyConnected)
        <p class="fg-qr-modal__success">
            Perangkat WhatsApp sudah terhubung{{ filled($phone) ? ' sebagai '.$phone : '' }}.
        </p>
    @elseif (filled($qr))
        <img
            src="{{ $qr }}"
            alt="Kode QR WhatsApp"
            class="fg-qr-modal__image"
        >

        <p class="fg-qr-modal__text">
            Buka WhatsApp di ponsel, pilih Perangkat Tertaut, lalu scan kode ini.
        </p>

        <p class="fg-qr-modal__hint">
            Kode diperbarui otomatis. Halaman ini akan menutup sendiri setelah nomor terhubung.
        </p>

        <div wire:poll.3s="checkPairing"></div>
    @else
        <p class="fg-qr-modal__text">Memuat kode QR...</p>
    @endif
</div>
