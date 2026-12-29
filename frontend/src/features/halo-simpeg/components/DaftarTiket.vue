<script setup lang="ts">
/**
 * Daftar tiket (B2 "Tiket saya" / B3 "Antrean", E-04; master kiri Gambar 33/34, tanpa frame Figma H8-9). Satu komponen untuk
 * kedua tab; state dari instance `daftar` (pabrik `buatDaftarTiket`, filter/halaman terpisah per tab). Antrean menambah kolom
 * Pemilik (`pemilik_nama` [K]) dan filter kategori hanya bila petugas memegang ≥ 2 kategori [K `VI:31-36`]. `<table>` biasa (bukan listbox); baris
 * tidak bisa diklik; aksi per baris lewat ⋮ (AGENTS.md §1): **Lihat detail** (→ rute `/halo-simpeg/tiket/:id`, panel kanan) →
 * **Tutup** (`hidden` bila Closed atau `!bisa_tutup`) → **Unduh lampiran** (lampiran pesan terakhir lewat E-04; `hidden` bila
 * tanpa lampiran, `disabled` saat memproses; review B2 P3) → **Hapus** (`danger`, `hidden` bila `!bisa_hapus`; T2 pemilik selalu
 * tidak bisa — flag dari BE, tidak dihitung ulang). Lampiran pesan terakhir = ikon klip di kolom "Pesan Terakhir" (CR-395, U-52), nama berkas di tooltip/label. Konfirmasi lewat `ConfirmDialog` dengan teks legacy (`VI:136`, `VI:140`).
 * Filter: cari (subjek/isi), status, baca (bawaan per tab), kategori (tab saya [V2] PRD §7.4).
 * CR-368 (V5): tabel V5 di kartu kaca, badge status bertitik, keadaan kosong/galat `UiStateMessage`; tombol "Tambah Pertanyaan" pindah
 * ke kepala kartu (halaman) dan muncul di keadaan kosong tiket sendiri.
 */
import { Paperclip, Plus, RotateCw } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RowActionsMenu from '@/shared/components/RowActionsMenu.vue'
import type { RowAction } from '@/shared/components/rowActions'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import { formatApiDateTime } from '@/shared/utils/dateTime'
import { UiBadge, UiButton, UiPagination, UiSearchInput, UiSelect, type SelectOption, UiStateMessage, UiTableSkeleton, UiTooltip, useToast } from '@/shared/ui'

import { TABEL_CLASS, TD_CLASS as TD, TH_CLASS as TH } from '../tampilan'
import { KODE_GALAT_TIKET, PER_PAGE_MASTER, TAB_ANTREAN, TEKS_GALAT_TIKET } from '../constants'
import { kategoriHaloService, kodeGalat } from '../services/master.service'
import { tiketHaloService } from '../services/tiket.service'
import { bukaTiket, type DaftarTiket, hapusTiket, tutupTiket } from '../stores/tiket'
import type { FilterBaca, KategoriOpsi, StatusTiket, TiketBaris } from '../types'

const props = withDefaults(
  defineProps<{
    daftar: DaftarTiket
    bolehBuat?: boolean
    idAktif?: number | null
    /** Antrean: opsi filter kategori dari `petugas/saya` (filter tampil bila ≥ 2). Tanpa prop = `kategori/opsi` (tab saya). */
    kategoriPetugas?: readonly KategoriOpsi[] | null
  }>(),
  { bolehBuat: false, idAktif: null, kategoriPetugas: null },
)
const st = computed(() => props.daftar.state)
const antrean = computed(() => props.daftar.peran === 'petugas')
const bacaBawaan = computed<FilterBaca>(() => (antrean.value ? 'belum' : 'semua'))
/** Rute panel mempertahankan tab aktif (`?tab=antrean`). */
const queryTab = computed(() => (antrean.value ? { tab: TAB_ANTREAN } : {}))
/** `aksi`: aksi ⋮ baris dipilih (CR-142 V2: halaman menutup notice sukses tiket baru). */
const emit = defineEmits<{ 'tiket-baru': []; aksi: [] }>()

