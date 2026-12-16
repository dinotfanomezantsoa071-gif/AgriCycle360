<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title ?? 'Plateforme agricole' }} · AgriCycle 360</title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Crect width='24' height='24' rx='6' fill='%2312b76a'/%3E%3Cg transform='translate(4 4) scale(.67)' fill='none' stroke='white' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z'/%3E%3Cpath d='M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12'/%3E%3C/g%3E%3C/svg%3E">

{{-- Appliqué AVANT l'affichage : pas de flash blanc, pas de menu qui saute --}}
<script>
    (function () {
        try {
            var saved = localStorage.getItem('agricycle-theme');
            var dark = saved ? saved === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
            if (dark) document.documentElement.classList.add('dark');
            if (localStorage.getItem('agricycle-rail') === 'wide') document.documentElement.classList.add('rail-wide');
        } catch (e) {}
    })();
</script>

<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=bricolage-grotesque:500,700,800|inter:400,500,600,700|jetbrains-mono:500&display=swap" rel="stylesheet">

@vite(['resources/css/app.css', 'resources/js/app.js'])