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