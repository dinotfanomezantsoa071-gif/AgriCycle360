@php
    $currentFarm = request()->route('farm');
    $currentFarm = $currentFarm instanceof \App\Models\Farm ? $currentFarm : null;
    $authUser = auth()->user();
    $farmRole = $currentFarm ? $authUser->roleInFarm($currentFarm) : null;
    $isManager = $farmRole === \App\Enums\FarmRole::Manager;
    $unreadCount = $authUser->unreadNotifications()->count();
    $latestNotifications = $authUser->notifications()->latest()->limit(5)->get();

    // [libellé, icône, lien (null = pas encore construit), actif ?]
    $nav = $currentFarm ? [
        ['Tableau de bord', 'lucide:layout-dashboard', route('farms.dashboard', $currentFarm), request()->routeIs('farms.dashboard')],
        ['Lots de compost', 'lucide:recycle', route('compost.index', $currentFarm), request()->routeIs('compost.*')],
        ['Campagnes', 'lucide:sprout', route('campaigns.index', $currentFarm), request()->routeIs('campaigns.*')],
        ['Rotation des cultures', 'lucide:repeat', route('rotation.index', $currentFarm), request()->routeIs('rotation.*')],
                ['Activités', 'lucide:clipboard-list', route('activities.index', $currentFarm), request()->routeIs('activities.*')],
        ['Récoltes', 'lucide:wheat', route('harvests.index', $currentFarm), request()->routeIs('harvests.*')],
                ['Stocks', 'lucide:package', route('stocks.index', $currentFarm), request()->routeIs('stocks.*')],
        ['Machine Learning', 'lucide:brain-circuit', route('ml.index', $currentFarm), request()->routeIs('ml.*')],
                        ...($isManager ? [['Finances', 'lucide:wallet', route('finances.index', $currentFarm), request()->routeIs('finances.*')], ['Équipe', 'lucide:users', route('team.index', $currentFarm), request()->routeIs('team.*')]] : []),
        ['Mes exploitations', 'lucide:warehouse', route('farms.index'), false],
        ['Mon profil', 'lucide:user-round', route('profile.edit'), request()->routeIs('profile.*')],
    ] : [
        ['Mes exploitations', 'lucide:warehouse', route('farms.index'), request()->routeIs('farms.index')],
        ['Mon profil', 'lucide:user-round', route('profile.edit'), request()->routeIs('profile.*')],
    ];
    $paletteItems = collect($nav)->filter(fn ($i) => $i[2])
        ->map(fn ($i) => ['label' => $i[0], 'icon' => $i[1], 'url' => $i[2]])->values();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('layouts.partials.head', ['title' => $title ?? null])
