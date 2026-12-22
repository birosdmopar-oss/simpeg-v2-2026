<script setup lang="ts">
/**
 * Cuti Online (Modul C, PRD §6.11.1): tab Cuti Saya (role 2/6/7) dan Monitoring (semua role route, sejak CR-305; dulu
 * Perlu Persetujuan + Monitoring 1/3). Tabel + ⋮ (`cuti-actions-<id>`), pencarian/status, paginasi. Hak aksi per baris dari `aksi {}`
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
 * CR-305 (diminta Horii): tab "Perlu Persetujuan" dan "Monitoring" digabung menjadi **Cuti Saya · Monitoring**. Monitoring
 * (semua role route, `mode=monitoring`): role 1/3 lingkup admin + antrean sendiri, role 2/6/7 antrean + cuti yang pernah
 * diproses. Tombol filter "Perlu tindakan saya (N)" (`?tindakan=1`, teks Usulan) menggantikan tab Persetujuan; angka
 * antrean (N, `mode=persetujuan`) jadi badge tab Monitoring. Tautan lama `?tab=persetujuan` → Monitoring + filter aktif,
 * `?tab=admin` → Monitoring (URL dirapikan dengan `replace`).
 */
import { computed, onMounted, ref, watch } from 'vue'
import { Plus } from 'lucide-vue-next'
import { useRoute, useRouter } from 'vue-router'

import { useMuatDaftar } from '@/shared/composables/useMuatDaftar'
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
import { namaPenandaAtasNama, useCutiAksi } from '../composables/useCutiAksi'
import { useFokusPemicu } from '../composables/useFokusPemicu'
import { CUTI_SAYA_ROLES } from '../roles'
import { LAYANAN_ROUTE } from '../routes.layanan'
import { cutiService } from '../services/cuti.service'
import { DESKRIPSI_HAPUS_CUTI, judulHapusCuti } from '../teksCuti'
import type { CutiItem, CutiListResponse } from '../types'

