import { PAGE_SIZE } from './paging'

import axios from 'axios'

// API dùng Vite proxy khi chạy npm run dev.
// frontend/.env cần có VITE_API_URL=/api

const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || '/api',
  timeout: 10000,
  withCredentials: true,
  withXSRFToken: true,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
})

// Lấy CSRF cookie của Laravel Sanctum.
export async function initializeCsrf() {
  await api.get('/sanctum/csrf-cookie', {
    baseURL: '/',
    timeout: 8000,
  })
}

// Đăng nhập và nhận thông tin tài khoản.
export async function loginSession(payload) {
  await initializeCsrf()

  return api.post('/login', payload, {
    baseURL: '/',
    timeout: 10000,
  })
}

// Xử lý lỗi hết phiên đăng nhập.
api.interceptors.response.use(
  response => response,

  error => {
    const path = String(error.config?.url || '')
    const status = error.response?.status

    if (
      [401, 419].includes(status) &&
      !path.includes('/auth/me') &&
      !path.endsWith('/login') &&
      !path.includes('/sanctum/csrf-cookie')
    ) {
      window.dispatchEvent(
        new Event('qntd-session-expired')
      )
    }

    return Promise.reject(error)
  }
)

export default api

// Share simultaneous reads. A menu preview is consumed once, within three seconds.
// Writes and session changes invalidate previews, including requests still in flight.
const requests = new Map()
const get = api.get.bind(api)
export function clearReads() { requests.clear() }
api.interceptors.request.use(config => {
  if (config.method !== 'get') clearReads()
  return config
})
api.interceptors.response.use(response => {
  if (response.config.method !== 'get') clearReads()
  return response
})

function readOnce(url, config, preview = false) {
  if (config.signal || config.baseURL || url.startsWith('/auth/')) return get(url, config)
  const key = api.getUri({ url, params: config.params })
  const existing = requests.get(key)
  if (existing) {
    if (!preview && url !== '/branches') {
      existing.preview = false
      if (existing.done) requests.delete(key)
    }
    return existing.promise
  }
  const entry = { preview }
  const forget = () => { if (requests.get(key) === entry) requests.delete(key) }
  entry.promise = get(url, config).then(response => {
    entry.done = true
    if (url === '/branches' || entry.preview) setTimeout(forget, url === '/branches' ? 15000 : 3000)
    else forget()
    return response
  }, error => { forget(); throw error })
  requests.set(key, entry)
  return entry.promise
}

api.get = (url, config = {}) => readOnce(url, config).then(response => ({
  ...response, data: structuredClone(response.data),
}))

export function preparePage(page, user) {
  const preview = (url, params) => readOnce(url, { params }, true).catch(() => {})
  if (page !== 'system') preview('/branches')
  if (page === 'categories' || page === 'menu') preview('/categories')
  if (page === 'hr' && user.MaCS) {
    const MaCS = String(user.MaCS)
    preview('/hr/dashboard', { MaCS })
    if (user.Quyen.includes('*') || user.Quyen.includes('UC6.1')) {
      preview('/hr/employees', { page: 1, per_page: PAGE_SIZE, MaCS })
    }
  }
}
