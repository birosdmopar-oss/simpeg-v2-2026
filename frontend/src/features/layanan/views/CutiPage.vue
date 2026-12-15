<script setup lang="ts">
/**
 * Cuti Online (Modul C, PRD §6.11.1): tab Cuti Saya (role 2/6/7), Perlu Persetujuan (semua role route, badge jumlah),
 * Monitoring (role 1/3). Tabel + ⋮ (`cuti-actions-<id>`), pencarian/status, paginasi. Hak aksi per baris dari `aksi {}`
 * server. Tombol "Ajukan Cuti" dan aksi Edit ditambahkan paket form (Paket 2), Terbitkan TTE paket e-sign (Paket 3).
 * Pengingat persetujuan setelah login dipasang di shell (`PengingatCutiShell`), bukan di halaman ini.
 *
 * CR-248 (V5 Fase 4, Figma B-01..B-05/B-17): satu `UiCard glass fill` berjudul "Daftar Cuti" dengan subjudul = label tab
 * (D-4, tanpa teks baru), tab `underline-v5` (angka Perlu Persetujuan = `UiCountBadge`), `UiTableToolbar` (sejak CR-304:
 * Status + cari kiri, Ajukan Cuti kanan), galat/offline `UiStateMessage` + Muat Ulang, notice V5. Dialog hapus = teks B-17 (D-6),
 * tombol "Ya, hapus".
 * CR-249 (Flow 20/21): subjek dialog proses "<Jenis> - <Nama>" (D-6); galat aksi baris → toast + muat ulang (D-7,
 * lihat `useCutiAksi`). Tab, kolom, isi menu ⋮, dan hak aksi tidak berubah.
 * CR-289: ganti tab mengosongkan data (kerangka memuat), jadi baris tab sebelumnya tidak tampil sesaat di tab baru.
 * CR-304: toolbar ditukar — Status + cari di kiri, "Ajukan Cuti" di kanan; urutan daftar terbaru dulu dari server.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Plus } from 'lucide-vue-next'
import { useRoute, useRouter } from 'vue-router'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { tipeStateGalat, UiButton, UiCard, UiPagination, UiSearchInput, UiSelect, UiStateMessage, UiTableToolbar, UiTabs, useToast } from '@/shared/ui'
import type { StateMessageType } from '@/shared/ui'

import CutiFormDialog from '../components/CutiFormDialog.vue'
import CutiProsesDialog from '../components/CutiProsesDialog.vue'
import EsignDialog from '../components/EsignDialog.vue'
import CutiTable from '../components/CutiTable.vue'
import { useCutiAksi } from '../composables/useCutiAksi'
import { useFokusPemicu } from '../composables/useFokusPemicu'
import { CUTI_ADMIN_ROLES, CUTI_SAYA_ROLES } from '../roles'
import { LAYANAN_ROUTE } from '../routes.layanan'
import { cutiService } from '../services/cuti.service'
import { DESKRIPSI_HAPUS_CUTI, judulHapusCuti } from '../teksCuti'
import type { CutiItem, CutiListResponse, ModeCuti } from '../types'

const PER_PAGE = 20

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const crumbs = [{ label: 'Home', to: { name: 'home' } }, { label: 'Layanan' }, { label: 'Cuti' }]

const adaSaya = computed(() => auth.role !== null && CUTI_SAYA_ROLES.includes(auth.role))
const adaMonitoring = computed(() => auth.role !== null && CUTI_ADMIN_ROLES.includes(auth.role))

const jumlahPersetujuan = ref<number | null>(null)
const tabs = computed(() => [
  ...(adaSaya.value ? [{ value: 'saya', label: 'Cuti Saya' }] : []),
  { value: 'persetujuan', label: 'Perlu Persetujuan', badge: jumlahPersetujuan.value ?? undefined },
  ...(adaMonitoring.value ? [{ value: 'admin', label: 'Monitoring' }] : []),
])

const tab = computed<ModeCuti>({
  get: () => {
    const q = String(route.query.tab ?? '')
    const ada = tabs.value.some((t) => t.value === q)
    return (ada ? q : (tabs.value[0]?.value ?? 'persetujuan')) as ModeCuti
  },
  set: (v) => void router.replace({ query: { ...route.query, tab: v } }),
})

const data = ref<CutiListResponse | null>(null)
/** CR-289: hak "Ajukan Cuti" dari respons terakhir, disimpan terpisah agar tombol tidak berkedip saat data dikosongkan. */
const bolehAjukan = ref(false)
const page = ref(1)
const search = ref('')
const status = ref('')
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const memuat = ref(true)
const errorMuat = ref('')
/** CR-248: tipe state galat muat daftar (`offline` = Coba Lagi, selain itu Muat Ulang). */
const tipeGalat = ref<StateMessageType>('error')
let token = 0
let timer: ReturnType<typeof setTimeout> | undefined

