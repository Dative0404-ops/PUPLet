{{-- Take a quiz attempt: every question on one page, with a timer. --}}
@extends('layouts.app')

@section('title', $attempt->quiz->title)

@section('content')
    {{-- Back link and quiz title --}}
    <div style="margin-bottom: 24px;">
        <a href="{{ route('review.index') }}" class="muted" style="font-size: 0.9rem;">← Back to Subject</a>
        <h1 style="font-size: 1.5rem; margin-top: 8px;">{{ $attempt->quiz->title }}</h1>
    </div>

    {{-- Answered progress and countdown timer --}}
    @php
        // Works whether $answers is a collection or a plain array.
        $answered = collect($answers)->filter(fn ($a) => $a->selected_option !== null)->count();
        $total = count($answers);
    @endphp
    <div style="display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap; margin-bottom: 32px;">
        <div class="muted" style="font-size: 0.9rem;">{{ $answered }} of {{ $total }} answered</div>
        @if ($attempt->hasTimeLimit())
            {{-- IDs match app.js, which ticks the clock and auto-submits at zero. --}}
            <div id="quiz-countdown" data-remaining-seconds="{{ $attempt->remainingSeconds() }}">
                <span>⏱</span>
                <span id="countdown-value">--:--</span>
            </div>
        @endif
    </div>

    {{-- Answer form: one card per question --}}
    <form method="POST" action="{{ route('review.attempt.submit', $attempt) }}" id="attempt-form">
        {{-- @csrf is required on every POST form. --}}
        @csrf

        @foreach ($answers as $answer)
            @php($question = $answer->question)
            @php($selected = $answer->selected_option)

            <div class="question-card">
                <div style="display: flex; gap: 16px; margin-bottom: 24px;">
                    <div style="font-weight: 800; font-size: 1.25rem;">{{ $answer->position }}.</div>
                    <div style="font-size: 1.1rem; line-height: 1.4;">{{ $question->prompt }}</div>
                </div>

                <div class="option-list">
                    @foreach (array_values($question->options ?? []) as $index => $text)
                        <label class="option-item {{ $selected === $index ? 'selected' : '' }}">
                            <input type="radio" name="answers[{{ $question->id }}]" value="{{ $index }}" @checked($selected === $index) style="display: none;">
                            <div class="option-letter">{{ $question->optionLabel($index) }}.</div>
                            <div class="option-text">{{ $text }}</div>
                        </label>
                    @endforeach
                </div>
            </div>
        @endforeach

        {{-- Submit row --}}
        <div class="quiz-actions">
            <span class="muted small">Your answers are saved when you submit.</span>
            <button type="submit" class="btn btn-primary">Submit answers</button>
        </div>
    </form>
@endsection
