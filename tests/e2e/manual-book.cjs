// Jalankan dari akar repositori: .\tests\e2e\run.ps1 -ManualBook
const { chromium } = require('playwright');
const { expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const assert = require('node:assert/strict');

const baseURL = process.env.E2E_BASE_URL;
assert.equal(baseURL, 'http://127.0.0.1:8765');
assert.equal(process.env.OTP_DRIVER, '"null"');
const fixture = JSON.parse(fs.readFileSync(process.env.E2E_FIXTURE_PATH));
const assets = path.resolve(__dirname, '../../docs/manual-book/assets');
const U = '01-user/',
    A = '02-admin/',
    S = '03-superadmin/';
for (const role of [U, A, S])
    fs.mkdirSync(path.join(assets, role), { recursive: true });

const fill = async (page, name, value) => {
    const field = page.locator(`[name="${name}"]`).first();
    if ((await field.getAttribute('type')) === 'hidden') return;
    await expect(field, `Kolom ${name}`).toBeVisible();
    const tag = await field.evaluate((element) => element.tagName);
    if (tag === 'SELECT') await field.selectOption(String(value));
    else if ((await field.getAttribute('type')) === 'radio')
        await page.locator(`[name="${name}"][value="${value}"]`).check();
    else await field.fill(String(value));
};
const chooseRegion = async (page, prefix = '') => {
    for (const [suffix, code] of [
        ['province_code', '35'],
        ['city_code', '3577'],
        ['district_code', '357701'],
        ['village_code', '3577010001'],
    ]) {
        const select = page.locator(`select[name="${prefix}${suffix}"]`);
        await expect(select.locator(`option[value="${code}"]`)).toBeAttached();
        await select.selectOption(code);
    }
};
const save = async (page, nextPath) => {
    await page.locator('button[name="nav_action"][value="next"]').click();
    await expect(page).toHaveURL(new RegExp(nextPath));
};

async function shot(page, name, element) {
    await page.evaluate(() => document.fonts.ready);
    if (!element)
        await page.evaluate(() =>
            window.scrollTo({ top: 0, behavior: 'instant' }),
        );
    const target = element || page;
    await target.screenshot({
        path: path.join(assets, name + '.png'),
        animations: 'disabled',
        ...(element ? {} : { fullPage: true }),
        maskColor: '#536779',
        mask: await page
            .locator(
                'input[name$="nik"]:visible,input[name="family_card_number"]:visible',
            )
            .all()
            .then(async (fields) => {
                const populated = [];
                for (const field of fields)
                    if (await field.inputValue()) populated.push(field);
                return populated;
            }),
    });
    console.log(name);
}

async function login(page, staff) {
    await fill(
        page,
        staff ? 'email' : 'nik',
        staff ? fixture[staff + '_email'] : fixture.applicant_nik,
    );
    await fill(page, 'password', fixture.password);
    await page.locator('form[action$="/login"] button[type=submit]').click();
    await expect(page).toHaveURL(/dashboard$/);
}

async function evidence(page, endpoint, image) {
    await page.goto('/pendaftar/dashboard');
    await page.locator('form[action$="/pdf/' + endpoint + '"] button').click();
    const link = page.getByRole('link', { name: 'Unduh PDF' }).first();
    await shot(
        page,
        U + image + '-unduh',
        link.locator('xpath=ancestor::div[h3][1]'),
    );
    const download = page.waitForEvent('download');
    await link.click();
    const pdf = path.join(
        path.dirname(process.env.E2E_FIXTURE_PATH),
        endpoint + '.pdf',
    );
    await (await download).saveAs(pdf);
    assert.equal(fs.readFileSync(pdf).subarray(0, 4).toString(), '%PDF');
    // Pada kedua PDF dari fixture ini, ringkasan keluarga dan QR berada di halaman kedua.
    const qrPage = 2;
    execFileSync('pdftoppm', [
        '-f',
        String(qrPage),
        '-l',
        String(qrPage),
        '-singlefile',
        '-r',
        '135',
        '-png',
        pdf,
        path.join(assets, U + image + '-qr'),
    ]);
    execFileSync('pdftoppm', [
        '-f',
        '1',
        '-l',
        '1',
        '-singlefile',
        '-r',
        '135',
        '-png',
        pdf,
        path.join(assets, U + image),
    ]);
}

// Lampiran latihan tanpa data kependudukan atau potret anak sungguhan.
async function sample(page, title, revision = false) {
    const data = await page.evaluate(
        ({ title, revision }) => {
            const c = document.createElement('canvas');
            c.width = 720;
            c.height = 500;
            const ctx = c.getContext('2d');
            ctx.fillStyle = '#faf9f5';
            ctx.fillRect(0, 0, 720, 500);
            ctx.fillStyle = '#275752';
            ctx.fillRect(0, 0, 720, 12);
            ctx.font = '20px Arial';
            ctx.fillText('LAMPIRAN CONTOH  /  PANDUAN PPDB', 42, 85);
            ctx.font = 'bold 32px Arial';
            ctx.fillText(title, 42, 190);
            ctx.font = '24px Arial';
            ctx.fillText('Siti Rahmawati', 42, 265);
            ctx.font = '18px Arial';
            ctx.fillText(
                revision
                    ? 'Salinan latihan yang diperbarui'
                    : 'Contoh untuk latihan pengisian',
                42,
                365,
            );
            return c.toDataURL('image/png').split(',')[1];
        },
        { title, revision },
    );
    return {
        name: title.toLowerCase().replace(/ /g, '-') + '.png',
        mimeType: 'image/png',
        buffer: Buffer.from(data, 'base64'),
    };
}

async function main(browser) {
    const makePage = () =>
        browser.newPage({
            baseURL,
            viewport: { width: 1536, height: 990 },
            reducedMotion: 'reduce',
        });
    const page = await makePage();
    await page.goto('/');
    await shot(page, U + '01-beranda', page.locator('#beranda'));
    await shot(page, U + '02-jalur', page.locator('#program'));
    await page.goto('/daftar');
    await shot(page, U + '03-daftar');
    await fill(page, 'nik', '3577000000000998');
    await fill(page, 'full_name', 'Nabila Putri');
    await fill(page, 'phone', '080000000098');
    await page.locator('[name=consent]').check();
    await page.locator('form[action$="/daftar"] button[type=submit]').click();
    await expect(page).toHaveURL(/aktivasi$/);
    await page.reload();
    await shot(page, U + '04-aktivasi');
    await page.goto('/login');
    await shot(page, U + '05-masuk');
    await login(page);
    await page.goto('/pendaftar/biodata');
    for (const [name, value] of Object.entries({
        full_name: fixture.applicant_name,
        gender: 'P',
        birth_place: 'Madiun',
        birth_date: '2019-05-10',
        student_phone: '080000000001',
        nisn: '1234567890',
        family_card_number: '1111111111111111',
        religion: 'Islam',
        child_order: '2',
        siblings_count: '1',
        hobby: 'Membaca',
        aspiration: 'Guru/Dosen',
        residence_status: 'Rumah orang tua',
        travel_time: '10 - 19 menit',
        transportation: 'Jalan Kaki',
        social_assistance_number: 'Tidak Ada',
    }))
        await fill(page, name, value);
    await shot(page, U + '06-biodata');
    await save(page, '/pendaftar/alamat');

    for (const [name, value] of Object.entries({
        address_line: 'Jalan Melati Nomor 12',
        rt: '01',
        rw: '02',
        kelurahan: 'Kartoharjo',
        kecamatan: 'Kartoharjo',
        city: 'Kota Madiun',
        province: 'Jawa Timur',
        postal_code: '63117',
        distance_to_school_km: '1.5',
    }))
        await fill(page, name, value);
    await chooseRegion(page);
    await shot(page, U + '07-alamat');
    await save(page, '/pendaftar/orang-tua');

    for (const [prefix, index] of [
        ['father', '2'],
        ['mother', '3'],
    ]) {
        const data = {
            name: index === '2' ? 'Budi Santoso' : 'Dewi Lestari',
            nik: `${index.repeat(16)}`,
            birth_place: 'Madiun',
            birth_date: '1985-01-01',
            status_label: 'Masih Hidup',
            education: 'SMA/Sederajat',
            occupation: 'Wiraswasta',
            monthly_income: '2.500.001 - 3.500.000',
            phone: '080000000002',
            residence: 'Madiun',
            address_line: 'Jalan Melati Nomor 12',
            rt: '01',
            rw: '02',
            province: 'Jawa Timur',
            city: 'Kota Madiun',
            kecamatan: 'Kartoharjo',
            kelurahan: 'Kartoharjo',
            postal_code: '63117',
            residence_status: 'Rumah Orangtua',
        };
        for (const [name, value] of Object.entries(data))
            await fill(page, `${prefix}_${name}`, value);
        await chooseRegion(page, `${prefix}_`);
    }
    await shot(page, U + '08-orang-tua');
    await save(page, '/pendaftar/pendidikan');
    await page.locator('[name="education_level"][value="ra"]').check();
    for (const [name, value] of Object.entries({
        school_name: 'RA Tunas Ilmu',
        npsn: '12345678',
        city: 'Kota Madiun',
    }))
        await fill(page, name, value);
    await shot(page, U + '09-pendidikan');
    await save(page, '/pendaftar/program');
    await page.locator('[name="admission_period_program_id"]').first().check();
    await shot(page, U + '10-program');
    await page
        .locator('form[action$="/program"] button[type="submit"]')
        .click();
    await expect(page).toHaveURL(/\/pendaftar\/dashboard/);

    await page.goto('/pendaftar/dokumen');
    const uploads = page.locator('form[enctype="multipart/form-data"]');
    const titles = [
        'Kartu Keluarga',
        'Akta Kelahiran',
        'Pas Foto',
        'Surat Keterangan Aktif',
        'Bukti NISN',
        'Piagam',
    ];
    assert.equal(await uploads.count(), titles.length);
    async function upload(i, revision = false) {
        const form = uploads.nth(i);
        await form
            .locator('input[type=file]')
            .setInputFiles(await sample(page, titles[i], revision));
        if (revision)
            await form
                .locator('[name=reason]')
                .fill('Mengganti salinan sesuai catatan panitia.');
        await form.locator('button[type=submit]').click();
        await expect(page.locator('body')).toContainText('Dokumen berhasil');
    }
    for (let i = 0; i < titles.length; i++) await upload(i);
    await shot(page, U + '11-dokumen');
    await page.goto('/pendaftar/pendaftaran/tinjau');
    await page.locator('[name=consent]').check();
    await fill(page, 'consent_name', 'Dewi Lestari');
    await shot(page, U + '12-tinjau');
    await page
        .locator('form[action$="/pendaftaran/kirim"] button[type=submit]')
        .click();
    await expect(page.locator('body')).toContainText(
        'Pendaftaran Anda telah dikirim',
    );
    await evidence(page, 'bukti-pengiriman', '13-bukti-pengiriman');

    const admin = await makePage();
    await admin.goto('/admin/login');
    await shot(admin, A + '01-masuk');
    await login(admin, 'admin');
    await shot(admin, A + '02-dashboard');
    await admin.goto('/admin/pendaftar');
    await shot(admin, A + '03-antrean');
    await admin.goto('/admin/pendaftar/' + fixture.registration_id);
    await shot(admin, A + '04-detail');
    const queue =
        '/admin/document-verification?search=' +
        encodeURIComponent(fixture.applicant_name);
    await admin.goto(queue);
    const card = admin
        .locator('section')
        .filter({
            has: admin.getByRole('heading', {
                name: fixture.applicant_name,
                exact: true,
            }),
        })
        .last();
    const preview = await makePreview(admin, card);
    await shot(preview, A + '05-pratinjau', preview.locator('img'));
    await preview.close();
    const rev = card.locator('form[action$="/revision"]').first();
    await rev
        .locator('[name=reason]')
        .fill('Mohon unggah salinan utuh dengan keempat sudut terlihat.');
    await rev.locator('button').click();
    await admin.goto(queue);
    await shot(admin, A + '06-revisi', card);
    await page.goto('/pendaftar/dokumen');
    await upload(0, true);
    await admin.goto(queue);
    const approvals = card.locator('form[action$="/approve"] button');
    assert.equal(await approvals.count(), 6);
    for (let i = 0; i < 6; i++) {
        await approvals.nth(i).click();
        await admin.goto(queue);
    }
    await shot(admin, A + '07-pengesahan', card);
    admin.once('dialog', (d) => d.accept());
    await card.locator('form[action$="/sahkan"] button').click();
    await expect(admin.locator('body')).toContainText(
        'Berkas berhasil disahkan',
    );
    await admin.goto(queue);
    await expect(card).toContainText(/No. Reg:\s*\d{6}/);
    await shot(admin, A + '08-nomor', card);
    await evidence(page, 'final', '14-bukti-final');

    const system = await makePage();
    await system.goto('/admin/login');
    await shot(system, S + '01-masuk');
    await login(system, 'superadmin');
    for (const [route, name] of [
        ['admission-periods', '02-periode'],
        ['pengaturan', '03-pengaturan'],
        ['admin-users', '04-panitia'],
        ['roles', '05-peran'],
        ['reports', '06-laporan'],
        ['audit-logs', '07-audit'],
    ]) {
        const response = await system.goto('/admin/' + route);
        assert.equal(response.status(), 200);
        await shot(system, S + name);
        const details = {
            'admission-periods': ['Edit', '02-periode-edit'],
            'admin-users': ['Tambah Admin', '04-tambah-admin'],
            roles: ['Atur permission', '05-izin'],
        };
        if (details[route]) {
            const [label, image] = details[route];
            await system
                .getByRole('link', { name: label, exact: true })
                .first()
                .click();
            await shot(system, S + image);
        }
        if (route === 'reports') {
            const pending = system.waitForEvent('download');
            await system.getByRole('link', { name: 'Unduh CSV' }).click();
            const csv = await pending;
            assert.ok(fs.statSync(await csv.path()).size > 0);
        }
    }
}

async function makePreview(admin, card) {
    const opened = admin.waitForEvent('popup');
    await card
        .getByRole('link', { name: 'Pratinjau', exact: true })
        .first()
        .click();
    const tab = await opened;
    await tab.locator('img').waitFor();
    return tab;
}

(async () => {
    const browser = await chromium.launch({ headless: false });
    try {
        await main(browser);
    } finally {
        await browser.close();
    }
})().catch((error) => {
    console.error(error.message);
    process.exitCode = 1;
});
