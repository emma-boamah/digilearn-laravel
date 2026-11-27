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
            <div id="modeCardContainer" class="rounded-2xl p-5 border transition-all {{ $subscriptionsEnabled ? 'bg-blue-50/70 border-blue-200 dark:bg-blue-950/30 dark:border-blue-800' : 'bg-emerald-50/70 border-emerald-200 dark:bg-emerald-950/30 dark:border-emerald-800' }}">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div class="flex items-start gap-3.5">
                        <div id="modeIconBox" class="w-10 h-10 rounded-xl flex items-center justify-center text-lg shrink-0 mt-0.5 {{ $subscriptionsEnabled ? 'bg-blue-600 text-white shadow-sm' : 'bg-emerald-600 text-white shadow-sm' }}">
                            <i id="modeIcon" class="fas {{ $subscriptionsEnabled ? 'fa-lock' : 'fa-lock-open' }}"></i>
                        </div>
                        <div>
                            <div class="flex items-center gap-2.5">
                                <h3 class="text-base font-bold text-gray-900 dark:text-white">
                                    Platform Access &amp; Monetization Mode
                                </h3>
                                <span id="modeBadge" class="px-2.5 py-0.5 text-xs font-bold rounded-full {{ $subscriptionsEnabled ? 'bg-blue-100 text-blue-800 dark:bg-blue-900/60 dark:text-blue-300' : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-300' }}">
                                    {{ $subscriptionsEnabled ? 'Subscription Mode' : 'Free Access Mode' }}
                                </span>
                            </div>
                            <p id="modeDescription" class="text-xs text-gray-600 dark:text-gray-300 mt-1 max-w-2xl">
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
                        <label for="subscriptions_enabled" class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="subscriptions_enabled" value="1" 
                                   {{ $subscriptionsEnabled ? 'checked' : '' }} 
                                   class="sr-only peer"
                                   onchange="promptModeChange(this)">
                            <div class="w-14 h-7 bg-gray-300 peer-focus:outline-none rounded-full peer dark:bg-gray-600 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[4px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-6 after:w-6 after:transition-all dark:border-gray-600 peer-checked:bg-blue-600"></div>
                        </label>
                        <span id="modeToggleText" class="text-xs font-bold text-gray-700 dark:text-gray-300 min-w-[70px]">
                            {{ $subscriptionsEnabled ? 'Active' : 'Turned Off' }}
                        </span>
                    </div>
                </div>

                <div class="mt-3.5 pt-3 border-t border-slate-200/60 dark:border-gray-700/60 text-xs text-gray-500 dark:text-gray-400 flex flex-wrap items-center gap-x-4 gap-y-1">
                    <span><i class="fas fa-shield-alt mr-1 text-slate-400"></i> Password-protected toggle with instant atomic persistence.</span>
                    <span><i class="fas fa-bolt mr-1 text-slate-400"></i> Changes take effect immediately across all routes, cards, and navigation.</span>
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

