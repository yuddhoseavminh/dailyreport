<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#f5f5f7" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#0b0f19" media="(prefers-color-scheme: dark)">
        <title>{{ \App\Models\Setting::get('company_name') }} Reporting</title>
        <script>
            // Apply the saved theme before paint to avoid a flash.
            (function () {
                try {
                    var t = localStorage.getItem('theme');
                    var dark = t === 'dark' || (!t || t === 'system') && window.matchMedia('(prefers-color-scheme: dark)').matches;
                    document.documentElement.classList.toggle('dark', dark);
                    var l = localStorage.getItem('locale');
                    if (l) document.documentElement.lang = l;
                } catch (e) {}
            })();
        </script>
        @fonts
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/main.tsx'])
    </head>
    <body class="antialiased">
        <div id="app"></div>
    </body>
</html>
