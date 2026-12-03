<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Deteksi Emosi Wajah')</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- Tailwind CDN (ganti dengan asset build jika pakai Vite) -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Public Sans"', 'system-ui', 'sans-serif'],
                    },
                    colors: {
                        page:   '#fdf6ee',
                        ink:    '#14181c',
                        muted:  '#667078',
                        line:   '#d9dee1',
                        accent: '#2f5597',
                    }
                }
            }
        }
    </script>

    <style>
        body { font-variant-numeric: tabular-nums; }

        .panel { background: #fff; border: 1px solid #d9dee1; border-radius: 6px; }
        .divide-line > * + * { border-top: 1px solid #d9dee1; }

        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: .5rem;
            padding: .5rem 1rem; border-radius: 6px; font-size: .875rem; font-weight: 500;
            transition: background-color .15s ease, border-color .15s ease;
        }
        .btn-primary { background: #14181c; color: #fff; }
        .btn-primary:hover { background: #2b3238; }
        .btn-primary:disabled { opacity: .5; cursor: not-allowed; }
        .btn-outline { background: #fff; color: #14181c; border: 1px solid #b9c0c5; }
        .btn-outline:hover { background: #f1f3f4; }

        .btn:focus-visible, a:focus-visible, #dropZone:focus-visible {
            outline: 2px solid #2f5597; outline-offset: 2px;
        }

        .bar-track { height: 4px; background: #e6eaec; border-radius: 2px; overflow: hidden; }
        .bar-fill  { height: 100%; width: 0; background: #b9c0c5; transition: width .4s ease; }
        .bar-fill.is-top { background: #2f5597; }

        .dot { width: 8px; height: 8px; border-radius: 50%; background: #b9c0c5; }
        .dot-active { background: #1f8a4c; animation: blink 1.6s ease-in-out infinite; }
        .dot-error  { background: #c0392b; }
        @keyframes blink { 50% { opacity: .35; } }

        .heat-scale { height: 8px; border-radius: 2px;
            background: linear-gradient(90deg, #1b2a8f, #1fa3d6, #f3e43a, #e8590c, #b30000); }

        @media (prefers-reduced-motion: reduce) {
            .dot-active { animation: none; }
            .bar-fill { transition: none; }
        }
    </style>

    @stack('head')
</head>
<body class="min-h-screen pt-14 pb-20 bg-page text-ink font-sans antialiased">

    <header class="fixed top-0 inset-x-0 z-50 bg-white border-b border-line">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between">
            <a href="{{ route('emotion.index') }}" class="font-semibold tracking-tight">
                Deteksi Emosi Wajah
            </a>
            <nav class="flex h-full">
                <a href="{{ route('emotion.realtime') }}"
                   class="flex items-center px-4 text-sm border-b-2 transition-colors
                          {{ request()->routeIs('emotion.realtime') || request()->routeIs('emotion.index')
                                ? 'border-ink text-ink font-medium'
                                : 'border-transparent text-muted hover:text-ink' }}">
                    Kamera
                </a>
                <a href="{{ route('emotion.upload') }}"
                   class="flex items-center px-4 text-sm border-b-2 transition-colors
                          {{ request()->routeIs('emotion.upload')
                                ? 'border-ink text-ink font-medium'
                                : 'border-transparent text-muted hover:text-ink' }}">
                    Unggah gambar
                </a>
            </nav>
        </div>
    </header>

    <main class="max-w-6xl mx-auto px-4 sm:px-6 py-8">
        @yield('content')
    </main>

    <footer class="fixed bottom-0 inset-x-0 z-40 bg-white border-t border-line">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 h-12 flex items-center justify-between gap-4 text-sm text-muted">
            <span>&copy; {{ date('Y') }} Deteksi Emosi Wajah</span>
            <span class="hidden sm:flex items-center gap-5">
                <span>Model FaceNet</span>
                <span>Visualisasi Grad-CAM</span>
                <span>7 kelas emosi</span>
            </span>
        </div>
    </footer>

    @stack('scripts')
</body>
</html>