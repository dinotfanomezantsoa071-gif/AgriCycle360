<x-app-layout>
    <x-slot name="header">
        <div class="ac-page-title">
            <h1>Nouvelle campagne</h1>
            <p><a href="{{ route('campaigns.index', $farm) }}" class="ac-link">Campagnes</a> / Création</p>
        </div>
    </x-slot>

    @include('campaigns._form', ['farm' => $farm, 'units' => $units, 'families' => $families, 'bare' => false])
</x-app-layout>