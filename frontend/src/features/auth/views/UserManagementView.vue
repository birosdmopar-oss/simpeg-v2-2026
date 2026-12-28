<script setup lang="ts">
/**
 * Halaman Manajemen Akun (A-12, MTC-004/005): tabel sort/search, form tambah/edit, modal konfirmasi nonaktifkan/hapus.
 * Hanya dirender untuk role 1 & 3 (route meta roles + menu di AppShell); scoping satker ditegakkan backend.
 * Akun non-pegawai (DBV-010/CR-013) boleh tanpa NIP: baris milik sendiri dikenali lewat id_pengguna, bukan NIP.
 *
 * CR-197 (V5, izin #26.4): pola daftar V5 — satu kartu kaca berisi judul + CTA oranye "Tambah Akun", filter berlabel,
 * toolbar pencarian `UiSearchInput` (debounce 300 ms tetap), tabel (kolom tetap seperti main, K6) dengan badge pill
 * bertitik dan kolom Aksi sticky, lalu `UiPagination` (per_page tetap 10, tanpa pemilih jumlah baris, K5).
 * - State (K8): skeleton saat memuat; State Message "belum ada data" (+ Tambah Akun) dibedakan dari "pencarian tidak
 *   ditemukan" (+ Reset Filter), dan galat/luring (+ Coba lagi). Semua tombol hanya memanggil fungsi yang sudah ada.
 * - Hasil aksi tabel dan simpan dari dialog tampil sebagai toast (K4) dengan teks main; galat form tetap inline di form.
 * - Konfirmasi: teks dan nada tetap main (Nonaktifkan masih merah; warning vs merah diputus di CR-198). `keep-open`:
 *   dialog tetap terbuka dengan tombol "Memproses..." sampai aksi selesai (onConfirm menutupnya, sukses maupun gagal).
 * - "Nonaktif" → "Tidak Aktif" pada badge dan filter (K11, AGENTS §1.5); aksi menu tetap "Nonaktifkan".
 * - CR-198 (U6/U7, Horii 01-12): pencarian satu baris dengan filter berlabel (turun ke baris berikut di layar sempit);
 *   UiPagination tetap tampil saat memuat ulang dengan tombol nonaktif.
 */
