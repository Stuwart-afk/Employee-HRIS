// ============================================================================
// HRIS load test (k6)
//
// Profiles (pick with -e PROFILE=...):
//   smoke  1 user per role, 30s     -> "does the script + login work at all?"
//   load   ramp to PEAK users       -> normal busy day (default PEAK=50)
//   stress step up until it breaks  -> finds the breaking point (STRESS_MAX=300)
//   spike  login rush               -> everyone signs in at 8:00 AM
//   soak   30% of PEAK for a long   -> slow leaks / degradation (DURATION=30m)
//
// Read-only: only GET requests (plus the login POST). Nothing is created,
// edited or deleted, so it is safe to run against your demo database.
//
// Run (PowerShell):
//   k6 run -e PROFILE=smoke .\loadtest\hris-load.js
//   k6 run -e PROFILE=load -e PEAK=50 .\loadtest\hris-load.js
    // $k6 = "C:\Program Files\k6\k6.exe"
    // & $k6 run -e PROFILE=smoke  .\loadtest\hris-load.js                       # 30s, checks script + logins
    // & $k6 run -e PROFILE=load   -e PEAK=50 .\loadtest\hris-load.js            # normal busy day, ~8 min
    // & $k6 run -e PROFILE=stress -e STRESS_MAX=300 .\loadtest\hris-load.js     # finds the breaking point, ~16 min
    // & $k6 run -e PROFILE=spike  -e RUSH_RATE=20 .\loadtest\hris-load.js       # 20 logins/second rush
    // & $k6 run -e PROFILE=soak   -e PEAK=50 -e DURATION=30m .\loadtest\hris-load.js
// ============================================================================
import http from 'k6/http';
import { check, sleep } from 'k6';
import { SharedArray } from 'k6/data';
import { Counter, Rate } from 'k6/metrics';

const BASE_URL = (__ENV.BASE_URL || 'http://localhost:8000').replace(/\/$/, '');
const PROFILE = __ENV.PROFILE || 'smoke';
const PEAK = parseInt(__ENV.PEAK || '50', 10);
const STRESS_MAX = parseInt(__ENV.STRESS_MAX || '300', 10);
const DURATION = __ENV.DURATION || '30m';

// ---------------------------------------------------------------- test users
// CSV: username,password,role   (role = employee | hr | admin)
const users = new SharedArray('users', () => {
  const rows = open(__ENV.USERS_FILE || './users.csv')
    .split(/\r?\n/)
    .map((l) => l.trim())
    .filter((l) => l && !l.startsWith('#') && !l.toLowerCase().startsWith('username,'));
  return rows.map((l) => {
    const [username, password, role] = l.split(',').map((s) => s.trim());
    return { username, password, role: (role || 'employee').toLowerCase() };
  });
});
const pool = (role) => users.filter((u) => u.role === role);

// ------------------------------------------------------------------- metrics
const lostSession = new Counter('lost_session');      // bounced back to login
const wrongPage = new Rate('wrong_page');             // 403/404/redirect surprises
const loginFailed = new Rate('login_failed');

// -------------------------------------------------------------------- pages
// Clean URLs on purpose: /x.php is 302-redirected to /x by your .htaccess, which
// would double the request count and hide real latency.
const PAGES = {
  employee: [
    '/employee/dashboard', '/employee/attendance', '/employee/leave_history',
    '/employee/payslips', '/employee/profile', '/employee/leave_balance',
  ],
  hr: [
    '/hr/dashboard', '/hr/employees', '/hr/report', '/hr/leave_management',
    '/hr/payroll', '/hr/attendance_records', '/api/employees',
  ],
  admin: [
    '/admin/dashboard', '/admin/dashboard_fragment', '/admin/users', '/admin/audit_logs',
  ],
};
const WEIGHT = { employee: 0.85, hr: 0.10, admin: 0.05 };

// ------------------------------------------------------------------ helpers
function login(user, jar) {
  const res = http.post(
    `${BASE_URL}/authentication/login.php`,
    { identifier: user.username, password: user.password },
    { jar, tags: { name: 'POST /authentication/login' }, redirects: 5 },
  );
  // A successful login redirects (302) to the role dashboard and ends on 200.
  const ok = res.status === 200 && !res.url.includes('/authentication/login');
  loginFailed.add(!ok);
  check(res, { 'login succeeded': () => ok });
  return ok;
}

function visit(path) {
  const res = http.get(`${BASE_URL}${path}`, { tags: { name: `GET ${path}` } });
  // Your guard answers "not logged in" with a redirect to login.php => final
  // status is 200, so a plain status check would hide expired/lost sessions.
  const bounced = res.url.includes('/authentication/login');
  if (bounced) lostSession.add(1);
  const ok = res.status === 200 && !bounced;
  wrongPage.add(!ok);
  check(res, {
    'status 200': (r) => r.status === 200,
    'not bounced to login': () => !bounced,
  });
  return res;
}

const think = () => sleep(1 + Math.random() * 3); // 1-4 s between clicks

// One browsing "session": log in once per VU, then keep clicking around.
function browse(role) {
  const mine = pool(role);
  const me = mine[(__VU - 1) % mine.length];
  if (__ITER === 0 && !login(me, http.cookieJar())) { sleep(5); return; }
  const pages = PAGES[role];
  const n = 3 + Math.floor(Math.random() * 3);
  for (let i = 0; i < n; i++) {
    visit(pages[Math.floor(Math.random() * pages.length)]);
    think();
  }
}
export function employeeFlow() { browse('employee'); }
export function hrFlow() { browse('hr'); }
export function adminFlow() { browse('admin'); }

