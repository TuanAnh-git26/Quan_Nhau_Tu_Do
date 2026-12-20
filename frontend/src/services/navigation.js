import { onActivated, ref, watch } from 'vue'

// Only navigation identifiers are persisted. Never restore forms or API data.
const storageKey = 'qntd:navigation'
export function locationKey(user) {
  return user ? [user.MaTK, user.MaCS, user.MaVaiTro].join('/') : ''
}

function read() {
  try { return JSON.parse(sessionStorage.getItem(storageKey)) || {} }
  catch { return {} }
}

export function readLocation(user, pages) {
  const state = read()
  return state.owner === locationKey(user) && pages.some(p => p.id === state.page)
    ? state.page : 'dashboard'
}

export function rememberLocation(user, page) {
  try {
    if (!user) sessionStorage.removeItem(storageKey)
    else {
      const state = read()
      const owner = locationKey(user)
      if (state.owner !== owner || state.page !== page) {
        sessionStorage.setItem(storageKey, JSON.stringify({ owner, page }))
      }
    }
  } catch { /* Storage may be disabled. */ }
}

export function useSection(page, allowed, fallback = allowed[0]) {
  const state = read()
  const choice = ref(state.page === page && allowed.includes(state.section) ? state.section : fallback)
  function rememberSection(section) {
    const current = read()
    if (current.page !== page || !allowed.includes(section)) return
    try { sessionStorage.setItem(storageKey, JSON.stringify({ ...current, section })) }
    catch { /* Navigation still works in memory. */ }
  }
  watch(choice, rememberSection, { flush: 'sync' })
  onActivated(() => rememberSection(choice.value))
  return choice
}