<!-- Password Confirmation Modal for Subscription Mode Toggle -->
<div id="modeAuthModal" class="fixed inset-0 z-50 overflow-y-auto hidden items-center justify-center p-4" style="background-color: rgba(17, 24, 39, 0.65); backdrop-filter: blur(4px);">
    <div class="bg-white dark:bg-gray-800 rounded-2xl max-w-md w-full p-6 shadow-2xl border border-gray-200 dark:border-gray-700 transform transition-all animate-in fade-in zoom-in duration-200">
        <div class="flex items-center gap-3.5 mb-4">
            <div id="modalIconContainer" class="w-12 h-12 rounded-xl flex items-center justify-center text-xl shrink-0 bg-blue-100 dark:bg-blue-900/50 text-blue-600 dark:text-blue-400">
                <i id="modalIcon" class="fas fa-shield-alt"></i>
            </div>
            <div>
                <h4 id="modalHeading" class="text-lg font-bold text-gray-900 dark:text-white">Confirm Mode Change</h4>
                <p class="text-xs text-gray-500 dark:text-gray-400">Administrator authentication required</p>
            </div>
        </div>

        <div id="modalAlertBox" class="rounded-xl p-3.5 text-xs mb-4 leading-relaxed bg-slate-100 dark:bg-gray-700/60 text-gray-700 dark:text-gray-200 border border-slate-200 dark:border-gray-600">
            <!-- Dynamically populated -->
        </div>

        <div class="mb-5">
            <label for="adminAuthPassword" class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                Enter your Superuser Password (Secondary Key) or Recovery Code to authorize:
            </label>
            <div class="relative">
                <input type="password" id="adminAuthPassword" autocomplete="current-password" placeholder="Password or Recovery Code"
                       class="w-full pl-3.5 pr-10 py-2.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-gray-50 dark:bg-gray-700 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 outline-none">
                <button type="button" onclick="togglePasswordVisibility('adminAuthPassword', this)" 
                        class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 transition focus:outline-none"
                        title="Show/Hide Password" aria-label="Toggle password visibility">
                    <i class="fas fa-eye text-sm"></i>
                </button>
            </div>
            <div id="modalErrorMsg" class="text-xs text-red-600 dark:text-red-400 mt-1.5 hidden font-semibold"></div>
        </div>

        <div class="flex items-center justify-end gap-3 pt-2">
            <button type="button" onclick="cancelModeModal()" class="px-4 py-2 rounded-lg text-sm font-semibold text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition">
                Cancel
            </button>
            <button type="button" id="confirmModeBtn" onclick="submitModeChange()" class="px-5 py-2 rounded-lg text-sm font-bold text-white bg-blue-600 hover:bg-blue-700 shadow-sm transition flex items-center gap-2">
                <span>Confirm &amp; Apply</span>
            </button>
        </div>
    </div>
</div>

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
let pendingMode = null;
const checkbox = document.getElementById('subscriptions_enabled');
const modal = document.getElementById('modeAuthModal');
const passwordInput = document.getElementById('adminAuthPassword');
const errorMsg = document.getElementById('modalErrorMsg');
const confirmBtn = document.getElementById('confirmModeBtn');

function promptModeChange(el) {
    pendingMode = el.checked;
    
    // Configure modal text based on target mode
    const heading = document.getElementById('modalHeading');
    const alertBox = document.getElementById('modalAlertBox');
    const iconContainer = document.getElementById('modalIconContainer');
    const icon = document.getElementById('modalIcon');
    
    if (pendingMode) {
        heading.textContent = "Switch to Subscription Mode?";
        iconContainer.className = "w-12 h-12 rounded-xl flex items-center justify-center text-xl shrink-0 bg-blue-100 dark:bg-blue-900/50 text-blue-600 dark:text-blue-400";
        icon.className = "fas fa-lock";
        alertBox.innerHTML = `
            <div class="font-bold text-blue-800 dark:text-blue-300 mb-1">
                <i class="fas fa-lock mr-1"></i> Content Paywalls Will Be Activated
            </div>
            Students and visitors will require an active paid subscription or trial to view lessons. Pricing plans and upgrade links will appear across all navigation bars and lesson cards.
        `;
        confirmBtn.className = "px-5 py-2 rounded-lg text-sm font-bold text-white bg-blue-600 hover:bg-blue-700 shadow-sm transition flex items-center gap-2";
    } else {
        heading.textContent = "Switch to Free Access Mode?";
        iconContainer.className = "w-12 h-12 rounded-xl flex items-center justify-center text-xl shrink-0 bg-emerald-100 dark:bg-emerald-900/50 text-emerald-600 dark:text-emerald-400";
        icon.className = "fas fa-lock-open";
        alertBox.innerHTML = `
            <div class="font-bold text-emerald-800 dark:text-emerald-300 mb-1">
                <i class="fas fa-unlock mr-1"></i> 100% Free Open Learning Mode
            </div>
            All video lessons, documents, and quizzes will be immediately accessible to all students and unauthenticated guests without paywalls, trial barriers, or subscription prompts.
        `;
        confirmBtn.className = "px-5 py-2 rounded-lg text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition flex items-center gap-2";
    }
    
    passwordInput.value = '';
    errorMsg.classList.add('hidden');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    passwordInput.focus();
}

