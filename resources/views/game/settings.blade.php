<x-app-layout>
    <x-slot name="header">
        <div>
            <a href="{{ route('game.index') }}" class="text-sm accent-ink hover:underline">← The board</a>
            <h2 class="font-bold text-2xl text-white leading-tight mt-1">Game settings</h2>
            <p class="text-sm text-muted mt-0.5">The opening balance anchors the Treasury to your real account. Everything after it is tracked by the app.</p>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            @if (session('success'))
                <div class="mb-4 rounded-lg px-4 py-3 text-sm" style="background: var(--good-soft); color: var(--good);">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="mb-4 rounded-lg px-4 py-3 text-sm" style="background: var(--danger-soft); color: var(--danger);">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('game.settings.update') }}" class="card p-5 sm:p-6 space-y-5">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="sm:col-span-2">
                        <label class="field-label" for="opening_balance">Opening balance</label>
                        <input id="opening_balance" name="opening_balance" type="number" step="0.01" class="field" value="{{ old('opening_balance', $state->opening_balance) }}" required>
                        <p class="text-xs text-faint mt-1">What was in the account on the date below. Payments and bills from that date on are added by the app.</p>
                    </div>
                    <div>
                        <label class="field-label" for="currency">Currency</label>
                        <input id="currency" name="currency" class="field uppercase" maxlength="3" value="{{ old('currency', $state->currency) }}" required>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="field-label" for="opening_balance_at">As of</label>
                        <input id="opening_balance_at" name="opening_balance_at" type="date" class="field" value="{{ old('opening_balance_at', $state->opening_balance_at?->toDateString()) }}" required>
                    </div>
                    <div>
                        <label class="field-label" for="monthly_target">Monthly income target (optional)</label>
                        <input id="monthly_target" name="monthly_target" type="number" step="0.01" min="0" class="field" value="{{ old('monthly_target', $state->monthly_target) }}" placeholder="10000">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="field-label" for="decay_days">Days before a client counts as quiet</label>
                        <input id="decay_days" name="decay_days" type="number" min="7" max="365" class="field" value="{{ old('decay_days', $state->decay_days) }}" required>
                        <p class="text-xs text-faint mt-1">After this long with no invoice, report or move, a "gone quiet" event appears and the relationship starts to slip.</p>
                    </div>
                    <div>
                        <label class="field-label">Emails</label>
                        <label class="flex items-start gap-3 rounded-lg p-3 cursor-pointer" style="background: var(--surface-2); border: 1px solid var(--border-strong);">
                            <input type="hidden" name="auto_send_emails" value="0">
                            <input type="checkbox" name="auto_send_emails" value="1" class="mt-0.5 rounded" @checked(old('auto_send_emails', $state->auto_send_emails))>
                            <span class="text-sm text-slate-200">Send Claude's emails without showing me first<span class="block text-xs text-faint mt-0.5">Off: every email is shown for a look before it goes. On: choosing a move sends it at once.</span></span>
                        </label>
                    </div>
                </div>
                <div class="flex items-center justify-between gap-3 pt-2">
                    <div class="text-xs text-faint">Level {{ $state->level }} · {{ number_format($state->xp) }} XP · best streak {{ $state->best_streak }} days</div>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
