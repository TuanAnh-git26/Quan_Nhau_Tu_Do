import { onActivated, onDeactivated } from 'vue'
import { readGeneration } from './api.js'

// onActivated also runs on first mount. Leave that load to the view.
// Changes in another view invalidate the cooldown, even on a quick round trip.
export function useResume(refresh, { interval = 10000, leave, failed } = {}) {
  let first = true
  let last = Date.now()
  let version = readGeneration()
  onActivated(() => {
    if (first) {
      first = false
      return
    }
    const now = Date.now()
    if (!failed?.() && version === readGeneration() && now - last < interval) return
    last = now
    version = readGeneration()
    void refresh()
  })
  onDeactivated(() => leave?.())
}
