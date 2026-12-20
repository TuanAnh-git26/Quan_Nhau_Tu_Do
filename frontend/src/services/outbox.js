import { ref } from 'vue'
import { set, del, entries } from 'idb-keyval'
import api from './api'

export const pending = ref([])
export const syncError = ref('')
let owner = '', syncing = false
const inflight = new Set()

async function list() {
  return (await entries()).filter(([key, value]) => String(key).startsWith('qntd:') && value.owner === owner)
    .sort((a,b) => a[1].at - b[1].at)
}
export async function refreshQueue() {
  pending.value = (await list()).map(([key, row]) => ({key, label: row.label}))
}
export function selectOwner(user) {
  owner = user ? [user.MaTK, user.MaCS].join('/') : ''
  pending.value = []
  syncError.value = ''
  if (owner) void sync()
}
export async function discard(key) {
  if (inflight.has(key) || !confirm('Đã kiểm tra trên máy chủ? Bỏ yêu cầu cục bộ sẽ không hủy giao dịch đã ghi.')) return
  await del(key)
  await refreshQueue()
}
async function deliver(key, row) {
  if (row.owner !== owner || inflight.has(key)) return null
  inflight.add(key)
  try {
    const response = await api.post(row.url, row.body, { headers: { 'X-Queue-Owner': owner } })
    await del(key)
    return response
  } finally { inflight.delete(key) }
}
export async function submit(url, body, label) {
  if (!owner) throw new Error('Cần đăng nhập để đồng bộ.')
  const key = 'qntd:' + body.MaYeuCau
  const row = { owner, body, label, url, at: Date.now() }
  await set(key, row)
  try {
    if (navigator.onLine) return await deliver(key, row)
  } catch (e) {
    if (e.response && [400,403,404,409,422].includes(e.response.status)) {
      if (owner === row.owner) await del(key)
      throw e
    }
  } finally { await refreshQueue() }
  return null
}
export async function sync() {
  if (!owner || syncing) return
  syncing = true
  syncError.value = ''
  try {
    await refreshQueue()
    if (!navigator.onLine || !pending.value.length) return
    const {data} = await api.get('/auth/me')
    const who = data.data || data
    if ([who.MaTK,who.MaCS].join('/') !== owner) return
    for (const [key,row] of await list()) {
      if (await deliver(key,row)) window.dispatchEvent(new Event('synced'))
    }
  } catch (e) { syncError.value = e.response?.data?.message || 'Chưa đồng bộ được. Hãy kiểm tra kết nối.' }
  finally { syncing = false; await refreshQueue() }
}
window.addEventListener('online', sync)
