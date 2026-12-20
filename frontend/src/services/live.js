import { ref } from 'vue'
import { clearReads } from './api.js'
import { affectedPages } from './topics.js'

export const connected = ref(false)
const listeners = new Set()

export function subscribe(listener) {
  listeners.add(listener)
  return () => listeners.delete(listener)
}

// One socket per authenticated tab. The relay never supplies business data.
export function startLive(reloadProfile) {
  let socket, retry, stopped = false, missed = false, checkProfile = false
  function invalidate(topic) {
    if (stopped || (topic !== 'refresh' && !Object.hasOwn(affectedPages, topic))) return
    clearReads()
    if (topic === 'access') checkProfile = true
    if (document.hidden) { missed = true; return }
    if (checkProfile) {
      checkProfile = false
      void reloadProfile()
    }
    for (const listener of listeners) listener(topic)
  }
  function resume() {
    if (document.hidden) return
    if (missed || !connected.value) {
      missed = false
      invalidate('refresh')
    }
  }
  function synced() { invalidate('refresh') }
  function connect() {
    if (stopped) return
    const protocol = location.protocol === 'https:' ? 'wss:' : 'ws:'
    socket = new WebSocket(protocol + '//' + location.host + '/live')
    socket.onopen = () => {
      connected.value = true
      if (missed) {
        checkProfile = true
        resume()
      }
    }
    socket.onmessage = event => invalidate(event.data)
    socket.onclose = () => {
      connected.value = false
      missed = true
      if (!stopped) retry = setTimeout(connect, 5000)
    }
  }
  connect()
  const poll = setInterval(() => {
    if (!connected.value && !document.hidden && navigator.onLine) invalidate('refresh')
  }, 5000)
  document.addEventListener('visibilitychange', resume)
  window.addEventListener('synced', synced)
  return () => {
    stopped = true
    clearTimeout(retry)
    clearInterval(poll)
    document.removeEventListener('visibilitychange', resume)
    window.removeEventListener('synced', synced)
    connected.value = false
    socket.onopen = socket.onmessage = socket.onclose = null
    socket.close()
  }
}