</head>
<body class="ac-body">
<div x-data="{ pal: false, q: '', items: @js($paletteItems),
        get list() { return this.items.filter(i => i.label.toLowerCase().includes(this.q.toLowerCase())); } }"
     @keydown.window.ctrl.k.prevent="pal = true; q = ''; $nextTick(() => $refs.q.focus())"
     @keydown.escape.window="pal = false">

    {{-- Menu latéral : compact ou élargi --}}
    <nav class="nx-rail">
        <a href="{{ route('farms.index') }}" class="nx-brand" aria-label="AgriCycle 360">
            <span class="nx-mark"><iconify-icon icon="lucide:leaf"></iconify-icon></span>
            <span class="nx-brand-text">AgriCycle 360</span>
        </a>

        @foreach ($nav as [$label, $icon, $url, $active])
            @if ($loop->index === 2 && $currentFarm)<span class="nx-sep"></span>@endif
            @if ($url)
                <a href="{{ $url }}" class="nx-item {{ $active ? 'is-active' : '' }}" data-label="{{ $label }}" aria-label="{{ $label }}">
                    <iconify-icon icon="{{ $icon }}"></iconify-icon><span class="nx-label">{{ $label }}</span>
                </a>
            @else
                <span class="nx-item is-soon" data-label="{{ $label }} (bientôt)">
                    <iconify-icon icon="{{ $icon }}"></iconify-icon><span class="nx-label">{{ $label }}</span><em class="nx-soon">Bientôt</em>
                </span>
            @endif
        @endforeach

        <button type="button" class="nx-item nx-toggle" @click="$store.rail.toggle()"
                :data-label="$store.rail.wide ? 'Réduire le menu' : 'Agrandir le menu'" aria-label="Agrandir ou réduire le menu">
            <iconify-icon :icon="$store.rail.wide ? 'lucide:panel-left-close' : 'lucide:panel-left-open'"></iconify-icon>
            <span class="nx-label">Réduire le menu</span>
        </button>
    </nav>

    <div class="nx-main">
        <header class="nx-top">
            <div>{{ $header ?? '' }}</div>

            <div class="nx-top-right">
                <button type="button" class="nx-search" @click="pal = true; q = ''; $nextTick(() => $refs.q.focus())">
                    <iconify-icon icon="lucide:search"></iconify-icon><span>Aller à...</span><kbd>Ctrl K</kbd>
                </button>

                @if ($currentFarm)
                    <button type="button" class="ac-icon-btn" @click="$dispatch('open-dialog', 'calendar')" aria-label="Calendrier">
                        <iconify-icon icon="lucide:calendar-days"></iconify-icon>
                    </button>
                @endif

                <button type="button" class="ac-icon-btn" @click="$store.theme.toggle()" aria-label="Changer de thème">
                    <iconify-icon class="ac-theme-icon" icon="lucide:moon" x-show="!$store.theme.dark"></iconify-icon>
                    <iconify-icon class="ac-theme-icon" icon="lucide:sun" x-show="$store.theme.dark" x-cloak></iconify-icon>
                </button>

                <div class="ac-menu-wrap" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                    <button type="button" class="ac-icon-btn" @click="open = !open" aria-label="Notifications">
                        <iconify-icon icon="lucide:bell"></iconify-icon>
                        @if ($unreadCount > 0)<span class="ac-dot">{{ $unreadCount }}</span>@endif
                    </button>
                    <div class="ac-menu" x-show="open" x-cloak>
                        <p class="ac-menu-title">Notifications</p>
                        @forelse ($latestNotifications as $notification)
                            @php
                                $nUrl = isset($notification->data['batch_id'], $notification->data['farm_id'])
                                    ? route('compost.show', [$notification->data['farm_id'], $notification->data['batch_id']]) : '#';
                            @endphp
                            <a href="{{ $nUrl }}" class="ac-menu-item {{ $notification->read_at ? '' : 'ac-unread' }}">
                                <span>{{ $notification->data['message'] ?? 'Notification' }}<small>{{ $notification->created_at->diffForHumans() }}</small></span>
                            </a>
                        @empty
                            <div class="ac-empty"><iconify-icon icon="lucide:bell"></iconify-icon>Aucune notification</div>
                        @endforelse
                        @if ($unreadCount > 0)
                            <form method="POST" action="{{ route('notifications.read-all') }}">@csrf
                                <button type="submit" class="ac-menu-item"><iconify-icon icon="lucide:check-check"></iconify-icon> Tout marquer comme lu</button>
                            </form>
                        @endif
                    </div>
                </div>

                <div class="ac-menu-wrap" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                    <button type="button" class="ac-avatar" @click="open = !open" aria-label="Mon compte">{{ mb_strtoupper(mb_substr($authUser->name, 0, 1)) }}</button>
                    <div class="ac-menu" x-show="open" x-cloak style="min-width:240px">
                        <div class="ac-menu-item" style="cursor:default"><span>{{ $authUser->name }}<small>{{ $farmRole?->label() ?? $authUser->email }}</small></span></div>
                        <a href="{{ route('profile.edit') }}" class="ac-menu-item"><iconify-icon icon="lucide:user-round"></iconify-icon> Mon profil</a>
                        <form method="POST" action="{{ route('logout') }}">@csrf
                            <button type="submit" class="ac-menu-item"><iconify-icon icon="lucide:log-out"></iconify-icon> Se déconnecter</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="ac-content">
            @include('layouts.partials.flash')
            {{ $slot }}
        </main>
    </div>

    {{-- Palette de commandes (Ctrl + K) --}}
    <div class="nx-pal-wrap" x-show="pal" x-cloak @click.self="pal = false">
        <div class="nx-pal">
            <input type="text" x-ref="q" x-model="q" placeholder="Aller à une page..." @keydown.enter="list[0] && (window.location = list[0].url)">
            <template x-for="(item, i) in list" :key="item.url">
                <a :href="item.url" :class="{ 'is-first': i === 0 }"><iconify-icon :icon="item.icon"></iconify-icon><span x-text="item.label"></span></a>
            </template>
            <p x-show="list.length === 0" class="ac-empty">Aucun résultat</p>
        </div>
    </div>

    {{-- Calendrier de l'exploitation (modal) --}}
    @if ($currentFarm)
        <x-dialog name="calendar" title="Calendrier" subtitle="Campagnes et dates de maturation du compost"
                  icon="lucide:calendar-days" size="xl">
            @include('layouts.partials.calendar')
        </x-dialog>
    @endif
</div>
</body>
</html>