<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar title="Warteliste" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[
            ['label' => 'Medizinische Messgeräte', 'icon' => 'signal'],
            ['label' => 'Warteliste'],
        ]" />
    </x-slot>

    <x-ui-page-container width="contained" spacing="space-y-6">

        @if ($flash)
            <x-nx-callout :variant="$flashType === 'success' ? 'success' : 'danger'">{{ $flash }}</x-nx-callout>
        @endif

        <x-nx-card>
            <div class="p-4 space-y-4">
                <div class="text-sm font-medium text-[color:var(--nx-text)]">Test am Gerät starten</div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <x-nx-input-select label="Gerät" :options="$deviceOptions" nullable nullLabel="— Gerät wählen —" wire:model="deviceId" />
                    <x-nx-input-select label="Patient" :options="$patientOptions" nullable nullLabel="— Patient wählen —" wire:model="patientId" />
                </div>
                <div>
                    <x-nx-button variant="primary" wire:click="queue">An Gerät senden</x-nx-button>
                </div>
            </div>
        </x-nx-card>

        <div wire:poll.5s class="space-y-6">
            @forelse ($devices as $d)
                @php $orders = $open[$d->id] ?? collect(); @endphp
                <x-nx-card>
                    <div class="p-3 text-sm font-medium text-[color:var(--nx-text)]">{{ $d->name }} — {{ $orders->count() }} offen</div>
                    @if ($orders->count())
                        <div class="divide-y divide-[color:var(--nx-line)]">
                            @foreach ($orders as $i => $o)
                                <div class="px-4 py-3 flex items-center justify-between gap-4">
                                    <div class="min-w-0 text-sm">
                                        <span class="font-medium">{{ $o->patient_name ?? ('Patient #'.$o->patient_id) }}</span>
                                        <span class="font-mono text-xs text-[color:var(--nx-faint)] ml-1">Nr. {{ $o->patient_number }}</span>
                                        <div class="mt-1">
                                            @if ($o->status === 'delivered')
                                                <x-nx-badge variant="success" dot>liegt am Gerät · seit {{ $o->delivered_at?->format('H:i') }}</x-nx-badge>
                                            @elseif ($i === 0)
                                                <x-nx-badge variant="warning" dot>als Nächstes · wartet auf den Agent</x-nx-badge>
                                            @else
                                                <x-nx-badge variant="neutral">wartet</x-nx-badge>
                                            @endif
                                        </div>
                                    </div>
                                    <x-nx-button variant="ghost" size="sm" wire:click="cancel({{ $o->id }})" wire:confirm="Auftrag abbrechen?">Abbrechen</x-nx-button>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <x-nx-empty icon="heroicon-o-queue-list">Niemand auf der Warteliste.</x-nx-empty>
                    @endif
                </x-nx-card>
            @empty
                <x-nx-empty icon="heroicon-o-cpu-chip">Noch keine aktiven Geräte.</x-nx-empty>
            @endforelse

            @if ($closed->count())
                <x-nx-card>
                    <div class="p-3 text-sm font-medium text-[color:var(--nx-text)]">Zuletzt erledigt</div>
                    <div class="divide-y divide-[color:var(--nx-line)]">
                        @foreach ($closed as $o)
                            <div class="px-4 py-2 flex items-center justify-between gap-4 text-sm">
                                <div>
                                    {{ $o->device?->name ?? 'Gerät' }}
                                    <span class="font-mono text-xs text-[color:var(--nx-faint)] ml-1">Nr. {{ $o->patient_number }}</span>
                                </div>
                                @if ($o->status === 'completed')
                                    <x-nx-badge variant="success">Ergebnis da · {{ $o->completed_at?->format('d.m. H:i') }}</x-nx-badge>
                                @else
                                    <x-nx-badge variant="neutral">abgebrochen · {{ $o->cancelled_at?->format('d.m. H:i') }}</x-nx-badge>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </x-nx-card>
            @endif
        </div>
    </x-ui-page-container>
</x-ui-page>
