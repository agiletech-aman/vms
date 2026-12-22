{{-- Confirmation modal used instead of the browser confirm(): await window.amConfirm('Close FIRE-00012?') --}}
<div class="modal fade am-modal" id="amConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="ri-close-circle-line text-danger me-1"></i> <span id="amConfirmTitle">Close Alert</span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cancel"></button>
            </div>
            <div class="modal-body" id="amConfirmMsg"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="amConfirmOk">Yes, Close</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
window.amConfirm = function (message, title = 'Close Alert', okText = 'Yes, Close') {
    return new Promise(resolve => {
        const el = document.getElementById('amConfirmModal');
        const modal = bootstrap.Modal.getOrCreateInstance(el);
        const ok = document.getElementById('amConfirmOk');
        let answer = false;
        document.getElementById('amConfirmMsg').textContent = message;
        document.getElementById('amConfirmTitle').textContent = title;
        ok.textContent = okText;
        ok.onclick = () => { answer = true; modal.hide(); };
        el.addEventListener('hidden.bs.modal', () => resolve(answer), { once: true });
        modal.show();
    });
};
</script>
@endpush
