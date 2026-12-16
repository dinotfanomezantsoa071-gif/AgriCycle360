@php
    $user = $user ?? auth()->user();
    $memberships = $user->farms()->wherePivot('status', 'active')->orderBy('farms.name')->get();
    $unread = $user->unreadNotifications()->count();
    $initial = mb_strtoupper(mb_substr($user->name, 0, 1));
    $startTab = ($errors->updatePassword->any() || session('status') === 'password-updated') ? 'security'
        : ($errors->userDeletion->any() ? 'account' : 'info');
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ac-page-title">
            <h1>Mon profil</h1>
            <p>Compte, sécurité et préférences</p>
        </div>
    </x-slot>

    <div x-data="profilePage(@js(['tab' => $startTab, 'modal' => $errors->userDeletion->any()]))">

        @if (session('status') === 'profile-updated')
            <div class="ac-flash ac-flash--success"><iconify-icon icon="lucide:circle-check"></iconify-icon><span>Profil mis à jour.</span></div>
        @endif

        {{-- ===== En-tête ===== --}}
        <section class="pf-head ac-rise" style="--i:0">
            <div class="pf-avatar">{{ $initial }}</div>
            <div>
                <h2 class="pf-name">{{ $user->name }}</h2>
                <div class="pf-meta">
                    <span><iconify-icon icon="lucide:mail"></iconify-icon>{{ $user->email }}</span>
                    <span><iconify-icon icon="lucide:calendar"></iconify-icon>Membre depuis {{ $user->created_at->translatedFormat('F Y') }}</span>
                    @if ($user->isPlatformAdmin())
                        <span class="ac-badge tone-warn"><iconify-icon icon="lucide:shield-check"></iconify-icon>Administrateur de la plateforme</span>
                    @endif
                </div>
            </div>
            <div class="pf-stats">
                <div class="pf-stat"><b>{{ $memberships->count() }}</b><small>Exploitations</small></div>
                <div class="pf-stat"><b>{{ $unread }}</b><small>Non lues</small></div>
            </div>
        </section>

        <div class="pf-layout">

            {{-- ===== Colonne principale ===== --}}
            <div class="ac-rise" style="--i:1">
                <div class="pf-tabs" role="tablist">
                    <button type="button" class="pf-tab" :class="{ 'is-active': tab === 'info' }" @click="tab = 'info'">
                        <iconify-icon icon="lucide:user-round"></iconify-icon> Informations
                    </button>
                    <button type="button" class="pf-tab" :class="{ 'is-active': tab === 'security' }" @click="tab = 'security'">
                        <iconify-icon icon="lucide:shield-check"></iconify-icon> Sécurité
                    </button>
                    <button type="button" class="pf-tab" :class="{ 'is-active': tab === 'account' }" @click="tab = 'account'">
                        <iconify-icon icon="lucide:settings-2"></iconify-icon> Compte
                    </button>
                </div>

                {{-- Informations --}}
                <section class="ac-card ac-card-pad" x-show="tab === 'info'" x-cloak>
                    <div class="ac-card-head">
                        <div>
                            <h3 class="ac-card-title">Informations personnelles</h3>
                            <p class="ac-card-sub">Votre nom apparaît sur les lots, validations et activités que vous enregistrez.</p>
                        </div>
                        <span class="ac-chip-icon tone-success"><iconify-icon icon="lucide:id-card"></iconify-icon></span>
                    </div>

                    <form method="POST" action="{{ route('profile.update') }}" class="ac-form">
                        @csrf
                        @method('PATCH')
                        <div class="ac-form-grid ac-form-grid--2">
                            <div>
                                <label for="name" class="ac-label">Nom complet</label>
                                <div class="ac-input-wrap">
                                    <iconify-icon icon="lucide:user-round"></iconify-icon>
                                    <input id="name" name="name" type="text" class="ac-input" value="{{ old('name', $user->name) }}" maxlength="120" required autocomplete="name">
                                </div>
                                @error('name') <p class="ac-error">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="email" class="ac-label">Adresse e-mail</label>
                                <div class="ac-input-wrap">
                                    <iconify-icon icon="lucide:mail"></iconify-icon>
                                    <input id="email" name="email" type="email" class="ac-input" value="{{ old('email', $user->email) }}" maxlength="180" required autocomplete="username">
                                </div>
                                @error('email') <p class="ac-error">{{ $message }}</p> @enderror
                            </div>
                        </div>
                        <div style="display:flex;justify-content:flex-end">
                            <button type="submit" class="ac-btn ac-btn--primary"><iconify-icon icon="lucide:save"></iconify-icon> Enregistrer</button>
                        </div>
                    </form>
                </section>

                {{-- Sécurité --}}
                <section class="ac-card ac-card-pad" x-show="tab === 'security'" x-cloak>
                    <div class="ac-card-head">
                        <div>
                            <h3 class="ac-card-title">Mot de passe</h3>
                            <p class="ac-card-sub">Utilisez un mot de passe long et unique, que vous n'employez nulle part ailleurs.</p>
                        </div>
                        <span class="ac-chip-icon tone-success"><iconify-icon icon="lucide:key-round"></iconify-icon></span>
                    </div>

                    @if (session('status') === 'password-updated')
                        <div class="nx-viol is-ok" style="margin:0 0 18px">
                            <iconify-icon icon="lucide:circle-check"></iconify-icon>
                            <div><strong>Mot de passe modifié</strong><span>Votre nouveau mot de passe est actif.</span></div>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('password.update') }}" class="ac-form">
                        @csrf
                        @method('PUT')

                        <div>
                            <label for="current_password" class="ac-label">Mot de passe actuel</label>
                            <div class="ac-input-wrap">
                                <iconify-icon icon="lucide:lock"></iconify-icon>
                                <input id="current_password" name="current_password" class="ac-input" :type="cur ? 'text' : 'password'" autocomplete="current-password">
                                <button type="button" class="ac-eye" @click="cur = !cur" aria-label="Afficher le mot de passe">
                                    <iconify-icon :icon="cur ? 'lucide:eye-off' : 'lucide:eye'"></iconify-icon>
                                </button>
                            </div>
                            @if ($errors->updatePassword->has('current_password'))
                                <p class="ac-error">{{ $errors->updatePassword->first('current_password') }}</p>
                            @endif
                        </div>

                        <div class="ac-form-grid ac-form-grid--2">
                            <div>
                                <label for="password" class="ac-label">Nouveau mot de passe</label>
                                <div class="ac-input-wrap">
                                    <iconify-icon icon="lucide:lock-keyhole"></iconify-icon>
                                    <input id="password" name="password" class="ac-input" x-model="pw" :type="nw ? 'text' : 'password'" autocomplete="new-password">
                                    <button type="button" class="ac-eye" @click="nw = !nw" aria-label="Afficher le mot de passe">
                                        <iconify-icon :icon="nw ? 'lucide:eye-off' : 'lucide:eye'"></iconify-icon>
                                    </button>
                                </div>
                                <div class="pf-meter" x-show="pw.length" x-cloak>
                                    <template x-for="i in 4" :key="i">
                                        <i :class="{ 'on': score > 1 && score >= i, 'weak': score === 1 && i === 1 }"></i>
                                    </template>
                                </div>
                                <p class="ac-hint" x-show="pw.length" x-cloak>Robustesse : <strong x-text="label"></strong></p>
                                @if ($errors->updatePassword->has('password'))
                                    <p class="ac-error">{{ $errors->updatePassword->first('password') }}</p>
                                @endif
                            </div>
                            <div>
                                <label for="password_confirmation" class="ac-label">Confirmation</label>
                                <div class="ac-input-wrap">
                                    <iconify-icon icon="lucide:check-check"></iconify-icon>
                                    <input id="password_confirmation" name="password_confirmation" class="ac-input" x-model="pc" :type="nw ? 'text' : 'password'" autocomplete="new-password">
                                </div>
                                <p class="ac-error" x-show="pc.length && pc !== pw" x-cloak>Les deux mots de passe ne correspondent pas.</p>
                            </div>
                        </div>

                        <div style="display:flex;justify-content:flex-end">
                            <button type="submit" class="ac-btn ac-btn--primary"><iconify-icon icon="lucide:save"></iconify-icon> Mettre à jour</button>
                        </div>
                    </form>
                </section>

                {{-- Compte --}}
                <section class="ac-card ac-card-pad pf-zone" x-show="tab === 'account'" x-cloak>
                    <div class="ac-card-head">
                        <div>
                            <h3 class="ac-card-title">Désactiver mon compte</h3>
                            <p class="ac-card-sub">Vous ne pourrez plus vous connecter, et vos jetons d'API seront révoqués.</p>
                        </div>
                        <span class="ac-chip-icon tone-warn"><iconify-icon icon="lucide:power"></iconify-icon></span>
                    </div>

                    <div class="nx-row" style="border-top:0;padding-top:0">
                        <iconify-icon icon="lucide:history" style="font-size:20px"></iconify-icon>
                        <div><strong>L'historique est conservé</strong><small>Vos lots, validations, mouvements et le journal d'audit restent intacts : aucune donnée de l'exploitation n'est supprimée.</small></div>
                    </div>
                    <div class="nx-row">
                        <iconify-icon icon="lucide:user-cog" style="font-size:20px"></iconify-icon>
                        <div><strong>Réactivation</strong><small>Seul un administrateur de la plateforme peut rouvrir un compte désactivé.</small></div>
                    </div>

                    <div style="margin-top:18px">
                        <button type="button" class="ac-btn ac-btn--danger" @click="modal = true">
                            <iconify-icon icon="lucide:power"></iconify-icon> Désactiver mon compte
                        </button>
                    </div>
                </section>
            </div>

            {{-- ===== Colonne latérale ===== --}}
            <div class="ac-stack">
                <section class="ac-card ac-card-pad ac-rise" style="--i:2">
                    <div class="ac-card-head" style="margin-bottom:6px">
                        <h3 class="ac-card-title">Mes exploitations</h3>
                        <span class="ac-badge tone-info">{{ $memberships->count() }}</span>
                    </div>
                    @forelse ($memberships as $farm)
                        <a href="{{ route('farms.dashboard', $farm) }}" class="pf-farm">
                            <span class="ac-chip-icon tone-success" style="width:40px;height:40px;font-size:20px;border-radius:10px"><iconify-icon icon="lucide:tractor"></iconify-icon></span>
                            <div>
                                <strong>{{ $farm->name }}</strong>
                                <small>{{ \App\Enums\FarmRole::from($farm->pivot->role)->label() }} · {{ $farm->location }}</small>
                            </div>
                            <iconify-icon class="go" icon="lucide:arrow-right"></iconify-icon>
                        </a>
                    @empty
                        <div class="ac-empty"><iconify-icon icon="lucide:warehouse"></iconify-icon>Aucune exploitation active.</div>
                    @endforelse
                </section>

                <section class="ac-card ac-card-pad ac-rise" style="--i:3">
                    <div class="ac-card-head" style="margin-bottom:12px">
                        <h3 class="ac-card-title">Apparence</h3>
                        <span class="ac-chip-icon tone-info" style="width:40px;height:40px;font-size:20px"><iconify-icon icon="lucide:palette"></iconify-icon></span>
                    </div>
                    <div class="pf-seg">
                        <button type="button" :class="{ 'is-on': !$store.theme.dark }" @click="$store.theme.dark && $store.theme.toggle()">
                            <iconify-icon icon="lucide:sun"></iconify-icon> Clair
                        </button>
                        <button type="button" :class="{ 'is-on': $store.theme.dark }" @click="!$store.theme.dark && $store.theme.toggle()">
                            <iconify-icon icon="lucide:moon"></iconify-icon> Sombre
                        </button>
                    </div>
                    <p class="ac-hint">Le choix est mémorisé sur cet appareil. Raccourci de navigation : <strong>Ctrl K</strong>.</p>
                </section>
            </div>
        </div>

        {{-- ===== Confirmation de désactivation ===== --}}
        <div class="pf-modal-wrap" x-show="modal" x-cloak @click.self="modal = false" @keydown.escape.window="modal = false">
            <form method="POST" action="{{ route('profile.destroy') }}" class="pf-modal ac-form">
                @csrf
                @method('DELETE')
                <div>
                    <h3 class="ac-card-title">Confirmer la désactivation</h3>
                    <p class="ac-card-sub" style="margin-top:6px">Saisissez votre mot de passe pour confirmer. Vous serez déconnecté immédiatement.</p>
                </div>
                <div>
                    <label for="del_password" class="ac-label">Mot de passe</label>
                    <div class="ac-input-wrap">
                        <iconify-icon icon="lucide:lock"></iconify-icon>
                        <input id="del_password" name="password" type="password" class="ac-input" autocomplete="current-password" required>
                    </div>
                    @if ($errors->userDeletion->has('password'))
                        <p class="ac-error">{{ $errors->userDeletion->first('password') }}</p>
                    @endif
                </div>
                <div style="display:flex;gap:10px;justify-content:flex-end">
                    <button type="button" class="ac-btn ac-btn--ghost" @click="modal = false">Annuler</button>
                    <button type="submit" class="ac-btn ac-btn--danger"><iconify-icon icon="lucide:power"></iconify-icon> Désactiver</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('alpine:init', function () {
            Alpine.data('profilePage', function (state) {
                return {
                    tab: state.tab, modal: state.modal,
                    cur: false, nw: false, pw: '', pc: '',
                    get score() {
                        var p = this.pw, s = 0;
                        if (!p.length) return 0;
                        if (p.length >= 8) s++;
                        if (/[a-z]/.test(p) && /[A-Z]/.test(p)) s++;
                        if (/\d/.test(p)) s++;
                        if ((/[^A-Za-z0-9]/.test(p) && p.length >= 10) || p.length >= 14) s++;
                        return Math.max(s, 1);
                    },
                    get label() { return ['', 'Faible', 'Moyenne', 'Bonne', 'Excellente'][this.score]; }
                };
            });
        });
    </script>
</x-app-layout>