import { PAGE_SIZE } from './paging.js'

import axios from 'axios'

// API dùng Vite proxy khi chạy npm run dev.
// frontend/.env cần có VITE_API_URL=/api

const api = axios.create({
  baseURL: import.meta.env?.VITE_API_URL || '/api',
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

// Only opening a view may reuse a snapshot. Explicit refreshes and operational
// reads use api.get, which always goes to the server unless already in flight.
const pending = new Map()
const snapshots = new Map()
const get = api.get.bind(api)
const keyFor = (url, params) => api.getUri({ url, params })
const copy = response => ({ ...response, data: structuredClone(response.data) })
let generation = 0
export const readGeneration = () => generation
export function clearReads() {
  generation++
  pending.clear()
  snapshots.clear()
}
api.interceptors.request.use(config => {
  if (config.method !== 'get') clearReads()
  return config
})
api.interceptors.response.use(response => {
  if (response.config.method !== 'get') clearReads()
  return response
}, error => {
  if ([401, 403, 419].includes(error.response?.status)) clearReads()
  return Promise.reject(error)
})

function read(url, config, remember) {
  const key = keyFor(url, config.params)
  const existing = pending.get(key)
  if (existing) {
    existing.remember ||= remember
    return existing.promise
  }
  const entry = { remember }
  entry.promise = get(url, config).then(response => {
    if (entry.remember && pending.get(key) === entry) {
      if (snapshots.size >= 48) snapshots.delete(snapshots.keys().next().value)
      // Store data only, never session headers or Axios request objects.
      const time = Date.now()
      snapshots.set(key, { data: response.data, time })
      const lifetime = ['/menu-items', '/categories'].includes(url) ? 60000 : url === '/branches' ? 30000 : 10000
      setTimeout(() => {
        if (snapshots.get(key)?.time === time) snapshots.delete(key)
      }, lifetime)
    }
    return response
  }, error => {
    if (pending.get(key) === entry) snapshots.delete(key)
    throw error
  }).finally(() => {
    if (pending.get(key) === entry) pending.delete(key)
  })
  pending.set(key, entry)
  return entry.promise
}

api.get = (url, config = {}) => {
  if (config.signal || config.baseURL || url.startsWith('/auth/')) return get(url, config)
  const remember = ['/branches', '/categories', '/menu-items'].includes(url)
  return read(url, config, remember).then(copy)
}

// A short window avoids duplicate requests during navigation. The menu can
// render an older snapshot while fetching updated prices in the background.
api.openList = async (url, config = {}, onUpdate, onFailure) => {
  const key = keyFor(url, config.params)
  const saved = snapshots.get(key)
  const age = saved ? Date.now() - saved.time : Infinity
  const ttl = url === '/branches' ? 30000 : 10000
  if (saved && age >= 0 && age < ttl) return copy(saved)
  if (saved && onUpdate && age >= ttl && age < 60000) {
    const version = generation
    read(url, config, true).then(response => {
      if (generation === version && snapshots.get(key)?.data === response.data) onUpdate(copy(response))
    }, error => { if (generation === version) onFailure?.(error) })
    return copy(saved)
  }
  return copy(await read(url, config, true))
}

export function preparePage(page, user) {
  const preview = (url, params) => api.openList(url, { params }).catch(() => null)
  const version = generation
  if (page === 'categories' || page === 'menu') preview('/categories')
  if (page !== 'system' && page !== 'categories') {
    preview('/branches').then(response => {
      if (version !== generation || page !== 'menu') return
      const rows = response?.data?.data ?? response?.data
      if (Array.isArray(rows) && rows.length) {
        const first = Math.min(...rows.map(row => Number(row.MaCS)))
        if (first) preview('/menu-items', { MaCS: String(first) })
      }
    })
  }
  if (page === 'hr' && user.MaCS) {
    const MaCS = String(user.MaCS)
    preview('/hr/dashboard', { MaCS })
    if (user.Quyen.includes('*') || user.Quyen.includes('UC6.1')) {
      preview('/hr/employees', { page: 1, per_page: PAGE_SIZE, MaCS })
    }
  }
}
