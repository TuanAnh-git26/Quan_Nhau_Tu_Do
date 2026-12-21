<script setup>
import ToastMessage from '../components/ToastMessage.vue'
import IncomeLabel from '../components/IncomeLabel.vue'
import PageIntro from '../components/PageIntro.vue'
import { useResume } from '../services/resume'
import { computed, onMounted, onUnmounted, ref } from 'vue'
import api from '../services/api'
import '../styles/qntd-modules.css'

const props = defineProps({
  user: { type: Object, required: true },
  navigation: { type: Array, default: () => [] },
})
const emit = defineEmits(['navigate'])
const has = uc => (props.user?.Quyen || []).includes('*') || (props.user?.Quyen || []).includes(uc)
const maySeeMenu = computed(() => ['UC2.1', 'UC2.2', 'UC2.3'].some(has))
const maySeeCategories = computed(() => ['UC2.1', 'UC2.2', 'UC2.4'].some(has))
const maySeeFinance = computed(() => has('UC7.5'))
const director = computed(() => props.user.TenVaiTro === 'Ban giam doc')
const maySeeInventory = computed(() => has('UC4.1') || (director.value && has('UC4.7')))
const approvals = ref([])
const approving = ref(false)
const success = ref('')
const peak = computed(() => Math.max(1, ...(finance.value?.TheoNgay || []).map(x => Number(x.Tong))))
async function approve(row) {
  if (approving.value || !confirm('Duyệt ' + row.label + ' · ' + money(row.amount) + '?')) return
  approving.value = true
  try {
    await api.post(row.url, { MaNVDuyet: props.user.MaNV, ...(row.po ? {} : { TrangThai: 'Da duyet' }) })
    success.value = 'Đã duyệt ' + row.label + '.'
    await loadMetrics(false, true)
  } catch (e) { error.value = failure(e) }
  finally { approving.value = false }
}
const canOpen = id => props.navigation.some(x => x.id === id)
const quickLinks = computed(() => props.navigation.filter(x => x.id !== 'dashboard'))

const branches = ref([])
const selectedBranch = ref(String(props.user?.MaCS || ''))
const currentDate = new Date().toLocaleDateString('sv-SE')
const from = ref(currentDate.slice(0, 7) + '-01')
const to = ref(currentDate)
const loadingBranches = ref(true)
const loadingMetrics = ref(false)
const error = ref('')
const categories = ref([])
const menuItems = ref([])
const finance = ref(null)
const inventory = ref(null)
let sequence = 0

const activeCategories = computed(() => categories.value.filter(x => x.TrangThai === 'Dang hoat dong').length)
const availableItems = computed(() => menuItems.value.filter(x => x.CoTheBan).length)
const missingPrices = computed(() => menuItems.value.filter(x => x.DonGia == null).length)
const money = value => new Intl.NumberFormat('vi-VN', {
  style: 'currency', currency: 'VND', maximumFractionDigits: 0,
}).format(Number(value || 0))
const failure = e => e?.response?.data?.message || e?.message || 'Không tải được dữ liệu.'

async function loadBranches(opening = false) {
  loadingBranches.value = true
  error.value = ''
  try {
    const { data } = await (opening ? api.openList : api.get)('/branches')
    branches.value = Array.isArray(data) ? data : []
    if (!branches.value.some(x => String(x.MaCS) === selectedBranch.value)) {
      selectedBranch.value = branches.value[0] ? String(branches.value[0].MaCS) : ''
    }
    await loadMetrics(opening)
  } catch (e) {
    error.value = 'Không tải được cơ sở: ' + failure(e)
  } finally {
    loadingBranches.value = false
  }
}

