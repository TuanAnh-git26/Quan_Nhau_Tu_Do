<script setup>
import { ref, onMounted, onDeactivated, onBeforeUnmount } from 'vue'
import { AlertTriangle, CheckCircle2, Info, X, XCircle } from 'lucide-vue-next'

defineProps({
  kind: { type: String, default: 'info' },
  title: { type: String, default: '' },
})
const emit = defineEmits(['dismiss'])
const icons = { success: CheckCircle2, error: XCircle, warning: AlertTriangle, info: Info }
const titles = { success: 'Thành công', error: 'Có lỗi xảy ra', warning: 'Cần lưu ý', info: 'Thông báo' }
const visible = ref(true)
let timer
function dismiss() {
  clearTimeout(timer)
  if (!visible.value) return
  visible.value = false
  emit('dismiss')
}
onMounted(() => { timer = setTimeout(dismiss, 5000) })
onDeactivated(dismiss)
onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <Teleport to="#toast-region">
    <aside v-if="visible" class="toast" :class="kind" :role="kind === 'error' ? 'alert' : 'status'">
      <component :is="icons[kind]" :size="20" aria-hidden="true" />
      <div>
        <strong>{{ title || titles[kind] }}</strong>
        <div class="toast-body"><slot /></div>
      </div>
      <button type="button" class="close" aria-label="Ẩn thông báo" @click="dismiss"><X :size="17" /></button>
    </aside>
  </Teleport>
</template>

<style scoped>
:global(#toast-region) {
  position:fixed; top:16px; right:16px; z-index:1200;
  display:flex; flex-direction:column; gap:10px;
  width:min(380px, calc(100vw - 32px)); pointer-events:none;
}
.toast {
  --accent:#185977;
  display:grid; grid-template-columns:auto minmax(0,1fr) auto;
  gap:10px; padding:16px; background:white;
  border:1px solid #d4e2ea; border-left:4px solid var(--accent); border-radius:14px;
  box-shadow:0 8px 32px #102b4526; color:#193c52;
  font-size:14px; line-height:1.5; overflow-wrap:anywhere; pointer-events:auto;
  max-height:calc(100dvh - 32px); overflow:auto;
}
.toast.success { --accent:#126747; }
.toast.warning { --accent:#975010; }
.toast.error { --accent:#ad3035; }
.toast > svg, strong { color:var(--accent); }
.toast > svg { margin-top:1px; }
.toast-body { margin-top:4px; font-size:13px; }
.toast-body :deep(p) { margin:4px 0 0; }
.toast-body :deep(button), .close {
  border:0; background:transparent; font:inherit; font-weight:700;
  color:#185977; cursor:pointer; padding:6px 0;
}
.toast-body :deep(button:hover) { text-decoration:underline; }
.close { display:grid; place-items:center; width:34px; height:34px; border-radius:8px; margin:-6px -6px 0 0; }
.close:hover { background:#edf4f8; }
@media print { .toast { display:none; } }
</style>
