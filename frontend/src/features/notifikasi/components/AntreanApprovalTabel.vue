<script setup lang="ts">
/**
 * Tabel antrean Butuh Approval terpadu (CR-240, P5-b; legacy `need_approval` → `list_na.php`) — role 1/3, API
 * `GET notifikasi/butuh-approval/antrean` (kontrak `backend/app/Controllers/Api/Notifikasi/README.md`).
 *
 * - Kolom legacy: UPDATED AT, JENIS DATA, KETERANGAN, NIP, NAMA, SATUAN KERJA, Aksi. Urutan dari server (terbaru dulu).
 * - Filter Unit/Satker (`opsi_lingkup`; admin satker = terkunci), Jenis (`opsi_jenis` + `jumlah_per_jenis`), cari (nama/NIP);
 *   paginasi server (`per_page` 20). Filter + halaman disinkron ke URL (`jenis`, `unit`|`satker`, `search`, `page`), sehingga
 *   `?jenis=biodata&search=<nip>` (tautan Detail Pegawai / redirect `/biodata/pengajuan`) langsung memfilter.
 * - Ekspor XLSX (`UiExportMenu`, filter sama); 422 "Persempit filter" dan 429 tampil sebagai toast berpesan server.
 * - Aksi baris = tombol ikon "Proses" (AGENTS §1, antrean persetujuan) → halaman Detail Review
 *   `/notifikasi/butuh-approval/:jenis/:id` (CR-241: biodata, riwayat, usulan; query filter ikut supaya "Kembali" memulihkannya).
 *   Setujui/Tolak, `versi`, 409/404 ditangani halaman itu; antrean dimuat ulang saat kembali.
 * - State V5: memuat `UiTableSkeleton`, kosong `UiStateMessage`, galat "Muat Ulang", jaringan terputus "Coba Lagi".
 * - `table-fill` di dalam `UiCard fill` halaman (header sticky, hanya badan tabel yang menggulir).
 * - CR-296 (Catatan Evaluasi Horii 15-12): dropdown Jenis Data diganti kategori horizontal "Semua · <jenis> (jumlah)" (pill);
 *   Unit/Satker jadi DRAF yang berlaku lewat "Terapkan" ("Reset" mengosongkan), saringan berlaku tampil sebagai chip; cari
 *   tetap langsung (debounce). Aksi baris berlabel "Lihat Detail" (ikon tetap) → halaman detail tempat Setujui/Tolak (K-2: role 1/3).
 */
import { ClipboardCheck } from 'lucide-vue-next'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import { isApiError } from '@/lib/axios'
import {
  UiButton,
  UiChip,
  UiExportMenu,
  UiIconButton,
  UiPagination,
  UiSearchInput,
  UiSelect,
  UiStateMessage,
  UiTableSkeleton,
  UiTabs,
  tipeStateGalat,
  useToast,
  type SelectOption,
  type StateMessageType,
  type TabItem,
} from '@/shared/ui'
import { formatApiDateTime } from '@/shared/utils/dateTime'

import { DETAIL_REVIEW_ROUTE } from '../routes.notifikasi'
import { notifikasiService } from '../services/notifikasi.service'
import type { AntreanApproval, ItemAntrean, QueryAntrean } from '../types'

const PER_PAGE = 20
const KOLOM = 7
const TH = 'bg-slate-50 px-5 pb-3 pt-4 align-bottom text-[0.8125rem] font-semibold text-v5-text shadow-[inset_0_-1px_0_rgb(226_232_240)]'

const route = useRoute()
const router = useRouter()
const toast = useToast()

const data = ref<AntreanApproval | null>(null)
const memuat = ref(false)
const galat = ref<{ tipe: StateMessageType; pesan: string } | null>(null)
const mengekspor = ref(false)
let token = 0
let timer: ReturnType<typeof setTimeout> | undefined

const dariQuery = (kunci: string): string => {
  const v = route.query[kunci]
  return (Array.isArray(v) ? v[0] : v) ?? ''
}