async function loadMetrics(opening = false, silent = false) {
  const fetchList = opening === true ? api.openList : api.get
  const id = ++sequence
  error.value = ''
  if (!silent) {
    categories.value = []
    menuItems.value = []
    finance.value = null
    inventory.value = null
    approvals.value = []
  }
  if (!selectedBranch.value) return

  if (from.value > to.value) {
    error.value = 'Ngày bắt đầu không được lớn hơn ngày kết thúc.'
    return
  }
  loadingMetrics.value = !silent
  const jobs = []
  if (maySeeCategories.value) jobs.push({ name: 'Danh mục', key: 'categories', task: fetchList('/categories') })
  if (maySeeMenu.value) jobs.push({ name: 'Thực đơn', key: 'menu', task: fetchList('/menu-items', { params: { MaCS: selectedBranch.value } }) })
  if (maySeeFinance.value) jobs.push({ name: 'Tài chính', key: 'finance', task: fetchList('/finance/dashboard', {
    params: { MaCS: selectedBranch.value, from: from.value, to: to.value },
  }) })

  if (maySeeInventory.value) jobs.push({ name: 'Kho', key: 'inventory', task: fetchList(has('UC4.1') ? '/inventory/dashboard' : '/inventory/director-summary', { params: { MaCS: selectedBranch.value } }) })

  if (director.value || has('*')) {
    const params = { MaCS: selectedBranch.value, TrangThai: 'Cho duyet', per_page: 10 }
    if (has('UC4.7')) jobs.push({ name: 'PO', key: 'po', task: fetchList('/inventory/purchase-orders', { params: { ...params, summary: 1 } }) })
    if (has('UC7.6')) jobs.push({ name: 'Ngân sách', key: 'budget', task: fetchList('/finance/budgets', { params }) })
  }

  // Các nguồn dữ liệu độc lập được tải đồng thời. Một phần lỗi không làm mất tất cả dữ liệu.
  const results = await Promise.allSettled(jobs.map(x => x.task))
  if (id !== sequence) return // Bỏ kết quả cũ khi người dùng chọn cơ sở khác.
  const errors = []
  approvals.value = []
  results.forEach((result, i) => {
    const key = jobs[i].key
    if (result.status === 'rejected') {
      errors.push(jobs[i].name + ': ' + failure(result.reason))
    } else if (key === 'categories') {
      categories.value = Array.isArray(result.value.data) ? result.value.data : []
    } else if (key === 'menu') {
      menuItems.value = Array.isArray(result.value.data) ? result.value.data : []
    } else if (key === 'po' || key === 'budget') {
      const po = key === 'po'
      const rows = po ? result.value.data : result.value.data.data
      for (const x of rows.slice(0, 10)) {
        approvals.value.push({
          po, author: po ? x.MaNV : x.MaNVLap, amount: po ? x.TongTien : x.SoTien,
          label: po ? 'PO #' + x.MaPO + ' · ' + x.TenNCC : 'Ngân sách #' + x.MaKHNS + ' · ' + x.TenKH + ' · ' + x.KyKeHoach,
          url: po ? '/inventory/purchase-orders/' + x.MaPO + '/approve' : '/finance/budgets/' + x.MaKHNS + '/status',
        })
      }
    } else if (key === 'inventory') {
      inventory.value = result.value.data || {}
    } else {
      finance.value = result.value.data || {}
    }
  })
  error.value = errors.join(' | ')
  loadingMetrics.value = false
}
function refresh() { void loadBranches() }
onMounted(() => loadBranches(true))
onUnmounted(() => { sequence++ })

useResume(() => selectedBranch.value ? loadMetrics(false, true) : loadBranches(), {
  page: 'dashboard',
  blocked: () => approving.value || loadingBranches.value || loadingMetrics.value,
  failed: () => error.value,
})
</script>

