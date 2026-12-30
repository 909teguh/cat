import http from 'k6/http';
import { check, sleep } from 'k6';
import { Rate, Trend } from 'k6/metrics';

const manifestPath = __ENV.MANIFEST || '../../storage/app/load-test-manifest.json';
const manifest = JSON.parse(open(manifestPath));
const workerPorts = (__ENV.PORTS || '').split(',').map((port) => port.trim()).filter((port) => port !== '');
const thinkMin = Number(__ENV.THINK_MIN || 0.6);
const thinkMax = Number(__ENV.THINK_MAX || 1.0);

function resolveBaseUrl(vu) {
    if (workerPorts.length > 0) {
        return `http://127.0.0.1:${workerPorts[(vu - 1) % workerPorts.length]}`;
    }

    return __ENV.BASE_URL || 'http://cat.test';
}

const answerDuration = new Trend('answer_duration', true);
const submitDuration = new Trend('submit_duration', true);
const resultAvailable = new Rate('result_available');
const checksRate = new Rate('custom_checks');

export const options = {
    scenarios: {
        participants: {
            executor: 'per-vu-iterations',
            vus: Number(__ENV.VUS || 100),
            iterations: 1,
            maxDuration: '10m',
        },
    },
    thresholds: {
        answer_duration: ['p(95)<1000'],
        submit_duration: ['p(95)<2000'],
        http_req_failed: ['rate<0.01'],
        custom_checks: ['rate>0.99'],
        result_available: ['rate>0.99'],
    },
};

export function setup() {
    return manifest;
}

function extractCsrf(html) {
    const match = html.match(/name="csrf-token" content="([^"]+)"/);

    return match ? match[1] : null;
}

function expect(name, condition) {
    checksRate.add(condition);
    check(null, { [name]: () => condition });
}

export default function (data) {
    const participant = data.participants[__VU - 1];

    if (!participant) {
        return;
    }

    const baseUrl = resolveBaseUrl(__VU);

    const loginPage = http.get(`${baseUrl}/peserta/login`, { tags: { name: 'login_page' } });
    const loginCsrf = extractCsrf(loginPage.body);

    if (!loginCsrf) {
        expect('csrf token available', false);
        return;
    }

    const login = http.post(
        `${baseUrl}/peserta/login`,
        { _token: loginCsrf, nip: participant.nip, token: participant.token, pin: data.pin },
        { redirects: 10, tags: { name: 'login_submit' } },
    );

    expect('participant login succeeds and lands on exam page', login.status === 200 && login.url.endsWith('/peserta/ujian'));

    const examCsrf = extractCsrf(login.body) || loginCsrf;

    const status = http.get(`${baseUrl}/peserta/ujian/status`, {
        headers: { Accept: 'application/json' },
        tags: { name: 'exam_status' },
    });

    let payload = null;

    try {
        payload = JSON.parse(status.body);
    } catch (error) {
        payload = null;
    }

    if (!payload || !Array.isArray(payload.questions) || payload.questions.length === 0) {
        expect('exam package loaded', false);
        return;
    }

    expect('exam package loaded', true);

    const keys = ['A', 'B', 'C', 'D', 'E'];

    for (const question of payload.questions) {
        const optionKey = keys[Math.floor(Math.random() * keys.length)];

        const answer = http.post(
            `${baseUrl}/peserta/ujian/jawaban`,
            JSON.stringify({
                question_id: question.id,
                option_key: optionKey,
                revision: (question.revision || 0) + 1,
            }),
            {
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': examCsrf,
                },
                tags: { name: 'answer' },
            },
        );

        answerDuration.add(answer.timings.duration);

        let accepted = false;

        try {
            const body = JSON.parse(answer.body);
            accepted = answer.status === 200 && body.accepted === true;
        } catch (error) {
            accepted = false;
        }

        expect('answer saved below one second', accepted && answer.timings.duration < 1000);

        sleep(thinkMin + Math.random() * Math.max(0, thinkMax - thinkMin));
    }

    const submit = http.post(
        `${baseUrl}/peserta/ujian/submit`,
        JSON.stringify({ trigger: 'manual' }),
        {
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': examCsrf,
            },
            tags: { name: 'submit' },
        },
    );

    submitDuration.add(submit.timings.duration);
    expect('submit succeeds', submit.status === 200);

    let redirect = '/peserta/hasil';

    try {
        const body = JSON.parse(submit.body);
        redirect = body.redirect || redirect;
    } catch (error) {
        // Fall back to the default result path.
    }

    const result = http.get(`${baseUrl}${redirect}`, {
        tags: { name: 'result_page' },
    });

    const hasScore = result.status === 200 && result.body.includes('Skor Total');
    resultAvailable.add(hasScore);
    expect('participant sees score immediately after submit', hasScore);
}
