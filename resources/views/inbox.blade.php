@use('Filament\Support\Icons\Heroicon')
@use('Filament\Support\Facades\FilamentView')

<x-filament-panels::page>
    <div class="fg-inbox" wire:poll.{{ $this->pollSeconds }}s="refreshInbox">
        <aside class="fi-section fg-inbox-pane fg-inbox-list">
            @php($unreadTotal = collect($this->conversationPage->conversations)->sum(static fn ($conversation): int => $conversation->unreadCount))

            <header class="fg-inbox-list-header">
                <div class="fg-inbox-list-heading">
                    <x-filament::icon :icon="Heroicon::OutlinedInbox" class="fg-inbox-list-icon" />
                    <span class="fg-inbox-list-title">Percakapan</span>

                    @if ($unreadTotal > 0)
                        <span class="fg-inbox-unread-total">{{ $unreadTotal }} baru</span>
                    @endif
                </div>

                <x-filament::icon-button
                    :icon="Heroicon::OutlinedArrowPath"
                    color="gray"
                    size="sm"
                    label="Muat ulang percakapan"
                    tooltip="Muat ulang percakapan"
                    wire:click="refreshInbox"
                />
            </header>

            <div class="fg-inbox-filters">
                <div class="fg-inbox-search">
                    <x-filament::icon :icon="Heroicon::OutlinedMagnifyingGlass" class="fg-inbox-search-icon" />

                    <input
                        type="search"
                        class="fg-inbox-search-input"
                        placeholder="{{ $this->searchPlaceholder() }}"
                        wire:model.live.debounce.400ms="search"
                        aria-label="Cari percakapan"
                    />
                </div>

                <div class="fg-inbox-filter-row">
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="statusFilter" aria-label="Filter status percakapan">
                            <option value="all">Semua status</option>
                            <option value="open">Terbuka</option>
                            <option value="closed">Selesai</option>
                        </x-filament::input.select>
                    </x-filament::input.wrapper>

                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="assignmentFilter" aria-label="Filter penugasan">
                            <option value="all">Semua petugas</option>
                            <option value="mine">Punya saya</option>
                            <option value="unassigned">Belum ditugaskan</option>
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>

                <label class="fg-inbox-check">
                    <x-filament::input.checkbox wire:model.live="unreadOnly" />
                    <span>Hanya yang belum dibaca</span>
                </label>
            </div>

            <div class="fg-inbox-conversations">
                @forelse ($this->conversationPage->conversations as $conversation)
                    <button
                        type="button"
                        wire:key="conversation-{{ $conversation->id }}"
                        wire:click="selectConversation('{{ $conversation->id }}')"
                        @class([
                            'fg-inbox-conversation',
                            'fg-inbox-conversation--active' => $conversation->id === $activeConversationId,
                        ])
                    >
                        <span class="fg-inbox-avatar">{{ $this->initials($conversation->displayName) }}</span>

                        <span class="fg-inbox-conversation-body">
                            <span class="fg-inbox-conversation-head">
                                <span class="fg-inbox-conversation-name">{{ $conversation->displayName }}</span>

                                @if ($conversation->lastMessageAt)
                                    <span class="fg-inbox-time">{{ $this->timeLabel($conversation->lastMessageAt) }}</span>
                                @endif
                            </span>

                            <span class="fg-inbox-preview">
                                {{ $conversation->lastMessagePreview ?? $conversation->contactPhone ?? $conversation->externalContactId }}
                            </span>

                            <span class="fg-inbox-conversation-meta">
                                @if ($conversation->unreadCount > 0)
                                    <span class="fg-inbox-unread-count">
                                        {{ $conversation->unreadCount > 9 ? '9+' : $conversation->unreadCount }}
                                    </span>
                                @endif

                                @if ($conversation->contactLabel)
                                    <span class="fg-inbox-chip">{{ $conversation->contactLabel }}</span>
                                @endif

                                @if ($conversation->channelAccountLabel)
                                    <span class="fg-inbox-chip">{{ $conversation->channelAccountLabel }}</span>
                                @endif

                                @if ($conversation->assignedUserName)
                                    <span class="fg-inbox-chip">{{ $conversation->assignedUserName }}</span>
                                @endif

                                @if ($conversation->isClosed())
                                    <span class="fg-inbox-chip fg-inbox-chip--success">{{ $conversation->statusLabel }}</span>
                                @endif
                            </span>
                        </span>
                    </button>
                @empty
                    <div class="fg-inbox-list-empty">
                        <x-filament::icon :icon="Heroicon::OutlinedMagnifyingGlass" class="fg-inbox-empty-icon" />
                        <p class="fg-inbox-empty-title">Belum ada percakapan</p>
                        <p class="fg-inbox-empty-copy">Coba ubah kata kunci atau filter, lalu muat ulang daftar.</p>

                        <x-filament::button size="xs" color="gray" outlined wire:click="refreshInbox">
                            Muat ulang
                        </x-filament::button>
                    </div>
                @endforelse

                @if ($this->conversationPage->hasMore)
                    <x-filament::button
                        size="xs"
                        color="gray"
                        class="fg-inbox-more"
                        wire:click="loadMoreConversations"
                    >
                        Muat lebih banyak
                    </x-filament::button>
                @endif
            </div>
        </aside>

        <section class="fi-section fg-inbox-pane fg-inbox-chat">
            @php($conversation = $this->activeConversation)

            @if ($conversation instanceof \Siddiqar\FilamentGowa\Dto\InboxConversation)
                @php($badges = $this->contextBadges)
                @php($permissions = $this->permissions)

                <header class="fg-inbox-header">
                    <div class="fg-inbox-header-main">
                        <span class="fg-inbox-avatar fg-inbox-avatar--lg">
                            {{ $this->initials($conversation->displayName) }}
                        </span>

                        <div class="fg-inbox-heading">
                            <div class="fg-inbox-heading-line">
                                <p class="fg-inbox-title">{{ $conversation->displayName }}</p>

                                <span @class([
                                    'fg-inbox-status-pill',
                                    'fg-inbox-status-pill--closed' => $conversation->isClosed(),
                                ])>
                                    {{ $conversation->statusLabel }}
                                </span>
                            </div>

                            <p class="fg-inbox-subtitle">
                                @if ($conversation->channelAccountLabel)
                                    {{ $conversation->channelAccountLabel }}
                                @endif

                                @if ($conversation->contactPhone)
                                    · {{ $conversation->contactPhone }}
                                @endif

                                @if ($conversation->contactEmail)
                                    · {{ $conversation->contactEmail }}
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="fg-inbox-header-actions">
                        @if ($this->conversationDetailAvailable())
                            <x-filament::button
                                size="sm"
                                color="gray"
                                outlined
                                :icon="Heroicon::OutlinedInformationCircle"
                                x-on:click="$dispatch('open-modal', { id: 'inbox-conversation-detail' })"
                            >
                                Detail
                            </x-filament::button>
                        @endif

                        @if ($permissions->manage)
                            <x-filament::input.wrapper class="fg-inbox-assign">
                                <x-filament::input.select
                                    wire:change="assignConversation($event.target.value)"
                                    aria-label="Tugaskan percakapan"
                                >
                                    <option value="">Belum ditugaskan</option>

                                    @foreach ($this->participantList as $participantId => $participantName)
                                        <option value="{{ $participantId }}" @selected($conversation->assignedUserId === $participantId)>
                                            {{ $participantName }}
                                        </option>
                                    @endforeach
                                </x-filament::input.select>
                            </x-filament::input.wrapper>

                            <x-filament::button size="sm" color="gray" outlined wire:click="toggleConversationStatus">
                                {{ $conversation->isClosed() ? 'Buka kembali' : 'Tandai selesai' }}
                            </x-filament::button>
                        @endif
                    </div>
                </header>

                @if ($this->conversationDetailAvailable())
                    <x-filament::modal
                        id="inbox-conversation-detail"
                        slide-over
                        width="lg"
                        heading="Detail percakapan"
                        description="Kontak, pesanan aktif, dan riwayat pesanan pelanggan ini."
                        teleport="body"
                    >
                        @php($detail = $this->conversationDetail)

                        @if ($detail !== null)
                            <div class="fg-inbox-detail">
                                <section class="fg-inbox-detail-card">
                                    <h3 class="fg-inbox-detail-heading">Kontak</h3>

                                    <dl class="fg-inbox-detail-grid">
                                        <div>
                                            <dt>Nama</dt>
                                            <dd>{{ $detail->contactName }}</dd>
                                        </div>

                                        @if ($detail->contactPhone)
                                            <div>
                                                <dt>Nomor WhatsApp</dt>
                                                <dd>
                                                    <a
                                                        href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $detail->contactPhone) }}"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        class="fg-inbox-detail-link"
                                                    >
                                                        {{ $detail->contactPhone }}
                                                    </a>
                                                </dd>
                                            </div>
                                        @endif

                                        @if ($detail->contactEmail)
                                            <div>
                                                <dt>Email</dt>
                                                <dd>{{ $detail->contactEmail }}</dd>
                                            </div>
                                        @endif

                                        @if ($detail->contactAddress)
                                            <div>
                                                <dt>Alamat</dt>
                                                <dd>{{ $detail->contactAddress }}</dd>
                                            </div>
                                        @endif
                                    </dl>

                                    @if ($detail->partyName)
                                        <p class="fg-inbox-detail-note">
                                            Terdaftar di direktori sebagai <strong>{{ $detail->partyName }}</strong>.

                                            @if ($detail->partyIsBlacklisted)
                                                <span class="fg-inbox-chip fg-inbox-chip--danger">Daftar hitam</span>
                                            @endif
                                        </p>
                                    @endif

                                    <div class="fg-inbox-detail-actions">
                                        @if ($detail->partyUrl)
                                            <x-filament::button
                                                tag="a"
                                                :href="$detail->partyUrl"
                                                size="sm"
                                                color="gray"
                                                outlined
                                                :icon="Heroicon::OutlinedArrowTopRightOnSquare"
                                            >
                                                Buka halaman kontak
                                            </x-filament::button>
                                        @endif

                                        @if ($detail->canConvertToCustomer)
                                            <x-filament::button
                                                size="sm"
                                                :icon="Heroicon::OutlinedUserPlus"
                                                wire:click="convertConversationToCustomer"
                                                wire:loading.attr="disabled"
                                                wire:target="convertConversationToCustomer"
                                            >
                                                {{ $detail->partyId ? 'Tautkan sebagai pelanggan' : 'Jadikan pelanggan' }}
                                            </x-filament::button>
                                        @endif
                                    </div>
                                </section>

                                <section class="fg-inbox-detail-card">
                                    <h3 class="fg-inbox-detail-heading">Pesanan aktif</h3>

                                    @if ($detail->activeOrder)
                                        <div class="fg-inbox-order-row fg-inbox-order-row--active">
                                            <div class="fg-inbox-order-body">
                                                <p class="fg-inbox-order-code">{{ $detail->activeOrder->code }}</p>
                                                <p class="fg-inbox-order-meta">
                                                    {{ $detail->activeOrder->statusLabel }}
                                                    · {{ $this->orderPeriod($detail->activeOrder) }}
                                                </p>

                                                @if ($detail->activeOrder->totalAmount > 0)
                                                    <p class="fg-inbox-order-meta">
                                                        Total {{ $this->moneyLabel($detail->activeOrder->totalAmount) }}

                                                        @if ($detail->activeOrder->outstandingAmount > 0)
                                                            · Sisa {{ $this->moneyLabel($detail->activeOrder->outstandingAmount) }}
                                                        @endif
                                                    </p>
                                                @endif
                                            </div>

                                            @if ($detail->activeOrder->url)
                                                <a href="{{ $detail->activeOrder->url }}" class="fg-inbox-detail-link">Buka</a>
                                            @endif
                                        </div>
                                    @else
                                        <p class="fg-inbox-detail-empty">Tidak ada pesanan yang sedang aktif.</p>
                                    @endif
                                </section>

                                <section class="fg-inbox-detail-card">
                                    <h3 class="fg-inbox-detail-heading">Riwayat pesanan</h3>

                                    @forelse ($detail->orders as $order)
                                        <div class="fg-inbox-order-row">
                                            <div class="fg-inbox-order-body">
                                                <p class="fg-inbox-order-code">{{ $order->code }}</p>
                                                <p class="fg-inbox-order-meta">
                                                    {{ $order->statusLabel }}
                                                    · {{ $this->orderPeriod($order) }}
                                                </p>
                                            </div>

                                            @if ($order->url)
                                                <a href="{{ $order->url }}" class="fg-inbox-detail-link">Buka</a>
                                            @endif
                                        </div>
                                    @empty
                                        <p class="fg-inbox-detail-empty">Belum ada pesanan untuk kontak ini.</p>
                                    @endforelse
                                </section>
                            </div>
                        @endif
                    </x-filament::modal>
                @endif

                @if ($conversation->contactLabel || $badges !== [])
                    <div class="fg-inbox-context">
                        @if ($conversation->contactLabel)
                            <span class="fg-inbox-chip">Kontak: {{ $conversation->contactLabel }}</span>
                        @endif

                        @foreach (array_slice($badges, 0, 3) as $badge)
                            <span class="fg-inbox-chip">{{ $badge }}</span>
                        @endforeach
                    </div>
                @endif

                <div
                    class="fg-inbox-timeline"
                    wire:key="timeline-{{ $conversation->id }}"
                    x-data
                    x-init="
                        const timeline = $el;
                        const isNearBottom = () => timeline.scrollHeight - timeline.scrollTop - timeline.clientHeight < 120;

                        timeline.scrollTop = timeline.scrollHeight;

                        new MutationObserver(() => {
                            if (isNearBottom()) {
                                timeline.scrollTop = timeline.scrollHeight;
                            }
                        }).observe(timeline, { childList: true, subtree: true });
                    "
                >
                    @php($previousDay = null)

                    @forelse ($this->messageList as $message)
                        @php($dayKey = $this->dayKey($message->occurredAt))

                        @if ($dayKey !== $previousDay)
                            <div class="fg-inbox-day" role="separator">
                                <x-filament::icon :icon="Heroicon::OutlinedCalendarDays" class="fg-inbox-day-icon" />
                                <span>{{ $this->dayLabel($message->occurredAt) }}</span>
                            </div>

                            @php($previousDay = $dayKey)
                        @endif

                        <div
                            wire:key="message-{{ $message->id }}"
                            @class([
                                'fg-inbox-message',
                                'fg-inbox-message--outbound' => $message->isOutbound(),
                            ])
                        >
                            <div class="fg-inbox-bubble-wrap">
                                <div class="fg-inbox-bubble">
                                    @if ($message->location !== null)
                                        <div class="fg-inbox-attachment-card">
                                            <span class="fg-inbox-attachment-media">
                                                <x-filament::icon :icon="Heroicon::OutlinedMapPin" class="fg-inbox-attachment-icon" />
                                            </span>

                                            <span class="fg-inbox-attachment-body">
                                                <span class="fg-inbox-attachment-title">
                                                    {{ $message->location['label'] ?: 'Lokasi' }}
                                                </span>
                                                <span class="fg-inbox-attachment-description">Bagikan lokasi</span>
                                            </span>

                                            @if ($message->location['url'])
                                                <a
                                                    href="{{ $message->location['url'] }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="fg-inbox-attachment-action"
                                                >
                                                    <x-filament::icon :icon="Heroicon::OutlinedMapPin" class="fg-inbox-attachment-icon" />
                                                    Peta
                                                </a>
                                            @endif
                                        </div>
                                    @endif

                                    @if ($message->document !== null)
                                        @if ($message->document['is_image'] && $message->document['url'])
                                            <a
                                                href="{{ $message->document['url'] }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="fg-inbox-attachment-image-link"
                                            >
                                                <img
                                                    src="{{ $message->document['url'] }}"
                                                    alt="{{ $message->document['file_name'] ?? 'Lampiran' }}"
                                                    class="fg-inbox-attachment-image"
                                                    loading="lazy"
                                                />
                                            </a>
                                        @else
                                            <div class="fg-inbox-attachment-card">
                                                <span class="fg-inbox-attachment-media">
                                                    <x-filament::icon :icon="Heroicon::OutlinedDocumentText" class="fg-inbox-attachment-icon" />
                                                </span>

                                                <span class="fg-inbox-attachment-body">
                                                    <span class="fg-inbox-attachment-title">
                                                        {{ $message->document['file_name'] ?? 'Dokumen' }}
                                                    </span>
                                                    <span class="fg-inbox-attachment-description">
                                                        {{ $message->document['is_write_only'] ? 'Media privat' : $message->typeLabel }}
                                                    </span>
                                                </span>

                                                @if ($message->document['url'])
                                                    <a
                                                        href="{{ $message->document['url'] }}"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        class="fg-inbox-attachment-action"
                                                    >
                                                        Buka
                                                    </a>
                                                @endif
                                            </div>
                                        @endif
                                    @endif

                                    @if ($message->type !== 'text' && $message->document === null && $message->location === null)
                                        <div class="fg-inbox-attachment-card">
                                            <span class="fg-inbox-attachment-media">
                                                <x-filament::icon
                                                    :icon="$this->messageTypeIcon($message->type)"
                                                    class="fg-inbox-attachment-icon"
                                                />
                                            </span>

                                            <span class="fg-inbox-attachment-body">
                                                <span class="fg-inbox-attachment-title">{{ $message->typeLabel }}</span>
                                                <span class="fg-inbox-attachment-description">Lampiran percakapan</span>
                                            </span>
                                        </div>
                                    @endif

                                    @if (filled($message->body))
                                        <div class="fg-inbox-bubble-text">{{ $message->body }}</div>
                                    @elseif ($message->type === 'text' && $message->document === null && $message->location === null)
                                        <div class="fg-inbox-bubble-text">{{ $message->typeLabel }}</div>
                                    @endif
                                </div>

                                <div class="fg-inbox-message-meta">
                                    <span class="fg-inbox-message-time">{{ $this->messageTimeLabel($message->occurredAt) }}</span>

                                    @if ($message->origin === 'notification')
                                        <span class="fg-inbox-origin-badge">Notifikasi</span>
                                    @elseif ($message->origin === 'ai_agent')
                                        <span class="fg-inbox-origin-badge fg-inbox-origin-badge--ai">Asisten AI</span>
                                    @elseif ($message->sentByName)
                                        <span class="fg-inbox-message-origin">{{ $message->sentByName }}</span>
                                    @elseif (! $message->isOutbound())
                                        <span class="fg-inbox-message-origin">{{ $message->originLabel ?? 'Kontak' }}</span>
                                    @endif

                                    @if ($message->isOutbound())
                                        @if ($message->isFailed())
                                            <span class="fg-inbox-status fg-inbox-status--failed">{{ $message->statusLabel }}</span>
                                        @elseif ($message->status === 'delivered')
                                            <span class="fg-inbox-status" title="{{ $message->statusLabel }}" aria-label="{{ $message->statusLabel }}">
                                                <svg class="fg-inbox-status-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                    <path d="m2.5 12.5 3.5 3.5L14.5 7.5" stroke-linecap="round" stroke-linejoin="round" />
                                                    <path d="m9 12.5 3.5 3.5L22 7.5" stroke-linecap="round" stroke-linejoin="round" />
                                                </svg>
                                            </span>
                                        @elseif ($message->status === 'read')
                                            <span class="fg-inbox-status fg-inbox-status--read" title="{{ $message->statusLabel }}" aria-label="{{ $message->statusLabel }}">
                                                <svg class="fg-inbox-status-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                    <path d="m2.5 12.5 3.5 3.5L14.5 7.5" stroke-linecap="round" stroke-linejoin="round" />
                                                    <path d="m9 12.5 3.5 3.5L22 7.5" stroke-linecap="round" stroke-linejoin="round" />
                                                </svg>
                                            </span>
                                        @else
                                            <span class="fg-inbox-status" title="{{ $message->statusLabel }}">
                                                <x-filament::icon
                                                    :icon="$this->statusIcon($message->status)"
                                                    class="fg-inbox-status-icon"
                                                />
                                            </span>
                                        @endif
                                    @endif
                                </div>

                                @if ($message->isOutbound() && $message->isFailed() && $permissions->send)
                                    <x-filament::button
                                        size="xs"
                                        color="danger"
                                        outlined
                                        class="fg-inbox-retry"
                                        wire:click="retryMessage('{{ $message->id }}')"
                                    >
                                        Kirim ulang
                                    </x-filament::button>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="fg-inbox-empty-text">Belum ada pesan pada percakapan ini.</p>
                    @endforelse
                </div>

                @if ($permissions->send)
                    <form class="fg-inbox-composer" wire:submit="sendMessage">
                        @if ($composerMode !== 'text')
                            <div class="fg-inbox-composer-mode">
                                <x-filament::icon
                                    :icon="$composerMode === 'location' ? Heroicon::OutlinedMapPin : Heroicon::OutlinedPaperClip"
                                    class="fg-inbox-attachment-icon"
                                />

                                <span>{{ $composerMode === 'location' ? 'Bagikan lokasi' : 'Kirim lampiran' }}</span>

                                <button type="button" class="fg-inbox-mode-clear" wire:click="$set('composerMode', 'text')">
                                    Batal
                                </button>
                            </div>
                        @endif

                        <div class="fg-inbox-composer-input-row">
                            <x-filament::dropdown placement="top-start" :teleport="true">
                                <x-slot name="trigger">
                                    <x-filament::icon-button
                                        type="button"
                                        :icon="Heroicon::OutlinedPlus"
                                        color="gray"
                                        label="Menu pesan"
                                        tooltip="Menu pesan"
                                        class="fg-inbox-composer-menu"
                                    />
                                </x-slot>

                                <x-filament::dropdown.list>
                                    @if ($this->assistantAvailable())
                                        <x-filament::dropdown.list.item
                                            :icon="Heroicon::OutlinedSparkles"
                                            wire:click="toggleAssistant"
                                        >
                                            {{ $assistantOpen ? 'Tutup Asisten Reken' : 'Buka Asisten Reken' }}
                                        </x-filament::dropdown.list.item>
                                    @endif

                                    @if ($permissions->attach)
                                        <x-filament::dropdown.list.item
                                            :icon="Heroicon::OutlinedPaperClip"
                                            wire:click="$set('composerMode', 'attachment')"
                                        >
                                            Lampiran
                                        </x-filament::dropdown.list.item>
                                    @endif

                                    @if ($permissions->location)
                                        <x-filament::dropdown.list.item
                                            :icon="Heroicon::OutlinedMapPin"
                                            wire:click="$set('composerMode', 'location')"
                                        >
                                            Lokasi
                                        </x-filament::dropdown.list.item>
                                    @endif

                                    @if ($this->replySuggestionAvailable() && $this->assistantAvailable())
                                        <x-filament::dropdown.list.item
                                            :icon="Heroicon::OutlinedSparkles"
                                            wire:click="suggestReply"
                                        >
                                            Usulan balasan
                                        </x-filament::dropdown.list.item>
                                    @endif
                                </x-filament::dropdown.list>
                            </x-filament::dropdown>

                            <div class="fg-inbox-composer-input">
                                @if ($composerMode === 'location')
                                    <div class="fg-inbox-grid-3">
                                        <x-filament::input.wrapper :valid="! $errors->has('composerLatitude')">
                                            <x-filament::input wire:model="composerLatitude" placeholder="Latitude" aria-label="Latitude" />
                                        </x-filament::input.wrapper>

                                        <x-filament::input.wrapper :valid="! $errors->has('composerLongitude')">
                                            <x-filament::input wire:model="composerLongitude" placeholder="Longitude" aria-label="Longitude" />
                                        </x-filament::input.wrapper>

                                        <x-filament::input.wrapper>
                                            <x-filament::input wire:model="composerLocationLabel" placeholder="Label lokasi (opsional)" aria-label="Label lokasi" />
                                        </x-filament::input.wrapper>
                                    </div>
                                @else
                                    <x-filament::input.wrapper class="fi-fo-textarea" :valid="! $errors->has('composerBody')">
                                        <textarea
                                            rows="1"
                                            x-data="{
                                                resize() {
                                                    $el.style.height = 'auto';
                                                    $el.style.height = Math.min($el.scrollHeight, 84) + 'px';
                                                }
                                            }"
                                            x-init="resize()"
                                            x-on:input="resize()"
                                            x-on:inbox-composer-reset.window="$nextTick(() => resize())"
                                            x-on:inbox-composer-filled.window="$nextTick(() => resize())"
                                            wire:model="composerBody"
                                            wire:keydown.enter.prevent="sendMessage"
                                            placeholder="Tulis balasan..."
                                            aria-label="Isi pesan"
                                        ></textarea>
                                    </x-filament::input.wrapper>
                                @endif
                            </div>

                            <x-filament::icon-button
                                type="submit"
                                :icon="Heroicon::OutlinedPaperAirplane"
                                color="primary"
                                size="lg"
                                label="Kirim pesan"
                                tooltip="Kirim pesan"
                                class="fg-inbox-send-button"
                                wire:loading.attr="disabled"
                                wire:target="sendMessage,composerAttachment"
                            />
                        </div>

                        @if ($composerMode === 'location')
                            @error('composerLatitude')
                                <p class="fg-inbox-error">{{ $message }}</p>
                            @enderror

                            @error('composerLongitude')
                                <p class="fg-inbox-error">{{ $message }}</p>
                            @enderror
                        @else
                            @error('composerBody')
                                <p class="fg-inbox-error">{{ $message }}</p>
                            @enderror
                        @endif

                        @if ($composerMode === 'attachment')
                            <div class="fg-inbox-file-row">
                                <input type="file" class="fg-inbox-file" wire:model="composerAttachment" aria-label="Lampiran" />

                                <span class="fg-inbox-uploading" wire:loading wire:target="composerAttachment">
                                    Mengunggah...
                                </span>

                                @error('composerAttachment')
                                    <p class="fg-inbox-error">{{ $message }}</p>
                                @enderror
                            </div>
                        @endif

                        <div class="fg-inbox-composer-footer">
                            <span class="fg-inbox-hint">{{ $this->composerHint() ?? '' }}</span>
                        </div>
                    </form>
                @endif
            @else
                <div class="fg-inbox-empty-chat">
                    <x-filament::empty-state
                        :contained="false"
                        compact
                        :icon="Heroicon::OutlinedChatBubbleLeftRight"
                        heading="Pilih percakapan untuk melihat riwayat dan membalas pesan."
                    />
                </div>
            @endif
        </section>

        @if ($assistantOpen)
            <aside class="fg-inbox-assistant">
                {{ FilamentView::renderHook(
                    \Siddiqar\FilamentGowa\Pages\InboxPage::ASSISTANT_PANEL_HOOK,
                    scopes: [...$this->getRenderHookScopes(), \Siddiqar\FilamentGowa\Pages\InboxPage::class],
                    data: [
                        'activeConversationId' => $activeConversationId,
                        'conversationId' => $activeConversationId,
                        'assistantOpen' => true,
                    ],
                ) }}
            </aside>
        @endif
    </div>
</x-filament-panels::page>