import { ArrowDown, ArrowUp, ArrowUpDown, Pencil, Plus, Trash2, UserCheck, UserX } from 'lucide-vue-next'
import { computed, nextTick, onMounted, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import {
  UiBadge,
  UiButton,
  UiCard,
  UiPagination,
  UiSearchInput,
  UiSelect,
  UiStateMessage,
  UiTableSkeleton,
  useToast,
  tipeStateGalat,
} from '@/shared/ui'
import { formatApiDateTime } from '@/shared/utils/dateTime'

import UserFormDialog from '../components/UserFormDialog.vue'
import { usersService } from '../services/users.service'
import { useAuthStore } from '../stores/auth.store'
import { Role, ROLE_LABELS, type RoleCode, type User, type UserListQuery } from '../types'

type SortKey = NonNullable<UserListQuery['sort']>

const auth = useAuthStore()
const toast = useToast()

const items = ref<User[]>([])
const total = ref(0)
const page = ref(1)
const perPage = ref(10)
/**
 * CR-200 (B2, pola Master): `true` sejak awal supaya render pertama tidak menampilkan "belum ada data" sebelum respons;
 * respons permintaan yang sudah digantikan (cari/filter cepat) dibuang lewat nomor urut.
 */
const loading = ref(true)
let urutanMuat = 0
/** Muat pertama belum selesai (skeleton awal 8 baris; muat ulang karena filter = 6 baris). */
const firstLoad = ref(true)
const error = ref('')
/** Galat muat karena tidak ada respons (luring / jaringan) → State Message tipe offline. */
const offline = ref(false)
const search = ref('')
const roleFilter = ref<RoleCode | ''>('')
const statusFilter = ref<'0' | '1' | ''>('')

/** Opsi filter dropdown custom (UiSelect, AGENTS.md bagian 3); opsi kosong = "Semua ..." lewat `clearable`. */
const roleFilterOptions = Object.entries(ROLE_LABELS).map(([code, label]) => ({ value: Number(code), label }))
const statusFilterOptions = [
  { value: '1', label: 'Aktif' },
  { value: '0', label: 'Tidak Aktif' },
]
const sort = ref<SortKey>('username')
const order = ref<'asc' | 'desc'>('asc')

const formOpen = ref(false)
const editing = ref<User | null>(null)

const confirm = ref<{ open: boolean; kind: 'toggle' | 'delete'; user: User | null; loading: boolean }>({
  open: false,
  kind: 'toggle',
  user: null,
  loading: false,
})

const totalPages = computed(() => Math.max(1, Math.ceil(total.value / perPage.value)))
/** Ada pencarian/filter aktif → daftar kosong berarti "tidak ditemukan", bukan "belum ada akun". */
const filterAktif = computed(() => search.value.trim() !== '' || roleFilter.value !== '' || statusFilter.value !== '')

const columns: Array<{ key: SortKey; label: string }> = [
  { key: 'username', label: 'Username' },
  { key: 'name', label: 'Nama' },
  { key: 'nip', label: 'NIP' },
  { key: 'user_level', label: 'Role' },
  { key: 'status', label: 'Status' },
  { key: 'last_login_at', label: 'Login terakhir' },
]

const tableScroller = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(tableScroller, [items, loading])

async function load(): Promise<void> {
  const saya = ++urutanMuat
  loading.value = true
  error.value = ''
  offline.value = false
  try {
    const result = await usersService.list({
      search: search.value,
      user_level: roleFilter.value,
      status: statusFilter.value,
      sort: sort.value,
      order: order.value,
      page: page.value,
      per_page: perPage.value,
    })
    if (saya !== urutanMuat) return
    items.value = result.items
    total.value = result.total
  } catch (err) {
    if (saya !== urutanMuat) return
    error.value = isApiError(err) ? err.message : 'Gagal memuat daftar akun.'
    offline.value = tipeStateGalat(err) === 'offline'
  }
  loading.value = false
  firstLoad.value = false
}

let searchTimer: ReturnType<typeof setTimeout> | undefined
/** R1 P2: watcher cari/filter ditahan selama resetFilter (yang memuat sendiri tepat sekali). */
let tahanWatcher = false
watch(search, () => {
  if (tahanWatcher) return
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    page.value = 1
    void load()
  }, 300)
})
watch([roleFilter, statusFilter], () => {
  if (tahanWatcher) return
  page.value = 1
  void load()
})

/**
 * K8 "Reset Filter": kosongkan cari + filter lalu muat ulang TEPAT SEKALI (R1 P2). Timer debounce dibatalkan, watcher
 * ditahan sampai flush berikutnya, dan load() dipanggil sinkron sehingga `loading` sudah benar sebelum render: state
 * "belum ada data" tidak sempat tampil di antara reset dan hasil muat.
 */
async function resetFilter(): Promise<void> {
  clearTimeout(searchTimer)
  tahanWatcher = true
  search.value = ''
  roleFilter.value = ''
  statusFilter.value = ''
  page.value = 1
  const muat = load()
  void nextTick(() => {
    tahanWatcher = false
  })
  await muat
  await nextTick()
  fokusKe('input[data-testid="user-search"]')
}

function toggleSort(key: SortKey): void {
  if (sort.value === key) {
    order.value = order.value === 'asc' ? 'desc' : 'asc'
  } else {
    sort.value = key
    order.value = 'asc'
  }
  void load()
}

function goTo(next: number): void {
  page.value = Math.min(Math.max(1, next), totalPages.value)
  void load()
}

function openCreate(): void {
  editing.value = null
  formOpen.value = true
}

function openEdit(user: User): void {
  editing.value = user
  formOpen.value = true
}

function onSaved(user: User): void {
  toast.success(editing.value ? `Akun ${user.username} diperbarui.` : `Akun ${user.username} dibuat dan bisa langsung dipakai login.`)
  void load()
}

