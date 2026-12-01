<script setup lang="ts">
/**
 * Halaman Manajemen Akun (A-12, MTC-004/005): tabel sort/search, form tambah/edit, modal konfirmasi nonaktifkan/hapus.
 * Hanya dirender untuk role 1 & 3 (route meta roles + menu di AppShell); scoping satker ditegakkan backend.
 * Akun non-pegawai (DBV-010/CR-013) boleh tanpa NIP: baris milik sendiri dikenali lewat id_pengguna, bukan NIP.
 */
import { ArrowDown, ArrowUp, ArrowUpDown, Pencil, Plus, Search, Trash2, UserCheck, UserX } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { UiSelect } from '@/shared/ui'
import { formatApiDateTime } from '@/shared/utils/dateTime'

import UserFormDialog from '../components/UserFormDialog.vue'
import { usersService } from '../services/users.service'
import { useAuthStore } from '../stores/auth.store'
import { Role, ROLE_LABELS, type RoleCode, type User, type UserListQuery } from '../types'

type SortKey = NonNullable<UserListQuery['sort']>

const auth = useAuthStore()

const items = ref<User[]>([])
const total = ref(0)
const page = ref(1)
const perPage = ref(10)
const loading = ref(false)
const error = ref('')
const search = ref('')
const roleFilter = ref<RoleCode | ''>('')
const statusFilter = ref<'0' | '1' | ''>('')

/** Opsi filter dropdown custom (UiSelect, AGENTS.md bagian 3); opsi kosong = "Semua ..." lewat `clearable`. */
const roleFilterOptions = Object.entries(ROLE_LABELS).map(([code, label]) => ({ value: Number(code), label: `${code} — ${label}` }))
const statusFilterOptions = [
  { value: '1', label: 'Aktif' },
  { value: '0', label: 'Nonaktif' },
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

const notice = ref('')

const totalPages = computed(() => Math.max(1, Math.ceil(total.value / perPage.value)))

const columns: Array<{ key: SortKey; label: string }> = [
  { key: 'username', label: 'Username' },
  { key: 'name', label: 'Nama' },
  { key: 'nip', label: 'NIP' },
  { key: 'user_level', label: 'Role' },
  { key: 'status', label: 'Status' },
  { key: 'last_login_at', label: 'Login terakhir' },
]

async function load(): Promise<void> {
  loading.value = true
  error.value = ''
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
    items.value = result.items
    total.value = result.total
  } catch (err) {
    error.value = isApiError(err) ? err.message : 'Gagal memuat daftar akun.'
  } finally {
    loading.value = false
  }
}

let searchTimer: ReturnType<typeof setTimeout> | undefined
watch(search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    page.value = 1
    void load()
  }, 300)
})
watch([roleFilter, statusFilter], () => {
  page.value = 1
  void load()
})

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
  notice.value = editing.value ? `Akun ${user.username} diperbarui.` : `Akun ${user.username} dibuat dan bisa langsung dipakai login.`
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
      : { key: 'toggle', label: 'Aktifkan', icon: UserCheck, disabled: self },
    { key: 'delete', label: 'Hapus', icon: Trash2, danger: true, disabled: self },
  ]
}

function onUserAction(user: User, key: string): void {
  if (key === 'edit') openEdit(user)
  else if (key === 'toggle') askToggle(user)
  else if (key === 'delete') askDelete(user)
}

async function onConfirm(): Promise<void> {
  const target = confirm.value.user
  if (!target) return
  confirm.value.loading = true
  try {
    if (confirm.value.kind === 'toggle') {
      const next = target.status === '1' ? '0' : '1'
      await usersService.setStatus(target.id_pengguna, next)
      notice.value = next === '0' ? `Akun ${target.username} dinonaktifkan; tidak bisa lagi dipakai login.` : `Akun ${target.username} diaktifkan.`
    } else {
      await usersService.remove(target.id_pengguna)
      notice.value = `Akun ${target.username} dihapus.`
    }
    confirm.value.open = false
    await load()
  } catch (err) {
    error.value = isApiError(err) ? err.message : 'Aksi gagal.'
    confirm.value.open = false
  } finally {
    confirm.value.loading = false
  }
}

