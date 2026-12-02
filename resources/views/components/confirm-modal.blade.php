<div id="rf-confirm-modal" class="rf-modal-backdrop" style="display: none;" role="dialog" aria-modal="true"
    aria-labelledby="rf-confirm-title" aria-describedby="rf-confirm-desc">
    <div class="rf-modal-dialog" style="max-width: 32rem;">
        <h2 id="rf-confirm-title" class="h4 fw-bold mb-3">Konfirmasi tindakan</h2>
        <p id="rf-confirm-desc" class="small rf-text-muted lh-base mb-4" style="white-space: pre-line;"></p>
        <div class="d-flex flex-wrap gap-2">
            <button id="rf-confirm-submit" type="button" class="rf-btn-primary">Ya, Lanjutkan</button>
            <button id="rf-confirm-cancel" type="button" class="rf-btn-secondary">Batal</button>
        </div>
    </div>
</div>

@once
    @push('scripts')
        <script>
            (function() {
                const modal = document.getElementById('rf-confirm-modal');
                const titleEl = document.getElementById('rf-confirm-title');
                const descEl = document.getElementById('rf-confirm-desc');
                const submitBtn = document.getElementById('rf-confirm-submit');
                const cancelBtn = document.getElementById('rf-confirm-cancel');
                let activeFormId = null;

                document.querySelectorAll('[data-confirm-form]').forEach((trigger) => {
                    trigger.addEventListener('click', () => {
                        activeFormId = trigger.getAttribute('data-confirm-form');
                        const form = activeFormId ? document.getElementById(activeFormId) : null;

                        if (form && form.checkValidity && !form.reportValidity()) {
                            return;
                        }

                        const actionInputId = trigger.getAttribute('data-action-input');
                        const actionVal = trigger.getAttribute('data-action-value');
                        if (actionInputId && actionVal !== null) {
                            const input = document.getElementById(actionInputId);
                            if (input) input.value = actionVal;
                        }

                        const expiryId = trigger.getAttribute('data-expiry-input');
                        if (expiryId) {
                            const expiryInput = document.getElementById(expiryId);
                            if (expiryInput) {
                                expiryInput.disabled = trigger.getAttribute('data-enable-expiry') !== '1';
                            }
                        }

                        titleEl.textContent = trigger.getAttribute('data-modal-title') || 'Konfirmasi tindakan';
                        descEl.textContent = trigger.getAttribute('data-modal-description') || '';
                        submitBtn.textContent = trigger.getAttribute('data-confirm-label') || 'Ya, Lanjutkan';

                        const dangerStyle = trigger.getAttribute('data-confirm-danger') === '1';
                        submitBtn.className = dangerStyle ? 'rf-btn-danger' : 'rf-btn-primary';

                        modal.style.display = 'flex';
                        cancelBtn.focus();
                    });
                });

                function closeModal() {
                    modal.style.display = 'none';
                    activeFormId = null;
                }

                if (cancelBtn && modal && submitBtn) {
                    cancelBtn.addEventListener('click', closeModal);
                    modal.addEventListener('click', (e) => {
                        if (e.target === modal) closeModal();
                    });
                    document.addEventListener('keydown', (e) => {
                        if (e.key === 'Escape' && modal.style.display === 'flex') closeModal();
                    });
                    submitBtn.addEventListener('click', () => {
                        const form = activeFormId ? document.getElementById(activeFormId) : null;
                        if (form) form.requestSubmit ? form.requestSubmit() : form.submit();
                    });
                }
            })();
        </script>
    @endpush
@endonce
