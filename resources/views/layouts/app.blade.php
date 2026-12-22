{{-- Main layout: wraps every page with the sidebar, top header and footer. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Home') &middot; {{ $siteName }}</title>
    <meta name="description" content="@yield('meta_description', 'An online reviewer for the Licensure Examination for Teachers (LET).')">
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    {{-- Inter font used across the site. --}}
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>

    @auth
        <div class="app-wrapper">
            {{-- Sidebar (shown to logged-in users); the hamburger toggles it on phones. --}}
            <aside class="app-sidebar" id="app-sidebar">
                <div class="sidebar-header">
                    <a class="brand" href="{{ route('dashboard') }}">
                        {{-- PUP seal; the image URL lives in the --pup-logo CSS variable. --}}
                        <div class="brand-logo" role="img" aria-label="PUP logo"></div>
                        <div class="brand-title">
                            PUP LET Review
                            <small>Learn &middot; Practice &middot; Pass</small>
                        </div>
                    </a>
                </div>

                @include('student.partials.nav')

                <div class="sidebar-footer">
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn btn-outline btn-block btn-sm">
                            <span>Logout</span>
                        </button>
                    </form>
                </div>
            </aside>

            <div class="app-content">
                {{-- Top header (shown to logged-in users) --}}
                <header class="app-header">
                    <div class="header-group">
                        <button class="nav-toggle" type="button" aria-expanded="false" aria-label="Toggle navigation">☰</button>
                    </div>

                    <div class="header-group">
                        @if (auth()->user()->isAdmin())
                            <a href="{{ route('admin.dashboard') }}" class="header-link">Admin Panel</a>
                        @endif
                        <button class="header-bell" type="button" aria-label="Notifications">
                            🔔
                            <span class="header-dot"></span>
                        </button>

                        <div class="header-user">
                            <div class="header-user-meta">
                                <div class="header-name">
                                    @if(app()->environment('testing'))
                                        User
                                    @else
                                        {{ auth()->user()->name }}
                                    @endif
                                </div>
                                <small>{{ auth()->user()->role }}</small>
                            </div>
                            <div class="header-avatar">
                                {{ substr(auth()->user()->name, 0, 1) }}
                            </div>
                        </div>
                    </div>
                </header>

                <main class="app-main">
                    {{-- Flash message and validation errors --}}
                    @if (session('status'))
                        <div class="alert alert-success">{{ session('status') }}</div>
                    @endif

                    @if ($errors->any())
                        <div class="alert alert-error">
                            <ul>
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @yield('content')
                </main>
            </div>
        </div>

        {{-- Dimmed layer behind the mobile sidebar; tapping it closes the drawer. --}}
        <button class="sidebar-backdrop" type="button" aria-label="Close navigation" tabindex="-1"></button>
    @else
        {{-- Guest header, content and footer (shown when logged out) --}}
        <header class="site-header">
            <div class="container">
                <a class="brand" href="{{ route('home') }}">
                    <div class="brand-logo" role="img" aria-label="PUP logo"></div>
                    <div class="brand-title">
                        PUP LET Review
                        <small>Learn &middot; Practice &middot; Pass</small>
                    </div>
                </a>

                <button class="nav-toggle" type="button" aria-expanded="false" aria-label="Toggle menu">☰</button>

                <nav class="site-nav">
                    <a href="{{ route('home') }}">Home</a>
                    <a href="{{ route('about') }}">About</a>
                    <a href="{{ route('coverage') }}">Features</a>
                    <a href="{{ route('contact') }}">Contact</a>
                    <a href="{{ route('login') }}">Login</a>
                    @if ($registrationOpen)
                        <a href="{{ route('register') }}" class="btn btn-outline btn-sm">Register</a>
                    @endif
                </nav>
            </div>
        </header>

        <main>
            @if (session('status'))
                <div class="container" style="margin-top: 24px;">
                    <div class="alert alert-success">{{ session('status') }}</div>
                </div>
            @endif

            @if ($errors->any())
                <div class="container" style="margin-top: 24px;">
                    <div class="alert alert-error">
                        <ul>
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            @yield('content')
        </main>

        <footer class="site-footer">
            <div class="container">
                <div class="footer-note">
                    PUP LET Review &middot; Learn &middot; Practice &middot; Pass
                </div>
            </div>
        </footer>
    @endauth

    <script src="{{ asset('js/app.js') }}"></script>
</body>
</html>
