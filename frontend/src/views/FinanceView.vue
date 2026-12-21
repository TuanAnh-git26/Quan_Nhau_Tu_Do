<script setup>
import ToastMessage from '../components/ToastMessage.vue'
import IncomeLabel from '../components/IncomeLabel.vue'
import PageIntro from '../components/PageIntro.vue'
import { useResume } from '../services/resume'
import { useSection } from '../services/navigation'
import { PAGE_SIZE } from '../services/paging'
import { computed, onMounted, ref } from 'vue'
import api from '../services/api'
import '../styles/qntd-modules.css'

const props = defineProps({ user: { type: Object, required: true } })
const can = uc => (props.user.Quyen || []).includes('*') || (props.user.Quyen || []).includes(uc)
const allTabs = [
  { id: 'overview', label: 'Tổng quan tài chính', uc: 'UC7.5' },
  { id: 'vouchers', label: 'Phiếu thu / chi', uc: 'UC7.1' },
  { id: 'promotions', label: 'Khuyến mãi', uc: 'UC7.3' },
  { id: 'performance', label: 'Hiệu quả ưu đãi', uc: 'UC7.4' },
  { id: 'budgets', label: 'Kế hoạch ngân sách', uc: 'UC7.6' },
  { id: 'reconciliation', label: 'Đối soát ca', uc: 'UC7.2' },
]
const tabs = computed(() => allTabs.filter(t => can(t.uc)))
const tab = useSection('finance', tabs.value.map(t => t.id))
const branches = ref([])
const employees = ref([])
const branch = ref(String(props.user.MaCS || ''))
const employee = ref(String(props.user.MaNV || ''))
const currentDate = new Date().toLocaleDateString('sv-SE')
const from = ref(currentDate.slice(0, 7) + '-01')
const to = ref(currentDate)
const rows = ref([])
const stats = ref({})
const page = ref(1)
const pageSize = PAGE_SIZE
const total = ref(0)
const modal = ref(false)
const editId = ref(null)
const form = ref({})
const busy = ref(false)
const error = ref('')
const notice = ref('')
let requestSequence = 0

const cash = n => new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND', maximumFractionDigits: 0 }).format(Number(n || 0))
const labels = { 'Phan tram': 'Phần trăm', 'So tien': 'Số tiền', 'Cho duyet': 'Chờ duyệt', 'Da duyet': 'Đã duyệt', 'Tu choi': 'Từ chối', Nhap: 'Nháp', 'Dang ap dung': 'Đang áp dụng', 'Ket thuc': 'Kết thúc', 'Da huy': 'Đã hủy' }
const label = v => labels[v] || v || '—'
const err = e => Object.values(e?.response?.data?.errors || {}).flat().join(' ') || e?.response?.data?.message || e?.message || 'Không thể thực hiện thao tác.'
const columns = computed(() => ({
  vouchers: [['MaPhieuThuChi', 'Mã phiếu'], ['Loai', 'Loại'], ['NgayLap', 'Ngày lập'], ['NoiDung', 'Nội dung'], ['SoTien', 'Số tiền'], ['NguoiLap', 'Người lập'], ['TrangThai', 'Trạng thái']],
  promotions: [['MaKM', 'Mã'], ['TenKM', 'Chương trình'], ['HinhThuc', 'Hình thức'], ['GiaTri', 'Giá trị'], ['NgayBD', 'Bắt đầu'], ['NgayKT', 'Kết thúc'], ['NganSach', 'Ngân sách'], ['TrangThai', 'Trạng thái']],
  performance: [['MaKM', 'Mã'], ['TenKM', 'Chương trình'], ['SoHoaDon', 'Đã thanh toán'], ['DoanhThuKM','Doanh thu hóa đơn ưu đãi'], ['ChenhDoanhThu','Chênh doanh thu cơ sở'], ['TongDaGiam', 'Đã giảm'], ['NganSach', 'Ngân sách']],
  budgets: [['MaKHNS', 'Mã'], ['TenKH', 'Kế hoạch'], ['KyKeHoach', 'Kỳ'], ['SoTien', 'Ngân sách'], ['TrangThai', 'Trạng thái']],
  reconciliation: [['MaBC', 'Báo cáo'], ['NgayCa', 'Ngày'], ['TenCa', 'Ca'], ['TienMat', 'Tiền mặt'], ['KhongTienMat', 'Chuyển khoản'], ['ChenhLech', 'Lệch khi bàn giao'], ['ThuPOS','Thu POS'], ['LechPOS','Bàn giao − POS'], ['SoHoaDonDaThu','Tiền HĐ đã trả gắn với ca'], ['LechSo','POS − HĐ'], ['ChoXacMinh','Chờ xác minh'], ['TrangThai', 'Trạng thái']],
})[tab.value] || [])
const fields = computed(() => ({
  vouchers: [['Loai', 'Loại', 'list', ['Thu', 'Chi']], ['NoiDung', 'Nội dung', 'text'], ['SoTien', 'Số tiền', 'number']],
  promotions: [['TenKM', 'Tên chương trình', 'text'], ['HinhThuc', 'Hình thức', 'list', ['Phan tram', 'So tien']], ['GiaTri', 'Giá trị', 'number'], ['NgayBD', 'Bắt đầu', 'date'], ['NgayKT', 'Kết thúc', 'date'], ['NganSach', 'Ngân sách', 'number'], ['DonToiThieu','Đơn tối thiểu','number']],
  budgets: [['TenKH', 'Kế hoạch', 'text'], ['KyKeHoach', 'Kỳ kế hoạch', 'text'], ['SoTien', 'Số tiền', 'number']],
})[tab.value] || [])
const pageCount = computed(() => Math.max(1, Math.ceil(total.value / pageSize)))
const isAdmin = props.user.TenVaiTro === 'Quan tri he thong'
function ownDocument(row) {
  return Number(row.MaNVLap ?? row.MaNV) === Number(employee.value)
}
const needsEmployee = computed(() => ['vouchers', 'budgets'].includes(tab.value))
const mayCreate = computed(() => ['vouchers', 'promotions', 'budgets'].includes(tab.value))
function format(k, v) {
  if (k === 'ChenhDoanhThu' && v == null) return '—'
  if (['ThuPOS','SoHoaDonDaThu','LechSo','LechPOS','ChoXacMinh','DoanhThuKM','ChenhDoanhThu','SoTien', 'TienMat', 'KhongTienMat', 'ChenhLech', 'TongDaGiam', 'NganSach'].includes(k)) return cash(v)
  if (['TrangThai', 'HinhThuc'].includes(k)) return label(v)
  return v ?? '—'
}