function togglePasswordVisibility(inputId, btn) {
    const input = document.getElementById(inputId);
    if (!input) return;
    const icon = btn.querySelector('i');
    if (input.type === 'password') {
        input.type = 'text';
        if (icon) {
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
        }
    } else {
        input.type = 'password';
        if (icon) {
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
        }
    }
}

function cancelModeModal() {
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    // Revert checkbox to previous state
    checkbox.checked = !pendingMode;
    pendingMode = null;
}

passwordInput.addEventListener('keydown', function(e) {
    if (e.key === 'Enter') {
        e.preventDefault();
        submitModeChange();
    }
});

function submitModeChange() {
    const password = passwordInput.value.trim();
    if (!password) {
        errorMsg.textContent = "Please enter your password to authorize this action.";
        errorMsg.classList.remove('hidden');
        passwordInput.focus();
        return;
    }

    const origBtnHtml = confirmBtn.innerHTML;
    confirmBtn.disabled = true;
    confirmBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1.5"></i> Authorizing...';
    errorMsg.classList.add('hidden');

    fetch("{{ route('admin.platform-settings.toggle-mode') }}", {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            "Accept": "application/json",
            "X-CSRF-TOKEN": "{{ csrf_token() }}",
            "X-Requested-With": "XMLHttpRequest"
        },
        body: JSON.stringify({
            enabled: pendingMode ? 1 : 0,
            password: password
        })
    })
    .then(async response => {
        const data = await response.json();
        if (!response.ok) {
            throw new Error(data.message || 'Authorization failed.');
        }
        return data;
    })
    .then(data => {
        confirmBtn.innerHTML = '<i class="fas fa-check mr-1.5"></i> Applied!';
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            // Update UI elements dynamically
            updateModeUI(data.subscriptions_enabled);
            alert(data.message);
        }, 500);
    })
    .catch(err => {
        confirmBtn.disabled = false;
        confirmBtn.innerHTML = origBtnHtml;
        errorMsg.textContent = err.message || "Incorrect password or authorization error.";
        errorMsg.classList.remove('hidden');
        passwordInput.focus();
    });
}

function updateModeUI(isEnabled) {
    checkbox.checked = isEnabled;
    const container = document.getElementById('modeCardContainer');
    const iconBox = document.getElementById('modeIconBox');
    const icon = document.getElementById('modeIcon');
    const badge = document.getElementById('modeBadge');
    const desc = document.getElementById('modeDescription');
    const toggleText = document.getElementById('modeToggleText');

    toggleText.textContent = isEnabled ? 'Active' : 'Turned Off';

    if (isEnabled) {
        container.className = "rounded-2xl p-5 border transition-all bg-blue-50/70 border-blue-200 dark:bg-blue-950/30 dark:border-blue-800";
        iconBox.className = "w-10 h-10 rounded-xl flex items-center justify-center text-lg shrink-0 mt-0.5 bg-blue-600 text-white shadow-sm";
        icon.className = "fas fa-lock";
        badge.className = "px-2.5 py-0.5 text-xs font-bold rounded-full bg-blue-100 text-blue-800 dark:bg-blue-900/60 dark:text-blue-300";
        badge.textContent = "Subscription Mode";
        desc.innerHTML = '<span class="font-semibold text-blue-700 dark:text-blue-300">Subscriptions Required:</span> Learning content is paywalled and requires an active plan or trial. Pricing pages, cards, and upgrade badges are active across the platform.';
    } else {
        container.className = "rounded-2xl p-5 border transition-all bg-emerald-50/70 border-emerald-200 dark:bg-emerald-950/30 dark:border-emerald-800";
        iconBox.className = "w-10 h-10 rounded-xl flex items-center justify-center text-lg shrink-0 mt-0.5 bg-emerald-600 text-white shadow-sm";
        icon.className = "fas fa-lock-open";
        badge.className = "px-2.5 py-0.5 text-xs font-bold rounded-full bg-emerald-100 text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-300";
        badge.textContent = "Free Access Mode";
        desc.innerHTML = '<span class="font-semibold text-emerald-700 dark:text-emerald-300">Free Access Open:</span> All learning content is free for all users and guests. Pricing links, cards, and paywall badges are deactivated.';
    }
}
</script>
@endsection
