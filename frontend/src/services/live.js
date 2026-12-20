import { onActivated, onDeactivated, onUnmounted, ref } from 'vue'

export function useLive(refresh) {
  const connected = ref(false)
  let socket, retry, poll, stopped = true
  let busy = false, again = false
  async function update() {
    if (document.hidden || stopped) return
    if (busy) { again = true; return }
    busy = true
    try { await refresh() }
    catch (e) { console.warn('Không tải được trạng thái mới', e.message) }
    finally {
      busy = false
      if (again) { again = false; void update() }
    }
  }
  function connect(reconnecting = false) {
    const protocol = location.protocol === 'https:' ? 'wss:' : 'ws:'
    socket = new WebSocket(protocol + '//' + location.host + '/live')
    socket.onopen = () => {
      connected.value = true
      if (reconnecting) void update()
    }
    socket.onmessage = update
    socket.onclose = () => {
      connected.value = false
      if (!stopped) retry = setTimeout(() => connect(true), 10000)
    }
  }
  onActivated(() => {
    stopped = false
    connect()
    poll = setInterval(() => { if (!connected.value) void update() }, 5000)
    document.addEventListener('visibilitychange', update)
    window.addEventListener('synced', update)
  })
  function stop() {
    if (stopped) return
    again = false
    connected.value = false
    stopped = true
    clearTimeout(retry)
    clearInterval(poll)
    if (socket) {
      socket.onopen = socket.onmessage = socket.onclose = null
      socket.close()
    }
    document.removeEventListener('visibilitychange', update)
    window.removeEventListener('synced', update)
  }
  onDeactivated(stop)
  onUnmounted(stop)
  return connected
}
