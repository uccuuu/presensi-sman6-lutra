import { check } from 'k6';
import { SharedArray } from 'k6/data';
import encoding from 'k6/encoding';
import exec from 'k6/execution';
import http from 'k6/http';
import { Counter, Rate, Trend } from 'k6/metrics';

// PNG 1x1 piksel valid (70 byte) agar lolos validasi `image`, `mimes:jpeg,png,webp`,
// serta proses ulang WebP oleh Intervention\Image di OnSiteCheck::storePhoto().
const SAMPLE_PNG_BASE64 =
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

const SAMPLE_PHOTO_BYTES = encoding.b64decode(SAMPLE_PNG_BASE64, 'std', 'b');

const BASE_URL = (__ENV.BASE_URL || '').trim().replace(/\/+$/, '');
const ALLOW_STAGING_LOAD_TEST = (__ENV.ALLOW_STAGING_LOAD_TEST || '').trim();
const CONFIRM_CUSTOM_STAGING_HOST = (
    __ENV.CONFIRM_CUSTOM_STAGING_HOST || ''
).trim();
const USERS_FILE = (__ENV.USERS_FILE || './users.json').trim();
const ATTENDANCE_TYPE = (__ENV.ATTENDANCE_TYPE || 'masuk').trim();
const TEST_LAT = (__ENV.TEST_LAT || '').trim();
const TEST_LNG = (__ENV.TEST_LNG || '').trim();
const TEST_ACCURACY = (__ENV.TEST_ACCURACY || '15').trim();
const IS_SMOKE = (__ENV.SMOKE || '').trim() === '1';

