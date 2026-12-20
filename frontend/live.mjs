// Only invalidation signals cross this loopback relay. All data is fetched via Sanctum.
import { createServer } from 'node:http'
import { WebSocketServer, WebSocket } from 'ws'
const server = createServer((req, res) => {
  if (req.method !== 'POST' || req.url !== '/changed' || req.headers.origin) {
    res.writeHead(404).end()
    return
  }
  for (const client of relay.clients) {
    if (client.readyState === WebSocket.OPEN) client.send('refresh')
  }
  res.writeHead(204).end()
})
const relay = new WebSocketServer({ server, path: '/live', maxPayload: 128 })
server.listen(8787, '127.0.0.1')