const PER_PAGE = 20

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const crumbs = [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Layanan' }, { label: 'Cuti' }]

type TabCuti = 'saya' | 'monitoring'

const adaSaya = computed(() => auth.role !== null && CUTI_SAYA_ROLES.includes(auth.role))
/** Antrean persetujuan hanya ada untuk akun ber-NIP; tanpa NIP filter "Perlu tindakan saya" tidak ditampilkan. */
const punyaNip = computed(() => (auth.user?.nip ?? '') !== '')

/** CR-305: jumlah antrean persetujuan pemanggil (badge tab Monitoring + angka filter). */
const jumlahTindakan = ref<number | null>(null)
const tabs = computed(() => [
  ...(adaSaya.value ? [{ value: 'saya', label: 'Cuti Saya' }] : []),
  { value: 'monitoring', label: 'Monitoring', badge: jumlahTindakan.value ?? undefined },
])

/** Tautan lama (sebelum CR-305): `persetujuan` → Monitoring + filter tindakan, `admin` → Monitoring. */
const TAB_LAMA: Record<string, boolean> = { persetujuan: true, admin: false }

const tab = computed<TabCuti>({
  get: () => {
    const q = String(route.query.tab ?? '')
    if (q === 'saya' && adaSaya.value) return 'saya'
    if (q === 'monitoring' || q in TAB_LAMA) return 'monitoring'
    return (tabs.value[0]?.value ?? 'monitoring') as TabCuti
  },
  set: (v) => void router.replace({ query: { ...route.query, tab: v, tindakan: undefined } }),
})

/** Filter "Perlu tindakan saya" (hanya di Monitoring), disimpan di URL agar bisa ditautkan (pengingat, Butuh Approval). */
const tindakan = computed<boolean>({
  get: () => tab.value === 'monitoring' && (route.query.tindakan === '1' || route.query.tab === 'persetujuan'),
  set: (v) => void router.replace({ query: { ...route.query, tab: 'monitoring', tindakan: v ? '1' : undefined } }),
})

// Rapikan URL tautan lama tanpa memuat ulang (nilai `tab`/`tindakan` di atas sudah sama sebelum dan sesudahnya).
watch(
  () => route.query.tab,
  (q) => {
    const lama = String(q ?? '')
    if (lama in TAB_LAMA) void router.replace({ query: { ...route.query, tab: 'monitoring', tindakan: TAB_LAMA[lama] ? '1' : route.query.tindakan } })
  },
  { immediate: true },
)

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
async function muat(): Promise<void> {
  const saya = pemuat.mulai()
  memuat.value = true
  errorMuat.value = ''
  try {
    const filterTindakan = tindakan.value
    const hasil = await cutiService.list({
      mode: tab.value,
      tindakan: filterTindakan,
      page: page.value,
      per_page: PER_PAGE,
      status: status.value,
      search: pemuat.cariBerlaku.value,
    })
    if (!pemuat.terkini(saya)) return
    data.value = hasil
    bolehAjukan.value = hasil.can_create
    if (filterTindakan && status.value === '' && pemuat.cariBerlaku.value === '') jumlahTindakan.value = hasil.total
  } catch (e) {
    if (!pemuat.terkini(saya)) return
    data.value = null
    tipeGalat.value = tipeStateGalat(e)
    errorMuat.value = describeApiError(e).message
  } finally {
    if (pemuat.terkini(saya)) memuat.value = false
  }
}

async function muatJumlahTindakan(): Promise<void> {
  if (!punyaNip.value) {
    jumlahTindakan.value = null
    return
  }
  if (tindakan.value) return
  try {
    jumlahTindakan.value = (await cutiService.list({ mode: 'persetujuan', page: 1, per_page: 1 })).total
  } catch {
    jumlahTindakan.value = null
  }
}

async function muatUlang(): Promise<void> {
  await muat()
  void muatJumlahTindakan()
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
  void muatJumlahTindakan()
}

onMounted(() => {
  void muat()
  void muatJumlahTindakan()
})
/**
 * CR-317 (audit #7): satu request per perubahan tab/filter. Dulu ganti tab = watch tab + watch status + watch page + cari
 * ber-debounce (hingga 4 request); kini reset dijalankan sinkron di tick yang sama, lalu `useMuatDaftar` memuat sekali.
 */
watch(
  [tab, tindakan],
  ([baru], [lama]) => {
    // CR-289: baris tab sebelumnya tidak boleh tampil di tab baru selama memuat (mis. cuti milik sendiri muncul di
    // Monitoring lalu berganti kosong) — kosongkan data supaya tabel menampilkan kerangka memuat. CR-305: filter
    // "Perlu tindakan saya" juga mengganti isi tabel; status/cari hanya dikosongkan saat tab berganti.
    data.value = null
    if (baru !== lama) {
      status.value = ''
      pemuat.setelCari('')
    }
  },
  { flush: 'sync' },
)
const pemuat = useMuatDaftar({ page, filter: [tab, tindakan, status], cari: search, muat })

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
            <UiButton
              v-if="tab === 'monitoring' && punyaNip"
              appearance="v5"
              :variant="tindakan ? 'primary' : 'secondary'"
              :aria-pressed="tindakan"
              class="whitespace-nowrap"
              data-testid="cuti-filter-tindakan"
              @click="tindakan = !tindakan"
            >
              Perlu tindakan saya ({{ jumlahTindakan ?? 0 }})
            </UiButton>
          </template>
          <template #right>
            <UiButton v-if="bolehAjukan" class="whitespace-nowrap" data-testid="cuti-tambah" @click="ajukan"><Plus class="h-4 w-4" aria-hidden="true" /> Ajukan Cuti</UiButton>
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
          :kosong="tindakan ? 'Tidak ada pengajuan yang menunggu persetujuan Anda.' : 'Belum ada pengajuan cuti.'"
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
      :atas-nama="aksi.esignAtasNama.value ? namaPenandaAtasNama(aksi.esignRow.value) : ''"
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