function extractHostname(url) {
    const match = /^https?:\/\/([^/:?#]+)/i.exec(url);

    return match ? match[1].toLowerCase() : '';
}

function assertSafeStagingConfig() {
    if (BASE_URL === '') {
        throw new Error(
            'BASE_URL wajib diisi (contoh: https://staging-presensi.example.com).',
        );
    }

    if (ALLOW_STAGING_LOAD_TEST !== '1') {
        throw new Error(
            'Eksekusi dibatalkan: setel ALLOW_STAGING_LOAD_TEST=1 untuk memastikan uji beban hanya dijalankan ke server staging.',
        );
    }

    const isAllowedScheme =
        BASE_URL.startsWith('https://') ||
        BASE_URL.startsWith('http://localhost') ||
        BASE_URL.startsWith('http://127.0.0.1');

    if (!isAllowedScheme) {
        throw new Error(
            `BASE_URL tidak diizinkan (${BASE_URL}). Gunakan https://, http://localhost, atau http://127.0.0.1.`,
        );
    }

    const host = extractHostname(BASE_URL);

    if (host === '') {
        throw new Error(`Hostname pada BASE_URL tidak valid: ${BASE_URL}`);
    }

    const looksLikeStagingOrLocal =
        host === 'localhost' ||
        host === '127.0.0.1' ||
        host.includes('staging') ||
        host.startsWith('stg.');

    if (!looksLikeStagingOrLocal && CONFIRM_CUSTOM_STAGING_HOST !== '1') {
        throw new Error(
            `Hostname "${host}" tidak mengandung "staging", "localhost", atau "127.0.0.1". Uji beban ke produksi DILARANG. Jika ini benar-benar host staging khusus, setel CONFIRM_CUSTOM_STAGING_HOST=1.`,
        );
    }

    if (ATTENDANCE_TYPE !== 'masuk' && ATTENDANCE_TYPE !== 'pulang') {
        throw new Error(
            `ATTENDANCE_TYPE harus "masuk" atau "pulang", diterima: "${ATTENDANCE_TYPE}".`,
        );
    }

    const latNum = Number(TEST_LAT);
    const lngNum = Number(TEST_LNG);
    const accNum = Number(TEST_ACCURACY);

    if (
        TEST_LAT === '' ||
        Number.isNaN(latNum) ||
        latNum < -90 ||
        latNum > 90
    ) {
        throw new Error(
            'TEST_LAT wajib diisi angka koordinat lintang valid (-90 s.d. 90) di dalam geofence staging.',
        );
    }

    if (
        TEST_LNG === '' ||
        Number.isNaN(lngNum) ||
        lngNum < -180 ||
        lngNum > 180
    ) {
        throw new Error(
            'TEST_LNG wajib diisi angka koordinat bujur valid (-180 s.d. 180) di dalam geofence staging.',
        );
    }

    if (Number.isNaN(accNum) || accNum < 0) {
        throw new Error('TEST_ACCURACY harus berupa angka >= 0 (meter).');
    }
}

assertSafeStagingConfig();

const users = new SharedArray('staging_users', () => {
    const raw = open(USERS_FILE);
    const parsed = JSON.parse(raw);

    if (!Array.isArray(parsed) || parsed.length === 0) {
        throw new Error(
            `Berkas ${USERS_FILE} harus berupa array JSON berisi minimal 1 akun uji.`,
        );
    }

    for (let i = 0; i < parsed.length; i += 1) {
        const entry = parsed[i];

        if (
            !entry ||
            typeof entry.username !== 'string' ||
            entry.username.trim() === '' ||
            typeof entry.password !== 'string' ||
            entry.password === ''
        ) {
            throw new Error(
                `Akun uji pada indeks ${i} di ${USERS_FILE} wajib memiliki field string "username" dan "password".`,
            );
        }
    }

    return parsed;
});

const minRequiredUsers = IS_SMOKE
    ? Number(__ENV.SMOKE_ITERATIONS || 5)
    : Number(__ENV.MIN_USERS || 600);

if (!IS_SMOKE && users.length < minRequiredUsers) {
    throw new Error(
        `Mode penuh membutuhkan minimal ${minRequiredUsers} akun uji unik (tersedia ${users.length}) agar tidak bertabrakan dengan batas 1 presensi/hari, pengikatan perangkat, dan throttle:10,1. Gunakan SMOKE=1 untuk uji coba ringan.`,
    );
}

const loginDuration = new Trend('login_duration', true);
const presensiDuration = new Trend('presensi_duration', true);
const loginSuccessRate = new Rate('login_success_rate');
const presensiSuccessRate = new Rate('presensi_success_rate');
const http422Count = new Counter('http_422_count');
const http429Count = new Counter('http_429_count');

export const options = {
    scenarios: IS_SMOKE
        ? {
              smoke_presensi: {
                  executor: 'shared-iterations',
                  vus: Math.min(Number(__ENV.SMOKE_VUS || 2), users.length),
                  iterations: Math.min(
                      Number(__ENV.SMOKE_ITERATIONS || 5),
                      users.length,
                  ),
                  maxDuration: __ENV.SMOKE_DURATION || '2m',
              },
          }
        : {
              // NFR-PERF-01: 600 presensi dalam 30 menit (20 presensi/menit).
              load_presensi_600_30m: {
                  executor: 'constant-arrival-rate',
                  rate: Number(__ENV.TARGET_RATE_PER_MIN || 20),
                  timeUnit: '1m',
                  duration: __ENV.TARGET_DURATION || '30m',
                  preAllocatedVUs: Number(__ENV.PRE_ALLOCATED_VUS || 10),
                  maxVUs: Number(__ENV.MAX_VUS || 30),
              },
          },
    thresholds: {
        // NFR-PERF-01: waktu respons presensi persentil 95 di bawah 2 detik.
        presensi_duration: ['p(95)<2000'],
        'http_req_duration{endpoint:presensi}': ['p(95)<2000'],
        http_req_failed: ['rate<0.01'],
        login_success_rate: ['rate>0.99'],
        presensi_success_rate: ['rate>0.99'],
    },
};

function readXsrfToken(res, jar) {
    const fromResponse =
        res &&
        res.cookies &&
        res.cookies['XSRF-TOKEN'] &&
        res.cookies['XSRF-TOKEN'][0]
            ? res.cookies['XSRF-TOKEN'][0].value
            : '';

    if (fromResponse !== '') {
        return decodeURIComponent(fromResponse);
    }

    const jarCookies = jar.cookiesForURL(BASE_URL);
    const fromJar =
        jarCookies && jarCookies['XSRF-TOKEN'] && jarCookies['XSRF-TOKEN'][0]
            ? jarCookies['XSRF-TOKEN'][0]
            : '';

    return fromJar !== '' ? decodeURIComponent(fromJar) : '';
}

function recordErrorCounters(status) {
    if (status === 422) {
        http422Count.add(1);
    } else if (status === 429) {
        http429Count.add(1);
    }
}

export default function runPresensiScenario() {
    const index = exec.scenario.iterationInTest;

    if (index >= users.length) {
        exec.test.abort(
            `Jumlah iterasi (${index + 1}) melebihi jumlah akun unik (${users.length}).`,
        );

        return;
    }

    const account = users[index];
    const jar = http.cookieJar();

    // Kosongkan cookie jar VU agar sesi dan device_token akun sebelumnya
    // tidak terbawa ke akun uji berikutnya.
    jar.clear(BASE_URL);

    // 1. Ambil halaman login untuk mendapatkan cookie sesi awal dan XSRF-TOKEN.
    const loginPageRes = http.get(`${BASE_URL}/login`, {
        tags: { endpoint: 'login_page' },
    });

    const initialXsrf = readXsrfToken(loginPageRes, jar);
    const gotLoginPage = check(loginPageRes, {
        'GET /login status 200': (r) => r.status === 200,
        'GET /login mendapat XSRF-TOKEN': () => initialXsrf !== '',
    });

    if (!gotLoginPage) {
        loginSuccessRate.add(false);
        presensiSuccessRate.add(false);

        return;
    }

    // 2. Kirim kredensial login Fortify (field: username, password).
    // Header Accept: application/json membuat galat kredensial/perangkat
    // mengembalikan 422 JSON agar mudah dibedakan dari login sukses.
    const loginRes = http.post(
        `${BASE_URL}/login`,
        {
            username: account.username,
            password: account.password,
        },
        {
            headers: {
                'X-XSRF-TOKEN': initialXsrf,
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            redirects: 0,
            tags: { endpoint: 'login' },
        },
    );

    loginDuration.add(loginRes.timings.duration);
    recordErrorCounters(loginRes.status);

    const jarAfterLogin = jar.cookiesForURL(BASE_URL);
    const hasDeviceCookie = Boolean(
        jarAfterLogin &&
        jarAfterLogin.device_token &&
        jarAfterLogin.device_token.length > 0,
    );

    const loginOk = check(loginRes, {
        'POST /login berhasil (200/204/302)': (r) =>
            r.status === 200 || r.status === 204 || r.status === 302,
        'POST /login menanam cookie device_token': () => hasDeviceCookie,
    });

    loginSuccessRate.add(loginOk);

    if (!loginOk) {
        presensiSuccessRate.add(false);

        return;
    }

    const postLoginXsrf = readXsrfToken(loginRes, jar);

    // 3. Kirim presensi harian (POST /presensi, multipart/form-data).
    // AttendanceController::store mengembalikan `return back()` (302) saat sukses,
    // sedangkan galat validasi/geofence/akurasi/perangkat mengembalikan 422 JSON.
    const presensiRes = http.post(
        `${BASE_URL}/presensi`,
        {
            type: ATTENDANCE_TYPE,
            lat: TEST_LAT,
            lng: TEST_LNG,
            accuracy: TEST_ACCURACY,
            photo: http.file(SAMPLE_PHOTO_BYTES, 'selfie.png', 'image/png'),
        },
        {
            headers: {
                'X-XSRF-TOKEN': postLoginXsrf,
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                Referer: `${BASE_URL}/presensi`,
            },
            redirects: 0,
            tags: { endpoint: 'presensi' },
        },
    );

    presensiDuration.add(presensiRes.timings.duration);
    recordErrorCounters(presensiRes.status);

    const presensiOk = check(presensiRes, {
        'POST /presensi berhasil (302)': (r) => r.status === 302,
    });

    presensiSuccessRate.add(presensiOk);
}