const jenis = computed(() => dariQuery('jenis'))
const lingkup = computed(() => (dariQuery('unit') ? `unit:${dariQuery('unit')}` : dariQuery('satker') ? `satker:${dariQuery('satker')}` : ''))
const search = computed(() => dariQuery('search'))
const page = computed(() => Math.max(1, Number(dariQuery('page')) || 1))
/** Isi kotak cari lokal (di-debounce ke URL). */
const cari = ref(search.value)

const query = computed<QueryAntrean>(() => ({
  jenis: jenis.value || undefined,
  unit: dariQuery('unit') ? Number(dariQuery('unit')) : undefined,
  satker: dariQuery('satker') ? Number(dariQuery('satker')) : undefined,
  search: search.value || undefined,
  page: page.value,
  per_page: PER_PAGE,
}))

/** Ubah sebagian query URL (nilai kosong dibuang); perubahan filter mengembalikan ke halaman 1. */
function setQuery(patch: Record<string, string | undefined>, resetPage = true): void {
  const baru: Record<string, string> = {}
  for (const [k, v] of Object.entries({ ...route.query, ...(resetPage ? { page: undefined } : {}), ...patch })) {
    const nilai = Array.isArray(v) ? v[0] : v
    if (typeof nilai === 'string' && nilai !== '') baru[k] = nilai
  }
  void router.replace({ query: baru })
}

async function muat(): Promise<void> {
  const saya = ++token
  memuat.value = true
  galat.value = null
  try {
    const hasil = await notifikasiService.antrean(query.value)
    if (saya !== token) return
    data.value = hasil
    // Total turun (mis. proses baris tunggal di halaman terakhir) atau `?page=` basi: pindah ke halaman terakhir yang ada.
    if (hasil.items.length === 0 && hasil.total > 0 && page.value > 1) {
      const terakhir = Math.max(1, Math.ceil(hasil.total / PER_PAGE))
      setQuery({ page: terakhir > 1 ? String(terakhir) : undefined }, false)
    }
  } catch (e) {
    if (saya !== token) return
    galat.value = { tipe: tipeStateGalat(e), pesan: isApiError(e) && e.message ? e.message : 'Antrean approval gagal dimuat.' }
  } finally {
    if (saya === token) memuat.value = false
  }
}

watch(
  () => [jenis.value, lingkup.value, search.value, page.value],
  () => void muat(),
  { immediate: true },
)
// Query URL berubah dari luar (mis. tautan lain) → kotak cari ikut.
watch(search, (v) => {
  // Nilai URL sudah di-trim: jangan menimpa ketikan yang hanya beda spasi di ujung ("Budi " → "Budi").
  if (v !== cari.value.trim()) cari.value = v
})
watch(cari, (v) => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    if (v.trim() !== search.value) setQuery({ search: v.trim() || undefined })
  }, 300)
})
onBeforeUnmount(() => {
  clearTimeout(timer)
  token++
})

/** CR-296: kategori horizontal "Semua · <jenis>" dengan jumlah per jenis (server, saringan lain kecuali jenis). */
const kategori = computed<TabItem[]>(() => {
  const jumlah = data.value?.jumlah_per_jenis ?? {}
  return [
    { value: 'semua', label: 'Semua', badge: Object.values(jumlah).reduce((a, b) => a + b, 0) },
    ...(data.value?.opsi_jenis ?? []).map((o) => ({ value: o.kode, label: o.label, badge: jumlah[o.kode] ?? 0 })),
  ]
})

const opsiLingkup = computed<SelectOption[]>(() =>
  (data.value?.opsi_lingkup ?? []).flatMap((u) => [
    { value: `unit:${u.id}`, label: u.label },
    ...u.satker.map((s) => ({ value: `satker:${s.id}`, label: `— ${s.label}` })),
  ]),
)
/** Admin satker: tanpa pilihan (lingkup dikunci server) — kontrol ditampilkan terkunci. */
const lingkupTerkunci = computed(() => data.value !== null && data.value.opsi_lingkup.length === 0)
/** Kontrak belum memuat label satker terkunci: dipakai satker baris hanya bila semua baris halaman ini satu satker; selain itu "—". */
const satkerTerkunci = computed(() => {
  const unik = new Set((data.value?.items ?? []).map((r) => r.satker).filter((v): v is string => Boolean(v)))
  return unik.size === 1 ? ([...unik][0] ?? '') : ''
})

