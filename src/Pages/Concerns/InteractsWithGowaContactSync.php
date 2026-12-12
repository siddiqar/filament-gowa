<?php

declare(strict_types=1);

namespace Siddiqar\FilamentGowa\Pages\Concerns;

use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Siddiqar\FilamentGowa\Contracts\GowaContactSyncStore;
use Siddiqar\FilamentGowa\Dto\GowaContactImportResult;
use Siddiqar\FilamentGowa\Dto\GowaContactSyncRow;
use Siddiqar\FilamentGowa\Dto\GowaContactSyncSummary;
use Siddiqar\FilamentGowa\Dto\GowaDevice;
use Siddiqar\FilamentGowa\Enums\GowaContactSyncStatus;
use Siddiqar\FilamentGowa\Enums\GowaDeviceStatus;
use Siddiqar\FilamentGowa\Exceptions\GowaContactSyncException;
use Siddiqar\FilamentGowa\Pages\GowaDevicePage;
use Siddiqar\FilamentGowa\Support\UserFacingError;
use Throwable;

/**
 * The contact sync review surface embedded in the device page.
 *
 * The package owns the tabs, table, and bulk action. The host application
 * supplies a `GowaContactSyncStore` to read the device contacts and to map a
 * row onto its directory. The normalized phone number is the host's key; the
 * package only guarantees that existing/conflict/archived rows are reviewed
 * rather than silently imported.
 *
 * @phpstan-require-extends GowaDevicePage
 *
 * @phpstan-require-implements HasTable
 */
trait InteractsWithGowaContactSync
{
    public string $contactTab = 'unsynced';

    /**
     * Rows are kept in the session so a large contact list is not serialized
     * into every Livewire request. The cache avoids repeated session reads
     * during one request.
     *
     * @var list<GowaContactSyncRow>|null
     */
    private ?array $previewCache = null;

    abstract public function resetTable(): void;

    public function bootContactSync(): void
    {
        if (! $this->canViewContactSync() || $this->contactSyncStore() === null || ! $this->hasDevice()) {
            return;
        }

        if ($this->statusEnum() !== GowaDeviceStatus::Connected) {
            return;
        }

        $this->loadContacts(silent: true);
    }

    protected function contactSyncDescription(): string
    {
        return 'Semua kontak person pada perangkat ini akan dibaca untuk ditinjau. '
            .'Nomor WhatsApp menjadi kunci, sehingga kontak yang sudah ada tidak dibuat dua kali. '
            .'Pilih kontak pada tab Belum disinkronkan, lalu jalankan Sinkronkan terpilih.';
    }

    public function contactSyncSection(): Section
    {
        return Section::make('Sinkronisasi Kontak WhatsApp')
            ->description(fn (): string => $this->contactSyncDescription())
            ->visible(fn (): bool => $this->hasDevice()
                && $this->canViewContactSync()
                && $this->contactSyncStore() !== null)
            ->headerActions([
                Action::make('loadContacts')
                    ->label(fn (): string => $this->hasPreview() ? 'Muat ulang kontak' : 'Muat kontak WhatsApp')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('gray')
                    ->disabled(fn (): bool => $this->statusEnum() !== GowaDeviceStatus::Connected)
                    ->tooltip(fn (): ?string => $this->statusEnum() !== GowaDeviceStatus::Connected
                        ? 'Hubungkan perangkat WhatsApp terlebih dahulu.'
                        : null)
                    ->action(function (): void {
                        $this->loadContacts(force: true);
                    }),
            ])
            ->schema([
                Tabs::make('contact_sync_tabs')
                    ->livewireProperty('contactTab')
                    ->tabPanels(false)
                    ->tabs([
                        'unsynced' => Tab::make('Belum disinkronkan')
                            ->badge(fn (): ?string => $this->countLabel($this->summary()->new))
                            ->badgeColor('success'),
                        'synced' => Tab::make('Sudah disinkronkan')
                            ->badge(fn (): ?string => $this->countLabel($this->summary()->existing))
                            ->badgeColor('gray'),
                        'review' => Tab::make('Perlu tinjauan')
                            ->badge(fn (): ?string => $this->countLabel($this->reviewCount()))
                            ->badgeColor('warning'),
                    ]),
                EmbeddedTable::make(),
            ]);
    }

