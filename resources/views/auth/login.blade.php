<x-guest-layout>
    <div class="ac-rise" style="--i:0">
    <span class="ac-chip-icon tone-success" style="margin-bottom:16px">
        <iconify-icon icon="lucide:log-in"></iconify-icon>
    </span>
    <h2 class="ac-auth-title">Bon retour</h2>
    <p class="ac-auth-sub">Connectez-vous pour piloter votre exploitation.</p>
</div>

        <x-auth-session-status class="mb-4" :status="session('status')" />

        <form method="POST" action="{{ route('login') }}" class="ac-form ac-rise" style="--i:1"
              x-data="{ email: '', password: '', show: false }">
            @csrf

            <div>
                <label for="email" class="ac-label">Adresse e-mail</label>
                <div class="ac-input-wrap">
                    <iconify-icon icon="lucide:mail"></iconify-icon>
                    <input id="email" name="email" type="email" class="ac-input" x-model="email"
                           required autofocus autocomplete="username" placeholder="vous@exploitation.mg">
                </div>
                @error('email') <p class="ac-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password" class="ac-label">Mot de passe</label>
                <div class="ac-input-wrap">
                    <iconify-icon icon="lucide:lock"></iconify-icon>
                    <input id="password" name="password" class="ac-input" x-model="password"
                           :type="show ? 'text' : 'password'" required autocomplete="current-password" placeholder="••••••••">
                    <button type="button" class="ac-eye" @click="show = !show" aria-label="Afficher le mot de passe">
                        <iconify-icon :icon="show ? 'lucide:eye-off' : 'lucide:eye'"></iconify-icon>
                    </button>
                </div>
                @error('password') <p class="ac-error">{{ $message }}</p> @enderror
            </div>

            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px">
                <label class="ac-check">
                    <input type="checkbox" name="remember"> Se souvenir de moi
                </label>
                @if (Route::has('password.request'))
                    <a class="ac-link" style="font-size:.85rem" href="{{ route('password.request') }}">Mot de passe oublié ?</a>
                @endif
            </div>

            <button type="submit" class="ac-btn ac-btn--primary ac-btn--block">
                Se connecter <iconify-icon icon="lucide:arrow-right"></iconify-icon>
            </button>

            @if (app()->environment('local'))
                <div class="ac-demo">
                    <p>Comptes de démonstration</p>
                    <button type="button" @click="email = 'dinot@agricycle.test'; password = 'password'">
                        <iconify-icon icon="lucide:badge-check"></iconify-icon> Dinot · responsable
                    </button>
                    <button type="button" @click="email = 'rina@agricycle.test'; password = 'password'">
                        <iconify-icon icon="lucide:user-round"></iconify-icon> Rina · agent
                    </button>
                    <button type="button" @click="email = 'admin@agricycle.test'; password = 'password'">
                        <iconify-icon icon="lucide:shield-check"></iconify-icon> Admin plateforme
                    </button>
                </div>
            @endif
        </form>
    </div>
</x-guest-layout>