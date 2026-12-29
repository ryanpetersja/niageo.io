<x-app-layout>
    @php
        $art = fn (string $name) => file_exists(public_path("img/game/{$name}.png")) ? asset("img/game/{$name}.png") : null;
        $money = fn ($v) => ((float) $v < 0 ? '-' : '').'$'.number_format(abs((float) $v), 2);
        $month = $treasury['month'];
        $monthMax = max($month['income'], $month['expenses'], 1);
        // The player's badge art, by level: bronze to level 2, silver to 4, gold to 6, platinum after.
        $levelArt = $art('badge-'.($state->level >= 7 ? 'platinum' : ($state->level >= 5 ? 'gold' : ($state->level >= 3 ? 'silver' : 'bronze'))));
    @endphp

    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-2xl text-white leading-tight">The Game</h2>
                <p class="text-sm text-muted mt-0.5">Your business, played for real. Every number here is live.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="POST" action="{{ route('game.scan') }}">
                    @csrf
                    <button type="submit" class="btn btn-secondary">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 3v6h-6"/></svg>
                        Scan now
                    </button>
                </form>
                <a href="{{ route('game.ledger') }}" class="btn btn-secondary">Ledger</a>
                @can('manage-settings')
                    <a href="{{ route('game.settings') }}" class="btn btn-ghost">Settings</a>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            @if (session('success'))
                <div class="mb-4 rounded-lg px-4 py-3 text-sm" style="background: var(--good-soft); color: var(--good);">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="mb-4 rounded-lg px-4 py-3 text-sm" style="background: var(--danger-soft); color: var(--danger);">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="mb-4 rounded-lg px-4 py-3 text-sm" style="background: var(--danger-soft); color: var(--danger);">{{ $errors->first() }}</div>
            @endif

            {{-- Player strip --}}
            <div class="card p-4 sm:p-5 mb-6 game-strip">
                <div class="game-level" aria-label="Level {{ $state->level }}">
                    @if ($levelArt)<img src="{{ $levelArt }}" alt="">@else{{ $state->level }}@endif
                </div>
                <div class="min-w-0 flex-1" style="min-width: 12rem;">
                    <div class="flex items-baseline justify-between gap-3">
                        <div class="font-semibold text-slate-100">Level {{ $state->level }} <span class="text-muted font-normal">· {{ $state->level_name }}</span></div>
                        <div class="text-xs text-faint tabular-nums">{{ number_format($state->xp) }} / {{ number_format($state->next_level_xp) }} XP</div>
                    </div>
                    <div class="game-bar mt-2" role="progressbar" aria-valuenow="{{ $state->level_progress }}" aria-valuemin="0" aria-valuemax="100"><span style="width: {{ $state->level_progress }}%"></span></div>
                </div>
                <div class="flex items-center gap-5 text-sm">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-muted">Streak</div>
                        <div class="font-bold text-slate-100 tabular-nums">{{ $state->streak_days }} {{ $state->streak_days === 1 ? 'day' : 'days' }} <span class="text-faint font-normal">· best {{ $state->best_streak }}</span></div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-muted">On the board</div>
                        <div class="font-bold text-slate-100 tabular-nums">{{ $events->count() }} @if ($snoozed)<span class="text-faint font-normal">· {{ $snoozed }} snoozed</span>@endif</div>
                    </div>
                </div>
            </div>

            {{-- Treasury --}}
            <div class="card game-treasury p-5 sm:p-6 mb-6" @if ($art('treasury')) style="background-image: url('{{ $art('treasury') }}');" @endif>
                <div class="grid grid-cols-1 md:grid-cols-5 gap-6">
                    <div class="md:col-span-2">
                        <div class="text-xs font-semibold uppercase tracking-wide text-muted">Treasury</div>
                        <div class="game-balance mt-1" style="color: {{ $treasury['balance'] >= 0 ? '#f1f5f9' : 'var(--danger)' }};">{{ $money($treasury['balance']) }}</div>
                        <div class="text-xs text-faint mt-1">
                            {{ $state->currency }} · since {{ $state->opening_balance_at?->format('M j, Y') ?? 'the start' }}
                            @can('manage-settings') · <a href="{{ route('game.settings') }}" class="accent-ink hover:underline">set the opening balance</a>@endcan
                        </div>
                        @if ($state->monthly_target)
                            @php $pct = min(100, (int) round($month['income'] / max(1, (float) $state->monthly_target) * 100)); @endphp
                            <div class="mt-4">
                                <div class="flex justify-between text-xs text-muted"><span>Month target</span><span class="tabular-nums">{{ $pct }}% of {{ $money($state->monthly_target) }}</span></div>
                                <div class="game-bar game-bar--good mt-1"><span style="width: {{ $pct }}%"></span></div>
                            </div>
                        @endif
                    </div>
                    <div class="md:col-span-3 grid grid-cols-1 sm:grid-cols-2 gap-5">
                        <div class="sm:col-span-2">
                            <div class="text-xs font-semibold uppercase tracking-wide text-muted mb-2">{{ now()->format('F') }} so far</div>
                            <div class="space-y-2">
                                <div>
                                    <div class="flex justify-between text-sm"><span class="text-muted">Money in</span><span class="font-semibold tabular-nums" style="color: var(--good);">{{ $money($month['income']) }}</span></div>
                                    <div class="game-bar game-bar--good mt-1"><span style="width: {{ (int) round($month['income'] / $monthMax * 100) }}%"></span></div>
                                </div>
                                <div>
                                    <div class="flex justify-between text-sm"><span class="text-muted">Money out</span><span class="font-semibold tabular-nums" style="color: var(--warn);">{{ $money($month['expenses']) }}</span></div>
                                    <div class="game-bar game-bar--warn mt-1"><span style="width: {{ (int) round($month['expenses'] / $monthMax * 100) }}%"></span></div>
                                </div>
                                <div class="flex justify-between text-sm pt-1"><span class="text-muted">Net @if ($month['adjustments'] != 0)<span class="text-faint">(incl. adjustments {{ $money($month['adjustments']) }})</span>@endif</span><span class="font-bold tabular-nums" style="color: {{ $month['net'] >= 0 ? 'var(--good)' : 'var(--danger)' }};">{{ $money($month['net']) }}</span></div>
                            </div>
                        </div>
                        <div class="rounded-xl p-3" style="background: rgba(255,255,255,.04); border: 1px solid var(--border);">
                            <div class="text-xs font-semibold uppercase tracking-wide text-muted">Expected in 30 days</div>
                            <div class="text-xl font-bold tabular-nums mt-1" style="color: var(--good);">{{ $money($treasury['expected']) }}</div>
                            <div class="text-xs text-faint">Sent and overdue invoices</div>
                        </div>
                        <div class="rounded-xl p-3" style="background: rgba(255,255,255,.04); border: 1px solid var(--border);">
                            <div class="text-xs font-semibold uppercase tracking-wide text-muted">Bills ahead, 30 days</div>
                            <div class="text-xl font-bold tabular-nums mt-1" style="color: var(--warn);">{{ $money($treasury['bills']) }}</div>
                            <div class="text-xs text-faint"><a href="{{ route('game.ledger') }}" class="accent-ink hover:underline">Open the ledger</a></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                {{-- Your move --}}
                <div class="lg:col-span-2 space-y-4 min-w-0">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-semibold text-white">Your move <span class="badge badge-accent ml-1">{{ $events->count() }}</span></h3>
                        <span class="text-xs text-faint">Scanned {{ $state->last_scanned_at?->diffForHumans() ?? 'never' }}</span>
                    </div>

                    @forelse ($events as $event)
                        @include('game._event-card', ['event' => $event])
                    @empty
                        <div class="card p-8 text-center">
                            @if ($art('board-clear'))
                                <img src="{{ $art('board-clear') }}" alt="" class="game-art mb-4">
                            @endif
                            <div class="text-lg font-semibold text-slate-100">Board clear.</div>
                            <p class="text-sm text-muted mt-1">Nothing is waiting on you. The next scan runs within the hour, or scan now.</p>
                        </div>
                    @endforelse

                    {{-- Log a client request --}}
                    <div class="card p-4 sm:p-5" x-data="{ open: {{ $errors->any() ? 'true' : 'false' }}, kind: '{{ old('kind', 'money') }}' }">
                        <button type="button" class="w-full flex items-center justify-between gap-3 text-left" @click="open = !open" :aria-expanded="open">
                            <div>
                                <div class="font-semibold text-slate-100">Log a client request</div>
                                <div class="text-xs text-muted">Something a client asked for by email, WhatsApp or on a call. It goes on the board with its moves.</div>
                            </div>
                            <svg class="shrink-0 text-slate-400 transition-transform" :class="open ? 'rotate-180' : ''" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                        </button>
                        <form method="POST" action="{{ route('game.events.store') }}" class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-3" x-show="open" x-cloak>
                            @csrf
                            <div class="sm:col-span-2">
                                <label class="field-label" for="req-title">What did they ask for?</label>
                                <input id="req-title" name="title" class="field" required maxlength="160" value="{{ old('title') }}" placeholder="e.g. Add a booking form to the home page">
                            </div>
                            <div>
                                <label class="field-label" for="req-client">Client</label>
                                <select id="req-client" name="client_id" class="field" required>
                                    <option value="">Choose…</option>
                                    @foreach ($clients as $client)
                                        <option value="{{ $client->id }}" @selected(old('client_id') == $client->id)>{{ $client->company_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="field-label" for="req-channel">Came in by</label>
                                <select id="req-channel" name="channel" class="field">
                                    @foreach (['email' => 'Email', 'whatsapp' => 'WhatsApp', 'call' => 'Phone call', 'meeting' => 'Meeting', 'other' => 'Other'] as $k => $label)
                                        <option value="{{ $k }}" @selected(old('channel', 'email') === $k)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="field-label">Worth</label>
                                <div class="flex gap-2">
                                    <label class="btn btn-sm flex-1 cursor-pointer" :class="kind === 'money' ? 'btn-primary' : 'btn-secondary'"><input type="radio" name="kind" value="money" class="sr-only" x-model="kind"> Money</label>
                                    <label class="btn btn-sm flex-1 cursor-pointer" :class="kind === 'relationship' ? 'btn-primary' : 'btn-secondary'"><input type="radio" name="kind" value="relationship" class="sr-only" x-model="kind"> Goodwill</label>
                                </div>
                            </div>
                            <div x-show="kind === 'money'">
                                <label class="field-label" for="req-value">Estimated value ($)</label>
                                <input id="req-value" name="value" type="number" step="0.01" min="0" class="field" value="{{ old('value') }}" placeholder="500">
                            </div>
                            <div x-show="kind !== 'money'">
                                <label class="field-label" for="req-severity">Urgency</label>
                                <select id="req-severity" name="severity" class="field">
                                    @foreach (['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'] as $k => $label)
                                        <option value="{{ $k }}" @selected(old('severity', 'medium') === $k)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="field-label" for="req-notes">Details</label>
                                <textarea id="req-notes" name="notes" rows="3" class="field" maxlength="5000" placeholder="Paste the message or jot down what was said.">{{ old('notes') }}</textarea>
                            </div>
                            <div class="sm:col-span-2 flex justify-end">
                                <button type="submit" class="btn btn-primary">Put it on the board</button>
                            </div>
                        </form>
                    </div>
                </div>

                {{-- Side column --}}
                <div class="space-y-6 min-w-0">
                    <div class="card p-5">
                        <div class="flex justify-between items-center mb-2">
                            <h3 class="text-base font-semibold text-white">Relationships</h3>
                            <a href="{{ route('clients.index') }}" class="text-sm accent-ink hover:underline">Clients →</a>
                        </div>
                        @forelse ($relationships->take(8) as $stat)
                            @php $badge = $art('badge-'.strtolower($stat->level)); $pct = $stat->relationship_score; @endphp
                            <div class="game-rel">
                                <span class="game-rel-badge game-rel-badge--{{ $stat->level }}" title="{{ $stat->level }}">@if ($badge)<img src="{{ $badge }}" alt="{{ $stat->level }}">@else{{ substr($stat->level, 0, 1) }}@endif</span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex justify-between gap-2 text-sm">
                                        <a href="{{ route('clients.show', $stat->client) }}" class="font-medium text-slate-100 truncate hover:underline">{{ $stat->client->company_name }}</a>
                                        <span class="text-xs text-faint whitespace-nowrap">{{ $stat->level }} · {{ $pct }}</span>
                                    </div>
                                    <div class="game-bar mt-1" style="height: .35rem;"><span style="width: {{ $pct }}%"></span></div>
                                    <div class="text-xs text-faint mt-1">{{ $stat->last_contact_at ? 'Last contact '.$stat->last_contact_at->diffForHumans() : 'No move yet' }}</div>
                                </div>
                            </div>
                        @empty
                            <p class="text-sm text-muted">Relationships appear here after the first scan.</p>
                        @endforelse
                    </div>

                    <div class="card p-5">
                        <div class="flex justify-between items-center mb-3">
                            <h3 class="text-base font-semibold text-white">Infrastructure</h3>
                            <a href="{{ route('uptime.index') }}" class="text-sm accent-ink hover:underline">Monitoring →</a>
                        </div>
                        <div class="flex items-center gap-4 flex-wrap text-sm">
                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full" style="background: var(--good);"></span><b style="color: var(--good);">{{ $infra['summary']['up'] ?? 0 }}</b> up</span>
                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full" style="background: var(--warn);"></span><b style="color: var(--warn);">{{ $infra['summary']['degraded'] ?? 0 }}</b> slow</span>
                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full" style="background: var(--danger);"></span><b style="color: var(--danger);">{{ $infra['summary']['down'] ?? 0 }}</b> down</span>
                        </div>
                        @foreach ($infra['troubled'] as $ep)
                            <a href="{{ route('uptime.show', $ep) }}" class="row-item flex justify-between items-center gap-3 p-2 -mx-2 mt-2">
                                <span class="text-sm font-medium text-slate-100 truncate">{{ $ep->name }}</span>
                                <span class="badge {{ $ep->current_status === 'down' ? 'badge-danger' : 'badge-warn' }}">{{ $ep->current_status === 'down' ? 'Down' : 'Slow' }}</span>
                            </a>
                        @endforeach
                        <div class="mt-4 pt-3" style="border-top: 1px solid var(--border);">
                            <div class="text-xs font-semibold uppercase tracking-wide text-muted mb-1">Bills coming up</div>
                            @forelse ($infra['bills'] as $bill)
                                <div class="flex justify-between gap-3 text-sm py-1">
                                    <span class="text-slate-200 truncate">{{ $bill->service_name }}</span>
                                    <span class="tabular-nums whitespace-nowrap" style="color: {{ $bill->status === 'overdue' ? 'var(--danger)' : 'var(--warn)' }};">${{ number_format((float) $bill->amount, 2) }} · {{ $bill->next_due_date->format('M j') }}</span>
                                </div>
                            @empty
                                <p class="text-sm text-muted">Nothing due in the next week.</p>
                            @endforelse
                            <p class="text-xs text-faint mt-2">Forge servers and DigitalOcean droplets join this panel in Phase 3 (docs/game.md).</p>
                        </div>
                    </div>

                    <div class="card p-5">
                        <h3 class="text-base font-semibold text-white mb-2">Recent moves</h3>
                        <div class="divide-hair">
                            @forelse ($recent as $move)
                                <div class="py-2.5 text-sm">
                                    <div class="flex justify-between gap-2">
                                        <span class="font-medium text-slate-100 truncate">{{ $move->option_label }}</span>
                                        @if ($move->points)<span class="text-xs font-semibold accent-ink whitespace-nowrap">+{{ $move->points }} XP</span>@endif
                                    </div>
                                    <div class="text-xs text-muted truncate">{{ $move->event?->title }}@if ($move->event?->client) · {{ $move->event->client->company_name }}@endif</div>
                                    <div class="text-xs text-faint">{{ $move->performed_at?->diffForHumans() }} @if ($move->status === 'failed')· <span style="color: var(--danger);">failed</span>@endif</div>
                                </div>
                            @empty
                                <p class="text-sm text-muted">Your moves show up here.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
