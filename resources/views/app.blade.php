<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title inertia>{{ config('app.name') && strtolower(config('app.name')) !== 'laravel' ? config('app.name') : 'LMS SMK 11 Maret' }}</title>

        <!-- Favicon & App Icon -->
        <link rel="icon" type="image/x-icon" href="/favicon.ico">
        <link rel="icon" type="image/png" href="/images/logo-smk11maret.png">
        <link rel="apple-touch-icon" href="/images/logo-smk11maret.png">

        <!-- SEO -->
        <meta name="description" content="Learning Management System SMK 11 Maret — Monitoring KBM Real-Time, Presensi QR, Penilaian Kurikulum Merdeka.">
        <meta name="theme-color" content="#f8fafc">

        <!-- Tema Dinamis dari Database -->
        @php
            try {
                $setting = \Illuminate\Support\Facades\DB::table('app_settings')->first();
                $bg = $setting ? $setting->color_bg : '#f8fafc';
                $sidebar = $setting ? $setting->color_sidebar : '#111827';
                $card = $setting ? $setting->color_card : '#1A2035';
                $branchName = $setting ? $setting->branch_name : config('app.name', 'LMS SMK 11 Maret');
            } catch (\Exception $e) {
                $bg = '#f8fafc';
                $sidebar = '#111827';
                $card = '#1A2035';
                $branchName = config('app.name', 'LMS SMK 11 Maret');
            }
        @endphp
        <!-- Apply the saved theme before rendering to prevent flashing. -->
        <script>
            try {
                document.documentElement.dataset.theme = localStorage.getItem('lms-theme') === 'dark' ? 'dark' : 'light';
            } catch (_) {
                document.documentElement.dataset.theme = 'light';
            }
        </script>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

        <!-- Inertia Head -->
        @inertiaHead

        <!-- Vite Assets -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <!-- MathJax for chemical and math formula rendering -->
        <script>
            window.MathJax = {
                tex: {
                    inlineMath: [['$', '$'], ['\\(', '\\)']],
                    displayMath: [['$$', '$$'], ['\\[', '\\]']],
                    processEscapes: true,
                    processEnvironments: true
                },
                options: {
                    skipHtmlTags: ['script', 'noscript', 'style', 'textarea', 'pre']
                }
            };
        </script>
        <script src="https://cdn.jsdelivr.net/npm/mathjax@3/es5/tex-mml-chtml.js" id="MathJax-script" async></script>
    </head>
    <body class="antialiased">
        @inertia
    </body>
</html>
