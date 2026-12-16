<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('layouts.partials.head', ['title' => 'Connexion'])
</head>
<body class="ac-body" x-data>
<div class="ac-auth">

    <aside class="ac-auth-brand">
        <span class="ac-blob ac-blob--1"></span>
        <span class="ac-blob ac-blob--2"></span>
        <span class="ac-blob ac-blob--3"></span>

        <div class="ac-auth-brand-inner">
            <div class="ac-logo ac-rise" style="--i:0">
                <span class="ac-logo-mark"><iconify-icon icon="lucide:leaf"></iconify-icon></span>
                <span>AgriCycle 360<small>Gestion agricole circulaire</small></span>
            </div>

            <h1 class="ac-rise" style="--i:1">Transformez vos ressources agricoles en nouvelles opportunités.</h1>
            <p class="lead ac-rise" style="--i:2">Suivez vos parcelles, valorisez vos déchets en compost traçable et gardez le contrôle de votre exploitation.</p>

            <div class="ac-feature ac-rise" style="--i:3">
                <iconify-icon icon="lucide:recycle"></iconify-icon>
                <div><strong>Compostage intelligent</strong><span>Maturation suivie, validation par le responsable.</span></div>
            </div>
            <div class="ac-feature ac-rise" style="--i:4">
                <iconify-icon icon="lucide:shield-check"></iconify-icon>
                <div><strong>Données isolées</strong><span>Chaque exploitation ne voit que ses propres informations.</span></div>
            </div>
            <div class="ac-feature ac-rise" style="--i:5">
                <iconify-icon icon="lucide:repeat"></iconify-icon>
                <div><strong>Rotation des cultures</strong><span>Des règles claires avant chaque nouvelle campagne.</span></div>
            </div>
        </div>
    </aside>

    <main class="ac-auth-form">
        <button type="button" class="ac-icon-btn ac-auth-theme" @click="$store.theme.toggle()" aria-label="Changer de thème">
            <iconify-icon class="ac-theme-icon" icon="lucide:moon" x-show="!$store.theme.dark"></iconify-icon>
            <iconify-icon class="ac-theme-icon" icon="lucide:sun" x-show="$store.theme.dark" x-cloak></iconify-icon>
        </button>

        <div class="ac-auth-card">
            <div class="ac-logo ac-auth-mobile-logo">
                <span class="ac-logo-mark"><iconify-icon icon="lucide:leaf"></iconify-icon></span>
                <span>AgriCycle 360</span>
            </div>
            {{ $slot }}
        </div>
    </main>
</div>
</body>
</html>