const router = useRouter()

const FILTER_STATUS: SelectOption[] = [
  { value: 'open', label: 'Terbuka' },
  { value: 'closed', label: 'Ditutup' },
]
const FILTER_BACA: SelectOption[] = [
  { value: 'semua', label: 'Semua' },
  { value: 'belum', label: 'Belum dibaca' },
  { value: 'sudah', label: 'Sudah dibaca' },
]

const kategori = ref<KategoriOpsi[]>([])
const sumberKategori = computed<readonly KategoriOpsi[]>(() => props.kategoriPetugas ?? kategori.value)
const opsiKategori = computed<SelectOption[]>(() => sumberKategori.value.map((k) => ({ value: String(k.id), label: k.nama })))
const tampilFilterKategori = computed(() => (antrean.value ? sumberKategori.value.length >= 2 : true))

const cari = ref(props.daftar.state.filter.q ?? '')
let jedaCari: ReturnType<typeof setTimeout> | null = null
// Filter `q` diubah dari luar (mis. "Lihat semua" Perlu ditindak) → kotak cari ikut, tanpa memicu muat ulang ganda.
watch(
  () => st.value.filter.q ?? '',
  (q) => {
    if (q !== cari.value) cari.value = q
  },
)
watch(cari, (v) => {
  if (jedaCari) clearTimeout(jedaCari)
  if (v === (st.value.filter.q ?? '')) return
  jedaCari = setTimeout(() => void props.daftar.ubahFilter({ q: v }), 300)
})

const status = computed({
  get: () => st.value.filter.status ?? '',
  set: (v: string | number | null) => void props.daftar.ubahFilter({ status: v === '' || v === null ? null : (String(v) as StatusTiket) }),
})
const baca = computed({
  get: () => st.value.filter.baca ?? bacaBawaan.value,
  set: (v: string | number | null) => void props.daftar.ubahFilter({ baca: (v ? String(v) : bacaBawaan.value) as FilterBaca }),
})
const kategoriFilter = computed({
  get: () => (st.value.filter.kategori ? String(st.value.filter.kategori) : ''),
  set: (v: string | number | null) => void props.daftar.ubahFilter({ kategori: v === '' || v === null ? null : Number(v) }),
})
const page = computed({
  get: () => st.value.filter.page ?? 1,
  set: (v: number) => void props.daftar.ubahFilter({ page: v }),
})

onMounted(async () => {
  if (st.value.statusDaftar === 'awal') void props.daftar.muat()
  if (props.kategoriPetugas !== null) return
  try {
    kategori.value = await kategoriHaloService.opsi()
  } catch {
    // Filter kategori opsional; daftar tetap tampil.
  }
})

const items = computed(() => st.value.daftar?.items ?? [])
const total = computed(() => st.value.daftar?.total ?? 0)
/**
 * CR-142 T-B3: kolom Aksi menempel di kanan (`sticky right-0`, pola CR-038 / `useStickyActionsShadow`) supaya ⋮ selalu terlihat
 * walau tabel lebih lebar dari panel (mis. 1536 px dengan sidebar terbuka); bayangan pemisah selama masih ada kolom tersembunyi.
 */
const tableScroller = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(tableScroller, [items, () => st.value.statusDaftar])
const waktu = (iso: string | null | undefined): string => (iso ? (formatApiDateTime(iso) ?? iso) : '—')

function aksiBaris(t: TiketBaris): RowAction[] {
  return [
    { key: 'detail', label: 'Lihat detail' },
    { key: 'tutup', label: 'Tutup', hidden: t.status === 'closed' || !t.bisa_tutup },
    // Review B2 Q4: satu unduhan pada satu waktu → item di semua baris disabled selama unduhan berjalan (AGENTS.md §1 butir 4).
    { key: 'unduh', label: 'Unduh lampiran', hidden: !t.pesan_terakhir?.lampiran, disabled: mengunduh.value !== null },
    { key: 'hapus', label: 'Hapus', danger: true, hidden: !t.bisa_hapus },
  ]
}