const confirmText = computed(() => {
  const u = confirm.value.user
  if (!u) return { title: '', description: '' }
  if (confirm.value.kind === 'delete') {
    return { title: `Hapus akun ${u.username}?`, description: 'Akun dihapus (soft delete) dan seluruh sesi login akun tersebut dicabut. Tindakan ini tidak dapat dibatalkan dari halaman ini.' }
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
</script>

<template>
  <section class="page-fill flex flex-col gap-4" data-testid="users-page">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-xl font-semibold text-slate-900">Manajemen Akun</h1>
        <p class="text-sm text-v5-text-secondary">
          {{ auth.role === Role.ADMIN_SATKER ? `Akun di satker ${auth.user?.id_satker ?? ''}` : 'Seluruh akun pengguna' }}
        </p>
      </div>
      <button
        type="button"
        class="flex items-center gap-1.5 rounded-md bg-brand-primary px-4 py-2 text-sm font-medium text-white hover:bg-brand-primary/90"
        data-testid="user-add"
        @click="openCreate"
      >
        <Plus class="h-4 w-4" /> Tambah Akun
      </button>
    </div>

    <p v-if="notice" class="rounded-md border border-green-300 bg-green-50 px-3 py-2 text-sm text-green-800" role="status">{{ notice }}</p>
    <p v-if="error" class="rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">{{ error }}</p>

    <div class="flex flex-wrap gap-3 rounded-lg border border-slate-200 bg-white p-3">
      <label class="relative flex-1 min-w-[200px]">
        <Search class="pointer-events-none absolute left-2.5 top-2.5 h-4 w-4 text-slate-400" />
        <input
          v-model="search"
          type="search"
          placeholder="Cari username / NIP / nama"
          class="w-full rounded-md border border-slate-300 py-2 pl-9 pr-3 text-sm focus:border-brand-tertiary focus:outline-none focus:ring-2 focus:ring-brand-tertiary/40"
          data-testid="user-search"
        />
      </label>
      <UiSelect
        :model-value="roleFilter"
        :options="roleFilterOptions"
        clearable
        size="sm"
        placeholder="Semua role"
        aria-label="Filter role"
        class="w-56"
        data-testid="user-role-filter"
        @update:model-value="roleFilter = $event === '' ? '' : (Number($event) as RoleCode)"
      />
      <UiSelect
        :model-value="statusFilter"
        :options="statusFilterOptions"
        clearable
        size="sm"
        placeholder="Semua status"
        aria-label="Filter status"
        class="w-44"
        data-testid="user-status-filter"
        @update:model-value="statusFilter = $event as '0' | '1' | ''"
      />
    </div>

    <div class="table-fill overflow-x-auto rounded-lg border border-slate-200 bg-white" data-testid="users-table-scroll">
      <table class="min-w-full text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
          <tr>
            <th v-for="col in columns" :key="col.key" class="px-4 py-3">
              <button type="button" class="flex items-center gap-1 hover:text-slate-800" @click="toggleSort(col.key)">
                {{ col.label }}
                <ArrowUp v-if="sort === col.key && order === 'asc'" class="h-3.5 w-3.5" />
                <ArrowDown v-else-if="sort === col.key" class="h-3.5 w-3.5" />
                <ArrowUpDown v-else class="h-3.5 w-3.5 opacity-40" />
              </button>
            </th>
            <th class="px-4 py-3">Satker</th>
            <th class="px-4 py-3 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-if="loading">
            <td colspan="8" class="px-4 py-8 text-center text-slate-500">Memuat...</td>
          </tr>
          <tr v-else-if="items.length === 0">
            <td colspan="8" class="px-4 py-8 text-center text-slate-500">Tidak ada akun yang cocok.</td>
          </tr>
          <tr v-for="u in items" v-else :key="u.id_pengguna" class="hover:bg-slate-50" :data-testid="`user-row-${u.id_pengguna}`">
            <td class="px-4 py-3 font-medium text-slate-800">{{ u.username }}</td>
            <td class="px-4 py-3 text-slate-700">{{ u.name ?? '—' }}</td>
            <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ u.nip ?? '—' }}</td>
            <td class="px-4 py-3">{{ u.user_level }} — {{ ROLE_LABELS[u.user_level] }}</td>
            <td class="px-4 py-3">
              <span
                class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium"
                :class="u.status === '1' ? 'bg-green-100 text-green-800' : 'bg-slate-200 text-slate-600'"
              >
                {{ u.status === '1' ? 'Aktif' : 'Nonaktif' }}
              </span>
            </td>
            <td class="px-4 py-3 text-slate-600">{{ formatDate(u.last_login_at) }}</td>
            <td class="px-4 py-3 text-slate-600">{{ u.id_satker ?? '—' }}</td>
            <td class="px-4 py-3">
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

    <div class="flex flex-wrap items-center justify-between gap-2 text-sm text-slate-600">
      <span>{{ total }} akun · halaman {{ page }} dari {{ totalPages }}</span>
      <div class="flex gap-1">
        <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 disabled:opacity-40" :disabled="page <= 1" @click="goTo(page - 1)">Sebelumnya</button>
        <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 disabled:opacity-40" :disabled="page >= totalPages" @click="goTo(page + 1)">Berikutnya</button>
      </div>
    </div>

    <UserFormDialog v-model:open="formOpen" :user="editing" @saved="onSaved" />

    <ConfirmDialog
      v-model:open="confirm.open"
      :title="confirmText.title"
      :description="confirmText.description"
      :danger="confirm.kind === 'delete' || confirm.user?.status === '1'"
      :confirm-label="confirm.kind === 'delete' ? 'Hapus' : confirm.user?.status === '1' ? 'Nonaktifkan' : 'Aktifkan'"
      :loading="confirm.loading"
      @confirm="onConfirm"
    />
  </section>
</template>
