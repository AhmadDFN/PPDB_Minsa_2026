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
                setStatus('Versi berubah atau sesi berakhir. Muat ulang sebelum menyimpan.', false, true);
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
            setStatus('Offline - perubahan belum tersimpan di server.', true);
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
            setStatus('Perubahan menunggu autosave...');
            schedule();
        }
    }
    async function saveDraft() {
        if (saving || leaving || conflict || pendingReview || !dirty) return;
        if (!navigator.onLine) {
            setStatus('Offline - perubahan belum tersimpan di server.', true);
            return;
        }
        const fields = snapshot();
        const sent = JSON.stringify(fields);
        failed = false;
        setStatus('Menyimpan draf ke server...');
        saving = change('PUT', fields);
        try {
            const reply = await saving;
            if (!reply) return;
            saved = sent;
            observed = JSON.stringify(snapshot());
            dirty = observed !== saved;
            setStatus(dirty ? 'Perubahan baru menunggu autosave...' : 'Draf tersimpan di server. Klik Simpan untuk mengesahkan isian formulir.');
        } catch {
            failed = true;
            setStatus('Autosave belum terkonfirmasi. Coba lagi atau muat ulang untuk memeriksa draf.', true, true);
        } finally {
            saving = null;
            if (dirty && !failed && !conflict) schedule();
        }
    }
    addTokens();
    observed = saved = JSON.stringify(snapshot());
    if (conflict) setStatus('Versi formulir telah berubah. Muat ulang sebelum menyimpan.', false, true);
    else if (pendingReview) setStatus('Draf tersedia. Pulihkan atau buang sebelum menyimpan.');
    else if (restored) setStatus(state.base_revision !== state.data_revision ? 'Draf berasal dari versi lama. Tinjau semua isian sebelum menyimpan.' : 'Tinjau isian yang dipulihkan, lalu klik Simpan.');
    else setStatus('Autosave siap. Simpan manual tetap tersedia.');
    for (const event of ['input', 'change', 'pointerup', 'keydown']) {
        form.addEventListener(event, () => {
            interacted = true;
            setTimeout(inspect, 0);
        });
    }
    const observer = setInterval(inspect, 650);
    window.addEventListener('pagehide', () => { leaving = true; clearInterval(observer); clearTimeout(timer); });
    window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
    window.addEventListener('offline', () => { if (dirty) setStatus('Offline - perubahan belum tersimpan di server.', true); });
    window.addEventListener('online', () => { if (dirty && !conflict && !pendingReview) schedule(); });
    retry.addEventListener('click', () => { failed = false; inspect(); saveDraft(); });
    restore?.addEventListener('click', event => {
        if ((dirty || interacted) && !window.confirm('Pulihkan draf server dan ganti isian yang belum disimpan di halaman ini?')) event.preventDefault();
    });
    if (discard && !conflict) {
        discard.hidden = false;
        discard.addEventListener('click', async () => {
            if (saving || !window.confirm('Buang draf otomatis ini? Data yang sudah disimpan manual tetap utuh.')) return;
            discard.disabled = true;
            saving = change('DELETE');
            try {
                if (await saving) {
                    leaving = true;
                    location.assign(reload.href);
                }
            } catch {
                setStatus('Penghapusan belum terkonfirmasi. Muat ulang untuk memeriksa draf.', false, true);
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
            setStatus(pendingReview ? 'Pulihkan atau buang draf sebelum menyimpan.' : 'Periksa versi draf sebelum menyimpan.', failed, conflict || failed);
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
