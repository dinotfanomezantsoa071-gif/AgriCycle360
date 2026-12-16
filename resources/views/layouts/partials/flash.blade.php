@if (session('success'))
    <div class="ac-flash ac-flash--success" x-data="{ show: true }" x-init="setTimeout(() => show = false, 8000)" x-show="show" x-transition.opacity>
        <iconify-icon icon="lucide:circle-check"></iconify-icon>
        <span>{{ session('success') }}</span>
    </div>
@endif

@if (session('warnings'))
    <div class="ac-flash ac-flash--warn">
        <iconify-icon icon="lucide:triangle-alert"></iconify-icon>
        <div>
            Campagne créée, mais une règle de rotation est enfreinte :
            <ul>
                @foreach ((array) session('warnings') as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
    </div>
@endif

@if (session('error'))
    <div class="ac-flash ac-flash--error">
        <iconify-icon icon="lucide:circle-alert"></iconify-icon>
        <span>{{ session('error') }}</span>
    </div>
@endif

@if ($errors->any())
    <div class="ac-flash ac-flash--error">
        <iconify-icon icon="lucide:circle-alert"></iconify-icon>
        <div>
            Veuillez corriger les points suivants :
            <ul>
                @foreach (array_unique($errors->all()) as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    </div>
@endif