const toast = useToast()
/** Target konfirmasi dipisah dari status buka dialog: event tutup dialog tidak mengosongkan target sebelum `confirm`. */
const konfirmasi = ref<{ jenis: 'tutup' | 'hapus'; tiket: TiketBaris } | null>(null)
const dialogTerbuka = ref(false)
const memproses = ref(false)

function onAksi(t: TiketBaris, key: string): void {
  emit('aksi')
  if (key === 'detail') void router.push({ name: 'halo-tiket', params: { id: t.id }, query: queryTab.value })
  else if (key === 'unduh') void unduhTerakhir(t)
  else if (key === 'tutup' || key === 'hapus') {
    konfirmasi.value = { jenis: key, tiket: t }
    dialogTerbuka.value = true
  }
}

async function jalankan(): Promise<void> {
  const k = konfirmasi.value
  if (!k || memproses.value) return
  memproses.value = true
  try {
    if (k.jenis === 'tutup') {
      await tutupTiket(k.tiket.id)
      toast.success('Percakapan berhasil ditutup.')
    } else {
      await hapusTiket(k.tiket.id)
      toast.success('Percakapan berhasil dihapus.')
      if (props.idAktif === k.tiket.id) void router.push({ name: 'halo-simpeg', query: queryTab.value })
    }
  } catch (e) {
    toast.error(isApiError(e) ? e.message : 'Tindakan gagal. Silakan coba lagi.')
    // P1 (d): tiket sudah berubah di server (sudah ditutup / tidak ada) → daftar (dan panel bila terbuka) dimuat ulang.
    if (kodeGalat(e) === KODE_GALAT_TIKET.tiketSudahDitutup || (isApiError(e) && e.status === 404)) {
      void props.daftar.muat()
      if (props.idAktif === k.tiket.id) void bukaTiket(k.tiket.id)
    }
  } finally {
    dialogTerbuka.value = false
    memproses.value = false
  }
}

const galatUnduh = ref('')
const mengunduh = ref<number | null>(null)
async function unduhTerakhir(t: TiketBaris): Promise<void> {
  const pt = t.pesan_terakhir
  if (!pt?.lampiran || mengunduh.value !== null) return
  galatUnduh.value = ''
  mengunduh.value = t.id
  try {
    const berkas = await tiketHaloService.lampiran(t.id, pt.id_inbox_msg)
    simpanBerkas({ blob: berkas.blob, nama: berkas.nama || pt.lampiran.nama })
  } catch (e) {
    galatUnduh.value = isApiError(e) ? e.message : TEKS_GALAT_TIKET.lampiranTidakDitemukan
  } finally {
    mengunduh.value = null
  }
}

