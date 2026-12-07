import axios from 'axios';

const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || '/api',
  headers: { Accept: 'application/json' },
});

api.interceptors.request.use((config) => {
  const token = localStorage.getItem('bm_token');
  if (token) config.headers.Authorization = `Bearer ${token}`;
  return config;
});

api.interceptors.response.use(
  (res) => res,
  (err) => {
    if (err.response?.status === 401 && !err.config.url.endsWith('/login') && !err.config.url.startsWith('/public') && err.config.url !== '/me') {
      localStorage.removeItem('bm_token');
      window.location.href = '/login';
    }
    return Promise.reject(err);
  },
);

/** Readable message from a Laravel error response. */
export function errorMessage(err) {
  const d = err?.response?.data;
  if (d?.errors) return Object.values(d.errors).flat().join(' ');
  return d?.message || err?.message || 'Something went wrong.';
}

/** Field errors from a 422 response: { field: 'message' }. */
export function fieldErrors(err) {
  const out = {};
  const errs = err?.response?.data?.errors || {};
  for (const [k, v] of Object.entries(errs)) out[k] = Array.isArray(v) ? v[0] : v;
  return out;
}

/** Download (or open) a protected file such as an invoice PDF. */
export async function downloadFile(url, filename, open = false) {
  const res = await api.get(url, { responseType: 'blob' });
  const blobUrl = URL.createObjectURL(res.data);
  if (open) {
    window.open(blobUrl, '_blank');
  } else {
    const a = document.createElement('a');
    a.href = blobUrl;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
  }
  setTimeout(() => URL.revokeObjectURL(blobUrl), 60000);
}

export default api;
