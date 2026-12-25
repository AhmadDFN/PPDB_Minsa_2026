// P05: encrypted server drafts; form values live only in DOM/request memory.
document.addEventListener('DOMContentLoaded', () => {
    const toolbar = document.getElementById('section-draft-toolbar');
    if (!toolbar) return;
    const state = JSON.parse(toolbar.dataset.state);
    const form = [...document.querySelectorAll('main form[method="POST"], main form[method="post"]')]
        .find(item => item.action === state.form_action);
    if (!form) return;
    const status = document.getElementById('section-draft-status');
    const retry = document.getElementById('section-draft-retry');
    const reload = document.getElementById('section-draft-reload');
    const restore = document.getElementById('section-draft-restore');
    const discard = document.getElementById('section-draft-discard');
    const allowed = new Set(state.allowed_fields);
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!csrf) return;
    const versions = {
        registration_id: state.registration_id,
        data_revision: state.data_revision,
        section_revision: state.section_revision,
    };
    let conflict = state.old_versions && Object.keys(versions).some(key =>
        String(state.old_versions[key]) !== String(versions[key]));
    const restored = !!state.restored || (!!state.old_versions && !conflict);
    let pendingReview = state.pending && !restored;
    let saving = null, timer, dirty = false, leaving = false, interacted = false, failed = false;
    let observed, saved;

    function snapshot() {
        const fields = {};
        for (const input of form.querySelectorAll('input[type="checkbox"]')) {
            if (allowed.has(input.name) && !input.disabled) fields[input.name] = '0';
        }
        for (const [name, value] of new FormData(form)) {
            if (allowed.has(name) && typeof value === 'string') fields[name] = value;
        }
        return fields;
    }
    function setStatus(message, showRetry = false, showReload = false) {
        status.textContent = message;
        retry.hidden = !showRetry;
        reload.hidden = !showReload;
    }
    function addTokens() {
        for (const [key, value] of Object.entries(versions)) {
            const name = '_draft_' + key;
            let input = form.querySelector('input[name="' + name + '"]');
            if (!input) {
                input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                form.append(input);
            }
            input.value = String(value);
        }
    }
    async function change(method, fields) {
        const payload = {data_revision: versions.data_revision, section_revision: versions.section_revision};
        if (method === 'PUT') payload.fields = fields;
        const controller = new AbortController();
        const deadline = setTimeout(() => controller.abort(), 12000);
        try {
            const response = await fetch(state.url, {
                method, credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                signal: controller.signal,
                headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf},
                body: JSON.stringify(payload),
            });
            if ([409, 401, 403, 419, 404].includes(response.status)) {
                conflict = true;
                setStatus('Isian ini berubah di tempat lain, atau Anda sudah keluar. Muat ulang sebelum menyimpan.', false, true);
                return null;
            }
            if (!response.ok) throw new Error('draft request failed');
            const reply = await response.json();
            if (reply.registration_id !== state.registration_id || !Number.isInteger(reply.section_revision)) throw new Error('invalid reply');
            versions.data_revision = reply.data_revision;
            versions.section_revision = reply.section_revision;
            addTokens();
            return reply;
        } finally {
            clearTimeout(deadline);
        }
    }
    function schedule() {
        clearTimeout(timer);
        if (pendingReview || conflict || leaving || !dirty) return;
        if (!navigator.onLine) {
            setStatus('Tidak ada internet. Isian terbaru belum tersimpan.', true);
            return;
        }
        timer = setTimeout(saveDraft, 1000);
    }
    function inspect() {
        if (leaving || !interacted || pendingReview || conflict) return;
        const current = JSON.stringify(snapshot());
        if (current === observed) return;
        observed = current;
        dirty = current !== saved;
        if (dirty) {
            setStatus('Menyimpan sementara…');
            schedule();
        }
    }
    async function saveDraft() {
        if (saving || leaving || conflict || pendingReview || !dirty) return;
        if (!navigator.onLine) {
            setStatus('Tidak ada internet. Isian terbaru belum tersimpan.', true);
            return;
        }
        const fields = snapshot();
        const sent = JSON.stringify(fields);
        failed = false;
        setStatus('Menyimpan sementara…');
        saving = change('PUT', fields);
        try {
            const reply = await saving;
            if (!reply) return;
            saved = sent;
            observed = JSON.stringify(snapshot());
            dirty = observed !== saved;
            setStatus(dirty ? 'Menyimpan sementara…' : 'Tersimpan sementara. Tekan Simpan kalau halaman ini sudah selesai.');
        } catch {
            failed = true;
            setStatus('Belum bisa tersimpan sementara. Coba lagi, atau tekan Muat ulang.', true, true);
        } finally {
            saving = null;
            if (dirty && !failed && !conflict) schedule();
        }
    }
    addTokens();
    observed = saved = JSON.stringify(snapshot());
    if (conflict) setStatus('Formulir ini sudah berubah. Muat ulang sebelum menyimpan.', false, true);
    else if (pendingReview) setStatus('Ada isian yang belum sempat disimpan. Pulihkan atau buang dulu.');
    else if (restored) setStatus(state.base_revision !== state.data_revision ? 'Isian ini dari versi lama. Periksa semuanya sebelum menyimpan.' : (state.restored ? 'Isian sudah dipulihkan. Periksa, lalu tekan Simpan.' : 'Isian di halaman ini belum tersimpan. Perbaiki yang ditandai, lalu tekan Simpan.'));
    else setStatus('Isian tersimpan sementara sendiri selama Anda mengetik.');
    for (const event of ['input', 'change', 'pointerup', 'keydown']) {
        form.addEventListener(event, () => {
            interacted = true;
            setTimeout(inspect, 0);
        });
    }
    const observer = setInterval(inspect, 650);
    window.addEventListener('pagehide', () => { leaving = true; clearInterval(observer); clearTimeout(timer); });
    window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
    window.addEventListener('offline', () => { if (dirty) setStatus('Tidak ada internet. Isian terbaru belum tersimpan.', true); });
    window.addEventListener('online', () => { if (dirty && !conflict && !pendingReview) schedule(); });
    retry.addEventListener('click', () => { failed = false; inspect(); saveDraft(); });
    restore?.addEventListener('click', event => {
        if ((dirty || interacted) && !window.confirm('Pulihkan isian yang tersimpan sementara? Yang baru Anda ketik di halaman ini akan diganti.')) event.preventDefault();
    });
    if (discard && !conflict) {
        discard.hidden = false;
        discard.addEventListener('click', async () => {
            if (saving || !window.confirm('Buang isian yang tersimpan sementara? Data yang sudah disimpan tetap utuh.')) return;
            discard.disabled = true;
            saving = change('DELETE');
            try {
                if (await saving) {
                    leaving = true;
                    location.assign(reload.href);
                }
            } catch {
                setStatus('Belum terhapus. Muat ulang untuk memeriksanya.', false, true);
            } finally {
                saving = null;
                discard.disabled = false;
            }
        });
    }
    let allowSubmit = false;
    form.addEventListener('submit', async event => {
        if (allowSubmit) return;
        clearTimeout(timer);
        if (pendingReview || conflict || failed) {
            event.preventDefault();
            setStatus(pendingReview ? 'Pulihkan atau buang dulu isian yang tertunda, lalu simpan.' : 'Belum bisa disimpan. Coba lagi atau muat ulang halaman.', failed, conflict || failed);
            return;
        }
        if (saving) {
            event.preventDefault();
            const submitter = event.submitter;
            try { await saving; } catch { return; }
            if (conflict || failed) return;
            addTokens();
            allowSubmit = true;
            leaving = true;
            form.requestSubmit(submitter);
            allowSubmit = false;
        } else {
            leaving = true;
            addTokens();
        }
    });
    window.addEventListener('beforeunload', event => {
        if (!leaving && (dirty || saving)) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
});
