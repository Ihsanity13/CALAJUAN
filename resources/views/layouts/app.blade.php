<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    {{-- viewport-fit=cover lets the bottom tab bar sit above the iPhone home bar --}}
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#2c4a2a">

    {{-- LIGHT OR DARK, decided before the page paints (so it never flashes white):
         the visitor's own choice from the pineapple switch, kept in this browser,
         or else the device's setting. The CSS reads <html data-theme="dark">. --}}
    <script>
        (function () {
            var saved = null;
            try { saved = localStorage.getItem('theme'); } catch (e) {}
            var dark = saved ? saved === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        })();
    </script>
    <title>@yield('title', 'Calajuan') · Calajuan</title>

    {{-- TAB ICON: the pineapple "C" from the logo (public/images). apple-touch-icon = phone home screen. --}}
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}">
    <link rel="icon" type="image/png" sizes="512x512" href="{{ asset('images/icon-512.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">

    {{-- Fonts from Google. If you're offline, the page falls back to Georgia and your system font. --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700&family=Young+Serif&display=swap" rel="stylesheet">

    {{-- asset('css/app.css') builds the URL of the file in public/css/app.css --}}
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">

    {{-- Pages can add their own CSS here with @push('styles') (e.g. the map on the destination form) --}}
    @stack('styles')

    {{-- STAGING: kept out of search results (the live site is the one to find) --}}
    @if (app()->environment('staging'))
        <meta name="robots" content="noindex, nofollow">
    @endif
</head>

{{-- $isAdmin / $isOwner / $isUser are worked out once here and reused by both navs below --}}
@php
    $isAdmin = auth()->check() && auth()->user()->isAdmin();
    $isOwner = auth()->check() && auth()->user()->isOwner();
    $isUser = auth()->check() && ! $isAdmin && ! $isOwner;
    // Admins: how many submissions wait, for the badge on the Approvals link
    $approvalBadge = $isAdmin ? \App\Models\User::pendingApprovalCount() : 0;
@endphp

<body>
    {{-- Lets keyboard users jump past the header straight to the page content --}}
    <a class="skip-link" href="#main">Skip to content</a>

    {{-- STAGING: a bar on every page, so nobody mistakes it for the live site --}}
    @if (app()->environment('staging'))
        <div class="env-bar" role="note">
            <strong>Staging</strong> · test copy with sample data, not the live site.
            <a href="https://calajuan.onrender.com">Go to the live site</a>
        </div>
    @endif

    <header class="site-header on-dark">
        <div class="container header-inner">
            {{-- THE LOGO (public/images/logo.png). alt="Calajuan" is the link's name for screen readers.
                 width/height reserve its space so the header doesn't jump while it loads. --}}
            <a class="brand" href="{{ route('home') }}">
                <img class="brand-logo" src="{{ asset('images/logo.png') }}" alt="Calajuan" width="360" height="159">
            </a>

            {{-- DESKTOP NAV: hidden on phones, where the bottom tab bar takes over.
                 aria-current="page" marks the link for the page you're on. --}}
            <nav class="top-nav" aria-label="Main">
                {{-- Explore = the places directory (the logo goes to the home page).
                     Explore and the planner are for visitors: owners' and admins'
                     accounts are for their work (the pages send them back too). --}}
                @unless ($isAdmin || $isOwner)
                    <a class="nav-link" href="{{ route('places.index') }}"
                       @if (request()->routeIs('places.index')) aria-current="page" @endif>Explore</a>
                    {{-- The planner needs an account: guests only get Explore --}}
                    @if ($isUser)
                        <a class="nav-link" href="{{ route('planner') }}"
                           @if (request()->routeIs('planner')) aria-current="page" @endif>Plan a trip</a>
                    @endif
                @endunless

                @if ($isAdmin)
                    <a class="nav-link" href="{{ route('admin.dashboard') }}"
                       @if (request()->routeIs('admin.*') && ! request()->routeIs('admin.approvals.*')) aria-current="page" @endif>Dashboard</a>
                    <a class="nav-link" href="{{ route('admin.approvals.index') }}"
                       @if (request()->routeIs('admin.approvals.*')) aria-current="page" @endif>
                        Approvals
                        @if ($approvalBadge > 0)
                            <span class="nav-badge">{{ $approvalBadge }}<span class="sr-only"> waiting</span></span>
                        @endif
                    </a>
                @elseif ($isOwner)
                    <a class="nav-link" href="{{ route('owner.places.index') }}"
                       @if (request()->routeIs('owner.*')) aria-current="page" @endif>My places</a>
                @elseif ($isUser)
                    <a class="nav-link" href="{{ route('saved') }}"
                       @if (request()->routeIs('saved', 'saved.plans')) aria-current="page" @endif>Saved</a>
                    <a class="nav-link" href="{{ route('user.profile') }}"
                       @if (request()->routeIs('user.profile')) aria-current="page" @endif>Profile</a>
                @endif
            </nav>

            {{-- ACCOUNT ACTIONS: shown on every screen size --}}
            <div class="header-actions">
                {{-- THE PINEAPPLE SWITCH: left = light, right = dark (script at the bottom) --}}
                <button type="button" class="theme-switch" role="switch" aria-checked="false"
                        aria-label="Dark mode" title="Dark mode" data-theme-switch>
                    <span class="theme-switch-night" aria-hidden="true"></span>
                    <span class="theme-switch-moon" aria-hidden="true"></span>
                    <span class="theme-switch-sun" aria-hidden="true">
                        <svg viewBox="0 0 18 18" focusable="false">
                            <circle cx="9" cy="9" r="3.6" fill="currentColor"/>
                            <path stroke="currentColor" stroke-width="1.5" stroke-linecap="round"
                                  d="M9 1.5v1.8M9 14.7v1.8M1.5 9h1.8M14.7 9h1.8M3.7 3.7l1.3 1.3M13 13l1.3 1.3M3.7 14.3L5 13M13 5l1.3-1.3"/>
                        </svg>
                    </span>
                    <span class="theme-switch-knob" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false">
                            <path fill="#4f7d2c" d="M12 1.6c1.3 2.3 1.4 4.8 0 7.4-1.4-2.6-1.3-5.1 0-7.4Z"/>
                            <path fill="#6c8c40" d="M11.5 9C9.4 8.5 7.6 6.9 6.6 4.6c2.2.5 4 2.1 4.9 4.4Z"/>
                            <path fill="#6c8c40" d="M12.5 9c2.1-.5 3.9-2.1 4.9-4.4-2.2.5-4 2.1-4.9 4.4Z"/>
                            <ellipse cx="12" cy="15.4" rx="5.2" ry="6.4" fill="#eaa634"/>
                            <path fill="none" stroke="#ac671e" stroke-width=".8" stroke-linecap="round" opacity=".75"
                                  d="M8 11.4l6.6 9M9.6 9.6l7 9.3M7.1 14.6l4.4 6.3M16 11.4l-6.6 9M14.4 9.6l-7 9.3M16.9 14.6l-4.4 6.3"/>
                        </svg>
                    </span>
                </button>

                {{-- @auth = shown only to logged-in users; @else = shown to guests --}}
                @auth
                    {{-- Name and photo: opens the account settings --}}
                    <a @class(['nav-user', 'nav-user-phone' => ! $isUser]) href="{{ route('account.edit') }}"
                       @if (request()->routeIs('account.*')) aria-current="page" @endif>
                        <x-avatar :user="auth()->user()" size="28" />
                        <span>{{ auth()->user()->name }}</span>
                        <span class="sr-only">(account settings)</span>
                    </a>

                    {{-- Logout is a POST form; @csrf adds the security token Laravel requires --}}
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn btn-outline btn-sm">
                            <x-icon name="logout" size="18" />
                            Log out
                        </button>
                    </form>
                @else
                    <a class="nav-link nav-login" href="{{ route('login') }}"
                       @if (request()->routeIs('login')) aria-current="page" @endif>Log in</a>
                    <a class="btn btn-gold btn-sm" href="{{ route('register') }}">Register</a>
                @endauth
            </div>
        </div>
    </header>

    {{-- Shown by problems.js while the device has no internet --}}
    <p class="offline-bar" role="status" data-offline hidden>You're offline. Reconnect before sending anything.</p>

    {{-- main_class: "narrow" (default, a centered card for forms),
         "wide" (a wider card for tables), "full" (no card, the page lays itself out) --}}
    <main id="main" class="site-main @yield('main_class', 'narrow')" tabindex="-1">
        {{-- Visitors who haven't opened the "confirm your email" link yet.
             They can browse; saving, planning and reviews wait until they confirm. --}}
        @if ($isUser && ! auth()->user()->hasVerifiedEmail() && ! request()->routeIs('verification.notice'))
            <div class="flash">
                <x-alert type="warning" class="verify-banner">
                    <p>
                        <strong>Confirm your email</strong> to save places and write reviews.
                        We sent a link to {{ auth()->user()->email }}.
                    </p>
                    <form method="POST" action="{{ route('verification.send') }}">
                        @csrf
                        <button type="submit" class="btn btn-ghost btn-sm">Send it again</button>
                    </form>
                </x-alert>
            </div>
        @endif

        {{-- One-time message from a controller's ->with('success', ...) --}}
        @if (session('success'))
            <div class="flash">
                <x-alert type="success" dismissible>{{ session('success') }}</x-alert>
            </div>
        @endif

        {{-- Something went wrong and nothing was saved: ->with('error', ...). Stays until closed. --}}
        @if (session('error'))
            <div class="flash">
                <x-alert type="error">{{ session('error') }}</x-alert>
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="site-footer on-dark">
        <div class="container footer-inner">
            <a class="brand brand-sm" href="{{ route('home') }}">
                <img class="brand-logo" src="{{ asset('images/logo.png') }}" alt="Calajuan" width="360" height="159" loading="lazy">
            </a>
            <div class="footer-text">
                <p>A tourism guide for Calauan, Laguna.</p>
                <a class="footer-link" href="{{ route('privacy') }}">Privacy notice</a>
            </div>
        </div>
    </footer>

    {{-- PHONE TAB BAR: fixed to the bottom of the screen, hidden on desktop.
         Guests are sent to log in for Saved and Profile. --}}
    <nav class="tab-bar" aria-label="Main">
        @unless ($isAdmin || $isOwner)
            <a class="tab" href="{{ route('places.index') }}"
               @if (request()->routeIs('places.index')) aria-current="page" @endif>
                <x-icon name="compass" />
                <span>Explore</span>
            </a>
        @endunless

        @if ($isAdmin)
            <a class="tab" href="{{ route('admin.dashboard') }}"
               @if (request()->routeIs('admin.dashboard')) aria-current="page" @endif>
                <x-icon name="grid" />
                <span>Dashboard</span>
            </a>
            <a class="tab" href="{{ route('admin.destinations.index') }}"
               @if (request()->routeIs('admin.destinations.*')) aria-current="page" @endif>
                <x-icon name="map-pin" />
                <span>Places</span>
            </a>
            <a class="tab" href="{{ route('admin.approvals.index') }}"
               @if (request()->routeIs('admin.approvals.*')) aria-current="page" @endif>
                <span class="tab-icon">
                    <x-icon name="clock" />
                    @if ($approvalBadge > 0)
                        <span class="nav-badge tab-badge">{{ $approvalBadge }}<span class="sr-only"> waiting</span></span>
                    @endif
                </span>
                <span>Approvals</span>
            </a>
        @elseif ($isOwner)
            <a class="tab" href="{{ route('owner.places.index') }}"
               @if (request()->routeIs('owner.*')) aria-current="page" @endif>
                <x-icon name="map-pin" />
                <span>My places</span>
            </a>
        @else
            @if ($isUser)
                <a class="tab" href="{{ route('planner') }}"
                   @if (request()->routeIs('planner')) aria-current="page" @endif>
                    <x-icon name="route" />
                    <span>Plan</span>
                </a>
            @endif
            <a class="tab" href="{{ $isUser ? route('saved') : route('login') }}"
               @if (request()->routeIs('saved', 'saved.plans')) aria-current="page" @endif>
                <x-icon name="heart" />
                <span>Saved</span>
            </a>
            <a class="tab" href="{{ $isUser ? route('user.profile') : route('login') }}"
               @if (request()->routeIs('user.profile', 'account.*', 'login', 'register')) aria-current="page" @endif>
                <x-icon name="user" />
                <span>Profile</span>
            </a>
        @endif
    </nav>

    {{-- THE PINEAPPLE SWITCH: flips <html data-theme>, remembers the choice in this
         browser, and keeps following the device setting until someone flips it. --}}
    <script>
        (function () {
            var root = document.documentElement;
            var button = document.querySelector('[data-theme-switch]');
            var meta = document.querySelector('meta[name="theme-color"]');
            var device = window.matchMedia('(prefers-color-scheme: dark)');

            function show(theme) {
                root.dataset.theme = theme;
                button.setAttribute('aria-checked', theme === 'dark' ? 'true' : 'false');
                meta.setAttribute('content', theme === 'dark' ? '#0d120c' : '#2c4a2a');
            }

            function saved() {
                try { return localStorage.getItem('theme'); } catch (e) { return null; }
            }

            show(root.dataset.theme === 'dark' ? 'dark' : 'light');

            button.addEventListener('click', function () {
                var next = root.dataset.theme === 'dark' ? 'light' : 'dark';
                try { localStorage.setItem('theme', next); } catch (e) {}
                show(next);
            });

            device.addEventListener('change', function (e) {
                if (!saved()) show(e.matches ? 'dark' : 'light');
            });
        })();
    </script>

    {{-- The "Are you sure?" box for deleting things. Forms ask for it with data-confirm;
         public/js/forms.js fills in the words and opens it. Cancel comes first and has the focus,
         so a stray Enter never deletes anything. --}}
    <dialog class="confirm-dialog" data-confirm-dialog aria-labelledby="confirm-title" aria-describedby="confirm-message">
        <form method="dialog" class="confirm-card">
            <span class="confirm-icon" aria-hidden="true"><x-icon name="trash" size="22" /></span>
            <h2 class="confirm-title" id="confirm-title" data-confirm-title>Are you sure?</h2>
            <p class="confirm-message" id="confirm-message" data-confirm-message></p>
            <div class="confirm-actions">
                <button type="submit" value="cancel" class="btn btn-outline" autofocus>Cancel</button>
                <button type="button" class="btn btn-danger" data-confirm-ok>Delete</button>
            </div>
        </form>
    </dialog>

    <script src="{{ asset('js/forms.js') }}"></script>
    <script src="{{ asset('js/flash.js') }}"></script>
    <script src="{{ asset('js/problems.js') }}"></script>

    {{-- Pages can add their own JavaScript here with @push('scripts') --}}
    @stack('scripts')
</body>

</html>
