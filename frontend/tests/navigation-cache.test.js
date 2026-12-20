import { test, beforeEach } from 'node:test'
import assert from 'node:assert/strict'
import api, { clearReads } from '../src/services/api.js'

const menu = '/menu-items'
const params = { MaCS: 1 }
let hits
beforeEach(t => {
  clearReads()
  hits = 0
  t.mock.timers.enable({ apis: ['Date', 'setTimeout'], now: 1000 })
  api.defaults.adapter = async config => ({ config, data: [{ id: ++hits }] })
})

test('reuse dashboard data by branch and query, isolate edits, force manual refresh', async () => {
  const dashboard = await api.get(menu, { params })
  dashboard.data[0].id = 0
  assert.equal((await api.openList(menu, { params })).data[0].id, 1)
  await api.openList(menu, { params: { MaCS: 2 } })
  await api.openList(menu, { params: { ...params, search: 'nem' } })
  assert.equal(hits, 3)
  await api.get(menu, { params })
  assert.equal(hits, 4)
})

test('share concurrent requests, expire snapshots and invalidate on writes', async t => {
  await Promise.all([api.openList('/areas'), api.openList('/areas')])
  assert.equal(hits, 1)
  t.mock.timers.tick(10001)
  await api.openList('/areas')
  assert.equal(hits, 2)
  await api.patch('/areas/1', {})
  await api.openList('/areas')
  assert.equal(hits, 4)
})

test('a response from a previous session cannot repopulate snapshots', async () => {
  const previous = api.openList(menu)
  clearReads()
  await previous
  await api.openList(menu)
  assert.equal(hits, 2)
})

test('show saved menu while refreshing it, discard it after one minute', async t => {
  await api.openList(menu)
  t.mock.timers.tick(11000)
  const update = Promise.withResolvers()
  const cached = await api.openList(menu, {}, update.resolve, update.reject)
  assert.equal(cached.data[0].id, 1)
  assert.equal((await update.promise).data[0].id, 2)
  t.mock.timers.tick(60001)
  assert.equal((await api.openList(menu, {}, assert.fail)).data[0].id, 3)
})

test('failed reads can be retried and operational reads stay live', async () => {
  const adapter = api.defaults.adapter
  api.defaults.adapter = async () => { throw new Error('offline') }
  await assert.rejects(api.openList(menu), /offline/)
  api.defaults.adapter = adapter
  await api.openList(menu)
  for (const url of ['/cashier/invoices', '/orders', '/bep-bar/orders']) {
    await api.get(url)
    await api.get(url)
  }
  assert.equal(hits, 7)
})
