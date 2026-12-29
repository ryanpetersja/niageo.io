<x-app-layout>
    @php
        $money = fn ($v) => ((float) $v < 0 ? '-' : '').'$'.number_format(abs((float) $v), 2);
        $kindBadge = ['income' => 'badge-good', 'expense' => 'badge-warn', 'adjustment' => 'badge-info'];
    @endphp
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <a href="{{ route('game.index') }}" class="text-sm accent-ink hover:underline">← The board</a>
                <h2 class="font-bold text-2xl text-white leading-tight mt-1">Ledger</h2>
                <p class="text-sm text-muted mt-0.5">Every payment received and every bill paid, as the app saw them, plus anything you add by hand.</p>
            </div>
            <div class="text-right">
                <div class="text-xs font-semibold uppercase tracking-wide text-muted">Treasury</div>
                <div class="text-2xl font-bold tabular-nums" style="color: {{ $summary['balance'] >= 0 ? '#f1f5f9' : 'var(--danger)' }};">{{ $money($summary['balance']) }}</div>
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            @if (session('success'))
                <div class="mb-4 rounded-lg px-4 py-3 text-sm" style="background: var(--good-soft); color: var(--good);">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="mb-4 rounded-lg px-4 py-3 text-sm" style="background: var(--danger-soft); color: var(--danger);">{{ $errors->first() }}</div>
            @endif

            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-6">
                <div class="card p-4 min-w-0"><div class="text-xs font-semibold uppercase tracking-wide text-muted">Opening balance</div><div class="text-lg sm:text-2xl font-bold tabular-nums mt-2 text-slate-100">{{ $money($state->opening_balance) }}</div><div class="text-xs text-faint mt-1">as of {{ $state->opening_balance_at?->format('M j, Y') ?? 'the start' }}</div></div>
                <div class="card p-4 min-w-0"><div class="text-xs font-semibold uppercase tracking-wide text-muted">In this month</div><div class="text-lg sm:text-2xl font-bold tabular-nums mt-2" style="color: var(--good);">{{ $money($summary['month']['income']) }}</div><div class="text-xs text-faint mt-1">payments received</div></div>
                <div class="card p-4 min-w-0"><div class="text-xs font-semibold uppercase tracking-wide text-muted">Out this month</div><div class="text-lg sm:text-2xl font-bold tabular-nums mt-2" style="color: var(--warn);">{{ $money($summary['month']['expenses']) }}</div><div class="text-xs text-faint mt-1">bills paid</div></div>
                <div class="card p-4 min-w-0"><div class="text-xs font-semibold uppercase tracking-wide text-muted">Net this month</div><div class="text-lg sm:text-2xl font-bold tabular-nums mt-2" style="color: {{ $summary['month']['net'] >= 0 ? 'var(--good)' : 'var(--danger)' }};">{{ $money($summary['month']['net']) }}</div><div class="text-xs text-faint mt-1">incl. adjustments</div></div>
            </div>

            <div class="card p-5 mb-6" x-data="{ open: {{ $errors->any() ? 'true' : 'false' }} }">
                <button type="button" class="w-full flex items-center justify-between gap-3 text-left" @click="open = !open">
                    <div>
                        <div class="font-semibold text-slate-100">Add a row by hand</div>
                        <div class="text-xs text-muted">Money the app did not see: a bank fee, a salary, a cash payment, a correction.</div>
                    </div>
                    <svg class="shrink-0 text-slate-400 transition-transform" :class="open ? 'rotate-180' : ''" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                </button>
                <form method="POST" action="{{ route('game.ledger.store') }}" class="mt-4 grid grid-cols-2 sm:grid-cols-6 gap-3" x-show="open" x-cloak>
                    @csrf
                    <div><label class="field-label" for="kind">Kind</label>
                        <select id="kind" name="kind" class="field">@foreach (\App\Models\GameLedgerEntry::KINDS as $k => $label)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ $label }}</option>@endforeach</select></div>
                    <div><label class="field-label" for="amount">Amount</label><input id="amount" name="amount" type="number" step="0.01" class="field" required value="{{ old('amount') }}" placeholder="120.00"></div>
                    <div><label class="field-label" for="entry_date">Date</label><input id="entry_date" name="entry_date" type="date" class="field" required value="{{ old('entry_date', now()->toDateString()) }}"></div>
                    <div class="col-span-2 sm:col-span-2"><label class="field-label" for="memo">Memo</label><input id="memo" name="memo" class="field" maxlength="200" value="{{ old('memo') }}" placeholder="What was it?"></div>
                    <div><label class="field-label" for="category">Category</label><input id="category" name="category" class="field" maxlength="32" value="{{ old('category') }}" placeholder="fees"></div>
                    <div class="col-span-2 sm:col-span-3"><label class="field-label" for="client_id">Client (optional)</label>
                        <select id="client_id" name="client_id" class="field"><option value="">None</option>@foreach ($clients as $client)<option value="{{ $client->id }}" @selected(old('client_id') == $client->id)>{{ $client->company_name }}</option>@endforeach</select></div>
                    <div class="col-span-2 sm:col-span-3 flex items-end justify-end"><button type="submit" class="btn btn-primary">Record it</button></div>
                </form>
            </div>

            <div class="card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm table-cards">
                        <thead>
                            <tr class="text-left text-xs uppercase tracking-wide text-muted" style="border-bottom: 1px solid var(--border);">
                                <th class="px-4 py-3">Date</th>
                                <th class="px-4 py-3">Kind</th>
                                <th class="px-4 py-3">Memo</th>
                                <th class="px-4 py-3">Client</th>
                                <th class="px-4 py-3 text-right">Amount</th>
                                <th class="px-4 py-3 text-right">Balance after</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-hair">
                            @forelse ($rows as $row)
                                <tr class="row-item {{ $row->counts ? '' : 'opacity-60' }}">
                                    <td class="px-4 py-3 whitespace-nowrap text-slate-100">{{ $row->entry_date->format('M j, Y') }}@if (! $row->counts) <span class="text-xs text-faint">before opening</span>@endif</td>
                                    <td class="px-4 py-3" data-label="Kind"><span class="badge {{ $kindBadge[$row->kind] ?? 'badge-gray' }}">{{ \App\Models\GameLedgerEntry::KINDS[$row->kind] ?? ucfirst($row->kind) }}</span></td>
                                    <td class="px-4 py-3 text-slate-200" data-label="Memo">{{ $row->memo ?? '—' }}@if ($row->category) <span class="text-xs text-faint">· {{ $row->category }}</span>@endif</td>
                                    <td class="px-4 py-3 text-muted" data-label="Client">{{ $row->client?->company_name ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums font-semibold" data-label="Amount" style="color: {{ (float) $row->amount >= 0 ? 'var(--good)' : 'var(--warn)' }};">{{ $money($row->amount) }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums text-slate-200" data-label="Balance after">{{ $row->counts ? $money($row->balance_after) : '—' }}</td>
                                    <td class="px-4 py-3 text-right" data-label="">
                                        @if ($row->is_manual)
                                            <form method="POST" action="{{ route('game.ledger.destroy', $row) }}" onsubmit="return confirm('Remove this row?');">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-ghost">Remove</button></form>
                                        @else
                                            <span class="text-xs text-faint">from {{ $row->source_type === \App\Models\Payment::class ? 'a payment' : 'a bill' }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-4 py-8 text-center text-muted">No money has moved yet. Payments and bills marked paid appear here by themselves.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