    public function configureContactSyncTable(Table $table): Table
    {
        return $table
            ->records(fn (int|string $page, int|string $recordsPerPage, ?string $search = null): LengthAwarePaginator => $this->paginateContactRows($page, $recordsPerPage, $search))
            ->searchable()
            ->searchPlaceholder('Cari nama atau nomor')
            ->searchDebounce('400ms')
            ->columns([
                TextColumn::make('name')
                    ->label('Nama')
                    ->wrap()
                    ->weight('medium'),
                TextColumn::make('phone')
                    ->label('Nomor WhatsApp')
                    ->placeholder('—')
                    ->copyable()
                    ->copyMessage('Nomor disalin'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): string => GowaContactSyncStatus::tryFrom((string) $state)?->label()
                        ?? (string) $state)
                    ->color(fn (mixed $state): string => GowaContactSyncStatus::tryFrom((string) $state)?->getColor()
                        ?? 'gray'),
                TextColumn::make('source_count')
                    ->label('Entri WA')
                    ->badge()
                    ->color(fn (mixed $state): string => ((int) $state) > 1 ? 'warning' : 'gray')
                    ->tooltip(fn (array $record): string => is_string($record['alias_tooltip'] ?? null)
                        ? $record['alias_tooltip']
                        : ''),
                TextColumn::make('existing_label')
                    ->label('Kontak terkait')
                    ->placeholder('—')
                    ->wrap()
                    ->url(fn (array $record): ?string => is_string($record['existing_url'] ?? null)
                        ? $record['existing_url']
                        : null),
            ])
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->striped()
            ->emptyStateHeading('Tidak ada kontak pada tab ini')
            ->emptyStateDescription(fn (): string => match ($this->contactTab) {
                'synced' => 'Belum ada kontak yang sudah tersinkron ke direktori.',
                'review' => 'Tidak ada nomor yang perlu ditinjau.',
                default => $this->hasPreview()
                    ? 'Semua kontak WhatsApp sudah ada di direktori.'
                    : 'Muat kontak WhatsApp untuk menampilkan data.',
            })
            ->bulkActions([
                BulkAction::make('syncSelected')
                    ->label('Sinkronkan terpilih')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->color('primary')
                    ->visible(fn (): bool => $this->contactTab === 'unsynced'
                        && $this->newCount() > 0
                        && $this->canImportContacts())
                    ->requiresConfirmation()
                    ->modalHeading('Sinkronkan kontak terpilih?')
                    ->modalDescription('Hanya kontak berstatus Baru yang akan dibuat sebagai kontak. Kontak lain dilewati.')
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records): void {
                        $this->importRows(
                            $records
                                ->pluck('key')
                                ->filter(static fn (mixed $key): bool => is_string($key) && $key !== '')
                                ->values()
                                ->all(),
                        );
                    }),
            ]);
    }

    public function updatedContactTab(): void
    {
        $this->resetTable();
    }

    public function loadContacts(bool $force = false, bool $silent = false): void
    {
        if (! $this->canViewContactSync()) {
            if (! $silent) {
                Notification::make()
                    ->danger()
                    ->title('Fitur sinkronisasi kontak WhatsApp tidak aktif untuk akun ini.')
                    ->send();
            }

            return;
        }

        $store = $this->contactSyncStore();
        $device = $this->currentDevice();

        if (! $store instanceof GowaContactSyncStore || ! $device instanceof GowaDevice) {
            return;
        }

        if (! $force) {
            $session = $this->previewSession();

            if ($session !== null) {
                $this->previewCache = $this->rowsFromSession($session['rows'] ?? []);

                return;
            }
        }

        try {
            $preview = $store->preview($device);
        } catch (GowaContactSyncException $exception) {
            if (! $silent) {
                Notification::make()
                    ->danger()
                    ->title($exception->getMessage())
                    ->send();
            }

            return;
        } catch (Throwable $exception) {
            report($exception);

            if (! $silent) {
                Notification::make()
                    ->danger()
                    ->title('Kontak WhatsApp tidak dapat dimuat.')
                    ->body(UserFacingError::body())
                    ->send();
            }

            return;
        }

        session()->put($this->sessionKey(), [
            'fetched_at' => now()->getTimestamp(),
            'rows' => array_map(
                static fn (GowaContactSyncRow $row): array => $row->toArray(),
                $preview->rows,
            ),
        ]);

        $this->previewCache = $preview->rows;
        $summary = $preview->summary;

        if ($summary->new === 0) {
            $this->contactTab = ($summary->conflict + $summary->archived + $summary->invalid) > 0
                ? 'review'
                : 'synced';
        }

        $this->resetTable();

        if ($silent) {
            return;
        }

        Notification::make()
            ->success()
            ->title('Kontak WhatsApp dimuat')
            ->body($summary->total === 0
                ? 'Tidak ada kontak person pada perangkat WhatsApp ini.'
                : $summary->total.' kontak dibaca: '.$summary->new.' baru, '
                    .$summary->existing.' sudah terdaftar, '
                    .($summary->conflict + $summary->archived).' perlu tinjauan, '
                    .$summary->invalid.' tidak valid.')
            ->send();
    }

    /**
     * @param  array<int, string>  $keys
     */
    public function importRows(array $keys): void
    {
        if (! $this->canImportContacts()) {
            Notification::make()
                ->danger()
                ->title('Anda tidak memiliki izin menambahkan kontak.')
                ->send();

            return;
        }

        $store = $this->contactSyncStore();
        $device = $this->currentDevice();
        $keys = array_values(array_unique(array_filter($keys, static fn (string $key): bool => $key !== '')));

        if (! $store instanceof GowaContactSyncStore
            || ! $device instanceof GowaDevice
            || $keys === []) {
            Notification::make()
                ->info()
                ->title('Tidak ada kontak baru yang dipilih.')
                ->send();

            return;
        }

        $rows = $this->previewRows();

        if ($rows === []) {
            Notification::make()
                ->warning()
                ->title('Muat kontak WhatsApp terlebih dahulu.')
                ->send();

            return;
        }

        try {
            $result = $store->import($device, $rows, $keys);
        } catch (GowaContactSyncException $exception) {
            Notification::make()
                ->danger()
                ->title($exception->getMessage())
                ->send();

            return;
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->danger()
                ->title('Kontak terpilih tidak dapat disinkronkan.')
                ->body(UserFacingError::body())
                ->send();

            return;
        }

        if ($result->imported === 0 && $result->skipped === 0 && $result->failed === 0) {
            Notification::make()
                ->info()
                ->title('Tidak ada kontak berstatus Baru pada pilihan tersebut.')
                ->send();

            return;
        }

        $this->applyImportResult($result);

        $parts = [$result->imported.' kontak baru ditambahkan'];

        if ($result->skipped > 0) {
            $parts[] = $result->skipped.' nomor sudah ada';
        }

        if ($result->failed > 0) {
            $parts[] = $result->failed.' gagal';
        }

        Notification::make()
            ->success()
            ->title($result->imported > 0 ? 'Sinkronisasi selesai' : 'Tidak ada kontak baru yang diimpor')
            ->body(implode('. ', $parts).'.')
            ->send();
    }

    public function hasPreview(): bool
    {
        return $this->previewSession() !== null;
    }

    public function newCount(): int
    {
        return $this->summary()->importable;
    }

    public function reviewCount(): int
    {
        $summary = $this->summary();

        return $summary->conflict + $summary->archived + $summary->invalid;
    }

    private function applyImportResult(GowaContactImportResult $result): void
    {
        $rows = $this->previewRows();

        if ($rows === []) {
            $this->previewCache = null;

            return;
        }

        $updated = [];

        foreach ($rows as $row) {
            $created = $result->created[$row->key] ?? null;

            $updated[] = is_array($created)
                ? $row->withExisting(
                    label: $created['name'],
                    url: is_string($created['url'] ?? null) ? $created['url'] : null,
                )
                : $row;
        }

        $session = $this->previewSession();

        if ($session !== null) {
            $session['rows'] = array_map(
                static fn (GowaContactSyncRow $row): array => $row->toArray(),
                $updated,
            );
            session()->put($this->sessionKey(), $session);
        }

        $this->previewCache = $updated;

        if ($this->newCount() === 0) {
            $this->contactTab = 'synced';
        }

        $this->resetTable();
    }

    private function summary(): GowaContactSyncSummary
    {
        return GowaContactSyncSummary::fromRows($this->previewRows());
    }

    /**
     * @return list<GowaContactSyncRow>
     */
    private function previewRows(): array
    {
        if ($this->previewCache !== null) {
            return $this->previewCache;
        }

        $session = $this->previewSession();
        $rows = $this->rowsFromSession($session['rows'] ?? []);

        return $this->previewCache = $rows;
    }

    /**
     * @return list<GowaContactSyncRow>
     */
    private function rowsFromSession(mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        $normalized = [];

        foreach ($rows as $row) {
            $parsed = GowaContactSyncRow::fromArray($row);

            if ($parsed instanceof GowaContactSyncRow) {
                $normalized[] = $parsed;
            }
        }

        return $normalized;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function previewSession(): ?array
    {
        $session = session()->get($this->sessionKey());

        if (! is_array($session) || ! is_int($session['fetched_at'] ?? null)) {
            return null;
        }

        if ($session['fetched_at'] < now()->subMinutes(30)->getTimestamp()) {
            session()->forget($this->sessionKey());

            return null;
        }

        return $session;
    }

    private function sessionKey(): string
    {
        $device = $this->currentDevice();
        $deviceId = $device instanceof GowaDevice ? $device->id : '';
        $userId = (string) (auth()->id() ?? '');

        return 'gowa-contact-sync:'.static::class.':'.$deviceId.':'.$userId;
    }

    /**
     * @return list<GowaContactSyncRow>
     */
    private function rowsForActiveTab(): array
    {
        $statuses = match ($this->contactTab) {
            'synced' => [GowaContactSyncStatus::Existing],
            'review' => [
                GowaContactSyncStatus::Conflict,
                GowaContactSyncStatus::Archived,
                GowaContactSyncStatus::Invalid,
            ],
            default => [GowaContactSyncStatus::New],
        };

        return array_values(array_filter(
            $this->previewRows(),
            static fn (GowaContactSyncRow $row): bool => in_array($row->status, $statuses, true),
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function decoratedRows(?string $search = null): array
    {
        $rows = $this->rowsForActiveTab();
        $needle = mb_strtolower(trim((string) $search));

        if ($needle !== '') {
            $rows = array_values(array_filter(
                $rows,
                static function (GowaContactSyncRow $row) use ($needle): bool {
                    $haystack = implode(' ', [
                        $row->name,
                        $row->phone ?? '',
                        $row->existingLabel ?? '',
                        implode(' ', $row->aliases),
                    ]);

                    return str_contains(mb_strtolower($haystack), $needle);
                },
            ));
        }

        return array_map(
            static fn (GowaContactSyncRow $row): array => [
                'key' => $row->key,
                'name' => $row->name,
                'phone' => $row->phone,
                'status' => $row->status->value,
                'source_count' => $row->sourceCount,
                'alias_tooltip' => count($row->aliases) > 1 ? implode(', ', $row->aliases) : '',
                'existing_label' => $row->existingLabel,
                'existing_url' => $row->existingUrl,
            ],
            $rows,
        );
    }

    private function countLabel(int $count): ?string
    {
        return $count > 0 ? (string) $count : null;
    }

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    private function paginateContactRows(int|string $page, int|string $recordsPerPage, ?string $search = null): LengthAwarePaginator
    {
        $rows = $this->decoratedRows($search);
        $total = count($rows);
        $perPage = $recordsPerPage === 'all'
            ? max(1, $total)
            : max(1, (int) $recordsPerPage);
        $currentPage = max(1, (int) $page);

        return new LengthAwarePaginator(
            array_slice($rows, ($currentPage - 1) * $perPage, $perPage),
            $total,
            $perPage,
            $currentPage,
        );
    }

    protected function contactSyncStore(): ?GowaContactSyncStore
    {
        $storeClass = static::scopeConfig()?->contactSyncStore;

        if ($storeClass === null) {
            return null;
        }

        $store = app($storeClass);

        return $store instanceof GowaContactSyncStore ? $store : null;
    }

    protected function canViewContactSync(): bool
    {
        $gate = static::scopeConfig()?->canViewContactSync;

        return $gate === null || (bool) $gate();
    }

    protected function canImportContacts(): bool
    {
        $gate = static::scopeConfig()?->canImportContacts;

        return $gate === null || (bool) $gate();
    }
}
