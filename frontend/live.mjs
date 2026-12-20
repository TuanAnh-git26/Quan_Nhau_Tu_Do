// Laravel is the only publisher. Clients read the actual data via Sanctum.
import { createServer } from 'node:http'
import { WebSocketServer, WebSocket } from 'ws'
import { affectedPages } from './src/services/topics.js'

const server = createServer((req, res) => {
  if (req.method !== 'POST' || req.url !== '/changed' || req.headers.origin) {
    res.writeHead(404).end()
    return
  }
  // Older Laravel installations send a generic invalidation.
  const topic = req.headers['x-qntd-topic'] ?? 'refresh'
  if (topic !== 'refresh' && !Object.hasOwn(affectedPages, topic)) {
    res.writeHead(400).end()
    return
  }
  for (const client of relay.clients) {
    if (client.readyState === WebSocket.OPEN) client.send(topic)
  }
  res.writeHead(204).end()
})
const relay = new WebSocketServer({ server, path: '/live', maxPayload: 128 })
relay.on('connection', client => {
  client.alive = true
  client.on('pong', () => { client.alive = true })
  client.on('error', () => client.terminate())
})
// Detect broken LAN connections even if neither side received a close frame.
setInterval(() => {
  for (const client of relay.clients) {
    if (!client.alive) client.terminate()
    else if (client.readyState === WebSocket.OPEN) {
      client.alive = false
      client.ping()
    }
  }
}, 15000).unref()
server.listen(8787, '127.0.0.1')
