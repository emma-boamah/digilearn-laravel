@extends('layouts.admin')

@section('title', 'Tutor Commission & Payout Rules')

@section('content')
<div class="p-6 max-w-6xl mx-auto">
    @include('admin.partials.settings-nav', ['activeTab' => 'payouts'])

    @if(session('success'))
        <div class="bg-emerald-100 border border-emerald-300 text-emerald-800 px-4 py-3 rounded-lg mb-6 flex items-center">
            <i class="fas fa-check-circle mr-2"></i> {{ session('success') }}
        </div>
    @endif

    <div class="bg-white dark:bg-gray-800 rounded-xl p-6 shadow-sm border border-gray-200 dark:border-gray-700">
        <form method="POST" action="{{ route('admin.platform-settings.update') }}" class="space-y-6">
            @csrf

            <!-- Global Subscription / Free Access Mode Toggle -->
            <div class="rounded-2xl p-5 border transition-all {{ $subscriptionsEnabled ? 'bg-blue-50/70 border-blue-200 dark:bg-blue-950/30 dark:border-blue-800' : 'bg-emerald-50/70 border-emerald-200 dark:bg-emerald-950/30 dark:border-emerald-800' }}">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div class="flex items-start gap-3.5">
                        <div class="w-10 h-10 rounded-xl flex items-center justify-center text-lg shrink-0 mt-0.5 {{ $subscriptionsEnabled ? 'bg-blue-600 text-white shadow-sm' : 'bg-emerald-600 text-white shadow-sm' }}">
                            <i class="fas {{ $subscriptionsEnabled ? 'fa-lock' : 'fa-lock-open' }}"></i>
                        </div>
                        <div>
                            <div class="flex items-center gap-2.5">
                                <h3 class="text-base font-bold text-gray-900 dark:text-white">
                                    Platform Access &amp; Monetization Mode
                                </h3>
                                <span class="px-2.5 py-0.5 text-xs font-bold rounded-full {{ $subscriptionsEnabled ? 'bg-blue-100 text-blue-800 dark:bg-blue-900/60 dark:text-blue-300' : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-300' }}">
                                    {{ $subscriptionsEnabled ? 'Subscription Mode' : 'Free Access Mode' }}
                                </span>
                            </div>
                            <p class="text-xs text-gray-600 dark:text-gray-300 mt-1 max-w-2xl">
                                @if($subscriptionsEnabled)
                                    <span class="font-semibold text-blue-700 dark:text-blue-300">Subscriptions Required:</span> Learning content is paywalled and requires an active plan or trial. Pricing pages, cards, and upgrade badges are active across the platform.
                                @else
                                    <span class="font-semibold text-emerald-700 dark:text-emerald-300">Free Access Open:</span> All learning content is free for all users and guests. Pricing links, cards, and paywall badges are deactivated.
                                @endif
                            </p>
                        </div>
                    </div>

                    <!-- Custom Switch Toggle -->
                    <div class="flex items-center gap-3 shrink-0 self-end sm:self-center">
                        <input type="hidden" name="subscriptions_enabled" value="0">
                        <label for="subscriptions_enabled" class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" name="subscriptions_enabled" id="subscriptions_enabled" value="1" 
                                   {{ old('subscriptions_enabled', $subscriptionsEnabled) ? 'checked' : '' }} 
                                   class="sr-only peer"
                                   onchange="confirmToggleMode(this)">
                            <div class="w-14 h-7 bg-gray-300 peer-focus:outline-none rounded-full peer dark:bg-gray-600 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[4px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-6 after:w-6 after:transition-all dark:border-gray-600 peer-checked:bg-blue-600"></div>
                        </label>
                        <span class="text-xs font-bold text-gray-700 dark:text-gray-300 min-w-[70px]">
                            {{ $subscriptionsEnabled ? 'Active' : 'Turned Off' }}
                        </span>
                    </div>
                </div>

                <div class="mt-3.5 pt-3 border-t border-slate-200/60 dark:border-gray-700/60 text-xs text-gray-500 dark:text-gray-400 flex flex-wrap items-center gap-x-4 gap-y-1">
                    <span><i class="fas fa-info-circle mr-1 text-slate-400"></i> Single source of truth for global access control.</span>
                    <span><i class="fas fa-shield-alt mr-1 text-slate-400"></i> Changes take effect immediately across all routes, cards, and navigation.</span>
                </div>
            </div>

            <hr class="border-gray-100 dark:border-gray-700">

            <!-- Commission Rate -->
            <div>
                <label for="tutor_commission_rate" class="block text-sm font-semibold text-gray-900 dark:text-white mb-1">
                    Tutor Platform Commission Rate (%)
                </label>
                <p class="text-xs text-gray-500 dark:text-gray-400 mb-2">The percentage retained by DigiLearn as escrow commission for every completed tutor booking.</p>
                <div class="relative max-w-xs">
                    <input type="number" step="0.1" min="0" max="100" id="tutor_commission_rate" name="tutor_commission_rate" value="{{ old('tutor_commission_rate', $commissionRate) }}" 
                           class="w-full pl-4 pr-10 py-2.5 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-700 text-gray-900 dark:text-white font-bold focus:ring-2 focus:ring-blue-500 outline-none">
                    <span class="absolute right-3 top-2.5 text-gray-500 font-bold">%</span>
                </div>
            </div>

            <hr class="border-gray-100 dark:border-gray-700">

            <!-- Minimum Withdrawal Threshold -->
            <div>
                <label for="min_payout_amount" class="block text-sm font-semibold text-gray-900 dark:text-white mb-1">
                    Minimum Payout Withdrawal Amount (GHS)
                </label>
                <p class="text-xs text-gray-500 dark:text-gray-400 mb-2">The minimum net earnings balance a tutor must accumulate before initiating a Paystack payout.</p>
                <div class="relative max-w-xs">
                    <span class="absolute left-3 top-2.5 text-gray-500 font-bold">GHS</span>
                    <input type="number" step="1" min="1" id="min_payout_amount" name="min_payout_amount" value="{{ old('min_payout_amount', $minPayout) }}" 
                           class="w-full pl-12 pr-4 py-2.5 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-700 text-gray-900 dark:text-white font-bold focus:ring-2 focus:ring-blue-500 outline-none">
                </div>
            </div>

            <hr class="border-gray-100 dark:border-gray-700">

            <!-- Payout Settlement Days -->
            <div>
                <label for="payout_processing_days" class="block text-sm font-semibold text-gray-900 dark:text-white mb-1">
                    Standard Payout Settlement Period (Days)
                </label>
                <p class="text-xs text-gray-500 dark:text-gray-400 mb-2">Estimated number of business days for Paystack transfer clearance shown to tutors.</p>
                <div class="relative max-w-xs">
                    <input type="number" min="1" id="payout_processing_days" name="payout_processing_days" value="{{ old('payout_processing_days', $processingDays) }}" 
                           class="w-full px-4 py-2.5 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-700 text-gray-900 dark:text-white font-bold focus:ring-2 focus:ring-blue-500 outline-none">
                </div>
            </div>

            <div class="pt-4 flex justify-end">
                <button type="submit" class="px-6 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold text-sm rounded-lg shadow transition">
                    <i class="fas fa-save mr-1"></i> Save Platform Settings
                </button>
            </div>
        </form>
    </div>
</div>

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
function confirmToggleMode(checkbox) {
    const isEnabling = checkbox.checked;
    const msg = isEnabling 
        ? "Switch to SUBSCRIPTION MODE?\n\nContent will be paywalled and require subscriptions. Pricing plans and upgrade badges will be activated across the platform."
        : "Switch to FREE ACCESS MODE?\n\nAll content will become free for all users and guests. Pricing links, cards, and upgrade badges will be hidden.";
    
    if (!confirm(msg)) {
        checkbox.checked = !isEnabling;
    }
}
</script>
@endsection
