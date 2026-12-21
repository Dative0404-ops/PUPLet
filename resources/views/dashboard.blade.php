@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <section class="page-header">
        <div class="container">
            <span class="eyebrow">Signed in</span>
            <h1>Welcome, {{ auth()->user()->name }}.</h1>
            <p>Your account is ready. This is where your review activity will appear.</p>
        </div>
    </section>

    <section class="section">
        <div class="container">
            <div class="grid grid-2">
                <div class="card">
                    <h2>Your account</h2>
                    <ul class="info-list">
                        <li>
                            <strong>Name</strong>
                            {{ auth()->user()->name }}
                        </li>
                        <li>
                            <strong>Email</strong>
                            {{ auth()->user()->email }}
                        </li>
                        <li>
                            <strong>Member since</strong>
                            {{ auth()->user()->created_at->format('F j, Y') }}
                        </li>
                    </ul>
                </div>

                <div class="card">
                    <h2>Next step</h2>
                    <p class="muted">
                        Set your exam type and specialization when the review modules become
                        available, then start with a General Education practice set.
                    </p>
                    <a href="{{ route('coverage') }}" class="btn btn-secondary">Review LET coverage</a>
                </div>
            </div>
        </div>
    </section>
@endsection
