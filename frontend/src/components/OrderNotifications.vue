<script setup>
import { computed, onActivated, onDeactivated, onUnmounted, ref, watch } from 'vue'
import { Bell, CheckCircle2, AlertTriangle, X } from 'lucide-vue-next'

const props = defineProps({
  items: { type: Array, required: true },
  account: { type: [String, Number], required: true },
  branch: { type: String, required: true },
})
defineEmits(['read'])

const open = ref(false)
const active = ref(true)
const preview = ref([])
const warning = computed(() => preview.value.some(item => item.ChoNguyenLieu))
const storageKey = computed(() => 'pos:shown:' + props.account + ':' + props.branch)
let timer
let seen = new Set()

function hide() {
  clearTimeout(timer)
  preview.value = []
}
function showList() {
  hide()
  open.value = true
}
function leave() {
  active.value = false
  open.value = false
  hide()
}
onDeactivated(leave)
onUnmounted(leave)
onActivated(() => { active.value = true })

// Showing a toast does not acknowledge the notification on the server.
watch(storageKey, key => {
  open.value = false
  hide()
  try { seen = new Set(JSON.parse(sessionStorage.getItem(key) || '[]')) }
  catch { seen = new Set() }
}, { immediate: true })

watch([() => props.items, active], ([items, visible]) => {
  if (!visible || !props.branch) return
  const unread = new Set(items.map(item => item.MaTB))
  const fresh = items.filter(item => !seen.has(item.MaTB))
  if (!items.length) open.value = false
  preview.value = preview.value.filter(item => unread.has(item.MaTB))
  if (!fresh.length) return

  // Only remember IDs in this tab. A repeated refresh never extends the timer.
  seen = new Set([...seen, ...unread].slice(-1000))
  try { sessionStorage.setItem(storageKey.value, JSON.stringify([...seen])) }
  catch { /* In-memory deduplication still works with storage disabled. */ }
  if (open.value) return
  hide()
  preview.value = fresh
  timer = setTimeout(hide, 5000)
}, { immediate: true })
</script>

<template>
  <button v-if="items.length" class="secondary-btn notice-toggle" type="button"
    :aria-expanded="open" :aria-label="'Thông báo chưa đọc: ' + items.length"
    @click="open ? open = false : showList()">
    <Bell :size="17" aria-hidden="true" /> {{ items.length }}
  </button>
  <Teleport to="body">
    <aside v-if="active && preview.length" class="pos-note toast" :class="{ warning }" role="status">
      <component :is="warning ? AlertTriangle : CheckCircle2" :size="20" aria-hidden="true" />
      <div>
        <strong>{{ preview.length > 1 ? preview.length + ' thông báo mới' : warning ? 'Thiếu nguyên liệu' : 'Món đã hoàn tất' }}</strong>
        <p v-for="item in preview.slice(0, 2)" :key="item.MaTB">{{ item.NoiDung }}</p>
        <button v-if="preview.length > 1" type="button" @click="showList">Xem tất cả ({{ items.length }})</button>
        <button v-else type="button" @click="$emit('read', preview[0])">Đã đọc</button>
      </div>
      <button type="button" class="close" aria-label="Ẩn thông báo" @click="hide"><X :size="17" /></button>
    </aside>
    <aside v-if="active && open" class="pos-note inbox" aria-label="Thông báo chưa đọc" @keydown.esc="open = false">
      <header>
        <strong>Chưa đọc ({{ items.length }})</strong>
        <button type="button" class="close" aria-label="Đóng thông báo" @click="open = false"><X :size="17" /></button>
      </header>
      <div v-for="item in items" :key="item.MaTB" :class="{ warning: item.ChoNguyenLieu }">
        <p>{{ item.NoiDung }}</p>
        <button type="button" @click="$emit('read', item)">Đã đọc</button>
      </div>
    </aside>
  </Teleport>
</template>

<style scoped>
.notice-toggle { display:inline-flex; align-items:center; justify-content:center; gap:6px; }
.pos-note {
  position:fixed; top:16px; right:16px; z-index:110;
  width:min(380px, calc(100vw - 32px)); max-height:calc(100dvh - 32px);
  overflow:auto; overscroll-behavior:contain;
  background:white; border:1px solid #d4e2ea; border-radius:14px;
  box-shadow:0 8px 32px #102b4526;
  color:#193c52; font-size:14px; line-height:1.5; overflow-wrap:anywhere;
}
.toast { display:grid; grid-template-columns:auto 1fr auto; gap:10px; padding:16px; border-left:4px solid #16805c; }
.toast > svg, .toast strong { color:#126747; }
.toast > svg { margin-top:1px; }
.toast.warning { border-left-color:#cb7822; }
.warning > svg, .warning strong, .warning p { color:#8d470e; }
.pos-note p { margin:4px 0 0; font-size:13px; }
.pos-note button { border:none; background:transparent; font:inherit; font-size:13px; font-weight:700; color:#185977; cursor:pointer; padding:6px 0; }
.pos-note button:hover { text-decoration:underline; }
.pos-note .close { display:grid; place-items:center; width:34px; height:34px; border-radius:8px; margin:-6px -6px 0 0; }
.pos-note .close:hover { background:#edf4f8; }
.inbox { max-height: min(65dvh, 520px); }
.inbox header { position:sticky; top:0; display:flex; justify-content:space-between; align-items:center; background:#f3f8fa; padding:14px 18px; }
.inbox > div { padding:10px 18px; border-top:1px solid #e6edf2; }
</style>