<template>
  <div class="ui-view ui-view--dashboard">
  <div class="qntd-module space-y-5 text-slate-800">
    <header class="module-header flex flex-wrap items-start justify-between gap-3">
      <PageIntro page="dashboard" />
      <button class="rounded-lg border bg-white px-4 py-2 text-sm disabled:opacity-50" :disabled="loadingBranches || loadingMetrics" @click="refresh">↻ Làm mới</button>
    </header>

    <ToastMessage v-if="error" :key="'error:' + error" kind="error">{{ error }}</ToastMessage>
    <ToastMessage v-if="success" :key="'success:' + success" kind="success" @dismiss="success = ''">{{ success }}</ToastMessage>
    <section class="filter-bar flex flex-wrap items-end gap-3 rounded-xl border bg-white p-4">
      <label class="min-w-52 flex-1 text-sm font-semibold">Cơ sở
        <select v-model="selectedBranch" class="mt-1 block w-full rounded-lg border p-2" :disabled="loadingBranches" @change="loadMetrics">
          <option v-for="branch in branches" :key="branch.MaCS" :value="String(branch.MaCS)">{{ branch.TenCS }}</option>
        </select>
      </label>
      <template v-if="maySeeFinance">
        <label class="text-sm font-semibold">Từ ngày<input v-model="from" type="date" class="mt-1 block rounded-lg border p-2" /></label>
        <label class="text-sm font-semibold">Đến ngày<input v-model="to" type="date" class="mt-1 block rounded-lg border p-2" /></label>
        <button class="rounded-lg bg-slate-800 px-4 py-2 text-sm font-semibold text-white" @click="loadMetrics">Xem báo cáo</button>
      </template>
    </section>

    <div v-if="loadingBranches || loadingMetrics" class="text-sm text-slate-500">Đang tải dữ liệu được phép truy cập...</div>

    <div v-if="maySeeFinance" class="dash-block">
      <h2 class="text-lg font-bold">Doanh thu – thu chi theo kỳ</h2>
      <div v-if="finance" class="dash-grid">
        <article v-for="[key, label] in [
          ['DoanhThuThanhToan', 'Doanh thu đã thanh toán'],
          ['ThuKhac', 'Thu nhập khác'],
          ['ChiKhac', 'Chi khác đã duyệt'],
          ['TongThu', 'Tổng thu'],
          ['ChenhLechThuChi', 'Chênh lệch thu – chi (chưa phải lợi nhuận)'],
        ]" :key="key" class="dash-card rounded-xl border bg-white p-5">
          <p class="text-sm text-slate-500"><IncomeLabel v-if="key === 'ThuKhac'" /><span v-else>{{ label }}</span></p>
          <strong class="mt-2 block text-xl">{{ money(finance[key]) }}</strong>
        </article>
        <article class="dash-card rounded-xl border bg-white p-5"><p class="text-sm text-slate-500">Giao dịch thành công</p><strong class="mt-2 block text-xl">{{ finance.GiaoDichThanhCong || 0 }}</strong></article>
      </div>
      <p v-else-if="!loadingMetrics" class="text-sm text-slate-500">Chưa có số liệu tài chính cho bộ lọc đã chọn.</p>
      <article v-if="finance?.TheoNgay?.length" class="dash-card rounded-xl border bg-white p-5">
        <h3 class="font-semibold">Doanh thu theo ngày có thanh toán</h3>
        <div class="max-h-48 overflow-auto">
          <div v-for="x in finance.TheoNgay" :key="x.Ngay" class="flex items-center gap-3 py-1 text-sm">
            <span>{{ x.Ngay }}</span>
            <div class="flex-1"><div class="h-2 rounded bg-slate-700" :style="{width: 100 * x.Tong / peak + '%'}"></div></div>
            <span>{{ money(x.Tong) }}</span>
          </div>
        </div>
      </article>
      <p class="text-xs text-slate-500">Số liệu chưa bao gồm đầy đủ giá vốn, tiền lương và các chi phí vận hành.</p>
    </div>

    <div v-if="(maySeeInventory && inventory) || (maySeeFinance && finance)" class="dash-block">
      <h2 class="text-lg font-bold">Cần xử lý</h2>
      <div class="dash-grid">
        <article v-if="maySeeInventory && inventory" class="dash-card rounded-xl border bg-white p-5">
          <p class="text-sm text-slate-500">Giá trị tồn sổ hiện tại</p>
          <strong class="mt-2 block text-xl">{{ money(inventory.GiaTriTonKho) }}</strong>
        </article>
        <article v-if="inventory" class="dash-card rounded-xl border bg-white p-5">
          <p class="text-sm text-slate-500">Đơn đặt hàng (PO) chờ duyệt</p>
          <strong class="mt-2 block text-2xl" :class="inventory.POChoDuyet ? 'text-amber-600' : ''">{{ inventory.POChoDuyet || 0 }}</strong>
          <button v-if="canOpen('inventory')" class="mt-3 text-xs font-semibold text-amber-700 hover:underline" @click="emit('navigate', 'inventory')">Mở Kho &amp; mua hàng →</button>
        </article>
        <article v-if="maySeeInventory && inventory" class="dash-card rounded-xl border bg-white p-5">
          <p class="text-sm text-slate-500">Nguyên liệu dưới mức tồn tối thiểu</p>
          <strong class="mt-2 block text-2xl" :class="inventory.SoNguyenLieuCanNhap ? 'text-rose-600' : ''">{{ inventory.SoNguyenLieuCanNhap || 0 }}</strong>
          <button v-if="canOpen('inventory')" class="mt-3 text-xs font-semibold text-amber-700 hover:underline" @click="emit('navigate', 'inventory')">Xem tồn kho →</button>
        </article>
        <article v-if="maySeeFinance && finance" class="dash-card rounded-xl border bg-white p-5">
          <p class="text-sm text-slate-500">Phiếu thu/chi chờ duyệt</p>
          <strong class="mt-2 block text-2xl" :class="finance.PhieuChoDuyet ? 'text-amber-600' : ''">{{ finance.PhieuChoDuyet || 0 }}</strong>
          <button v-if="canOpen('finance')" class="mt-3 text-xs font-semibold text-amber-700 hover:underline" @click="emit('navigate', 'finance')">Mở Tài chính →</button>
        </article>
      </div>
      <article v-if="approvals.length" class="dash-card rounded-xl border bg-white p-5">
        <h3 class="font-semibold">Chờ duyệt · tối đa 10 phiếu mới nhất mỗi loại</h3>
        <div class="max-h-48 overflow-auto">
          <div v-for="row in approvals" :key="row.url" class="flex flex-wrap items-center gap-3 py-2 text-sm">
            <span class="flex-1">{{ row.label }}</span><strong>{{ money(row.amount) }}</strong>
            <button v-if="director && user.MaNV && Number(row.author) !== Number(user.MaNV)" :disabled="approving" class="text-amber-700" @click="approve(row)">Duyệt</button>
          </div>
        </div>
      </article>
    </div>

    <div v-if="maySeeMenu || maySeeCategories" class="dash-block">
      <h2 class="text-lg font-bold">Thông tin thực đơn</h2>
      <div class="dash-grid">
        <article v-if="maySeeCategories" class="dash-card rounded-xl border bg-white p-5"><p class="text-sm text-slate-500">Danh mục đang hoạt động</p><strong class="mt-2 block text-2xl">{{ activeCategories }}</strong></article>
        <article v-if="maySeeMenu" class="dash-card rounded-xl border bg-white p-5"><p class="text-sm text-slate-500">Món đang có thể bán</p><strong class="mt-2 block text-2xl">{{ availableItems }}</strong></article>
        <article v-if="maySeeMenu" class="dash-card rounded-xl border bg-white p-5"><p class="text-sm text-slate-500">Món chưa có giá tại cơ sở</p><strong class="mt-2 block text-2xl">{{ missingPrices }}</strong></article>
      </div>
    </div>

    <section class="dash-card rounded-xl border bg-white p-5">
      <h2 class="mb-3 text-lg font-bold">Truy cập nhanh</h2>
      <div class="dash-grid">
        <button v-for="item in quickLinks" :key="item.id" class="rounded-lg border p-4 text-left hover:bg-slate-50" @click="emit('navigate', item.id)"><component :is="item.icon" :size="18" :stroke-width="1.9" aria-hidden="true" class="quicklink-icon" /><span class="font-semibold">{{ item.label }}</span></button>
      </div>
      <p v-if="!quickLinks.length" class="text-sm text-slate-500">Tài khoản chưa được cấp thêm chức năng. Liên hệ quản trị viên để phân quyền.</p>
    </section>
  </div>

  </div>
</template>

<style scoped>
.dash-block { display: flex; flex-direction: column; gap: 12px; }
.dash-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr));
  gap: 14px;
}
.dash-card {
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  min-height: 112px;
  padding: 18px 20px;
}
</style>
