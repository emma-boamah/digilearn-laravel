<!-- Guest Tracking Prompt Modal -->
<div id="guestTrackingModal" class="guest-tracking-modal-backdrop" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="guestModalTitle">
    <div class="guest-tracking-modal-card">
        <button type="button" class="guest-tracking-close-btn" onclick="closeGuestTrackingModal()" aria-label="Close modal">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <line x1="18" y1="6" x2="6" y2="18"></line>
                <line x1="6" y1="6" x2="18" y2="18"></line>
            </svg>
        </button>

        <div class="guest-tracking-icon-wrapper">
            <div class="guest-tracking-icon-circle">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"></path>
                    <circle cx="12" cy="7" r="4"></circle>
                </svg>
            </div>
        </div>

        <h3 id="guestModalTitle" class="guest-tracking-title">Watching is Free!</h3>
        <p id="guestModalMessage" class="guest-tracking-description">
            Sign up or log in for a free account to take notes, save favorite lessons, write comments, and track your quiz progress.
        </p>

        <div class="guest-tracking-features-list">
            <div class="guest-tracking-feature-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" style="color: #10b981;">
                    <polyline points="20 6 9 17 4 12"></polyline>
                </svg>
                <span>Save your personal study notes</span>
            </div>
            <div class="guest-tracking-feature-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" style="color: #10b981;">
                    <polyline points="20 6 9 17 4 12"></polyline>
                </svg>
                <span>Track quiz scores and learning achievements</span>
            </div>
            <div class="guest-tracking-feature-item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" style="color: #10b981;">
                    <polyline points="20 6 9 17 4 12"></polyline>
                </svg>
                <span>Join discussions with students &amp; teachers</span>
            </div>
        </div>

        <div class="guest-tracking-actions">
            <a href="{{ route('register') }}" class="guest-tracking-btn-primary">
                Create Free Account
            </a>
            <a href="{{ route('login') }}" class="guest-tracking-btn-secondary">
                Log In
            </a>
        </div>
    </div>
</div>

<style nonce="{{ request()->attributes->get('csp_nonce') }}">
.guest-tracking-modal-backdrop {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(15, 23, 42, 0.65);
    backdrop-filter: blur(5px);
    -webkit-backdrop-filter: blur(5px);
    z-index: 10050;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1rem;
    animation: guestFadeIn 0.2s ease-out;
}

@keyframes guestFadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}

.guest-tracking-modal-card {
    background: #ffffff;
    border-radius: 20px;
    padding: 2rem;
    max-width: 440px;
    width: 100%;
    position: relative;
    box-shadow: 0 20px 40px -15px rgba(0, 0, 0, 0.3);
    text-align: center;
    transform: translateY(0);
    animation: guestSlideUp 0.25s cubic-bezier(0.16, 1, 0.3, 1);
}

[data-theme="dark"] .guest-tracking-modal-card {
    background: #1e293b;
    border: 1px solid #334155;
    color: #f1f5f9;
}

@keyframes guestSlideUp {
    from { transform: translateY(20px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}

.guest-tracking-close-btn {
    position: absolute;
    top: 1rem;
    right: 1rem;
    background: transparent;
    border: none;
    color: #94a3b8;
    cursor: pointer;
    padding: 0.35rem;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s;
}

.guest-tracking-close-btn:hover {
    color: #334155;
    background: #f1f5f9;
}

[data-theme="dark"] .guest-tracking-close-btn:hover {
    color: #ffffff;
    background: #334155;
}

.guest-tracking-icon-wrapper {
    display: flex;
    justify-content: center;
    margin-bottom: 1rem;
}

.guest-tracking-icon-circle {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    background: #eff6ff;
    color: #2563eb;
    display: flex;
    align-items: center;
    justify-content: center;
}

[data-theme="dark"] .guest-tracking-icon-circle {
    background: #1e3a8a;
    color: #60a5fa;
}

.guest-tracking-title {
    font-size: 1.25rem;
    font-weight: 700;
    color: #0f172a;
    margin-bottom: 0.5rem;
}

[data-theme="dark"] .guest-tracking-title {
    color: #ffffff;
}

.guest-tracking-description {
    font-size: 0.875rem;
    color: #64748b;
    line-height: 1.5;
    margin-bottom: 1.25rem;
}

[data-theme="dark"] .guest-tracking-description {
    color: #94a3b8;
}

.guest-tracking-features-list {
    background: #f8fafc;
    border-radius: 12px;
    padding: 0.875rem 1rem;
    margin-bottom: 1.5rem;
    text-align: left;
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

[data-theme="dark"] .guest-tracking-features-list {
    background: #0f172a;
}

.guest-tracking-feature-item {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    font-size: 0.8125rem;
    color: #334155;
    font-weight: 500;
}

[data-theme="dark"] .guest-tracking-feature-item {
    color: #cbd5e1;
}

.guest-tracking-actions {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.guest-tracking-btn-primary {
    background: #2563eb;
    color: #ffffff;
    font-weight: 600;
    font-size: 0.9375rem;
    padding: 0.75rem 1.25rem;
    border-radius: 10px;
    text-decoration: none;
    transition: background 0.2s;
    display: block;
}

.guest-tracking-btn-primary:hover {
    background: #1d4ed8;
    color: #ffffff;
}

.guest-tracking-btn-secondary {
    background: transparent;
    color: #475569;
    font-weight: 600;
    font-size: 0.875rem;
    padding: 0.65rem 1.25rem;
    border-radius: 10px;
    text-decoration: none;
    border: 1px solid #cbd5e1;
    transition: all 0.2s;
    display: block;
}

[data-theme="dark"] .guest-tracking-btn-secondary {
    border-color: #475569;
    color: #cbd5e1;
}

.guest-tracking-btn-secondary:hover {
    background: #f1f5f9;
}

[data-theme="dark"] .guest-tracking-btn-secondary:hover {
    background: #334155;
}
</style>

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
window.openGuestTrackingModal = function(customMessage) {
    const modal = document.getElementById('guestTrackingModal');
    if (!modal) return;
    if (customMessage) {
        const msgEl = document.getElementById('guestModalMessage');
        if (msgEl) msgEl.textContent = customMessage;
    }
    modal.style.display = 'flex';
};

window.closeGuestTrackingModal = function() {
    const modal = document.getElementById('guestTrackingModal');
    if (modal) modal.style.display = 'none';
};

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        window.closeGuestTrackingModal();
    }
});
</script>