async function muat(): Promise<void> {
  const saya = ++token
  memuat.value = true
  errorMuat.value = ''
  try {
    const hasil = await cutiService.list({ mode: tab.value, page: page.value, per_page: PER_PAGE, status: status.value, search: search.value.trim() })
    if (saya !== token) return
    data.value = hasil
    bolehAjukan.value = hasil.can_create
    if (hasil.mode === 'persetujuan' && status.value === '' && search.value.trim() === '') jumlahPersetujuan.value = hasil.total
  } catch (e) {
    if (saya !== token) return
    data.value = null
    tipeGalat.value = tipeStateGalat(e)
    errorMuat.value = describeApiError(e).message
  } finally {
    if (saya === token) memuat.value = false
  }
}

async function muatJumlahPersetujuan(): Promise<void> {
  if (tab.value === 'persetujuan') return
  try {
    jumlahPersetujuan.value = (await cutiService.list({ mode: 'persetujuan', page: 1, per_page: 1 })).total
  } catch {
    jumlahPersetujuan.value = null
  }
}

async function muatUlang(): Promise<void> {
  await muat()
  void muatJumlahPersetujuan()
}
const toast = useToast()
const aksi = useCutiAksi(muatUlang, muatUlang)

function lihatDetail(row: CutiItem): void {
  void router.push({ name: LAYANAN_ROUTE.CUTI_DETAIL, params: { id: row.id } })
}

const formOpen = ref(false)
const formRow = ref<CutiItem | null>(null)

function ajukan(): void {
  formRow.value = null
  formOpen.value = true
}

function onAction(key: string, row: CutiItem): void {
  if (key === 'detail') lihatDetail(row)
  else if (key === 'edit') {
    formRow.value = row
    formOpen.value = true
  } else aksi.pilih(key, row)
}

function onSaved(): void {
  toast.success('Pengajuan cuti disimpan.')
  void muat()
  void muatJumlahPersetujuan()
}

onMounted(() => {
  void muat()
  void muatJumlahPersetujuan()
})
watch(tab, () => {
  // CR-289: baris tab sebelumnya tidak boleh tampil di tab baru selama memuat (mis. cuti milik sendiri muncul di
  // "Perlu Persetujuan" lalu berganti kosong) — kosongkan data supaya tabel menampilkan kerangka memuat.
  data.value = null
  page.value = 1
  status.value = ''
  search.value = ''
  void muat()
})
watch(page, () => void muat())
watch(status, () => {
  page.value = 1
  void muat()
})
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    page.value = 1
    void muat()
  }, 300)
})
onBeforeUnmount(() => clearTimeout(timer))

const STATUS_OPSI = [
  { value: '0', label: 'Menunggu' },
  { value: '3', label: 'Menunggu PyB' },
  { value: '1', label: 'Disetujui' },
  { value: '2', label: 'Ditolak' },
  { value: '4', label: 'Ditangguhkan' },
]
const tampilkanPegawai = computed(() => tab.value !== 'saya')
/** D-4: subjudul kartu = label tab aktif. */
const subjudul = computed(() => tabs.value.find((t) => t.value === tab.value)?.label ?? '')
const adaFilter = computed(() => status.value !== '' || search.value.trim() !== '')
const subjekProses = computed(() => (aksi.prosesRow.value ? `${aksi.prosesRow.value.nama_jenis_cuti} - ${aksi.prosesRow.value.nama}` : ''))