function askToggle(user: User): void {
  confirm.value = { open: true, kind: 'toggle', user, loading: false }
}

function askDelete(user: User): void {
  confirm.value = { open: true, kind: 'delete', user, loading: false }
}

/** Baris akun yang sedang login (aksi nonaktifkan/hapus dimatikan). Dibandingkan per id_pengguna: NIP bisa NULL. */
function isSelf(user: User): boolean {
  return auth.user !== null && user.id_pengguna === auth.user.id_pengguna
}

/** Aksi baris untuk menu titik tiga (aturan UI: semua aksi per baris lewat RowActionsMenu). */
function userActions(user: User): RowAction[] {
  const self = isSelf(user)
  return [
    { key: 'edit', label: 'Edit', icon: Pencil },
    user.status === '1'
      ? { key: 'toggle', label: 'Nonaktifkan', icon: UserX, disabled: self }
      : { key: 'toggle', label: 'Aktifkan', icon: UserCheck, disabled: self, hidden: user.user_level === Role.PTT }, // CR-405: akun PTT tidak diaktifkan lagi
    { key: 'delete', label: 'Hapus', icon: Trash2, danger: true, disabled: self },
  ]
}

function onUserAction(user: User, key: string): void {
  if (key === 'edit') openEdit(user)
  else if (key === 'toggle') askToggle(user)
  else if (key === 'delete') askDelete(user)
}

const judul = ref<HTMLElement | null>(null)

/**
 * CR-198 R1 (U10, Horii 01-12): fokus keyboard sesudah tombol State Message dipakai dan state-nya hilang —
 * Reset Filter → kotak cari; Coba lagi → judul halaman; Tambah → dialog form, lalu kembali ke CTA saat dialog ditutup.
 */
let tambahDariState = false
function fokusKe(selector: string): void {
  document.querySelector<HTMLElement>(selector)?.focus()
}

async function cobaLagi(): Promise<void> {
  await load()
  await nextTick()
  judul.value?.focus()
}

function tambahDariStateKosong(): void {
  tambahDariState = true
  openCreate()
}

watch(formOpen, (buka) => {
  if (buka || !tambahDariState) return
  tambahDariState = false
  setTimeout(() => fokusKe('[data-testid="user-add"]'), 0)
})

/**
 * R1 P1: setelah dialog konfirmasi (keep-open) ditutup dan daftar dimuat ulang, fokus kembali ke tombol ⋮ baris itu;
 * bila barisnya tidak ada lagi (dihapus / berpindah halaman) fokus ke judul halaman.
 */
async function kembalikanFokus(id: number): Promise<void> {
  await nextTick()
  const pemicu = document.querySelector<HTMLElement>(`[data-testid="user-actions-${id}"]`)
  ;(pemicu ?? judul.value)?.focus()
}

async function onConfirm(): Promise<void> {
  const target = confirm.value.user
  if (!target) return
  confirm.value.loading = true
  try {
    if (confirm.value.kind === 'toggle') {
      const next = target.status === '1' ? '0' : '1'
      await usersService.setStatus(target.id_pengguna, next)
      toast.success(next === '0' ? `Akun ${target.username} dinonaktifkan; tidak bisa lagi dipakai login.` : `Akun ${target.username} diaktifkan.`)
    } else {
      await usersService.remove(target.id_pengguna)
      toast.success(`Akun ${target.username} dihapus.`)
    }
    confirm.value.open = false
    await load()
  } catch (err) {
    toast.error(isApiError(err) ? err.message : 'Aksi gagal.')
    confirm.value.open = false
  } finally {
    confirm.value.loading = false
  }
  await kembalikanFokus(target.id_pengguna)
}

