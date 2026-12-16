<x-app-layout>
    <x-slot name="header">
        <div class="ac-page-title">
            <h1>Mes exploitations</h1>
            <p>Choisissez l'exploitation sur laquelle travailler</p>
        </div>
    </x-slot>

    <div class="ac-farm-grid">
        @forelse ($farms as $farm)
            <a href="{{ route('farms.dashboard', $farm) }}" class="ac-card ac-card--hover ac-farm-card ac-rise" style="--i:{{ $loop->index }}">
                <span class="ac-chip-icon tone-success" style="width:56px;height:56px;font-size:28px">
                    <iconify-icon icon="lucide:tractor"></iconify-icon>
                </span>
                <div>
                    <h3>{{ $farm->name }}</h3>
                    <p><iconify-icon icon="lucide:map-pin"></iconify-icon> {{ $farm->location }}</p>
                    <span class="ac-badge tone-info" style="margin-top:8px">
                        {{ \App\Enums\FarmRole::from($farm->pivot->role)->label() }}
                    </span>
                </div>
                <iconify-icon class="ac-go" icon="lucide:arrow-right"></iconify-icon>
            </a>
        @empty
            <div class="ac-card ac-card-pad ac-empty" style="grid-column:1/-1">
                <iconify-icon icon="lucide:warehouse"></iconify-icon>
                Vous n'appartenez à aucune exploitation active.
            </div>
        @endforelse
    </div>
</x-app-layout>