let employeeRequest = 0
async function loadEmployees() {
  if (!needsEmployee.value || !branch.value) return
  if (!isAdmin) {
    employees.value = [{ MaNV: props.user.MaNV, HoTen: props.user.HoTen || props.user.TenDangNhap }]
    employee.value = String(props.user.MaNV || '')
    return
  }
  const seq = ++employeeRequest
  const requestedBranch = branch.value
  try {
    const { data } = await api.get('/employees', { params: { MaCS: requestedBranch } })
    if (seq !== employeeRequest || requestedBranch !== branch.value) return
    employees.value = data
    if (!employees.value.some(x => String(x.MaNV) === employee.value)) employee.value = ''
  } catch (e) {
    if (seq !== employeeRequest || requestedBranch !== branch.value) return
    employees.value = []
    employee.value = ''
    error.value = 'Không tải được nhân viên: ' + err(e)
  }
}
async function load(opening = false) {
  const fetchList = opening === true ? api.openList : api.get
  if (!branch.value || !tabs.value.some(x => x.id === tab.value)) return
  const id = ++requestSequence
  busy.value = true
  error.value = ''
  try {
    if (tab.value === 'overview') {
      const { data } = await fetchList('/finance/dashboard', { params: { MaCS: branch.value, from: from.value, to: to.value } })
      if (id === requestSequence) { stats.value = data; rows.value = []; total.value = 0 }
    } else {
      const endpoints = {
        vouchers: '/finance/vouchers', promotions: '/finance/promotions', budgets: '/finance/budgets',
        performance: '/finance/promotion-performance', reconciliation: '/finance/reconciliation',
      }
      const params = { page: page.value, per_page: pageSize, MaCS: branch.value }
      if (['reconciliation', 'vouchers'].includes(tab.value)) { params.from = from.value; params.to = to.value }
      const { data } = await fetchList(endpoints[tab.value], { params })
      if (id === requestSequence) {
        rows.value = Array.isArray(data) ? data.slice((page.value - 1) * pageSize, page.value * pageSize) : data?.data || []
        total.value = Array.isArray(data) ? data.length : data?.total || 0
      }
    }
  } catch (e) {
    if (id === requestSequence) { error.value = err(e); rows.value = []; total.value = 0 }
  } finally {
    if (id === requestSequence) busy.value = false
  }
}
async function selectTab(value) {
  if (!tabs.value.some(t => t.id === value)) return
  tab.value = value
  page.value = 1
  await Promise.all([loadEmployees(), load()])
}
async function selectBranch() {
  employee.value = ''
  employees.value = []
  page.value = 1
  await Promise.all([loadEmployees(), load()])
}
async function init() {
  try {
    const { data } = await api.openList('/branches')
    branches.value = Array.isArray(data) ? data : data?.data || []
    if (!branches.value.some(x => String(x.MaCS) === branch.value)) branch.value = String(branches.value[0]?.MaCS || '')
    // Chỉ tải một lần khi mở màn hình, không sử dụng watcher gây request lặp.
    await Promise.all([loadEmployees(), load(true)])
  } catch (e) { error.value = err(e) }
}
function open(row = null) {
  error.value = ''
  editId.value = tab.value === 'promotions' ? row?.MaKM || null : null
  form.value = Object.fromEntries(fields.value.map(([key, , kind, options]) => [key, row?.[key] ?? (kind === 'list' ? options[0] : '')]))
  if (!row && tab.value === 'promotions') { form.value.NgayBD = from.value; form.value.NgayKT = to.value; form.value.NganSach = 0; form.value.DonToiThieu = 0 }
  if (!row && tab.value === 'budgets') form.value.KyKeHoach = currentDate.slice(0, 7)
  modal.value = true
}
async function save() {
  busy.value = true
  error.value = ''; notice.value = ''
  try {
    const endpoint = { vouchers: '/finance/vouchers', promotions: '/finance/promotions', budgets: '/finance/budgets' }[tab.value]
    const payload = { ...form.value }
    if (tab.value === 'vouchers') Object.assign(payload, { MaCS: Number(branch.value), MaNV: Number(employee.value) })
    if (tab.value === 'budgets') Object.assign(payload, { MaCS: Number(branch.value), MaNVLap: Number(employee.value) })
    if (tab.value === 'promotions') payload.MaNV = props.user.MaNV || null
    if (editId.value) await api.put(`${endpoint}/${editId.value}`, payload)
    else await api.post(endpoint, payload)
    modal.value = false
    notice.value = 'Đã lưu dữ liệu.'
    await load()
  } catch (e) { error.value = err(e) } finally { busy.value = false }
}
async function transition(row, state) {
  if (busy.value || (needsEmployee.value && state !== 'Cho duyet' && (!employee.value || ownDocument(row)))) return
  if (!confirm(`Xác nhận chuyển sang trạng thái “${label(state)}”?`)) return
  busy.value = true
  error.value = ''; notice.value = ''
  try {
    if (tab.value === 'vouchers') await api.post(`/finance/vouchers/${row.MaPhieuThuChi}/review`, { TrangThai: state, MaNVDuyet: Number(employee.value) })
    if (tab.value === 'promotions') await api.post(`/finance/promotions/${row.MaKM}/status`, { TrangThai: state })
    if (tab.value === 'budgets') await api.post(`/finance/budgets/${row.MaKHNS}/status`, { TrangThai: state, MaNVDuyet: state === 'Cho duyet' ? null : Number(employee.value) })
    notice.value = 'Đã cập nhật trạng thái.'
    await load()
  } catch (e) { error.value = err(e) } finally { busy.value = false }
}
function changePage(next) { page.value = next; void load() }
onMounted(init)

