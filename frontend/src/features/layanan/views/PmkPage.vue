<script setup lang="ts">
/**
 * PMK (Modul C, PRD §6.9/§6.11.1): tab Riwayat PMK (final, impor/SIASN; role 1 kelola arsip/hapus), Pengajuan Saya
 * (role 2), Perlu Persetujuan (PIC; server → 403 bila bukan PIC aktif), Monitoring (role 1, 3). Pengajuan: tabel + ⋮
 * (`pmk-actions-<id>`) dengan hak dari `aksi {}`/`aksi_tersedia[]` server; "Ajukan PMK" hanya bila `can_create`.
 * Role 3 hanya melihat (server menolak tulis).
 *
 * CR-252 (V5 Fase 4, Figma H-01..H-04, H-10): satu `UiCard glass fill` "Daftar PMK" dengan subjudul = judul seksi per tab
 * (teks disetujui D-6 / PMK B-10), tab `underline-v5`, `UiTableToolbar` (Ajukan PMK kiri; Status + cari kanan), galat
 * `UiStateMessage` + Muat Ulang, notice V5. Tab Pengajuan Saya mendapat cari instansi (D-10; server sudah mencari
 * nama/NIP/instansi); Riwayat tetap cari NIP untuk non-pegawai dan tanpa filter Status (D-10: cari NIP/No. SK tidak).
 * Tab, kolom, hak, dan isi ⋮ tidak berubah.
 *
 * CR-306 (Catatan Evaluasi Horii 15-12, menyimpang dari struktur legacy atas permintaan Horii):
 * - Toolbar: Status + cari di kiri, "Ajukan PMK" di kanan (seperti CR-304 Cuti).
 * - Tab "Riwayat PMK" digabung ke "Monitoring" (role 1/3): Monitoring punya pemilih tampilan Pengajuan | Riwayat SK
 *   (`?tampil=riwayat`). Role 2 mendapat pemilih yang sama di "Pengajuan Saya" (riwayat SK miliknya tidak hilang).
 *   Status hanya untuk tampilan Pengajuan; Riwayat SK tetap cari NIP (non-pegawai) dan aksi arsip/hapus role 1.
 * - Tautan lama `?tab=riwayat` dialihkan ke tampilan setara (role 2 → Pengajuan Saya, role 1/3 → Monitoring, tampil=riwayat).
 * - Ganti tab/tampilan mengosongkan data lama sehingga tabel kembali ke keadaan memuat (CR-267/CR-289).
 */
import { Plus } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { useMuatDaftar } from '@/shared/composables/useMuatDaftar'
import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role } from '@/features/auth/types'
import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { tipeStateGalat, UiButton, UiCard, UiPagination, UiSearchInput, UiSelect, UiStateMessage, UiTableToolbar, UiTabs, useToast } from '@/shared/ui'
import type { StateMessageType } from '@/shared/ui'

import ArsipPmkDialog from '../components/ArsipPmkDialog.vue'
import PmkFormDialog from '../components/PmkFormDialog.vue'
import PmkProsesDialog from '../components/PmkProsesDialog.vue'
import PmkTable from '../components/PmkTable.vue'
import RiwayatPmkTable from '../components/RiwayatPmkTable.vue'
import { useFokusPemicu } from '../composables/useFokusPemicu'
import { usePmkAksi } from '../composables/usePmkAksi'
import { LAYANAN_ROUTE } from '../routes.layanan'
import { pmkService } from '../services/pmk.service'
import type { ModePmk, PmkItem, PmkListResponse, RiwayatPmkItem, RiwayatPmkResponse } from '../types'

