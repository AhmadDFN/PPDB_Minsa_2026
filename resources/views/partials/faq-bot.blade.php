{{-- Bot tanya jawab: tombol mengambang, jendela kecil di laptop, layar penuh di HP. --}}
<style>
    .faq-bot-open, .faq-bot button { cursor: pointer; font: inherit; }
    .faq-bot-open { align-items: center; background: #047857; border: 0; border-radius: 999px; bottom: calc(1rem + env(safe-area-inset-bottom)); box-shadow: 0 8px 24px rgb(0 0 0 / .3); color: #fff; display: flex; font-weight: 700; gap: .5rem; min-height: 3rem; padding: .75rem 1.15rem; position: fixed; right: 1rem; z-index: 40; }
    .faq-bot-open:hover { background: #065f46; }
    .faq-bot-open[hidden], .faq-bot[hidden] { display: none; }
    .faq-bot { background: var(--color-surface); border: 1px solid var(--color-border-strong); border-radius: 1rem; bottom: 1rem; box-shadow: 0 16px 48px rgb(0 0 0 / .35); color: var(--color-text-primary); display: flex; flex-direction: column; font-size: .9375rem; height: min(34rem, calc(100dvh - 2rem)); line-height: 1.5; overflow: hidden; position: fixed; right: 1rem; width: 23.5rem; z-index: 60; }
    .faq-bot :focus-visible, .faq-bot-open:focus-visible { outline: 3px solid var(--text-color-amber-400); outline-offset: 2px; }
    .faq-bot-head { align-items: center; background: #065f46; color: #fff; display: flex; gap: .75rem; justify-content: space-between; padding: .6rem .6rem .6rem 1rem; }
    .faq-bot-head h2 { font-size: 1rem; font-weight: 700; margin: 0; }
    .faq-bot-close { align-items: center; background: rgb(255 255 255 / .15); border: 0; border-radius: .6rem; color: #fff; display: flex; font-weight: 700; gap: .35rem; min-height: 2.75rem; padding: 0 .85rem; }
    .faq-bot-log { display: flex; flex: 1; flex-direction: column; gap: .6rem; overflow-y: auto; overscroll-behavior: contain; padding: 1rem; }
    .faq-bot-msg { border-radius: .9rem; margin: 0; max-width: 88%; overflow-wrap: anywhere; padding: .6rem .85rem; }
    .faq-bot-msg.bot { align-self: flex-start; background: var(--color-elevated); border-bottom-left-radius: .2rem; }
    .faq-bot-msg.me { align-self: flex-end; background: #047857; color: #fff; border-bottom-right-radius: .2rem; }
    .faq-bot-options { display: flex; flex-wrap: wrap; gap: .5rem; }
    .faq-bot-options button { background: transparent; border: 1px solid var(--text-color-emerald-400); border-radius: 999px; color: var(--text-color-emerald-800); font-size: .875rem; min-height: 2.75rem; padding: .4rem .9rem; text-align: left; }
    .faq-bot-options button:hover { background: rgb(52 211 153 / .12); }
    .faq-bot-form { border-top: 1px solid var(--color-border-dark); display: flex; gap: .5rem; padding: .75rem; padding-bottom: calc(.75rem + env(safe-area-inset-bottom)); }
    .faq-bot-form input { background: var(--color-surface); border: 1px solid var(--color-gray-400); border-radius: .6rem; color: var(--color-text-primary); flex: 1; font-size: 1rem; min-height: 2.75rem; min-width: 0; padding: 0 .8rem; }
    .faq-bot-form input::placeholder { color: var(--color-text-muted); }
    .faq-bot-form button { background: #047857; border: 0; border-radius: .6rem; color: #fff; font-weight: 700; min-height: 2.75rem; padding: 0 1rem; }
    @media (max-width: 640px) {
        .faq-bot { border: 0; border-radius: 0; height: 100dvh; inset: 0; width: auto; }
        body:has(.faq-bot:not([hidden])) { overflow: hidden; }
    }
</style>

<button type="button" id="faq-bot-open" class="faq-bot-open" aria-controls="faq-bot" aria-expanded="false" hidden>
    <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h8M8 14h5M21 12a8 8 0 01-8 8H4l2-3a8 8 0 1115-5z" /></svg>
    Tanya {{ \App\Models\SystemSetting::getShortName() }}
</button>

<section id="faq-bot" class="faq-bot" role="dialog" aria-labelledby="faq-bot-title" hidden>
    <div class="faq-bot-head">
        <h2 id="faq-bot-title">Tanya {{ \App\Models\SystemSetting::getShortName() }}</h2>
        <button type="button" id="faq-bot-close" class="faq-bot-close"><span aria-hidden="true">&times;</span> Tutup</button>
    </div>
    <div id="faq-bot-log" class="faq-bot-log" role="log" aria-live="polite" tabindex="0" aria-label="Percakapan">
        <p class="faq-bot-msg bot">Assalamu’alaikum. Saya menjawab pertanyaan umum tentang pendaftaran di MIN 1 Kota Madiun. Pilih pertanyaan atau tulis sendiri.</p>
        <div class="faq-bot-options">
            @foreach (['Kapan pendaftaran dibuka?', 'Dokumen apa saja yang perlu disiapkan?', 'Bagaimana alur mendaftar?', 'Berapa biaya pendaftaran?'] as $sample)
                <button type="button" data-question>{{ $sample }}</button>
            @endforeach
        </div>
    </div>
    <form id="faq-bot-form" class="faq-bot-form">
        <input id="faq-bot-input" type="text" maxlength="200" required autocomplete="off" enterkeyhint="send" aria-label="Tulis pertanyaan" placeholder="Tulis pertanyaan…">
        <button type="submit">Kirim</button>
    </form>
</section>

<script>
    (function () {
        const opener = document.getElementById('faq-bot-open');
        const panel = document.getElementById('faq-bot');
        const log = document.getElementById('faq-bot-log');
        const form = document.getElementById('faq-bot-form');
        const input = document.getElementById('faq-bot-input');
        let busy = false;

        const toggle = (open) => {
            panel.hidden = !open;
            opener.hidden = open;
            opener.setAttribute('aria-expanded', String(open));
            if (!open) return opener.focus();
            // On a phone the keyboard would cover the sample questions.
            (matchMedia('(max-width: 640px)').matches ? document.getElementById('faq-bot-close') : input).focus();
        };

        const say = (text, who) => {
            const message = document.createElement('p');
            message.className = `faq-bot-msg ${who}`;
            message.textContent = text;
            log.append(message);
            message.scrollIntoView({ block: 'nearest' });
            return message;
        };

        const ask = async (question) => {
            if (busy || question.trim() === '') return;
            busy = true;
            say(question, 'me');
            const reply = say('Mencari jawaban…', 'bot');
            try {
                const response = await fetch(@js(route('faq.answer')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                    body: JSON.stringify({ question }),
                });
                if (response.status === 429) {
                    reply.textContent = 'Terlalu banyak pertanyaan. Tunggu satu menit, lalu coba lagi.';
                } else if (response.status === 419) {
                    reply.textContent = 'Halaman sudah terlalu lama terbuka. Muat ulang halaman, lalu tanyakan lagi.';
                } else if (!response.ok) {
                    throw new Error(String(response.status));
                } else {
                    const result = await response.json();
                    reply.textContent = result.answer;
                    if (result.related.length > 0) {
                        const options = document.createElement('div');
                        options.className = 'faq-bot-options';
                        options.append(...result.related.map((text) => {
                            const option = document.createElement('button');
                            option.type = 'button';
                            option.dataset.question = '';
                            option.textContent = text;
                            return option;
                        }));
                        log.append(options);
                    }
                }
            } catch (error) {
                reply.textContent = 'Jawaban belum dapat dimuat. Periksa sambungan internet, atau hubungi PTSP lewat WhatsApp 0851-9591-5994.';
            }
            log.scrollTop = log.scrollHeight;
            busy = false;
        };

        opener.addEventListener('click', () => toggle(true));
        document.getElementById('faq-bot-close').addEventListener('click', () => toggle(false));
        panel.addEventListener('keydown', (event) => { if (event.key === 'Escape') toggle(false); });
        log.addEventListener('click', (event) => {
            const option = event.target.closest('[data-question]');
            if (option) ask(option.textContent);
        });
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            if (busy) return;
            const question = input.value;
            input.value = '';
            ask(question);
        });
        opener.hidden = false;
    })();
</script>
