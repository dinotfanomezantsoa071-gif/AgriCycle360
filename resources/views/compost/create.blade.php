<x-app-layout>
    <x-slot name="header">
        <div class="ac-page-title">
            <h1>Nouveau lot de compost</h1>
            <p><a href="{{ route('compost.index', $farm) }}" class="ac-link">Lots de compost</a> / Création</p>
        </div>
    </x-slot>

    @include('compost._form', ['farm' => $farm, 'suggestedCode' => $suggestedCode, 'sources' => $sources, 'bare' => false])
</x-app-layout>