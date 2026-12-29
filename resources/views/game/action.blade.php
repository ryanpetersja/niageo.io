<x-app-layout>
    @php $event = $action->event; $meta = $action->ai_meta ?? []; @endphp
    <x-slot name="header">
        <div class="min-w-0">
            <a href="{{ route('game.events.show', $event) }}" class="text-sm accent-ink hover:underline">← {{ $event->title }}</a>
            <h2 class="font-bold text-2xl text-white leading-tight mt-1">{{ $action->option_label }}</h2>
            <p class="text-sm text-muted mt-0.5">
                @if (($meta['source'] ?? null) === 'claude')
                    Drafted by Claude{{ ! empty($meta['model']) ? ' ('.$meta['model'].')' : '' }}. Read it, change anything, then send.
                @else
                    The AI was unavailable, so this is the standard wording. Edit it, or try "Redraft" again.
                @endif
            </p>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
            @if (session('success'))
                <div class="mb-4 rounded-lg px-4 py-3 text-sm" style="background: var(--good-soft); color: var(--good);">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="mb-4 rounded-lg px-4 py-3 text-sm" style="background: var(--danger-soft); color: var(--danger);">{{ $errors->first() }}</div>
            @endif

            @if (! $action->isDraft())
                <div class="card p-5 mb-6">
                    <span class="badge {{ in_array($action->status, ['sent', 'done']) ? 'badge-good' : ($action->status === 'failed' ? 'badge-danger' : 'badge-gray') }}">{{ ucfirst($action->status) }}</span>
                    <span class="text-sm text-muted ml-2">{{ $action->performed_at?->format('M j, Y g:i a') }} @if ($action->to_email)→ {{ $action->to_email }}@endif</span>
                    @if ($action->error)<p class="text-sm mt-2" style="color: var(--danger);">{{ $action->error }}</p>@endif
                </div>
            @endif

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="lg:col-span-2 space-y-4 min-w-0">
                    <form method="POST" action="{{ route('game.actions.send', $action) }}" class="card p-5 space-y-4">
                        @csrf
                        <div>
                            <label class="field-label" for="to_email">To</label>
                            <input id="to_email" name="to_email" type="email" class="field" value="{{ old('to_email', $action->to_email) }}" placeholder="client@example.com" @disabled(! $action->isDraft()) required>
                            @if ($action->to_name)<p class="text-xs text-faint mt-1">{{ $action->to_name }}</p>@endif
                        </div>
                        <div>
                            <label class="field-label" for="subject">Subject</label>
                            <input id="subject" name="subject" class="field" value="{{ old('subject', $action->subject) }}" maxlength="200" @disabled(! $action->isDraft()) required>
                        </div>
                        <div>
                            <label class="field-label" for="body">Message</label>
                            <textarea id="body" name="body" rows="16" class="field font-mono text-sm leading-relaxed" @disabled(! $action->isDraft()) required>{{ old('body', $action->body) }}</textarea>
                        </div>
                        @if ($action->isDraft())
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div class="text-xs text-muted">Sending resolves the event and earns <span class="accent-ink font-semibold">+{{ \App\Services\Game\GameScoring::pointsFor($action->points, $event) }} XP</span>@if ($action->relationship_delta != 0) and <span class="font-semibold" style="color: {{ $action->relationship_delta > 0 ? 'var(--good)' : 'var(--danger)' }};">{{ $action->relationship_delta > 0 ? '+' : '' }}{{ $action->relationship_delta }} relationship</span>@endif.</div>
                                <button type="submit" class="btn btn-primary">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                                    Send it
                                </button>
                            </div>
                        @endif
                    </form>

                    @if ($action->isDraft())
                        <div class="flex flex-col sm:flex-row gap-3">
                            <form method="POST" action="{{ route('game.actions.redraft', $action) }}" class="card p-4 flex-1 flex flex-wrap items-end gap-2">
                                @csrf
                                <div class="flex-1" style="min-width: 12rem;">
                                    <label class="field-label" for="instruction">Ask Claude for a change</label>
                                    <input id="instruction" name="instruction" class="field" maxlength="500" placeholder="e.g. shorter, mention the 10% late fee, more formal">
                                </div>
                                <button type="submit" class="btn btn-secondary">Redraft</button>
                            </form>
                            <form method="POST" action="{{ route('game.actions.cancel', $action) }}" class="card p-4 flex items-center" onsubmit="return confirm('Discard this draft? The event stays on the board.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger">Discard draft</button>
                            </form>
                        </div>
                    @endif
                </div>

                <div class="space-y-6 min-w-0">
                    <div class="card game-card game-card--{{ $event->kind }} p-5">
                        <div class="text-xs font-semibold uppercase tracking-wide text-muted">The event</div>
                        <div class="font-semibold text-slate-100 mt-1">{{ $event->title }}</div>
                        @if ($event->summary)<p class="text-sm text-muted mt-1">{{ $event->summary }}</p>@endif
                        @if (! empty($event->meta['notes']))<div class="mt-3 rounded-lg p-3 text-xs text-slate-200 whitespace-pre-line" style="background: var(--surface-2);">{{ $event->meta['notes'] }}</div>@endif
                        @if ($event->client)
                            <div class="mt-3 text-sm"><span class="text-muted">Client</span> <a href="{{ route('clients.show', $event->client) }}" class="accent-ink hover:underline">{{ $event->client->company_name }}</a></div>
                            @foreach ($event->client->contacts as $contact)
                                <div class="text-xs text-faint">{{ $contact->name }} · {{ $contact->email }}</div>
                            @endforeach
                        @endif
                    </div>
                    @if (! empty($meta['error']))
                        <div class="card p-4 text-xs text-muted">Why the AI did not write this: {{ \Illuminate\Support\Str::limit($meta['error'], 200) }}</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
