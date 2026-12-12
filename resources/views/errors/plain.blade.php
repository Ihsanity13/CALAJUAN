{{-- SERVER ERRORS (500, 503): a page on its own, without the site's header, because
     the header reads the database and the account, which may be what failed.
     Only the stylesheet and the logo are loaded. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#2c4a2a">
    <script>
        (function () {
            var saved = null;
            try { saved = localStorage.getItem('theme'); } catch (e) {}
            var dark = saved ? saved === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        })();
    </script>
    <title>@yield('title') · Calajuan</title>
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}">
    <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700&family=Young+Serif&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="error-plain">
    <main class="site-main narrow">
        <div class="error-page">
            <img class="brand-logo" src="{{ asset('images/logo-lg.png') }}" alt="Calajuan" width="180" height="79">
            <p class="error-code" aria-hidden="true">@yield('code')</p>
            <h1>@yield('title')</h1>
            <p class="error-message">@yield('message')</p>
            <div class="error-actions">
                @if (request()->isMethod('GET'))
                    <a class="btn btn-gold" href="{{ request()->fullUrl() }}">Try again</a>
                @else
                    {{-- A form was sent: its address can't be opened, so go back to the form --}}
                    <a class="btn btn-gold" href="{{ request()->headers->get('referer') ?: url('/') }}">Go back</a>
                @endif
                <a class="btn btn-outline" href="{{ url('/') }}">Home</a>
            </div>
        </div>
    </main>
</body>
</html>