const confirmText = computed(() => {
  const u = confirm.value.user
  if (!u) return { title: '', description: '' }
  if (confirm.value.kind === 'delete') {
    return { title: `Hapus akun ${u.username}?`, description: 'Akun dihapus dan seluruh sesi login akun tersebut dicabut. Tindakan ini tidak dapat dibatalkan dari halaman ini.' }
  }
  return u.status === '1'
    ? { title: `Nonaktifkan akun ${u.username}?`, description: 'Akun tidak akan bisa login sampai diaktifkan kembali. Sesi yang sedang berjalan ikut dicabut.' }
    : { title: `Aktifkan akun ${u.username}?`, description: 'Akun akan bisa dipakai login kembali.' }
})

/** CR-023 (ISSUE-022): last_login_at dari API = UTC tanpa zona → dibaca sebagai UTC, tampil di zona browser. */
function formatDate(value: string | null): string {
  if (!value) return '—'
  return formatApiDateTime(value) ?? value
}

onMounted(() => {
  void load()
})

const TH = 'whitespace-nowrap px-4 py-3 text-[0.75rem] font-semibold uppercase leading-5 tracking-[0.4px] text-v5-text-muted'
</script>

<template>
  <section class="page-fill flex flex-col" data-testid="users-page">
    <UiCard glass fill flush>
      <template #header>
        <h1 ref="judul" tabindex="-1" class="rounded-v5-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary text-[1.375rem] font-semibold leading-[1.875rem] tracking-[-0.3px] text-v5-text">Manajemen Akun</h1>
        <p class="mt-0.5 text-[0.8125rem] leading-5 text-v5-text-secondary" data-testid="users-subtitle">
          {{ auth.role === Role.ADMIN_SATKER ? `Akun di ${auth.user?.nama_satker ?? `satker ${auth.user?.id_satker ?? ''}`}` : 'Seluruh akun pengguna' }}
        </p>
      </template>
      <template #actions>
        <UiButton data-testid="user-add" @click="openCreate"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah Akun</UiButton>
      </template>

      <!-- U6: pencarian satu baris dengan filter berlabel (label terlihat; opsi tetap main). -->
      <div class="flex flex-wrap items-end gap-3 border-b border-v5-border-subtle px-5 pb-4" data-testid="users-filters">
        <UiSearchInput
          v-model="search"
          placeholder="Cari username / NIP / nama"
          label="Cari akun"
          class="min-w-[12.5rem] flex-1"
          data-testid="user-search"
        />
        <UiSelect
          :model-value="roleFilter"
          :options="roleFilterOptions"
          clearable
          label="Role"
          placeholder="Semua role"
          class="w-full sm:w-56"
          data-testid="user-role-filter"
          @update:model-value="roleFilter = $event === '' ? '' : (Number($event) as RoleCode)"
        />
        <UiSelect
          :model-value="statusFilter"
          :options="statusFilterOptions"
          clearable
          label="Status"
          placeholder="Semua status"
          class="w-full sm:w-44"
          data-testid="user-status-filter"
          @update:model-value="statusFilter = $event as '0' | '1' | ''"
        />
      </div>

      <!-- Area data: skeleton / State Message / tabel. -->
      <div v-if="loading" class="table-fill bg-white" data-testid="users-loading">
        <UiTableSkeleton :rows="firstLoad ? 8 : 6" :cols="6" label="Memuat daftar akun" />
      </div>
      <div v-else-if="error" class="table-fill bg-white" data-testid="users-error">
        <UiStateMessage :type="offline ? 'offline' : 'error'" :description="error">
          <template #actions>
            <UiButton variant="secondary" data-testid="users-retry" @click="cobaLagi">Coba lagi</UiButton>
          </template>
        </UiStateMessage>
      </div>
      <div v-else-if="items.length === 0" class="table-fill bg-white" data-testid="users-empty">
        <UiStateMessage v-if="filterAktif" type="no-result" description="Tidak ada akun yang cocok.">
          <template #actions>
            <UiButton variant="secondary" data-testid="users-reset-filter" @click="resetFilter">Reset Filter</UiButton>
          </template>
        </UiStateMessage>
        <UiStateMessage v-else type="no-data">
          <template #actions>
            <UiButton data-testid="users-empty-add" @click="tambahDariStateKosong"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah Akun</UiButton>
          </template>
        </UiStateMessage>
      </div>
      <div
        v-else
        ref="tableScroller"
        class="table-fill overflow-x-auto bg-white"
        data-testid="users-table-scroll"
        @scroll.passive="updateActionsShadow"
      >
        <table class="min-w-full text-[0.875rem] leading-5">
          <thead class="text-left">
            <tr class="border-b border-v5-border-subtle">
              <th v-for="col in columns" :key="col.key" :class="TH" :aria-sort="sort === col.key ? (order === 'asc' ? 'ascending' : 'descending') : undefined">
                <button type="button" class="-mx-1 flex items-center gap-1 rounded-v5-sm px-1 uppercase hover:text-v5-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary" @click="toggleSort(col.key)">
                  {{ col.label }}
                  <ArrowUp v-if="sort === col.key && order === 'asc'" class="h-3.5 w-3.5" aria-hidden="true" />
                  <ArrowDown v-else-if="sort === col.key" class="h-3.5 w-3.5" aria-hidden="true" />
                  <ArrowUpDown v-else class="h-3.5 w-3.5 opacity-40" aria-hidden="true" />
                </button>
              </th>
              <th :class="TH">Satker</th>
              <th :class="[TH, 'sticky right-0 z-10 bg-slate-50 text-right', { 'shadow-sticky-end': actionsShadow }]" data-testid="users-col-actions">
                Aksi
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-v5-border-subtle">
            <tr v-for="u in items" :key="u.id_pengguna" class="group hover:bg-slate-50" :data-testid="`user-row-${u.id_pengguna}`">
              <td class="whitespace-nowrap px-4 py-4 font-medium text-v5-text">{{ u.username }}</td>
              <td class="px-4 py-4 text-v5-text">{{ u.name ?? '—' }}</td>
              <td class="whitespace-nowrap px-4 py-4 tabular-nums text-v5-text-secondary">{{ u.nip ?? '—' }}</td>
              <td class="px-4 py-4 text-v5-text">{{ ROLE_LABELS[u.user_level] }}</td>
              <td class="px-4 py-4">
                <UiBadge :tone="u.status === '1' ? 'success' : 'neutral'" dot data-testid="user-status-badge">
                  {{ u.status === '1' ? 'Aktif' : 'Tidak Aktif' }}
                </UiBadge>
              </td>
              <td class="whitespace-nowrap px-4 py-4 text-v5-text-secondary">{{ formatDate(u.last_login_at) }}</td>
              <td class="px-4 py-4 text-v5-text-secondary">{{ u.nama_satker ?? u.id_satker ?? '—' }}</td>
              <td
                class="sticky right-0 z-10 bg-white px-4 py-4 group-hover:bg-slate-50"
                :class="{ 'shadow-sticky-end': actionsShadow }"
              >
                <div class="flex justify-end">
                  <RowActionsMenu
                    :actions="userActions(u)"
                    :label="`Aksi untuk ${u.username}`"
                    :testid="`user-actions-${u.id_pengguna}`"
                    @select="onUserAction(u, $event)"
                  />
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- U7: tetap tampil saat memuat ulang (tombol nonaktif) supaya tinggi kartu tidak melompat. -->
      <div v-if="!error && (total > 0 || (loading && !firstLoad))" class="border-t border-v5-border-subtle px-5 py-3" data-testid="users-pagination">
        <UiPagination :page="page" :per-page="perPage" :total="total" :disabled="loading" @update:page="goTo" />
      </div>
    </UiCard>

    <UserFormDialog v-model:open="formOpen" :user="editing" @saved="onSaved" />

    <ConfirmDialog
      v-model:open="confirm.open"
      :title="confirmText.title"
      :description="confirmText.description"
      :danger="confirm.kind === 'delete' || confirm.user?.status === '1'"
      :confirm-label="confirm.kind === 'delete' ? 'Hapus' : confirm.user?.status === '1' ? 'Nonaktifkan' : 'Aktifkan'"
      :loading="confirm.loading"
      keep-open
      @confirm="onConfirm"
    />
  </section>
</template>
