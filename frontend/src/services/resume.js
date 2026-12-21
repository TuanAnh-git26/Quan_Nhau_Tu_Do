import { onActivated, onDeactivated, onUnmounted } from 'vue'
import { readGeneration } from './api.js'
import { connected, subscribe } from './live.js'
import { affects } from './topics.js'

// Coalesce bursts, keep one trailing refresh during an in-flight read, and
// defer while an edit is open. Deactivated KeepAlive pages refresh on return.
export function useResume(refresh, {
  page, blocked, live = refresh, interval = 10000, leave, failed,
} = {}) {
  let clock
  let first = true
  let last = Date.now()
  let version = readGeneration()
  let unsubscribe, timer, running = false, dirty = false

  function schedule(topic) {
    if (!affects(topic, page)) return
    dirty = true
    if (!timer && !running) timer = setTimeout(flush, 120)
  }
  async function flush() {
    timer = undefined
    if (!unsubscribe || !dirty) return
    if (blocked?.()) {
      timer = setTimeout(flush, 350)
      return
    }
    running = true
    dirty = false
    last = Date.now()
    version = readGeneration()
    try { await live() }
    catch (error) { console.warn('Không cập nhật được dữ liệu', error.message) }
    finally {
      running = false
      if (dirty && unsubscribe) schedule('refresh')
    }
  }
  onActivated(() => {
    unsubscribe = subscribe(schedule)
    // Booking windows can start or expire even without a write event.
    if (page === 'areas-tables' || page === 'orders') {
      clock = setInterval(() => {
        if (connected.value && !document.hidden) schedule('dining')
      }, 30000)
    }
    if (first) {
      first = false
      return
    }
    const now = Date.now()
    if (!failed?.() && version === readGeneration() && now - last < interval) return
    if (running || blocked?.()) return schedule('refresh')
    last = now
    version = readGeneration()
    void refresh()
  })
  function stop() {
    if (!unsubscribe) return
    unsubscribe()
    unsubscribe = undefined
    clearInterval(clock)
    clearTimeout(timer)
    timer = undefined
    dirty = false
    leave?.()
  }
  onDeactivated(stop)
  onUnmounted(stop)
}