// CR-072 butir 8: fokus kembali ke ⋮ baris setelah dialog proses/hapus ditutup (Esc, Batal, atau selesai).
function selectorMenuCuti(): string | null {
  const row = aksi.prosesRow.value ?? aksi.hapusRow.value
  return row ? `[data-testid="cuti-actions-${row.id}"]` : null
}
useFokusPemicu(aksi.prosesOpen, selectorMenuCuti)
useFokusPemicu(aksi.hapusOpen, selectorMenuCuti)
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <div class="page-fill flex flex-col" data-testid="cuti-page">
      <!-- Judul halaman (CR-072 butir 2) tetap h1 untuk struktur judul; tampilannya kini kepala kartu (D-4). -->
      <h1 class="sr-only">Cuti</h1>
      <UiCard glass title="Daftar Cuti" :subtitle="subjudul" flush fill class="flex min-h-0 flex-1 flex-col">
        <div class="shrink-0 border-t border-white/60 px-5">
          <UiTabs v-model="tab" :items="tabs" variant="underline-v5" aria-label="Daftar cuti" data-testid="cuti-tabs" />
        </div>

        <UiTableToolbar class="shrink-0" data-testid="cuti-filter">
          <template #left>
            <UiSelect v-model="status" aria-label="Status" placeholder="Semua Status" :options="STATUS_OPSI" clearable class="w-full sm:w-[11rem]" data-testid="cuti-status" />
            <UiSearchInput v-if="tampilkanPegawai" v-model="search" label="Cari pegawai" placeholder="Cari nama atau NIP" class="w-full sm:w-[17.5rem]" />
          </template>
          <template #right>
            <UiButton v-if="bolehAjukan" data-testid="cuti-tambah" @click="ajukan"><Plus class="h-4 w-4" aria-hidden="true" /> Ajukan Cuti</UiButton>
          </template>
        </UiTableToolbar>

        <div v-if="errorMuat" class="p-5" data-testid="cuti-error" :data-state="tipeGalat">
          <UiStateMessage :type="tipeGalat" :title="errorMuat" compact>
            <template #actions>
              <UiButton variant="primary" data-testid="cuti-muat-ulang" @click="muat">{{ tipeGalat === 'offline' ? 'Coba Lagi' : 'Muat Ulang' }}</UiButton>
            </template>
          </UiStateMessage>
        </div>
        <CutiTable
          v-else
          :items="data?.items ?? []"
          :memuat="memuat || data === null"
          :tampilkan-pegawai="tampilkanPegawai"
          :busy-id="aksi.busyId.value"
          :ada-filter="adaFilter"
          :kosong="tab === 'persetujuan' ? 'Tidak ada pengajuan yang menunggu persetujuan Anda.' : 'Belum ada pengajuan cuti.'"
          @action="onAction"
        />

        <div v-if="data && data.total > PER_PAGE" class="shrink-0 border-t border-v5-border-subtle p-4">
          <UiPagination v-model:page="page" :per-page="PER_PAGE" :total="data.total" />
        </div>
      </UiCard>
    </div>

    <CutiFormDialog v-model:open="formOpen" :row="formRow" @saved="onSaved" />

    <CutiProsesDialog
      v-if="aksi.prosesRow.value"
      :open="aksi.prosesOpen.value"
      :aksi="aksi.prosesAksi.value"
      :atas-nama="aksi.prosesAtasNama.value"
      :subject="subjekProses"
      :loading="aksi.prosesBusy.value"
      :error="aksi.prosesError.value"
      @update:open="(v) => (aksi.prosesOpen.value = v)"
      @confirm="aksi.proses"
    />

    <EsignDialog
      :open="aksi.esignOpen.value"
      :subject="aksi.esignRow.value ? `surat cuti ${aksi.esignRow.value.nama}` : ''"
      :loading="aksi.esignBusy.value"
      :errors="aksi.esignErrors.value"
      :umum="aksi.esignUmum.value"
      :atas-nama="aksi.esignAtasNama.value ? (aksi.esignRow.value?.nama_yang_menyetujui ?? aksi.esignRow.value?.nama_atasan_langsung ?? 'pejabat penanda tangan') : ''"
      @update:open="(v) => (aksi.esignOpen.value = v)"
      @confirm="aksi.esign"
    />

    <ConfirmDialog
      :open="aksi.hapusOpen.value"
      :title="judulHapusCuti(aksi.hapusRow.value)"
      :description="DESKRIPSI_HAPUS_CUTI"
      confirm-label="Ya, hapus"
      danger
      @update:open="(v) => (aksi.hapusOpen.value = v)"
      @confirm="aksi.hapus"
    />

  </RedesignShell>
</template>
