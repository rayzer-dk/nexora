import http from 'k6/http';
import { check, sleep } from 'k6';

const base = (__ENV.BASE_URL || '').replace(/\/$/, '');
if (!base) throw new Error('BASE_URL is required');
const routes = [
  ['home', '/'],
  ['catalog', '/catalog'],
  ['search', '/catalog?q=' + encodeURIComponent(__ENV.SEARCH_TERM || 'test')],
  ['cart', '/cart'],
];
if (__ENV.CATALOG_API_ENABLED === '1') routes.push(['catalog_api', '/api/v1/catalog/products?limit=24']);
if (__ENV.FORUM_ENABLED === '1') routes.push(['forum', '/forum']);
if (__ENV.PRODUCT_PATH) {
  if (!/^\/(?!\/)/.test(__ENV.PRODUCT_PATH)) throw new Error('PRODUCT_PATH must be a local path');
  routes.push(['product', __ENV.PRODUCT_PATH]);
}
const p95 = Number(__ENV.P95_MS || 700);
const p99 = Number(__ENV.P99_MS || 1500);
if (!Number.isFinite(p95) || !Number.isFinite(p99) || p95 <= 0 || p99 < p95) throw new Error('Invalid latency budgets');
const thresholds = { http_req_failed: ['rate<0.01'], checks: ['rate>0.99'] };
for (const [route] of routes) {
  thresholds['http_req_duration{route:' + route + '}'] = ['p(95)<' + p95, 'p(99)<' + p99];
  thresholds['checks{route:' + route + '}'] = ['rate>0.99'];
}
export const options = {
  vus: Number(__ENV.VUS || 10),
  duration: __ENV.DURATION || '30s',
  thresholds,
};

export default function () {
  for (const [route, path] of routes) {
    const response = http.get(base + path, { redirects: 0, tags: { route }, responseCallback: http.expectedStatuses(200) });
    check(response, { 'HTTP 200': r => r.status === 200 }, { route });
  }
  sleep(0.2);
}
