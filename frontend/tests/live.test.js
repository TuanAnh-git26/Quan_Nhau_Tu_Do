import test from 'node:test'
import assert from 'node:assert/strict'
import { startLive, subscribe, connected } from '../src/services/live.js'
import { readGeneration } from '../src/services/api.js'
import { affects } from '../src/services/topics.js'

test('signals cover every screen and ignore unrelated lists', () => {
  const scenarios = {
    dashboard: 'finance', menu: 'catalog', categories: 'catalog', 'areas-tables': 'dining',
    reservations: 'dining', orders: 'catalog', 'bep-bar': 'orders', complaints: 'complaints',
    inventory: 'inventory', cashier: 'orders', hr: 'hr', finance: 'cashier', system: 'support',
  }
  for (const [page, topic] of Object.entries(scenarios)) {
    assert.ok(affects(topic, page), page)
    assert.ok(affects('refresh', page), page)
  }
  assert.equal(affects('complaints', 'menu'), false)
  assert.equal(affects('catalog', 'finance'), false)
  assert.equal(affects('unknown', 'system'), false)
})

test('single socket invalidates reads, catches up after hide/reconnect, stops on logout', t => {
  t.mock.timers.enable({ apis: ['setTimeout', 'setInterval'] })
  const sockets = []
  const events = []
  let profiles = 0
  const globals = {
    document: Object.assign(new EventTarget(), { hidden: false }),
    window: new EventTarget(),
    location: { protocol: 'https:', host: 'example.test' },
    navigator: { onLine: true },
    WebSocket: class {
      constructor(url) { this.url = url; sockets.push(this) }
      close() { this.closed = true }
    },
  }
  for (const [name, value] of Object.entries(globals)) {
    const original = Object.getOwnPropertyDescriptor(globalThis, name)
    Object.defineProperty(globalThis, name, { configurable: true, value })
    t.after(() => {
      if (original) Object.defineProperty(globalThis, name, original)
      else delete globalThis[name]
    })
  }
  const unsubscribe = subscribe(topic => events.push(topic))
  t.after(unsubscribe)
  const stop = startLive(() => profiles++)
  assert.equal(sockets[0].url, 'wss://example.test/live')
  sockets[0].onopen()
  const version = readGeneration()
  sockets[0].onmessage({ data: 'invalid' })
  sockets[0].onmessage({ data: 'catalog' })
  assert.equal(readGeneration(), version + 1)
  document.hidden = true
  sockets[0].onmessage({ data: 'access' })
  sockets[0].onmessage({ data: 'orders' })
  assert.deepEqual(events, ['catalog'])
  document.hidden = false
  document.dispatchEvent(new Event('visibilitychange'))
  assert.equal(profiles, 1)
  assert.deepEqual(events, ['catalog', 'refresh'])
  sockets[0].onclose()
  t.mock.timers.tick(5000)
  assert.equal(sockets.length, 2)
  assert.equal(events.length, 3)
  sockets[1].onopen()
  assert.equal(events.length, 4)
  assert.equal(profiles, 2)
  assert.equal(connected.value, true)
  stop()
  document.dispatchEvent(new Event('visibilitychange'))
  window.dispatchEvent(new Event('synced'))
  t.mock.timers.tick(15000)
  assert.equal(events.length, 4)
  assert.equal(connected.value, false)
  assert.ok(sockets[1].closed)
})
