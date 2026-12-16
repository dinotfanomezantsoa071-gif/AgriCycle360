@php
    $meId = auth()->id();
    $openInvite = old('email') !== null; // le modal se rouvre après une erreur de validation
    $invited = session('invited');
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ac-page-title">
            <h1>Équipe</h1>
            <p>{{ $farm->name }} · membres, rôles et accès</p>
        </div>
    </x-slot>

    <div class="ac-stack">

        {{-- ===== Mot de passe temporaire : affiché une seule fois ===== --}}
        @if ($invited)
            <section class="ac-card ac-card-pad ac-rise" style="--i:0"
                     x-data="{ copied: false, copy() { navigator.clipboard.writeText(@js($invited['password'])).then(() => { this.copied = true; }).catch(() => {}); } }">
                <div class="ac-card-head">
                    <div>
                        <h3 class="ac-card-title">Compte créé pour {{ $invited['name'] }}</h3>
                        <p class="ac-card-sub">{{ $invited['email'] }} · {{ $invited['role'] }}</p>
                    </div>
                    <span class="ac-chip-icon tone-success"><iconify-icon icon="lucide:key-round"></iconify-icon></span>
                </div>

                <span class="tm-pass">{{ $invited['password'] }}</span>
                <button type="button" class="ac-btn ac-btn--ghost ac-btn--sm" style="margin-left:10px" @click="copy()">
                    <iconify-icon :icon="copied ? 'lucide:check' : 'lucide:copy'"></iconify-icon>
                    <span x-text="copied ? 'Copié' : 'Copier'"></span>
                </button>

                <div class="nx-viol is-warn">
                    <iconify-icon icon="lucide:triangle-alert"></iconify-icon>
                    <div>
                        <strong>Ce mot de passe ne sera plus affiché</strong>
                        <span>Transmettez-le à la personne par un canal sûr. Elle doit le remplacer dans « Mon profil », onglet Sécurité.</span>
                    </div>
                </div>
            </section>
        @endif

        {{-- ===== Indicateurs ===== --}}
        <section class="nx-ledger ac-rise" style="--i:1">
            <div class="nx-cell"><small>Membres actifs</small><strong>{{ $counts['active'] }}</strong></div>
            <div class="nx-cell"><small>Responsables</small><strong>{{ $counts['managers'] }}</strong></div>
            <div class="nx-cell"><small>Agents</small><strong>{{ $counts['agents'] }}</strong></div>
            <div class="nx-cell"><small>Désactivés</small><strong>{{ $counts['inactive'] }}</strong></div>
        </section>

        {{-- ===== Filtres et action ===== --}}
        <section class="ac-card ac-card-pad ac-rise" style="--i:2">
            <div class="ac-toolbar">
                <div class="ac-filters">
                    <a href="{{ route('team.index', $farm) }}" class="ac-filter {{ $status ? '' : 'is-active' }}">Tous <b>{{ $counts['all'] }}</b></a>
                    <a href="{{ route('team.index', ['farm' => $farm, 'status' => 'active']) }}" class="ac-filter {{ $status === 'active' ? 'is-active' : '' }}">
                        <iconify-icon icon="lucide:circle-check"></iconify-icon>Actifs <b>{{ $counts['active'] }}</b>
                    </a>
                    <a href="{{ route('team.index', ['farm' => $farm, 'status' => 'inactive']) }}" class="ac-filter {{ $status === 'inactive' ? 'is-active' : '' }}">
                        <iconify-icon icon="lucide:user-x"></iconify-icon>Désactivés <b>{{ $counts['inactive'] }}</b>
                    </a>
                </div>

                <button type="button" class="ac-btn ac-btn--primary" @click="$dispatch('open-dialog', 'team-invite')">
                    <iconify-icon icon="lucide:user-plus"></iconify-icon> Inviter un membre
                </button>
            </div>
        </section>

        {{-- ===== Liste des membres ===== --}}
        <section class="ac-card ac-card-pad ac-rise" style="--i:3">
            @if ($members->isEmpty())
                <div class="ac-empty"><iconify-icon icon="lucide:users"></iconify-icon>Aucun membre ne correspond à ce filtre.</div>
            @else
                <div class="ac-table-wrap">
                    <table class="ac-table">
                        <thead><tr><th>Membre</th><th>Rôle</th><th>État</th><th>Depuis</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($members as $m)
                            @php
                                $pivot = $m->pivot;
                                $isMe = $m->id === $meId;
                                $active = $pivot->status === 'active';
                                $isManager = $pivot->role === 'manager';
                            @endphp
                            <tr style="{{ $active ? '' : 'opacity:.6' }}">
                                <td>
                                    <div class="ac-cell">
                                        <span class="tm-av">{{ mb_strtoupper(mb_substr($m->name, 0, 1)) }}</span>
                                        <div>
                                            <strong>{{ $m->name }} @if ($isMe)<span class="ac-badge tone-info" style="margin-left:6px">Vous</span>@endif</strong>
                                            <small>{{ $m->email }}</small>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="ac-badge tone-{{ $isManager ? 'success' : 'info' }}">
                                        <iconify-icon icon="{{ $isManager ? 'lucide:shield-check' : 'lucide:hard-hat' }}"></iconify-icon>{{ \App\Enums\FarmRole::from($pivot->role)->label() }}
                                    </span>
                                </td>
                                <td>
                                    @if ($active)
                                        <span class="ac-badge tone-success"><iconify-icon icon="lucide:circle-check"></iconify-icon>Actif</span>
                                    @else
                                        <span class="ac-badge tone-muted"><iconify-icon icon="lucide:user-x"></iconify-icon>Désactivé</span>
                                    @endif
                                    @if ($m->status !== 'active')
                                        <span class="ac-badge tone-warn" style="margin-top:4px">Compte désactivé</span>
                                    @endif
                                </td>
                                <td style="white-space:nowrap">{{ $pivot->joined_at ? \Carbon\Carbon::parse($pivot->joined_at)->format('d/m/Y') : '—' }}</td>
                                <td style="text-align:right;white-space:nowrap">
                                    @if ($isMe)
                                        <span class="ac-muted" style="font-size:.78rem">Votre propre compte</span>
                                    @else
                                        <button type="button" class="ac-btn ac-btn--ghost ac-btn--sm"
                                                @click="$dispatch('open-team-role', { id: {{ $m->id }}, name: @js($m->name), role: @js($pivot->role) })">
                                            <iconify-icon icon="lucide:user-cog"></iconify-icon> Rôle
                                        </button>
                                        <button type="button" class="ac-btn ac-btn--ghost ac-btn--sm"
                                                @click="$dispatch('open-team-status', { id: {{ $m->id }}, name: @js($m->name), target: @js($active ? 'inactive' : 'active') })">
                                            <iconify-icon icon="{{ $active ? 'lucide:user-x' : 'lucide:user-check' }}"></iconify-icon> {{ $active ? 'Désactiver' : 'Réactiver' }}
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>

    {{-- ===== Modal : inviter un membre ===== --}}
    <x-dialog name="team-invite" title="Inviter un membre" subtitle="Ajoutez une personne à {{ $farm->name }}."
              icon="lucide:user-plus" size="md" :open="$openInvite">
        <form method="POST" action="{{ route('team.invite', $farm) }}" class="ac-form"
              x-data="{ role: @js(old('role', 'agent')), sending: false }" @submit="sending = true">
            @csrf
            @include('layouts.partials.form-errors')

            <div>
                <label class="ac-label" for="invite_email">Adresse e-mail</label>
                <div class="ac-input-wrap">
                    <iconify-icon icon="lucide:mail"></iconify-icon>
                    <input id="invite_email" name="email" type="email" class="ac-input" value="{{ old('email') }}" maxlength="180" placeholder="prenom@exemple.mg" required>
                </div>
                <p class="ac-hint">Si cette adresse a déjà un compte, la personne est simplement ajoutée.</p>
            </div>

            <div>
                <label class="ac-label" for="invite_name">Nom complet (nouveau compte)</label>
                <input id="invite_name" name="name" type="text" class="ac-input ac-input--plain" value="{{ old('name') }}" maxlength="120" placeholder="Obligatoire si l'adresse est inconnue">
            </div>

            <div>
                <label class="ac-label">Rôle</label>
                <div class="pf-seg">
                    <button type="button" :class="{ 'is-on': role === 'agent' }" @click="role = 'agent'"><iconify-icon icon="lucide:hard-hat"></iconify-icon> Agent</button>
                    <button type="button" :class="{ 'is-on': role === 'manager' }" @click="role = 'manager'"><iconify-icon icon="lucide:shield-check"></iconify-icon> Responsable</button>
                </div>
                <input type="hidden" name="role" :value="role">
                <p class="ac-hint" x-show="role === 'agent'">Enregistre les opérations du quotidien : lots, contrôles, activités, récoltes et mouvements de stock. Ne voit pas les finances.</p>
                <p class="ac-hint" x-show="role === 'manager'" x-cloak>Valide les lots, crée les campagnes, gère les finances et l'équipe. À réserver aux personnes de confiance.</p>
            </div>

            <div class="md-foot">
                <button type="button" class="ac-btn ac-btn--ghost" @click="$dispatch('close-dialog', 'team-invite')">Annuler</button>
                <button type="submit" class="ac-btn ac-btn--primary" :disabled="sending"><iconify-icon icon="lucide:user-plus"></iconify-icon> Inviter</button>
            </div>
        </form>
    </x-dialog>

    {{-- ===== Modal : changer le rôle ===== --}}
    <x-dialog name="team-role" title="Changer le rôle" subtitle="Le nouveau rôle s'applique tout de suite."
              icon="lucide:user-cog" size="md">
        <div x-data="{ id: null, name: '', cur: 'agent', role: 'agent', sending: false }"
             x-on:open-team-role.window="id = $event.detail.id; name = $event.detail.name; cur = $event.detail.role; role = $event.detail.role; sending = false; $dispatch('open-dialog', 'team-role')">
            <form method="POST" class="ac-form" :action="id ? @js(url('/farms/' . $farm->id . '/team')) + '/' + id + '/role' : '#'" @submit="sending = true">
                @csrf

                <div class="nx-viol" style="margin-top:0">
                    <iconify-icon icon="lucide:user-round"></iconify-icon>
                    <div><strong x-text="name"></strong><span>Choisissez son nouveau rôle dans cette exploitation.</span></div>
                </div>

                <div>
                    <div class="pf-seg">
                        <button type="button" :class="{ 'is-on': role === 'agent' }" @click="role = 'agent'"><iconify-icon icon="lucide:hard-hat"></iconify-icon> Agent</button>
                        <button type="button" :class="{ 'is-on': role === 'manager' }" @click="role = 'manager'"><iconify-icon icon="lucide:shield-check"></iconify-icon> Responsable</button>
                    </div>
                    <input type="hidden" name="role" :value="role">
                    <p class="ac-hint" x-show="role === 'agent'">Enregistre les opérations du quotidien. Ne valide pas les lots, ne voit pas les finances.</p>
                    <p class="ac-hint" x-show="role === 'manager'" x-cloak>Valide les lots, gère les campagnes, les finances et l'équipe.</p>
                </div>

                <div class="md-foot">
                    <button type="button" class="ac-btn ac-btn--ghost" @click="$dispatch('close-dialog', 'team-role')">Retour</button>
                    <button type="submit" class="ac-btn ac-btn--primary" :disabled="sending || role === cur"><iconify-icon icon="lucide:check"></iconify-icon> Enregistrer</button>
                </div>
            </form>
        </div>
    </x-dialog>

    {{-- ===== Modal : désactiver ou réactiver ===== --}}
    <x-dialog name="team-status" title="Accès à l'exploitation" subtitle="Son historique est toujours conservé."
              icon="lucide:user-x" size="md">
        <div x-data="{ id: null, name: '', target: 'inactive', sending: false }"
             x-on:open-team-status.window="id = $event.detail.id; name = $event.detail.name; target = $event.detail.target; sending = false; $dispatch('open-dialog', 'team-status')">
            <form method="POST" class="ac-form" :action="id ? @js(url('/farms/' . $farm->id . '/team')) + '/' + id + '/status' : '#'" @submit="sending = true">
                @csrf
                <input type="hidden" name="status" :value="target">

                <div class="nx-viol" :class="target === 'inactive' ? 'is-warn' : 'is-ok'" style="margin-top:0">
                    <iconify-icon :icon="target === 'inactive' ? 'lucide:user-x' : 'lucide:user-check'"></iconify-icon>
                    <div>
                        <strong x-text="target === 'inactive' ? 'Désactiver ' + name : 'Réactiver ' + name"></strong>
                        <span x-show="target === 'inactive'">Cette personne perd immédiatement l'accès à cette exploitation. Ses lots, validations et saisies restent dans l'historique.</span>
                        <span x-show="target === 'active'" x-cloak>Cette personne retrouve l'accès à cette exploitation avec son rôle actuel.</span>
                    </div>
                </div>

                <div class="md-foot">
                    <button type="button" class="ac-btn ac-btn--ghost" @click="$dispatch('close-dialog', 'team-status')">Retour</button>
                    <button type="submit" class="ac-btn" :class="target === 'inactive' ? 'ac-btn--danger' : 'ac-btn--primary'" :disabled="sending">
                        <iconify-icon :icon="target === 'inactive' ? 'lucide:user-x' : 'lucide:user-check'"></iconify-icon>
                        <span x-text="target === 'inactive' ? 'Désactiver' : 'Réactiver'"></span>
                    </button>
                </div>
            </form>
        </div>
    </x-dialog>
</x-app-layout>