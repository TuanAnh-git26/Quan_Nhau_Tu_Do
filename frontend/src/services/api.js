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
export const hasPendingReads = () => pending.size > 0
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
  if (response.config.method !== 'get') {
    clearReads()
    if (typeof window !== 'undefined') window.dispatchEvent(new Event('qntd-write'))
  }
  return response
}, error => {
  if ([401, 403, 419].includes(error.response?.status)) clearReads()
  return Promise.reject(error)
})

// Only cache the payload. Expiry is measured from the original response.
function saveSnapshot(key, url, data, preview, time = Date.now()) {
  if (!snapshots.has(key) && snapshots.size >= 48) snapshots.delete(snapshots.keys().next().value)
  const snapshot = { data, time, preview }
  snapshots.set(key, snapshot)
  const lifetime = ['/menu-items', '/categories'].includes(url) ? 60000
    : (preview || url === '/branches') ? 30000 : 10000
  setTimeout(() => {
    if (snapshots.get(key) === snapshot) snapshots.delete(key)
  }, Math.max(0, time + lifetime - Date.now()))
}

function read(url, config, remember, preview = false) {
  const key = keyFor(url, config.params)
  const existing = pending.get(key)
  if (existing) {
    existing.remember ||= remember
    return existing.promise
  }
  const entry = { remember: remember || snapshots.has(key), preview }
  entry.promise = get(url, config).then(response => {
    if (entry.remember && pending.get(key) === entry) {
      saveSnapshot(key, url, response.data, entry.preview)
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
  const ttl = saved?.preview || url === '/branches' ? 30000 : 10000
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

// Preview data never enters localStorage or the offline write queue.
api.peek = (url, params) => {
  const saved = snapshots.get(keyFor(url, params))
  if (saved && Date.now() - saved.time < 30000) return copy(saved)
}

api.prefetch = async (url, params) => {
  const key = keyFor(url, params)
  const saved = snapshots.get(key)
  if (saved && Date.now() - saved.time < (saved.preview ? 30000 : 10000)) {
    if (!saved.preview) saveSnapshot(key, url, saved.data, true, saved.time)
    return
  }
  await read(url, { params }, true, true)
}
