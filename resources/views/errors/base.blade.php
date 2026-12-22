{{-- Shared skeleton for the custom error pages. Laravel renders
     resources/views/errors/<status>.blade.php automatically for each HTTP
     status, and each of those views extends this base with its own message. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('code') &middot; PUP LET Review</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        /* Small page-scoped helper: centres one card for the error message. */
        .error-page { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 2rem; }
        .error-card { max-width: 460px; width: 100%; text-align: center; }
        .error-code { font-size: 4rem; font-weight: 800; color: var(--pup-maroon, #800000); line-height: 1; }
        .error-actions { display: flex; gap: .75rem; justify-content: center; margin-top: 1.25rem; }
    </style>
</head>
<body>
    <div class="error-page">
        <div class="card error-card">
            <div class="error-code">@yield('code')</div>
            <h1>@yield('title')</h1>
            <p>@yield('message')</p>
            <div class="error-actions">
                <a class="btn btn-primary" href="{{ url('/') }}">Go to the homepage</a>
                <a class="btn btn-outline" href="{{ url()->previous() ?: url('/') }}">Go back</a>
            </div>
        </div>
    </div>
</body>
</html>