/** CR-296: Unit/Satker = draf; berlaku setelah "Terapkan". */
const drafLingkup = ref(lingkup.value)
watch(lingkup, (v) => (drafLingkup.value = v))

function terapkan(): void {
  const [tipe, id] = drafLingkup.value.split(':')
  setQuery({ unit: tipe === 'unit' ? id : undefined, satker: tipe === 'satker' ? id : undefined })
}

function reset(): void {
  drafLingkup.value = ''
  setQuery({ unit: undefined, satker: undefined })
}

const labelLingkup = computed(() => opsiLingkup.value.find((o) => o.value === lingkup.value)?.label.replace(/^— /, '') ?? '')

const adaFilter = computed(() => Boolean(jenis.value || lingkup.value || search.value))

// ── Aksi Proses ──────────────────────────────────────────────────────────────────────────────────────────────────
/** CR-241: semua jenis di antrean membuka Detail Review (halaman penuh). `id` rute = id baris; query filter ikut. */
function proses(row: ItemAntrean): void {
  void router.push({ name: DETAIL_REVIEW_ROUTE, params: { jenis: row.jenis, id: String(row.id) }, query: route.query })
}

// ── Ekspor ───────────────────────────────────────────────────────────────────────────────────────────────────────
async function ekspor(): Promise<void> {
  if (mengekspor.value) return
  mengekspor.value = true
  try {
    simpanBerkas(await notifikasiService.unduhAntrean(query.value))
  } catch (e) {
    // 422 "Persempit filter" dan 429 (batas unduhan): pesan server apa adanya.
    toast.error(isApiError(e) && e.message ? e.message : 'Ekspor gagal. Coba lagi.')
  } finally {
    mengekspor.value = false
  }
}
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col" data-testid="antrean-approval">
    <UiTabs
      :model-value="jenis || 'semua'"
      :items="kategori"
      variant="pill"
      aria-label="Kategori approval"
      class="mb-4"
      data-testid="antrean-kategori"
      @update:model-value="(v) => setQuery({ jenis: v === 'semua' ? undefined : v })"
    />
    <div class="mb-4 flex flex-wrap items-end gap-3">
      <div class="w-full sm:w-64">
        <UiSelect
          v-if="!lingkupTerkunci"
          v-model="drafLingkup"
          label="Unit / Satker"
          placeholder="Semua unit / satker"
          :options="opsiLingkup"
          clearable
          searchable
          data-testid="antrean-filter-lingkup"
        />
        <UiSelect
          v-else
          :model-value="satkerTerkunci"
          label="Unit / Satker"
          :options="satkerTerkunci ? [{ value: satkerTerkunci, label: satkerTerkunci }] : []"
          :placeholder="satkerTerkunci ? undefined : '—'"
          disabled
          data-testid="antrean-lingkup-terkunci"
        />
      </div>
      <div v-if="!lingkupTerkunci" class="flex gap-2">
        <UiButton variant="secondary" appearance="soft" data-testid="antrean-reset" @click="reset">Reset</UiButton>
        <UiButton variant="primary" data-testid="antrean-terapkan" @click="terapkan">Terapkan</UiButton>
      </div>
      <div class="w-full sm:w-64">
        <UiSearchInput v-model="cari" placeholder="Cari nama / NIP" label="Cari antrean" data-testid="antrean-cari" />
      </div>
      <div class="sm:ml-auto">
        <UiExportMenu
          :formats="[{ key: 'xlsx', isi: 'Antrean sesuai filter' }]"
          :loading="mengekspor"
          :disabled="memuat || galat !== null"
          testid="antrean-ekspor"
          @select="ekspor"
        />
      </div>
    </div>

    <ul v-if="lingkup && labelLingkup" class="mb-4 flex flex-wrap gap-2" aria-label="Saringan aktif" data-testid="antrean-chips">
      <li><UiChip :label="`Unit / Satker: ${labelLingkup}`" testid="antrean-chip-lingkup" @remove="reset" /></li>
    </ul>

    <div v-if="galat" class="rounded-v5-lg border border-v5-border-subtle" data-testid="antrean-galat" :data-state="galat.tipe">
      <UiStateMessage :type="galat.tipe" :title="galat.pesan" compact>
        <template #actions>
          <UiButton variant="primary" data-testid="antrean-muat-ulang" @click="muat">{{ galat.tipe === 'offline' ? 'Coba Lagi' : 'Muat Ulang' }}</UiButton>
        </template>
      </UiStateMessage>
    </div>

    <template v-else>
      <div class="table-fill scrollbar-slim overflow-x-auto">
        <table class="tabel-hp w-full min-w-[56rem] border-collapse text-left text-body1" data-testid="antrean-table">
          <thead>
            <tr>
              <th scope="col" :class="TH">DIPERBARUI</th>
              <th scope="col" :class="TH">JENIS DATA</th>
              <th scope="col" :class="TH">KETERANGAN</th>
              <th scope="col" :class="TH">NIP</th>
              <th scope="col" :class="TH">NAMA</th>
              <th scope="col" :class="TH">SATUAN KERJA</th>
              <th scope="col" :class="[TH, 'sticky right-0 text-right']">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-v5-border-subtle">
            <tr v-if="memuat && !data">
              <td :colspan="KOLOM" class="p-0" data-testid="antrean-loading"><UiTableSkeleton :rows="8" :cols="KOLOM - 1" /></td>
            </tr>
            <tr v-else-if="!data || data.items.length === 0">
              <td :colspan="KOLOM" class="p-0" data-testid="antrean-empty">
                <UiStateMessage
                  :type="adaFilter ? 'no-result' : 'no-data'"
                  :title="adaFilter ? undefined : 'Tidak ada data yang menunggu persetujuan Anda.'"
                  compact
                />
              </td>
            </tr>
            <tr
              v-for="row in data?.items ?? []"
              v-else
              :key="row.ref"
              class="transition-colors hover:bg-brand-secondary/40"
              :data-testid="`antrean-row-${row.ref.replace(':', '-')}`"
            >
              <td class="whitespace-nowrap px-5 py-4 text-[0.875rem] text-v5-text">{{ formatApiDateTime(row.waktu) ?? '—' }}</td>
              <td class="px-5 py-4 text-[0.875rem] text-v5-text">{{ row.label_jenis }}</td>
              <td class="px-5 py-4 text-[0.875rem] text-v5-text [overflow-wrap:anywhere]">{{ row.keterangan }}</td>
              <td class="whitespace-nowrap px-5 py-4 text-[0.875rem] text-v5-text-secondary">{{ row.nip }}</td>
              <td class="px-5 py-4 text-[0.875rem] font-medium text-v5-text">{{ row.nama }}</td>
              <td class="px-5 py-4 text-[0.875rem] text-v5-text">{{ row.satker ?? '—' }}</td>
              <td class="sticky right-0 bg-white px-5 py-4 text-right">
                <UiIconButton
                  :icon="ClipboardCheck"
                  :label="`Lihat Detail ${row.nama}`"
                  tooltip="Lihat Detail"
                  :testid="`butuh-approval-proses-${row.ref.replace(':', '-')}`"
                  @click="proses(row)"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <UiPagination
        v-if="data && data.total > PER_PAGE"
        :page="page"
        class="mt-4"
        :per-page="PER_PAGE"
        :total="data.total"
        :disabled="memuat"
        @update:page="(p) => setQuery({ page: p > 1 ? String(p) : undefined }, false)"
      />
    </template>
  </div>
</template>