const menyaring = computed(
  () => Boolean(st.value.filter.perlu_tindak || st.value.filter.q || st.value.filter.status || st.value.filter.kategori) || st.value.filter.baca !== bacaBawaan.value,
)
/** Ajakan membuat pertanyaan pertama: hanya tiket sendiri, tanpa saringan, dan role yang boleh membuat tiket. */
const ajakBuat = computed(() => props.bolehBuat && !antrean.value && !menyaring.value)
const teksKosong = computed(() =>
  st.value.filter.perlu_tindak
    ? 'Tidak ada tiket yang perlu ditindak.'
    : menyaring.value
    ? 'Tidak ada percakapan yang cocok dengan filter.'
    : 'Belum ada percakapan.',
)
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col" :data-testid="antrean ? 'halo-daftar-antrean' : 'halo-daftar-saya'">
    <div class="flex flex-wrap items-center gap-3 border-t border-v5-border-subtle px-5 py-4">
      <UiSearchInput v-model="cari" placeholder="Cari subjek atau pesan" label="Cari percakapan" class="w-full sm:w-auto sm:min-w-[12.5rem] sm:flex-1" />
      <UiSelect v-model="status" :options="FILTER_STATUS" clearable placeholder="Semua status" aria-label="Filter status" class="w-full sm:w-44" />
      <UiSelect v-model="baca" :options="FILTER_BACA" aria-label="Filter baca" class="w-full sm:w-40" data-testid="halo-filter-baca" />
      <UiSelect
        v-if="tampilFilterKategori"
        v-model="kategoriFilter"
        :options="opsiKategori"
        clearable
        searchable
        placeholder="Semua kategori"
        aria-label="Filter kategori"
        class="w-full sm:w-44"
      />
    </div>

    <p v-if="galatUnduh" class="px-5 pb-3 text-[0.8125rem] leading-5 text-danger" role="alert" data-testid="halo-daftar-galat-unduh">{{ galatUnduh }}</p>

    <div
      ref="tableScroller"
      class="table-fill scrollbar-slim mx-5 mb-4 overflow-x-auto rounded-v5-md"
      data-testid="halo-daftar-scroll"
      @scroll.passive="updateActionsShadow"
    >
      <!-- Latar tegas: kolom Aksi sticky harus menutup isi yang tergulir, jadi seluruh tabel berlatar sama. -->
      <table :class="[TABEL_CLASS, 'tabel-hp tabel-rapat bg-white']">
        <thead class="bg-slate-50 text-left">
          <tr>
            <th :class="TH">Subjek</th>
            <th v-if="antrean" :class="TH">Pemilik</th>
            <th :class="TH">Kategori</th>
            <th :class="TH">Status</th>
            <th :class="TH">Pesan Terakhir</th>
            <th :class="[TH, 'sticky right-0 z-10 bg-slate-50 text-right', { 'shadow-sticky-end': actionsShadow }]" data-kolom="aksi">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-v5-border-subtle">
          <tr v-if="(st.statusDaftar === 'awal' || st.statusDaftar === 'memuat') && items.length === 0">
            <td :colspan="antrean ? 6 : 5" class="p-0"><UiTableSkeleton :rows="6" :cols="antrean ? 6 : 5" /></td>
          </tr>
          <tr v-else-if="st.statusDaftar === 'galat'">
            <td :colspan="antrean ? 6 : 5" class="p-0" data-testid="halo-daftar-galat">
              <UiStateMessage type="error" :description="st.galatDaftar?.pesan">
                <template v-if="st.galatDaftar?.status !== 403" #actions>
                  <UiButton size="sm" variant="secondary" @click="daftar.muat()"><RotateCw class="h-3.5 w-3.5" aria-hidden="true" /> Muat ulang</UiButton>
                </template>
              </UiStateMessage>
            </td>
          </tr>
          <tr v-else-if="items.length === 0">
            <td :colspan="antrean ? 6 : 5" class="p-0" data-testid="halo-daftar-kosong">
              <UiStateMessage
                :type="menyaring ? 'no-result' : 'no-data'"
                :title="teksKosong"
                :description="ajakBuat ? 'Ajukan pertanyaan pertama Anda kepada petugas Halo Simpeg.' : ''"
              >
                <template v-if="ajakBuat" #actions>
                  <UiButton data-testid="halo-kosong-tiket-baru" @click="emit('tiket-baru')"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah Pertanyaan</UiButton>
                </template>
              </UiStateMessage>
            </td>
          </tr>
          <tr
            v-for="t in items"
            v-else
            :key="t.id"
            class="align-top"
            :class="idAktif === t.id ? 'bg-brand-secondary [--sel-sticky:theme(colors.brand.secondary)]' : ''"
            :aria-current="idAktif === t.id ? 'true' : undefined"
            :data-testid="`halo-tiket-row-${t.id}`"
          >
            <td :class="[TD, 'min-w-[9rem] text-v5-text']">
              <span class="mr-1" :class="t.belum_dibaca ? 'font-semibold' : ''">{{ t.subjek }}</span>
              <UiBadge v-if="t.belum_dibaca" tone="primary" size="sm" data-testid="halo-badge-belum-dibaca">Belum dibaca</UiBadge>
            </td>
            <td v-if="antrean" :class="[TD, 'min-w-[7rem] text-v5-text-secondary']" data-label="Pemilik" data-kolom="pemilik">{{ t.pemilik_nama }}</td>
            <td :class="[TD, 'text-v5-text-secondary']" data-label="Kategori" data-kolom="kategori">{{ t.kategori?.nama ?? '—' }}</td>
            <td :class="TD">
              <UiBadge :tone="t.status === 'open' ? 'info' : 'neutral'" dot :data-status="t.status">
                {{ t.status === 'open' ? 'Terbuka' : 'Ditutup' }}
              </UiBadge>
            </td>
            <td :class="[TD, idAktif === null ? 'max-w-xs' : 'max-w-[8.5rem] min-[1800px]:max-w-xs', 'text-v5-text-secondary']" data-kolom="pesan-terakhir">
              <template v-if="t.pesan_terakhir">
                <span class="block text-[0.75rem] leading-4 font-medium text-v5-text-secondary">{{ t.pesan_terakhir.pengirim_label }}</span>
                <span class="block truncate">{{ t.pesan_terakhir.potongan }}</span>
                <span class="block text-[0.75rem] leading-4 text-v5-text-muted">
                  {{ waktu(t.pesan_terakhir.waktu) }}
                  <UiTooltip v-if="t.pesan_terakhir.lampiran" :content="t.pesan_terakhir.lampiran.nama">
                    <span
                      class="ml-1 inline-flex items-center gap-1 align-middle text-v5-text-secondary"
                      role="img"
                      :aria-label="`Lampiran: ${t.pesan_terakhir.lampiran.nama}`"
                      :data-testid="`halo-tiket-lampiran-${t.id}`"
                    >
                      <Paperclip class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                      <!-- Layar sentuh tidak punya tooltip: nama berkas tetap tertulis di HP. -->
                      <span class="break-all sm:hidden">{{ t.pesan_terakhir.lampiran.nama }}</span>
                    </span>
                  </UiTooltip>
                </span>
              </template>
              <span v-else class="text-v5-text-muted">—</span>
            </td>
            <td
              class="sticky right-0 z-10 px-4 py-3 text-right"
              :class="[idAktif === t.id ? 'bg-brand-secondary' : 'bg-white', { 'shadow-sticky-end': actionsShadow }]"
              data-kolom="aksi"
            >
              <RowActionsMenu :actions="aksiBaris(t)" :label="`Aksi untuk ${t.subjek}`" :testid="`halo-tiket-actions-${t.id}`" @select="onAksi(t, $event)" />
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <div v-if="total > (st.filter.per_page ?? PER_PAGE_MASTER)" class="border-t border-v5-border-subtle px-5 py-4">
      <UiPagination v-model:page="page" :per-page="st.filter.per_page ?? PER_PAGE_MASTER" :total="total" />
    </div>

    <ConfirmDialog
      :open="dialogTerbuka"
      :title="konfirmasi?.jenis === 'hapus' ? 'Hapus percakapan?' : 'Tutup percakapan?'"
      :description="
        konfirmasi?.jenis === 'hapus' ? 'Apakah anda yakin akan menghapus percakapan ini?' : 'Apakah anda yakin akan menutup percakapan ini?'
      "
      :confirm-label="konfirmasi?.jenis === 'hapus' ? 'Hapus' : 'Tutup'"
      :danger="konfirmasi?.jenis === 'hapus'"
      :tone="konfirmasi?.jenis === 'hapus' ? 'destructive' : 'warning'"
      :loading="memproses"
      @update:open="(v) => !memproses && (dialogTerbuka = v)"
      @confirm="jalankan"
    />
  </div>
</template>
