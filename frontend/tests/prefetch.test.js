import test from 'node:test'
import assert from 'node:assert/strict'
import api, { clearReads } from '../src/services/api.js'
import { openingReads, createPrefetch } from '../src/services/prefetch.js'

const admin = { MaCS: 2, Quyen: ['*'] }
const branches = [{ MaCS: 1 }, { MaCS: 2 }]
const pages = ['dashboard', 'menu', 'categories', 'areas-tables', 'reservations', 'orders',
  'bep-bar', 'complaints', 'inventory', 'cashier', 'hr', 'finance', 'system']

test('opening requests match all 13 screens and their default branches', () => {
  const plan = openingReads(admin, branches)
  assert.deepEqual(Object.keys(plan), pages)
  assert.equal(plan.menu[0].params.MaCS, '1')
  assert.equal(plan.orders[0].params.MaCS, '1')
  assert.equal(plan.cashier[0].params.MaCS, '2')
  assert.equal(plan.hr[0].params.MaCS, '2')
  assert.equal(plan.hr[0].params.per_page, 10)
  assert.deepEqual(openingReads(admin, []), {})
})

test('a bar worker only warms the bar board, without staff or financial requests', () => {
  const plan = openingReads({ Quyen: ['UC3.1'], TenVaiTro: 'Bar' }, branches)
  assert.deepEqual(Object.keys(plan), ['bep-bar'])
  assert.deepEqual(plan['bep-bar'], [{
    url: '/bep-bar/orders', params: { MaCS: '1', BoPhan: 'Bar', board: 1 },
  }])
  assert.deepEqual(openingReads({ Quyen: ['UC8.2'] }, branches), {})
})

test('warm requests yield to the active page, honor priority, and stop on session change', async t => {
  clearReads()
  t.mock.timers.enable({ apis: ['Date', 'setTimeout'], now: 1000 })
  globalThis.document = { hidden: true }
  t.after(() => { delete globalThis.document })
  Object.defineProperty(navigator, 'onLine', { value: true, configurable: true })
  t.after(() => { delete navigator.onLine })
  const hits = []
  const gate = Promise.withResolvers()
  api.defaults.adapter = async config => {
    hits.push(config.url)
    if (config.url === '/foreground') await gate.promise
    return { config, data: branches }
  }
  const tick = async ms => {
    t.mock.timers.tick(ms)
    await new Promise(resolve => setImmediate(resolve))
  }
  const queue = createPrefetch(admin, pages, new Set(['dashboard']))
  await tick(400)
  assert.deepEqual(hits, [])
  document.hidden = false
  const foreground = api.get('/foreground')
  await tick(180)
  assert.deepEqual(hits, ['/foreground'])
  gate.resolve()
  await foreground
  await tick(180)
  queue.prioritize('system')
  await tick(1)
  assert.deepEqual(hits, ['/foreground', '/branches', '/system/accounts'])
  clearReads()
  await tick(1000)
  assert.equal(hits.length, 3)
  queue.stop()
})

test('operational preview is isolated, never replaces live reads and expires', async t => {
  clearReads()
  t.mock.timers.enable({ apis: ['Date', 'setTimeout'], now: 1000 })
  let count = 0
  api.defaults.adapter = async config => ({ config, data: [++count] })
  const params = { MaCS: '1' }
  await api.prefetch('/orders', params)
  await api.prefetch('/orders', params)
  assert.deepEqual(api.peek('/orders', params).data, [1])
  assert.equal(api.peek('/orders', { MaCS: '2' }), undefined)
  assert.deepEqual((await api.get('/orders', { params })).data, [2])
  t.mock.timers.tick(30001)
  assert.equal(api.peek('/orders', params), undefined)
  await api.prefetch('/orders', params)
  await api.post('/orders', {})
  assert.equal(api.peek('/orders', params), undefined)
})

test('shift supervision opens attendance and handover without collecting money or reading salaries', () => {
  const plan = openingReads({ Quyen: ['UC1.3','UC5.6','UC6.3'], TenVaiTro: 'Giam sat' }, branches)
  assert.deepEqual(plan.hr.map(r => r.url), ['/hr/attendance'])
  assert.deepEqual(plan.cashier.map(r => r.url), ['/cashier/shift-reports','/employees','/cashier/shifts'])
  assert.deepEqual(plan.reservations.map(r => r.url), ['/reservations'])
})

test('separate service requests, discounts, and payroll permissions', () => {
  assert.equal(openingReads({ Quyen: ['UC2.2','UC5.1'] }, branches).cashier, undefined)
  const plan = openingReads({ Quyen: ['UC5.3','UC6.4'] }, branches)
  assert.deepEqual(plan.cashier.map(r => r.url), ['/cashier/invoices','/employees'])
  assert.equal(plan.hr[0].url, '/hr/payrolls')
})
