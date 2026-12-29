<x-app-layout>
    @php
        $btn = ['primary' => 'btn-primary', 'secondary' => 'btn-secondary', 'ghost' => 'btn-ghost', 'danger' => 'btn-danger'];
        $severityBadge = ['critical' => 'badge-danger', 'high' => 'badge-danger', 'medium' => 'badge-warn', 'low' => 'badge-info', 'info' => 'badge-gray'][$event->severity] ?? 'badge-gray';
        $typeLabel = ['invoice_overdue' => 'Overdue invoice', 'invoice_due_soon' => 'Invoice due soon', 'invoice_draft_stale' => 'Waiting draft', 'bill_due' => 'Bill due', 'monitor_down' => 'Website trouble', 'client_quiet' => 'Quiet client', 'client_request' => 'Client request'][$event->type] ?? ucfirst(str_replace('_', ' ', $event->type));
        $source = $event->source;
        $autoSend = \App\Models\GameState::current()->auto_send_emails;
    @endphp

    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <a href="{{ route('game.index') }}" class="text-sm accent-ink hover:underline">← The board</a>
                <h2 class="font-bold text-2xl text-white leading-tight mt-1">{{ $event->title }}</h2>
                <p class="text-sm text-muted mt-0.5">{{ $typeLabel }}@if ($event->client) · {{ $event->client->company_name }}@endif</p>
            </div>
            <div class="flex items-center gap-2">
                <span class="badge {{ $severityBadge }}">{{ ucfirst($event->severity) }}</span>
                <span class="badge {{ $event->status === 'open' ? 'badge-accent' : 'badge-gray' }}">{{ ucfirst($event->status) }}</span>
            </div>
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

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="lg:col-span-2 space-y-6 min-w-0">
                    <div class="card game-card game-card--{{ $event->kind }} p-5">
                        <div class="flex flex-wrap items-center gap-2 mb-3">
                            @if ($event->value !== null && (float) $event->value > 0)
                                <span class="game-chip game-chip--in">+${{ number_format((float) $event->value, 2) }} on the table</span>
                            @elseif ($event->value !== null && (float) $event->value < 0)
                                <span class="game-chip game-chip--out">-${{ number_format(abs((float) $event->value), 2) }} to pay</span>
                            @endif
                            @if ($event->relationship_delta > 0)
                                <span class="game-chip game-chip--rel">+{{ $event->relationship_delta }} relationship for a good move</span>
                            @endif
                            @if ($event->due_at)
                                <span class="text-xs {{ $event->isPastDue() ? 'font-semibold' : 'text-faint' }}" @if ($event->isPastDue()) style="color: var(--danger);" @endif>{{ $event->isPastDue() ? 'Overdue move: was due' : 'Respond by' }} {{ $event->due_at->format('D, M j \a\t g:i a') }}</span>
                            @endif
                        </div>
                        @if ($event->summary)
                            <p class="text-slate-200 leading-relaxed">{{ $event->summary }}</p>
                        @endif
                        @if (! empty($event->meta['notes']) && $event->meta['notes'] !== $event->summary)
                            <div class="mt-3 rounded-lg p-3 text-sm text-slate-200 whitespace-pre-line" style="background: var(--surface-2);">{{ $event->meta['notes'] }}</div>
                        @endif
                        <dl class="mt-4 grid grid-cols-2 sm:grid-cols-3 gap-3 text-sm">
                            @if ($source instanceof \App\Models\Invoice)
                                <div><dt class="text-xs text-muted">Invoice</dt><dd><a href="{{ route('invoices.show', $source) }}" class="accent-ink hover:underline">{{ $source->invoice_number }}</a></dd></div>
                                <div><dt class="text-xs text-muted">Balance due</dt><dd class="text-slate-100 tabular-nums">${{ number_format((float) $source->balance_due, 2) }}</dd></div>
                                <div><dt class="text-xs text-muted">Due date</dt><dd class="text-slate-100">{{ $source->due_date->format('M j, Y') }}</dd></div>
                            @elseif ($source instanceof \App\Models\MonitoredEndpoint)
                                <div><dt class="text-xs text-muted">Monitor</dt><dd><a href="{{ route('uptime.show', $source) }}" class="accent-ink hover:underline">{{ $source->name }}</a></dd></div>
                                <div><dt class="text-xs text-muted">Status</dt><dd class="text-slate-100">{{ ucfirst($source->current_status) }}</dd></div>
                                <div><dt class="text-xs text-muted">Last checked</dt><dd class="text-slate-100">{{ $source->last_checked_at?->diffForHumans() ?? 'never' }}</dd></div>
                            @elseif ($source instanceof \App\Models\SubscriptionBill)
                                <div><dt class="text-xs text-muted">Service</dt><dd class="text-slate-100">{{ $source->service_name }}</dd></div>
                                <div><dt class="text-xs text-muted">Amount</dt><dd class="text-slate-100 tabular-nums">${{ number_format((float) $source->amount, 2) }} {{ strtolower($source->cycle_label) }}</dd></div>
                                <div><dt class="text-xs text-muted">Next due</dt><dd class="text-slate-100">{{ $source->next_due_date->format('M j, Y') }}</dd></div>
                            @endif
                            @if (! empty($event->meta['channel']))
                                <div><dt class="text-xs text-muted">Came in by</dt><dd class="text-slate-100">{{ ucfirst($event->meta['channel']) }}</dd></div>
                            @endif
                            <div><dt class="text-xs text-muted">On the board since</dt><dd class="text-slate-100">{{ $event->created_at->diffForHumans() }}</dd></div>
                        </dl>
                    </div>

                    @if ($event->isOpen())
                        <div class="card p-5">
                            <h3 class="text-base font-semibold text-white mb-1">Your move</h3>
                            <p class="text-sm text-muted mb-4">Pick one. Emails are written by Claude and {{ $autoSend ? 'sent at once, because auto-send is on' : 'shown to you before they go out' }}.</p>
                            <div class="divide-hair">
                                @foreach ($options as $option)
                                    <div class="py-3 flex flex-wrap items-center justify-between gap-3">
                                        <div class="min-w-0 flex-1" style="min-width: 14rem;">
                                            <div class="font-medium text-slate-100">{{ $option['label'] }}</div>
                                            <div class="text-sm text-muted">{{ $option['description'] }}</div>
                                            <div class="flex flex-wrap gap-2 mt-1 text-xs">
                                                @if (($option['points'] ?? 0) > 0)<span class="accent-ink font-semibold">+{{ \App\Services\Game\GameScoring::pointsFor($option['points'], $event) }} XP</span>@endif
                                                @if (($option['relationship'] ?? 0) != 0)<span class="font-semibold" style="color: {{ $option['relationship'] > 0 ? 'var(--good)' : 'var(--danger)' }};">{{ $option['relationship'] > 0 ? '+' : '' }}{{ $option['relationship'] }} relationship</span>@endif
                                                @if (($option['kind'] ?? '') === 'email')<span class="text-faint">Email, drafted by Claude</span>@endif
                                                @if (($option['kind'] ?? '') === 'snooze')<span class="text-faint">Comes back in {{ $option['snooze_days'] }} days</span>@endif
                                            </div>
                                        </div>
                                        <form method="POST" action="{{ route('game.events.respond', $event) }}">
                                            @csrf
                                            <input type="hidden" name="option" value="{{ $option['key'] }}">
                                            <button type="submit" class="btn {{ $btn[$option['style'] ?? 'secondary'] ?? 'btn-secondary' }}">{{ $option['label'] }}</button>
                                        </form>
                                    </div>
                                @endforeach
                            </div>
                            <form method="POST" action="{{ route('game.events.snooze', $event) }}" class="mt-4 pt-4 flex flex-wrap items-center gap-2 text-sm" style="border-top: 1px solid var(--border);">
                                @csrf
                                <label for="snooze-days" class="text-muted">Or snooze it for</label>
                                <select id="snooze-days" name="days" class="field" style="width: auto;">
                                    @foreach ([1, 2, 3, 7, 14, 30] as $d)<option value="{{ $d }}" @selected($d === 3)>{{ $d }} {{ $d === 1 ? 'day' : 'days' }}</option>@endforeach
                                </select>
                                <button type="submit" class="btn btn-ghost">Snooze</button>
                            </form>
                        </div>
                    @endif

                    @if ($event->actions->isNotEmpty())
                        <div class="card p-5">
                            <h3 class="text-base font-semibold text-white mb-2">Moves on this event</h3>
                            <div class="divide-hair">
                                @foreach ($event->actions as $action)
                                    <div class="py-2.5 text-sm flex flex-wrap justify-between gap-2">
                                        <div class="min-w-0">
                                            <span class="font-medium text-slate-100">{{ $action->option_label }}</span>
                                            <span class="badge {{ ['sent' => 'badge-good', 'done' => 'badge-good', 'draft' => 'badge-info', 'failed' => 'badge-danger', 'cancelled' => 'badge-gray'][$action->status] ?? 'badge-gray' }} ml-1">{{ ucfirst($action->status) }}</span>
                                            @if ($action->kind === 'email' && $action->isDraft())
                                                <a href="{{ route('game.actions.show', $action) }}" class="accent-ink hover:underline ml-2">Open the draft</a>
                                            @elseif ($action->kind === 'email' && $action->subject)
                                                <div class="text-xs text-muted truncate">{{ $action->subject }} → {{ $action->to_email }}</div>
                                            @endif
                                            @if ($action->error)<div class="text-xs" style="color: var(--danger);">{{ $action->error }}</div>@endif
                                        </div>
                                        <div class="text-xs text-faint text-right whitespace-nowrap">
                                            @if ($action->points)<span class="accent-ink font-semibold">+{{ $action->points }} XP</span><br>@endif
                                            {{ ($action->performed_at ?? $action->created_at)->diffForHumans() }}@if ($action->performer) · {{ $action->performer->name }}@endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                <div class="space-y-6 min-w-0">
                    @if ($event->client)
                        @php $stat = \App\Models\GameClientStat::for($event->client); @endphp
                        <div class="card p-5">
                            <h3 class="text-base font-semibold text-white mb-2">{{ $event->client->company_name }}</h3>
                            <div class="flex items-center gap-3">
                                <span class="game-rel-badge game-rel-badge--{{ $stat->level }}">{{ substr($stat->level, 0, 1) }}</span>
                                <div class="flex-1">
                                    <div class="flex justify-between text-sm"><span class="text-muted">{{ $stat->level }}</span><span class="tabular-nums text-slate-100">{{ $stat->relationship_score }}/100</span></div>
                                    <div class="game-bar mt-1" style="height: .35rem;"><span style="width: {{ $stat->relationship_score }}%"></span></div>
                                </div>
                            </div>
                            <dl class="mt-4 space-y-2 text-sm">
                                @foreach ($event->client->contacts as $contact)
                                    <div class="flex justify-between gap-2"><dt class="text-muted">{{ $contact->name }}@if ($contact->is_primary) <span class="text-faint">(primary)</span>@endif</dt><dd class="text-slate-100 truncate">{{ $contact->email ?? $contact->phone }}</dd></div>
                                @endforeach
                                <div class="flex justify-between gap-2"><dt class="text-muted">Outstanding</dt><dd class="text-slate-100 tabular-nums">${{ number_format((float) $event->client->outstanding_balance, 2) }}</dd></div>
                                <div class="flex justify-between gap-2"><dt class="text-muted">Moves</dt><dd class="text-slate-100 tabular-nums">{{ $stat->moves }}@if ($stat->goodwill_moves) <span class="text-faint">({{ $stat->goodwill_moves }} goodwill)</span>@endif</dd></div>
                            </dl>
                            <a href="{{ route('clients.show', $event->client) }}" class="btn btn-secondary btn-sm mt-4">Open client</a>
                        </div>
                    @endif
                    @if ($link)
                        <a href="{{ $link }}" class="card card-hover p-4 flex items-center justify-between gap-3">
                            <span class="text-sm font-medium text-slate-100">Open the record behind this</span>
                            <span class="accent-ink">→</span>
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