// Login rush: every iteration is a brand-new browser (fresh jar) signing in.
export function loginRush() {
  const me = pool('employee')[Math.floor(Math.random() * pool('employee').length)];
  const jar = new http.CookieJar();
  const t0 = Date.now();
  if (login(me, jar)) {
    const res = http.get(`${BASE_URL}/employee/dashboard`, { jar, tags: { name: 'GET /employee/dashboard (after login)' } });
    check(res, { 'dashboard after login': (r) => r.status === 200 && !r.url.includes('/authentication/login') });
  }
}

// -------------------------------------------------------------------- setup
export function setup() {
  const problems = [];
  const needed = PROFILE === 'spike' ? ['employee'] : ['employee', 'hr', 'admin'];
  for (const role of needed) {
    const mine = pool(role);
    if (mine.length === 0) { problems.push(`no "${role}" accounts in users.csv`); continue; }
    const jar = new http.CookieJar();
    const res = http.post(`${BASE_URL}/authentication/login.php`,
      { identifier: mine[0].username, password: mine[0].password }, { jar });
    if (res.status !== 200 || res.url.includes('/authentication/login')) {
      problems.push(`login failed for ${role} account "${mine[0].username}" (check password / setup_completed / status)`);
    }
  }
  if (problems.length) throw new Error('Pre-flight failed:\n - ' + problems.join('\n - '));
  console.log(`Pre-flight OK. ${users.length} accounts: ` +
    ['employee', 'hr', 'admin'].map((r) => `${r}=${pool(r).length}`).join(', '));
  if (PROFILE !== 'smoke' && pool('employee').length < Math.min(PEAK, 20)) {
    console.warn('WARNING: few employee accounts. VUs will share accounts, which serialises PHP ' +
      'session files and contends on the same users.last_activity row; results will look worse than real life.');
  }
}

// ------------------------------------------------------------------ options
function scale(stages, w) {
  return stages.map((s) => ({ duration: s.duration, target: s.target === 0 ? 0 : Math.max(1, Math.round(s.target * w)) }));
}
function byRole(stages) {
  return {
    employees: { executor: 'ramping-vus', exec: 'employeeFlow', startVUs: 0, gracefulRampDown: '30s', stages: scale(stages, WEIGHT.employee) },
    hr:        { executor: 'ramping-vus', exec: 'hrFlow',       startVUs: 0, gracefulRampDown: '30s', stages: scale(stages, WEIGHT.hr) },
    admins:    { executor: 'ramping-vus', exec: 'adminFlow',    startVUs: 0, gracefulRampDown: '30s', stages: scale(stages, WEIGHT.admin) },
  };
}

function buildOptions() {
  const common = {
    // Fail the run when the system is unhealthy. Tune to your own targets.
    thresholds: {
      http_req_failed: ['rate<0.01'],
      'http_req_duration{name:POST /authentication/login}': ['p(95)<2000'],
      http_req_duration: ['p(95)<1000', 'p(99)<3000'],
      lost_session: ['count==0'],
      wrong_page: ['rate<0.01'],
      login_failed: ['rate<0.01'],
    },
  };

  if (PROFILE === 'smoke') {
    const c = (exec) => ({ executor: 'constant-vus', vus: 1, duration: '30s', exec });
    return { ...common, scenarios: { employees: c('employeeFlow'), hr: c('hrFlow'), admins: c('adminFlow') } };
  }

  if (PROFILE === 'load') {
    return { ...common, scenarios: byRole([
      { duration: '2m', target: PEAK },
      { duration: '5m', target: PEAK },
      { duration: '1m', target: 0 },
    ]) };
  }

  if (PROFILE === 'soak') {
    const level = Math.max(3, Math.round(PEAK * 0.3));
    return { ...common, scenarios: byRole([
      { duration: '2m', target: level },
      { duration: DURATION, target: level },
      { duration: '1m', target: 0 },
    ]) };
  }

  if (PROFILE === 'stress') {
    // Thresholds are informational here; we WANT it to break. The run is not
    // aborted, so you can see where latency/errors start climbing.
    const steps = [0.08, 0.17, 0.33, 0.5, 0.67, 1].map((f) => Math.round(STRESS_MAX * f));
    const stages = [];
    for (const t of steps) {
      stages.push({ duration: '30s', target: t });
      stages.push({ duration: '2m', target: t });
    }
    stages.push({ duration: '1m', target: 0 });
    return { ...common, scenarios: byRole(stages) };
  }

  if (PROFILE === 'spike') {
    // Arrival-rate = logins per second, independent of how slow the server is.
    return { ...common, scenarios: {
      login_rush: {
        executor: 'ramping-arrival-rate', exec: 'loginRush',
        startRate: 1, timeUnit: '1s', preAllocatedVUs: 50, maxVUs: 400,
        stages: [
          { duration: '30s', target: 1 },
          { duration: '30s', target: parseInt(__ENV.RUSH_RATE || '20', 10) },
          { duration: '1m',  target: parseInt(__ENV.RUSH_RATE || '20', 10) },
          { duration: '30s', target: 1 },
          { duration: '1m',  target: 1 },
        ],
      },
    } };
  }

  throw new Error(`Unknown PROFILE "${PROFILE}". Use smoke | load | stress | spike | soak.`);
}

// Declared last on purpose: buildOptions() uses constants defined above.
// noCookiesReset keeps each VU's cookie jar across iterations (a logged-in browser).
export const options = buildOptions();
options.noCookiesReset = true;
