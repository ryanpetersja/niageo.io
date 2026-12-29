@php
    $severityBadge = ['critical' => 'badge-danger', 'high' => 'badge-danger', 'medium' => 'badge-warn', 'low' => 'badge-info', 'info' => 'badge-gray'][$event->severity] ?? 'badge-gray';
    $btn = ['primary' => 'btn-primary', 'secondary' => 'btn-secondary', 'ghost' => 'btn-ghost', 'danger' => 'btn-danger'];
    $cardOptions = collect($event->options)->where('card', true)->take(4);
@endphp
<div class="card game-card game-card--{{ $event->kind }} p-4 sm:p-5 min-w-0">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1 mb-1">
                <span class="badge {{ $severityBadge }}">{{ ucfirst($event->severity) }}</span>
                @if ($event->client)
                    <a href="{{ route('clients.show', $event->client) }}" class="text-xs font-semibold text-muted hover:text-slate-200">{{ $event->client->company_name }}</a>
                @endif
                @if ($event->due_at)
                    <span class="text-xs {{ $event->isPastDue() ? 'font-semibold' : 'text-faint' }}" @if ($event->isPastDue()) style="color: var(--danger);" @endif>
                        {{ $event->isPastDue() ? 'Overdue move' : 'Respond '.$event->due_at->diffForHumans() }}
                    </span>
                @endif
            </div>
            <a href="{{ route('game.events.show', $event) }}" class="block font-semibold text-slate-100 hover:underline leading-snug">{{ $event->title }}</a>
            @if ($event->summary)
                <p class="text-sm text-muted mt-1 leading-snug">{{ $event->summary }}</p>
            @endif
        </div>
        <div class="flex flex-col items-end gap-1 shrink-0">
            @if ($event->value !== null && (float) $event->value > 0)
                <span class="game-chip game-chip--in">+${{ number_format((float) $event->value, 0) }}</span>
            @elseif ($event->value !== null && (float) $event->value < 0)
                <span class="game-chip game-chip--out">-${{ number_format(abs((float) $event->value), 0) }}</span>
            @endif
            @if ($event->relationship_delta > 0)
                <span class="game-chip game-chip--rel" title="Relationship a good move earns">+{{ $event->relationship_delta }} rel.</span>
            @endif
        </div>
    </div>
    <div class="mt-3 flex flex-wrap gap-2">
        @foreach ($cardOptions as $option)
            <form method="POST" action="{{ route('game.events.respond', $event) }}">
                @csrf
                <input type="hidden" name="option" value="{{ $option['key'] }}">
                <button type="submit" class="btn btn-sm {{ $btn[$option['style'] ?? 'secondary'] ?? 'btn-secondary' }}" title="{{ $option['description'] }}">{{ $option['label'] }}</button>
            </form>
        @endforeach
        <a href="{{ route('game.events.show', $event) }}" class="btn btn-sm btn-ghost">More</a>
    </div>
</div>