const PER_PAGE = 20

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const crumbs = [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Layanan' }, { label: 'PMK' }]

const role = computed(() => auth.role)
const tabs = computed(() => [
  ...(role.value === Role.PEGAWAI ? [{ value: 'saya', label: 'Pengajuan Saya' }] : []),
  ...(adalahPic.value === false ? [] : [{ value: 'pic', label: 'Perlu Persetujuan' }]),
  ...(role.value === Role.SUPER_ADMIN || role.value === Role.ADMIN_SATKER ? [{ value: 'admin', label: 'Monitoring' }] : []),
])

/** CR-306: tab yang punya pemilih tampilan Pengajuan | Riwayat SK. */
const TAB_BERTAMPILAN = ['saya', 'admin']
/** Tab setara untuk tautan lama `?tab=riwayat`. */
const tabRiwayatSetara = computed(() => (role.value === Role.PEGAWAI ? 'saya' : 'admin'))

const tab = computed<string>({
  get: () => {
    const q = String(route.query.tab ?? '')
    const t = q === 'riwayat' ? tabRiwayatSetara.value : q
    return tabs.value.some((x) => x.value === t) ? t : (tabs.value[0]?.value ?? 'saya')
  },
  set: (v) => void router.replace({ query: { ...route.query, tab: v, tampil: undefined } }),
})

const TAMPILAN = [
  { value: 'pengajuan', label: 'Pengajuan' },
  { value: 'riwayat', label: 'Riwayat SK' },
]
const adaTampilan = computed(() => TAB_BERTAMPILAN.includes(tab.value))
const tampil = computed<string>({
  get: () => (adaTampilan.value && (route.query.tampil === 'riwayat' || route.query.tab === 'riwayat') ? 'riwayat' : 'pengajuan'),
  set: (v) => void router.replace({ query: { ...route.query, tab: tab.value, tampil: v === 'riwayat' ? 'riwayat' : undefined } }),
})
/** Tampilan Riwayat SK aktif (sumber `GET pmk`, tabel SK final). */
const riwayatAktif = computed(() => tampil.value === 'riwayat')

// CR-306: tautan lama `?tab=riwayat` → tab setara + `tampil=riwayat` (URL dinormalkan, tanpa 404).
watch(
  () => route.query.tab,
  (q) => {
    if (q === 'riwayat') void router.replace({ query: { ...route.query, tab: tabRiwayatSetara.value, tampil: 'riwayat' } })
  },
  { immediate: true },
)

const dataPengajuan = ref<PmkListResponse | null>(null)
const dataRiwayat = ref<RiwayatPmkResponse | null>(null)
const labelBerkas = ref<Record<string, string>>({})
const bisaMengajukan = ref(false)
/** `null` = belum diketahui (opsi belum dimuat): tab PIC tetap tampil; `false` dari server menyembunyikannya. */
const adalahPic = ref<boolean | null>(null)
const page = ref(1)
const search = ref('')
const status = ref('')
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const memuat = ref(true)
const errorMuat = ref('')
/** Tipe state galat muat daftar (`offline` = Coba Lagi, selain itu Muat Ulang). */
const tipeGalat = ref<StateMessageType>('error')

async function muat(): Promise<void> {
  const saya = pemuat.mulai()
  memuat.value = true
  errorMuat.value = ''
  try {
    if (riwayatAktif.value) {
      const hasil = await pmkService.riwayat({ page: page.value, per_page: PER_PAGE, search: pemuat.cariBerlaku.value })
      if (!pemuat.terkini(saya)) return
      dataRiwayat.value = hasil
    } else {
      const hasil = await pmkService.list({ mode: tab.value as ModePmk, page: page.value, per_page: PER_PAGE, status: status.value, search: pemuat.cariBerlaku.value })
      if (!pemuat.terkini(saya)) return
      dataPengajuan.value = hasil
    }
  } catch (e) {
    if (!pemuat.terkini(saya)) return
    dataPengajuan.value = null
    dataRiwayat.value = null
    const gagal = describeApiError(e)
    tipeGalat.value = tipeStateGalat(e)
    errorMuat.value = tab.value === 'pic' && gagal.kind === 'forbidden' ? 'Anda bukan PIC peninjauan masa kerja yang aktif.' : gagal.message
  } finally {
    if (pemuat.terkini(saya)) memuat.value = false
  }
}

async function muatOpsi(): Promise<void> {
  try {
    const o = await pmkService.opsi()
    labelBerkas.value = o.berkas
    bisaMengajukan.value = o.can_create
    adalahPic.value = o.adalah_pic
  } catch {
    bisaMengajukan.value = false
  }
}

const toast = useToast()
const aksi = usePmkAksi(async () => {
  await muat()
})

const formOpen = ref(false)
const formRow = ref<PmkItem | null>(null)
const arsipOpen = ref(false)
const arsipRow = ref<RiwayatPmkItem | null>(null)
const hapusRiwayatRow = ref<RiwayatPmkItem | null>(null)
const hapusRiwayatOpen = ref(false)

function ajukan(): void {
  formRow.value = null
  formOpen.value = true
}

function onAction(key: string, row: PmkItem): void {
  if (key === 'detail') void router.push({ name: LAYANAN_ROUTE.PMK_DETAIL, params: { id: row.id } })
  else if (key === 'edit') {
    formRow.value = row
    formOpen.value = true
  } else aksi.pilih(key, row)
}

async function unduhArsip(row: RiwayatPmkItem, idAttachment: number): Promise<void> {
  try {
    simpanBerkas(await pmkService.arsip(row.id, idAttachment))
  } catch (e) {
    toast.error(describeApiError(e).message)
  }
}

function onActionRiwayat(key: string, row: RiwayatPmkItem): void {
  if (key.startsWith('unduh:')) {
    void unduhArsip(row, Number(key.slice('unduh:'.length)))
  } else if (key === 'arsip') {
    arsipRow.value = row
    arsipOpen.value = true
  } else if (key === 'hapus') {
    hapusRiwayatRow.value = row
    hapusRiwayatOpen.value = true
  }
}

async function hapusRiwayat(): Promise<void> {
  const row = hapusRiwayatRow.value
  hapusRiwayatOpen.value = false
  if (!row) return
  try {
    await pmkService.hapusRiwayat(row.id)
    toast.success('Riwayat PMK dihapus.')
    await muat()
  } catch (e) {
    toast.error(describeApiError(e).message)
  }
}

function onArsipBerubah(id: number, arsip: { id_attachment: number; display_name: string | null }[]): void {
  const row = dataRiwayat.value?.items.find((r) => r.id === id)
  if (row) row.arsip = arsip
}

function onSaved(): void {
  toast.success('Pengajuan PMK disimpan.')
  void muat()
}

onMounted(() => {
  void muat()
  void muatOpsi()
})
// CR-306: ganti tab atau tampilan → filter dikosongkan, data lama dibuang (tabel kembali memuat), lalu muat ulang.
// CR-317 (audit #7): reset tab/tampilan sinkron (filter dikosongkan, data lama dibuang) lalu `useMuatDaftar` memuat sekali.
watch(
  [tab, riwayatAktif],
  () => {
    status.value = ''
    pemuat.setelCari('')
    dataPengajuan.value = null
    dataRiwayat.value = null
  },
  { flush: 'sync' },
)
const pemuat = useMuatDaftar({ page, filter: [tab, riwayatAktif, status], cari: search, muat })

const STATUS_OPSI = [
  { value: '0', label: 'Menunggu PIC' },
  { value: '3', label: 'Diproses' },
  { value: '1', label: 'Selesai' },
  { value: '2', label: 'Ditolak' },
]
/** D-10: tab Pengajuan Saya mendapat cari instansi; Riwayat mencari nama atau NIP untuk non-pegawai (CR-396, U-49). */
const adaCari = computed(() => !riwayatAktif.value || role.value !== Role.PEGAWAI)
const cari = computed(() => {
  if (riwayatAktif.value) return { label: 'Cari pegawai', placeholder: 'Cari nama atau NIP' }
  if (tab.value === 'saya') return { label: 'Cari instansi', placeholder: 'Cari instansi' }
  return { label: 'Cari pegawai', placeholder: 'Cari nama atau NIP' }
})
/** Judul seksi per tab (D-6 / PMK B-10), tampil sebagai subjudul kartu (D-4). */
const JUDUL_SEKSI: Record<string, string> = { riwayat: 'Riwayat PMK', saya: 'Pengajuan PMK Saya', pic: 'Antrean Persetujuan PMK', admin: 'Monitoring PMK' }
const subjudul = computed(() => (riwayatAktif.value ? JUDUL_SEKSI.riwayat : (JUDUL_SEKSI[tab.value] ?? '')))
const adaFilter = computed(() => status.value !== '' || search.value.trim() !== '')
const subjekProses = computed(() => (aksi.prosesRow.value ? `PMK ${aksi.prosesRow.value.nama || aksi.prosesRow.value.nip}` : ''))

// CR-072 butir 8: fokus kembali ke ⋮ baris setelah dialog proses/hapus ditutup (Esc, Batal, atau selesai).
function selectorMenuPmk(): string | null {
  const row = aksi.prosesRow.value ?? aksi.hapusRow.value
  return row ? `[data-testid="pmk-actions-${row.id}"]` : null
}
useFokusPemicu(aksi.prosesOpen, selectorMenuPmk)
useFokusPemicu(aksi.hapusOpen, selectorMenuPmk)
const total = computed(() => (riwayatAktif.value ? (dataRiwayat.value?.total ?? 0) : (dataPengajuan.value?.total ?? 0)))
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <div class="page-fill flex flex-col" data-testid="pmk-page">
      <!-- Judul halaman (CR-072 butir 2) tetap h1 untuk struktur judul; tampilannya kini kepala kartu (D-4). -->
      <h1 class="sr-only">Peninjauan Masa Kerja (PMK)</h1>
      <UiCard glass title="Daftar PMK" :subtitle="subjudul" flush fill class="flex min-h-0 flex-1 flex-col">
        <div class="shrink-0 border-t border-white/60 px-5">
          <UiTabs v-model="tab" :items="tabs" variant="underline-v5" aria-label="Daftar PMK" data-testid="pmk-tabs" />
        </div>

        <UiTableToolbar class="shrink-0" data-testid="pmk-filter">
          <template #left>
            <UiTabs v-if="adaTampilan" v-model="tampil" :items="TAMPILAN" variant="pill" aria-label="Tampilan" data-testid="pmk-tampil" />
            <UiSelect v-if="!riwayatAktif" v-model="status" aria-label="Status" placeholder="Semua Status" :options="STATUS_OPSI" clearable class="w-full sm:w-[11rem]" data-testid="pmk-status" />
            <UiSearchInput v-if="adaCari" v-model="search" :label="cari.label" :placeholder="cari.placeholder" class="w-full sm:w-[17.5rem]" data-testid="pmk-cari" />
          </template>
          <template #right>
            <UiButton v-if="bisaMengajukan && !riwayatAktif" class="whitespace-nowrap" data-testid="pmk-tambah" @click="ajukan"><Plus class="h-4 w-4" aria-hidden="true" /> Ajukan PMK</UiButton>
          </template>
        </UiTableToolbar>

        <div v-if="errorMuat" class="p-5" data-testid="pmk-error" :data-state="tipeGalat">
          <UiStateMessage :type="tipeGalat" :title="errorMuat" compact>
            <template #actions>
              <UiButton variant="primary" data-testid="pmk-muat-ulang" @click="muat">{{ tipeGalat === 'offline' ? 'Coba Lagi' : 'Muat Ulang' }}</UiButton>
            </template>
          </UiStateMessage>
        </div>
        <RiwayatPmkTable
          v-else-if="riwayatAktif"
          :items="dataRiwayat?.items ?? []"
          :memuat="memuat || dataRiwayat === null"
          :tampilkan-nip="role !== Role.PEGAWAI"
          :bisa-ubah="dataRiwayat?.can_edit ?? false"
          :ada-filter="adaFilter"
          @action="onActionRiwayat"
        />
        <PmkTable
          v-else
          :items="dataPengajuan?.items ?? []"
          :memuat="memuat || dataPengajuan === null"
          :tampilkan-pegawai="tab !== 'saya'"
          :busy-id="aksi.busyId.value"
          :label-berkas="labelBerkas"
          :ada-filter="adaFilter"
          :kosong="tab === 'pic' ? 'Tidak ada pengajuan yang menunggu proses PIC.' : 'Belum ada pengajuan PMK.'"
          :kosong-deskripsi="tab === 'saya' ? 'Pengajuan PMK yang Anda buat akan tampil di sini.' : ''"
          @action="onAction"
        />

        <div v-if="!errorMuat && total > PER_PAGE" class="shrink-0 border-t border-v5-border-subtle p-4">
          <UiPagination v-model:page="page" :per-page="PER_PAGE" :total="total" />
        </div>
      </UiCard>
    </div>

    <PmkFormDialog v-model:open="formOpen" :row="formRow" @saved="onSaved" />
    <ArsipPmkDialog v-model:open="arsipOpen" :row="arsipRow" @berubah="onArsipBerubah" />

    <PmkProsesDialog
      v-if="aksi.prosesRow.value"
      :open="aksi.prosesOpen.value"
      :aksi="aksi.prosesAksi.value"
      :subject="subjekProses"
      :loading="aksi.prosesBusy.value"
      :error="aksi.prosesError.value"
      @update:open="(v) => (aksi.prosesOpen.value = v)"
      @confirm="aksi.proses"
    />

    <ConfirmDialog
      :open="aksi.hapusOpen.value"
      title="Hapus pengajuan PMK?"
      description="Pengajuan beserta berkas yang diunggah akan dihapus."
      confirm-label="Ya, hapus"
      danger
      @update:open="(v) => (aksi.hapusOpen.value = v)"
      @confirm="aksi.hapus"
    />
    <ConfirmDialog
      :open="hapusRiwayatOpen"
      title="Hapus riwayat PMK?"
      :description="hapusRiwayatRow ? `Riwayat PMK SK ${hapusRiwayatRow.no_sk} beserta arsipnya akan dihapus.` : ''"
      confirm-label="Ya, hapus"
      danger
      @update:open="(v) => (hapusRiwayatOpen = v)"
      @confirm="hapusRiwayat"
    />
  </RedesignShell>
</template>
