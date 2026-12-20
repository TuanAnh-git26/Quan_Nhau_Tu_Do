import test from 'node:test'
import assert from 'node:assert/strict'
import { createRenderer, h, KeepAlive, nextTick, ref } from 'vue'
import { useResume } from '../src/services/resume.js'
import { clearReads } from '../src/services/api.js'

// A minimal host runs Vue's real activation/deactivation hooks without a browser.
const renderer = createRenderer({
  createElement: () => ({}),
  insert(node, parent) { node.parent = parent },
  remove(node) { node.parent = null },
  parentNode: node => node.parent,
  nextSibling: () => null,
})

test('13 screens keep state, refresh after writes or expiry and reset on session change', async t => {
  t.mock.timers.enable({ apis: ['Date'], now: 1000 })
  const active = ref(0)
  const owner = ref(1)
  const mounted = [], resumed = [], left = []
  const views = Array.from({ length: 13 }, (_, index) => ({
    setup() {
      mounted.push(index)
      useResume(() => resumed.push(index), { leave: () => left.push(index) })
      return () => h('section')
    },
  }))
  const app = renderer.createApp({
    render: () => h(KeepAlive, { key: owner.value, max: 13 }, () => h(views[active.value])),
  })
  app.mount({})
  async function go(index) {
    active.value = index
    await nextTick()
  }
  for (let i = 1; i < 13; i++) await go(i)
  await go(0)
  assert.equal(mounted.length, 13)
  assert.deepEqual(left, mounted)
  assert.deepEqual(resumed, [])
  clearReads()
  await go(1)
  assert.deepEqual(resumed, [1])
  await go(0)
  await go(1)
  assert.deepEqual(resumed, [1, 0])
  t.mock.timers.tick(10001)
  await go(0)
  assert.deepEqual(resumed, [1, 0, 0])
  owner.value++
  await nextTick()
  await go(1)
  assert.equal(mounted.length, 15)
  app.unmount()
})
