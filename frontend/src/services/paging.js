import { computed, ref, watch } from 'vue'

export const PAGE_SIZE = 10

// Keep full collections available for totals, edits and select options.
export function usePagedRows(source) {
  const page = ref(1)
  const total = computed(() => source.value.length)
  const rows = computed(() => source.value.slice((page.value - 1) * PAGE_SIZE, page.value * PAGE_SIZE))
  watch(total, n => { page.value = Math.min(page.value, Math.max(1, Math.ceil(n / PAGE_SIZE))) })
  return { page, rows, total }
}
