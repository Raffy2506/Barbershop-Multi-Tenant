export class ApiError extends Error {
    constructor(public status: number, public issues: string[]) { super(issues.join(' ')); }
}
const messages: Record<number, string> = { 401: 'Sesi berakhir. Masuk kembali.', 403: 'Akses ditolak atau email belum terverifikasi.', 404: 'Data tidak ditemukan atau tidak dapat diakses.', 409: 'Perubahan tidak dapat dilakukan. Periksa kondisi reservasi atau data terkait.', 419: 'Sesi kedaluwarsa. Muat ulang halaman sebelum mencoba lagi.', 422: 'Periksa kembali data yang dimasukkan.', 429: 'Terlalu banyak permintaan. Coba lagi sebentar.', 500: 'Server mengalami masalah. Coba lagi nanti.', 503: 'Layanan sementara belum tersedia. Periksa kembali status pembayaran.' };
export function errorText(error: unknown): string { return error instanceof ApiError ? error.message : 'Koneksi atau respons server bermasalah. Coba lagi.'; }
export async function api<T>(path: string, method = 'GET', body?: unknown, signal?: AbortSignal): Promise<T> {
    if (!path.startsWith('/backend/'))
        throw new Error('Invalid backend path');
    const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
    const cookie = document.cookie.split('; ').find(value => value.startsWith('XSRF-TOKEN='))?.slice('XSRF-TOKEN='.length);
    const csrfHeader: Record<string, string> = cookie ? { 'X-XSRF-TOKEN': decodeURIComponent(cookie) } : { 'X-CSRF-TOKEN': csrf || '' };
    const response = await fetch(path, { method, credentials: 'same-origin', cache: 'no-store', signal, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(method !== 'GET' ? { 'Content-Type': 'application/json', ...csrfHeader } : {}) }, ...(body === undefined ? {} : { body: JSON.stringify(body) }) });
    const result = await response.json().catch(() => null);
    if (!response.ok || result === null) {
        const issues = response.status === 422 && result?.errors ? Object.values(result.errors).flat().filter((v): v is string => typeof v === 'string') : [];
        const wait = response.headers.get('Retry-After');
        throw new ApiError(response.status, issues.length ? issues : [response.status===429 && wait && /^\d+$/.test(wait) ? `Terlalu banyak permintaan. Coba lagi setelah ${wait} detik.` : messages[response.status] || 'Permintaan gagal. Coba lagi.']);
    }
    return result as T;
}
export const tenantApi = (slug: string) => '/backend/tenants/' + encodeURIComponent(slug);
export const queryPage = (path: string, page: number, key = 'page') => path + (path.includes('?') ? '&' : '?') + new URLSearchParams({ [key]: String(page) });
export const money = (value: number | string) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(value));
// SQL timestamps returned by history/time-off are UTC per backend contract.
export const instant = (value: string) => new Date(value.includes('T') ? value : value.replace(' ', 'T') + 'Z');
export const dateTime = (value: string, zone = 'Asia/Jakarta') => new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short', timeZone: zone }).format(instant(value));
export const dayInZone = (zone = 'Asia/Jakarta') => new Intl.DateTimeFormat('en-CA', { year: 'numeric', month: '2-digit', day: '2-digit', timeZone: zone }).format(new Date());
export const slugify = (value: string) => value.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
export const uuid = () => { const b = crypto.getRandomValues(new Uint8Array(16)); b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128; const h = Array.from(b, x => x.toString(16).padStart(2, '0')).join(''); return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`; };
