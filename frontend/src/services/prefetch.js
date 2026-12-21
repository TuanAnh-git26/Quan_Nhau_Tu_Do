import { allowed } from './sections.js'
import api, { hasPendingReads, readGeneration } from './api.js'
import { PAGE_SIZE } from './paging.js'

// Only the initially visible lists. Forms, details and transactions stay on demand.
export function openingReads(user, branches, date = new Date()) {
  const rights = new Set(user.Quyen)
  const can = (...codes) => rights.has('*') || codes.some(code => rights.has(code))
  const reads = {}
  const add = (page, url, params) => (reads[page] ??= []).push({ url, params })
  const first = branches[0]?.MaCS
  if (!first) return reads
  const branch = { MaCS: String(first) }
  const MaCS = String(branches.find(b => String(b.MaCS) === String(user.MaCS))?.MaCS || first)
  const page = { page: 1, per_page: PAGE_SIZE }
  const today = date.toLocaleDateString('sv-SE')
  const period = { from: today.slice(0, 7) + '-01', to: today }
  const hasMenu = can('UC2.1', 'UC2.2', 'UC2.3')
  if (can('UC2.1', 'UC2.2', 'UC2.4')) add('dashboard', '/categories')
  if (hasMenu) add('dashboard', '/menu-items', { MaCS })
  if (can('UC7.5')) add('dashboard', '/finance/dashboard', { MaCS, ...period })
  if (can('UC4.1')) add('dashboard', '/inventory/dashboard', { MaCS })
  if (can('UC2.1')) {
    add('menu', '/menu-items', branch)
    add('menu', '/categories')
    add('categories', '/categories')
  }
  if (can('UC1.2')) {
    add('areas-tables', '/areas', branch)
    add('areas-tables', '/tables', branch)
  }
  if (can('UC1.1','UC1.3')) {
    add('reservations', '/reservations', branch)
    if (can('UC1.1')) add('reservations', '/employees', branch)
  }
  if (can('UC2.2', 'UC2.3')) {
    for (const url of ['/orders', '/tables', '/menu-items', '/employees', '/orders/supervisors']) {
      add('orders', url, branch)
    }
    if (user.Quyen.includes('UC2.4')) add('orders', '/service-notifications', branch)
  }
  if (can('UC3.1', 'UC3.2')) {
    add('bep-bar', '/bep-bar/orders', { ...branch, BoPhan: user.TenVaiTro === 'Bar' ? 'Bar' : 'Bep', board: 1 })
    if (can('UC2.4')) add('bep-bar', '/service-notifications', branch)
  }
  if (can('UC2.5')) add('complaints', '/complaints', { MaCS, ...page })
  if (can('UC4.1')) {
    add('inventory', '/inventory/stock', branch)
    add('inventory', '/inventory/dashboard', branch)
  } else if (can('UC4.6')) add('inventory', '/suppliers')
  else if (can('UC4.2', 'UC4.7')) add('inventory', '/inventory/purchase-orders', branch)
  else if (can('UC4.3')) add('inventory', '/inventory/issues', branch)
  else if (can('UC4.4')) add('inventory', '/inventory/stocktakes', branch)
  else if (can('UC4.5')) add('inventory', '/inventory/recipes', branch)
  if (allowed(user, 'invoices') || allowed(user, 'shift')) {
    if (allowed(user, 'orders')) add('cashier', '/cashier/orders', { MaCS, ...page })
    else if (allowed(user, 'invoices')) add('cashier', '/cashier/invoices', { MaCS, ...page })
    else add('cashier', '/cashier/shift-reports', { MaCS, ...page })
    add('cashier', '/employees', { MaCS })
    if (can('UC5.6')) add('cashier', '/cashier/shifts', { MaCS })
  }
  if (can('UC6.1', 'UC6.2', 'UC6.3', 'UC6.4')) {
    if (!can('UC6.1','UC6.2','UC6.3') && can('UC6.4')) {
      add('hr', '/hr/payrolls', { ...page, MaCS, KyLuong: period.from })
    } else if (can('UC6.1')) add('hr', '/hr/employees', { ...page, MaCS })
    else add('hr', can('UC6.2') ? '/hr/shifts' : '/hr/attendance', { ...page, MaCS })
    if (can('UC6.1', 'UC6.2', 'UC6.4')) add('hr', '/hr/dashboard', { MaCS })
  }
  const finance = [
    ['UC7.5', 'dashboard'], ['UC7.1', 'vouchers'], ['UC7.3', 'promotions'],
    ['UC7.4', 'promotion-performance'], ['UC7.6', 'budgets'], ['UC7.2', 'reconciliation'],
  ].find(([code]) => can(code))?.[1]
  if (finance) {
    const params = finance === 'dashboard' ? { MaCS, ...period } : { ...page, MaCS }
    if (['vouchers', 'reconciliation'].includes(finance)) Object.assign(params, period)
    add('finance', '/finance/' + finance, params)
  }
  if (can('UC8.3')) add('system', '/system/accounts', page)
  else if (can('UC8.4')) add('system', '/system/audit', page)
  else if (can('UC8.5')) add('system', '/system/tickets', page)
  return reads
}

// Run one speculative request at a time. A normal view can always start
// immediately and join a matching request through the shared API client.
export function createPrefetch(user, pages, visited) {
  const version = readGeneration()
  let timer, stopped = false, running = false, plan, branches
  const queue = pages.filter(page => !visited.has(page))
  const valid = () => !stopped && readGeneration() === version
  function schedule(delay) {
    clearTimeout(timer)
    if (valid() && !running && queue.length) timer = setTimeout(step, delay)
  }
  async function step() {
    if (!valid()) return
    if (document.hidden || !navigator.onLine || hasPendingReads()) return schedule(150)
    running = true
    try {
      if (!plan || !api.peek('/branches')) {
        const { data } = await api.openList('/branches')
        branches = Array.isArray(data) ? data : data?.data || []
        plan = openingReads(user, branches)
      } else {
        while (queue.length) {
          const page = queue[0]
          if (visited.has(page) || !plan[page]?.length) {
            queue.shift()
            continue
          }
          const { url, params } = plan[page].shift()
          await api.prefetch(url, params)
          break
        }
      }
    } catch (error) {
      // A failed preview is retried by the real screen, never cached.
      if (!plan || !error.response || error.response.status === 429) stopped = true
    } finally {
      running = false
      schedule(30)
    }
  }
  schedule(350)
  return {
    prioritize(page) {
      if (!valid() || visited.has(page) || !pages.includes(page)) return
      const index = queue.indexOf(page)
      if (index !== -1) queue.splice(index, 1)
      else if (plan) plan[page] = openingReads(user, branches)[page]
      queue.unshift(page)
      schedule(0)
    },
    stop() { stopped = true; clearTimeout(timer) },
  }
}
