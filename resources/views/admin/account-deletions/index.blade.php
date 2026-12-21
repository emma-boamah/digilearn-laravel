@extends('layouts.admin')

@section('title', 'Account Deletion Requests')

@section('content')
<div class="p-6 max-w-6xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <div>
            <a href="{{ route('admin.tutors.index') }}" class="text-sm text-blue-600 dark:text-blue-400 font-medium hover:underline flex items-center gap-1 mb-1">
                <i class="fas fa-arrow-left"></i> Back to Tutor Management
            </a>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Account &amp; Profile Deletion Requests</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Review and execute user-submitted deletion requests with super-admin password verification.</p>
        </div>
    </div>

    @if(session('success'))
        <div class="bg-emerald-100 border border-emerald-300 text-emerald-800 px-4 py-3 rounded-lg mb-6 flex items-center">
            <i class="fas fa-check-circle mr-2"></i> {{ session('success') }}
        </div>
    @endif

    @if(session('info'))
        <div class="bg-blue-100 border border-blue-300 text-blue-800 px-4 py-3 rounded-lg mb-6 flex items-center">
            <i class="fas fa-info-circle mr-2"></i> {{ session('info') }}
        </div>
    @endif

    @if(session('error'))
        <div class="bg-red-100 border border-red-300 text-red-800 px-4 py-3 rounded-lg mb-6 flex items-center">
            <i class="fas fa-exclamation-triangle mr-2"></i> {{ session('error') }}
        </div>
    @endif

    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                <thead class="bg-gray-50 dark:bg-gray-900/50">
                    <tr>
                        <th class="px-5 py-3.5 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">User / Email</th>
                        <th class="px-5 py-3.5 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Scope</th>
                        <th class="px-5 py-3.5 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Reason</th>
                        <th class="px-5 py-3.5 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Status</th>
                        <th class="px-5 py-3.5 text-right text-xs font-semibold text-gray-500 uppercase tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-700 text-sm">
                    @forelse($requests as $req)
                        <tr>
                            <td class="px-5 py-4">
                                <div class="font-semibold text-gray-900 dark:text-white">{{ $req->user->name ?? 'Unmatched / Soft-Deleted User' }}</div>
                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ $req->email }}</div>
                                <div class="text-xs text-gray-400 mt-0.5">Submitted {{ $req->created_at->diffForHumans() }}</div>
                            </td>
                            <td class="px-5 py-4">
                                @if($req->scope === 'tutor_profile')
                                    <span class="px-2.5 py-1 text-xs font-semibold rounded-full bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">Tutor Profile Only</span>
                                @else
                                    <span class="px-2.5 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300">Full Account</span>
                                @endif
                            </td>
                            <td class="px-5 py-4 max-w-xs text-xs text-gray-600 dark:text-gray-300">
                                {{ $req->reason ?: '—' }}
                            </td>
                            <td class="px-5 py-4">
                                @if($req->status === 'pending')
                                    <span class="px-2.5 py-1 text-xs font-bold rounded-full bg-blue-100 text-blue-800">Pending</span>
                                @elseif($req->status === 'completed')
                                    <span class="px-2.5 py-1 text-xs font-bold rounded-full bg-emerald-100 text-emerald-800">Completed</span>
                                @else
                                    <span class="px-2.5 py-1 text-xs font-bold rounded-full bg-gray-100 text-gray-700">Closed</span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-right">
                                @if($req->status === 'pending')
                                    <div class="inline-flex items-center gap-2">
                                        <button
                                            type="button"
                                            data-open-req-process
                                            data-action="{{ route('admin.account-deletions.process', $req->id) }}"
                                            data-email="{{ $req->email }}"
                                            data-scope="{{ $req->scope === 'tutor_profile' ? 'Tutor Profile Only' : 'Full Account' }}"
                                            class="px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white text-xs font-bold rounded-lg transition"
                                        >
                                            Execute Deletion
                                        </button>
                                        <form method="POST" action="{{ route('admin.account-deletions.reject', $req->id) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="px-3 py-1.5 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 text-xs font-semibold rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                                Close
                                            </button>
                                        </form>
                                    </div>
                                @else
                                    <span class="text-xs text-gray-400">
                                        {{ $req->processed_at ? $req->processed_at->format('M d, Y') : 'Processed' }}
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-10 text-center text-gray-500 dark:text-gray-400">
                                No account deletion requests submitted yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-4">
        {{ $requests->links() }}
    </div>
</div>

<!-- Super-Admin Process Modal -->
<div id="reqProcessModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-gray-900/75 backdrop-blur-sm">
    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-md border border-gray-200 dark:border-gray-700 p-6">
        <h3 class="text-lg font-bold text-red-600 dark:text-red-400 mb-2">Confirm Deletion Execution</h3>
        <p id="reqProcessDesc" class="text-sm text-gray-600 dark:text-gray-300 mb-4"></p>
        <form id="reqProcessForm" method="POST" action="#">
            @csrf
            <div class="mb-4">
                <label for="reqAdminPassword" class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                    Super-Admin Password or Recovery Code
                </label>
                <input type="password" id="reqAdminPassword" name="admin_password" required autocomplete="current-password"
                    class="w-full px-3 py-2 text-sm rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white">
            </div>
            <div class="flex justify-end gap-3">
                <button type="button" id="reqProcessCancel" class="px-4 py-2 text-xs font-semibold rounded-xl border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200">Cancel</button>
                <button type="submit" class="px-4 py-2 text-xs font-bold rounded-xl bg-red-600 hover:bg-red-700 text-white">Execute Deletion</button>
            </div>
        </form>
    </div>
</div>

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
    document.addEventListener('DOMContentLoaded', () => {
        const reqModal = document.getElementById('reqProcessModal');
        const reqForm = document.getElementById('reqProcessForm');
        const reqDesc = document.getElementById('reqProcessDesc');

        document.querySelectorAll('[data-open-req-process]').forEach((btn) => {
            btn.addEventListener('click', () => {
                reqForm.action = btn.dataset.action;
                reqDesc.textContent = `Execute "${btn.dataset.scope}" deletion for ${btn.dataset.email}? This action cannot be undone.`;
                document.getElementById('reqAdminPassword').value = '';
                reqModal.classList.remove('hidden');
            });
        });

        document.getElementById('reqProcessCancel')?.addEventListener('click', () => {
            reqModal.classList.add('hidden');
        });
        reqModal?.addEventListener('click', (e) => {
            if (e.target === reqModal) {
                reqModal.classList.add('hidden');
            }
        });
    });
</script>
@endsection