useResume(() => {
  if (!busy.value) return branch.value ? Promise.all([load(), loadEmployees()]) : init()
}, {
  page: 'finance',
  blocked: () => busy.value || modal.value,
  failed: () => error.value, leave: () => { modal.value = false } })
</script>

<template>
  <div class="ui-view ui-view--finance">
  <div class="qntd-module space-y-5 text-slate-800">
    <header class="module-header flex flex-wrap items-start justify-between gap-3"><PageIntro page="finance" /><button class="rounded-lg border bg-white px-4 py-2 text-sm" :disabled="busy" @click="load">↻ Làm mới</button></header>
    <ToastMessage v-if="error && !modal" :key="'error:' + error" kind="error">{{ error }}</ToastMessage>
    <ToastMessage v-if="notice" :key="'notice:' + notice" :kind="notice.startsWith('Đã ') ? 'success' : 'info'" @dismiss="notice = ''">{{ notice }}</ToastMessage>
    <div class="flex flex-wrap gap-2 rounded-xl border bg-white p-2">
      <button v-for="t in tabs" :key="t.id" class="rounded-lg px-3 py-2 text-xs font-semibold" :class="tab === t.id ? 'bg-slate-800 text-white' : 'hover:bg-slate-100'" @click="selectTab(t.id)">{{ t.label }}</button>
    </div>
    <section class="rounded-xl border bg-white p-4">
      <div class="filter-bar mb-4 flex flex-wrap items-end gap-3">
        <label class="min-w-48 flex-1 text-xs font-semibold">Cơ sở<select v-model="branch" class="mt-1 w-full rounded-lg border p-2" @change="selectBranch"><option v-for="b in branches" :key="b.MaCS" :value="String(b.MaCS)">{{ b.TenCS }}</option></select></label>
        <label v-if="needsEmployee" class="min-w-48 flex-1 text-xs font-semibold">Nhân viên thực hiện<select v-model="employee" :disabled="!isAdmin" class="mt-1 w-full rounded-lg border p-2"><option value="">Chọn nhân viên</option><option v-for="v in employees" :key="v.MaNV" :value="String(v.MaNV)">{{ v.HoTen }}</option></select></label>
        <label v-if="['overview', 'vouchers', 'reconciliation'].includes(tab)" class="text-xs font-semibold">Từ ngày<input v-model="from" type="date" class="mt-1 rounded-lg border p-2" /></label>
        <label v-if="['overview', 'vouchers', 'reconciliation'].includes(tab)" class="text-xs font-semibold">Đến ngày<input v-model="to" type="date" class="mt-1 rounded-lg border p-2" /></label>
        <button class="rounded-lg border px-3 py-2 text-sm" @click="page = 1; load()">Lọc</button>
        <button v-if="mayCreate" :disabled="busy || (needsEmployee && !employee)" class="rounded-lg bg-slate-800 px-3 py-2 text-sm text-white" @click="open()">+ Tạo mới</button>
      </div>
      <div v-if="tab === 'overview'" class="finance-metrics grid gap-3 md:grid-cols-3">
        <div v-for="[key, title] in [['DoanhThuThanhToan', 'Doanh thu đã thanh toán'], ['ThuKhac', 'Thu nhập khác'], ['ChiKhac', 'Chi khác đã duyệt'], ['TongThu', 'Tổng thu'], ['ChenhLechThuChi', 'Chênh lệch thu – chi'], ['GiaoDichThanhCong', 'Giao dịch thành công'], ['GiaTriNhap', 'Giá trị nhập trong kỳ'], ['GiaTriXuat', 'Giá trị xuất trong kỳ'], ['GiaTriTonHienTai', 'Giá trị tồn hiện tại']]" :key="key" class="rounded-xl bg-slate-50 p-5"><p class="text-sm text-slate-500"><IncomeLabel v-if="key === 'ThuKhac'" /><span v-else>{{ title }}</span></p><strong class="mt-2 block text-2xl">{{ key === 'GiaoDichThanhCong' ? stats[key] || 0 : cash(stats[key]) }}</strong></div>
        <p class="text-xs text-slate-500 md:col-span-3">Chênh lệch thu – chi chưa phải lợi nhuận vì chưa trừ đầy đủ giá vốn và chi phí vận hành.</p>
      </div>
      <template v-else>
        <p v-if="tab === 'performance'" class="mb-2 text-xs text-slate-500">Chênh doanh thu tính theo hóa đơn đã thanh toán tại cơ sở trong thời gian chương trình đến hiện tại so với khoảng liền trước dài bằng nhau. Có thể chịu ảnh hưởng của chương trình khác.</p>
        <div class="overflow-x-auto"><table class="w-full min-w-[800px] text-left text-xs"><thead class="bg-slate-50"><tr><th v-for="[key, name] in columns" :key="key" class="p-3">{{ name }}<small v-if="key === 'KhongTienMat'" class="payment-scope">Gồm cả QR và thẻ</small></th><th class="p-3">Thao tác</th></tr></thead>
          <tbody><tr v-for="row in rows" :key="row.MaPhieuThuChi || row.MaKM || row.MaKHNS || row.MaBC" class="border-t">
            <td v-for="[key] in columns" :key="key" class="p-3">{{ format(key, row[key]) }}</td><td class="min-w-44 p-3"><div class="flex flex-wrap gap-1">
              <span v-if="needsEmployee && row.TrangThai === 'Cho duyet' && (!employee || ownDocument(row))">{{ employee ? 'Chờ người khác duyệt' : 'Chọn người duyệt' }}</span>
              <template v-else-if="tab === 'vouchers' && row.TrangThai === 'Cho duyet'"><button class="rounded border px-2 py-1" @click="transition(row, 'Da duyet')">Duyệt</button><button class="rounded border px-2 py-1 danger-text" @click="transition(row, 'Tu choi')">Từ chối</button></template>
              <template v-else-if="tab === 'promotions'"><button v-if="row.TrangThai === 'Nhap'" class="rounded border px-2 py-1" @click="open(row)">Sửa</button><button v-if="row.TrangThai === 'Nhap'" class="rounded border px-2 py-1" @click="transition(row, 'Cho duyet')">Trình</button><button v-if="row.TrangThai === 'Cho duyet'" class="rounded border px-2 py-1" @click="transition(row, 'Dang ap dung')">Duyệt</button><button v-if="row.TrangThai === 'Dang ap dung'" class="rounded border px-2 py-1 danger-text" @click="transition(row, 'Ket thuc')">Kết thúc</button>
                <button v-if="['Nhap','Cho duyet'].includes(row.TrangThai)" class="rounded border px-2 py-1 text-rose-600" @click="transition(row, 'Da huy')">Hủy</button>
              </template>
              <template v-else-if="tab === 'budgets'"><button v-if="row.TrangThai === 'Nhap'" class="rounded border px-2 py-1" @click="transition(row, 'Cho duyet')">Trình</button><button v-if="row.TrangThai === 'Cho duyet'" class="rounded border px-2 py-1" @click="transition(row, 'Da duyet')">Duyệt</button><button v-if="row.TrangThai === 'Cho duyet'" class="rounded border px-2 py-1 danger-text" @click="transition(row, 'Tu choi')">Từ chối</button></template>
            </div></td></tr><tr v-if="!rows.length"><td :colspan="columns.length + 1" class="p-8 text-center text-slate-500">{{ busy ? 'Đang tải...' : 'Không có dữ liệu.' }}</td></tr></tbody>
        </table></div>
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 text-xs"><span>Hiển thị {{ total ? (page - 1) * pageSize + 1 : 0 }}–{{ Math.min(page * pageSize, total) }} trong {{ total }} kết quả</span>
          <div class="flex items-center gap-2"><button :disabled="page <= 1" class="rounded border px-3 py-2 disabled:opacity-30" @click="changePage(page - 1)">‹</button><span>{{ page }}/{{ pageCount }}</span><button :disabled="page >= pageCount" class="rounded border px-3 py-2 disabled:opacity-30" @click="changePage(page + 1)">›</button></div>
        </div>
      </template>
    </section>
    <div v-if="modal" class="fixed inset-0 z-50 grid place-items-center bg-slate-900/50 p-4" @click.self="modal = false">
      <form class="w-full max-w-xl space-y-3 rounded-xl bg-white p-5 shadow-xl" @submit.prevent="save"><div class="flex justify-between"><h2 class="text-lg font-bold">{{ editId ? 'Cập nhật' : 'Tạo mới' }} · {{ tabs.find(t => t.id === tab)?.label }}</h2><button type="button" @click="modal = false" aria-label="Đóng">×</button></div>
        <p v-if="error" role="alert" class="text-sm text-rose-600">{{ error }}</p>
        <label v-for="[key, title, kind, options] in fields" :key="key" class="block text-xs font-semibold">{{ title }}<select v-if="kind === 'list'" v-model="form[key]" class="mt-1 w-full rounded border p-2"><option v-for="o in options" :key="o" :value="o">{{ o }}</option></select><input v-else v-model="form[key]" :type="kind" :step="kind === 'number' ? '0.01' : undefined" class="mt-1 w-full rounded border p-2" /></label>
        <div class="flex justify-end gap-2"><button type="button" class="rounded border px-4 py-2" @click="modal = false">Hủy</button><button :disabled="busy" type="submit" class="rounded bg-slate-800 px-4 py-2 text-white">Lưu</button></div>
      </form>
    </div>
  </div>

  </div>
</template>
